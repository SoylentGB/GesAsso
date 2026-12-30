import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { getSettings, patchSettings } from '../api';
import { ErrorNotice, Loading } from '../components/Feedback';
import MembershipTypesManager from '../components/MembershipTypesManager';
import ModulesList from '../components/ModulesList';
import PermissionsTable from '../components/PermissionsTable';
import SettingsPanel from '../components/SettingsPanel';
import useResource from '../components/useResource';
import {
	ASSOCIATION_FIELDS,
	CONTACT_FIELDS,
	FISCAL_FIELDS,
} from '../components/fields';
import { validateAssociation } from '../lib/validation.mjs';

function Review({ onBack }) {
	const { data, error, loading, reload } = useResource(getSettings);
	const [done, setDone] = useState(false);
	const [failure, setFailure] = useState(null);
	const [busy, setBusy] = useState(false);

	if (loading && !data) {
		return <Loading />;
	}
	if (error) {
		return <ErrorNotice error={error} onRetry={reload} />;
	}
	const missing = Object.keys(validateAssociation(data)).length > 0;

	const finish = async () => {
		setBusy(true);
		setFailure(null);
		try {
			await patchSettings({ 'installation.completed': true });
			setDone(true);
		} catch (caught) {
			setFailure(caught);
		} finally {
			setBusy(false);
		}
	};

	if (done) {
		return (
			<Notice status="success" isDismissible={false}>
				{__('L’installation est terminée.', 'assomanager')}{' '}
				<a href="admin.php?page=assomanager">
					{__('Aller au tableau de bord', 'assomanager')}
				</a>
			</Notice>
		);
	}

	return (
		<>
			{failure && <ErrorNotice error={failure} />}
			{missing && (
				<Notice status="warning" isDismissible={false}>
					{__(
						'Le nom et le courriel de l’association sont obligatoires pour terminer.',
						'assomanager'
					)}
				</Notice>
			)}
			<table className="widefat striped">
				<tbody>
					{[
						...ASSOCIATION_FIELDS,
						...CONTACT_FIELDS,
						...FISCAL_FIELDS,
					].map((field) => (
						<tr key={field.key}>
							<th scope="row">{field.label}</th>
							<td>{data[field.key] || '—'}</td>
						</tr>
					))}
				</tbody>
			</table>
			<p>
				<Button variant="secondary" onClick={onBack}>
					{__('Précédent', 'assomanager')}
				</Button>{' '}
				<Button
					variant="primary"
					onClick={finish}
					isBusy={busy}
					disabled={busy || missing}
				>
					{__('Terminer l’installation', 'assomanager')}
				</Button>
			</p>
		</>
	);
}

/** Seven-step installation wizard; each step is saved on its own so it can be resumed. */
export default function Setup() {
	const [step, setStep] = useState(0);
	const [types, setTypes] = useState([]);
	const next = () => setStep((current) => current + 1);
	const previous = () => setStep((current) => Math.max(0, current - 1));
	const save = __('Enregistrer et continuer', 'assomanager');
	const hasActiveType = types.some((type) => type.active);

	const steps = [
		{
			title: __('Identité', 'assomanager'),
			body: (
				<SettingsPanel
					fields={ASSOCIATION_FIELDS}
					submitLabel={save}
					onSaved={next}
				/>
			),
		},
		{
			title: __('Coordonnées', 'assomanager'),
			body: (
				<SettingsPanel
					fields={CONTACT_FIELDS}
					submitLabel={save}
					onSaved={next}
				/>
			),
		},
		{
			title: __('Exercice', 'assomanager'),
			body: (
				<SettingsPanel
					fields={FISCAL_FIELDS}
					submitLabel={save}
					onSaved={next}
				/>
			),
		},
		{
			title: __('Adhésions', 'assomanager'),
			body: (
				<>
					<MembershipTypesManager onChange={setTypes} />
					{!hasActiveType && (
						<Notice status="warning" isDismissible={false}>
							{__(
								'Créez au moins un type d’adhésion actif pour continuer.',
								'assomanager'
							)}
						</Notice>
					)}
					<p>
						<Button
							variant="primary"
							onClick={next}
							disabled={!hasActiveType}
						>
							{__('Continuer', 'assomanager')}
						</Button>
					</p>
				</>
			),
		},
		{
			title: __('Responsables', 'assomanager'),
			body: (
				<>
					<p>
						{__(
							'Droits de votre compte. Les droits des autres responsables se gèrent depuis les comptes WordPress.',
							'assomanager'
						)}
					</p>
					<PermissionsTable />
					<p>
						<Button variant="primary" onClick={next}>
							{__('Continuer', 'assomanager')}
						</Button>
					</p>
				</>
			),
		},
		{
			title: __('Modules', 'assomanager'),
			body: (
				<>
					<ModulesList />
					<p>
						<Button variant="primary" onClick={next}>
							{__('Continuer', 'assomanager')}
						</Button>
					</p>
				</>
			),
		},
		{
			title: __('Vérification', 'assomanager'),
			body: <Review onBack={previous} />,
		},
	];

	return (
		<>
			<ol aria-label={__('Étapes', 'assomanager')}>
				{steps.map((item, index) => (
					<li
						key={item.title}
						aria-current={index === step ? 'step' : undefined}
					>
						{index === step ? (
							<strong>{item.title}</strong>
						) : (
							item.title
						)}
					</li>
				))}
			</ol>
			<h2>{steps[step].title}</h2>
			{steps[step].body}
			{step > 0 && step < steps.length - 1 && (
				<p>
					<Button variant="tertiary" onClick={previous}>
						{__('Précédent', 'assomanager')}
					</Button>
				</p>
			)}
		</>
	);
}
