( function ( wp ) {
	const { apiFetch } = wp;
	const { __ } = wp.i18n;
	const root = document.getElementById( 'assomanager-portal' );
	const base = '/assomanager/v1';
	const STATUS = {
		demande: __( 'Demande en cours', 'assomanager' ),
		en_attente_paiement: __( 'En attente de paiement', 'assomanager' ),
		validee: __( 'Validée', 'assomanager' ),
		active: __( 'Active', 'assomanager' ),
		expiree: __( 'Expirée', 'assomanager' ),
		refusee: __( 'Refusée', 'assomanager' ),
		annulee: __( 'Annulée', 'assomanager' ),
		en_attente: __( 'À payer', 'assomanager' ),
		partielle: __( 'Partiellement payée', 'assomanager' ),
		payee: __( 'Payée', 'assomanager' ),
		en_retard: __( 'En retard', 'assomanager' ),
		remboursee: __( 'Remboursée', 'assomanager' ),
	};
	const label = ( status ) => STATUS[ status ] || status;
	const money = ( cents ) => ( cents / 100 ).toFixed( 2 ).replace( '.', ',' ) + ' €';

	// Values only ever reach the DOM through textContent.
	function el( tag, text, attrs ) {
		const node = document.createElement( tag );
		if ( text !== undefined && text !== null ) {
			node.textContent = String( text );
		}
		Object.entries( attrs || {} ).forEach( ( [ name, value ] ) => node.setAttribute( name, value ) );
		return node;
	}

	function button( text, onClick ) {
		const node = el( 'button', text, { type: 'button' } );
		node.addEventListener( 'click', onClick );
		return node;
	}

	function field( name, text, value, type ) {
		const wrap = el( 'p' );
		wrap.appendChild( el( 'label', text, { for: 'asm-' + name } ) );
		wrap.appendChild( document.createElement( 'br' ) );
		wrap.appendChild( el( 'input', null, { id: 'asm-' + name, name, type: type || 'text', value: value || '', autocomplete: 'off' } ) );
		return wrap;
	}

	function list( items, render, empty ) {
		if ( ! items.length ) {
			return el( 'p', empty );
		}
		const ul = el( 'ul', null, { style: 'padding-left:1.2em' } );
		items.forEach( ( item ) => ul.appendChild( render( item ) ) );
		return ul;
	}

	let notice;
	function notify( message, error ) {
		notice?.remove();
		notice = el( 'p', message, { role: error ? 'alert' : 'status', style: 'padding:.5em .8em;border:1px solid ' + ( error ? '#b32d2e' : '#2e7d32' ) } );
		root.prepend( notice );
	}
	const fail = ( error ) => notify( error && error.message ? error.message : __( 'Opération impossible.', 'assomanager' ), true );

	function section( title ) {
		const s = root.appendChild( el( 'section', null, { style: 'margin-bottom:2em' } ) );
		s.appendChild( el( 'h2', title ) );
		return s;
	}

	async function act( promise, success ) {
		try {
			await promise;
			await load();
			notify( success );
		} catch ( error ) {
			fail( error );
		}
	}

	function printReceipt( receipt ) {
		const win = window.open( '', '_blank' );
		if ( ! win ) {
			return;
		}
		const body = win.document.body;
		win.document.title = receipt.number;
		body.appendChild( el( 'h1', receipt.association.name || '' ) );
		body.appendChild( el( 'p', receipt.association.address || '' ) );
		body.appendChild( el( 'h2', __( 'Reçu', 'assomanager' ) + ' ' + receipt.number ) );
		body.appendChild( el( 'p', receipt.person.first_name + ' ' + receipt.person.last_name ) );
		body.appendChild( el( 'p', money( receipt.amount_cents ) + ' — ' + receipt.payment_date ) );
	}

	function renderLinks( links ) {
		if ( ! links.length ) {
			return;
		}
		const s = section( __( 'Proposition de liaison à votre compte', 'assomanager' ) );
		s.appendChild( el( 'p', __( 'Une association propose de lier une fiche adhérent à ce compte. Ne confirmez que si cette fiche est la vôtre.', 'assomanager' ) ) );
		links.forEach( ( link ) => s.appendChild( button( __( 'Confirmer la liaison', 'assomanager' ), () => act( apiFetch( { path: base + '/members/' + link.person_id + '/account-link', method: 'POST', data: { action: 'confirm' } } ), __( 'Compte lié.', 'assomanager' ) ) ) ) );
	}

	function renderProfile( profile ) {
		const s = section( __( 'Mon profil', 'assomanager' ) );
		s.appendChild( el( 'p', profile.first_name + ' ' + profile.last_name + ' — ' + profile.member_number ) );
		const form = el( 'form' );
		form.appendChild( field( 'email', __( 'E-mail', 'assomanager' ), profile.email, 'email' ) );
		form.appendChild( field( 'phone', __( 'Téléphone', 'assomanager' ), profile.phone, 'tel' ) );
		form.appendChild( field( 'address', __( 'Adresse', 'assomanager' ), profile.address ) );
		form.appendChild( el( 'button', __( 'Enregistrer mes coordonnées', 'assomanager' ), { type: 'submit' } ) );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			const data = Object.fromEntries( [ 'email', 'phone', 'address' ].map( ( name ) => [ name, form.elements[ name ].value ] ) );
			act( apiFetch( { path: base + '/me/profile', method: 'PATCH', data } ), __( 'Coordonnées enregistrées.', 'assomanager' ) );
		} );
		s.appendChild( form );
	}

	function renderMemberships( memberships ) {
		const s = section( __( 'Mes adhésions', 'assomanager' ) );
		s.appendChild( list( memberships, ( m ) => el( 'li', m.start_date + ' → ' + m.end_date + ' : ' + label( m.status ) + ' (' + money( m.amount_cents ) + ')' ), __( 'Aucune adhésion.', 'assomanager' ) ) );
	}

	function renderDues( dues ) {
		const s = section( __( 'Mes cotisations et reçus', 'assomanager' ) );
		s.appendChild( list( dues, ( due ) => {
			const li = el( 'li', money( due.amount_cents ) + ' — ' + label( due.status ) + ' — ' + __( 'solde', 'assomanager' ) + ' ' + money( due.balance_cents ) + ' ' );
			due.payments.filter( ( pay ) => pay.status === 'confirme' ).forEach( ( pay ) => li.appendChild( button( __( 'Reçu', 'assomanager' ) + ' ' + pay.payment_date, () => apiFetch( { path: base + '/payments/' + pay.id + '/receipt' } ).then( printReceipt ).catch( fail ) ) ) );
			return li;
		}, __( 'Aucune cotisation.', 'assomanager' ) ) );
	}

	function renderRenewal( types ) {
		const s = section( __( 'Renouveler mon adhésion', 'assomanager' ) );
		if ( ! types.length ) {
			s.appendChild( el( 'p', __( 'Aucun type d’adhésion n’est ouvert.', 'assomanager' ) ) );
			return;
		}
		const form = el( 'form' );
		const wrap = form.appendChild( el( 'p' ) );
		wrap.appendChild( el( 'label', __( 'Type d’adhésion', 'assomanager' ), { for: 'asm-type' } ) );
		wrap.appendChild( document.createElement( 'br' ) );
		const select = wrap.appendChild( el( 'select', null, { id: 'asm-type', name: 'type_id' } ) );
		types.forEach( ( t ) => select.appendChild( el( 'option', t.label + ' — ' + money( t.default_amount_cents ), { value: t.id } ) ) );
		form.appendChild( field( 'start_date', __( 'Début', 'assomanager' ), '', 'date' ) );
		form.appendChild( el( 'button', __( 'Demander le renouvellement', 'assomanager' ), { type: 'submit' } ) );
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			act( apiFetch( { path: base + '/me/memberships/renew', method: 'POST', data: { type_id: Number( select.value ), start_date: form.elements.start_date.value } } ), __( 'Demande de renouvellement envoyée.', 'assomanager' ) );
		} );
		s.appendChild( form );
	}

	async function load() {
		root.replaceChildren();
		const links = await apiFetch( { path: base + '/me/account-link' } );
		let profile;
		try {
			profile = await apiFetch( { path: base + '/me/profile' } );
		} catch ( error ) {
			renderLinks( links );
			if ( error.code === 'asm_account_not_linked' ) {
				root.appendChild( el( 'p', __( 'Ce compte n’est lié à aucune fiche adhérent. Contactez l’association pour demander la liaison.', 'assomanager' ) ) );
				return;
			}
			throw error;
		}
		const [ memberships, dues, types ] = await Promise.all( [
			apiFetch( { path: base + '/me/memberships?per_page=50' } ),
			apiFetch( { path: base + '/me/dues?per_page=50' } ),
			apiFetch( { path: base + '/public/membership-types' } ),
		] );
		renderProfile( profile );
		renderMemberships( memberships );
		renderDues( dues );
		renderRenewal( types );
	}

	if ( root ) {
		load().catch( fail );
	}
}( window.wp ) );
