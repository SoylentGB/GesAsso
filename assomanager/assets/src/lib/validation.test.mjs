import assert from 'node:assert/strict';
import { test } from 'node:test';
import {
	changedSettings,
	formatEuros,
	isValidFiscalStart,
	parseEuros,
	validateAssociation,
	validateMembershipType,
} from './validation.mjs';

test('euro amounts become exact integer cents', () => {
	assert.equal(parseEuros('12'), 1200);
	assert.equal(parseEuros('12,5'), 1250);
	assert.equal(parseEuros('0.07'), 7);
	assert.equal(parseEuros('-1'), null);
	assert.equal(parseEuros('1,234'), null);
	assert.equal(parseEuros(''), null);
	assert.equal(parseEuros('1000001'), null);
	assert.equal(formatEuros(1205), '12,05');
});

test('fiscal year start must be a real day', () => {
	assert.equal(isValidFiscalStart('09-01'), true);
	assert.equal(isValidFiscalStart('02-29'), true);
	assert.equal(isValidFiscalStart('02-30'), false);
	assert.equal(isValidFiscalStart('13-01'), false);
});

test('name and valid email are required to finish', () => {
	assert.deepEqual(validateAssociation({}), {
		'association.name': 'required',
		'association.email': 'required',
	});
	assert.deepEqual(
		validateAssociation({
			'association.name': 'A',
			'association.email': 'x',
		}),
		{ 'association.email': 'invalid' }
	);
	assert.deepEqual(
		validateAssociation({
			'association.name': 'A',
			'association.email': 'a@b.fr',
		}),
		{}
	);
});

test('membership types are validated and converted', () => {
	assert.deepEqual(
		validateMembershipType({
			label: ' Adulte ',
			amount: '15',
			duration: '12',
		}),
		{
			errors: {},
			value: {
				label: 'Adulte',
				default_amount_cents: 1500,
				duration_months: 12,
			},
		}
	);
	assert.equal(
		validateMembershipType({
			label: 'Gratuit',
			amount: '0',
			duration: '12',
		}).value.default_amount_cents,
		0
	);
	const { errors, value } = validateMembershipType({
		label: '',
		amount: 'x',
		duration: '0',
	});
	assert.equal(value, null);
	assert.deepEqual(Object.keys(errors), ['label', 'amount', 'duration']);
});

test('only changed non-null settings are sent', () => {
	assert.deepEqual(
		changedSettings(
			{ a: ' x ', b: 'same', c: null, d: false },
			{ a: null, b: 'same', c: null, d: true },
			['a', 'b', 'c', 'd']
		),
		{ a: 'x', d: false }
	);
});
