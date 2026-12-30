<?php
/**
 * Authorized administrative access to the module catalogue.
 *
 * @package AssoManager
 */

namespace AssoManager\Modules;

use RuntimeException;

final class ModuleAdministration {
	public function __construct( private ModuleRegistry $registry, private ModuleManager $manager ) {}

	/** @return list<array<string, mixed>> */
	public function all(): array {
		$this->authorize();
		$modules = array();
		foreach ( array_keys( $this->registry->getManifests() ) as $id ) {
			$modules[] = $this->describe( $id );
		}
		return $modules;
	}

	/** @return array<string, mixed> */
	public function describe( string $id ): array {
		$this->authorize();
		$data = $this->registry->getManifest( $id )->toArray();
		$data = array_intersect_key( $data, array_flip( array( 'id', 'name', 'description', 'version', 'required_core', 'dependencies', 'edition', 'default_enabled' ) ) );
		$data['enabled'] = $this->manager->isEnabled( $id );
		return $data;
	}

	/** @return array<string, mixed> */
	public function change( string $id, bool $enabled ): array {
		$this->authorize();
		if ( $enabled ) {
			$this->manager->enable( $id );
		} else {
			$this->manager->disable( $id );
		}
		return $this->describe( $id );
	}

	private function authorize(): void {
		if ( ! current_user_can( 'asm_manage_settings' ) ) {
			throw new RuntimeException( 'Not authorized to manage modules.' );
		}
	}
}
