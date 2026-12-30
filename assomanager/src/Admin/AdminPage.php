<?php
/**
 * Administration screen for members, requests, dues and payments.
 *
 * @package AssoManager
 */

namespace AssoManager\Admin;

final class AdminPage {
	private const SLUG = 'assomanager';

	/**
	 * Create the page.
	 *
	 * @param string $plugin_file Main plugin file, used to locate assets.
	 */
	public function __construct( private string $plugin_file ) {
	}

	/** Hook the page into the admin. */
	public function hook(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/** Register the menu entry; the REST layer still checks every action. */
	public function menu(): void {
		add_menu_page( __( 'AssoManager', 'assomanager' ), __( 'AssoManager', 'assomanager' ), 'asm_view_members', self::SLUG, array( $this, 'render' ), 'dashicons-groups', 30 );
	}

	/** Output the mount point of the script. */
	public function render(): void {
		echo '<div class="wrap"><h1>' . esc_html__( 'AssoManager', 'assomanager' ) . '</h1><div id="assomanager-admin"></div></div>';
	}

	/**
	 * Load the script on our screen only.
	 *
	 * @param string $hook Current admin screen hook.
	 */
	public function enqueue( string $hook ): void {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_script( 'assomanager-admin', plugins_url( 'admin/admin.js', $this->plugin_file ), array( 'wp-api-fetch', 'wp-i18n' ), '0.1.0', true );
		wp_set_script_translations( 'assomanager-admin', 'assomanager' );
		wp_add_inline_script(
			'assomanager-admin',
			'window.assomanagerAdmin = ' . wp_json_encode(
				array(
					'canPayments'    => current_user_can( 'asm_manage_payments' ),
					'canSettings'    => current_user_can( 'asm_manage_settings' ),
					'canMemberships' => current_user_can( 'asm_manage_memberships' ),
				)
			) . ';',
			'before'
		);
	}
}
