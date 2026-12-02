<?php
declare( strict_types=1 );
/**
 * Front-end shortcodes for Aspire Core.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers public Aspire Core shortcodes.
 */
final class Aspire_Shortcodes {

	/**
	 * Shortcode tag for the primary theme menu.
	 */
	public const MAIN_MENU_SHORTCODE = 'aspire_main_menu';

	/**
	 * Registered theme location used for the primary menu.
	 */
	public const PRIMARY_MENU_LOCATION = 'primary';

	/**
	 * Register shortcode hooks.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_shortcodes' ) );
	}

	/**
	 * Register Aspire Core shortcodes with WordPress.
	 */
	public function register_shortcodes(): void {
		add_shortcode( self::MAIN_MENU_SHORTCODE, array( $this, 'render_main_menu' ) );
	}

	/**
	 * Render the primary theme menu with stable, style-friendly HTML classes.
	 *
	 * The active theme must register a `primary` menu location and have a menu
	 * assigned to it. When no menu is assigned, this shortcode outputs nothing.
	 *
	 * @param mixed $attributes Shortcode attributes (unused).
	 * @param mixed $content    Enclosed shortcode content (unused).
	 * @param mixed $tag        Shortcode tag (unused).
	 * @return string Menu HTML, or an empty string when no primary menu is assigned.
	 */
	public function render_main_menu( mixed $attributes = array(), mixed $content = null, mixed $tag = '' ): string {
		$container_id = wp_unique_id( 'aspire-main-menu-' );
		$menu_id      = wp_unique_id( 'aspire-main-menu-list-' );
		$menu_html    = wp_nav_menu(
			array(
				'theme_location'      => self::PRIMARY_MENU_LOCATION,
				'container'           => 'nav',
				'container_class'     => 'aspire-main-menu',
				'container_id'        => $container_id,
				'container_aria_label' => __( 'Primary navigation', 'aspire-core' ),
				'menu_class'          => 'aspire-main-menu__list',
				'menu_id'             => $menu_id,
				'depth'               => 0,
				'fallback_cb'         => false,
				'echo'                => false,
			)
		);

		return is_string( $menu_html ) ? $menu_html : '';
	}
}
