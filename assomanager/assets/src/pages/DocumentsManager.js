import { Button, Notice } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	deactivateDocument,
	downloadDocument,
	getDocuments,
	uploadDocument,
} from '../api';
import { ErrorNotice, Loading } from '../components/Feedback';
import useResource from '../components/useResource';

export default function DocumentsManager() {
	const { data, error, loading, reload } = useResource(getDocuments);
	const [failure, setFailure] = useState(null);
	const [success, setSuccess] = useState(false);
	const [busy, setBusy] = useState(false);
	const [downloadFailure, setDownloadFailure] = useState(null);

	const submit = async (event) => {
		event.preventDefault();
		const target = event.currentTarget;
		setBusy(true);
		setFailure(null);
		setSuccess(false);
		const form = new FormData(target);
		form.set('access_user_ids', JSON.stringify(
			String(form.get('access_user_ids') || '')
				.split(',')
				.map((id) => Number(id.trim()))
				.filter((id) => Number.isInteger(id) && id > 0)
		));
		if (!form.get('owner_person_id')) {
			form.delete('owner_person_id');
		}
		if (!form.get('retain_until')) {
			form.delete('retain_until');
		}
		try {
			await uploadDocument(form);
			target.reset();
			setSuccess(true);
			reload();
		} catch (caught) {
			setFailure(caught);
		} finally {
			setBusy(false);
		}
	};

	const download = async (document) => {
		try {
			const blob = await downloadDocument(document.id);
			const url = URL.createObjectURL(blob);
			const link = window.document.createElement('a');
			link.href = url;
			link.download = document.file_name;
			link.click();
			window.setTimeout(() => URL.revokeObjectURL(url), 1000);
		} catch (caught) {
			setDownloadFailure(caught);
		}
	};

	const deactivate = async (document) => {
		try {
			await deactivateDocument(document.id);
			reload();
		} catch (caught) {
			setDownloadFailure(caught);
		}
	};

	if (loading && !data) {
		return <Loading />;
	}

	return (
		<>
			{error && <ErrorNotice error={error} onRetry={reload} />}
			{failure && <ErrorNotice error={failure} />}
			{downloadFailure && <ErrorNotice error={downloadFailure} />}
			{success && (
				<Notice status="success" isDismissible onRemove={() => setSuccess(false)}>
					{__('Document ajouté.', 'assomanager')}
				</Notice>
			)}
			<h2>{__('Ajouter un document privé', 'assomanager')}</h2>
			<form onSubmit={submit}>
				<label>
					{__('Fichier PDF, JPEG ou PNG (10 Mio maximum)', 'assomanager')}
					<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required />
				</label>
				<label>
					{__('Confidentialité', 'assomanager')}
					<select name="confidentiality" defaultValue="restricted">
						<option value="restricted">{__('Accès restreint', 'assomanager')}</option>
						<option value="personal">{__('Personnel', 'assomanager')}</option>
					</select>
				</label>
				<label>
					{__('Identifiant de la personne propriétaire (optionnel)', 'assomanager')}
					<input type="number" name="owner_person_id" min="1" />
				</label>
				<label>
					{__('Identifiants WordPress autorisés, séparés par des virgules', 'assomanager')}
					<input type="text" name="access_user_ids" />
				</label>
				<label>
					{__('Catégorie', 'assomanager')}
					<input type="text" name="category" maxLength="100" />
				</label>
				<label>
					{__('Dossier', 'assomanager')}
					<input type="text" name="folder" maxLength="191" />
				</label>
				<label>
					{__('Module', 'assomanager')}
					<input type="text" name="module" maxLength="64" />
				</label>
				<label>
					{__('Projet', 'assomanager')}
					<input type="text" name="project" maxLength="191" />
				</label>
				<label>
					{__('Section', 'assomanager')}
					<input type="text" name="section" maxLength="191" />
				</label>
				<label>
					{__('À conserver jusqu’au (indicatif)', 'assomanager')}
					<input type="date" name="retain_until" />
				</label>
				<Button variant="primary" type="submit" disabled={busy}>
					{__('Déposer le document', 'assomanager')}
				</Button>
			</form>
			<h2>{__('Documents accessibles', 'assomanager')}</h2>
			{!data?.length ? (
				<p>{__('Aucun document.', 'assomanager')}</p>
			) : (
				<table className="widefat striped">
					<thead>
						<tr>
							<th scope="col">{__('Nom', 'assomanager')}</th>
							<th scope="col">{__('Type', 'assomanager')}</th>
							<th scope="col">{__('Taille (octets)', 'assomanager')}</th>
							<th scope="col">{__('Catégorie', 'assomanager')}</th>
							<th>{__('Date UTC', 'assomanager')}</th>
							<th scope="col">{__('Actions', 'assomanager')}</th>
						</tr>
					</thead>
					<tbody>
						{data.map((document) => (
							<tr key={document.id}>
								<td>{document.file_name}</td>
								<td>{document.mime_type}</td>
								<td>{document.size_bytes}</td>
								<td>{document.category || '—'}</td>
								<td>{document.created_at}</td>
								<td>
									<Button variant="secondary" onClick={() => download(document)}>
										{__('Télécharger', 'assomanager')}
									</Button>
									<Button variant="link" disabled={busy} onClick={() => deactivate(document)}>
										{__('Rendre indisponible', 'assomanager')}
									</Button>
								</td>
							</tr>
						))}
					</tbody>
				</table>
			)}
		</>
	);
}
