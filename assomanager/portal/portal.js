(function (wp) {
	const { __, sprintf } = wp.i18n;
	document.querySelectorAll('.assomanager-portal').forEach((root, index) => {
		const base = root.dataset.restUrl.replace(/\/$/, '');
		const apiFetch = (options) => {
			const { path, ...request } = options;
			const [route, query] = path.split('?');
			return wp.apiFetch({
				...request,
				url:
					base +
					route +
					(query ? (base.includes('?') ? '&' : '?') + query : ''),
				headers: { 'X-WP-Nonce': root.dataset.nonce },
			});
		};
		const fieldId = (name) => 'asm-portal-' + index + '-' + name;
		const STATUS = {
			demande: __('Demande en cours', 'assomanager'),
			en_attente_paiement: __('En attente de paiement', 'assomanager'),
			validee: __('Validée', 'assomanager'),
			active: __('Active', 'assomanager'),
			expiree: __('Expirée', 'assomanager'),
			refusee: __('Refusée', 'assomanager'),
			annulee: __('Annulée', 'assomanager'),
			en_attente: __('À payer', 'assomanager'),
			partielle: __('Partiellement payée', 'assomanager'),
			payee: __('Payée', 'assomanager'),
			en_retard: __('En retard', 'assomanager'),
			remboursee: __('Remboursée', 'assomanager'),
		};
		const TASK_STATUS = {
			a_faire: __('À faire', 'assomanager'),
			en_cours: __('En cours', 'assomanager'),
			en_attente: __('En attente', 'assomanager'),
			terminee: __('Terminée', 'assomanager'),
			annulee: __('Annulée', 'assomanager'),
		};
		const label = (status) => STATUS[status] || status;
		const money = (cents) =>
			(cents / 100).toFixed(2).replace('.', ',') + ' €';

		// Values only ever reach the DOM through textContent.
		function el(tag, text, attrs) {
			const node = document.createElement(tag);
			if (text !== undefined && text !== null) {
				node.textContent = String(text);
			}
			Object.entries(attrs || {}).forEach(([name, value]) =>
				node.setAttribute(name, value)
			);
			return node;
		}

		function button(text, onClick) {
			const node = el('button', text, { type: 'button' });
			node.addEventListener('click', onClick);
			return node;
		}

		function field(name, text, value, type) {
			const wrap = el('p');
			wrap.appendChild(el('label', text, { for: fieldId(name) }));
			wrap.appendChild(document.createElement('br'));
			const attrs = {
				id: fieldId(name),
				name,
				type: type || 'text',
				value: value || '',
			};
			if (name === 'email' || name === 'phone') {
				attrs.autocomplete = name === 'phone' ? 'tel' : 'email';
			}
			if (name === 'start_date') {
				attrs.required = '';
			}
			wrap.appendChild(el('input', null, attrs));
			return wrap;
		}

		function list(items, render, empty) {
			if (!items.length) {
				return el('p', empty);
			}
			const ul = el('ul');
			items.forEach((item) => ul.appendChild(render(item)));
			return ul;
		}

		const notice = el('p', '', {
			role: 'status',
			'aria-live': 'polite',
			tabindex: '-1',
			class: 'asm-portal-notice',
		});
		const content = el('div');
		root.replaceChildren(notice, content);
		function notify(message, error) {
			notice.textContent = message;
			notice.className = 'asm-portal-notice' + (error ? ' is-error' : '');
		}
		const fail = (error) =>
			notify(
				error && error.message
					? error.message
					: __('Opération impossible.', 'assomanager'),
				true
			);

		function section(title) {
			const s = content.appendChild(el('section'));
			s.appendChild(el('h2', title));
			return s;
		}

		async function act(promise, success) {
			try {
				await promise;
				await load();
				notify(success);
				notice.focus();
			} catch (error) {
				fail(error);
			}
		}

		function showReceipt(receipt, target) {
			target.replaceChildren();
			const heading = target.appendChild(
				el(
					'h3',
					sprintf(
						/* translators: %s: receipt number. */
						__('Reçu %s', 'assomanager'),
						receipt.number
					),
					{
						tabindex: '-1',
					}
				)
			);
			target.appendChild(
				el(
					'p',
					receipt.association.name +
						' — ' +
						receipt.association.address
				)
			);
			target.appendChild(
				el(
					'p',
					receipt.person.first_name + ' ' + receipt.person.last_name
				)
			);
			target.appendChild(
				el(
					'p',
					money(receipt.amount_cents) +
						' — ' +
						receipt.payment_date +
						' — ' +
						receipt.method
				)
			);
			if (receipt.reference) {
				target.appendChild(
					el(
						'p',
						sprintf(
							/* translators: %s: payment reference. */
							__('Référence : %s', 'assomanager'),
							receipt.reference
						)
					)
				);
			}
			heading.focus();
		}

		function renderLinks(links) {
			if (!links.length) {
				return;
			}
			const s = section(
				__('Proposition de liaison à votre compte', 'assomanager')
			);
			s.appendChild(
				el(
					'p',
					__(
						'Une association propose de lier une fiche adhérent à ce compte. Ne confirmez que si cette fiche est la vôtre.',
						'assomanager'
					)
				)
			);
			links.forEach((link) =>
				s.appendChild(
					button(__('Confirmer la liaison', 'assomanager'), () =>
						act(
							apiFetch({
								path:
									'/members/' +
									link.person_id +
									'/account-link',
								method: 'POST',
								data: { action: 'confirm' },
							}),
							__('Compte lié.', 'assomanager')
						)
					)
				)
			);
		}

		function renderProfile(profile) {
			const s = section(__('Mon profil', 'assomanager'));
			s.appendChild(
				el(
					'p',
					profile.first_name +
						' ' +
						profile.last_name +
						' — ' +
						profile.member_number
				)
			);
			const form = el('form');
			form.appendChild(
				field(
					'email',
					__('E-mail', 'assomanager'),
					profile.email,
					'email'
				)
			);
			form.appendChild(
				field(
					'phone',
					__('Téléphone', 'assomanager'),
					profile.phone,
					'tel'
				)
			);
			form.appendChild(
				field('address', __('Adresse', 'assomanager'), profile.address)
			);
			form.appendChild(
				el('button', __('Enregistrer mes coordonnées', 'assomanager'), {
					type: 'submit',
				})
			);
			form.addEventListener('submit', (event) => {
				event.preventDefault();
				const data = Object.fromEntries(
					['email', 'phone', 'address'].map((name) => [
						name,
						form.elements[name].value,
					])
				);
				act(
					apiFetch({ path: '/me/profile', method: 'PATCH', data }),
					__('Coordonnées enregistrées.', 'assomanager')
				);
			});
			s.appendChild(form);
			s.appendChild(
				el(
					'a',
					__(
						'Modifier mon mot de passe dans WordPress',
						'assomanager'
					),
					{ href: root.dataset.profileUrl }
				)
			);
		}

		function renderMemberships(memberships) {
			const s = section(__('Mes adhésions', 'assomanager'));
			s.appendChild(
				list(
					memberships,
					(m) =>
						el(
							'li',
							m.start_date +
								' → ' +
								m.end_date +
								' : ' +
								label(m.status) +
								' (' +
								money(m.amount_cents) +
								')'
						),
					__('Aucune adhésion.', 'assomanager')
				)
			);
		}

		function renderDues(dues) {
			const s = section(__('Mes cotisations et reçus', 'assomanager'));
			s.appendChild(
				list(
					dues,
					(due) => {
						const li = el(
							'li',
							sprintf(
								/* translators: 1: amount, 2: status, 3: balance. */
								__('%1$s — %2$s — solde %3$s', 'assomanager'),
								money(due.amount_cents),
								label(due.status),
								money(due.balance_cents)
							) + ' '
						);
						due.payments
							.filter((pay) => pay.status === 'confirme')
							.forEach((pay) => {
								const receipt = el('div', null, {
									class: 'asm-portal-receipt',
								});
								li.appendChild(
									button(
										sprintf(
											/* translators: %s: payment date. */
											__('Reçu %s', 'assomanager'),
											pay.payment_date
										),
										() =>
											apiFetch({
												path:
													'/payments/' +
													pay.id +
													'/receipt',
											})
												.then((data) =>
													showReceipt(data, receipt)
												)
												.catch(fail)
									)
								);
								li.appendChild(receipt);
							});
						return li;
					},
					__('Aucune cotisation.', 'assomanager')
				)
			);
		}

		function renderIntranet(spaces, tasks, announcements) {
			const s = section(__('Intranet et annonces', 'assomanager'));
			s.appendChild(
				list(
					announcements,
					(item) => {
						const article = el('li');
						article.appendChild(el('h3', item.title));
						article.appendChild(el('p', item.content));
						return article;
					},
					__('Aucune annonce.', 'assomanager')
				)
			);
			spaces.forEach((space) => {
				const area = s.appendChild(el('section'));
				area.appendChild(el('h3', space.name));
				if (space.description) {
					area.appendChild(el('p', space.description));
				}
				area.appendChild(
					list(
						tasks[space.id] || [],
						(task) =>
							el(
								'li',
								task.title +
									' — ' +
									(TASK_STATUS[task.status] || task.status) +
									(task.due_date ? ' — ' + task.due_date : '')
							),
						__('Aucune tâche.', 'assomanager')
					)
				);
			});
		}

		function renderRenewal(types) {
			const s = section(__('Renouveler mon adhésion', 'assomanager'));
			if (!types.length) {
				s.appendChild(
					el(
						'p',
						__('Aucun type d’adhésion n’est ouvert.', 'assomanager')
					)
				);
				return;
			}
			const form = el('form');
			const wrap = form.appendChild(el('p'));
			wrap.appendChild(
				el('label', __('Type d’adhésion', 'assomanager'), {
					for: fieldId('type'),
				})
			);
			wrap.appendChild(document.createElement('br'));
			const select = wrap.appendChild(
				el('select', null, { id: fieldId('type'), name: 'type_id' })
			);
			types.forEach((t) =>
				select.appendChild(
					el(
						'option',
						t.label + ' — ' + money(t.default_amount_cents),
						{ value: t.id }
					)
				)
			);
			form.appendChild(
				field('start_date', __('Début', 'assomanager'), '', 'date')
			);
			form.appendChild(
				el('button', __('Demander le renouvellement', 'assomanager'), {
					type: 'submit',
				})
			);
			form.addEventListener('submit', (event) => {
				event.preventDefault();
				act(
					apiFetch({
						path: '/me/memberships/renew',
						method: 'POST',
						data: {
							type_id: Number(select.value),
							start_date: form.elements.start_date.value,
						},
					}),
					__('Demande de renouvellement envoyée.', 'assomanager')
				);
			});
			s.appendChild(form);
		}

		async function allPages(path) {
			const items = [];
			let page = 1;
			let totalPages;
			do {
				const response = await apiFetch({
					path:
						path +
						(path.includes('?') ? '&' : '?') +
						'per_page=50&page=' +
						page,
					parse: false,
				});
				items.push(...(await response.json()));
				totalPages =
					Number(response.headers.get('X-WP-TotalPages')) || 0;
				page++;
			} while (page <= totalPages);
			return items;
		}

		async function load() {
			content.replaceChildren();
			notify(__('Chargement…', 'assomanager'));
			const links = await apiFetch({ path: '/me/account-link' });
			let profile;
			try {
				profile = await apiFetch({ path: '/me/profile' });
			} catch (error) {
				renderLinks(links);
				if (error.code === 'asm_account_not_linked') {
					notify('');
					content.appendChild(
						el(
							'p',
							__(
								'Ce compte n’est lié à aucune fiche adhérent. Contactez l’association pour demander la liaison.',
								'assomanager'
							)
						)
					);
					return;
				}
				throw error;
			}
			const [memberships, dues, types] = await Promise.all([
				allPages('/me/memberships'),
				allPages('/me/dues'),
				apiFetch({ path: '/public/membership-types' }),
			]);
			const optionalMemberContent = async (path) => {
				try {
					return await allPages(path);
				} catch (error) {
					if (error && error.code === 'rest_forbidden') {
						return [];
					}
					throw error;
				}
			};
			const [spaces, announcements] = await Promise.all([
				optionalMemberContent('/intranet/spaces'),
				optionalMemberContent('/announcements'),
			]);
			const tasks = {};
			await Promise.all(
				spaces.map(async (space) => {
					tasks[space.id] = await allPages(
						'/intranet/tasks?space_id=' + space.id
					);
				})
			);
			notify('');
			renderProfile(profile);
			renderMemberships(memberships);
			renderDues(dues);
			renderIntranet(spaces, tasks, announcements);
			renderRenewal(types);
		}

		load().catch(fail);
	});
})(window.wp);
