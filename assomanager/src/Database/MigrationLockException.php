<?php
/**
 * Another runner is already updating the database.
 *
 * @package AssoManager
 */

namespace AssoManager\Database;

use RuntimeException;

final class MigrationLockException extends RuntimeException {
}
