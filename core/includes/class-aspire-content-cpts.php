<?php
declare( strict_types=1 );
/**
 * Registers Aspire's private, admin-managed content post types.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Registers non-public staff, licensing, instrument, client, and review records. */
final class Aspire_Content_CPTs {

	public const STAFF_POST_TYPE      = 'aspire_staff';
	public const LICENSE_POST_TYPE    = 'aspire_license';
	public const INSTRUMENT_POST_TYPE = 'aspire_instrument';
	public const CLIENT_POST_TYPE     = 'aspire_client';
	public const REVIEW_POST_TYPE     = 'aspire_review';

	public function __construct() {
		add_action( 'after_setup_theme', array( self::class, 'ensure_featured_image_support' ), 100 );
		add_action( 'init', array( self::class, 'register_post_types' ) );
	}

	/** Ensure WordPress's Featured Image editor is available for Aspire image records. */
	public static function ensure_featured_image_support(): void {
		$post_types = array(
			Aspire_Branch_CPT::POST_TYPE,
			self::STAFF_POST_TYPE,
			self::LICENSE_POST_TYPE,
			self::INSTRUMENT_POST_TYPE,
			self::CLIENT_POST_TYPE,
			self::REVIEW_POST_TYPE,
		);
		$theme_support = get_theme_support( 'post-thumbnails' );
		if ( true === $theme_support ) {
			return;
		}

		$supported_types = is_array( $theme_support ) && isset( $theme_support[0] ) && is_array( $theme_support[0] )
			? $theme_support[0]
			: array();
		$all_types = array_values( array_unique( array_merge( $supported_types, $post_types ) ) );
		add_theme_support( 'post-thumbnails', $all_types );
	}

	/** Register every Aspire-only content type without exposing public routes. */
	public static function register_post_types(): void {
		$definitions = array(
			self::STAFF_POST_TYPE => array(
				'name'          => __( 'Staff & Doctors', 'aspire-core' ),
				'singular_name' => __( 'Staff Member', 'aspire-core' ),
				'icon'          => 'dashicons-groups',
				'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
			),
			self::LICENSE_POST_TYPE => array(
				'name'          => __( 'Licenses & Accreditations', 'aspire-core' ),
				'singular_name' => __( 'License or Accreditation', 'aspire-core' ),
				'icon'          => 'dashicons-awards',
				'supports'      => array( 'title', 'thumbnail' ),
			),
			self::INSTRUMENT_POST_TYPE => array(
				'name'          => __( 'Instruments', 'aspire-core' ),
				'singular_name' => __( 'Instrument', 'aspire-core' ),
				'icon'          => 'dashicons-admin-tools',
				'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
			),
			self::CLIENT_POST_TYPE => array(
				'name'          => __( 'Happy Clients', 'aspire-core' ),
				'singular_name' => __( 'Client', 'aspire-core' ),
				'icon'          => 'dashicons-heart',
				'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
			),
			self::REVIEW_POST_TYPE => array(
				'name'          => __( 'Reviews', 'aspire-core' ),
				'singular_name' => __( 'Review', 'aspire-core' ),
				'icon'          => 'dashicons-format-chat',
				'supports'      => array( 'title', 'thumbnail', 'page-attributes' ),
			),
		);

		foreach ( $definitions as $post_type => $definition ) {
			if ( post_type_exists( $post_type ) ) {
				continue;
			}

			$name          = $definition['name'];
			$singular_name = $definition['singular_name'];
			$labels        = array(
				'name'                  => $name,
				'singular_name'         => $singular_name,
				'menu_name'             => $name,
				'name_admin_bar'        => $singular_name,
				'add_new'               => __( 'Add New', 'aspire-core' ),
				'add_new_item'          => sprintf( __( 'Add New %s', 'aspire-core' ), $singular_name ),
				'edit_item'             => sprintf( __( 'Edit %s', 'aspire-core' ), $singular_name ),
				'new_item'              => sprintf( __( 'New %s', 'aspire-core' ), $singular_name ),
				'view_item'             => sprintf( __( 'View %s', 'aspire-core' ), $singular_name ),
				'all_items'             => sprintf( __( 'All %s', 'aspire-core' ), $name ),
				'search_items'          => sprintf( __( 'Search %s', 'aspire-core' ), $name ),
				'not_found'             => sprintf( __( 'No %s found.', 'aspire-core' ), strtolower( $name ) ),
				'not_found_in_trash'    => sprintf( __( 'No %s found in Trash.', 'aspire-core' ), strtolower( $name ) ),
				'archives'              => sprintf( __( '%s Archives', 'aspire-core' ), $singular_name ),
				'insert_into_item'      => sprintf( __( 'Add to %s', 'aspire-core' ), strtolower( $singular_name ) ),
				'uploaded_to_this_item' => sprintf( __( 'Uploaded to this %s', 'aspire-core' ), strtolower( $singular_name ) ),
			);

			register_post_type(
				$post_type,
				array(
					'labels'              => $labels,
					'public'              => false,
					'publicly_queryable'  => false,
					'exclude_from_search' => true,
					'show_ui'             => true,
					'show_in_menu'        => Aspire_Admin_Menu::MENU_SLUG,
					'show_in_admin_bar'   => false,
					'show_in_nav_menus'   => false,
					'show_in_rest'        => false,
					'has_archive'         => false,
					'rewrite'             => false,
					'query_var'           => false,
					'capability_type'     => 'post',
					'map_meta_cap'        => true,
					'supports'            => $definition['supports'],
					'menu_icon'           => $definition['icon'],
					'can_export'          => true,
					'delete_with_user'    => false,
				)
			);
		}
	}
}
