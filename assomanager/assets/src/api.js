import apiFetch from '@wordpress/api-fetch';

const NAMESPACE = '/assomanager/v1';

export const getSettings = () => apiFetch({ path: `${NAMESPACE}/settings` });

export const patchSettings = (data) =>
	apiFetch({ path: `${NAMESPACE}/settings`, method: 'PATCH', data });

export const getMembershipTypes = () =>
	apiFetch({ path: `${NAMESPACE}/membership-types` });

export const createMembershipType = (data) =>
	apiFetch({ path: `${NAMESPACE}/membership-types`, method: 'POST', data });

export const updateMembershipType = (id, data) =>
	apiFetch({
		path: `${NAMESPACE}/membership-types/${id}`,
		method: 'PATCH',
		data,
	});

export const getModules = () =>
	apiFetch({ path: `${NAMESPACE}/modules?per_page=100` });

export const setModuleEnabled = (id, enabled) =>
	apiFetch({
		path: `${NAMESPACE}/modules/${id}/${enabled ? 'activate' : 'deactivate'}`,
		method: 'POST',
	});

export const getStatus = () => apiFetch({ path: `${NAMESPACE}/system/status` });

export const getPermissions = () =>
	apiFetch({ path: `${NAMESPACE}/me/permissions` });

export const getEvents = () =>
	apiFetch({ path: `${NAMESPACE}/events?per_page=100` });

export const createEvent = (data) =>
	apiFetch({ path: `${NAMESPACE}/events`, method: 'POST', data });

export const updateEvent = (id, data) =>
	apiFetch({ path: `${NAMESPACE}/events/${id}`, method: 'PATCH', data });

export const cancelEvent = (id) =>
	apiFetch({ path: `${NAMESPACE}/events/${id}/cancel`, method: 'POST' });

export const getEventParticipants = (id) =>
	apiFetch({ path: `${NAMESPACE}/events/${id}/registrations` });

export const getDocuments = () =>
	apiFetch({ path: `${NAMESPACE}/documents?per_page=100` });

export const uploadDocument = (formData) =>
	apiFetch({ path: `${NAMESPACE}/documents`, method: 'POST', body: formData });

export const deactivateDocument = (id) =>
	apiFetch({ path: `${NAMESPACE}/documents/${id}`, method: 'DELETE' });

export const downloadDocument = (id) =>
	apiFetch({ path: `${NAMESPACE}/files/document/${id}`, parse: false }).then(
		(response) => response.blob()
	);
