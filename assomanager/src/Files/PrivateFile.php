<?php
/**
 * Server-resolved downloadable file.
 *
 * @package AssoManager
 */

namespace AssoManager\Files;

/**
 * Immutable description returned by a module resolver.
 */
final class PrivateFile {
	/**
	 * Build the description from trusted storage, never from request values.
	 *
	 * @param string $path Path returned by the storage.
	 * @param string $filename Name offered to the user.
	 * @param mixed  $resource Resource passed to the authorization policy.
	 * @param bool   $available Whether the resource state permits downloads.
	 */
	public function __construct(
		public readonly string $path,
		public readonly string $filename,
		public readonly mixed $resource,
		public readonly bool $available
	) {}
}
