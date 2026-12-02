<?php
/**
 * Order admin helpers: consistent collection/category summaries and a real
 * product-category filter for WooCommerce Orders (HPOS and legacy screens).
 *
 * @package Aspire_Core
 */
declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Aspire_Order_Admin {
	private const CATEGORY_IDS_META = '_aspire_category_ids';
	private const CATEGORY_NAMES_META = '_aspire_category_names';

	public function __construct() {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'sync_order_categories' ), 30 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'sync_order_categories' ), 30 );
		add_action( 'aspire_lab_order_created', array( $this, 'sync_order_categories' ), 10 );
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_category_column' ), 30 );
		add_filter( 'woocommerce_shop_order_list_table_columns', array( $this, 'add_category_column' ), 30 );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_category_column' ), 20, 2 );
		add_action( 'woocommerce_shop_order_list_table_custom_column', array( $this, 'render_category_column' ), 20, 2 );
		add_action( 'restrict_manage_posts', array( $this, 'legacy_filter_control' ) );
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( $this, 'hpos_filter_control' ) );
		add_action( 'pre_get_posts', array( $this, 'filter_legacy_orders' ) );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( $this, 'filter_hpos_orders' ) );
	}

	/** Save a searchable, category-aware summary of the order's line items. */
	public function sync_order_categories( $order_or_id ): void {
		$order = $order_or_id instanceof WC_Order ? $order_or_id : wc_get_order( absint( $order_or_id ) );
		if ( ! $order instanceof WC_Order ) { return; }
		$ids = array(); $names = array();
		foreach ( $order->get_items() as $item ) {
			$product_id = (int) $item->get_product_id();
			if ( ! $product_id ) { continue; }
			$terms = wp_get_post_terms( $product_id, 'product_cat' );
			if ( is_wp_error( $terms ) ) { continue; }
			foreach ( $terms as $term ) { $ids[ (int) $term->term_id ] = true; $names[ (int) $term->term_id ] = (string) $term->name; }
		}
		$ids = array_keys( $ids );
		$order->update_meta_data( self::CATEGORY_IDS_META, '|' . implode( '|', array_map( 'absint', $ids ) ) . '|' );
		$order->update_meta_data( self::CATEGORY_NAMES_META, implode( ', ', array_values( $names ) ) );
		$order->save();
	}

	/** Add a concise category column to both Woo order list implementations. */
	public function add_category_column( array $columns ): array {
		if ( ! isset( $columns['aspire_categories'] ) ) { $columns['aspire_categories'] = __( 'Product categories', 'aspire-core' ); }
		return $columns;
	}

	/** Render the saved category names. */
	public function render_category_column( string $column, $order_id ): void {
		if ( 'aspire_categories' !== $column ) { return; }
		$order = $order_id instanceof WC_Order ? $order_id : wc_get_order( absint( $order_id ) );
		if ( ! $order instanceof WC_Order ) { echo '&mdash;'; return; }
		$names = (string) $order->get_meta( self::CATEGORY_NAMES_META, true );
		if ( '' === $names ) {
			$found = array();
			foreach ( $order->get_items() as $item ) { foreach ( wp_get_post_terms( (int) $item->get_product_id(), 'product_cat' ) as $term ) { if ( $term instanceof WP_Term ) { $found[ $term->term_id ] = $term->name; } } }
			$names = implode( ', ', $found );
		}
		echo '' !== $names ? esc_html( $names ) : '&mdash;';
	}

	/** Show the product-category selector on the legacy order screen. */
	public function legacy_filter_control(): void {
		global $typenow;
		if ( 'shop_order' === $typenow ) { $this->render_filter(); }
	}

	/** Show the same selector on HPOS orders. */
	public function hpos_filter_control(): void { $this->render_filter(); }

	private function render_filter(): void {
		if ( ! taxonomy_exists( 'product_cat' ) ) { return; }
		$current = isset( $_GET['aspire_product_cat'] ) ? absint( $_GET['aspire_product_cat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		wp_dropdown_categories( array(
			'taxonomy' => 'product_cat', 'name' => 'aspire_product_cat', 'show_option_all' => __( 'All product categories', 'aspire-core' ),
			'option_none_value' => '', 'hide_empty' => false, 'hierarchical' => true, 'selected' => $current,
		) );
	}

	/** Return all Woo order IDs containing a product assigned to this category. */
	private function matching_order_ids( int $term_id ): array {
		global $wpdb;
		$term_ids = array_merge( array( $term_id ), array_map( 'absint', (array) get_term_children( $term_id, 'product_cat' ) ) );
		$term_ids = array_values( array_unique( array_filter( array_map( 'absint', $term_ids ) ) ) );
		$table = $wpdb->prefix . 'wc_order_product_lookup';
		if ( empty( $term_ids ) || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { return array(); }
		$placeholders = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
		$sql = "SELECT DISTINCT lookup.order_id FROM {$table} AS lookup INNER JOIN {$wpdb->term_relationships} AS rel ON rel.object_id = lookup.product_id INNER JOIN {$wpdb->term_taxonomy} AS tax ON tax.term_taxonomy_id = rel.term_taxonomy_id WHERE tax.taxonomy = 'product_cat' AND tax.term_id IN ({$placeholders})";
		return array_values( array_filter( array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( $sql, ...$term_ids ) ) ) ) );
	}

	/** Apply the category selector to legacy order list queries. */
	public function filter_legacy_orders( $query ): void {
		if ( ! is_admin() || ! $query instanceof WP_Query || 'shop_order' !== $query->get( 'post_type' ) ) { return; }
		$term_id = isset( $_GET['aspire_product_cat'] ) ? absint( $_GET['aspire_product_cat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $term_id ) { $ids = $this->matching_order_ids( $term_id ); $query->set( 'post__in', ! empty( $ids ) ? $ids : array( 0 ) ); }
		$visit = isset( $_GET['aspire_visit'] ) ? sanitize_key( wp_unslash( (string) $_GET['aspire_visit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $visit, array( 'home', 'lab' ), true ) ) {
			$meta = (array) $query->get( 'meta_query' );
			$meta[] = array( 'key' => '_aspire_visit', 'value' => $visit );
			$query->set( 'meta_query', $meta );
		}
	}

	/** Apply the same selector through WooCommerce's HPOS list-table query API. */
	public function filter_hpos_orders( array $args ): array {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'wc-orders' ) ) { return $args; }
		$term_id = isset( $_GET['aspire_product_cat'] ) ? absint( $_GET['aspire_product_cat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $term_id ) { $ids = $this->matching_order_ids( $term_id ); $args['include'] = ! empty( $ids ) ? $ids : array( 0 ); }
		$visit = isset( $_GET['aspire_visit'] ) ? sanitize_key( wp_unslash( (string) $_GET['aspire_visit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $visit, array( 'home', 'lab' ), true ) ) {
			$meta = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
			$meta[] = array( 'key' => '_aspire_visit', 'value' => $visit );
			$args['meta_query'] = $meta;
		}
		return $args;
	}
}
