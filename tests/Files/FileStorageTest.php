<?php
/**
 * Private storage and authorized access tests on a real temporary filesystem.
 *
 * @package AssoManager
 */

namespace AssoManager\Tests\Files;

require_once dirname( __DIR__ ) . '/Security/AuthorizationTest.php';

use AssoManager\Files\FileAccessService;
use AssoManager\Files\PrivateFile;
use AssoManager\Files\PrivateFileStorage;
use AssoManager\Security\AuthorizationService;
use AssoManager\Security\OwnerPolicy;
use AssoManager\Security\PermissionManager;
use AssoManager\Security\SecurityTestState;
use AssoManager\Security\SecurityTestUser;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Tests use the real filesystem without WordPress.

/**
 * Covers PrivateFileStorage and FileAccessService.
 */
final class FileStorageTest extends TestCase {
	/**
	 * Temporary directory.
	 *
	 * @var string
	 */
	private string $base;

	/**
	 * Storage under test.
	 *
	 * @var PrivateFileStorage
	 */
	private PrivateFileStorage $storage;

	/** Create isolated private and public directories. */
	protected function setUp(): void {
		$this->base = realpath( sys_get_temp_dir() ) . '/asmfiles_' . bin2hex( random_bytes( 8 ) );
		mkdir( $this->base . '/private', 0700, true );
		mkdir( $this->base . '/public' );
		file_put_contents( $this->base . '/source', "%PDF-1.4\n%%EOF\n" );
		$this->storage = new PrivateFileStorage( $this->base . '/private', array( $this->base . '/public' ) );
	}

