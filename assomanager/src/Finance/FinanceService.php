<?php
/**
 * Authorized finance operations and input validation.
 *
 * @package AssoManager
 */

namespace AssoManager\Finance;

use AssoManager\Audit\AuditLogger;
use AssoManager\Members\Access;
use AssoManager\Members\MembersException;
use AssoManager\Members\Transaction;
use DateTimeImmutable;

final class FinanceService {
	public const MAX_AMOUNT_CENTS = 100000000;
	private const ACCOUNT_TYPES   = array( 'banque', 'caisse', 'paiement', 'interne' );

	/** @var callable():string */
	private $today;

	/**
	 * @param callable():string|null $today Local WordPress date.
	 */
	public function __construct(
		private FinanceRepository $finance,
		private Transaction $transaction,
		private Access $access,
		private AuditLogger $audit,
		?callable $today = null
	) {
		$this->today = $today ?? static fn(): string => wp_date( 'Y-m-d' );
	}

	/** @return list<array<string, mixed>> */
	public function accounts(): array {
		$this->access->require( 'asm_manage_payments' );
		return $this->finance->accounts();
	}

	/** @param array<mixed> $input @return array<string, mixed> */
	public function createAccount( array $input ): array {
		$this->access->require( 'asm_manage_payments' );
		$data = $this->accountInput( $input );
		return $this->transaction->run(
			function () use ( $data ): array {
				$id = $this->finance->insertAccount( $data );
				$this->audit->record( 'finance.account.create', $id );
				foreach ( $this->finance->accounts() as $account ) {
					if ( $id === $account['id'] ) {
						return $account;
					}
				}
				throw new MembersException( 'asm_error', 500 );
			}
		);
	}

	/** Update the enabled state of an account. */
	public function setAccountActive( int $id, bool $active ): void {
		$this->access->require( 'asm_manage_payments' );
		if ( $id < 1 ) {
			throw MembersException::invalid();
		}
		$this->transaction->run(
			function () use ( $id, $active ): void {
				$this->finance->setAccountActive( $id, $active );
				$this->audit->record( 'finance.account.status', $id );
			}
		);
	}

	/** @return array{items:list<array<string, mixed>>,total:int} */
	public function transactions( int $page, int $per_page ): array {
		$this->access->require( 'asm_manage_payments' );
		if ( $page < 1 || $per_page < 1 || $per_page > 100 ) {
			throw MembersException::invalid();
		}
		return $this->finance->transactions( $page, $per_page );
	}

	/** @return array{year:int,currencies:list<array{currency:string,income_cents:int,expense_cents:int,net_cents:int}>,categories:list<array{currency:string,direction:string,category:string,movement_count:int,amount_cents:int}>} */
	public function annualSummary( int $year ): array {
		$this->access->require( 'asm_manage_payments' );
		$this->validateReportYear( $year );
		$totals     = array();
		$categories = array();
		foreach ( $this->finance->annualSummary( $year ) as $row ) {
			$currency = $row['currency'];
			if ( ! isset( $totals[ $currency ] ) ) {
				$totals[ $currency ] = array(
					'currency'      => $currency,
					'income_cents'  => 0,
					'expense_cents' => 0,
					'net_cents'     => 0,
				);
			}
			$key = 'recette' === $row['direction'] ? 'income_cents' : 'expense_cents';
			$totals[ $currency ][ $key ] += $row['amount_cents'];
			$totals[ $currency ]['net_cents'] += 'recette' === $row['direction'] ? $row['amount_cents'] : -$row['amount_cents'];
			$categories[] = array(
				'currency'       => $currency,
				'direction'      => $row['direction'],
				'category'       => $row['category'] ?? 'Sans catégorie',
				'movement_count' => $row['movement_count'],
				'amount_cents'   => $row['amount_cents'],
			);
		}
		return array(
			'year'       => $year,
			'currencies' => array_values( $totals ),
			'categories' => $categories,
		);
	}

	/** Export detailed movements for a calendar year as spreadsheet-safe CSV. */
	public function annualCsv( int $year ): string {
		$this->access->require( 'asm_manage_payments' );
		$this->validateReportYear( $year );
		return FinanceCsv::export( $this->finance->annualTransactions( $year ) );
	}

