export const MAX_AMOUNT_CENTS = 100000000;
export const MAX_DURATION_MONTHS = 120;

/**
 * Parse a euro amount typed by a person into integer cents, never via floats.
 *
 * @param {string} input Amount such as "12", "12,5" or "12.50".
 * @return {number|null} Cents, or null when invalid.
 */
export function parseEuros(input) {
	const match = /^(\d{1,7})(?:[.,](\d{1,2}))?$/.exec(String(input).trim());
	if (!match) {
		return null;
	}
	const cents =
		Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));
	return cents <= MAX_AMOUNT_CENTS ? cents : null;
}

/**
 * @param {number} cents Integer amount in cents.
 * @return {string} Amount in euros with a decimal comma.
 */
export function formatEuros(cents) {
	const value = Number.isInteger(cents) ? cents : 0;
	return `${Math.floor(value / 100)},${String(value % 100).padStart(2, '0')}`;
}

export function isValidEmail(value) {
	return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value).trim());
}

/**
 * Validate the identity and contact details required to finish the wizard.
 *
 * @param {Object} values Association settings.
 * @return {Object} Map of field to error code.
 */
export function validateAssociation(values) {
	const errors = {};
	if (!String(values['association.name'] ?? '').trim()) {
		errors['association.name'] = 'required';
	}
	const email = String(values['association.email'] ?? '').trim();
	if (!email) {
		errors['association.email'] = 'required';
	} else if (!isValidEmail(email)) {
		errors['association.email'] = 'invalid';
	}
	return errors;
}

/**
 * Validate a month/day pair accepted by the Core ("MM-DD", leap day allowed).
 *
 * @param {string} value Fiscal year start.
 * @return {boolean} Whether it is a real calendar day.
 */
export function isValidFiscalStart(value) {
	const match = /^(\d{2})-(\d{2})$/.exec(String(value));
	if (!match) {
		return false;
	}
	const month = Number(match[1]);
	const day = Number(match[2]);
	return (
		month >= 1 &&
		month <= 12 &&
		day >= 1 &&
		day <= new Date(Date.UTC(2024, month, 0)).getUTCDate()
	);
}

/**
 * Validate a membership type form and convert it to the REST payload.
 *
 * @param {{label: string, amount: string, duration: string}} form Form values.
 * @return {{errors: Object, value: Object|null}} Errors by field, or the payload.
 */
export function validateMembershipType(form) {
	const errors = {};
	const label = String(form.label ?? '').trim();
	const cents = parseEuros(form.amount ?? '');
	const durationText = String(form.duration ?? '').trim();
	const duration = /^\d{1,3}$/.test(durationText)
		? Number(durationText)
		: NaN;
	if (!label || label.length > 191) {
		errors.label = 'invalid';
	}
	if (cents === null) {
		errors.amount = 'invalid';
	}
	if (!(duration >= 1 && duration <= MAX_DURATION_MONTHS)) {
		errors.duration = 'invalid';
	}
	if (Object.keys(errors).length) {
		return { errors, value: null };
	}
	return {
		errors,
		value: {
			label,
			default_amount_cents: cents,
			duration_months: duration,
		},
	};
}

/**
 * Keep only the changed keys among the allowed ones, so that PATCH requests
 * never send the nulls of unset settings.
 *
 * @param {Object}   values  Current form values.
 * @param {Object}   saved   Last saved values.
 * @param {string[]} allowed Keys managed by the form.
 * @return {Object} Partial payload.
 */
export function changedSettings(values, saved, allowed) {
	const patch = {};
	for (const key of allowed) {
		const value =
			typeof values[key] === 'string' ? values[key].trim() : values[key];
		if (value !== undefined && value !== null && value !== saved[key]) {
			patch[key] = value;
		}
	}
	return patch;
}
