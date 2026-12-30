<?php
/**
 * Member portal shortcode, rendered for authenticated users only.
 *
 * @package AssoManager
 */

namespace AssoManager\Portal;

final class PortalPage {
	public const SHORTCODE = 'assomanager_portal';

	/**
	 * Create the page.
	 *
	 * @param string $plugin_file Main plugin file, used to locate assets.
	 */
	public function __construct( private string $plugin_file ) {
	}

	/** Register the shortcode. */
	public function hook(): void {
		add_shortcode( self::SHORTCODE, array( $this, 'render' ) );
	}

	/** Output the mount point; account management stays with WordPress. */
	public function render(): string {
		if ( ! is_user_logged_in() ) {
			return '<p>' . sprintf(
				/* translators: %s: login link. */
				esc_html__( 'Veuillez vous %s pour accéder à votre espace adhérent.', 'assomanager' ),
				'<a href="' . esc_url( wp_login_url( get_permalink() ?: home_url() ) ) . '">' . esc_html__( 'connecter', 'assomanager' ) . '</a>'
			) . '</p>';
		}
		wp_enqueue_script( 'assomanager-portal', plugins_url( 'portal/portal.js', $this->plugin_file ), array( 'wp-api-fetch', 'wp-i18n' ), '0.1.0', true );
		wp_enqueue_style( 'assomanager-portal', plugins_url( 'portal/portal.css', $this->plugin_file ), array(), '0.1.0' );
		wp_set_script_translations( 'assomanager-portal', 'assomanager' );
		return '<div class="assomanager-portal" data-rest-url="' . esc_url( rest_url( 'assomanager/v1' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'wp_rest' ) ) . '" data-profile-url="' . esc_url( admin_url( 'profile.php' ) ) . '">' . esc_html__( 'Chargement…', 'assomanager' ) . '</div>';
	}
}