	/** @param array<mixed> $input @return array<string, mixed> */
	public function record( array $input ): array {
		$this->access->require( 'asm_manage_payments' );
		$data = $this->transactionInput( $input );
		return $this->transaction->run(
			function () use ( $data ): array {
				$id = $this->finance->insertManualTransaction( $data );
				$this->audit->record( 'finance.transaction.create', $id );
				$result = $this->finance->transaction( $id );
				if ( null !== $result ) {
					return $result;
				}
				throw new MembersException( 'asm_error', 500 );
			}
		);
	}

	private function validateReportYear( int $year ): void {
		$current_year = (int) substr( ( $this->today )(), 0, 4 );
		if ( $year < 1900 || $year > $current_year ) {
			throw MembersException::invalid();
		}
	}

	/** @param array<mixed> $input @return array<string, mixed> */
	private function accountInput( array $input ): array {
		$allowed = array( 'label', 'type', 'currency', 'opening_balance_cents', 'is_default' );
		if ( array_diff( array_keys( $input ), $allowed ) || ! isset( $input['label'], $input['type'], $input['currency'], $input['opening_balance_cents'] ) ) {
			throw MembersException::invalid();
		}
		$label   = $this->text( $input['label'], 191 );
		$type    = $input['type'];
		$currency = $input['currency'];
		$opening  = $input['opening_balance_cents'];
		$default  = $input['is_default'] ?? false;
		if ( '' === $label || ! is_string( $type ) || ! in_array( $type, self::ACCOUNT_TYPES, true ) || ! is_string( $currency ) || 1 !== preg_match( '/^[A-Z]{3}$/D', $currency ) || ! is_int( $opening ) || abs( $opening ) > self::MAX_AMOUNT_CENTS || ! is_bool( $default ) || ( $default && 'EUR' !== $currency ) ) {
			throw MembersException::invalid();
		}
		return array(
			'account_key'             => 'compte-' . bin2hex( random_bytes( 16 ) ),
			'label'                   => $label,
			'type'                    => $type,
			'currency'                => $currency,
			'opening_balance_cents'   => $opening,
			'active'                  => 1,
			'is_default'              => $default ? 1 : 0,
		);
	}

	/** @param array<mixed> $input @return array<string, mixed> */
	private function transactionInput( array $input ): array {
		$allowed = array( 'account_id', 'direction', 'amount_cents', 'transaction_date', 'reference', 'description', 'category', 'project', 'section', 'document_id' );
		if ( array_diff( array_keys( $input ), $allowed ) || ! isset( $input['account_id'], $input['direction'], $input['amount_cents'], $input['transaction_date'], $input['description'] ) ) {
			throw MembersException::invalid();
		}
		$account     = $input['account_id'];
		$direction   = $input['direction'];
		$amount      = $input['amount_cents'];
		$date        = $input['transaction_date'];
		$description = $this->text( $input['description'], 191 );
		if ( ! is_int( $account ) || $account < 1 || ! is_string( $direction ) || ! in_array( $direction, array( 'recette', 'depense' ), true ) || ! is_int( $amount ) || $amount < 1 || $amount > self::MAX_AMOUNT_CENTS || ! is_string( $date ) || ! $this->validDate( $date ) || $date > ( $this->today )() || '' === $description ) {
			throw MembersException::invalid();
		}
		$data = array(
			'account_id'       => $account,
			'direction'        => $direction,
			'amount_cents'     => $amount,
			'transaction_date' => $date,
			'reference'        => $this->optionalText( $input['reference'] ?? null, 100 ),
			'description'      => $description,
			'category'         => $this->optionalText( $input['category'] ?? null, 100 ),
			'project'          => $this->optionalText( $input['project'] ?? null, 191 ),
			'section'          => $this->optionalText( $input['section'] ?? null, 191 ),
			'document_id'      => $input['document_id'] ?? null,
		);
		if ( null !== $data['document_id'] && ( ! is_int( $data['document_id'] ) || $data['document_id'] < 1 ) ) {
			throw MembersException::invalid();
		}
		return $data;
	}

	private function validDate( string $date ): bool {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		return false !== $parsed && $parsed->format( 'Y-m-d' ) === $date;
	}

	private function text( mixed $value, int $max_length ): string {
		if ( ! is_string( $value ) || strlen( trim( $value ) ) > $max_length ) {
			throw MembersException::invalid();
		}
		return trim( sanitize_text_field( $value ) );
	}

	private function optionalText( mixed $value, int $max_length ): ?string {
		if ( null === $value || '' === $value ) {
			return null;
		}
		$text = $this->text( $value, $max_length );
		return '' === $text ? null : $text;
	}
}
