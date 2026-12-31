<?php
/**
 * AssoManager administration menu and React mount points.
 *
 * @package AssoManager
 */

namespace AssoManager\Admin;

final class AdminMenu {
	public const CAPABILITY = 'asm_manage_settings';
	public const PARENT     = 'assomanager';

	/** @param string $plugin_file Main plugin file, used to locate the built assets. */
	public function __construct( private string $plugin_file ) {
	}

	/**
	 * Page slug => title, in menu order. The first page is the parent entry.
	 *
	 * @return array<string, string>
	 */
	public static function pages(): array {
		return array(
			'assomanager'             => __( 'Tableau de bord', 'assomanager' ),
			'assomanager-setup'       => __( 'Assistant d’installation', 'assomanager' ),
			'assomanager-association' => __( 'Association', 'assomanager' ),
			'assomanager-memberships' => __( 'Types d’adhésion', 'assomanager' ),
			'assomanager-modules'     => __( 'Modules', 'assomanager' ),
			'assomanager-users'       => __( 'Utilisateurs et permissions', 'assomanager' ),
			'assomanager-settings'    => __( 'Paramètres', 'assomanager' ),
			'assomanager-tools'       => __( 'Outils', 'assomanager' ),
			'assomanager-status'      => __( 'État du système', 'assomanager' ),
			'assomanager-events'      => __( 'Événements', 'assomanager' ),
			'assomanager-documents'   => __( 'Documents', 'assomanager' ),
			'assomanager-intranet'    => __( 'Intranet', 'assomanager' ),
			'assomanager-communication' => __( 'Communication', 'assomanager' ),
		);
	}

	/** Hook the menu and script loading. */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'addMenu' ) );
	}

	/** Add the top-level menu and its subpages. */
	public function addMenu(): void {
		$hooks = array();
		foreach ( self::pages() as $slug => $title ) {
			if ( in_array( $slug, array( 'assomanager-events', 'assomanager-documents', 'assomanager-intranet', 'assomanager-communication' ), true ) ) {
				continue;
			}
			if ( self::PARENT === $slug ) {
				$hooks[] = add_menu_page( 'AssoManager', 'AssoManager', self::CAPABILITY, $slug, array( $this, 'render' ), 'dashicons-groups', 58 );
			}
			$hooks[] = add_submenu_page( self::PARENT, $title, $title, self::CAPABILITY, $slug, array( $this, 'render' ) );
		}
		$hooks[] = add_menu_page( self::pages()['assomanager-events'], self::pages()['assomanager-events'], 'asm_manage_events', 'assomanager-events', array( $this, 'render' ), 'dashicons-calendar-alt', 59 );
		$hooks[] = add_menu_page( self::pages()['assomanager-documents'], self::pages()['assomanager-documents'], 'asm_manage_documents', 'assomanager-documents', array( $this, 'render' ), 'dashicons-media-document', 60 );
		$hooks[] = add_menu_page( self::pages()['assomanager-intranet'], self::pages()['assomanager-intranet'], 'asm_manage_intranet', 'assomanager-intranet', array( $this, 'render' ), 'dashicons-networking', 61 );
		$hooks[] = add_menu_page( self::pages()['assomanager-communication'], self::pages()['assomanager-communication'], 'asm_manage_communication', 'assomanager-communication', array( $this, 'render' ), 'dashicons-megaphone', 62 );
		foreach ( array_filter( $hooks ) as $hook ) {
			add_action( 'load-' . $hook, array( $this, 'prepare' ) );
		}
	}

	/** Enqueue the bundle only on AssoManager pages. */
	public function prepare(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/** Load the React bundle built by `npm run build`. */
	public function enqueue(): void {
		$dir   = plugin_dir_path( $this->plugin_file ) . 'assets/build/';
		$asset = $dir . 'admin.asset.php';
		if ( ! is_readable( $asset ) ) {
			return;
		}
		$meta = require $asset;
		$url  = plugin_dir_url( $this->plugin_file ) . 'assets/build/';
		wp_enqueue_script( 'assomanager-admin', $url . 'admin.js', $meta['dependencies'], $meta['version'], true );
		wp_set_script_translations( 'assomanager-admin', 'assomanager' );
		wp_enqueue_style( 'wp-components' );
		if ( is_readable( $dir . 'admin.css' ) ) {
			wp_enqueue_style( 'assomanager-admin', $url . 'admin.css', array( 'wp-components' ), $meta['version'] );
		}
	}

	/** Render the mount point, with a native fallback when the bundle is missing. */
	public function render(): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::PARENT; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page selection.
		$capability = match ( $page ) {
			'assomanager-events' => 'asm_manage_events',
			'assomanager-documents' => 'asm_manage_documents',
			'assomanager-intranet' => 'asm_manage_intranet',
			'assomanager-communication' => 'asm_manage_communication',
			default => self::CAPABILITY,
		};
		if ( ! current_user_can( $capability ) ) {
			wp_die( esc_html__( 'Vous n’avez pas l’autorisation d’accéder à cette page.', 'assomanager' ), '', array( 'response' => 403 ) );
		}
		$pages = self::pages();
		if ( ! isset( $pages[ $page ] ) ) {
			$page = self::PARENT;
		}
		echo '<div class="wrap"><h1>' . esc_html( $pages[ $page ] ) . '</h1>';
		echo '<div id="assomanager-admin" data-page="' . esc_attr( $page ) . '">';
		echo '<noscript><p>' . esc_html__( 'JavaScript est nécessaire pour cette page d’administration.', 'assomanager' ) . '</p></noscript>';
		echo '</div></div>';
	}
}
