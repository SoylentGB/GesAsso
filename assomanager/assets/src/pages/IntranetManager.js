import {
	Button,
	Notice,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	archiveIntranetSpace,
	createAnnouncement,
	createIntranetSpace,
	createIntranetTask,
	getAnnouncements,
	getIntranetSpaces,
	getIntranetTasks,
	getPermissions,
	updateAnnouncement,
	updateIntranetTask,
} from '../api';
import { ErrorNotice, Loading } from '../components/Feedback';

export default function IntranetManager() {
	const [permissions, setPermissions] = useState(null);
	const [spaces, setSpaces] = useState([]);
	const [tasks, setTasks] = useState({});
	const [announcements, setAnnouncements] = useState([]);
	const [failure, setFailure] = useState(null);
	const [success, setSuccess] = useState('');
	const [busy, setBusy] = useState(false);
	const [refresh, setRefresh] = useState(0);
	const [space, setSpace] = useState({ name: '', description: '' });
	const [task, setTask] = useState({
		space_id: '',
		title: '',
		description: '',
		dueDate: '',
		responsibleUserId: '',
		participants: '',
	});
	const [announcement, setAnnouncement] = useState({
		space_id: '',
		title: '',
		content: '',
		status: 'brouillon',
	});

	useEffect(() => {
		let active = true;
		const load = async () => {
			try {
				const result = await getPermissions();
				const allowed = result.permissions;
				const [availableSpaces, availableAnnouncements] =
					await Promise.all([
						getIntranetSpaces(),
						allowed.asm_manage_communication
							? getAnnouncements()
							: [],
					]);
				const taskEntries = await Promise.all(
					allowed.asm_manage_intranet
						? availableSpaces.map(async (item) => [
								item.id,
								await getIntranetTasks(item.id),
							])
						: []
				);
				if (active) {
					setPermissions(allowed);
					setSpaces(availableSpaces);
					setAnnouncements(availableAnnouncements);
					setTasks(Object.fromEntries(taskEntries));
					setFailure(null);
				}
			} catch (error) {
				if (active) {
					setFailure(error);
				}
			}
		};
		load();
		return () => {
			active = false;
		};
	}, [refresh]);

	const run = async (action, message) => {
		setBusy(true);
		setFailure(null);
		setSuccess('');
		try {
			await action();
			setSuccess(message);
			setRefresh((value) => value + 1);
		} catch (error) {
			setFailure(error);
		} finally {
			setBusy(false);
		}
	};

	if (!permissions && !failure) {
		return <Loading />;
	}

	return (
		<>
			{failure && <ErrorNotice error={failure} />}
			{success && (
				<Notice status="success" isDismissible>
					{success}
				</Notice>
			)}
			{permissions?.asm_manage_intranet && (
				<>
					<h2>{__('Créer un espace', 'assomanager')}</h2>
					<form
						onSubmit={(event) => {
							event.preventDefault();
							run(
								() =>
									createIntranetSpace({
										...space,
										user_ids: (space.userIds || '')
											.split(',')
											.map((id) => Number(id.trim()))
											.filter(
												(id) =>
													Number.isInteger(id) &&
													id > 0
											),
									}),
								__('Espace créé.', 'assomanager')
							);
						}}
					>
						<TextControl
							label={__('Nom', 'assomanager')}
							value={space.name}
							onChange={(name) =>
								setSpace((current) => ({ ...current, name }))
							}
							required
						/>
						<TextareaControl
							label={__('Description', 'assomanager')}
							value={space.description}
							onChange={(description) =>
								setSpace((current) => ({
									...current,
									description,
								}))
							}
						/>
						<TextControl
							label={__(
								'Identifiants WordPress des membres autorisés, séparés par des virgules',
								'assomanager'
							)}
							value={space.userIds || ''}
							onChange={(userIds) =>
								setSpace((current) => ({ ...current, userIds }))
							}
						/>
						<Button variant="primary" type="submit" disabled={busy}>
							{__('Créer l’espace', 'assomanager')}
						</Button>
					</form>
					<h2>{__('Créer une tâche', 'assomanager')}</h2>
					{spaces.length ? (
						<form
							onSubmit={(event) => {
								event.preventDefault();
								run(
									() =>
										createIntranetTask({
											...task,
											space_id: Number(task.space_id),
											due_date: task.dueDate || null,
											responsible_user_id:
												task.responsibleUserId
													? Number(
															task.responsibleUserId
														)
													: null,
											participants: task.participants
												.split(',')
												.map((id) => Number(id.trim()))
												.filter(
													(id) =>
														Number.isInteger(id) &&
														id > 0
												),
											priority: 'normal',
											status: 'a_faire',
										}),
									__('Tâche créée.', 'assomanager')
								);
							}}
						>
							<label htmlFor="asm-intranet-task-space">
								{__('Espace', 'assomanager')}{' '}
								<select
									id="asm-intranet-task-space"
									value={task.space_id || spaces[0].id}
									onChange={(event) =>
										setTask((current) => ({
											...current,
											space_id: event.target.value,
										}))
									}
								>
									{spaces.map((item) => (
										<option key={item.id} value={item.id}>
											{item.name}
										</option>
									))}
								</select>
							</label>
							<TextControl
								label={__('Titre', 'assomanager')}
								value={task.title}
								onChange={(title) =>
									setTask((current) => ({
										...current,
										title,
									}))
								}
								required
							/>
							<TextareaControl
								label={__('Description', 'assomanager')}
								value={task.description}
								onChange={(description) =>
									setTask((current) => ({
										...current,
										description,
									}))
								}
							/>
							<TextControl
								label={__('Échéance', 'assomanager')}
								type="date"
								value={task.dueDate}
								onChange={(dueDate) =>
									setTask((current) => ({
										...current,
										dueDate,
									}))
								}
							/>
							<TextControl
								label={__(
									'Identifiant WordPress du responsable',
									'assomanager'
								)}
								type="number"
								min="1"
								value={task.responsibleUserId}
								onChange={(responsibleUserId) =>
									setTask((current) => ({
										...current,
										responsibleUserId,
									}))
								}
							/>
							<TextControl
								label={__(
									'Identifiants WordPress des participants, séparés par des virgules',
									'assomanager'
								)}
								value={task.participants}
								onChange={(participants) =>
									setTask((current) => ({
										...current,
										participants,
									}))
								}
							/>
							<Button
								variant="primary"
								type="submit"
								disabled={busy}
							>
								{__('Créer la tâche', 'assomanager')}
							</Button>
						</form>
					) : (
						<p>
							{__(
								'Créez un espace avant ses tâches.',
								'assomanager'
							)}
						</p>
					)}
					<h2>{__('Espaces et tâches', 'assomanager')}</h2>
					{spaces.map((item) => (
						<section key={item.id}>
							<h3>{item.name}</h3>
							<Button
								variant="secondary"
								isDestructive
								disabled={busy}
								onClick={() =>
									run(
										() => archiveIntranetSpace(item.id),
										__('Espace archivé.', 'assomanager')
									)
								}
							>
								{__('Archiver', 'assomanager')}
							</Button>
							<ul>
								{(tasks[item.id] || []).map((itemTask) => (
									<li key={itemTask.id}>
										{itemTask.title} —{' '}
										<select
											aria-label={__(
												'Statut de la tâche',
												'assomanager'
											)}
											value={itemTask.status}
											disabled={busy}
											onChange={(event) =>
												run(
													() =>
														updateIntranetTask(
															itemTask.id,
															{
																status: event
																	.target
																	.value,
															}
														),
													__(
														'Tâche mise à jour.',
														'assomanager'
													)
												)
											}
										>
											<option value="a_faire">
												{__('À faire', 'assomanager')}
											</option>
											<option value="en_cours">
												{__('En cours', 'assomanager')}
											</option>
											<option value="en_attente">
												{__(
													'En attente',
													'assomanager'
												)}
											</option>
											<option value="terminee">
												{__('Terminée', 'assomanager')}
											</option>
											<option value="annulee">
												{__('Annulée', 'assomanager')}
											</option>
										</select>
										{itemTask.due_date
											? ` — ${itemTask.due_date}`
											: ''}
									</li>
								))}
							</ul>
						</section>
					))}
				</>
			)}
			{permissions?.asm_manage_communication && (
				<>
					<h2>{__('Publier une annonce', 'assomanager')}</h2>
					<form
						onSubmit={(event) => {
							event.preventDefault();
							run(
								() =>
									createAnnouncement({
										...announcement,
										space_id: announcement.space_id
											? Number(announcement.space_id)
											: null,
									}),
								__('Annonce enregistrée.', 'assomanager')
							);
						}}
					>
						<TextControl
							label={__('Titre', 'assomanager')}
							value={announcement.title}
							onChange={(title) =>
								setAnnouncement((current) => ({
									...current,
									title,
								}))
							}
							required
						/>
						<TextareaControl
							label={__('Contenu', 'assomanager')}
							value={announcement.content}
							onChange={(content) =>
								setAnnouncement((current) => ({
									...current,
									content,
								}))
							}
							required
						/>
						<label htmlFor="asm-intranet-announcement-audience">
							{__('Audience', 'assomanager')}{' '}
							<select
								id="asm-intranet-announcement-audience"
								value={announcement.space_id}
								onChange={(event) =>
									setAnnouncement((current) => ({
										...current,
										space_id: event.target.value,
									}))
								}
							>
								<option value="">
									{__('Tous les membres', 'assomanager')}
								</option>
								{spaces.map((item) => (
									<option key={item.id} value={item.id}>
										{item.name}
									</option>
								))}
							</select>
						</label>
						<label htmlFor="asm-intranet-announcement-status">
							{__('État', 'assomanager')}{' '}
							<select
								id="asm-intranet-announcement-status"
								value={announcement.status}
								onChange={(event) =>
									setAnnouncement((current) => ({
										...current,
										status: event.target.value,
									}))
								}
							>
								<option value="brouillon">
									{__('Brouillon', 'assomanager')}
								</option>
								<option value="publiee">
									{__('Publiée', 'assomanager')}
								</option>
							</select>
						</label>
						<Button variant="primary" type="submit" disabled={busy}>
							{__('Enregistrer', 'assomanager')}
						</Button>
					</form>
					<h2>{__('Annonces', 'assomanager')}</h2>
					<ul>
						{announcements.map((item) => (
							<li key={item.id}>
								<strong>{item.title}</strong> — {item.status}{' '}
								<Button
									variant="secondary"
									disabled={busy}
									onClick={() =>
										run(
											() =>
												updateAnnouncement(item.id, {
													status:
														'publiee' ===
														item.status
															? 'retiree'
															: 'publiee',
												}),
											__(
												'Annonce mise à jour.',
												'assomanager'
											)
										)
									}
								>
									{'publiee' === item.status
										? __('Retirer', 'assomanager')
										: __('Publier', 'assomanager')}
								</Button>
							</li>
						))}
					</ul>
				</>
			)}
		</>
	);
}
