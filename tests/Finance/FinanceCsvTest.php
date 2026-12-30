<?php
/**
 * Spreadsheet-safe financial CSV exports.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Finance;

use AssoManager\Finance\FinanceCsv;
use PHPUnit\Framework\TestCase;

final class FinanceCsvTest extends TestCase {
	public function test_export_includes_columns_and_neutralizes_spreadsheet_formulas(): void {
		$csv = FinanceCsv::export(
			array(
				array(
					'transaction_date' => '2024-05-01',
					'reference'        => '=SUM(1,1)',
					'description'      => 'Cotisation',
					'direction'        => 'recette',
					'amount_cents'     => 2500,
					'currency'         => 'EUR',
					'account_label'    => '+Compte',
					'category'         => '@category',
				),
			)
		);
		$stream = fopen( 'php://temp', 'r+' );
		fwrite( $stream, $csv );
		rewind( $stream );
		$header = fgetcsv( $stream, 0, ',', '"', '' );
		$row    = fgetcsv( $stream, 0, ',', '"', '' );
		fclose( $stream );

		self::assertSame(
			array( 'transaction_date', 'reference', 'description', 'direction', 'amount_cents', 'currency', 'account_label', 'category', 'project', 'section', 'document_id' ),
			$header
		);
		self::assertSame( "'=SUM(1,1)", $row[1] );
		self::assertSame( "'+Compte", $row[6] );
		self::assertSame( "'@category", $row[7] );
		self::assertSame( '2500', $row[4] );
	}
}
