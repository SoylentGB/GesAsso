<?php
/**
 * Membership type service tests.
 *
 * @package AssoManager
 */

namespace AssoManager\Memberships {
	final class MembershipTestState {
		/** @var list<string> */
		public static array $capabilities = array();
	}

	function current_user_can( string $capability ): bool {
		return in_array( $capability, MembershipTestState::$capabilities, true );
	}
}

namespace AssoManager\Tests\Memberships {
	use AssoManager\Memberships\MembershipTestState;
	use AssoManager\Memberships\MembershipTypeRepositoryInterface;
	use AssoManager\Memberships\MembershipTypeService;
	use InvalidArgumentException;
	use PHPUnit\Framework\Attributes\DataProvider;
	use PHPUnit\Framework\TestCase;
	use RuntimeException;

	final class MemoryMembershipTypeRepository implements MembershipTypeRepositoryInterface {
		/** @var array<int, array{id: int, label: string, default_amount_cents: int, duration_months: int, active: bool}> */
		public array $rows = array();

		public function all(): array {
			return array_values( $this->rows );
		}

		public function active(): array {
			return array_values( array_filter( $this->rows, static fn( array $row ): bool => $row['active'] ) );
		}

		public function find( int $id ): ?array {
			return $this->rows[ $id ] ?? null;
		}

		public function insert( string $label, int $amount_cents, int $duration_months, bool $active ): int {
			$id = count( $this->rows ) + 1;
			$this->update( $id, $label, $amount_cents, $duration_months, $active );
			return $id;
		}

		public function update( int $id, string $label, int $amount_cents, int $duration_months, bool $active ): void {
			$this->rows[ $id ] = array(
				'id'                   => $id,
				'label'                => $label,
				'default_amount_cents' => $amount_cents,
				'duration_months'      => $duration_months,
				'active'               => $active,
			);
		}
	}

	final class MembershipTypeServiceTest extends TestCase {
		private MembershipTypeService $service;

		protected function setUp(): void {
			MembershipTestState::$capabilities = array( 'asm_manage_settings' );
			$this->service                     = new MembershipTypeService( new MemoryMembershipTypeRepository() );
		}

		public function test_create_defaults_to_active_and_allows_free_types(): void {
			$type = $this->service->create( array( 'label' => ' Adulte ', 'default_amount_cents' => 0, 'duration_months' => 12 ) );
			self::assertSame( 'Adulte', $type['label'] );
			self::assertSame( 0, $type['default_amount_cents'] );
			self::assertTrue( $type['active'] );
		}

		/** @param array<string, mixed> $data Invalid submission. */
		#[DataProvider( 'invalidTypes' )]
		public function test_invalid_types_are_rejected_without_coercion( array $data ): void {
			$this->expectException( InvalidArgumentException::class );
			$this->service->create( $data );
		}

		/** @return array<string, array{array<string, mixed>}> */
		public static function invalidTypes(): array {
			$valid = array( 'label' => 'A', 'default_amount_cents' => 100, 'duration_months' => 12 );
			return array(
				'empty label'              => array( array_merge( $valid, array( 'label' => '  ' ) ) ),
				'negative amount'          => array( array_merge( $valid, array( 'default_amount_cents' => -1 ) ) ),
				'string amount'            => array( array_merge( $valid, array( 'default_amount_cents' => '100' ) ) ),
				'zero duration'            => array( array_merge( $valid, array( 'duration_months' => 0 ) ) ),
				'amount above PR limit'    => array( array_merge( $valid, array( 'default_amount_cents' => 100000001 ) ) ),
				'duration above PR limit'  => array( array_merge( $valid, array( 'duration_months' => 121 ) ) ),
				'unknown field'            => array( array_merge( $valid, array( 'id' => 9 ) ) ),
				'missing amount'           => array( array( 'label' => 'A', 'duration_months' => 12 ) ),
			);
		}

		public function test_create_accepts_pr_contract_upper_bounds(): void {
			$type = $this->service->create(
				array(
					'label'                => 'Maximum',
					'default_amount_cents' => MembershipTypeService::MAX_AMOUNT_CENTS,
					'duration_months'      => MembershipTypeService::MAX_DURATION_MONTHS,
				)
			);
			self::assertSame( 100000000, $type['default_amount_cents'] );
			self::assertSame( 120, $type['duration_months'] );
		}

		public function test_update_changes_only_submitted_fields_and_can_deactivate(): void {
			$type    = $this->service->create( array( 'label' => 'Adulte', 'default_amount_cents' => 1500, 'duration_months' => 12 ) );
			$updated = $this->service->update( $type['id'], array( 'active' => false ) );
			self::assertFalse( $updated['active'] );
			self::assertSame( 1500, $updated['default_amount_cents'] );
			self::assertCount( 1, $this->service->all() );
		}

		public function test_unknown_type_is_reported(): void {
			$this->expectException( InvalidArgumentException::class );
			$this->service->update( 99, array( 'active' => false ) );
		}

		public function test_viewers_can_list_but_not_create(): void {
			MembershipTestState::$capabilities = array( 'asm_view_members' );
			self::assertSame( array(), $this->service->all() );
			$this->expectException( RuntimeException::class );
			$this->service->create( array( 'label' => 'A', 'default_amount_cents' => 0, 'duration_months' => 1 ) );
		}

		public function test_unauthorized_users_cannot_list(): void {
			MembershipTestState::$capabilities = array();
			$this->expectException( RuntimeException::class );
			$this->service->all();
		}
	}
}
