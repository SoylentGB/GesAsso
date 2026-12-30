import {
	Button,
	Notice,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getSettings, patchSettings } from '../api';
import {
	isValidEmail,
	isValidFiscalStart,
	changedSettings,
} from '../lib/validation.mjs';
import { ErrorNotice, Loading } from './Feedback';
import useResource from './useResource';

const ERRORS = {
	required: __('Ce champ est obligatoire.', 'assomanager'),
	invalid: __('La valeur saisie est invalide.', 'assomanager'),
};

function parseValue(field, value) {
	if (field.type !== 'number') {
		return value;
	}
	return value === '' ? null : Number(value);
}

function validate(fields, values) {
	const errors = {};
	for (const field of fields) {
		const value = values[field.key];
		const text = typeof value === 'string' ? value.trim() : value;
		if (field.required && !text) {
			errors[field.key] = 'required';
		} else if (!text && text !== 0) {
			continue;
		} else if (field.type === 'email' && !isValidEmail(text)) {
			errors[field.key] = 'invalid';
		} else if (
			field.key === 'general.fiscal_year_start' &&
			!isValidFiscalStart(text)
		) {
			errors[field.key] = 'invalid';
		} else if (
			field.type === 'number' &&
			!(Number.isInteger(text) && text > 0)
		) {
			errors[field.key] = 'invalid';
		}
	}
	return errors;
}

/**
 * Edit a subset of the Core settings with validation and a single save.
 *
 * @param {Object}                     props
 * @param {Object[]}                   props.fields      Field definitions.
 * @param {string}                     props.submitLabel Save button label.
 * @param {(settings: Object) => void} props.onSaved     Called with the saved settings.
 * @param {Object}                     props.extra       Additional settings saved together (for instance the completion flag).
 */
export default function SettingsPanel({
	fields,
	submitLabel,
	onSaved,
	extra = {},
}) {
	const { data, error, loading, reload } = useResource(getSettings);
	const [values, setValues] = useState({});
	const [errors, setErrors] = useState({});
	const [saving, setSaving] = useState(false);
	const [failure, setFailure] = useState(null);
	const [saved, setSaved] = useState(false);

	useEffect(() => {
		if (data) {
			setValues(data);
		}
	}, [data]);

	if (loading) {
		return <Loading />;
	}
	if (error) {
		return <ErrorNotice error={error} onRetry={reload} />;
	}

	const change = (field, value) => {
		setSaved(false);
		setValues((previous) => ({ ...previous, [field.key]: value }));
	};

	const submit = async (event) => {
		event.preventDefault();
		const found = validate(fields, values);
		setErrors(found);
		setFailure(null);
		if (Object.keys(found).length) {
			return;
		}
		const patch = {
			...changedSettings(
				values,
				data,
				fields.map((field) => field.key)
			),
			...extra,
		};
		setSaving(true);
		try {
			const result = Object.keys(patch).length
				? await patchSettings(patch)
				: data;
			setValues(result);
			setSaved(true);
			onSaved?.(result);
		} catch (caught) {
			setFailure(caught);
		} finally {
			setSaving(false);
		}
	};

	return (
		<form onSubmit={submit} noValidate>
			{failure && <ErrorNotice error={failure} />}
			{saved && (
				<Notice status="success" isDismissible={false}>
					{__('Enregistré.', 'assomanager')}
				</Notice>
			)}
			{fields.map((field) => {
				const message = errors[field.key]
					? ERRORS[errors[field.key]]
					: undefined;
				const common = {
					label: field.label,
					help: message ?? field.help,
					__nextHasNoMarginBottom: true,
				};
				if (field.type === 'toggle') {
					return (
						<ToggleControl
							key={field.key}
							{...common}
							checked={values[field.key] === true}
							onChange={(value) => change(field, value)}
						/>
					);
				}
				if (field.type === 'select') {
					return (
						<SelectControl
							key={field.key}
							{...common}
							__next40pxDefaultSize
							value={values[field.key] ?? ''}
							options={field.options}
							onChange={(value) => change(field, value)}
						/>
					);
				}
				return (
					<TextControl
						key={field.key}
						{...common}
						__next40pxDefaultSize
						type={
							field.type === 'number'
								? 'number'
								: (field.type ?? 'text')
						}
						required={field.required}
						aria-invalid={message ? true : undefined}
						value={values[field.key] ?? ''}
						onChange={(value) =>
							change(field, parseValue(field, value))
						}
					/>
				);
			})}
			<Button
				variant="primary"
				type="submit"
				isBusy={saving}
				disabled={saving}
			>
				{submitLabel}
			</Button>
		</form>
	);
}
