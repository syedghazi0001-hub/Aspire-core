<?php
/**
 * Plugin Name:       Aspire Core
 * Description:       Aspire site backend for branches, staff, licenses, instruments, clients, reviews, secure CSV upserts, WooCommerce product imports/pricing, and Elementor widgets.
 * Version:           0.10.8
 * Requires at least: 6.0
 * Requires PHP:      8.2
 * Author:            Aspire Lahore Lab
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       aspire-core
 * Domain Path:       /languages
 *
 * @package Aspire_Core
 */
declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ASPIRE_CORE_VERSION', '0.10.8' );
define( 'ASPIRE_CORE_PATH', plugin_dir_path( __FILE__ ) );
define( 'ASPIRE_CORE_URL', plugin_dir_url( __FILE__ ) );
define( 'ASPIRE_CORE_FILE', __FILE__ );

require_once ASPIRE_CORE_PATH . 'includes/class-aspire-branch-cpt.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-branch-meta.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-wc-fields.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-wc-product-card-meta.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-branch-settings.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-csv-batch-queue.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-importer.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-elementor-manager.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-admin-menu.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-ceo-settings.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-content-cpts.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-admin-list-search.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-content-sorter.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-content-meta.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-bulk-rate-update.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-content-csv-importer.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-wc-rate-list-importer.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-wc-full-product-importer.php';
require_once ASPIRE_CORE_PATH . 'includes/class-aspire-order-admin.php';

if ( ! function_exists( 'aspire_get_branch_image' ) ) {
	/**
	 * Get a branch image URL, preferring its featured image, the global default, then the bundled placeholder.
	 *
	 * The returned URL is escaped for safe use in an HTML image src attribute.
	 *
	 * @param int $post_id Branch post ID.
	 * @return string Escaped HTTP(S) image URL.
	 */
	function aspire_get_branch_image( int $post_id ): string {
		$post_id = absint( $post_id );

		if ( 0 < $post_id && Aspire_Branch_CPT::POST_TYPE === get_post_type( $post_id ) && has_post_thumbnail( $post_id ) ) {
			$featured_image_url = get_the_post_thumbnail_url( $post_id, 'full' );
			if ( is_string( $featured_image_url ) && '' !== $featured_image_url ) {
				$featured_image_url = esc_url( $featured_image_url, array( 'http', 'https' ) );
				if ( '' !== $featured_image_url ) {
					return $featured_image_url;
				}
			}
		}

		$global_image_url = Aspire_Branch_Settings::get_default_image_url();
		if ( '' !== $global_image_url ) {
			return esc_url( $global_image_url, array( 'http', 'https' ) );
		}

		return esc_url( ASPIRE_CORE_URL . 'assets/images/default-branch.svg', array( 'http', 'https' ) );
	}
}

/** Instantiates Aspire Core feature modules; Elementor remains optional. */
final class Aspire_Core {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		new Aspire_Branch_CPT();
		new Aspire_Branch_Meta();
		new Aspire_WC_Fields();
		new Aspire_WC_Product_Card_Meta();
		new Aspire_Branch_Settings();
		new Aspire_CSV_Batch_Queue();
		new Aspire_Importer();
		new Aspire_Elementor_Manager();
		new Aspire_Admin_Menu();
		new Aspire_CEO_Settings();
		new Aspire_Content_CPTs();
		new Aspire_Admin_List_Search();
		new Aspire_Content_Sorter();
		new Aspire_Content_Meta();
		new Aspire_Bulk_Rate_Update();
		new Aspire_Content_CSV_Importer();
		new Aspire_WC_Rate_List_Importer();
		new Aspire_WC_Full_Product_Importer();
		new Aspire_Order_Admin();
	}

	/** Register rewrites and resume any pending image jobs on activation. */
	public static function activate(): void {
		Aspire_Branch_CPT::activate();
		Aspire_Content_CPTs::register_post_types();
		Aspire_Importer::schedule_pending_branch_images();
		Aspire_Content_CSV_Importer::schedule_pending_images();
		Aspire_WC_Full_Product_Importer::schedule_pending_images();
	}

	/** Flush rewrite rules when deactivated. */
	public static function deactivate(): void {
		Aspire_Branch_CPT::deactivate();
	}
}

register_activation_hook( ASPIRE_CORE_FILE, array( Aspire_Core::class, 'activate' ) );
register_deactivation_hook( ASPIRE_CORE_FILE, array( Aspire_Core::class, 'deactivate' ) );
Aspire_Core::instance();
