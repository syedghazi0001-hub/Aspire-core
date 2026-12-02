<?php
declare( strict_types=1 );
/**
 * Aspire Core admin menu parent for the private content-management modules.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Adds a single Aspire Core menu parent for the plugin-owned admin post types. */
final class Aspire_Admin_Menu {

	public const MENU_SLUG = 'aspire-core';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 9 );
	}

	/** Register the menu parent before WordPress adds the post-type submenus. */
	public function register_menu(): void {
		add_menu_page(
			__( 'Aspire Core', 'aspire-core' ),
			__( 'Aspire Core', 'aspire-core' ),
			'edit_posts',
			self::MENU_SLUG,
			array( $this, 'redirect_to_staff' ),
			'dashicons-admin-generic',
			30
		);
	}

	/** Open the first Aspire Core content module when the parent menu is clicked. */
	public function redirect_to_staff(): void {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Aspire Core content.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}

		wp_safe_redirect( admin_url( 'edit.php?post_type=aspire_staff' ) );
		exit;
	}
}
