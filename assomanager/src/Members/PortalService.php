<?php
/**
 * Personal space of a person linked to the authenticated account.
 *
 * The owner is always resolved from the session, never from a request parameter.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use AssoManager\Audit\AuditLogger;

final class PortalService {
	private const CONTACT_FIELDS = array( 'email', 'phone', 'address' );

	/**
	 * Compose the service.
	 *
	 * @param PersonRepository   $people Person storage.
	 * @param MembershipService  $memberships Membership service.
	 * @param PaymentService     $payments Payment service.
	 * @param Transaction        $transaction Unit of work.
	 * @param Access             $access Identity of the acting user.
	 * @param AuditLogger        $audit Audit journal.
	 */
	public function __construct(
		private PersonRepository $people,
		private MembershipService $memberships,
		private PaymentService $payments,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit
	) {
	}

	/** @return array<string, mixed> */
	public function profile(): array {
		return PersonService::present( $this->owner() );
	}

	/**
	 * Change contact details only; identity and the account link stay untouched.
	 *
	 * @param array<mixed> $input email, phone and address.
	 * @return array<string, mixed>
	 */
	public function updateProfile( array $input ): array {
		$owner = $this->owner();
		$data  = PersonData::normalize( $input, self::CONTACT_FIELDS, true );
		if ( array() === $data ) {
			throw MembersException::invalid();
		}
		return $this->transaction->run(
			function () use ( $owner, $data ): array {
				$id = (int) $owner['id'];
				$this->people->update( $id, $data );
				$this->audit->record( 'person.update', $id );
				return PersonService::present( (array) $this->people->find( $id ) );
			}
		);
	}

	/**
	 * Own membership history.
	 *
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function memberships( int $page, int $per_page ): array {
		return $this->memberships->listFor( (int) $this->owner()['id'], $page, $per_page );
	}

	/**
	 * Own dues and associated payments.
	 *
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public function dues( int $page, int $per_page ): array {
		return $this->payments->duesFor( (int) $this->owner()['id'], $page, $per_page );
	}

	/** @return array<string, mixed> */
	public function due( int $id ): array {
		return $this->payments->ownDue( $id );
	}

	/**
	 * Request a renewal.
	 *
	 * @param array<mixed> $input type_id and start_date.
	 * @return array<string, mixed>
	 */
	public function renew( array $input ): array {
		return $this->memberships->renewFor( (int) $this->owner()['id'], $input );
	}

	/**
	 * The person linked to the acting account.
	 *
	 * @return array<string, mixed>
	 * @throws MembersException When anonymous or not linked.
	 */
	private function owner(): array {
		$user = $this->access->user();
		if ( $user <= 0 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		$person = $this->people->findByUser( $user );
		if ( null === $person ) {
			throw new MembersException( 'asm_account_not_linked', 403 );
		}
		return $person;
	}
}
