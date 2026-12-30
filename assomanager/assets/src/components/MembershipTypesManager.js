import {
	Button,
	Notice,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	createMembershipType,
	getMembershipTypes,
	updateMembershipType,
} from '../api';
import { formatEuros, validateMembershipType } from '../lib/validation.mjs';
import { ErrorNotice, Loading } from './Feedback';
import useResource from './useResource';

const EMPTY = { label: '', amount: '0', duration: '12' };

/**
 * List, create and (de)activate membership types.
 *
 * @param {Object}                   props
 * @param {(list: Object[]) => void} props.onChange Called with the up-to-date list after each change.
 */
export default function MembershipTypesManager({ onChange }) {
	const { data, error, loading, reload } = useResource(getMembershipTypes);
	const [form, setForm] = useState(EMPTY);
	const [errors, setErrors] = useState({});
	const [failure, setFailure] = useState(null);
	const [busy, setBusy] = useState(false);

	useEffect(() => {
		if (data) {
			onChange?.(data);
		}
	}, [data, onChange]);

	if (loading && !data) {
		return <Loading />;
	}
	if (error) {
		return <ErrorNotice error={error} onRetry={reload} />;
	}

	const run = async (operation) => {
		setBusy(true);
		setFailure(null);
		try {
			await operation();
			reload();
			return true;
		} catch (caught) {
			setFailure(caught);
			return false;
		} finally {
			setBusy(false);
		}
	};

	const add = async (event) => {
		event.preventDefault();
		const result = validateMembershipType(form);
		setErrors(result.errors);
		if (
			result.value &&
			(await run(() => createMembershipType(result.value)))
		) {
			setForm(EMPTY);
		}
	};

	const message = (field) =>
		errors[field]
			? __('La valeur saisie est invalide.', 'assomanager')
			: undefined;

	return (
		<>
			{failure && <ErrorNotice error={failure} />}
			{data.length === 0 ? (
				<Notice status="warning" isDismissible={false}>
					{__('Aucun type d’adhésion n’est défini.', 'assomanager')}
				</Notice>
			) : (
				<table className="widefat striped">
					<thead>
						<tr>
							<th scope="col">{__('Libellé', 'assomanager')}</th>
							<th scope="col">
								{__('Montant (€)', 'assomanager')}
							</th>
							<th scope="col">
								{__('Durée (mois)', 'assomanager')}
							</th>
							<th scope="col">{__('Actif', 'assomanager')}</th>
						</tr>
					</thead>
					<tbody>
						{data.map((type) => (
							<tr key={type.id}>
								<td>{type.label}</td>
								<td>
									{formatEuros(type.default_amount_cents)}
								</td>
								<td>{type.duration_months}</td>
								<td>
									<ToggleControl
										__nextHasNoMarginBottom
										label={__('Actif', 'assomanager')}
										checked={type.active}
										disabled={busy}
										onChange={(active) =>
											run(() =>
												updateMembershipType(type.id, {
													active,
												})
											)
										}
									/>
								</td>
							</tr>
						))}
					</tbody>
				</table>
			)}
			<h3>{__('Ajouter un type d’adhésion', 'assomanager')}</h3>
			<form onSubmit={add} noValidate>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={__('Libellé', 'assomanager')}
					value={form.label}
					help={message('label')}
					onChange={(label) => setForm({ ...form, label })}
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={__(
						'Montant par défaut (€, 0 pour gratuit)',
						'assomanager'
					)}
					value={form.amount}
					help={message('amount')}
					onChange={(amount) => setForm({ ...form, amount })}
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={__('Durée (mois)', 'assomanager')}
					value={form.duration}
					help={message('duration')}
					onChange={(duration) => setForm({ ...form, duration })}
				/>
				<Button
					variant="secondary"
					type="submit"
					isBusy={busy}
					disabled={busy}
				>
					{__('Ajouter', 'assomanager')}
				</Button>
			</form>
		</>
	);
}
