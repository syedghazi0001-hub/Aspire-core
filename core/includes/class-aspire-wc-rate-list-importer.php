<?php
declare( strict_types=1 );
/**
 * Secure WooCommerce rate-list CSV and manual simple-product price editor.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Imports SKU rates and provides bounded manual price editing in the Products submenu. */
final class Aspire_WC_Rate_List_Importer {

	public const PAGE_SLUG             = 'aspire-import-rate-list';
	public const POST_ACTION           = 'aspire_core_import_rate_list';
	public const NONCE_ACTION          = 'aspire_core_import_rate_list';
	public const NONCE_NAME            = 'aspire_core_import_rate_list_nonce';
	public const FILE_FIELD            = 'aspire_rate_list_csv';
	public const MAX_FILE_SIZE         = 10485760;
	public const MAX_CSV_ROWS          = 1000;
	public const MAX_MANUAL_PRODUCTS   = 50;
	public const MANUAL_POST_ACTION    = 'aspire_core_save_manual_rate_list';
	public const MANUAL_NONCE_ACTION   = 'aspire_core_manual_rate_list_update';
	public const MANUAL_NONCE_NAME     = 'aspire_core_manual_rate_list_nonce';
	public const AJAX_NONCE_ACTION     = 'aspire_core_rate_list_ajax';
	public const AJAX_FILTER_ACTION    = 'aspire_filter_rate_list';
	public const AJAX_SAVE_ACTION      = 'aspire_save_rate_list_prices';
	public const AJAX_BULK_ACTION      = 'aspire_bulk_rate_list_prices';
	public const AJAX_IMPORT_ACTION    = 'aspire_import_rate_list_csv';
	public const AJAX_STATUS_ACTION    = 'aspire_rate_list_csv_status';

