import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = await readFile(
	new URL('../../../portal/portal.js', import.meta.url),
	'utf8'
);

class Element {
	constructor(tag) {
		this.tag = tag;
		this.children = [];
		this.attributes = {};
		this.listeners = {};
		this.dataset = {};
	}
	setAttribute(name, value) {
		this.attributes[name] = String(value);
	}
	appendChild(child) {
		this.children.push(child);
		return child;
	}
	replaceChildren(...children) {
		this.children = children;
	}
	addEventListener(name, callback) {
		this.listeners[name] = callback;
	}
	focus() {
		this.focused = true;
	}
}

function descendants(node) {
	return [node, ...node.children.flatMap(descendants)];
}

async function setup(
	fetch,
	restUrl = 'https://example.org/wp-json/assomanager/v1'
) {
	const root = new Element('div');
	root.dataset = {
		restUrl,
		nonce: 'nonce',
		profileUrl: 'https://example.org/wp-admin/profile.php',
	};
	runInNewContext(source, {
		document: {
			querySelectorAll: () => [root],
			createElement: (tag) => new Element(tag),
		},
		window: {
			wp: {
				apiFetch: fetch,
				i18n: {
					__: (text) => text,
					sprintf: (text, ...values) =>
						text.replace(
							/%(\d+\$)?s/g,
							(_, position) =>
								values[
									position
										? Number(position.slice(0, -1)) - 1
										: 0
								]
						),
				},
			},
		},
	});
	await new Promise((resolve) => setImmediate(resolve));
	return root;
}

test('portal retrieves all history pages and displays an owned receipt as text', async () => {
	const calls = [];
	const root = await setup(async (request) => {
		calls.push(request);
		const path = request.url.split('/v1')[1];
		if (path === '/me/account-link') {
			return [];
		}
		if (path === '/me/profile') {
			return {
				first_name: '<Ada>',
				last_name: 'Doe',
				member_number: '1',
			};
		}
		if (path === '/public/membership-types') {
			return [];
		}
		if (path.startsWith('/intranet/spaces')) {
			return {
				headers: { get: () => '1' },
				json: async () => [{ id: 5, name: 'Bureau', description: '' }],
			};
		}
		if (path.startsWith('/intranet/tasks')) {
			return {
				headers: { get: () => '1' },
				json: async () => [
					{
						id: 8,
						title: 'Préparer',
						status: 'a_faire',
						due_date: null,
					},
				],
			};
		}
		if (path.startsWith('/announcements')) {
			return {
				headers: { get: () => '1' },
				json: async () => [
					{ id: 9, title: 'Bienvenue', content: 'Réunion mardi' },
				],
			};
		}
		if (path.startsWith('/me/memberships')) {
			const page = path.endsWith('page=1') ? 1 : 2;
			return {
				headers: { get: () => '2' },
				json: async () => [
					{
						start_date: `page${page}`,
						end_date: '',
						status: 'active',
						amount_cents: 0,
					},
				],
			};
		}
		if (path.startsWith('/me/dues')) {
			return {
				headers: { get: () => '1' },
				json: async () => [
					{
						amount_cents: 100,
						balance_cents: 0,
						status: 'payee',
						payments: [
							{
								id: 12,
								status: 'confirme',
								payment_date: '2027-01-01',
							},
						],
					},
				],
			};
		}
		if (path === '/payments/12/receipt') {
			return {
				number: 'R12',
				association: { name: 'Asso', address: '' },
				person: { first_name: '<Ada>', last_name: 'Doe' },
				amount_cents: 100,
				payment_date: '2027-01-01',
				method: 'cheque',
				reference: '123',
			};
		}
		throw new Error('Unexpected request: ' + path);
	});
	assert.ok(calls.every((call) => call.headers['X-WP-Nonce'] === 'nonce'));
	assert.ok(
		calls.some((call) =>
			call.url.endsWith('/me/memberships?per_page=50&page=2')
		)
	);
	assert.ok(
		descendants(root).some((node) => node.textContent?.includes('page2'))
	);
	assert.ok(
		descendants(root).some((node) => node.textContent?.includes('<Ada>'))
	);
	assert.ok(
		descendants(root).some((node) => node.textContent === 'Bienvenue')
	);
	assert.ok(
		descendants(root).some((node) =>
			node.textContent?.includes('Préparer — À faire')
		)
	);
	const receiptButton = descendants(root).find(
		(node) => node.tag === 'button' && node.textContent?.startsWith('Reçu')
	);
	receiptButton.listeners.click();
	await new Promise((resolve) => setImmediate(resolve));
	assert.ok(
		descendants(root).some((node) => node.textContent === 'Référence : 123')
	);
	assert.ok(
		descendants(root).some(
			(node) => node.textContent === 'Reçu R12' && node.focused
		)
	);
});

test('unlinked accounts never load personal histories', async () => {
	const calls = [];
	const root = await setup(async (request) => {
		calls.push(request.url);
		if (request.url.endsWith('/me/account-link')) {
			return [];
		}
		throw { code: 'asm_account_not_linked' };
	});
	assert.equal(calls.length, 2);
	assert.ok(
		descendants(root).some((node) =>
			node.textContent?.includes('aucune fiche adhérent')
		)
	);
});

test('pagination works with plain WordPress REST URLs', async () => {
	const calls = [];
	await setup(async (request) => {
		calls.push(request.url);
		if (request.url.endsWith('/me/account-link')) {
			return [];
		}
		if (request.url.endsWith('/me/profile')) {
			return { first_name: 'Ada', last_name: 'Doe', member_number: '1' };
		}
		if (request.url.endsWith('/public/membership-types')) {
			return [];
		}
		return { headers: { get: () => '0' }, json: async () => [] };
	}, 'https://example.org/?rest_route=/assomanager/v1');
	assert.ok(
		calls.includes(
			'https://example.org/?rest_route=/assomanager/v1/me/memberships&per_page=50&page=1'
		)
	);
});
