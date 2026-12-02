<?php
declare( strict_types=1 );
/**
 * Remove Aspire Core settings and records on uninstall.
 *
 * Uses WordPress APIs only; no direct database queries.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'aspire_core_process_branch_image_queue' );
wp_clear_scheduled_hook( 'aspire_core_process_content_image_queue' );
wp_clear_scheduled_hook( 'aspire_core_process_product_image_queue' );
require_once __DIR__ . '/includes/class-aspire-csv-batch-queue.php';
Aspire_CSV_Batch_Queue::cleanup_all();
delete_option( 'aspire_core_default_branch_image_url' );
delete_option( 'aspire_core_popup_image_url' );
delete_option( 'aspire_core_branch_image_worker_lock' );
delete_option( 'aspire_core_content_image_worker_lock' );
delete_option( 'aspire_core_product_image_worker_lock' );

$branch_ids = get_posts(
	array(
		'post_type'        => 'aspire_branch',
		'post_status'      => 'any',
		'numberposts'      => -1,
		'fields'           => 'ids',
		'suppress_filters' => true,
	)
);

$branch_meta_keys = array(
	'_aspire_city',
	'_aspire_address',
	'_aspire_maps_link',
	'_aspire_status',
	'_aspire_branch_city',
	'_aspire_branch_address',
	'_aspire_branch_maps_link',
	'_aspire_branch_status',
	'_aspire_branch_phone',
	'_aspire_branch_timings',
	'_aspire_branch_custom_fields',
	'_aspire_branch_hours',
	'_aspire_branch_image_import_url',
	'_aspire_branch_image_import_error',
	'_aspire_core_pending_branch_image_url',
	'_aspire_core_branch_image_error',
);

foreach ( $branch_ids as $branch_id ) {
	foreach ( $branch_meta_keys as $meta_key ) {
		delete_post_meta( $branch_id, $meta_key );
	}
	wp_delete_post( $branch_id, true );
}

$aspire_content_post_types = array(
	'aspire_staff',
	'aspire_license',
	'aspire_instrument',
	'aspire_client',
	'aspire_review',
);

foreach ( $aspire_content_post_types as $post_type ) {
	$content_ids = get_posts(
		array(
			'post_type'        => $post_type,
			'post_status'      => 'any',
			'numberposts'      => -1,
			'fields'           => 'ids',
			'suppress_filters' => true,
		)
	);
	foreach ( $content_ids as $content_id ) {
		wp_delete_post( $content_id, true );
	}
}

$product_ids = get_posts(
	array(
		'post_type'        => 'product',
		'post_status'      => 'any',
		'numberposts'      => -1,
		'fields'           => 'ids',
		'suppress_filters' => true,
	)
);

$product_meta_keys = array(
	'_aspire_sample_type',
	'_aspire_fasting_req',
	'_aspire_fasting_required',
	'_aspire_fasting_hours',
	'_aspire_report_time_val',
	'_aspire_report_time_value',
	'_aspire_report_time_unit',
	'_aspire_home_sampling',
	'_aspire_home_sampling_reviewed',
	'_aspire_report_days',
	'_aspire_full_product_import_image_url',
	'_aspire_full_product_import_image_error',
);

foreach ( $product_ids as $product_id ) {
	foreach ( $product_meta_keys as $meta_key ) {
		delete_post_meta( $product_id, $meta_key );
	}
}
