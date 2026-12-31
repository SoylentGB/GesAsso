import { Button, Notice, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	cancelEvent,
	createEvent,
	getEventParticipants,
	getEvents,
	updateEvent,
} from '../api';
import { ErrorNotice, Loading } from '../components/Feedback';
import useResource from '../components/useResource';

const timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';

export default function EventsManager() {
	const { data, error, loading, reload } = useResource(getEvents);
	const [failure, setFailure] = useState(null);
	const [success, setSuccess] = useState(false);
	const [participants, setParticipants] = useState({});
	const [busy, setBusy] = useState(false);
	const [form, setForm] = useState({
		title: '',
		description: '',
		event_type: 'meeting',
		organizer: '',
		starts_at: '',
		ends_at: '',
		location: '',
		capacity: '',
		visibility: 'public',
		access_user_ids: '',
		document_ids: '',
	});

	const change = (field) => (value) =>
		setForm((current) => ({ ...current, [field]: value }));

	const submit = async (event) => {
		event.preventDefault();
		setBusy(true);
		setFailure(null);
		setSuccess(false);
		try {
			await createEvent({
				...form,
				starts_at: new Date(form.starts_at).toISOString(),
				ends_at: new Date(form.ends_at).toISOString(),
				timezone,
				capacity: form.capacity ? Number(form.capacity) : null,
				amount_cents: 0,
				currency: 'EUR',
				conditions: '',
				status: 'draft',
				access_user_ids:
					'private' === form.visibility
						? form.access_user_ids
								.split(',')
								.map((id) => Number(id.trim()))
								.filter((id) => Number.isInteger(id) && id > 0)
						: [],
				document_ids: [],
				...(form.document_ids
					? {
							document_ids: form.document_ids
								.split(',')
								.map((id) => Number(id.trim()))
								.filter((id) => Number.isInteger(id) && id > 0),
						}
					: {}),
			});
			setForm((current) => ({
				...current,
				title: '',
				description: '',
				organizer: '',
				starts_at: '',
				ends_at: '',
				location: '',
				capacity: '',
				access_user_ids: '',
				document_ids: '',
			}));
			setSuccess(true);
			reload();
		} catch (caught) {
			setFailure(caught);
		} finally {
			setBusy(false);
		}
	};

	const changeStatus = async (eventItem, status) => {
		setBusy(true);
		setFailure(null);
		try {
			if ('cancelled' === status) {
				await cancelEvent(eventItem.id);
			} else {
				await updateEvent(eventItem.id, { status });
			}
			reload();
		} catch (caught) {
			setFailure(caught);
		} finally {
			setBusy(false);
		}
	};

	const showParticipants = async (eventId) => {
		try {
			const attendees = await getEventParticipants(eventId);
			setParticipants((current) => ({
				...current,
				[eventId]: attendees,
			}));
		} catch (caught) {
			setFailure(caught);
		}
	};

	if (loading && !data) {
		return <Loading />;
	}

	return (
		<>
			{error && <ErrorNotice error={error} onRetry={reload} />}
			{failure && <ErrorNotice error={failure} />}
			{success && (
				<Notice status="success" isDismissible onRemove={() => setSuccess(false)}>
					{__('Événement enregistré comme brouillon.', 'assomanager')}
				</Notice>
			)}
			<h2>{__('Créer un événement', 'assomanager')}</h2>
			<form onSubmit={submit}>
				<TextControl
					label={__('Titre', 'assomanager')}
					value={form.title}
					onChange={change('title')}
					required
				/>
				<TextControl
					label={__('Description', 'assomanager')}
					value={form.description}
					onChange={change('description')}
				/>
				<TextControl
					label={__('Organisateur', 'assomanager')}
					value={form.organizer}
					onChange={change('organizer')}
					required
				/>
				<label>
					{__('Type', 'assomanager')}
					<select value={form.event_type} onChange={(e) => change('event_type')(e.target.value)}>
						<option value="meeting">{__('Réunion', 'assomanager')}</option>
						<option value="training">{__('Formation', 'assomanager')}</option>
						<option value="general_assembly">{__('Assemblée générale', 'assomanager')}</option>
						<option value="activity">{__('Activité', 'assomanager')}</option>
						<option value="outing">{__('Sortie', 'assomanager')}</option>
						<option value="public_event">{__('Manifestation', 'assomanager')}</option>
					</select>
				</label>
				<label>
					{__('Début', 'assomanager')}
					<input type="datetime-local" value={form.starts_at} onChange={(e) => change('starts_at')(e.target.value)} required />
				</label>
				<label>
					{__('Fin', 'assomanager')}
					<input type="datetime-local" value={form.ends_at} onChange={(e) => change('ends_at')(e.target.value)} required />
				</label>
				<TextControl
					label={__('Lieu', 'assomanager')}
					value={form.location}
					onChange={change('location')}
				/>
				<TextControl
					label={__('Capacité (facultative)', 'assomanager')}
					type="number"
					min="1"
					value={form.capacity}
					onChange={change('capacity')}
				/>
				<label>
					{__('Visibilité', 'assomanager')}
					<select value={form.visibility} onChange={(e) => change('visibility')(e.target.value)}>
						<option value="public">{__('Publique', 'assomanager')}</option>
						<option value="private">{__('Privée', 'assomanager')}</option>
					</select>
				</label>
				{form.visibility === 'private' && (
					<TextControl
						label={__('Identifiants WordPress autorisés, séparés par des virgules', 'assomanager')}
						value={form.access_user_ids}
						onChange={change('access_user_ids')}
					/>
				)}
				<TextControl
					label={__('Identifiants des documents accessibles, séparés par des virgules', 'assomanager')}
					value={form.document_ids}
					onChange={change('document_ids')}
				/>
				<Button variant="primary" type="submit" disabled={busy}>
					{__('Enregistrer le brouillon', 'assomanager')}
				</Button>
			</form>
			<h2>{__('Événements', 'assomanager')}</h2>
			{!data?.length ? (
				<p>{__('Aucun événement.', 'assomanager')}</p>
			) : (
				<table className="widefat striped">
					<thead>
						<tr>
							<th scope="col">{__('Titre', 'assomanager')}</th>
							<th scope="col">{__('Début (UTC)', 'assomanager')}</th>
							<th scope="col">{__('État', 'assomanager')}</th>
							<th scope="col">{__('Actions', 'assomanager')}</th>
						</tr>
					</thead>
					<tbody>
						{data.map((item) => (
							<tr key={item.id}>
								<td>{item.title}</td>
								<td>{item.starts_at_utc}</td>
								<td>{item.status}</td>
								<td>
									{item.status === 'draft' && (
										<Button variant="secondary" disabled={busy} onClick={() => changeStatus(item, 'published')}>
											{__('Publier', 'assomanager')}
										</Button>
									)}
									{item.status !== 'cancelled' && (
										<Button variant="secondary" disabled={busy} onClick={() => changeStatus(item, 'cancelled')}>
											{__('Annuler', 'assomanager')}
										</Button>
									)}
									<Button variant="link" onClick={() => showParticipants(item.id)}>
										{__('Participants', 'assomanager')}
									</Button>
									{participants[item.id] && (
										<ul>
											{participants[item.id].map((person) => (
												<li key={person.id}>{person.first_name} {person.last_name}</li>
											))}
										</ul>
									)}
								</td>
							</tr>
						))}
					</tbody>
				</table>
			)}
		</>
	);
}
