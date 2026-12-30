<?php
/**
 * CSV encoding and decoding of people, safe for spreadsheets.
 *
 * @package AssoManager
 */

namespace AssoManager\Members;

final class PeopleCsv {
	public const MAX_BYTES = 1048576;
	public const MAX_ROWS  = 1000;

	/**
	 * Export rows with spreadsheet formulas neutralized.
	 *
	 * @param list<array<string, mixed>> $people Person rows.
	 */
	public static function export( array $people ): string {
		$out = fopen( 'php://temp', 'r+' );
		if ( false === $out ) {
			throw new MembersException( 'asm_error', 500 );
		}
		fputcsv( $out, PersonData::FIELDS, ',', '"', '' );
		foreach ( $people as $person ) {
			$line = array();
			foreach ( PersonData::FIELDS as $field ) {
				$line[] = self::neutralize( (string) ( $person[ $field ] ?? '' ) );
			}
			fputcsv( $out, $line, ',', '"', '' );
		}
		rewind( $out );
		$csv = (string) stream_get_contents( $out );
		fclose( $out );
		return $csv;
	}

	/**
	 * Parse an UTF-8 CSV with the documented header; each row is validated independently.
	 *
	 * @param string $csv Raw content.
	 * @return list<array{line:int, data:array<string, string|null>|null, error:string|null}>
	 * @throws MembersException When the file as a whole is unacceptable.
	 */
	public static function parse( string $csv ): array {
		if ( strlen( $csv ) > self::MAX_BYTES || ! mb_check_encoding( $csv, 'UTF-8' ) ) {
			throw MembersException::invalid( 'asm_invalid_csv' );
		}
		$csv = preg_replace( '/^\xEF\xBB\xBF/', '', $csv ) ?? $csv;
		$in  = fopen( 'php://temp', 'r+' );
		if ( false === $in ) {
			throw new MembersException( 'asm_error', 500 );
		}
		fwrite( $in, $csv );
		rewind( $in );
		$header = fgetcsv( $in, 4096, ',', '"', '' );
		if ( PersonData::FIELDS !== $header ) {
			fclose( $in );
			throw MembersException::invalid( 'asm_invalid_csv' );
		}
		$rows = array();
		$line = 1;
		while ( false !== ( $cells = fgetcsv( $in, 4096, ',', '"', '' ) ) ) {
			++$line;
			if ( array( null ) === $cells ) {
				continue;
			}
			if ( count( $rows ) >= self::MAX_ROWS ) {
				fclose( $in );
				throw MembersException::invalid( 'asm_invalid_csv' );
			}
			if ( count( $cells ) !== count( PersonData::FIELDS ) ) {
				$rows[] = array( 'line' => $line, 'data' => null, 'error' => 'invalid_columns' );
				continue;
			}
			try {
				$rows[] = array( 'line' => $line, 'data' => PersonData::normalize( array_combine( PersonData::FIELDS, array_map( self::restore( ... ), $cells ) ) ), 'error' => null );
			} catch ( MembersException $error ) {
				$rows[] = array( 'line' => $line, 'data' => null, 'error' => 'invalid_values' );
			}
		}
		fclose( $in );
		return $rows;
	}

	/** Undo the export neutralization so a round trip is lossless. */
	private static function restore( ?string $value ): string {
		$value ??= '';
		return 1 === preg_match( "/^'[=+\\-@\t\r]/", $value ) ? substr( $value, 1 ) : $value;
	}

	private static function neutralize( string $value ): string {
		return 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}
}
