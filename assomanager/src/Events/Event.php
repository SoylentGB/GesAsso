<?php
/**
 * Immutable internal event envelope.
 *
 * @package AssoManager
 */

namespace AssoManager\Events;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class Event implements EventInterface {
	/** @var array<string, bool|float|int|string|null> */
	private readonly array $data;

	private readonly DateTimeImmutable $occurred_at;

	/**
	 * Reconstitute an event without changing its identity or occurrence time.
	 *
	 * @param string            $id Stable event identifier.
	 * @param string            $name Documented event name.
	 * @param int               $version Payload contract version.
	 * @param DateTimeImmutable $occurred_at Occurrence time.
	 * @param string            $resource_type Resource type.
	 * @param string            $resource_id Resource identifier.
	 * @param string            $correlation_id Correlation identifier.
	 * @param array             $data Minimal payload, validated at runtime.
	 * @phpstan-param array<array-key, mixed> $data
	 * @throws InvalidArgumentException When metadata or payload is invalid.
	 */
	public function __construct(
		private readonly string $id,
		private readonly string $name,
		private readonly int $version,
		DateTimeImmutable $occurred_at,
		private readonly string $resource_type,
		private readonly string $resource_id,
		private readonly string $correlation_id,
		array $data = array()
	) {
		foreach ( array( $id, $resource_type, $resource_id, $correlation_id ) as $identifier ) {
			if ( '' === trim( $identifier ) || strlen( $identifier ) > 191 ) {
				throw new InvalidArgumentException( 'Event identifiers must contain between 1 and 191 bytes.' );
			}
		}
		if ( ! preg_match( '/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D', $name ) || strlen( $name ) > 191 || $version < 1 ) {
			throw new InvalidArgumentException( 'Invalid event name or version.' );
		}
		$payload = array();
		foreach ( $data as $key => $value ) {
			if ( ! is_string( $key ) || ( null !== $value && ! is_scalar( $value ) ) || ( is_float( $value ) && ! is_finite( $value ) ) ) {
				throw new InvalidArgumentException( 'Event payload must contain named, finite scalar values or null.' );
			}
			$payload[ $key ] = $value;
		}
		$this->data        = $payload;
		$this->occurred_at = $occurred_at->setTimezone( new DateTimeZone( 'UTC' ) );
	}

	/**
	 * Create a new occurrence; reuse the returned envelope when retrying.
	 *
	 * @param string      $name Event name.
	 * @param string      $resource_type Resource type.
	 * @param string      $resource_id Resource identifier.
	 * @param array       $data Minimal payload, validated at runtime.
	 * @param string|null $correlation_id Existing correlation, or a new one.
	 * @param int         $version Payload version.
	 * @phpstan-param array<array-key, mixed> $data
	 * @return self
	 */
	public static function create( string $name, string $resource_type, string $resource_id, array $data = array(), ?string $correlation_id = null, int $version = 1 ): self {
		$id = bin2hex( random_bytes( 16 ) );
		return new self( $id, $name, $version, new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ), $resource_type, $resource_id, $correlation_id ?? $id, $data );
	}

	/** {@inheritDoc} */
	public function getId(): string {
		return $this->id;
	}

	/** {@inheritDoc} */
	public function getName(): string {
		return $this->name;
	}

	/** {@inheritDoc} */
	public function getVersion(): int {
		return $this->version;
	}

	/** {@inheritDoc} */
	public function getOccurredAt(): DateTimeImmutable {
		return $this->occurred_at;
	}

	/** {@inheritDoc} */
	public function getResourceType(): string {
		return $this->resource_type;
	}

	/** {@inheritDoc} */
	public function getResourceId(): string {
		return $this->resource_id;
	}

	/** {@inheritDoc} */
	public function getCorrelationId(): string {
		return $this->correlation_id;
	}

	/** {@inheritDoc} */
	public function getData(): array {
		return $this->data;
	}
}