	/** Remove the temporary directories. */
	protected function tearDown(): void {
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $this->base, RecursiveDirectoryIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $entries as $entry ) {
			if ( $entry->isDir() && ! $entry->isLink() ) {
				rmdir( $entry->getPathname() );
			} else {
				unlink( $entry->getPathname() );
			}
		}
		rmdir( $this->base );
	}

	/** Stored files get a generated private name. */
	public function test_stores_reads_and_deletes_under_a_generated_private_name(): void {
		$path = $this->storage->store( $this->base . '/source', 'receipts/2027/Reçu Dupont.PDF' );
		self::assertMatchesRegularExpression( '~^receipts/2027/[a-f0-9]{32}\.pdf$~D', $path );
		self::assertTrue( $this->storage->exists( $path ) );
		self::assertSame( 0600, fileperms( $this->base . '/private/' . $path ) & 0777 );
		self::assertSame(
			array(
				'mime_type' => 'application/pdf',
				'size'      => 15,
			),
			$this->storage->metadata( $path )
		);
		$stream = $this->storage->read( $path );
		self::assertSame( "%PDF-1.4\n%%EOF\n", stream_get_contents( $stream ) );
		fclose( $stream );
		self::assertTrue( $this->storage->delete( $path ) );
		self::assertFalse( $this->storage->delete( $path ) );
		self::assertFalse( $this->storage->exists( $path ) );
		$this->expectException( RuntimeException::class );
		$this->storage->read( $path );
	}

	/**
	 * Unsafe destinations and contents.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function refused_files(): array {
		return array(
			'parent traversal'  => array( '../escape.pdf', "%PDF-1.4\n" ),
			'nested traversal'  => array( 'docs/../../escape.pdf', "%PDF-1.4\n" ),
			'absolute path'     => array( '/tmp/escape.pdf', "%PDF-1.4\n" ),
			'backslash'         => array( 'docs/..\\escape.pdf', "%PDF-1.4\n" ),
			'null byte'         => array( "docs/a\0.pdf", "%PDF-1.4\n" ),
			'no directory'      => array( 'file.pdf', "%PDF-1.4\n" ),
			'extension'         => array( 'docs/file.php', "%PDF-1.4\n" ),
			'disguised content' => array( 'docs/file.pdf', '<?php echo 1;' ),
			'mismatched type'   => array( 'docs/file.png', "%PDF-1.4\n" ),
			'empty file'        => array( 'docs/file.pdf', '' ),
			'oversized file'    => array( 'docs/file.pdf', "%PDF-1.4\n" . str_repeat( 'a', 100 ) ),
		);
	}

	/**
	 * Refused files leave nothing behind.
	 *
	 * @param string $destination Requested destination.
	 * @param string $content Source content.
	 */
	#[DataProvider( 'refused_files' )]
	public function test_refuses_unsafe_files_without_leaving_data( string $destination, string $content ): void {
		file_put_contents( $this->base . '/source', $content );
		$storage = new PrivateFileStorage( $this->base . '/private', array(), PrivateFileStorage::DEFAULT_TYPES, 50 );
		try {
			$storage->store( $this->base . '/source', $destination );
			self::fail( 'Unsafe file accepted.' );
		} catch ( InvalidArgumentException $error ) {
			self::assertSame( array(), glob( $this->base . '/private/docs/*' ) );
		}
	}

	/** Stored paths cannot escape the root. */
	public function test_refuses_traversal_and_links_on_access(): void {
		foreach ( array( '../source', '/etc/passwd', 'docs/../../source' ) as $path ) {
			try {
				$this->storage->delete( $path );
				self::fail( 'Invalid path accepted.' );
			} catch ( InvalidArgumentException $error ) {
				self::assertFileExists( $this->base . '/source' );
			}
		}
		symlink( $this->base . '/public', $this->base . '/private/linked' );
		try {
			$this->storage->store( $this->base . '/source', 'linked/file.pdf' );
			self::fail( 'Linked directory accepted.' );
		} catch ( RuntimeException $error ) {
			self::assertSame( array(), glob( $this->base . '/public/*' ) );
		}
		$name = str_repeat( 'a', 32 ) . '.pdf';
		file_put_contents( $this->base . '/public/' . $name, 'public' );
		$this->expectException( InvalidArgumentException::class );
		$this->storage->read( 'linked/' . $name );
	}

	/** Unsafe roots are refused. */
	public function test_requires_a_configured_root_outside_public_directories(): void {
		$public = array( $this->base . '/public' );
		foreach ( array( null, '', $this->base . '/missing', $this->base . '/public', $this->base ) as $root ) {
			try {
				( new PrivateFileStorage( $root, $public ) )->store( $this->base . '/source', 'docs/file.pdf' );
				self::fail( 'Unsafe root accepted.' );
			} catch ( RuntimeException $error ) {
				self::assertDirectoryDoesNotExist( $this->base . '/public/docs' );
			}
		}
	}

	/** Downloads are denied by default. */
	public function test_download_access_is_denied_by_default(): void {
		SecurityTestState::$users = array(
			1 => new SecurityTestUser(),
			2 => new SecurityTestUser(),
		);
		$path                     = $this->storage->store( $this->base . '/source', 'docs/file.pdf' );
		$authorization            = new AuthorizationService( new PermissionManager() );
		$authorization->registerPolicy( 'documents.download', new OwnerPolicy( static fn( int $owner ): int => $owner ) );
		$files = new FileAccessService( $authorization, $this->storage );
		$files->register( 'document', 'documents.download', static fn( int $id ): ?PrivateFile => 9 === $id ? null : new PrivateFile( 8 === $id ? 'docs/' . str_repeat( '0', 32 ) . '.pdf' : $path, 'Reçu.pdf', 1, 6 !== $id ) );
		$files->register( 'unprotected', 'unknown.download', static fn(): PrivateFile => new PrivateFile( $path, 'file.pdf', 1, true ) );
		$files->register( 'capability', 'asm_manage_documents', static fn(): PrivateFile => new PrivateFile( $path, 'file.pdf', null, true ) );
		SecurityTestState::$users[1]->capabilities['asm_manage_documents'] = true;

		self::assertNull( $files->open( 0, 'document', 7 ), 'Anonymous.' );
		self::assertNull( $files->open( 3, 'document', 7 ), 'Unknown identity.' );
		self::assertNull( $files->open( 2, 'document', 7 ), 'Another user.' );
		self::assertNull( $files->open( 1, 'document', 6 ), 'Unavailable state.' );
		self::assertNull( $files->open( 1, 'document', 8 ), 'Missing file.' );
		self::assertNull( $files->open( 1, 'document', 9 ), 'Missing resource.' );
		self::assertNull( $files->open( 1, 'unknown', 7 ) );
		self::assertNull( $files->open( 1, 'unprotected', 7 ) );
		self::assertNull( $files->open( 1, 'capability', 7 ) );

		$file = $files->open( 1, 'document', 7 );
		self::assertNotNull( $file );
		self::assertSame( 'Reçu.pdf', $file['filename'] );
		self::assertSame( 'application/pdf', $file['mime_type'] );
		self::assertSame( "%PDF-1.4\n%%EOF\n", stream_get_contents( $file['stream'] ) );
		fclose( $file['stream'] );
		$this->expectException( InvalidArgumentException::class );
		$files->register( 'document', 'documents.download', static fn(): ?PrivateFile => null );
	}
}