	private const MANUAL_PRODUCTS_FIELD    = 'aspire_manual_products';
	private const CATEGORY_QUERY_ARG       = 'aspire_rate_list_category';
	private const SEARCH_QUERY_ARG         = 'aspire_rate_list_search';
	private const PERCENTAGE_FIELD         = 'aspire_rate_list_percentage';
	private const PERCENTAGE_SUBMIT_FIELD  = 'aspire_apply_percentage';
	private const PRODUCT_SEARCH_QUERY_VAR = 'aspire_rate_list_product_search';
	private const RESULT_QUERY_ARG         = 'aspire_rate_list_result';
	private const RESULT_TRANSIENT_PREFIX  = 'aspire_rate_list_result_';
	private const MAX_DISPLAYED_ERRORS     = 20;
	private const TRANSIENT_TTL            = 600;
	private const REQUIRED_COLUMNS         = array( 'sku', 'regular price', 'sale price' );

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ), 99 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_FILTER_ACTION, array( $this, 'ajax_filter_products' ) );
		add_action( 'wp_ajax_' . self::AJAX_SAVE_ACTION, array( $this, 'ajax_save_manual_prices' ) );
		add_action( 'wp_ajax_' . self::AJAX_BULK_ACTION, array( $this, 'ajax_bulk_percentage_update' ) );
		add_action( 'wp_ajax_' . self::AJAX_IMPORT_ACTION, array( $this, 'ajax_import_rate_list_csv' ) );
		add_action( 'wp_ajax_' . self::AJAX_STATUS_ACTION, array( $this, 'ajax_rate_list_csv_status' ) );
		add_filter( 'aspire_csv_batch_process', array( $this, 'process_csv_batch' ), 10, 4 );
	}

	/** Load the page's Vanilla JS controller and a short-lived AJAX nonce. */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		unset( $hook_suffix ); // The Products submenu hook suffix is version-dependent; the page slug is the reliable screen check.
		if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['page'] ) || ! is_string( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen slug only determines whether this admin asset is needed.
			return;
		}
		$page = sanitize_key( wp_unslash( $_GET['page'] ) );
		if ( self::PAGE_SLUG !== $page ) {
			return;
		}
		$handle = 'aspire-core-rate-list-ajax';
		wp_enqueue_script(
			$handle,
			ASPIRE_CORE_URL . 'assets/admin/aspire-rate-list-ajax.js',
			array(),
			ASPIRE_CORE_VERSION,
			true
		);
		wp_localize_script(
			$handle,
			'AspireRateListAjax',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::AJAX_NONCE_ACTION ),
				'actions' => array(
					'filter' => self::AJAX_FILTER_ACTION,
					'save'   => self::AJAX_SAVE_ACTION,
					'bulk'   => self::AJAX_BULK_ACTION,
					'import' => self::AJAX_IMPORT_ACTION,
				'status' => self::AJAX_STATUS_ACTION,
				),
				'fileField' => self::FILE_FIELD,
				'strings' => array(
					'requestFailed' => __( 'The request could not be completed. Please try again.', 'aspire-core' ),
					'loading'       => __( 'Loading matching products…', 'aspire-core' ),
					'updating'      => __( 'Updating product prices…', 'aspire-core' ),
					'noProducts'    => __( 'No products are displayed in the current table.', 'aspire-core' ),
					'confirmAll'    => __( 'Apply this percentage to every simple product in the store? Current category and search filters will be ignored.', 'aspire-core' ),
					'confirmImport' => __( 'The CSV will be queued for resumable processing. Continue?', 'aspire-core' ),
					'uploadRequired' => __( 'Choose a CSV file before importing.', 'aspire-core' ),
					'percentageRequired' => __( 'Enter a percentage greater than 0 and no more than 100.', 'aspire-core' ),
					'saveComplete'  => __( 'Price edits saved.', 'aspire-core' ),
					'importQueued'  => __( 'Rate List CSV queued for processing.', 'aspire-core' ),
					'dryRunQueued'  => __( 'Rate List CSV dry-run queued. No prices will be changed.', 'aspire-core' ),
				),
			)
		);
	}

	/** Check the nonce and administrator capability required by every Rate List AJAX action. */
	private function verify_ajax_request(): void {
		if ( ! check_ajax_referer( self::AJAX_NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The security token is invalid or expired. Refresh the page and try again.', 'aspire-core' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to update the Rate List.', 'aspire-core' ) ), 403 );
		}
	}

	/** Return filtered table rows and navigation as JSON without reloading the admin page. */
	public function ajax_filter_products(): void {
		$this->verify_ajax_request();
		if ( ! self::woocommerce_available() ) {
			wp_send_json_error( array( 'message' => __( 'Import Rate List requires WooCommerce to be active.', 'aspire-core' ) ), 503 );
		}
		$filters = self::get_posted_filter_state();
		if ( is_wp_error( $filters ) ) {
			wp_send_json_error( array( 'message' => $filters->get_error_message() ), 400 );
		}
		$data = self::get_editor_data( $filters );
		ob_start();
		$this->render_product_rows( $data['products'] );
		$rows_html = (string) ob_get_clean();
		ob_start();
		$this->render_manual_pagination( $data['filters'], $data['max_pages'] );
		$pagination_html = (string) ob_get_clean();
		wp_send_json_success(
			array(
				'rows'       => $rows_html,
				'pagination' => $pagination_html,
				'count'      => sprintf(
					/* translators: 1: first matching row, 2: last matching row, 3: total matching products, 4: editable rows in the current page. */
					__( 'Showing %1$d–%2$d of %3$d matching simple products. The table displays %4$d products you can edit on this page.', 'aspire-core' ),
					$data['first'],
					$data['last'],
					$data['total'],
					count( $data['products'] )
				),
				'page'       => $data['filters']['page'],
			)
		);
	}

	/** Save valid manual prices only for products shown on the current filtered page. */
	public function ajax_save_manual_prices(): void {
		$this->verify_ajax_request();
		if ( ! self::woocommerce_available() ) {
			wp_send_json_error( array( 'message' => __( 'Import Rate List requires WooCommerce to be active.', 'aspire-core' ) ), 503 );
		}
		$filters = self::get_posted_filter_state();
		if ( is_wp_error( $filters ) ) {
			wp_send_json_error( array( 'message' => $filters->get_error_message() ), 400 );
		}
		$submitted = self::get_ajax_json_array( 'products' );
		if ( is_wp_error( $submitted ) || empty( $submitted ) || self::MAX_MANUAL_PRODUCTS < count( $submitted ) ) {
			$message = is_wp_error( $submitted ) ? $submitted->get_error_message() : __( 'Submit between 1 and 50 products from the current table.', 'aspire-core' );
			wp_send_json_error( array( 'message' => $message ), 400 );
		}
		$allowed_ids = self::get_editable_product_ids_for_page( $filters );
		$seen = array();
		$updates = array();
		foreach ( $submitted as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['id'], $item['regular_price'], $item['sale_price'] ) || ! is_scalar( $item['id'] ) || ! is_string( $item['regular_price'] ) || ! is_string( $item['sale_price'] ) ) {
				wp_send_json_error( array( 'message' => __( 'A product price row is incomplete or invalid. No prices were changed.', 'aspire-core' ) ), 400 );
			}
			$product_id_string = trim( (string) $item['id'] );
			if ( 1 !== preg_match( '/\\A[1-9][0-9]*\\z/', $product_id_string ) ) {
				wp_send_json_error( array( 'message' => __( 'A product ID is invalid. No prices were changed.', 'aspire-core' ) ), 400 );
			}
			$product_id = absint( $product_id_string );
			if ( 0 === $product_id || isset( $seen[ $product_id ] ) || ! isset( $allowed_ids[ $product_id ] ) ) {
				wp_send_json_error( array( 'message' => __( 'A product is not on the current editable page. No prices were changed.', 'aspire-core' ) ), 400 );
			}
			$seen[ $product_id ] = true;
			$regular_raw = trim( $item['regular_price'] );
			$regular_price = null;
			if ( '' !== $regular_raw ) {
				$regular_price = self::sanitize_price( $regular_raw );
				if ( is_wp_error( $regular_price ) ) {
					wp_send_json_error( array( 'message' => sprintf( __( 'Product ID %1$d, Regular Price: %2$s No prices were changed.', 'aspire-core' ), $product_id, $regular_price->get_error_message() ) ), 400 );
				}
			}
			$sale_raw = trim( $item['sale_price'] );
			$sale_price = '';
			if ( '' !== $sale_raw ) {
				$sale_price = self::sanitize_price( $sale_raw );
				if ( is_wp_error( $sale_price ) ) {
					wp_send_json_error( array( 'message' => sprintf( __( 'Product ID %1$d, Sale Price: %2$s No prices were changed.', 'aspire-core' ), $product_id, $sale_price->get_error_message() ) ), 400 );
				}
			}
			$updates[] = array(
				'id'            => $product_id,
				'regular_price' => $regular_price,
				'sale_price'    => $sale_price,
			);
		}
		if ( empty( $updates ) ) {
			wp_send_json_error( array( 'message' => __( 'No valid product prices were submitted.', 'aspire-core' ) ), 400 );
		}

		$updated = 0;
		$failed = array();
		foreach ( $updates as $update ) {
			$product_id = $update['id'];
			try {
				$product = wc_get_product( $product_id );
				if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'set_sale_price' ) || ! method_exists( $product, 'save' ) || 'simple' !== $product->get_type() || ! current_user_can( 'edit_post', $product_id ) ) {
					$failed[] = sprintf( __( 'Product ID %d is no longer an editable simple product.', 'aspire-core' ), $product_id );
					continue;
				}
				if ( null !== $update['regular_price'] ) {
					$product->set_regular_price( $update['regular_price'] );
				}
				$product->set_sale_price( $update['sale_price'] );
				$saved_id = absint( $product->save() );
				if ( $product_id !== $saved_id ) {
					$failed[] = sprintf( __( 'Prices for product ID %d could not be saved.', 'aspire-core' ), $product_id );
					continue;
				}
				self::clear_product_transients( $product_id );
				++$updated;
			} catch ( Throwable $exception ) {
				$failed[] = sprintf( __( 'Prices for product ID %d could not be saved.', 'aspire-core' ), $product_id );
			}
		}
		wp_send_json_success(
			array(
				'updated' => $updated,
				'failed'  => count( $failed ),
				'errors'  => array_slice( $failed, 0, self::MAX_DISPLAYED_ERRORS ),
				'message' => sprintf( __( 'Prices saved for %1$d product(s); %2$d could not be saved.', 'aspire-core' ), $updated, count( $failed ) ),
			)
		);
	}

	/** Apply a percentage to the current-page SKU set or to all simple products in resumable-size batches. */
	public function ajax_bulk_percentage_update(): void {
		$this->verify_ajax_request();
		if ( ! self::woocommerce_available() ) {
			wp_send_json_error( array( 'message' => __( 'Import Rate List requires WooCommerce to be active.', 'aspire-core' ) ), 503 );
		}
		$percentage_raw = isset( $_POST['percentage'] ) && is_string( $_POST['percentage'] )
			? trim( wp_unslash( $_POST['percentage'] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by sanitize_percentage.
			: '';
		$percentage = self::sanitize_percentage( $percentage_raw );
		if ( is_wp_error( $percentage ) ) {
			wp_send_json_error( array( 'message' => $percentage->get_error_message() ), 400 );
		}
		$direction = isset( $_POST['direction'] ) && is_string( $_POST['direction'] ) ? sanitize_key( wp_unslash( $_POST['direction'] ) ) : '';
		if ( ! in_array( $direction, array( 'increase', 'decrease' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Choose Increase or Decrease before applying the percentage.', 'aspire-core' ) ), 400 );
		}
		$scope = isset( $_POST['scope'] ) && is_string( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';

		if ( 'filtered' === $scope ) {
			$filters = self::get_posted_filter_state();
			if ( is_wp_error( $filters ) ) {
				wp_send_json_error( array( 'message' => $filters->get_error_message() ), 400 );
			}
			$submitted = self::get_ajax_json_array( 'products' );
			if ( is_wp_error( $submitted ) || empty( $submitted ) || self::MAX_MANUAL_PRODUCTS < count( $submitted ) ) {
				$message = is_wp_error( $submitted ) ? $submitted->get_error_message() : __( 'There are no valid product SKUs in the current table.', 'aspire-core' );
				wp_send_json_error( array( 'message' => $message ), 400 );
			}
			$data = self::get_editor_data( $filters );
			$visible = array();
			foreach ( $data['products'] as $product ) {
				$product_id = absint( $product->get_id() );
				$visible[ $product_id ] = (string) $product->get_sku();
			}
			$ids = array();
			$seen = array();
			foreach ( $submitted as $item ) {
				if ( ! is_array( $item ) || ! isset( $item['id'], $item['sku'] ) || ! is_scalar( $item['id'] ) || ! is_string( $item['sku'] ) ) {
					wp_send_json_error( array( 'message' => __( 'A submitted SKU is invalid. No prices were changed.', 'aspire-core' ) ), 400 );
				}
				$product_id_string = trim( (string) $item['id'] );
				if ( 1 !== preg_match( '/\\A[1-9][0-9]*\\z/', $product_id_string ) ) {
					wp_send_json_error( array( 'message' => __( 'A submitted product ID is invalid. No prices were changed.', 'aspire-core' ) ), 400 );
				}
				$product_id = absint( $product_id_string );
				$submitted_sku = $item['sku'];
				if ( ! isset( $visible[ $product_id ] ) || isset( $seen[ $product_id ] ) || 200 < strlen( $submitted_sku ) || ! hash_equals( $visible[ $product_id ], $submitted_sku ) ) {
					wp_send_json_error( array( 'message' => __( 'A submitted SKU is not in the current table. No prices were changed.', 'aspire-core' ) ), 400 );
				}
				$seen[ $product_id ] = true;
				$ids[] = $product_id;
			}
			$result = self::apply_percentage_to_product_ids( $ids, $percentage, $direction );
			wp_send_json_success(
				array(
					'updated' => $result['updated'],
					'failed'  => $result['failed'],
					'matched' => count( $ids ),
					'errors'  => $result['errors'],
					'message' => sprintf( __( 'Updated %1$d of %2$d products in the current table; %3$d could not be updated.', 'aspire-core' ), $result['updated'], count( $ids ), $result['failed'] ),
				)
			);
		}

		if ( 'all' !== $scope ) {
			wp_send_json_error( array( 'message' => __( 'Choose Apply to Filtered or Apply to All.', 'aspire-core' ) ), 400 );
		}
		$page = 1;
		if ( isset( $_POST['batch_page'] ) ) {
			if ( ! is_string( $_POST['batch_page'] ) ) {
				wp_send_json_error( array( 'message' => __( 'The simple-product batch number is invalid.', 'aspire-core' ) ), 400 );
			}
			$raw_page = trim( wp_unslash( $_POST['batch_page'] ) );
			if ( 1 !== preg_match( '/\\A[1-9][0-9]*\\z/', $raw_page ) || 8 < strlen( $raw_page ) ) {
				wp_send_json_error( array( 'message' => __( 'The simple-product batch number is invalid.', 'aspire-core' ) ), 400 );
			}
			$page = absint( $raw_page );
		}
		$query = self::get_filtered_product_query( 0, '', $page, self::MAX_MANUAL_PRODUCTS );
		$max_pages = max( 1, (int) $query->max_num_pages );
		$ids = is_array( $query->posts ) ? array_values( array_filter( array_map( 'absint', $query->posts ) ) ) : array();
		$result = self::apply_percentage_to_product_ids( $ids, $percentage, $direction );
		wp_send_json_success(
			array(
				'updated'   => $result['updated'],
				'failed'    => $result['failed'],
				'matched'   => count( $ids ),
				'total'     => max( 0, (int) $query->found_posts ),
				'page'      => $page,
				'max_pages' => $max_pages,
				'done'      => $page >= $max_pages,
				'errors'    => $result['errors'],
			)
		);
	}

	/** Upload and enqueue a CSV via Fetch API, retaining the resumable/dry-run queue. */
	public function ajax_import_rate_list_csv(): void {
		$this->verify_ajax_request();
		if ( ! self::woocommerce_available() ) {
			wp_send_json_error( array( 'message' => __( 'Import Rate List requires WooCommerce to be active.', 'aspire-core' ) ), 503 );
		}
		$dry_run = isset( $_POST['aspire_csv_dry_run'] ) && is_string( $_POST['aspire_csv_dry_run'] ) && '1' === wp_unslash( $_POST['aspire_csv_dry_run'] );
		$queued = $this->queue_ajax_csv_upload( $dry_run );
		if ( is_wp_error( $queued ) ) {
			wp_send_json_error( array( 'message' => $queued->get_error_message() ), 400 );
		}
		ob_start();
		Aspire_CSV_Batch_Queue::render_status( 'rate_list' );
		$status_html = (string) ob_get_clean();
		wp_send_json_success(
			array(
				'dry_run'     => $dry_run,
				'rows_total'  => absint( $queued['rows_total'] ),
				'batches'     => absint( $queued['batches'] ),
				'status_html' => $status_html,
				'active'      => Aspire_CSV_Batch_Queue::has_active_jobs( 'rate_list' ),
				'message'     => $dry_run
					? sprintf( __( 'Rate List dry-run queued: %1$d rows in %2$d resumable batch(es). No prices will be changed.', 'aspire-core' ), absint( $queued['rows_total'] ), absint( $queued['batches'] ) )
					: sprintf( __( 'Rate List import queued: %1$d rows in %2$d resumable batch(es).', 'aspire-core' ), absint( $queued['rows_total'] ), absint( $queued['batches'] ) ),
			)
		);
	}

	/** Refresh current-user CSV batch status for the asynchronous uploader. */
	public function ajax_rate_list_csv_status(): void {
		$this->verify_ajax_request();
		ob_start();
		Aspire_CSV_Batch_Queue::render_status( 'rate_list' );
		$status_html = (string) ob_get_clean();
		wp_send_json_success(
			array(
				'html'   => $status_html,
				'active' => Aspire_CSV_Batch_Queue::has_active_jobs( 'rate_list' ),
			)
		);
	}

	/** Validate, securely store, preflight, and queue the AJAX-uploaded CSV file. */
	private function queue_ajax_csv_upload( bool $dry_run ): array|WP_Error {
		if ( ! isset( $_FILES[ self::FILE_FIELD ] ) || ! is_array( $_FILES[ self::FILE_FIELD ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below before the WordPress upload API.
			return new WP_Error( 'aspire_rate_list_file_missing', __( 'Choose a CSV file to import.', 'aspire-core' ) );
		}
		$file = $_FILES[ self::FILE_FIELD ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below before the WordPress upload API.
		if ( ! isset( $file['error'], $file['name'], $file['size'], $file['tmp_name'] ) || ! is_int( $file['error'] ) || ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] ) || ! is_numeric( $file['size'] ) ) {
			return new WP_Error( 'aspire_rate_list_file_invalid', __( 'The uploaded file information is invalid.', 'aspire-core' ) );
		}
		if ( UPLOAD_ERR_NO_FILE === $file['error'] ) {
			return new WP_Error( 'aspire_rate_list_file_missing', __( 'Choose a CSV file to import.', 'aspire-core' ) );
		}
		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			return new WP_Error( 'aspire_rate_list_upload_failed', __( 'The CSV upload did not complete. Check the server upload-size limits and try again.', 'aspire-core' ) );
		}
		if ( 'csv' !== strtolower( (string) pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			return new WP_Error( 'aspire_rate_list_extension_invalid', __( 'The uploaded file must have a .csv extension.', 'aspire-core' ) );
		}
		if ( self::MAX_FILE_SIZE < (int) $file['size'] ) {
			return new WP_Error( 'aspire_rate_list_file_too_large', __( 'The CSV file exceeds the 10 MiB upload limit.', 'aspire-core' ) );
		}
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$upload = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'test_type' => false, // CSV MIME sniffing varies by OS/browser; .csv extension/size and importer schema are checked below.
				'mimes'     => array( 'csv' => 'text/csv|text/plain|application/csv|application/vnd.ms-excel|application/x-csv|text/x-csv|text/comma-separated-values' ),
			)
		);
		if ( ! is_array( $upload ) || isset( $upload['error'] ) || ! isset( $upload['file'] ) || ! is_string( $upload['file'] ) ) {
			return new WP_Error( 'aspire_rate_list_upload_store_failed', __( 'WordPress could not safely store the uploaded CSV file.', 'aspire-core' ) );
		}
		$actual_size = filesize( $upload['file'] );
		if ( false === $actual_size || self::MAX_FILE_SIZE < $actual_size ) {
			wp_delete_file( $upload['file'] );
			return new WP_Error( 'aspire_rate_list_file_too_large', __( 'The uploaded CSV file exceeds the size limit or could not be checked.', 'aspire-core' ) );
		}
		try {
			return Aspire_CSV_Batch_Queue::start( 'rate_list', $upload['file'], self::MAX_CSV_ROWS, 'SKU', true, array( 'dry_run' => $dry_run ) );
		} finally {
			wp_delete_file( $upload['file'] );
		}
	}

	/** Decode a bounded JSON array sent by the Rate List's Vanilla JS controller. */
	private static function get_ajax_json_array( string $field ): array|WP_Error {
		if ( ! isset( $_POST[ $field ] ) || ! is_string( $_POST[ $field ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and each field is validated below.
			return new WP_Error( 'aspire_rate_list_payload_missing', __( 'The submitted product data is missing or invalid.', 'aspire-core' ) );
		}
		$raw = wp_unslash( $_POST[ $field ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and each field is validated below.
		if ( 65536 < strlen( $raw ) ) {
			return new WP_Error( 'aspire_rate_list_payload_too_large', __( 'The submitted product data is too large.', 'aspire-core' ) );
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || array_values( $decoded ) !== $decoded ) {
			return new WP_Error( 'aspire_rate_list_payload_invalid', __( 'The submitted product data is invalid.', 'aspire-core' ) );
		}
		return $decoded;
	}

	/** Apply the selected direction to nonblank Regular and Sale Prices on a validated ID list. */
	private static function apply_percentage_to_product_ids( array $product_ids, float $percentage, string $direction ): array {
		$result = array( 'updated' => 0, 'failed' => 0, 'errors' => array(), 'skipped' => 0 );
		$factor = 'increase' === $direction ? 1 + ( $percentage / 100 ) : 1 - ( $percentage / 100 );
		foreach ( $product_ids as $product_id ) {
			$product_id = absint( $product_id );
			if ( 0 === $product_id || ! current_user_can( 'edit_post', $product_id ) ) {
				self::add_error( $result, sprintf( __( 'You are not allowed to edit product ID %d.', 'aspire-core' ), $product_id ) );
				continue;
			}
			try {
				$product = wc_get_product( $product_id );
			} catch ( Throwable $exception ) {
				$product = false;
			}
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || ! method_exists( $product, 'get_regular_price' ) || ! method_exists( $product, 'get_sale_price' ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'set_sale_price' ) || ! method_exists( $product, 'save' ) || 'simple' !== $product->get_type() ) {
				self::add_error( $result, sprintf( __( 'Product ID %d is no longer an editable simple product.', 'aspire-core' ), $product_id ) );
				continue;
			}
			$regular_raw = (string) $product->get_regular_price();
			$sale_raw    = (string) $product->get_sale_price();
			$regular_price = '';
			$sale_price = '';
			$has_regular = '' !== trim( $regular_raw );
			$has_sale = '' !== trim( $sale_raw );
			if ( ! $has_regular && ! $has_sale ) {
				++$result['skipped'];
				continue;
			}
			if ( $has_regular ) {
				$regular_price = self::calculate_percentage_price( $regular_raw, $factor );
				if ( is_wp_error( $regular_price ) ) {
					self::add_error( $result, sprintf( __( 'Product ID %1$d, Regular Price: %2$s', 'aspire-core' ), $product_id, $regular_price->get_error_message() ) );
					continue;
				}
			}
			if ( $has_sale ) {
				$sale_price = self::calculate_percentage_price( $sale_raw, $factor );
				if ( is_wp_error( $sale_price ) ) {
					self::add_error( $result, sprintf( __( 'Product ID %1$d, Sale Price: %2$s', 'aspire-core' ), $product_id, $sale_price->get_error_message() ) );
					continue;
				}
			}
			try {
				if ( $has_regular ) {
					$product->set_regular_price( $regular_price );
				}
				if ( $has_sale ) {
					$product->set_sale_price( $sale_price );
				}
				$saved_id = absint( $product->save() );
				if ( $product_id !== $saved_id ) {
					self::add_error( $result, sprintf( __( 'Prices for product ID %d could not be saved.', 'aspire-core' ), $product_id ) );
					continue;
				}
				self::clear_product_transients( $product_id );
				++$result['updated'];
			} catch ( Throwable $exception ) {
				self::add_error( $result, sprintf( __( 'Prices for product ID %d could not be saved.', 'aspire-core' ), $product_id ) );
			}
		}
		return $result;
	}

	/** Process one Rate List CSV chunk using the existing SKU updater. */
	public function process_csv_batch( mixed $result, array $job, string $chunk_path, array $row_numbers = array() ): mixed {
		if ( 'rate_list' !== ( $job['type'] ?? '' ) ) {
			return $result;
		}
		$context = isset( $job['context'] ) && is_array( $job['context'] ) ? $job['context'] : array();
		return $this->import_csv_file( $chunk_path, ! empty( $context['dry_run'] ), $row_numbers );
	}

	/** Add Import Rate List beneath WooCommerce Products when WooCommerce is active. */
	public function register_admin_page(): void {
		if ( ! self::woocommerce_available() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'Import Rate List', 'aspire-core' ),
			__( 'Import Rate List', 'aspire-core' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_admin_page' )
		);
	}

	/** Render the CSV uploader and its live batch status without a traditional form submission. */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to update product prices.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		if ( ! self::woocommerce_available() ) {
			wp_die( esc_html__( 'Import Rate List requires WooCommerce to be active.', 'aspire-core' ), '', array( 'response' => 503 ) );
		}
		?>
		<div class="wrap aspire-rate-list-page">
			<h1><?php esc_html_e( 'Import Rate List', 'aspire-core' ); ?></h1>
			<p><?php esc_html_e( 'The CSV importer updates existing WooCommerce products or variations by SKU and never creates products. Blank Regular Price or Sale Price cells are treated as not supplied and leave the saved price unchanged; a row with both blank prices makes no change.', 'aspire-core' ); ?></p>
			<p><?php esc_html_e( 'The CSV must contain exactly these three columns, in any order (case-insensitive):', 'aspire-core' ); ?> <code>SKU, Regular Price, Sale Price</code></p>
			<p class="description"><?php esc_html_e( 'Prices must be non-negative decimals using a period as the decimal separator. Variable/grouped parent products are not price targets; import their child products or variations by SKU. Maximum 1,000 non-empty rows and 10 MiB.', 'aspire-core' ); ?></p>
			<div id="aspire-rate-list-import-notice" class="notice inline" role="status" aria-live="polite" hidden></div>
			<div id="aspire-csv-batch-status" aria-live="polite">
				<?php Aspire_CSV_Batch_Queue::render_status( 'rate_list' ); ?>
			</div>
			<section class="aspire-rate-list-csv-upload" aria-labelledby="aspire-rate-list-csv-heading">
				<h2 id="aspire-rate-list-csv-heading"><?php esc_html_e( 'Upload Rate List CSV', 'aspire-core' ); ?></h2>
				<p>
					<label for="<?php echo esc_attr( self::FILE_FIELD ); ?>"><?php esc_html_e( 'Rate list CSV', 'aspire-core' ); ?></label>
					<input type="file" id="<?php echo esc_attr( self::FILE_FIELD ); ?>" accept=".csv,text/csv" />
					<span class="description"><?php printf( esc_html__( 'CSV only. Maximum file size: %s.', 'aspire-core' ), esc_html( size_format( self::MAX_FILE_SIZE ) ) ); ?></span>
				</p>
				<p><label><input type="checkbox" id="aspire-rate-list-dry-run" value="1" /> <?php esc_html_e( 'Dry-run preview only (count matching products without saving imported prices)', 'aspire-core' ); ?></label></p>
				<button type="button" id="aspire-rate-list-import" class="button button-primary"><?php esc_html_e( 'Import Rate List', 'aspire-core' ); ?></button>
			</section>
			<hr />
			<?php $this->render_filtered_product_editor( self::get_requested_filter_state() ); ?>
		</div>
		<?php
	}

	/** Render the category/search controls and current editable simple-product page. */
	private function render_filtered_product_editor( array $filters ): void {
		$data      = self::get_editor_data( $filters );
		$filters   = $data['filters'];
		$products  = $data['products'];
		$categories = self::get_product_categories();
		?>
		<section id="aspire-rate-list-editor" aria-labelledby="aspire-rate-list-editor-heading">
			<h2 id="aspire-rate-list-editor-heading"><?php esc_html_e( 'Manual Product Price Updates', 'aspire-core' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Search by Product Name or SKU. Search updates after you pause typing; category selection filters immediately. Only simple products are shown and editable.', 'aspire-core' ); ?></p>
			<div class="aspire-rate-list-filters">
				<label for="aspire-rate-list-category"><?php esc_html_e( 'Product Category', 'aspire-core' ); ?></label>
				<select id="aspire-rate-list-category" name="<?php echo esc_attr( self::CATEGORY_QUERY_ARG ); ?>">
					<option value="0" <?php selected( 0, $filters['category_id'] ); ?>><?php esc_html_e( 'All Product Categories', 'aspire-core' ); ?></option>
					<?php foreach ( $categories as $category ) : ?>
						<?php if ( ! is_object( $category ) || ! isset( $category->term_id, $category->name ) ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<option value="<?php echo esc_attr( (string) absint( $category->term_id ) ); ?>" <?php selected( $filters['category_id'], absint( $category->term_id ) ); ?>><?php echo esc_html( (string) $category->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<label for="aspire-rate-list-product-search"><?php esc_html_e( 'Product Name or SKU', 'aspire-core' ); ?></label>
				<input type="search" id="aspire-rate-list-product-search" class="regular-text" value="<?php echo esc_attr( $filters['search'] ); ?>" maxlength="200" autocomplete="off" />
			</div>
			<p id="aspire-rate-list-count" class="description" role="status" aria-live="polite"><?php printf( esc_html__( 'Showing %1$d–%2$d of %3$d matching simple products. The table displays %4$d products you can edit on this page.', 'aspire-core' ), $data['first'], $data['last'], $data['total'], count( $products ) ); ?></p>
			<div class="aspire-rate-list-price-actions">
				<label for="aspire-rate-list-percentage"><?php esc_html_e( 'Update prices by', 'aspire-core' ); ?></label>
				<input type="number" id="aspire-rate-list-percentage" min="0.01" max="100" step="0.01" inputmode="decimal" class="small-text" />
				<span aria-hidden="true">%</span>
				<label for="aspire-rate-list-direction" class="screen-reader-text"><?php esc_html_e( 'Percentage direction', 'aspire-core' ); ?></label>
				<select id="aspire-rate-list-direction">
					<option value="increase"><?php esc_html_e( 'Increase', 'aspire-core' ); ?></option>
					<option value="decrease"><?php esc_html_e( 'Decrease', 'aspire-core' ); ?></option>
				</select>
				<button type="button" id="aspire-rate-list-apply-filtered" class="button"><?php esc_html_e( 'Apply to Filtered', 'aspire-core' ); ?></button>
				<button type="button" id="aspire-rate-list-apply-all" class="button"><?php esc_html_e( 'Apply to All', 'aspire-core' ); ?></button>
				<p class="description"><?php esc_html_e( 'Both buttons update nonblank Regular and Sale Prices in the chosen direction. “Apply to Filtered” affects only products currently displayed in the table. “Apply to All” affects every simple product, regardless of the current filters.', 'aspire-core' ); ?></p>
			</div>
			<div id="aspire-rate-list-feedback" class="notice inline" role="status" aria-live="polite" hidden></div>
			<div class="aspire-rate-list-table-wrap" style="max-width:100%;overflow-x:auto;">
				<table id="aspire-rate-list-table" class="widefat striped">
					<thead><tr>
						<th scope="col"><?php esc_html_e( 'Product Name', 'aspire-core' ); ?></th>
						<th scope="col"><?php esc_html_e( 'SKU', 'aspire-core' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Regular Price', 'aspire-core' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Sale Price', 'aspire-core' ); ?></th>
					</tr></thead>
					<tbody id="aspire-rate-list-table-body"><?php $this->render_product_rows( $products ); ?></tbody>
				</table>
			</div>
			<div id="aspire-rate-list-pagination"><?php $this->render_manual_pagination( $filters, $data['max_pages'] ); ?></div>
			<p><button type="button" id="aspire-rate-list-save" class="button button-primary"><?php esc_html_e( 'Save All Changes on This Page', 'aspire-core' ); ?></button></p>
		</section>
		<?php
	}

	/** Query and normalize the current editor page. */
	private static function get_editor_data( array $filters ): array {
		$query = self::get_filtered_product_query( $filters['category_id'], $filters['search'], $filters['page'], self::MAX_MANUAL_PRODUCTS );
		$max_pages = max( 1, (int) $query->max_num_pages );
		if ( $filters['page'] > $max_pages ) {
			$filters['page'] = $max_pages;
			$query = self::get_filtered_product_query( $filters['category_id'], $filters['search'], $filters['page'], self::MAX_MANUAL_PRODUCTS );
		}
		$products = array();
		if ( is_array( $query->posts ) ) {
			foreach ( $query->posts as $product_id ) {
				$product_id = absint( $product_id );
				if ( 0 === $product_id || ! current_user_can( 'edit_post', $product_id ) ) {
					continue;
				}
				$product = wc_get_product( $product_id );
				if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || 'simple' !== $product->get_type() ) {
					continue;
				}
				$products[] = $product;
			}
		}
		$total = max( 0, (int) $query->found_posts );
		return array(
			'filters'   => $filters,
			'products'  => $products,
			'total'     => $total,
			'first'     => 0 < $total ? ( ( $filters['page'] - 1 ) * self::MAX_MANUAL_PRODUCTS ) + 1 : 0,
			'last'      => min( $filters['page'] * self::MAX_MANUAL_PRODUCTS, $total ),
			'max_pages' => $max_pages,
		);
	}

	/** Render safe, page-scoped editable rows; the client replaces this tbody after AJAX searches. */
	private function render_product_rows( array $products ): void {
		if ( empty( $products ) ) {
			printf( '<tr class="no-items"><td colspan="4">%s</td></tr>', esc_html__( 'No editable simple products match the current filters on this page.', 'aspire-core' ) );
			return;
		}
		foreach ( $products as $product ) {
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
				continue;
			}
			$product_id = absint( $product->get_id() );
			$name = (string) $product->get_name();
			$sku  = (string) $product->get_sku();
			?>
			<tr data-product-id="<?php echo esc_attr( (string) $product_id ); ?>" data-sku="<?php echo esc_attr( $sku ); ?>">
				<td><?php echo esc_html( $name ); ?></td>
				<td class="aspire-rate-list-sku"><?php echo esc_html( '' !== $sku ? $sku : '—' ); ?></td>
				<td>
					<label class="screen-reader-text" for="aspire-rate-regular-<?php echo esc_attr( (string) $product_id ); ?>"><?php printf( esc_html__( 'Regular Price for %s', 'aspire-core' ), esc_html( $name ) ); ?></label>
					<input type="number" id="aspire-rate-regular-<?php echo esc_attr( (string) $product_id ); ?>" data-price-field="regular_price" value="<?php echo esc_attr( (string) $product->get_regular_price() ); ?>" min="0" step="any" inputmode="decimal" />
				</td>
				<td>
					<label class="screen-reader-text" for="aspire-rate-sale-<?php echo esc_attr( (string) $product_id ); ?>"><?php printf( esc_html__( 'Sale Price for %s', 'aspire-core' ), esc_html( $name ) ); ?></label>
					<input type="number" id="aspire-rate-sale-<?php echo esc_attr( (string) $product_id ); ?>" data-price-field="sale_price" value="<?php echo esc_attr( (string) $product->get_sale_price() ); ?>" min="0" step="any" inputmode="decimal" />
				</td>
			</tr>
			<?php
		}
	}

	/** Render the WooCommerce product_cat terms used by the filter dropdown. */
	private static function get_product_categories(): array {
		if ( ! function_exists( 'get_terms' ) || ! function_exists( 'taxonomy_exists' ) || ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);
		return is_array( $terms ) ? $terms : array();
	}

	/** Read the safe, read-only filter state from the Rate List page URL. */
	private static function get_requested_filter_state(): array {
		$category_id = 0;
		if ( isset( $_GET[ self::CATEGORY_QUERY_ARG ] ) && is_scalar( $_GET[ self::CATEGORY_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter state only controls a read-only product query.
			$raw_category_id = trim( (string) wp_unslash( $_GET[ self::CATEGORY_QUERY_ARG ] ) );
			if ( 1 === preg_match( '/\\A[1-9][0-9]*\\z/', $raw_category_id ) ) {
				$maybe_category_id = absint( $raw_category_id );
				$term = 0 < $maybe_category_id ? get_term( $maybe_category_id, 'product_cat' ) : null;
				if ( is_object( $term ) && ! is_wp_error( $term ) ) {
					$category_id = $maybe_category_id;
				}
			}
		}
		$search = '';
		if ( isset( $_GET[ self::SEARCH_QUERY_ARG ] ) && is_string( $_GET[ self::SEARCH_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filter state only controls a read-only product query.
			$search = sanitize_text_field( trim( wp_unslash( $_GET[ self::SEARCH_QUERY_ARG ] ) ) );
			if ( 200 < strlen( $search ) || 200 < self::text_length( $search ) ) {
				$search = '';
			}
		}
		$page = 1;
		if ( isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Page number only selects a read-only product page.
			$raw_page = trim( (string) wp_unslash( $_GET['paged'] ) );
			if ( 1 === preg_match( '/\\A[1-9][0-9]*\\z/', $raw_page ) ) {
				$page = max( 1, absint( $raw_page ) );
			}
		}
		return array( 'category_id' => $category_id, 'search' => $search, 'page' => $page );
	}

	/** Validate the category, search, and page fields carried by a nonce-protected editor form. */
	private static function get_posted_filter_state(): array|WP_Error {
		if ( isset( $_POST[ self::CATEGORY_QUERY_ARG ] ) && ! is_string( $_POST[ self::CATEGORY_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rejected below.
			return new WP_Error( 'aspire_rate_list_invalid_category', __( 'The selected product category is invalid.', 'aspire-core' ) );
		}
		$raw_category_id = isset( $_POST[ self::CATEGORY_QUERY_ARG ] )
			? trim( wp_unslash( $_POST[ self::CATEGORY_QUERY_ARG ] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below.
			: '0';
		$category_id = 0;
		if ( '' !== $raw_category_id && '0' !== $raw_category_id ) {
			if ( 1 !== preg_match( '/\\A[1-9][0-9]*\\z/', $raw_category_id ) ) {
				return new WP_Error( 'aspire_rate_list_invalid_category', __( 'The selected product category is invalid.', 'aspire-core' ) );
			}
			$category_id = absint( $raw_category_id );
			$term = 0 < $category_id ? get_term( $category_id, 'product_cat' ) : null;
			if ( 0 === $category_id || ! is_object( $term ) || is_wp_error( $term ) ) {
				return new WP_Error( 'aspire_rate_list_invalid_category', __( 'The selected product category no longer exists. No prices were changed.', 'aspire-core' ) );
			}
		}
		if ( isset( $_POST[ self::SEARCH_QUERY_ARG ] ) && ! is_string( $_POST[ self::SEARCH_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rejected below.
			return new WP_Error( 'aspire_rate_list_invalid_search', __( 'The product search value is invalid. No prices were changed.', 'aspire-core' ) );
		}
		$raw_search = isset( $_POST[ self::SEARCH_QUERY_ARG ] )
			? trim( wp_unslash( $_POST[ self::SEARCH_QUERY_ARG ] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below.
			: '';
		$search = sanitize_text_field( $raw_search );
		if ( 200 < strlen( $search ) || 200 < self::text_length( $search ) ) {
			return new WP_Error( 'aspire_rate_list_search_too_long', __( 'Search terms may not exceed 200 characters. No prices were changed.', 'aspire-core' ) );
		}
		if ( isset( $_POST['paged'] ) && ! is_string( $_POST['paged'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Rejected below.
			return new WP_Error( 'aspire_rate_list_invalid_page', __( 'The selected product page is invalid. No prices were changed.', 'aspire-core' ) );
		}
		$raw_page = isset( $_POST['paged'] ) ? trim( wp_unslash( $_POST['paged'] ) ) : '1'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below.
		if ( 1 !== preg_match( '/\\A[1-9][0-9]*\\z/', $raw_page ) ) {
			return new WP_Error( 'aspire_rate_list_invalid_page', __( 'The selected product page is invalid. No prices were changed.', 'aspire-core' ) );
		}
		return array( 'category_id' => $category_id, 'search' => $search, 'page' => max( 1, absint( $raw_page ) ) );
	}

	/** Query one page of simple products, with an OR search over product title and SKU. */
	private static function get_filtered_product_query( int $category_id, string $search, int $page, int $per_page ): WP_Query {
		$tax_query = array(
			'relation' => 'AND',
			array(
				'taxonomy' => 'product_type',
				'field'    => 'slug',
				'terms'    => array( 'simple' ),
			),
		);
		if ( 0 < $category_id ) {
			$tax_query[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => array( $category_id ),
				'include_children' => true,
			);
		}
		$args = array(
			'post_type'              => 'product',
			'post_status'            => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page'         => max( 1, $per_page ),
			'paged'                  => max( 1, $page ),
			'orderby'                => array( 'date' => 'DESC', 'ID' => 'DESC' ),
			'tax_query'              => $tax_query,
			'fields'                 => 'ids',
			'no_found_rows'          => false,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'suppress_filters'       => false,
		);
		$search_filter = null;
		if ( '' !== $search ) {
			$args[ self::PRODUCT_SEARCH_QUERY_VAR ] = $search;
			$search_filter = static function ( string $where, WP_Query $query ) use ( $search ): string {
				if ( $search !== $query->get( self::PRODUCT_SEARCH_QUERY_VAR ) ) {
					return $where;
				}
				return self::append_product_search_where( $where, $search );
			};
			add_filter( 'posts_where', $search_filter, 10, 2 );
		}
		try {
			$query = new WP_Query( $args );
		} finally {
			if ( null !== $search_filter ) {
				remove_filter( 'posts_where', $search_filter, 10 );
			}
		}
		return $query;
	}

	/** Add a parameterized partial name-or-SKU condition to the scoped Rate List query. */
	private static function append_product_search_where( string $where, string $search ): string {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		return $where . $wpdb->prepare(
			" AND ( {$wpdb->posts}.post_title LIKE %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS aspire_rate_list_sku WHERE aspire_rate_list_sku.post_id = {$wpdb->posts}.ID AND aspire_rate_list_sku.meta_key = %s AND aspire_rate_list_sku.meta_value LIKE %s ) )",
			$like,
			'_sku',
			$like
		);
	}

	/** Return editable product IDs on the current filtered page for save-time scope validation. */
	private static function get_editable_product_ids_for_page( array $filters ): array {
		$query = self::get_filtered_product_query( $filters['category_id'], $filters['search'], $filters['page'], self::MAX_MANUAL_PRODUCTS );
		$ids = array();
		if ( is_array( $query->posts ) ) {
			foreach ( $query->posts as $product_id ) {
				$product_id = absint( $product_id );
				if ( 0 < $product_id && current_user_can( 'edit_post', $product_id ) ) {
					$ids[ $product_id ] = true;
				}
			}
		}
		return $ids;
	}

	/** Build a valid percentage value and reject values that could lower Sale Price below zero. */
	private static function sanitize_percentage( string $value ): float|WP_Error {
		$value = trim( $value );
		if ( '' === $value || 16 < strlen( $value ) || 1 !== preg_match( '/\\A(?:[0-9]+(?:\\.[0-9]{1,2})?|\\.[0-9]{1,2})\\z/', $value ) ) {
			return new WP_Error( 'aspire_rate_list_invalid_percentage', __( 'Enter a percentage greater than 0 and no more than 100, using up to two decimal places.', 'aspire-core' ) );
		}
		$percentage = (float) $value;
		if ( ! is_finite( $percentage ) || 0 >= $percentage || 100 < $percentage ) {
			return new WP_Error( 'aspire_rate_list_invalid_percentage', __( 'Percentage must be greater than 0 and no more than 100.', 'aspire-core' ) );
		}
		return $percentage;
	}

	/** Calculate a currency-formatted percentage-adjusted price without accepting invalid stored values. */
	private static function calculate_percentage_price( string $price, float $multiplier ): string|WP_Error {
		$price = trim( $price );
		if ( '' === $price || ! is_numeric( $price ) || ! is_finite( (float) $price ) || 0 > (float) $price ) {
			return new WP_Error( 'aspire_rate_list_invalid_stored_price', __( 'The existing product price is not a valid non-negative decimal.', 'aspire-core' ) );
		}
		$new_price = (float) $price * $multiplier;
		if ( ! is_finite( $new_price ) || 0 > $new_price ) {
			return new WP_Error( 'aspire_rate_list_invalid_calculated_price', __( 'The calculated product price is invalid.', 'aspire-core' ) );
		}
		$formatted = wc_format_decimal( (string) $new_price, wc_get_price_decimals(), false );
		return is_string( $formatted ) ? self::sanitize_price( $formatted ) : new WP_Error( 'aspire_rate_list_invalid_calculated_price', __( 'The calculated product price is invalid.', 'aspire-core' ) );
	}

	/** Update all products matching the selected filters, processing one page at a time. */
	private static function apply_percentage_to_filtered_products( array $filters, float $percentage ): array {
		$result = self::empty_result();
		$first_query = self::get_filtered_product_query( $filters['category_id'], $filters['search'], 1, self::MAX_MANUAL_PRODUCTS );
		$result['matched'] = max( 0, (int) $first_query->found_posts );
		$max_pages = max( 1, (int) $first_query->max_num_pages );
		$increase_factor = 1 + ( $percentage / 100 );
		$decrease_factor = 1 - ( $percentage / 100 );
		for ( $page = 1; $page <= $max_pages; ++$page ) {
			$query = 1 === $page ? $first_query : self::get_filtered_product_query( $filters['category_id'], $filters['search'], $page, self::MAX_MANUAL_PRODUCTS );
			if ( ! is_array( $query->posts ) ) {
				continue;
			}
			foreach ( $query->posts as $product_id ) {
				$product_id = absint( $product_id );
				if ( 0 === $product_id || ! current_user_can( 'edit_post', $product_id ) ) {
					self::add_error( $result, sprintf( __( 'You are not allowed to edit product ID %d.', 'aspire-core' ), $product_id ) );
					continue;
				}
				try {
					$product = wc_get_product( $product_id );
				} catch ( Throwable $exception ) {
					$product = false;
				}
				if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || ! method_exists( $product, 'get_regular_price' ) || ! method_exists( $product, 'get_sale_price' ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'set_sale_price' ) || ! method_exists( $product, 'save' ) || 'simple' !== $product->get_type() ) {
					self::add_error( $result, sprintf( __( 'Product ID %d is no longer an editable simple product.', 'aspire-core' ), $product_id ) );
					continue;
				}
				$regular_raw = (string) $product->get_regular_price();
				$sale_raw    = (string) $product->get_sale_price();
				$regular_price = '';
				$sale_price    = '';
				if ( '' !== trim( $regular_raw ) ) {
					$regular_price = self::calculate_percentage_price( $regular_raw, $increase_factor );
					if ( is_wp_error( $regular_price ) ) {
						self::add_error( $result, sprintf( __( 'Product ID %1$d, Regular Price: %2$s', 'aspire-core' ), $product_id, $regular_price->get_error_message() ) );
						continue;
					}
				}
				if ( '' !== trim( $sale_raw ) ) {
					$sale_price = self::calculate_percentage_price( $sale_raw, $decrease_factor );
					if ( is_wp_error( $sale_price ) ) {
						self::add_error( $result, sprintf( __( 'Product ID %1$d, Sale Price: %2$s', 'aspire-core' ), $product_id, $sale_price->get_error_message() ) );
						continue;
					}
				}
				$has_regular = '' !== trim( $regular_raw );
				$has_sale    = '' !== trim( $sale_raw );
				if ( ! $has_regular && ! $has_sale ) {
					continue;
				}
				try {
					if ( $has_regular ) {
						$product->set_regular_price( $regular_price );
					}
					if ( $has_sale ) {
						$product->set_sale_price( $sale_price );
					}
					$saved_id = absint( $product->save() );
					if ( $product_id !== $saved_id ) {
						self::add_error( $result, sprintf( __( 'Prices for product ID %d could not be saved.', 'aspire-core' ), $product_id ) );
						continue;
					}
					self::clear_product_transients( $product_id );
					++$result['updated'];
				} catch ( Throwable $exception ) {
					self::add_error( $result, sprintf( __( 'Prices for product ID %d could not be saved.', 'aspire-core' ), $product_id ) );
				}
			}
		}
		return $result;
	}

	/** Render pagination while preserving the category and name/SKU filters. */
	private function render_manual_pagination( array $filters, int $max_pages ): void {
		if ( 1 >= $max_pages ) {
			return;
		}
		$arguments = array( 'page' => self::PAGE_SLUG );
		if ( 0 < $filters['category_id'] ) {
			$arguments[ self::CATEGORY_QUERY_ARG ] = $filters['category_id'];
		}
		if ( '' !== $filters['search'] ) {
			$arguments[ self::SEARCH_QUERY_ARG ] = $filters['search'];
		}
		$base_url = add_query_arg( $arguments, admin_url( 'edit.php?post_type=product' ) );
		$links = paginate_links(
			array(
				'base'      => add_query_arg( 'paged', '%#%', $base_url ),
				'format'    => '',
				'current'   => $filters['page'],
				'total'     => $max_pages,
				'type'      => 'list',
				'prev_text' => __( 'Previous', 'aspire-core' ),
				'next_text' => __( 'Next', 'aspire-core' ),
			)
		);
		if ( is_string( $links ) && '' !== $links ) {
			echo '<nav class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></nav>';
		}
	}

	/** Save the current filtered page or apply a bounded percentage to all filtered products. */
	public function handle_manual_price_update(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to update product prices.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::MANUAL_NONCE_ACTION, self::MANUAL_NONCE_NAME );
		if ( ! self::woocommerce_available() ) {
			wp_die( esc_html__( 'Import Rate List requires WooCommerce to be active.', 'aspire-core' ), '', array( 'response' => 503 ) );
		}

		$filters = self::get_posted_filter_state();
		if ( is_wp_error( $filters ) ) {
			$result = self::empty_result();
			$result['manual'] = true;
			$result['fatal'] = $filters->get_error_message();
			$this->redirect_with_result( $result );
			return;
		}
		if ( isset( $_POST[ self::PERCENTAGE_SUBMIT_FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The manual editor nonce was verified above.
			$this->handle_percentage_update( $filters );
			return;
		}

		$result = self::empty_result();
		$result['manual'] = true;
		if ( ! isset( $_POST[ self::MANUAL_PRODUCTS_FIELD ] ) || ! is_array( $_POST[ self::MANUAL_PRODUCTS_FIELD ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and validated below.
			$result['fatal'] = __( 'No manual product prices were submitted.', 'aspire-core' );
			$this->redirect_with_result( $result, $filters );
			return;
		}
		$submitted_products = wp_unslash( $_POST[ self::MANUAL_PRODUCTS_FIELD ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed and validated below.
		if ( ! is_array( $submitted_products ) || empty( $submitted_products ) ) {
			$result['fatal'] = __( 'No manual product prices were submitted.', 'aspire-core' );
			$this->redirect_with_result( $result, $filters );
			return;
		}
		if ( self::MAX_MANUAL_PRODUCTS < count( $submitted_products ) ) {
			$result['fatal'] = sprintf(
				/* translators: %d: maximum number of simple products accepted per page. */
				__( 'A manual save may contain no more than %d products. No prices were changed.', 'aspire-core' ),
				self::MAX_MANUAL_PRODUCTS
			);
			$this->redirect_with_result( $result, $filters );
			return;
		}

		$allowed_product_ids = self::get_editable_product_ids_for_page( $filters );
		$seen_product_ids = array();
		foreach ( $submitted_products as $raw_product_id => $raw_values ) {
			if ( ! is_int( $raw_product_id ) && ! is_string( $raw_product_id ) ) {
				self::add_error( $result, __( 'A submitted product ID is invalid.', 'aspire-core' ) );
				continue;
			}
			$product_id_string = (string) $raw_product_id;
			if ( 1 !== preg_match( '/\\A[1-9][0-9]*\\z/', $product_id_string ) ) {
				self::add_error( $result, __( 'A submitted product ID is invalid.', 'aspire-core' ) );
				continue;
			}
			$product_id = absint( $product_id_string );
			if ( 0 === $product_id || isset( $seen_product_ids[ $product_id ] ) ) {
				self::add_error( $result, __( 'A submitted product ID is invalid or duplicated.', 'aspire-core' ) );
				continue;
			}
			$seen_product_ids[ $product_id ] = true;
			if ( ! isset( $allowed_product_ids[ $product_id ] ) ) {
				self::add_error( $result, sprintf( __( 'Product ID %d is not on the current editable filtered page.', 'aspire-core' ), $product_id ) );
				continue;
			}

			if ( ! is_array( $raw_values ) || ! array_key_exists( 'regular_price', $raw_values ) || ! is_string( $raw_values['regular_price'] ) || ! array_key_exists( 'sale_price', $raw_values ) || ! is_string( $raw_values['sale_price'] ) ) {
				self::add_error( $result, sprintf( __( 'Product ID %d is missing a valid Regular Price or Sale Price field.', 'aspire-core' ), $product_id ) );
				continue;
			}

			$regular_raw = trim( $raw_values['regular_price'] );
			$regular_price = null;
			if ( '' !== $regular_raw ) {
				$regular_price = self::sanitize_price( $regular_raw );
				if ( is_wp_error( $regular_price ) ) {
					self::add_error( $result, sprintf( __( 'Product ID %1$d, Regular Price: %2$s', 'aspire-core' ), $product_id, $regular_price->get_error_message() ) );
					continue;
				}
			}

			$sale_raw = trim( $raw_values['sale_price'] );
			$sale_price = '';
			if ( '' !== $sale_raw ) {
				$sale_price = self::sanitize_price( $sale_raw );
				if ( is_wp_error( $sale_price ) ) {
					self::add_error( $result, sprintf( __( 'Product ID %1$d, Sale Price: %2$s', 'aspire-core' ), $product_id, $sale_price->get_error_message() ) );
					continue;
				}
			}

			if ( ! current_user_can( 'edit_post', $product_id ) ) {
				self::add_error( $result, sprintf( __( 'You are not allowed to edit product ID %d.', 'aspire-core' ), $product_id ) );
				continue;
			}
			try {
				$product = wc_get_product( $product_id );
			} catch ( Throwable $exception ) {
				$product = false;
			}
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'set_sale_price' ) || ! method_exists( $product, 'save' ) || 'simple' !== $product->get_type() ) {
				self::add_error( $result, sprintf( __( 'Product ID %d is not an editable simple product.', 'aspire-core' ), $product_id ) );
				continue;
			}

			try {
				if ( null !== $regular_price ) {
					$product->set_regular_price( $regular_price );
				}
				$product->set_sale_price( $sale_price );
				$saved_id = absint( $product->save() );
				if ( $product_id !== $saved_id ) {
					self::add_error( $result, sprintf( __( 'Prices for product ID %d could not be saved.', 'aspire-core' ), $product_id ) );
					continue;
				}
				self::clear_product_transients( $product_id );
				++$result['updated'];
			} catch ( Throwable $exception ) {
				self::add_error( $result, sprintf( __( 'Prices for product ID %d could not be saved.', 'aspire-core' ), $product_id ) );
			}
		}

		$this->redirect_with_result( $result, $filters );
	}

	/** Validate the percentage and apply it only to products matched by current filters. */
	private function handle_percentage_update( array $filters ): void {
		$result = self::empty_result();
		$result['manual'] = true;
		$result['percentage'] = true;
		$raw_percentage = isset( $_POST[ self::PERCENTAGE_FIELD ] ) && is_string( $_POST[ self::PERCENTAGE_FIELD ] )
			? trim( wp_unslash( $_POST[ self::PERCENTAGE_FIELD ] ) ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below.
			: '';
		$percentage = self::sanitize_percentage( $raw_percentage );
		if ( is_wp_error( $percentage ) ) {
			$result['fatal'] = $percentage->get_error_message();
			$this->redirect_with_result( $result, $filters );
			return;
		}
		if ( 0 === $filters['category_id'] && '' === $filters['search'] ) {
			$result['fatal'] = __( 'Choose a product category or enter a Product Name/SKU search before applying a percentage. No prices were changed.', 'aspire-core' );
			$this->redirect_with_result( $result, $filters );
			return;
		}
		$result = self::apply_percentage_to_filtered_products( $filters, $percentage );
		$result['manual'] = true;
		$result['percentage'] = true;
		$this->redirect_with_result( $result, $filters );
	}

	/** Validate authorization/upload and update only existing products matched by SKU. */
	public function handle_csv_upload(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to update product prices.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );
		if ( ! self::woocommerce_available() ) {
			wp_die( esc_html__( 'Import Rate List requires WooCommerce to be active.', 'aspire-core' ), '', array( 'response' => 503 ) );
		}

		if ( ! isset( $_FILES[ self::FILE_FIELD ] ) || ! is_array( $_FILES[ self::FILE_FIELD ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below and passed to the WordPress upload API.
			$this->redirect_with_result( self::fatal_result( __( 'Choose a CSV file to import.', 'aspire-core' ) ) );
		}
		$file = $_FILES[ self::FILE_FIELD ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below and passed to the WordPress upload API.
		if ( ! isset( $file['error'], $file['name'], $file['size'], $file['tmp_name'] ) || ! is_int( $file['error'] ) || ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] ) || ! is_numeric( $file['size'] ) ) {
			$this->redirect_with_result( self::fatal_result( __( 'The uploaded file information is invalid.', 'aspire-core' ) ) );
		}
		if ( UPLOAD_ERR_NO_FILE === $file['error'] ) {
			$this->redirect_with_result( self::fatal_result( __( 'Choose a CSV file to import.', 'aspire-core' ) ) );
		}
		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			$this->redirect_with_result( self::fatal_result( __( 'The CSV upload did not complete. Check the server upload-size limits and try again.', 'aspire-core' ) ) );
		}
		if ( 'csv' !== strtolower( (string) pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			$this->redirect_with_result( self::fatal_result( __( 'The uploaded file must have a .csv extension.', 'aspire-core' ) ) );
		}
		if ( self::MAX_FILE_SIZE < (int) $file['size'] ) {
			$this->redirect_with_result( self::fatal_result( __( 'The CSV file exceeds the 10 MiB upload limit.', 'aspire-core' ) ) );
		}

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$upload = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'test_type' => false, // CSV MIME sniffing varies by OS/browser; .csv extension/size and importer schema are checked below.
				'mimes'     => array(
					'csv' => 'text/csv|text/plain|application/csv|application/vnd.ms-excel|application/x-csv|text/x-csv|text/comma-separated-values',
				),
			)
		);
		if ( ! is_array( $upload ) || isset( $upload['error'] ) || ! isset( $upload['file'] ) || ! is_string( $upload['file'] ) ) {
			$this->redirect_with_result( self::fatal_result( __( 'WordPress could not safely store the uploaded CSV file.', 'aspire-core' ) ) );
		}
		$actual_size = filesize( $upload['file'] );
		if ( false === $actual_size || self::MAX_FILE_SIZE < $actual_size ) {
			wp_delete_file( $upload['file'] );
			$this->redirect_with_result( self::fatal_result( __( 'The uploaded CSV file exceeds the size limit or could not be checked.', 'aspire-core' ) ) );
		}

		$dry_run = isset( $_POST['aspire_csv_dry_run'] ) && is_string( $_POST['aspire_csv_dry_run'] ) && '1' === wp_unslash( $_POST['aspire_csv_dry_run'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce was verified above.
		try {
			$queued = Aspire_CSV_Batch_Queue::start( 'rate_list', $upload['file'], self::MAX_CSV_ROWS, 'SKU', true, array( 'dry_run' => $dry_run ) );
		} finally {
			wp_delete_file( $upload['file'] );
		}
		if ( is_wp_error( $queued ) ) {
			$this->redirect_with_result( self::fatal_result( $queued->get_error_message() ) );
		}
		$result = self::empty_result();
		$result['queued'] = true;
		$result['dry_run'] = $dry_run;
		$result['queue_rows_total'] = absint( $queued['rows_total'] );
		$result['queue_batches'] = absint( $queued['batches'] );
		$this->redirect_with_result( $result );
	}

	/** Parse the entire bounded CSV before applying any price changes. */
	private function import_csv_file( string $file_path, bool $dry_run = false, array $row_numbers = array() ): array {
		$result = self::empty_result();
		if ( ! is_readable( $file_path ) ) {
			$result['fatal'] = __( 'The uploaded CSV file cannot be read.', 'aspire-core' );
			return $result;
		}
		$handle = fopen( $file_path, 'rb' );
		if ( false === $handle ) {
			$result['fatal'] = __( 'The uploaded CSV file could not be opened.', 'aspire-core' );
			return $result;
		}

		$records = array();
		try {
			$headers = fgetcsv( $handle, 0, ',', '"', '' );
			if ( false === $headers || ! is_array( $headers ) || empty( $headers ) ) {
				$result['fatal'] = __( 'The CSV file is empty or has no header row.', 'aspire-core' );
				return $result;
			}
			$header_indexes = self::get_header_indexes( $headers );
			if ( is_wp_error( $header_indexes ) ) {
				$result['fatal'] = $header_indexes->get_error_message();
				return $result;
			}

			$record_number = 1;
			$row_number_index = 0;
			while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
				++$record_number;
				if ( ! is_array( $row ) || self::is_empty_row( $row ) ) {
					continue;
				}
				if ( isset( $row_numbers[ $row_number_index ] ) ) {
					$record_number = absint( $row_numbers[ $row_number_index ] );
				}
				++$row_number_index;
				if ( self::MAX_CSV_ROWS <= count( $records ) ) {
					$result['fatal'] = sprintf(
						/* translators: %d: maximum number of CSV rows. */
						__( 'The CSV contains more than %d data rows. No prices were changed; split the file into smaller uploads.', 'aspire-core' ),
						self::MAX_CSV_ROWS
					);
					return $result;
				}
				$records[] = array( 'number' => $record_number, 'row' => $row );
			}
		} finally {
			fclose( $handle );
		}

		if ( empty( $records ) ) {
			$result['fatal'] = __( 'The CSV contains a header but no rate rows.', 'aspire-core' );
			return $result;
		}

		$parsed_rows = array();
		$sku_counts  = array();
		foreach ( $records as $record ) {
			$row = $record['row'];
			if ( count( $row ) !== count( self::REQUIRED_COLUMNS ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %d must contain exactly three fields: SKU, Regular Price, and Sale Price.', 'aspire-core' ), $record['number'] ) );
				continue;
			}
			$sku = self::sanitize_sku( self::get_csv_cell( $row, $header_indexes, 'sku' ) );
			if ( '' === $sku ) {
				self::add_error( $result, sprintf( __( 'CSV row %d has an empty or invalid SKU.', 'aspire-core' ), $record['number'] ) );
				continue;
			}
			$sku_key = strtolower( $sku );
			$sku_counts[ $sku_key ] = isset( $sku_counts[ $sku_key ] ) ? $sku_counts[ $sku_key ] + 1 : 1;
			$parsed_rows[] = array(
				'number'      => $record['number'],
				'sku'         => $sku,
				'sku_key'     => $sku_key,
				'regular_raw' => self::get_csv_cell( $row, $header_indexes, 'regular price' ),
				'sale_raw'    => self::get_csv_cell( $row, $header_indexes, 'sale price' ),
			);
		}

		$pending_updates = array();
		foreach ( $parsed_rows as $row ) {
			if ( 1 < $sku_counts[ $row['sku_key'] ] ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d duplicates SKU %2$s; none of the duplicate SKU rows were updated.', 'aspire-core' ), $row['number'], $row['sku'] ) );
				continue;
			}
			$regular_price = null;
			if ( '' !== trim( $row['regular_raw'] ) ) {
				$regular_price = self::sanitize_price( $row['regular_raw'] );
				if ( is_wp_error( $regular_price ) ) {
					self::add_error( $result, sprintf( __( 'CSV row %1$d: %2$s', 'aspire-core' ), $row['number'], $regular_price->get_error_message() ) );
					continue;
				}
			}
			$sale_price = null;
			if ( '' !== trim( $row['sale_raw'] ) ) {
				$sale_price = self::sanitize_price( $row['sale_raw'] );
				if ( is_wp_error( $sale_price ) ) {
					self::add_error( $result, sprintf( __( 'CSV row %1$d: Sale Price: %2$s', 'aspire-core' ), $row['number'], $sale_price->get_error_message() ) );
					continue;
				}
			}
			if ( null === $regular_price && null === $sale_price ) { continue; }

			$product_id = absint( wc_get_product_id_by_sku( $row['sku'] ) );
			if ( 0 === $product_id ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: no existing product was found for SKU %2$s; no product was created.', 'aspire-core' ), $row['number'], $row['sku'] ) );
				continue;
			}
			if ( ! current_user_can( 'edit_post', $product_id ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: you are not allowed to edit SKU %2$s.', 'aspire-core' ), $row['number'], $row['sku'] ) );
				continue;
			}
			$product = wc_get_product( $product_id );
			if ( ! is_object( $product ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'set_sale_price' ) || ! method_exists( $product, 'save' ) || ! method_exists( $product, 'get_type' ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: the product for SKU %2$s could not be loaded or does not support WooCommerce price updates.', 'aspire-core' ), $row['number'], $row['sku'] ) );
				continue;
			}
			if ( in_array( $product->get_type(), array( 'variable', 'grouped' ), true ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: SKU %2$s belongs to a variable/grouped parent. Import its child products or variations instead.', 'aspire-core' ), $row['number'], $row['sku'] ) );
				continue;
			}
			if ( $dry_run ) {
				++$result['updated'];
				continue;
			}
			$pending_updates[] = array(
				'product'       => $product,
				'regular_price' => $regular_price,
				'sale_price'    => $sale_price,
				'number'        => $row['number'],
				'sku'           => $row['sku'],
			);
		}

		foreach ( $pending_updates as $update ) {
			try {
				if ( null !== $update['regular_price'] ) { $update['product']->set_regular_price( $update['regular_price'] ); }
				if ( null !== $update['sale_price'] ) { $update['product']->set_sale_price( $update['sale_price'] ); }
				$update['product']->save();
				if ( method_exists( $update['product'], 'get_id' ) ) {
					self::clear_product_transients( absint( $update['product']->get_id() ) );
				}
				++$result['updated'];
			} catch ( Throwable $exception ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: prices for SKU %2$s could not be saved.', 'aspire-core' ), $update['number'], $update['sku'] ) );
			}
		}
		return $result;
	}

	/** Validate exactly three required CSV header labels, allowing case and order changes. */
	private static function get_header_indexes( array $headers ): array|WP_Error {
		$indexes = array();
		foreach ( $headers as $index => $header ) {
			if ( ! is_string( $header ) ) {
				return new WP_Error( 'aspire_rate_list_header_invalid', __( 'CSV column names must be text.', 'aspire-core' ) );
			}
			if ( 0 === (int) $index ) {
				$header = preg_replace( '/^\xEF\xBB\xBF/', '', $header );
			}
			$normalized = strtolower( trim( (string) preg_replace( '/\s+/', ' ', $header ) ) );
			if ( ! in_array( $normalized, self::REQUIRED_COLUMNS, true ) ) {
				return new WP_Error( 'aspire_rate_list_header_unknown', __( 'CSV headers must be exactly SKU, Regular Price, and Sale Price.', 'aspire-core' ) );
			}
			if ( isset( $indexes[ $normalized ] ) ) {
				return new WP_Error( 'aspire_rate_list_header_duplicate', __( 'The CSV contains a duplicate column header.', 'aspire-core' ) );
			}
			$indexes[ $normalized ] = (int) $index;
		}
		$missing = array_diff( self::REQUIRED_COLUMNS, array_keys( $indexes ) );
		if ( ! empty( $missing ) || count( $indexes ) !== count( self::REQUIRED_COLUMNS ) ) {
			return new WP_Error( 'aspire_rate_list_header_missing', __( 'CSV headers must contain exactly these three columns: SKU, Regular Price, Sale Price.', 'aspire-core' ) );
		}
		return $indexes;
	}

	/** Return a normalized CSV string cell. */
	private static function get_csv_cell( array $row, array $indexes, string $column ): string {
		if ( ! isset( $indexes[ $column ] ) ) {
			return '';
		}
		$index = $indexes[ $column ];
		return isset( $row[ $index ] ) && is_string( $row[ $index ] ) ? trim( $row[ $index ] ) : '';
	}

	/** Test whether a CSV row contains no non-whitespace values. */
	private static function is_empty_row( array $row ): bool {
		foreach ( $row as $cell ) {
			if ( is_string( $cell ) && '' !== trim( $cell ) ) {
				return false;
			}
		}
		return true;
	}

	/** Sanitize and bound a SKU before the WooCommerce lookup. */
	private static function sanitize_sku( string $sku ): string {
		$sku = sanitize_text_field( trim( $sku ) );
		return 200 < strlen( $sku ) ? '' : $sku;
	}

	/** Count Unicode characters where the multibyte extension is available. */
	private static function text_length( string $value ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/** Accept a non-negative decimal and format it to the store's currency precision. */
	private static function sanitize_price( string $value ): string|WP_Error {
		$value = trim( $value );
		if ( '' === $value || 32 < strlen( $value ) || 1 !== preg_match( '/\A(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)\z/', $value ) ) {
			return new WP_Error( 'aspire_rate_list_invalid_price', __( 'Price must be a non-negative decimal using a period as the decimal separator.', 'aspire-core' ) );
		}
		$formatted = wc_format_decimal( $value, wc_get_price_decimals(), false );
		if ( ! is_string( $formatted ) || ! is_numeric( $formatted ) || ! is_finite( (float) $formatted ) || 0 > (float) $formatted ) {
			return new WP_Error( 'aspire_rate_list_invalid_price', __( 'Price is not a valid WooCommerce decimal.', 'aspire-core' ) );
		}
		return $formatted;
	}

	/** Invalidate WooCommerce's product price/transient caches after a manual save. */
	private static function clear_product_transients( int $product_id ): void {
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( absint( $product_id ) );
		}
	}

	/** Check WooCommerce's public APIs required by this page. */
	private static function woocommerce_available(): bool {
		return function_exists( 'wc_get_product' )
			&& function_exists( 'wc_get_products' )
			&& function_exists( 'wc_get_product_id_by_sku' )
			&& function_exists( 'wc_format_decimal' )
			&& function_exists( 'wc_get_price_decimals' );
	}

	/** Start a fresh import result. */
	private static function empty_result(): array {
		return array(
			'updated' => 0,
			'failed'  => 0,
			'errors'  => array(),
			'fatal'   => '',
		);
	}

	/** Build a fatal upload/CSV error result. */
	private static function fatal_result( string $message ): array {
		$result = self::empty_result();
		$result['fatal'] = $message;
		return $result;
	}

	/** Add a bounded, plain-text row error. */
	private static function add_error( array &$result, string $message ): void {
		++$result['failed'];
		if ( self::MAX_DISPLAYED_ERRORS > count( $result['errors'] ) ) {
			$result['errors'][] = sanitize_text_field( $message );
		}
	}

	/** Store one user-scoped result and redirect back to the Products submenu/filter state. */
	private function redirect_with_result( array $result, array $filters = array() ): void {
		$token = strtolower( wp_generate_password( 32, false, false ) );
		$key   = self::RESULT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token;
		set_transient( $key, $result, self::TRANSIENT_TTL );
		$arguments = array(
			'page'                 => self::PAGE_SLUG,
			self::RESULT_QUERY_ARG => $token,
		);
		if ( isset( $filters['category_id'] ) && 0 < absint( $filters['category_id'] ) ) {
			$arguments[ self::CATEGORY_QUERY_ARG ] = absint( $filters['category_id'] );
		}
		if ( isset( $filters['search'] ) && is_string( $filters['search'] ) && '' !== $filters['search'] ) {
			$arguments[ self::SEARCH_QUERY_ARG ] = $filters['search'];
		}
		if ( isset( $filters['page'] ) && 1 < absint( $filters['page'] ) ) {
			$arguments['paged'] = absint( $filters['page'] );
		}
		$url = add_query_arg( $arguments, admin_url( 'edit.php?post_type=product' ) );
		wp_safe_redirect( $url );
		exit;
	}

	/** Consume and delete the current user's one-time result token. */
	private function consume_result(): ?array {
		if ( ! isset( $_GET[ self::RESULT_QUERY_ARG ] ) || ! is_string( $_GET[ self::RESULT_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token retrieves a user-scoped one-time message only.
			return null;
		}
		$token = sanitize_key( wp_unslash( $_GET[ self::RESULT_QUERY_ARG ] ) );
		if ( '' === $token ) {
			return null;
		}
		$key    = self::RESULT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token;
		$result = get_transient( $key );
		delete_transient( $key );
		return is_array( $result ) ? $result : null;
	}

	/** Render escaped result counts and at most twenty error strings. */
	private function render_result( ?array $result ): void {
		if ( null === $result ) {
			return;
		}
		$fatal = isset( $result['fatal'] ) && is_string( $result['fatal'] ) ? $result['fatal'] : '';
		if ( '' !== $fatal ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $fatal ) );
			return;
		}
		if ( ! empty( $result['queued'] ) ) {
			$message = ! empty( $result['dry_run'] )
				? sprintf( __( 'Rate List dry-run preview queued: %1$d row(s) in %2$d resumable batch(es). No prices will be changed.', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) )
				: sprintf( __( 'Rate List import queued: %1$d row(s) in %2$d resumable batch(es).', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) );
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( $message ) );
			return;
		}
		$updated = isset( $result['updated'] ) ? absint( $result['updated'] ) : 0;
		$failed  = isset( $result['failed'] ) ? absint( $result['failed'] ) : 0;
		$notice_class = 0 === $failed ? 'notice-success' : 'notice-warning';
		if ( ! empty( $result['percentage'] ) ) {
			$matched = isset( $result['matched'] ) ? absint( $result['matched'] ) : 0;
			if ( 0 === $matched ) {
				$summary = __( 'No products matched the selected filters; no prices were changed.', 'aspire-core' );
				$notice_class = 'notice-info';
			} else {
				$summary = sprintf( __( 'Percentage price update saved for %1$d of %2$d filtered products. Products with errors: %3$d.', 'aspire-core' ), $updated, $matched, $failed );
				if ( 0 === $updated && 0 === $failed ) {
					$notice_class = 'notice-info';
				}
			}
		} elseif ( ! empty( $result['manual'] ) ) {
			$summary = sprintf(
				/* translators: 1: saved simple product count, 2: number of rows with errors. */
				_n( 'Manual prices saved for %1$d product. Rows with errors: %2$d.', 'Manual prices saved for %1$d products. Rows with errors: %2$d.', $updated, 'aspire-core' ),
				$updated,
				$failed
			);
		} else {
			$summary = sprintf( __( 'Existing products updated: %1$d. Rows with errors: %2$d. No new products were created.', 'aspire-core' ), $updated, $failed );
		}
		printf(
			'<div class="notice %1$s"><p>%2$s</p></div>',
			$notice_class,
			esc_html( $summary )
		);
		if ( isset( $result['errors'] ) && is_array( $result['errors'] ) && ! empty( $result['errors'] ) ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Some rows were not updated:', 'aspire-core' ) . '</p><ul>';
			foreach ( array_slice( $result['errors'], 0, self::MAX_DISPLAYED_ERRORS ) as $error ) {
				if ( is_string( $error ) ) {
					printf( '<li>%s</li>', esc_html( $error ) );
				}
			}
			echo '</ul></div>';
		}
	}
}
