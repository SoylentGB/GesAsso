<?php
/**
 * Versioned internal event contract.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use DateTimeImmutable;

interface EventInterface {
	/** @return string Stable identifier, preserved on redelivery. */
	public function getId(): string;

	/** @return string Documented event name. */
	public function getName(): string;

	/** @return int Payload contract version. */
	public function getVersion(): int;

	/** @return DateTimeImmutable Occurrence time in UTC. */
	public function getOccurredAt(): DateTimeImmutable;

	/** @return string Resource type, not a PHP class name. */
	public function getResourceType(): string;

	/** @return string Resource identifier. */
	public function getResourceId(): string;

	/** @return string Identifier shared by related operations. */
	public function getCorrelationId(): string;

	/** @return array<string, bool|float|int|string|null> Minimal, non-sensitive payload. */
	public function getData(): array;
}
