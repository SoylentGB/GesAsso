( function ( wp ) {
	const { apiFetch } = wp;
	const { __ } = wp.i18n;
	const caps = window.assomanagerAdmin || {};
	const root = document.getElementById( 'assomanager-admin' );
	const base = '/assomanager/v1';

	const key = () => 'ui-' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 10 );
	const money = ( cents ) => ( cents / 100 ).toFixed( 2 );

	// All values go through textContent, never innerHTML.
	function el( tag, text, attrs ) {
		const node = document.createElement( tag );
		if ( text !== undefined && text !== null ) {
			node.textContent = String( text );
		}
		Object.entries( attrs || {} ).forEach( ( [ name, value ] ) => node.setAttribute( name, value ) );
		return node;
	}

	function button( label, onClick ) {
		const node = el( 'button', label, { type: 'button', class: 'button' } );
		node.addEventListener( 'click', onClick );
		return node;
	}

	function table( headers, rows ) {
		const t = el( 'table', null, { class: 'widefat striped' } );
		const head = el( 'tr' );
		headers.forEach( ( h ) => head.appendChild( el( 'th', h ) ) );
		t.appendChild( el( 'thead' ) ).appendChild( head );
		const body = t.appendChild( el( 'tbody' ) );
		if ( ! rows.length ) {
			const tr = body.appendChild( el( 'tr' ) );
			tr.appendChild( el( 'td', __( 'Aucun élément.', 'assomanager' ), { colspan: headers.length } ) );
		}
		rows.forEach( ( cells ) => {
			const tr = body.appendChild( el( 'tr' ) );
			cells.forEach( ( cell ) => {
				const td = tr.appendChild( el( 'td' ) );
				td.appendChild( cell instanceof Node ? cell : document.createTextNode( String( cell ?? '' ) ) );
			} );
		} );
		return t;
	}

	function section( title ) {
		const s = root.appendChild( el( 'section', null, { style: 'margin-bottom:2em' } ) );
		s.appendChild( el( 'h2', title ) );
		return s;
	}

	function notify( message, error ) {
		const n = el( 'div', message, { class: 'notice ' + ( error ? 'notice-error' : 'notice-success' ), role: 'status', style: 'padding:8px 12px' } );
		root.prepend( n );
		setTimeout( () => n.remove(), 6000 );
	}

	const fail = ( error ) => notify( error && error.message ? error.message : __( 'Opération impossible.', 'assomanager' ), true );

	async function run( promise, success ) {
		try {
			await promise;
			await load();
			notify( success );
		} catch ( error ) {
			fail( error );
		}
	}

	const post = ( path, data ) => apiFetch( { path: base + path, method: 'POST', data } );

	function printReceipt( receipt ) {
		const win = window.open( '', '_blank' );
		if ( ! win ) {
			return;
		}
		const doc = win.document;
		doc.title = receipt.number;
		doc.body.appendChild( el( 'h1', receipt.association.name || '' ) );
		doc.body.appendChild( el( 'p', receipt.association.address || '' ) );
		doc.body.appendChild( el( 'h2', __( 'Reçu', 'assomanager' ) + ' ' + receipt.number ) );
		doc.body.appendChild( el( 'p', receipt.person.first_name + ' ' + receipt.person.last_name ) );
		doc.body.appendChild( el( 'p', money( receipt.amount_cents ) + ' — ' + receipt.payment_date ) );
	}

	function paymentActions( due ) {
		const actions = el( 'span' );
		if ( due.balance_cents > 0 && due.status !== 'annulee' ) {
			actions.appendChild( button( __( 'Enregistrer un paiement', 'assomanager' ), () => {
				const amount = window.prompt( __( 'Montant (en euros)', 'assomanager' ), money( due.balance_cents ) );
				const cents = Math.round( parseFloat( ( amount || '' ).replace( ',', '.' ) ) * 100 );
				if ( ! cents || cents < 1 ) {
					return;
				}
				const method = window.prompt( __( 'Moyen : especes, cheque ou virement', 'assomanager' ), 'cheque' );
				if ( method ) {
					run( post( '/dues/' + due.id + '/payments', { amount_cents: cents, method, payment_date: new Date().toISOString().slice( 0, 10 ), operation_key: key() } ), __( 'Paiement enregistré.', 'assomanager' ) );
				}
			} ) );
		}
		actions.appendChild( button( __( 'Détails', 'assomanager' ), async ( event ) => {
			event.target.disabled = true;
			try {
				const detail = await apiFetch( { path: base + '/dues/' + due.id } );
				detail.payments.filter( ( pay ) => pay.status === 'confirme' ).forEach( ( pay ) => {
					actions.appendChild( button( __( 'Reçu', 'assomanager' ) + ' ' + money( pay.amount_cents ), () => apiFetch( { path: base + '/payments/' + pay.id + '/receipt' } ).then( printReceipt ).catch( fail ) ) );
					actions.appendChild( button( __( 'Rembourser', 'assomanager' ) + ' ' + money( pay.amount_cents ), () => {
						if ( window.confirm( __( 'Confirmer le remboursement ?', 'assomanager' ) ) ) {
							run( post( '/payments/' + pay.id + '/refund', { operation_key: key() } ), __( 'Paiement remboursé.', 'assomanager' ) );
						}
					} ) );
				} );
			} catch ( error ) {
				fail( error );
			}
		} ) );
		return actions;
	}

	function accountActions( person ) {
		const actions = el( 'span' );
		if ( ! caps.canSettings ) {
			return actions;
		}
		const ask = () => {
			const id = parseInt( window.prompt( __( 'Identifiant du compte WordPress', 'assomanager' ), '' ), 10 );
			return id > 0 ? id : null;
		};
		actions.appendChild( button( __( 'Proposer une liaison', 'assomanager' ), () => {
			const id = ask();
			if ( id ) {
				run( post( '/members/' + person.id + '/account-link', { action: 'propose', wp_user_id: id } ), __( 'Proposition envoyée : le titulaire du compte doit la confirmer.', 'assomanager' ) );
			}
		} ) );
		actions.appendChild( button( __( 'Lier après vérification d’identité', 'assomanager' ), () => {
			const id = ask();
			if ( id && window.confirm( __( 'Confirmez-vous avoir vérifié l’identité du titulaire de ce compte ?', 'assomanager' ) ) ) {
				run( post( '/members/' + person.id + '/account-link', { action: 'verify', wp_user_id: id, identity_verified: true } ), __( 'Compte lié.', 'assomanager' ) );
			}
		} ) );
		return actions;
	}

	async function load() {
		root.replaceChildren();
		const dashboard = await apiFetch( { path: base + '/dashboard' } );
		const s = section( __( 'Tableau de bord', 'assomanager' ) );
		s.appendChild( table( [ __( 'Statut', 'assomanager' ), __( 'Adhésions', 'assomanager' ) ], Object.entries( dashboard.memberships || {} ) ) );
		if ( dashboard.dues ) {
			const d = dashboard.dues;
			s.appendChild( table(
				[ __( 'Attendu', 'assomanager' ), __( 'Encaissé', 'assomanager' ), __( 'Solde', 'assomanager' ), __( 'Cotisations en retard', 'assomanager' ) ],
				[ [ money( d.expected_cents ), money( d.paid_cents ), money( d.balance_cents ), d.overdue_count ] ]
			) );
		}

		const requests = await apiFetch( { path: base + '/memberships?status=demande&per_page=50' } );
		const r = section( __( 'Demandes d’adhésion', 'assomanager' ) );
		r.appendChild( table(
			[ __( 'Demande', 'assomanager' ), __( 'Début', 'assomanager' ), __( 'Actions', 'assomanager' ) ],
			requests.map( ( m ) => {
				const actions = el( 'span' );
				if ( caps.canMemberships ) {
					actions.appendChild( button( __( 'Accepter', 'assomanager' ), () => run( post( '/memberships/' + m.id + '/decision', { decision: 'accept', operation_key: key() } ), __( 'Demande acceptée.', 'assomanager' ) ) ) );
					actions.appendChild( button( __( 'Refuser', 'assomanager' ), () => run( post( '/memberships/' + m.id + '/decision', { decision: 'refuse', operation_key: key() } ), __( 'Demande refusée.', 'assomanager' ) ) ) );
				}
				return [ '#' + m.id, m.start_date, actions ];
			} )
		) );

		const people = await apiFetch( { path: base + '/members?per_page=50' } );
		const p = section( __( 'Personnes', 'assomanager' ) );
		p.appendChild( table(
			[ __( 'Nom', 'assomanager' ), __( 'Prénom', 'assomanager' ), __( 'E-mail', 'assomanager' ), __( 'Compte WordPress', 'assomanager' ) ],
			people.map( ( person ) => [ person.last_name, person.first_name, person.email, accountActions( person ) ] )
		) );

		if ( caps.canPayments ) {
			const dues = await apiFetch( { path: base + '/dues?per_page=50' } );
			const d = section( __( 'Cotisations et paiements', 'assomanager' ) );
			d.appendChild( table(
				[ __( 'Adhésion', 'assomanager' ), __( 'Montant', 'assomanager' ), __( 'Solde', 'assomanager' ), __( 'Statut', 'assomanager' ), __( 'Actions', 'assomanager' ) ],
				dues.map( ( due ) => [ '#' + due.membership_id, money( due.amount_cents ), money( due.balance_cents ), due.status, paymentActions( due ) ] )
			) );
		}
	}

	if ( root ) {
		load().catch( fail );
	}
}( window.wp ) );
