<?php
declare( strict_types=1 );
/**
 * SKU-based WooCommerce simple-product CSV importer with safe category creation and image queueing.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Adds Products > Import Full Products without changing the existing rate-list importer. */
final class Aspire_WC_Full_Product_Importer {

	public const PAGE_SLUG             = 'aspire-import-full-products';
	public const POST_ACTION           = 'aspire_core_import_full_products';
	public const NONCE_ACTION          = 'aspire_core_import_full_products';
	public const NONCE_NAME            = 'aspire_core_import_full_products_nonce';
	public const FILE_FIELD            = 'aspire_full_products_csv';
	public const MAX_FILE_SIZE         = 10485760;
	public const MAX_CSV_ROWS          = 150;
	public const IMAGE_QUEUE_CRON_HOOK = 'aspire_core_process_product_image_queue';

	private const RESULT_QUERY_ARG          = 'aspire_full_product_import_result';
	private const RESULT_TRANSIENT_PREFIX   = 'aspire_full_product_import_result_';
	private const IMAGE_QUEUE_META          = '_aspire_full_product_import_image_url';
	private const IMAGE_ERROR_META          = '_aspire_full_product_import_image_error';
	private const IMAGE_WORKER_LOCK_OPTION  = 'aspire_core_product_image_worker_lock';
	private const REQUIRED_COLUMNS          = array( 'sku', 'name', 'regular price', 'sale price', 'categories', 'image url' );
	private const OPTIONAL_COLUMNS          = array( 'sample type', 'fasting required', 'fasting hours', 'report time value', 'report time unit' );
	private const MAX_DISPLAYED_MESSAGES    = 20;
	private const TRANSIENT_TTL             = 600;
	private const IMAGE_QUEUE_DELAY         = 5;
	private const IMAGE_RETRY_DELAY         = 30;
	private const IMAGE_WATCHDOG_DELAY      = 60;
	private const IMAGE_WORKER_LOCK_TTL     = 180;
	private const IMAGE_HTTP_TIMEOUT        = 8;
	private const IMAGE_MAX_RESPONSE_SIZE   = 15728640;
	private const MAX_SKU_LENGTH            = 200;
	private const MAX_PRODUCT_NAME_LENGTH   = 1000;
	private const MAX_CATEGORY_NAME_LENGTH  = 200;
	private const MAX_CATEGORIES_PER_PRODUCT = 50;

