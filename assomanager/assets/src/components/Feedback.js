import { Notice, Spinner } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

const MESSAGES = {
	rest_forbidden: __(
		'Vous n’avez pas les droits nécessaires.',
		'assomanager'
	),
	rest_not_logged_in: __(
		'Votre session a expiré. Reconnectez-vous.',
		'assomanager'
	),
	asm_invalid_settings: __('Un des paramètres est invalide.', 'assomanager'),
	asm_invalid_membership_type: __(
		'Le type d’adhésion est invalide.',
		'assomanager'
	),
	asm_module_conflict: __(
		'Les dépendances des modules empêchent cette opération.',
		'assomanager'
	),
};

/**
 * Convert a REST error into a user message without exposing server details.
 *
 * @param {?{code?: string}} error Error rejected by apiFetch.
 * @return {string} Message.
 */
export function errorMessage(error) {
	return (
		MESSAGES[error?.code] ??
		__(
			'Une erreur est survenue. Réessayez dans quelques instants.',
			'assomanager'
		)
	);
}

export function Loading() {
	return <Spinner aria-label={__('Chargement…', 'assomanager')} />;
}

export function ErrorNotice({ error, onRetry }) {
	return (
		<Notice
			status="error"
			isDismissible={false}
			actions={
				onRetry
					? [
							{
								label: __('Réessayer', 'assomanager'),
								onClick: onRetry,
							},
						]
					: []
			}
		>
			{errorMessage(error)}
		</Notice>
	);
}
