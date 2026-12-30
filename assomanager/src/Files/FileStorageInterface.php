<?php
/**
 * Private file storage contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Files;

use InvalidArgumentException;
use RuntimeException;

/**
 * Storage performs no authorization: downloads must go through FileAccessService.
 */
interface FileStorageInterface {
	/**
	 * Validate and copy a file under a generated name. The source is left in place.
	 *
	 * @param string $source_path Server-side path chosen by trusted code, never by a client.
	 * @param string $destination Relative "directory/name.ext"; only the directory and extension are kept.
	 * @return string Relative path identifying the stored file.
	 * @throws InvalidArgumentException When the path, type or size is refused.
	 * @throws RuntimeException When the storage is unavailable.
	 */
	public function store( string $source_path, string $destination ): string;

	/**
	 * Check whether a stored file exists.
	 *
	 * @param string $path Path returned by store().
	 * @return bool
	 * @throws InvalidArgumentException When the path is invalid.
	 * @throws RuntimeException When the storage is unavailable.
	 */
	public function exists( string $path ): bool;

	/**
	 * Delete a stored file.
	 *
	 * @param string $path Path returned by store().
	 * @return bool False when there was no such file.
	 * @throws InvalidArgumentException When the path is invalid.
	 * @throws RuntimeException When the file cannot be deleted.
	 */
	public function delete( string $path ): bool;

	/**
	 * Open a stored file for reading; the caller closes the stream.
	 *
	 * @param string $path Path returned by store().
	 * @return resource
	 * @throws InvalidArgumentException When the path is invalid.
	 * @throws RuntimeException When the file is missing or unreadable.
	 */
	public function read( string $path );

	/**
	 * Describe a stored file.
	 *
	 * @param string $path Path returned by store().
	 * @return array{mime_type: string, size: int}
	 * @throws InvalidArgumentException When the path is invalid.
	 * @throws RuntimeException When the file is missing or unreadable.
	 */
	public function metadata( string $path ): array;
}
