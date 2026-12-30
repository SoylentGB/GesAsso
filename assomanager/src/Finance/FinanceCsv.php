<?php
/**
 * CSV export for simple financial movements.
 *
 * @package AssoManager
 */

namespace AssoManager\Finance;

use RuntimeException;

final class FinanceCsv {
	private const FIELDS = array(
		'transaction_date',
		'reference',
		'description',
		'direction',
		'amount_cents',
		'currency',
		'account_label',
		'category',
		'project',
		'section',
		'document_id',
	);

	/**
	 * Export movements in a spreadsheet-safe CSV format.
	 *
	 * @param list<array<string, mixed>> $transactions Movements in export order.
	 */
	public static function export( array $transactions ): string {
		$out = fopen( 'php://temp', 'r+' );
		if ( false === $out ) {
			throw new RuntimeException( 'Cannot create finance export.' );
		}
		fputcsv( $out, self::FIELDS, ',', '"', '' );
		foreach ( $transactions as $transaction ) {
			$line = array();
			foreach ( self::FIELDS as $field ) {
				$value  = (string) ( $transaction[ $field ] ?? '' );
				$line[] = 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
			}
			fputcsv( $out, $line, ',', '"', '' );
		}
		rewind( $out );
		$csv = (string) stream_get_contents( $out );
		fclose( $out );
		return $csv;
	}
}
