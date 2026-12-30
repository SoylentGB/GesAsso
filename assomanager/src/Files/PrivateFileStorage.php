<?php
/**
 * Local storage outside the public web directories.
 *
 * @package AssoManager
 */

namespace AssoManager\Files;

use finfo;
use InvalidArgumentException;
use RuntimeException;

// phpcs:disable WordPress.WP.AlternativeFunctions -- WP_Filesystem may use FTP and cannot guarantee exclusive, bounded, private writes.

/**
 * Filesystem implementation of the private storage contract.
 */
final class PrivateFileStorage implements FileStorageInterface {
	/** Allowed extensions and the MIME type their content must have. */
	public const DEFAULT_TYPES = array(
		'pdf'  => 'application/pdf',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
	);

	/** Default size limit: 10 MiB. */
	public const DEFAULT_MAX_SIZE = 10485760;

	private const SEGMENT = '[a-z0-9]+(?:[_-][a-z0-9]+)*';

	/**
	 * Configuration is only verified on first use, so an unconfigured site still boots.
	 *
	 * @param string|null           $root Existing private directory.
	 * @param array<int, string>    $public_directories Web-accessible directories the root must not overlap.
	 * @param array<string, string> $types Allowed lowercase extension => MIME type.
	 * @param int                   $max_size Maximum size in bytes.
	 */
	public function __construct(
		private ?string $root,
		private array $public_directories = array(),
		private array $types = self::DEFAULT_TYPES,
		private int $max_size = self::DEFAULT_MAX_SIZE
	) {}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $source_path Trusted server-side source.
	 * @param string $destination Relative "directory/name.ext".
	 * @return string
	 * @throws InvalidArgumentException When the path, type or size is refused.
	 * @throws RuntimeException When the storage is unavailable.
	 */
	public function store( string $source_path, string $destination ): string {
		$segments  = explode( '/', $destination );
		$name      = (string) array_pop( $segments );
		$extension = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( array() === $segments || preg_match( '/[\x00-\x1F\x7F\\\\]/', $name ) || ! isset( $this->types[ $extension ] ) ) {
			throw new InvalidArgumentException( 'Invalid file destination or type.' );
		}
		foreach ( $segments as $segment ) {
			if ( ! preg_match( '/^' . self::SEGMENT . '$/D', $segment ) ) {
				throw new InvalidArgumentException( 'Invalid file destination or type.' );
			}
		}
		// Stream wrappers (phar://, http://…) are never valid sources.
		if ( str_contains( $source_path, '://' ) || str_contains( $source_path, "\0" ) || ! is_file( $source_path ) || ! is_readable( $source_path ) ) {
			throw new InvalidArgumentException( 'Invalid source file.' );
		}
		$directory = $this->root();
		foreach ( $segments as $segment ) {
			$directory .= DIRECTORY_SEPARATOR . $segment;
			// phpcs:ignore WordPress.PHP.NoSilencedErrors -- A concurrent creation is checked and failures are reported.
			if ( is_link( $directory ) || ( ! is_dir( $directory ) && ! @mkdir( $directory, 0700 ) && ! is_dir( $directory ) ) ) {
				throw new RuntimeException( 'Cannot create private directory.' );
			}
		}

		$path      = implode( '/', $segments ) . '/' . bin2hex( random_bytes( 16 ) ) . '.' . $extension;
		$target    = $this->root() . DIRECTORY_SEPARATOR . $path;
		$temporary = $target . '.part';
		try {
			$this->copy( $source_path, $temporary );
			// Validate the private copy: the source may change after being checked.
			$size = filesize( $temporary );
			if ( false === $size || $size < 1 || $size > $this->max_size || $this->mime_type( $temporary ) !== $this->types[ $extension ] ) {
				throw new InvalidArgumentException( 'Refused file type or size.' );
			}
			if ( ! chmod( $temporary, 0600 ) || ! rename( $temporary, $target ) ) {
				throw new RuntimeException( 'Cannot save private file.' );
			}
		} finally {
			if ( is_file( $temporary ) ) {
				unlink( $temporary );
			}
		}
		return $path;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $path Stored path.
	 * @return bool
	 * @throws InvalidArgumentException When the path is invalid.
	 */
	public function exists( string $path ): bool {
		return null !== $this->resolve( $path );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $path Stored path.
	 * @return bool
	 * @throws InvalidArgumentException|RuntimeException When the path is invalid or deletion fails.
	 */
	public function delete( string $path ): bool {
		$file = $this->resolve( $path );
		if ( null === $file ) {
			return false;
		}
		if ( ! unlink( $file ) ) {
			throw new RuntimeException( 'Cannot delete private file.' );
		}
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $path Stored path.
	 * @return resource
	 * @throws RuntimeException When the file is missing or unreadable.
	 */
	public function read( string $path ) {
		$file   = $this->resolve( $path );
		$stream = null === $file ? false : fopen( $file, 'rb' );
		if ( false === $stream ) {
			throw new RuntimeException( 'Cannot read private file.' );
		}
		return $stream;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $path Stored path.
	 * @return array{mime_type: string, size: int}
	 * @throws RuntimeException When the file is missing or unreadable.
	 */
	public function metadata( string $path ): array {
		$file = $this->resolve( $path );
		$size = null === $file ? false : filesize( $file );
		if ( null === $file || false === $size ) {
			throw new RuntimeException( 'Cannot read private file.' );
		}
		return array(
			'mime_type' => $this->mime_type( $file ),
			'size'      => $size,
		);
	}

	/**
	 * Accept only the paths generated by store() and refuse links leading elsewhere.
	 *
	 * @param string $path Relative stored path.
	 * @return string|null Absolute path, or null when the file does not exist.
	 * @throws InvalidArgumentException When the path is invalid.
	 */
	private function resolve( string $path ): ?string {
		if ( ! preg_match( '~^(?:' . self::SEGMENT . '/)+[a-f0-9]{32}\.[a-z0-9]+$~D', $path ) ) {
			throw new InvalidArgumentException( 'Invalid file path.' );
		}
		$expected = $this->root() . DIRECTORY_SEPARATOR . str_replace( '/', DIRECTORY_SEPARATOR, $path );
		$actual   = realpath( $expected );
		if ( false === $actual ) {
			return null;
		}
		if ( $actual !== $expected || ! is_file( $actual ) ) {
			throw new InvalidArgumentException( 'Invalid file path.' );
		}
		return $actual;
	}

	/**
	 * Verify that the configured root exists and does not overlap a public directory.
	 *
	 * @return string Canonical root without trailing separator.
	 * @throws RuntimeException When the root is missing or unsafe.
	 */
	private function root(): string {
		$root = null === $this->root || '' === $this->root ? false : realpath( $this->root );
		if ( false === $root || ! is_dir( $root ) ) {
			throw new RuntimeException( 'Private file storage is not configured.' );
		}
		$root = rtrim( $root, DIRECTORY_SEPARATOR );
		foreach ( $this->public_directories as $directory ) {
			$public = '' === $directory ? false : realpath( $directory );
			if ( false === $public ) {
				continue;
			}
			$public = rtrim( $public, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			if ( str_starts_with( $root . DIRECTORY_SEPARATOR, $public ) || str_starts_with( $public, $root . DIRECTORY_SEPARATOR ) ) {
				throw new RuntimeException( 'Private file storage must be outside public directories.' );
			}
		}
		return $root;
	}

	/**
	 * Copy into a new file, reading at most one byte beyond the size limit.
	 *
	 * @param string $source Source file.
	 * @param string $target File which must not exist yet.
	 * @return void
	 * @throws RuntimeException When copying fails.
	 */
	private function copy( string $source, string $target ): void {
		$input  = fopen( $source, 'rb' );
		$output = false === $input ? false : fopen( $target, 'xb' );
		$copied = false === $input || false === $output ? false : stream_copy_to_stream( $input, $output, $this->max_size + 1 );
		if ( false !== $input ) {
			fclose( $input );
		}
		if ( false !== $output && ! fclose( $output ) ) {
			$copied = false;
		}
		if ( false === $copied ) {
			throw new RuntimeException( 'Cannot save private file.' );
		}
	}

	/**
	 * Detect the type from the content, never from client-provided values.
	 *
	 * @param string $file Absolute path.
	 * @return string
	 * @throws RuntimeException When detection fails.
	 */
	private function mime_type( string $file ): string {
		$type = ( new finfo( FILEINFO_MIME_TYPE ) )->file( $file );
		if ( false === $type ) {
			throw new RuntimeException( 'Cannot detect file type.' );
		}
		return $type;
	}
}
