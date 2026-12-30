import { __ } from '@wordpress/i18n';
import { getPermissions } from '../api';
import { ErrorNotice, Loading } from './Feedback';
import useResource from './useResource';

const LABELS = {
	asm_manage_settings: __(
		'Configurer l’association et les modules',
		'assomanager'
	),
	asm_view_members: __('Voir les adhérents', 'assomanager'),
	asm_create_members: __('Créer des adhérents', 'assomanager'),
	asm_edit_members: __('Modifier des adhérents', 'assomanager'),
	asm_manage_memberships: __('Gérer les adhésions', 'assomanager'),
	asm_manage_payments: __('Gérer les paiements', 'assomanager'),
	asm_view_finances: __('Voir les finances', 'assomanager'),
	asm_manage_accounting: __('Gérer la comptabilité', 'assomanager'),
	asm_manage_documents: __('Gérer les documents', 'assomanager'),
};

/** Show the current user's effective AssoManager permissions. */
export default function PermissionsTable() {
	const { data, error, loading, reload } = useResource(getPermissions);
	if (loading) {
		return <Loading />;
	}
	if (error) {
		return <ErrorNotice error={error} onRetry={reload} />;
	}
	return (
		<table className="widefat striped">
			<thead>
				<tr>
					<th scope="col">{__('Droit', 'assomanager')}</th>
					<th scope="col">{__('Accordé', 'assomanager')}</th>
				</tr>
			</thead>
			<tbody>
				{Object.entries(data.permissions).map(
					([capability, granted]) => (
						<tr key={capability}>
							<td>{LABELS[capability] ?? capability}</td>
							<td>
								{granted
									? __('Oui', 'assomanager')
									: __('Non', 'assomanager')}
							</td>
						</tr>
					)
				)}
			</tbody>
		</table>
	);
}
