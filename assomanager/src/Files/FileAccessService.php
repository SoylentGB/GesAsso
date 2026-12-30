<?php
/**
 * Authorized access to private files.
 *
 * @package AssoManager
 */

namespace AssoManager\Files;

use AssoManager\Audit\AuditLogger;
use AssoManager\Security\AuthorizationServiceInterface;
use Closure;
use InvalidArgumentException;
use RuntimeException;

/**
 * Resolves, authorizes and opens downloadable files.
 */
final class FileAccessService {
	/**
	 * Registered types.
	 *
	 * @var array<string, array{action: string, resolve: Closure(int): ?PrivateFile}>
	 */
	private array $types = array();

	/**
	 * Compose the access checks.
	 *
	 * @param AuthorizationServiceInterface $authorization Default-deny authorization.
	 * @param FileStorageInterface          $storage Private storage.
	 * @param AuditLogger|null              $audit Audit journal when composed by Core.
	 */
	public function __construct( private AuthorizationServiceInterface $authorization, private FileStorageInterface $storage, private ?AuditLogger $audit = null ) {}

	/**
	 * Declare a downloadable resource type; duplicate registrations are rejected.
	 *
	 * @param string  $type Public type identifier.
	 * @param string  $action Authorization action with a registered resource policy.
	 * @param Closure $resolve Load a file by ID from trusted storage, or null when absent.
	 * @phpstan-param Closure(int): ?PrivateFile $resolve
	 * @return void
	 * @throws InvalidArgumentException When the type is invalid or already registered.
	 */
	public function register( string $type, string $action, Closure $resolve ): void {
		if ( strlen( $type ) > 191 || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $type ) || isset( $this->types[ $type ] ) ) {
			throw new InvalidArgumentException( 'Invalid or duplicate file type.' );
		}
		$this->types[ $type ] = array(
			'action'  => $action,
			'resolve' => $resolve,
		);
	}

	/**
	 * Check identity, authorization and state, then open the file. The caller closes the stream.
	 *
	 * @param int    $user_id Authenticated WordPress user ID.
	 * @param string $type Registered type.
	 * @param int    $id Resource ID.
	 * @return array{stream: resource, filename: string, mime_type: string, size: int}|null Null when absent or inaccessible.
	 * @throws RuntimeException When storage or audit fails.
	 */
	public function open( int $user_id, string $type, int $id ): ?array {
		if ( $user_id <= 0 || $id <= 0 || ! isset( $this->types[ $type ] ) ) {
			return null;
		}
		$file = ( $this->types[ $type ]['resolve'] )( $id );
		// A null resource would only check a capability, not access to this file.
		if ( null === $file || null === $file->resource || ! $this->authorization->can( $user_id, $this->types[ $type ]['action'], $file->resource ) || ! $file->available ) {
			return null;
		}
		if ( ! $this->storage->exists( $file->path ) ) {
			return null;
		}
		$metadata = $this->storage->metadata( $file->path );
		$this->audit?->record( 'file.download_attempt', $id );
		return array(
			'stream'    => $this->storage->read( $file->path ),
			'filename'  => $file->filename,
			'mime_type' => $metadata['mime_type'],
			'size'      => $metadata['size'],
		);
	}
}