	private string $active_image_import_url = '';
	private ?string $worker_lock_token = null;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ), 100 );
		add_action( 'admin_post_' . self::POST_ACTION, array( $this, 'handle_csv_upload' ) );
		add_action( self::IMAGE_QUEUE_CRON_HOOK, array( $this, 'process_next_product_image' ) );
		add_filter( 'aspire_csv_batch_process', array( $this, 'process_csv_batch' ), 10, 4 );
		add_action( 'init', array( self::class, 'schedule_pending_images' ), 30 );
	}

	/** Process one queued full-product chunk and resume any queued image work. */
	public function process_csv_batch( mixed $result, array $job, string $chunk_path, array $row_numbers = array() ): mixed {
		if ( 'full_products' !== ( $job['type'] ?? '' ) ) {
			return $result;
		}
		$context = isset( $job['context'] ) && is_array( $job['context'] ) ? $job['context'] : array();
		$batch_result = $this->import_csv_file( $chunk_path, ! empty( $context['dry_run'] ), $row_numbers );
		if ( empty( $context['dry_run'] ) && ! empty( $batch_result['images_queued'] ) ) {
			self::schedule_pending_images();
		}
		return $batch_result;
	}

	/** Add the full-product importer after the existing Products submenu pages. */
	public function register_admin_page(): void {
		if ( ! self::woocommerce_available() || ! current_user_can( 'edit_products' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'Import Full Products', 'aspire-core' ),
			__( 'Import Full Products', 'aspire-core' ),
			'edit_products',
			self::PAGE_SLUG,
			array( $this, 'render_admin_page' )
		);
	}

	/** Render the upload form and the one-time import summary. */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to import WooCommerce products.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		if ( ! self::woocommerce_available() ) {
			wp_die( esc_html__( 'Import Full Products requires WooCommerce to be active.', 'aspire-core' ), '', array( 'response' => 503 ) );
		}

		$result = $this->consume_result();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import Full Products', 'aspire-core' ); ?></h1>
			<p><?php esc_html_e( 'Update existing simple products by SKU or create a new simple product when the SKU does not exist. Any existing non-simple product type, including variable, grouped, external, or variation products, is reported as unsupported and is never duplicated.', 'aspire-core' ); ?></p>
			<p><?php esc_html_e( 'These six columns are required, in any order (labels are case-insensitive):', 'aspire-core' ); ?> <code>SKU, Name, Regular Price, Sale Price, Categories, Image URL</code></p>
			<p><?php esc_html_e( 'Optional columns: Sample Type, Fasting Required, Fasting Hours, Report Time Value, and Report Time Unit. Populated optional field values map to the existing Aspire WooCommerce metadata; blank/omitted custom-field cells preserve current values.', 'aspire-core' ); ?></p>
			<p class="description"><?php esc_html_e( 'For existing products, blank price cells and a blank Categories cell preserve the current values. For new products, blank prices remain unset. Categories is a comma-separated list of independent category names; missing categories are created automatically. An Image URL is queued only when the product has no image. Imports resume in 50-row background batches. Image downloads run one at a time in WordPress Cron. Maximum 150 non-empty rows and 10 MiB.', 'aspire-core' ); ?></p>
			<?php $this->render_result( $result ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::POST_ACTION ); ?>" />
				<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) self::MAX_FILE_SIZE ); ?>" />
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( self::FILE_FIELD ); ?>"><?php esc_html_e( 'Product CSV file', 'aspire-core' ); ?></label></th>
							<td>
								<input type="file" id="<?php echo esc_attr( self::FILE_FIELD ); ?>" name="<?php echo esc_attr( self::FILE_FIELD ); ?>" accept=".csv,text/csv" required />
								<p class="description"><?php printf( esc_html__( 'CSV only. Maximum file size: %s.', 'aspire-core' ), esc_html( size_format( self::MAX_FILE_SIZE ) ) ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<p><label><input type="checkbox" name="aspire_csv_dry_run" value="1" /> <?php esc_html_e( 'Dry-run preview only (count new products and updates without saving products, prices, categories, or images)', 'aspire-core' ); ?></label></p>
				<?php submit_button( __( 'Import Full Products', 'aspire-core' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** Validate authorization and upload before parsing any product data. */
	public function handle_csv_upload(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to import WooCommerce products.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );
		if ( ! self::woocommerce_available() ) {
			wp_die( esc_html__( 'Import Full Products requires WooCommerce to be active.', 'aspire-core' ), '', array( 'response' => 503 ) );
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
			$queued = Aspire_CSV_Batch_Queue::start( 'full_products', $upload['file'], self::MAX_CSV_ROWS, 'SKU', true, array( 'dry_run' => $dry_run ) );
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

	/** Parse and validate the entire bounded CSV before applying any product writes. */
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
						__( 'The CSV contains more than %d data rows. No products were changed; split the file into smaller uploads.', 'aspire-core' ),
						self::MAX_CSV_ROWS
					);
					return $result;
				}
				$records[] = array(
					'number' => $record_number,
					'row'    => $row,
				);
			}
		} finally {
			fclose( $handle );
		}

		if ( empty( $records ) ) {
			$result['fatal'] = __( 'The CSV contains a header but no product rows.', 'aspire-core' );
			return $result;
		}

		$prepared_rows = array();
		$sku_counts    = array();
		foreach ( $records as $record ) {
			$row = $record['row'];
			if ( count( $row ) !== count( $header_indexes ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %d must contain exactly six fields matching the header.', 'aspire-core' ), $record['number'] ) );
				continue;
			}

			$sku = self::sanitize_sku( self::get_csv_cell( $row, $header_indexes, 'sku' ) );
			if ( '' === $sku ) {
				self::add_error( $result, sprintf( __( 'CSV row %d has an empty or invalid SKU (maximum 200 characters).', 'aspire-core' ), $record['number'] ) );
				continue;
			}
			$sku_key = self::normalize_sku_key( $sku );
			$sku_counts[ $sku_key ] = isset( $sku_counts[ $sku_key ] ) ? $sku_counts[ $sku_key ] + 1 : 1;

			$clean_record = self::validate_row( $row, $header_indexes, $sku, $sku_key );
			if ( is_wp_error( $clean_record ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: %2$s', 'aspire-core' ), $record['number'], $clean_record->get_error_message() ) );
				continue;
			}
			$clean_record['number'] = $record['number'];
			$prepared_rows[] = $clean_record;
		}

		foreach ( $prepared_rows as $record ) {
			if ( 1 < $sku_counts[ $record['sku_key'] ] ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d duplicates SKU %2$s; all rows for that SKU were skipped.', 'aspire-core' ), $record['number'], $record['sku'] ) );
				continue;
			}

			if ( $dry_run ) {
				$product_id = absint( wc_get_product_id_by_sku( $record['sku'] ) );
				if ( 0 === $product_id ) {
					if ( ! current_user_can( 'edit_products' ) ) {
						self::add_error( $result, sprintf( __( 'CSV row %1$d: you are not allowed to create the product for SKU %2$s.', 'aspire-core' ), $record['number'], $record['sku'] ) );
						continue;
					}
					if ( null !== $record['categories'] && ! taxonomy_exists( 'product_cat' ) ) {
						self::add_error( $result, sprintf( __( 'CSV row %1$d: WooCommerce product categories are not available.', 'aspire-core' ), $record['number'] ) );
						continue;
					}
					++$result['created'];
					continue;
				}
				$product = wc_get_product( $product_id );
				if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || ! method_exists( $product, 'get_image_id' ) || ! method_exists( $product, 'set_name' ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'set_sale_price' ) || ! method_exists( $product, 'save' ) ) {
					self::add_error( $result, sprintf( __( 'CSV row %1$d: the product matching SKU %2$s could not be loaded.', 'aspire-core' ), $record['number'], $record['sku'] ) );
					continue;
				}
				if ( 'simple' !== $product->get_type() ) {
					self::add_error( $result, sprintf( __( 'CSV row %1$d: SKU %2$s matches a %3$s product; only simple products can be updated.', 'aspire-core' ), $record['number'], $record['sku'], sanitize_text_field( (string) $product->get_type() ) ) );
					continue;
				}
				if ( ! current_user_can( 'edit_post', $product_id ) ) {
					self::add_error( $result, sprintf( __( 'CSV row %1$d: you are not allowed to edit the product matching SKU %2$s.', 'aspire-core' ), $record['number'], $record['sku'] ) );
					continue;
				}
				if ( null !== $record['categories'] && ( ! method_exists( $product, 'set_category_ids' ) || ! taxonomy_exists( 'product_cat' ) ) ) {
					self::add_error( $result, sprintf( __( 'CSV row %1$d: product categories are not available for the matching product.', 'aspire-core' ), $record['number'] ) );
					continue;
				}
				++$result['updated'];
				continue;
			}

			try {
				$upsert = self::upsert_product( $record );
			} catch ( Throwable $exception ) {
				$upsert = new WP_Error( 'aspire_full_product_unexpected_error', __( 'An unexpected error prevented this product from being saved.', 'aspire-core' ) );
			}
			if ( is_wp_error( $upsert ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: %2$s', 'aspire-core' ), $record['number'], $upsert->get_error_message() ) );
				continue;
			}

			++$result[ $upsert['created'] ? 'created' : 'updated' ];
			if ( '' !== $record['image_url'] && ( $upsert['created'] || $upsert['image_missing'] ) ) {
				if ( self::queue_product_image( $upsert['product_id'], $record['image_url'] ) ) {
					++$result['images_queued'];
				} else {
					self::add_warning( $result, sprintf( __( 'CSV row %1$d: the product was saved, but its image could not be queued.', 'aspire-core' ), $record['number'] ) );
				}
			}
		}

		return $result;
	}

	/** Sanitize every provided cell; blank update values are represented as null and preserved. */
	private static function validate_row( array $row, array $header_indexes, string $sku, string $sku_key ): array|WP_Error {
		$name = sanitize_text_field( self::get_csv_cell( $row, $header_indexes, 'name' ) );
		if ( '' === $name ) {
			return new WP_Error( 'aspire_full_product_missing_name', __( 'Name is required.', 'aspire-core' ) );
		}
		if ( self::MAX_PRODUCT_NAME_LENGTH < strlen( $name ) ) {
			return new WP_Error( 'aspire_full_product_name_too_long', __( 'Name must not exceed 1,000 bytes.', 'aspire-core' ) );
		}

		$regular_raw = self::get_csv_cell( $row, $header_indexes, 'regular price' );
		$regular_price = null;
		if ( '' !== $regular_raw ) {
			$regular_price = self::sanitize_price( $regular_raw );
			if ( is_wp_error( $regular_price ) ) {
				return new WP_Error( 'aspire_full_product_invalid_regular_price', sprintf( __( 'Regular Price: %s', 'aspire-core' ), $regular_price->get_error_message() ) );
			}
		}

		$sale_raw = self::get_csv_cell( $row, $header_indexes, 'sale price' );
		$sale_price = null;
		if ( '' !== $sale_raw ) {
			$sale_price = self::sanitize_price( $sale_raw );
			if ( is_wp_error( $sale_price ) ) {
				return new WP_Error( 'aspire_full_product_invalid_sale_price', sprintf( __( 'Sale Price: %s', 'aspire-core' ), $sale_price->get_error_message() ) );
			}
		}

		$categories = self::parse_categories( self::get_csv_cell( $row, $header_indexes, 'categories' ) );
		if ( is_wp_error( $categories ) ) {
			return $categories;
		}
		$image_url = self::validate_image_url( self::get_csv_cell( $row, $header_indexes, 'image url' ) );
		if ( is_wp_error( $image_url ) ) {
			return $image_url;
		}
		$custom_fields = self::parse_custom_fields( $row, $header_indexes );
		if ( is_wp_error( $custom_fields ) ) {
			return $custom_fields;
		}

		return array(
			'sku'           => $sku,
			'sku_key'       => $sku_key,
			'name'          => $name,
			'regular_price' => $regular_price,
			'sale_price'    => $sale_price,
			'categories'    => $categories,
			'image_url'     => $image_url,
			'custom_fields' => $custom_fields,
		);
	}

	/** Parse the optional Lab Test Details columns without changing blank/omitted metadata. */
	private static function parse_custom_fields( array $row, array $header_indexes ): array|WP_Error {
		$definitions = array(
			'sample type'       => Aspire_WC_Fields::META_SAMPLE_TYPE,
			'fasting required'  => Aspire_WC_Fields::META_FASTING_REQ,
			'fasting hours'     => Aspire_WC_Fields::META_FASTING_HOURS,
			'report time value' => Aspire_WC_Fields::META_REPORT_TIME_VAL,
			'report time unit'  => Aspire_WC_Fields::META_REPORT_TIME_UNIT,
		);
		$custom_fields = array();
		foreach ( $definitions as $column => $meta_key ) {
			if ( ! isset( $header_indexes[ $column ] ) ) {
				continue;
			}
			$raw = self::get_csv_cell( $row, $header_indexes, $column );
			if ( '' === $raw ) {
				$custom_fields[ $meta_key ] = null;
				continue;
			}
			switch ( $column ) {
				case 'sample type':
					$value = sanitize_text_field( $raw );
					if ( 200 < strlen( $value ) ) {
						return new WP_Error( 'aspire_full_product_sample_type_too_long', __( 'Sample Type must not exceed 200 bytes.', 'aspire-core' ) );
					}
					$custom_fields[ $meta_key ] = $value;
					break;
				case 'fasting required':
					$value = strtolower( sanitize_text_field( $raw ) );
					if ( ! in_array( $value, Aspire_WC_Fields::FASTING_VALUES, true ) ) {
						return new WP_Error( 'aspire_full_product_fasting_invalid', __( 'Fasting Required must be yes or no.', 'aspire-core' ) );
					}
					$custom_fields[ $meta_key ] = $value;
					break;
				case 'fasting hours':
				case 'report time value':
					$value = trim( $raw );
					if ( 1 !== preg_match( '/\A[0-9]+\z/', $value ) ) {
						$value = false;
					} else {
						$value = ltrim( $value, '0' );
						$value = '' === $value ? '0' : $value;
						$value = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
					}
					if ( false === $value ) {
						$label = 'fasting hours' === $column ? __( 'Fasting Hours', 'aspire-core' ) : __( 'Report Time Value', 'aspire-core' );
						return new WP_Error( 'aspire_full_product_integer_field_invalid', sprintf( __( '%1$s must be a whole non-negative number.', 'aspire-core' ), $label ) );
					}
					$custom_fields[ $meta_key ] = $value;
					break;
				case 'report time unit':
					$value = strtolower( sanitize_text_field( $raw ) );
					if ( ! in_array( $value, Aspire_WC_Fields::REPORT_TIME_UNITS, true ) ) {
						return new WP_Error( 'aspire_full_product_report_unit_invalid', __( 'Report Time Unit must be hours or days.', 'aspire-core' ) );
					}
					$custom_fields[ $meta_key ] = $value;
					break;
			}
		}
		return $custom_fields;
	}

	/** Insert a new simple product or update an existing, individually editable simple product. */
	private static function upsert_product( array $record ): array|WP_Error {
		$product_id = absint( wc_get_product_id_by_sku( $record['sku'] ) );
		if ( 0 < $product_id ) {
			return self::update_existing_product( $product_id, $record );
		}
		return self::create_simple_product( $record );
	}

	/** Update an existing simple product while preserving blank fields and rolling categories back on save failure. */
	private static function update_existing_product( int $product_id, array $record ): array|WP_Error {
		$product = wc_get_product( $product_id );
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || ! method_exists( $product, 'get_image_id' ) || ! method_exists( $product, 'set_name' ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'set_sale_price' ) || ! method_exists( $product, 'save' ) || ! method_exists( $product, 'update_meta_data' ) ) {
			return new WP_Error( 'aspire_full_product_load_failed', sprintf( __( 'The product matching SKU %s could not be loaded.', 'aspire-core' ), $record['sku'] ) );
		}
		if ( 'simple' !== $product->get_type() ) {
			return new WP_Error( 'aspire_full_product_unsupported_type', sprintf( __( 'SKU %1$s matches a %2$s product. This importer updates existing simple products only; no product was changed.', 'aspire-core' ), $record['sku'], sanitize_text_field( (string) $product->get_type() ) ) );
		}
		if ( ! current_user_can( 'edit_post', $product_id ) ) {
			return new WP_Error( 'aspire_full_product_forbidden', sprintf( __( 'You are not allowed to edit the product matching SKU %s.', 'aspire-core' ), $record['sku'] ) );
		}
		if ( null !== $record['categories'] && ! method_exists( $product, 'set_category_ids' ) ) {
			return new WP_Error( 'aspire_full_product_categories_unsupported', __( 'This simple product does not support WooCommerce category updates.', 'aspire-core' ) );
		}

		$previous_category_ids = null;
		$assigned_category_ids = null;
		if ( null !== $record['categories'] ) {
			$previous_categories = wp_get_object_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
			if ( is_wp_error( $previous_categories ) ) {
				return new WP_Error( 'aspire_full_product_categories_read_failed', __( 'The current product categories could not be read.', 'aspire-core' ) );
			}
			$previous_category_ids = array_map( 'absint', $previous_categories );
			$category_result = self::replace_product_categories( $product_id, $record['categories'] );
			if ( is_wp_error( $category_result ) ) {
				self::restore_product_categories( $product_id, $previous_category_ids );
				return $category_result;
			}
			$assigned_category_ids = $category_result;
		}

		try {
			$product->set_name( $record['name'] );
			if ( null !== $assigned_category_ids ) {
				$product->set_category_ids( $assigned_category_ids );
			}
			if ( null !== $record['regular_price'] ) {
				$product->set_regular_price( $record['regular_price'] );
			}
			if ( null !== $record['sale_price'] ) {
				$product->set_sale_price( $record['sale_price'] );
			}
			foreach ( $record['custom_fields'] as $meta_key => $value ) {
				if ( null !== $value ) {
					$product->update_meta_data( $meta_key, $value );
				}
			}
			$saved_id = absint( $product->save() );
			if ( $product_id !== $saved_id ) {
				if ( null !== $previous_category_ids ) {
					self::restore_product_categories( $product_id, $previous_category_ids );
				}
				return new WP_Error( 'aspire_full_product_save_failed', sprintf( __( 'The product matching SKU %s could not be saved.', 'aspire-core' ), $record['sku'] ) );
			}
		} catch ( Throwable $exception ) {
			if ( null !== $previous_category_ids ) {
				self::restore_product_categories( $product_id, $previous_category_ids );
			}
			return new WP_Error( 'aspire_full_product_save_failed', sprintf( __( 'The product matching SKU %s could not be saved.', 'aspire-core' ), $record['sku'] ) );
		}

		$image_missing = false;
		try {
			$verified_product = wc_get_product( $product_id );
			$image_missing = is_object( $verified_product )
				&& method_exists( $verified_product, 'get_image_id' )
				&& 0 === absint( $verified_product->get_image_id() );
		} catch ( Throwable $exception ) {
			// The product save already succeeded; conservatively skip its optional image queue if reload fails.
		}

		return array(
			'product_id'    => $product_id,
			'created'       => false,
			'image_missing' => $image_missing,
		);
	}

	/** Create a WooCommerce simple product and remove it if category assignment fails. */
	private static function create_simple_product( array $record ): array|WP_Error {
		$product = null;
		$product_id = 0;
		try {
			$product = new WC_Product_Simple();
			$product->set_sku( $record['sku'] );
			$product->set_name( $record['name'] );
			$product->set_status( current_user_can( 'publish_products' ) ? 'publish' : 'draft' );
			if ( null !== $record['regular_price'] ) {
				$product->set_regular_price( $record['regular_price'] );
			}
			if ( null !== $record['sale_price'] ) {
				$product->set_sale_price( $record['sale_price'] );
			}
			foreach ( $record['custom_fields'] as $meta_key => $value ) {
				if ( null !== $value ) {
					$product->update_meta_data( $meta_key, $value );
				}
			}
			$product_id = absint( $product->save() );
		} catch ( Throwable $exception ) {
			if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
				$product_id = absint( $product->get_id() );
			}
			if ( 0 < $product_id ) {
				self::delete_created_product( $product, $product_id );
			}
			return new WP_Error( 'aspire_full_product_create_failed', sprintf( __( 'A simple product for SKU %s could not be created.', 'aspire-core' ), $record['sku'] ) );
		}

		if ( 0 === $product_id ) {
			if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
				$product_id = absint( $product->get_id() );
			}
			if ( 0 < $product_id ) {
				self::delete_created_product( $product, $product_id );
			}
			return new WP_Error( 'aspire_full_product_create_failed', sprintf( __( 'A simple product for SKU %s could not be created.', 'aspire-core' ), $record['sku'] ) );
		}
		if ( null !== $record['categories'] ) {
			try {
				$category_result = self::replace_product_categories( $product_id, $record['categories'] );
			} catch ( Throwable $exception ) {
				self::delete_created_product( $product, $product_id );
				return new WP_Error( 'aspire_full_product_category_assign_failed', __( 'Product categories could not be assigned.', 'aspire-core' ) );
			}
			if ( is_wp_error( $category_result ) ) {
				self::delete_created_product( $product, $product_id );
				return $category_result;
			}
		}

		$verified_product = null;
		try {
			$verified_product = wc_get_product( $product_id );
			$verified = is_object( $verified_product )
				&& method_exists( $verified_product, 'get_image_id' )
				&& method_exists( $verified_product, 'get_type' )
				&& 'simple' === $verified_product->get_type();
			$image_missing = $verified && 0 === absint( $verified_product->get_image_id() );
		} catch ( Throwable $exception ) {
			$verified = false;
			$image_missing = false;
		}
		if ( ! $verified ) {
			self::delete_created_product( $product, $product_id );
			return new WP_Error( 'aspire_full_product_verify_failed', sprintf( __( 'The new simple product for SKU %s could not be verified.', 'aspire-core' ), $record['sku'] ) );
		}

		return array(
			'product_id'    => $product_id,
			'created'       => true,
			'image_missing' => $image_missing,
		);
	}

	/** Replace a simple product's category set; string terms are sanitized and auto-created by WordPress. */
	private static function replace_product_categories( int $product_id, array $categories ): array|WP_Error {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return new WP_Error( 'aspire_full_product_taxonomy_missing', __( 'WooCommerce product categories are not available.', 'aspire-core' ) );
		}
		try {
			$term_taxonomy_ids = wp_set_object_terms( $product_id, $categories, 'product_cat', false );
			if ( is_wp_error( $term_taxonomy_ids ) ) {
				return new WP_Error( 'aspire_full_product_category_assign_failed', sprintf( __( 'Product categories could not be assigned: %s', 'aspire-core' ), $term_taxonomy_ids->get_error_message() ) );
			}
			if ( ! is_array( $term_taxonomy_ids ) ) {
				return new WP_Error( 'aspire_full_product_category_assign_failed', __( 'Product categories could not be assigned.', 'aspire-core' ) );
			}

			$term_ids = wp_get_object_terms( $product_id, 'product_cat', array( 'fields' => 'ids' ) );
			if ( is_wp_error( $term_ids ) || ! is_array( $term_ids ) || empty( $term_ids ) ) {
				return new WP_Error( 'aspire_full_product_category_verify_failed', __( 'The assigned product categories could not be verified.', 'aspire-core' ) );
			}
			return array_map( 'absint', $term_ids );
		} catch ( Throwable $exception ) {
			return new WP_Error( 'aspire_full_product_category_assign_failed', __( 'Product categories could not be assigned.', 'aspire-core' ) );
		}
	}

	/** Restore the category relationships after a failed product update. */
	private static function restore_product_categories( int $product_id, array $category_ids ): void {
		try {
			wp_set_object_terms( $product_id, array_map( 'absint', $category_ids ), 'product_cat', false );
		} catch ( Throwable $exception ) {
			// Keep the original product-save error; the importer never hides it with a rollback failure.
		}
	}

	/** Force-delete a just-created product if its row could not be completed. */
	private static function delete_created_product( mixed $product, int $product_id ): void {
		try {
			if ( is_object( $product ) && method_exists( $product, 'delete' ) ) {
				$product->delete( true );
			}
			if ( 'product' === get_post_type( $product_id ) ) {
				wp_delete_post( $product_id, true );
			}
		} catch ( Throwable $exception ) {
			wp_delete_post( $product_id, true );
		}
	}

	/** Sanitize, split, and deduplicate comma-separated category names. */
	private static function parse_categories( string $value ): array|null|WP_Error {
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}

		$categories = array();
		$seen = array();
		foreach ( explode( ',', $value ) as $part ) {
			$name = sanitize_text_field( trim( $part ) );
			if ( '' === $name ) {
				continue;
			}
			if ( self::MAX_CATEGORY_NAME_LENGTH < self::text_length( $name ) ) {
				return new WP_Error( 'aspire_full_product_category_too_long', __( 'Each category name must not exceed 200 characters.', 'aspire-core' ) );
			}
			$key = self::normalize_category_key( $name );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			if ( self::MAX_CATEGORIES_PER_PRODUCT <= count( $categories ) ) {
				return new WP_Error( 'aspire_full_product_too_many_categories', __( 'A product may have no more than 50 imported categories.', 'aspire-core' ) );
			}
			$seen[ $key ] = true;
			$categories[] = $name;
		}
		return empty( $categories ) ? null : $categories;
	}

	/** Validate a non-negative decimal and format it to the WooCommerce store precision. */
	private static function sanitize_price( string $value ): string|WP_Error {
		$value = trim( $value );
		if ( '' === $value || 32 < strlen( $value ) || 1 !== preg_match( '/\A(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)\z/', $value ) ) {
			return new WP_Error( 'aspire_full_product_invalid_price', __( 'Price must be a non-negative decimal using a period as the decimal separator.', 'aspire-core' ) );
		}
		$formatted = wc_format_decimal( $value, wc_get_price_decimals(), false );
		if ( ! is_string( $formatted ) || ! is_numeric( $formatted ) || ! is_finite( (float) $formatted ) || 0 > (float) $formatted ) {
			return new WP_Error( 'aspire_full_product_invalid_price', __( 'Price is not a valid WooCommerce decimal.', 'aspire-core' ) );
		}
		return $formatted;
	}

	/** Validate a public HTTP(S) image URL before queuing it for WordPress Cron. */
	private static function validate_image_url( string $value ): string|WP_Error {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 2048 < strlen( $value ) ) {
			return new WP_Error( 'aspire_full_product_image_url_too_long', __( 'Image URL must not exceed 2,048 characters.', 'aspire-core' ) );
		}

		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		$scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host = is_array( $parts ) && isset( $parts['host'] ) ? (string) $parts['host'] : '';
		$credentials = is_array( $parts ) && ( isset( $parts['user'] ) || isset( $parts['pass'] ) );
		$invalid_port = is_array( $parts ) && isset( $parts['port'] ) && ( 1 > (int) $parts['port'] || 65535 < (int) $parts['port'] );
		if ( '' === $url || ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host || $credentials || $invalid_port || false === wp_http_validate_url( $url ) ) {
			return new WP_Error( 'aspire_full_product_invalid_image_url', __( 'Image URL must be a valid public HTTP or HTTPS URL.', 'aspire-core' ) );
		}
		return $url;
	}

	/** Store one pending image URL on a product for bounded background processing. */
	private static function queue_product_image( int $product_id, string $image_url ): bool {
		$stored = update_post_meta( $product_id, self::IMAGE_QUEUE_META, $image_url );
		return false !== $stored || $image_url === get_post_meta( $product_id, self::IMAGE_QUEUE_META, true );
	}

	/** Schedule one background image worker when queued products remain. */
	public static function schedule_pending_images(): void {
		if ( ! self::woocommerce_available() || false !== wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) || 0 === self::get_next_queued_product_id() ) {
			return;
		}
		wp_schedule_single_event( time() + self::IMAGE_QUEUE_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
	}

	/** Download and set a single queued simple product image using WooCommerce's image API. */
	public function process_next_product_image(): void {
		if ( ! self::woocommerce_available() ) {
			return;
		}
		if ( ! $this->acquire_image_worker_lock() ) {
			if ( false === wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) && 0 < self::get_next_queued_product_id() ) {
				wp_schedule_single_event( time() + self::IMAGE_RETRY_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
			}
			return;
		}
		if ( false === wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) && 0 < self::get_next_queued_product_id() ) {
			wp_schedule_single_event( time() + self::IMAGE_WATCHDOG_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
		}

		try {
			$product_id = self::get_next_queued_product_id();
			if ( 0 === $product_id ) {
				return;
			}
			$raw_url = get_post_meta( $product_id, self::IMAGE_QUEUE_META, true );
			$image_url = self::validate_image_url( is_string( $raw_url ) ? $raw_url : '' );
			if ( is_wp_error( $image_url ) || '' === $image_url ) {
				$message = is_wp_error( $image_url ) ? $image_url->get_error_message() : __( 'Image URL is empty or invalid.', 'aspire-core' );
				self::record_image_error( $product_id, $message );
				delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
				return;
			}

			$product = wc_get_product( $product_id );
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || 'simple' !== $product->get_type() || ! method_exists( $product, 'get_image_id' ) || ! method_exists( $product, 'set_image_id' ) || ! method_exists( $product, 'save' ) ) {
				self::record_image_error( $product_id, __( 'The queued image belongs to a product that is no longer a supported simple product.', 'aspire-core' ) );
				delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
				return;
			}
			if ( 0 < absint( $product->get_image_id() ) ) {
				delete_post_meta( $product_id, self::IMAGE_ERROR_META );
				delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
				return;
			}

			if ( ! function_exists( 'media_sideload_image' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';
			}
			$this->active_image_import_url = $image_url;
			add_filter( 'http_request_args', array( $this, 'limit_sideload_http_request' ), 10, 2 );
			try {
				if ( function_exists( 'set_time_limit' ) ) {
					@set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Background sideload may exceed the host's default execution timeout.
				}
				$attachment = media_sideload_image( $image_url, $product_id, null, 'id' );
			} catch ( Throwable $exception ) {
				$attachment = new WP_Error( 'aspire_full_product_image_download_failed', __( 'WordPress could not download the product image.', 'aspire-core' ) );
			} finally {
				remove_filter( 'http_request_args', array( $this, 'limit_sideload_http_request' ), 10 );
				$this->active_image_import_url = '';
			}

			if ( is_wp_error( $attachment ) ) {
				self::record_image_error( $product_id, $attachment->get_error_message() );
				delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
				return;
			}

			$attachment_id = absint( $attachment );
			if ( 0 === $attachment_id || 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
				self::record_image_error( $product_id, __( 'The downloaded file is not a valid image attachment.', 'aspire-core' ) );
				if ( 0 < $attachment_id && 'attachment' === get_post_type( $attachment_id ) ) {
					wp_delete_attachment( $attachment_id, true );
				}
				delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
				return;
			}

			$current_queue = get_post_meta( $product_id, self::IMAGE_QUEUE_META, true );
			if ( ! is_string( $current_queue ) || ! hash_equals( $raw_url, $current_queue ) ) {
				wp_delete_attachment( $attachment_id, true );
				return;
			}
			$product = wc_get_product( $product_id );
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_type' ) || 'simple' !== $product->get_type() || ! method_exists( $product, 'get_image_id' ) || ! method_exists( $product, 'set_image_id' ) || ! method_exists( $product, 'save' ) ) {
				self::record_image_error( $product_id, __( 'The product could not be reloaded to set its image.', 'aspire-core' ) );
				wp_delete_attachment( $attachment_id, true );
				delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
				return;
			}
			if ( 0 < absint( $product->get_image_id() ) ) {
				wp_delete_attachment( $attachment_id, true );
				delete_post_meta( $product_id, self::IMAGE_ERROR_META );
				delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
				return;
			}

			$featured_image_set = false;
			try {
				$product->set_image_id( $attachment_id );
				$saved_id = absint( $product->save() );
				$verified_product = wc_get_product( $product_id );
				$featured_image_set = $product_id === $saved_id
					&& is_object( $verified_product )
					&& method_exists( $verified_product, 'get_image_id' )
					&& $attachment_id === absint( $verified_product->get_image_id() );
			} catch ( Throwable $exception ) {
				$featured_image_set = false;
			}

			if ( ! $featured_image_set ) {
				self::record_image_error( $product_id, __( 'WooCommerce could not set the downloaded image as the product Featured Image.', 'aspire-core' ) );
				wp_delete_attachment( $attachment_id, true );
				delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
				return;
			}

			delete_post_meta( $product_id, self::IMAGE_ERROR_META );
			delete_post_meta( $product_id, self::IMAGE_QUEUE_META, $raw_url );
		} finally {
			$this->release_image_worker_lock();
			wp_clear_scheduled_hook( self::IMAGE_QUEUE_CRON_HOOK );
			self::schedule_pending_images();
		}
	}

	/** Limit only the current sideload request; leave unrelated WordPress HTTP calls unchanged. */
	public function limit_sideload_http_request( array $args, string $url ): array {
		if ( '' === $this->active_image_import_url || $url !== $this->active_image_import_url ) {
			return $args;
		}
		$args['timeout']             = self::IMAGE_HTTP_TIMEOUT;
		$args['redirection']         = 2;
		$args['limit_response_size'] = self::IMAGE_MAX_RESPONSE_SIZE;
		$args['reject_unsafe_urls']  = true;
		return $args;
	}

	/** Locate the next product with a pending image URL. */
	private static function get_next_queued_product_id(): int {
		$posts = get_posts(
			array(
				'post_type'              => 'product',
				'post_status'            => 'any',
				'numberposts'            => 1,
				'fields'                 => 'ids',
				'meta_query'             => array(
					array(
						'key'     => self::IMAGE_QUEUE_META,
						'compare' => 'EXISTS',
					),
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'suppress_filters'       => true,
			)
		);
		return ! empty( $posts ) ? absint( $posts[0] ) : 0;
	}

	/** Acquire an atomic image-worker lock and reclaim stale locks after interrupted jobs. */
	private function acquire_image_worker_lock(): bool {
		$existing_lock = get_option( self::IMAGE_WORKER_LOCK_OPTION, false );
		$lock_time = is_array( $existing_lock ) && isset( $existing_lock['timestamp'] ) ? absint( $existing_lock['timestamp'] ) : 0;
		if ( false !== $existing_lock && 0 < $lock_time && self::IMAGE_WORKER_LOCK_TTL >= time() - $lock_time ) {
			return false;
		}
		if ( false !== $existing_lock ) {
			delete_option( self::IMAGE_WORKER_LOCK_OPTION );
		}
		$this->worker_lock_token = wp_generate_uuid4();
		return add_option(
			self::IMAGE_WORKER_LOCK_OPTION,
			array(
				'token'     => $this->worker_lock_token,
				'timestamp' => time(),
			),
			'',
			false
		);
	}

	/** Release only the image-worker lock owned by this request. */
	private function release_image_worker_lock(): void {
		if ( null === $this->worker_lock_token ) {
			return;
		}
		$existing_lock = get_option( self::IMAGE_WORKER_LOCK_OPTION, false );
		if ( is_array( $existing_lock ) && isset( $existing_lock['token'] ) && is_string( $existing_lock['token'] ) && hash_equals( $this->worker_lock_token, $existing_lock['token'] ) ) {
			delete_option( self::IMAGE_WORKER_LOCK_OPTION );
		}
		$this->worker_lock_token = null;
	}

	/** Record a plain-text image download error on the product for troubleshooting. */
	private static function record_image_error( int $product_id, string $message ): void {
		update_post_meta( $product_id, self::IMAGE_ERROR_META, sanitize_text_field( $message ) );
	}

	/** Validate an exact, case-insensitive header set with a UTF-8 BOM allowance. */
	private static function get_header_indexes( array $headers ): array|WP_Error {
		$indexes = array();
		$allowed_columns = array_merge( self::REQUIRED_COLUMNS, self::OPTIONAL_COLUMNS );
		foreach ( $headers as $index => $header ) {
			if ( ! is_string( $header ) ) {
				return new WP_Error( 'aspire_full_product_header_invalid', __( 'CSV column names must be text.', 'aspire-core' ) );
			}
			if ( 0 === (int) $index ) {
				$header = preg_replace( '/^\xEF\xBB\xBF/', '', $header );
			}
			$normalized = strtolower( trim( (string) preg_replace( '/\s+/', ' ', $header ) ) );
			if ( ! in_array( $normalized, $allowed_columns, true ) ) {
				return new WP_Error( 'aspire_full_product_header_unknown', __( 'CSV headers must contain the six required columns and may include Sample Type, Fasting Required, Fasting Hours, Report Time Value, and Report Time Unit.', 'aspire-core' ) );
			}
			if ( isset( $indexes[ $normalized ] ) ) {
				return new WP_Error( 'aspire_full_product_header_duplicate', __( 'The CSV contains a duplicate column header.', 'aspire-core' ) );
			}
			$indexes[ $normalized ] = (int) $index;
		}
		if ( ! empty( array_diff( self::REQUIRED_COLUMNS, array_keys( $indexes ) ) ) ) {
			return new WP_Error( 'aspire_full_product_header_missing', __( 'CSV headers must include the six required columns: SKU, Name, Regular Price, Sale Price, Categories, and Image URL.', 'aspire-core' ) );
		}
		return $indexes;
	}

	/** Return a trimmed string CSV cell. */
	private static function get_csv_cell( array $row, array $indexes, string $column ): string {
		if ( ! isset( $indexes[ $column ] ) ) {
			return '';
		}
		$index = $indexes[ $column ];
		return isset( $row[ $index ] ) && is_string( $row[ $index ] ) ? trim( $row[ $index ] ) : '';
	}

	/** Test whether a parsed CSV row has no non-whitespace values. */
	private static function is_empty_row( array $row ): bool {
		foreach ( $row as $cell ) {
			if ( is_string( $cell ) && '' !== trim( $cell ) ) {
				return false;
			}
		}
		return true;
	}

	/** Sanitize and bound an imported SKU. */
	private static function sanitize_sku( string $sku ): string {
		$sku = sanitize_text_field( trim( $sku ) );
		return self::MAX_SKU_LENGTH < strlen( $sku ) ? '' : $sku;
	}

	/** Normalize an SKU key for conservative duplicate detection. */
	private static function normalize_sku_key( string $sku ): string {
		return strtolower( $sku );
	}

	/** Normalize category names for case/accent-insensitive duplicate detection. */
	private static function normalize_category_key( string $name ): string {
		$name = remove_accents( $name );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}

	/** Count Unicode characters when available, otherwise conservatively count bytes. */
	private static function text_length( string $value ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/** Check WooCommerce APIs required by the full product importer. */
	private static function woocommerce_available(): bool {
		return function_exists( 'wc_get_product' )
			&& function_exists( 'wc_get_product_id_by_sku' )
			&& function_exists( 'wc_format_decimal' )
			&& function_exists( 'wc_get_price_decimals' )
			&& class_exists( 'WC_Product_Simple' );
	}

	/** Create a fresh per-request result. */
	private static function empty_result(): array {
		return array(
			'updated'       => 0,
			'created'       => 0,
			'failed'        => 0,
			'images_queued' => 0,
			'warning_count' => 0,
			'errors'        => array(),
			'warnings'      => array(),
			'fatal'         => '',
		);
	}

	/** Create a fatal upload or CSV error result. */
	private static function fatal_result( string $message ): array {
		$result = self::empty_result();
		$result['fatal'] = $message;
		return $result;
	}

	/** Add a bounded row-level error. */
	private static function add_error( array &$result, string $message ): void {
		++$result['failed'];
		if ( self::MAX_DISPLAYED_MESSAGES > count( $result['errors'] ) ) {
			$result['errors'][] = sanitize_text_field( $message );
		}
	}

	/** Add a bounded non-fatal warning. */
	private static function add_warning( array &$result, string $message ): void {
		++$result['warning_count'];
		if ( self::MAX_DISPLAYED_MESSAGES > count( $result['warnings'] ) ) {
			$result['warnings'][] = sanitize_text_field( $message );
		}
	}

	/** Store a user-scoped result and redirect to Products > Import Full Products. */
	private function redirect_with_result( array $result ): void {
		$token = strtolower( wp_generate_password( 32, false, false ) );
		$key   = self::RESULT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token;
		set_transient( $key, $result, self::TRANSIENT_TTL );
		$url = add_query_arg(
			array(
				'post_type'              => 'product',
				'page'                   => self::PAGE_SLUG,
				self::RESULT_QUERY_ARG   => $token,
			),
			admin_url( 'edit.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/** Consume and delete the current user's one-time result notice. */
	private function consume_result(): ?array {
		if ( ! isset( $_GET[ self::RESULT_QUERY_ARG ] ) || ! is_string( $_GET[ self::RESULT_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token retrieves a one-time user-scoped notice only.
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

	/** Render the exact updated/created summary plus bounded errors and image-queue status. */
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
				? sprintf( __( 'Full Products dry-run preview queued: %1$d row(s) in %2$d resumable batch(es). No imported product data will be saved.', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) )
				: sprintf( __( 'Full Products import queued: %1$d row(s) in %2$d resumable batch(es).', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) );
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( $message ) );
			return;
		}

		$updated = isset( $result['updated'] ) ? absint( $result['updated'] ) : 0;
		$created = isset( $result['created'] ) ? absint( $result['created'] ) : 0;
		$failed = isset( $result['failed'] ) ? absint( $result['failed'] ) : 0;
		$images_queued = isset( $result['images_queued'] ) ? absint( $result['images_queued'] ) : 0;
		$warning_count = isset( $result['warning_count'] ) ? absint( $result['warning_count'] ) : 0;
		printf(
			'<div class="notice %1$s"><p>%2$s</p></div>',
			0 === $failed && 0 === $warning_count ? 'notice-success' : 'notice-warning',
			esc_html( sprintf( __( '%1$d products updated, %2$d products created.', 'aspire-core' ), $updated, $created ) )
		);
		if ( 0 < $images_queued ) {
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( sprintf( __( 'Product image downloads queued: %d. WordPress Cron will process them in the background.', 'aspire-core' ), $images_queued ) ) );
		}
		if ( 0 < $failed ) {
			printf( '<div class="notice notice-error"><p>%s</p>', esc_html( sprintf( __( '%d CSV row(s) could not be imported.', 'aspire-core' ), $failed ) ) );
			$this->render_message_list( $result, 'errors' );
			echo '</div>';
		}
		if ( 0 < $warning_count ) {
			printf( '<div class="notice notice-warning"><p>%s</p>', esc_html( sprintf( __( 'The import completed with %d warning(s).', 'aspire-core' ), $warning_count ) ) );
			$this->render_message_list( $result, 'warnings' );
			echo '</div>';
		}
	}

	/** Render a bounded list of escaped error/warning messages. */
	private function render_message_list( array $result, string $key ): void {
		if ( ! isset( $result[ $key ] ) || ! is_array( $result[ $key ] ) || empty( $result[ $key ] ) ) {
			return;
		}
		echo '<ul>';
		foreach ( array_slice( $result[ $key ], 0, self::MAX_DISPLAYED_MESSAGES ) as $message ) {
			if ( is_string( $message ) ) {
				printf( '<li>%s</li>', esc_html( $message ) );
			}
		}
		echo '</ul>';
	}
}
