import { __ } from '@wordpress/i18n';

export const ASSOCIATION_FIELDS = [
	{
		key: 'association.name',
		label: __('Nom de l’association', 'assomanager'),
		required: true,
	},
	{ key: 'association.acronym', label: __('Sigle', 'assomanager') },
	{ key: 'association.rna', label: __('Numéro RNA', 'assomanager') },
	{ key: 'association.siret', label: __('SIRET', 'assomanager') },
];

export const CONTACT_FIELDS = [
	{
		key: 'association.email',
		label: __('Courriel de contact', 'assomanager'),
		type: 'email',
		required: true,
	},
	{ key: 'association.address', label: __('Adresse', 'assomanager') },
];

export const FISCAL_FIELDS = [
	{
		key: 'general.fiscal_year_start',
		label: __('Début de l’exercice (MM-JJ)', 'assomanager'),
		help: __(
			'Exemple : 01–01 pour un exercice calendaire, 09–01 pour une rentrée en septembre.',
			'assomanager'
		),
		pattern: 'fiscal',
	},
	{
		key: 'memberships.renewal_policy',
		label: __('Politique de renouvellement', 'assomanager'),
		type: 'select',
		options: [
			{ value: '', label: __('Non définie', 'assomanager') },
			{
				value: 'anniversary',
				label: __('À la date anniversaire', 'assomanager'),
			},
			{
				value: 'fiscal_year',
				label: __('À chaque exercice', 'assomanager'),
			},
		],
	},
];

export const GENERAL_FIELDS = [
	...FISCAL_FIELDS,
	{
		key: 'general.currency',
		label: __('Devise', 'assomanager'),
		help: __('EUR dans le MVP.', 'assomanager'),
	},
	{ key: 'general.timezone', label: __('Fuseau horaire', 'assomanager') },
	{ key: 'general.locale', label: __('Langue', 'assomanager') },
	{
		key: 'memberships.default_duration',
		label: __('Durée d’adhésion par défaut (mois)', 'assomanager'),
		type: 'number',
	},
	{
		key: 'security.retention_policy',
		label: __('Politique de conservation', 'assomanager'),
	},
	{
		key: 'security.audit_enabled',
		label: __('Journal d’audit activé', 'assomanager'),
		type: 'toggle',
	},
];
