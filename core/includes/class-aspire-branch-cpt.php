<?php
declare( strict_types=1 );
/**
 * Branch custom post type registrar.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Registers the public Branch content type. */
final class Aspire_Branch_CPT {

	public const POST_TYPE = 'aspire_branch';

	/** Register the content type on WordPress init. */
	public function __construct() {
		add_action( 'init', array( self::class, 'register_post_type' ) );
	}

	/** Register the post type and its public archive/REST settings. */
	public static function register_post_type(): void {
		$labels = array(
			'name'                  => __( 'Branches', 'aspire-core' ),
			'singular_name'         => __( 'Branch', 'aspire-core' ),
			'menu_name'             => __( 'Branches', 'aspire-core' ),
			'name_admin_bar'        => __( 'Branch', 'aspire-core' ),
			'add_new'               => __( 'Add New', 'aspire-core' ),
			'add_new_item'          => __( 'Add New Branch', 'aspire-core' ),
			'edit_item'             => __( 'Edit Branch', 'aspire-core' ),
			'new_item'              => __( 'New Branch', 'aspire-core' ),
			'view_item'             => __( 'View Branch', 'aspire-core' ),
			'all_items'             => __( 'All Branches', 'aspire-core' ),
			'search_items'          => __( 'Search Branches', 'aspire-core' ),
			'not_found'             => __( 'No branches found.', 'aspire-core' ),
			'not_found_in_trash'    => __( 'No branches found in Trash.', 'aspire-core' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => $labels,
				'public'          => true,
				'show_ui'         => true,
				'has_archive'     => true,
				'show_in_rest'    => true,
				'rest_base'       => 'aspire_branches',
				'supports'        => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
				'menu_icon'       => 'dashicons-location-alt',
				'menu_position'   => 30,
				'rewrite'         => array(
					'slug'       => 'branches',
					'with_front' => false,
				),
				'capability_type' => 'post',
				'map_meta_cap'    => true,
			)
		);
	}

	/** Register the type before flushing rewrites on plugin activation. */
	public static function activate(): void {
		self::register_post_type();
		flush_rewrite_rules();
	}

	/** Flush rewrite rules when the plugin is deactivated. */
	public static function deactivate(): void {
		flush_rewrite_rules();
	}
}
