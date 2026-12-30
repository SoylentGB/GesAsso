<?php
/**
 * Verified link between a person and a WordPress account.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

use AssoManager\Audit\AuditLogger;

final class AccountLinkService {
	private const PROPOSAL_DAYS = 7;

	/** @var callable():string */
	private $today;

	/** @var callable(int):bool */
	private $user_exists;

	/**
	 * Compose the service.
	 *
	 * @param PersonRepository         $people Person storage.
	 * @param Transaction              $transaction Unit of work.
	 * @param Access                   $access Server-side authorization.
	 * @param AuditLogger              $audit Audit journal.
	 * @param callable(int):bool|null  $user_exists Whether a WordPress account exists.
	 * @param callable():string|null   $today Local WordPress date, YYYY-MM-DD.
	 */
	public function __construct(
		private PersonRepository $people,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit,
		?callable $user_exists = null,
		?callable $today = null
	) {
		$this->user_exists = $user_exists ?? static fn( int $id ): bool => false !== get_userdata( $id );
		$this->today       = $today ?? static fn(): string => wp_date( 'Y-m-d' );
	}

	/**
	 * Propose a link to a precise account; it grants no access until the account holder confirms.
	 *
	 * @param int $person_id Person ID.
	 * @param int $user_id Recipient account.
	 * @return array{status:string, expires_on:string}
	 */
	public function propose( int $person_id, int $user_id ): array {
		$this->access->require( 'asm_manage_settings' );
		return $this->transaction->run(
			function () use ( $person_id, $user_id ): array {
				$this->assertLinkable( $person_id, $user_id );
				$expires = gmdate( 'Y-m-d', strtotime( ( $this->today )() . ' +' . self::PROPOSAL_DAYS . ' days' ) );
				$this->people->saveProposal( $person_id, $user_id, $this->access->user(), $expires );
				$this->audit->record( 'account_link.propose', $person_id );
				return array( 'status' => 'proposed', 'expires_on' => $expires );
			}
		);
	}

	/**
	 * Link directly after the administrator verified the identity of the account holder.
	 *
	 * @param int $person_id Person ID.
	 * @param int $user_id Account to link.
	 * @return array{status:string}
	 */
	public function verify( int $person_id, int $user_id ): array {
		$this->access->require( 'asm_manage_settings' );
		return $this->transaction->run(
			function () use ( $person_id, $user_id ): array {
				$this->assertLinkable( $person_id, $user_id );
				$this->people->link( $person_id, $user_id );
				$this->people->deleteProposal( $person_id );
				$this->audit->record( 'account_link.verify', $person_id );
				return array( 'status' => 'linked' );
			}
		);
	}

	/**
	 * Confirm a proposal made to the authenticated account; anything else looks like an absent resource.
	 *
	 * @param int $person_id Person ID.
	 * @return array{status:string}
	 */
	public function confirm( int $person_id ): array {
		$user = $this->access->user();
		if ( $user <= 0 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		return $this->transaction->run(
			function () use ( $person_id, $user ): array {
				$person   = $this->people->find( $person_id, true );
				$proposal = $this->people->proposal( $person_id, true );
				if ( null === $person || null === $proposal || $user !== (int) $proposal['wp_user_id'] || (string) $proposal['expires_on'] < ( $this->today )() ) {
					throw MembersException::notFound();
				}
				$this->assertLinkable( $person_id, $user );
				$this->people->link( $person_id, $user );
				$this->people->deleteProposal( $person_id );
				$this->audit->record( 'account_link.confirm', $person_id );
				return array( 'status' => 'linked' );
			}
		);
	}

	/**
	 * Unexpired proposals addressed to the authenticated account, and nothing else.
	 *
	 * @return list<array{person_id:int, expires_on:string}>
	 */
	public function pending(): array {
		$user = $this->access->user();
		if ( $user <= 0 ) {
			throw new MembersException( 'rest_not_logged_in', 401 );
		}
		$today = ( $this->today )();
		return array_values( array_filter( $this->people->proposalsForUser( $user ), static fn( array $row ): bool => $row['expires_on'] >= $today ) );
	}

	/**
	 * Refuse a missing person or account, a linked person and an account already in use.
	 *
	 * @throws MembersException When the link is not possible.
	 */
	private function assertLinkable( int $person_id, int $user_id ): void {
		$person = $this->people->find( $person_id, true );
		if ( null === $person || $user_id < 1 || ! ( $this->user_exists )( $user_id ) ) {
			throw MembersException::notFound();
		}
		if ( null !== $person['wp_user_id'] ) {
			throw MembersException::conflict( 'asm_person_linked' );
		}
		if ( null !== $this->people->findByUser( $user_id ) ) {
			throw MembersException::conflict( 'asm_account_already_linked' );
		}
	}
}
