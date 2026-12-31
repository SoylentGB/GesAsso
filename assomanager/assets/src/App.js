import { Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { getSettings, getStatus } from './api';
import { ErrorNotice, Loading } from './components/Feedback';
import useResource from './components/useResource';
import MembershipTypesManager from './components/MembershipTypesManager';
import ModulesList from './components/ModulesList';
import PermissionsTable from './components/PermissionsTable';
import SettingsPanel from './components/SettingsPanel';
import {
	ASSOCIATION_FIELDS,
	CONTACT_FIELDS,
	GENERAL_FIELDS,
} from './components/fields';
import Setup from './pages/Setup';
import EventsManager from './pages/EventsManager';
import DocumentsManager from './pages/DocumentsManager';
import IntranetManager from './pages/IntranetManager';

export const SETUP_URL = 'admin.php?page=assomanager-setup';

function Dashboard() {
	const { data, error, loading, reload } = useResource(getSettings);
	if (loading) {
		return <Loading />;
	}
	if (error) {
		return <ErrorNotice error={error} onRetry={reload} />;
	}
	return data['installation.completed'] ? (
		<p>
			{__('Association configurée :', 'assomanager')}{' '}
			<strong>{data['association.name']}</strong>
		</p>
	) : (
		<Notice status="warning" isDismissible={false}>
			{__('La configuration initiale n’est pas terminée.', 'assomanager')}{' '}
			<a href={SETUP_URL}>
				{__('Lancer l’assistant d’installation', 'assomanager')}
			</a>
		</Notice>
	);
}

function Association() {
	return (
		<SettingsPanel
			fields={[...ASSOCIATION_FIELDS, ...CONTACT_FIELDS]}
			submitLabel={__('Enregistrer', 'assomanager')}
		/>
	);
}

function Settings() {
	return (
		<SettingsPanel
			fields={GENERAL_FIELDS}
			submitLabel={__('Enregistrer', 'assomanager')}
		/>
	);
}

function Users() {
	return (
		<>
			<p>{__('Vos droits AssoManager effectifs :', 'assomanager')}</p>
			<PermissionsTable />
			<p>
				<a href="users.php">
					{__('Gérer les comptes WordPress', 'assomanager')}
				</a>
			</p>
		</>
	);
}

function Tools() {
	return (
		<p>
			{__(
				'Aucun outil n’est disponible dans cette version.',
				'assomanager'
			)}{' '}
			<a href={SETUP_URL}>
				{__('Relancer l’assistant d’installation', 'assomanager')}
			</a>
		</p>
	);
}

function Status() {
	const { data, error, loading, reload } = useResource(getStatus);
	if (loading) {
		return <Loading />;
	}
	if (error) {
		return <ErrorNotice error={error} onRetry={reload} />;
	}
	return (
		<table className="widefat striped">
			<tbody>
				<tr>
					<th scope="row">{__('Version du Core', 'assomanager')}</th>
					<td>{data.version}</td>
				</tr>
				<tr>
					<th scope="row">
						{__('Version du schéma', 'assomanager')}
					</th>
					<td>{data.schema_version}</td>
				</tr>
			</tbody>
		</table>
	);
}

const PAGES = {
	assomanager: Dashboard,
	'assomanager-setup': Setup,
	'assomanager-association': Association,
	'assomanager-memberships': MembershipTypesManager,
	'assomanager-modules': ModulesList,
	'assomanager-users': Users,
	'assomanager-settings': Settings,
	'assomanager-tools': Tools,
	'assomanager-status': Status,
	'assomanager-events': EventsManager,
	'assomanager-documents': DocumentsManager,
	'assomanager-intranet': IntranetManager,
	'assomanager-communication': IntranetManager,
};

export default function App({ page }) {
	const Page = PAGES[page] ?? Dashboard;
	return <Page />;
}
