<?php
declare( strict_types=1 );
/**
 * Paginated WooCommerce regular-price editor and secure SKU/CSV updater.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Provides capability-checked manual and CSV regular-price updates. */
final class Aspire_Bulk_Rate_Update {

	public const PAGE_SLUG       = 'aspire-bulk-rate-update';
	public const MANUAL_ACTION   = 'aspire_core_bulk_rate_manual';
	public const CSV_ACTION      = 'aspire_core_bulk_rate_csv';
	public const MANUAL_NONCE    = 'aspire_core_bulk_rate_manual_save';
	public const CSV_NONCE       = 'aspire_core_bulk_rate_csv_upload';
	public const MANUAL_NONCE_NAME = 'aspire_core_bulk_rate_manual_nonce';
	public const CSV_NONCE_NAME  = 'aspire_core_bulk_rate_csv_nonce';
	public const PRICE_FIELD     = 'aspire_regular_prices';
	public const CSV_FILE_FIELD  = 'aspire_rate_csv';
	public const RESULT_QUERY_ARG = 'aspire_rate_result';
	public const RESULT_TRANSIENT_PREFIX = 'aspire_bulk_rate_result_';
	public const MAX_CSV_FILE_SIZE = 10485760;
	public const MAX_CSV_ROWS    = 1000;
	public const PRODUCTS_PER_PAGE = 50;

	private const MAX_RESULT_ERRORS = 20;
	private const TRANSIENT_TTL = 600;
	private const CSV_REQUIRED_COLUMNS = array( 'sku', 'regular price' );
	private const PRODUCT_STATUSES = array( 'publish', 'private', 'draft', 'pending', 'future' );

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ), 99 );
		add_action( 'admin_post_' . self::MANUAL_ACTION, array( $this, 'handle_manual_update' ) );
		add_action( 'admin_post_' . self::CSV_ACTION, array( $this, 'handle_csv_upload' ) );
		add_filter( 'aspire_csv_batch_process', array( $this, 'process_csv_batch' ), 10, 4 );
	}

	/** Process one queued Bulk Rate CSV chunk. */
	public function process_csv_batch( mixed $result, array $job, string $chunk_path, array $row_numbers = array() ): mixed {
		if ( 'bulk_rate' !== ( $job['type'] ?? '' ) ) {
			return $result;
		}
		$context = isset( $job['context'] ) && is_array( $job['context'] ) ? $job['context'] : array();
		return $this->import_price_csv( $chunk_path, ! empty( $context['dry_run'] ), $row_numbers );
	}

	/** Add Bulk Rate Update under WooCommerce when WooCommerce is active. */
	public function register_admin_page(): void {
		if ( ! self::woocommerce_available() || ! current_user_can( 'edit_products' ) ) {
			return;
		}

		add_submenu_page(
			'woocommerce',
			__( 'Bulk Rate Update', 'aspire-core' ),
			__( 'Bulk Rate Update', 'aspire-core' ),
			'edit_products',
			self::PAGE_SLUG,
			array( $this, 'render_admin_page' )
		);
	}

	/** Render the paginated product table and the separate price CSV form. */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit product prices.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		if ( ! self::woocommerce_available() ) {
			wp_die( esc_html__( 'Bulk Rate Update requires WooCommerce to be active.', 'aspire-core' ), '', array( 'response' => 503 ) );
		}

		$result = $this->consume_result();
		$page   = self::get_requested_page();
		$query  = self::query_products( $page );
		if ( 0 < $query->max_num_pages && $page > $query->max_num_pages ) {
			$page  = (int) $query->max_num_pages;
			$query = self::query_products( $page );
		}
		$total_pages = max( 1, (int) $query->max_num_pages );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Bulk Rate Update', 'aspire-core' ); ?></h1>
			<p><?php esc_html_e( 'Edit regular prices for products and variations. The list is paginated to keep the admin screen responsive. Leave a price blank to leave it unchanged; variable and grouped parent prices are managed on their child products.', 'aspire-core' ); ?></p>
			<?php $this->render_result( $result ); ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::MANUAL_ACTION ); ?>" />
				<input type="hidden" name="aspire_rate_page" value="<?php echo esc_attr( (string) $page ); ?>" />
				<?php wp_nonce_field( self::MANUAL_NONCE, self::MANUAL_NONCE_NAME ); ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Product Name', 'aspire-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'SKU', 'aspire-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Regular Price', 'aspire-core' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php $rendered_products = 0; ?>
						<?php foreach ( $query->posts as $product_id ) : ?>
							<?php
							$product_id = absint( $product_id );
							if ( 0 === $product_id || ! current_user_can( 'edit_post', $product_id ) ) {
								continue;
							}
							$product = wc_get_product( $product_id );
							if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
								continue;
							}
							++$rendered_products;
							$product_name = (string) $product->get_name();
							$product_sku  = (string) $product->get_sku( 'edit' );
							$regular_price = (string) $product->get_regular_price( 'edit' );
							$editable = self::supports_regular_price_update( $product );
							$price_id = 'aspire-rate-price-' . $product_id;
							?>
							<tr>
								<td><?php echo esc_html( $product_name ); ?></td>
								<td><?php echo esc_html( '' !== $product_sku ? $product_sku : '—' ); ?></td>
								<td>
									<input type="number" class="small-text" id="<?php echo esc_attr( $price_id ); ?>" name="<?php echo esc_attr( self::PRICE_FIELD . '[' . $product_id . ']' ); ?>" value="<?php echo esc_attr( $regular_price ); ?>" min="0" step="any" aria-label="<?php echo esc_attr( sprintf( __( 'Regular price for %s', 'aspire-core' ), $product_name ) ); ?>" <?php disabled( ! $editable ); ?> />
									<?php if ( ! $editable ) : ?>
										<p class="description"><?php esc_html_e( 'Set prices on the child products or variations.', 'aspire-core' ); ?></p>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
						<?php if ( 0 === $rendered_products ) : ?>
							<tr><td colspan="3"><?php esc_html_e( 'No editable products were found on this page.', 'aspire-core' ); ?></td></tr>
						<?php endif; ?>
					</tbody>
				</table>
				<?php submit_button( __( 'Save All Changes', 'aspire-core' ) ); ?>
			</form>

			<?php $this->render_pagination( $page, $total_pages, (int) $query->found_posts ); ?>

			<hr />
			<h2><?php esc_html_e( 'Update Prices from CSV', 'aspire-core' ); ?></h2>
			<p><?php esc_html_e( 'Upload a CSV with exactly these two columns: SKU, Regular Price. Column order and letter case do not matter. The maximum is 1,000 non-empty data rows and 10 MiB per file.', 'aspire-core' ); ?></p>
			<p><code>SKU,Regular Price</code></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::CSV_ACTION ); ?>" />
				<?php wp_nonce_field( self::CSV_NONCE, self::CSV_NONCE_NAME ); ?>
				<label for="<?php echo esc_attr( self::CSV_FILE_FIELD ); ?>"><?php esc_html_e( 'Price CSV file', 'aspire-core' ); ?></label>
				<input type="file" id="<?php echo esc_attr( self::CSV_FILE_FIELD ); ?>" name="<?php echo esc_attr( self::CSV_FILE_FIELD ); ?>" accept=".csv,text/csv" required />
				<p><label><input type="checkbox" name="aspire_csv_dry_run" value="1" /> <?php esc_html_e( 'Dry-run preview only (count matching products without saving imported prices)', 'aspire-core' ); ?></label></p>
				<?php submit_button( __( 'Import Prices', 'aspire-core' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/** Check nonce, page capability, product capability, and field values before saving. */
	public function handle_manual_update(): void {
		$this->require_edit_products_capability();
		check_admin_referer( self::MANUAL_NONCE, self::MANUAL_NONCE_NAME );
		if ( ! self::woocommerce_available() ) {
			wp_die( esc_html__( 'Bulk Rate Update requires WooCommerce to be active.', 'aspire-core' ), '', array( 'response' => 503 ) );
		}

		$result = self::empty_result();
		$page   = self::get_posted_page();
		if ( ! isset( $_POST[ self::PRICE_FIELD ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called after nonce verification; empty is a no-op.
			$result['message'] = __( 'No price changes were submitted. Blank fields are left unchanged.', 'aspire-core' );
			$this->redirect_with_result( $result, $page );
		}
		if ( ! is_array( $_POST[ self::PRICE_FIELD ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below.
			$result['fatal'] = __( 'The submitted price data is invalid.', 'aspire-core' );
			$this->redirect_with_result( $result, $page );
		}

		$raw_prices = $_POST[ self::PRICE_FIELD ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Values are unslashed and validated below.
		if ( self::PRODUCTS_PER_PAGE < count( $raw_prices ) ) {
			$result['fatal'] = __( 'The submitted price form contains too many products. Reload the page and try again.', 'aspire-core' );
			$this->redirect_with_result( $result, $page );
		}
		$raw_prices = wp_unslash( $raw_prices );

		$pending_updates = array();
		foreach ( $raw_prices as $raw_product_id => $raw_price ) {
			$product_id = self::parse_positive_integer( $raw_product_id );
			if ( 0 === $product_id ) {
				self::add_error( $result, __( 'A submitted product identifier is invalid.', 'aspire-core' ) );
				continue;
			}
			if ( ! is_string( $raw_price ) ) {
				self::add_error( $result, sprintf( __( 'Product %d has an invalid regular price value.', 'aspire-core' ), $product_id ) );
				continue;
			}

			$raw_price = trim( $raw_price );
			if ( '' === $raw_price ) {
				continue;
			}
			$price = self::sanitize_price( $raw_price );
			if ( is_wp_error( $price ) ) {
				self::add_error( $result, sprintf( __( 'Product %d: %s', 'aspire-core' ), $product_id, $price->get_error_message() ) );
				continue;
			}
			if ( ! current_user_can( 'edit_post', $product_id ) ) {
				self::add_error( $result, sprintf( __( 'You are not allowed to edit product %d.', 'aspire-core' ), $product_id ) );
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! is_object( $product ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'save' ) ) {
				self::add_error( $result, sprintf( __( 'Product %d could not be loaded.', 'aspire-core' ), $product_id ) );
				continue;
			}
			if ( ! self::supports_regular_price_update( $product ) ) {
				self::add_error( $result, sprintf( __( 'Product %d is a variable or grouped parent; update its child product or variation instead.', 'aspire-core' ), $product_id ) );
				continue;
			}

			$pending_updates[] = array(
				'product' => $product,
				'price'   => $price,
				'id'      => $product_id,
			);
		}

		foreach ( $pending_updates as $update ) {
			try {
				$update['product']->set_regular_price( $update['price'] );
				$saved_id = absint( $update['product']->save() );
				if ( $saved_id !== $update['id'] ) {
					throw new RuntimeException( 'The WooCommerce product save could not be verified.' );
				}
				self::refresh_product_price_state( $update['id'] );
				++$result['updated'];
			} catch ( Throwable $exception ) {
				self::add_error( $result, sprintf( __( 'Product %d could not be saved.', 'aspire-core' ), $update['id'] ) );
			}
		}

		if ( 0 === $result['updated'] && 0 === $result['failed'] ) {
			$result['message'] = __( 'No price changes were submitted. Blank fields are left unchanged.', 'aspire-core' );
		}
		$this->redirect_with_result( $result, $page );
	}

	/** Validate and process a CSV upload after the admin nonce and capability checks. */
	public function handle_csv_upload(): void {
		$this->require_edit_products_capability();
		check_admin_referer( self::CSV_NONCE, self::CSV_NONCE_NAME );
		if ( ! self::woocommerce_available() ) {
			wp_die( esc_html__( 'Bulk Rate Update requires WooCommerce to be active.', 'aspire-core' ), '', array( 'response' => 503 ) );
		}

		$result = self::empty_result();
		if ( ! isset( $_FILES[ self::CSV_FILE_FIELD ] ) || ! is_array( $_FILES[ self::CSV_FILE_FIELD ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below and passed through wp_handle_upload().
			$result['fatal'] = __( 'Choose a CSV file to import.', 'aspire-core' );
			$this->redirect_with_result( $result, 1 );
		}

		$file = $_FILES[ self::CSV_FILE_FIELD ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below and passed through wp_handle_upload().
		if ( ! isset( $file['error'], $file['name'], $file['size'], $file['tmp_name'] ) || ! is_int( $file['error'] ) || ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] ) || ! is_numeric( $file['size'] ) ) {
			$result['fatal'] = __( 'The uploaded CSV file information is invalid.', 'aspire-core' );
			$this->redirect_with_result( $result, 1 );
		}
		if ( UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
			$result['fatal'] = __( 'Choose a CSV file to import.', 'aspire-core' );
			$this->redirect_with_result( $result, 1 );
		}
		if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
			$result['fatal'] = __( 'The CSV upload did not complete. Check the server upload-size limits and try again.', 'aspire-core' );
			$this->redirect_with_result( $result, 1 );
		}
		if ( 'csv' !== strtolower( (string) pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			$result['fatal'] = __( 'The uploaded file must have a .csv extension.', 'aspire-core' );
			$this->redirect_with_result( $result, 1 );
		}
		if ( self::MAX_CSV_FILE_SIZE < (int) $file['size'] ) {
			$result['fatal'] = __( 'The CSV file exceeds the 10 MiB upload limit.', 'aspire-core' );
			$this->redirect_with_result( $result, 1 );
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
			$result['fatal'] = __( 'WordPress could not safely store the uploaded CSV file.', 'aspire-core' );
			$this->redirect_with_result( $result, 1 );
		}

		$actual_size = filesize( $upload['file'] );
		if ( false === $actual_size || self::MAX_CSV_FILE_SIZE < $actual_size ) {
			wp_delete_file( $upload['file'] );
			$result['fatal'] = __( 'The uploaded CSV file exceeds the 10 MiB size limit or could not be checked.', 'aspire-core' );
			$this->redirect_with_result( $result, 1 );
		}

		$dry_run = isset( $_POST['aspire_csv_dry_run'] ) && is_string( $_POST['aspire_csv_dry_run'] ) && '1' === wp_unslash( $_POST['aspire_csv_dry_run'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce was verified above.
		try {
			$queued = Aspire_CSV_Batch_Queue::start( 'bulk_rate', $upload['file'], self::MAX_CSV_ROWS, 'SKU', true, array( 'dry_run' => $dry_run ) );
		} finally {
			wp_delete_file( $upload['file'] );
		}
		if ( is_wp_error( $queued ) ) {
			$result = self::empty_result();
			$result['fatal'] = $queued->get_error_message();
			$this->redirect_with_result( $result, 1 );
		}
		$result = self::empty_result();
		$result['queued'] = true;
		$result['dry_run'] = $dry_run;
		$result['queue_rows_total'] = absint( $queued['rows_total'] );
		$result['queue_batches'] = absint( $queued['batches'] );
		$this->redirect_with_result( $result, 1 );
	}

	/** Parse and bound the complete CSV before making any product price changes. */
	private function import_price_csv( string $file_path, bool $dry_run = false, array $row_numbers = array() ): array {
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
			$header_indexes = self::get_price_header_indexes( $headers );
			if ( is_wp_error( $header_indexes ) ) {
				$result['fatal'] = $header_indexes->get_error_message();
				return $result;
			}

			$line_number = 1;
			$row_number_index = 0;
			while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
				++$line_number;
				if ( ! is_array( $row ) || self::is_empty_csv_row( $row ) ) {
					continue;
				}
				if ( isset( $row_numbers[ $row_number_index ] ) ) {
					$line_number = absint( $row_numbers[ $row_number_index ] );
				}
				++$row_number_index;
				if ( self::MAX_CSV_ROWS <= count( $records ) ) {
					$result['fatal'] = sprintf(
						/* translators: %d: maximum number of CSV data rows. */
						__( 'The CSV contains more than %d data rows. No prices were updated.', 'aspire-core' ),
						self::MAX_CSV_ROWS
					);
					return $result;
				}
				$records[] = array(
					'line' => $line_number,
					'row'  => $row,
				);
			}
		} finally {
			fclose( $handle );
		}

		if ( empty( $records ) ) {
			$result['fatal'] = __( 'The CSV contains a header but no price data rows.', 'aspire-core' );
			return $result;
		}

		$parsed_rows = array();
		$sku_counts  = array();
		foreach ( $records as $record ) {
			$row = $record['row'];
			if ( count( $row ) !== count( self::CSV_REQUIRED_COLUMNS ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d must have exactly two fields: SKU and Regular Price.', 'aspire-core' ), $record['line'] ) );
				continue;
			}

			$sku = self::sanitize_sku( self::get_price_csv_cell( $row, $header_indexes, 'sku' ) );
			if ( '' === $sku ) {
				self::add_error( $result, sprintf( __( 'CSV row %d has an empty or invalid SKU.', 'aspire-core' ), $record['line'] ) );
				continue;
			}
			$sku_key = strtolower( $sku );
			$sku_counts[ $sku_key ] = isset( $sku_counts[ $sku_key ] ) ? $sku_counts[ $sku_key ] + 1 : 1;
			$parsed_rows[] = array(
				'line'      => $record['line'],
				'sku'       => $sku,
				'sku_key'   => $sku_key,
				'raw_price' => self::get_price_csv_cell( $row, $header_indexes, 'regular price' ),
			);
		}

		$pending_updates = array();
		foreach ( $parsed_rows as $row ) {
			if ( 1 < $sku_counts[ $row['sku_key'] ] ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d duplicates SKU %2$s; duplicate SKUs were not updated.', 'aspire-core' ), $row['line'], $row['sku'] ) );
				continue;
			}

			$price = self::sanitize_price( $row['raw_price'] );
			if ( is_wp_error( $price ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: %2$s', 'aspire-core' ), $row['line'], $price->get_error_message() ) );
				continue;
			}

			$product_id = absint( wc_get_product_id_by_sku( $row['sku'] ) );
			if ( 0 === $product_id ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: no product was found for SKU %2$s.', 'aspire-core' ), $row['line'], $row['sku'] ) );
				continue;
			}
			if ( ! current_user_can( 'edit_post', $product_id ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: you are not allowed to edit SKU %2$s.', 'aspire-core' ), $row['line'], $row['sku'] ) );
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! is_object( $product ) || ! method_exists( $product, 'set_regular_price' ) || ! method_exists( $product, 'save' ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: the product for SKU %2$s could not be loaded.', 'aspire-core' ), $row['line'], $row['sku'] ) );
				continue;
			}
			if ( ! self::supports_regular_price_update( $product ) ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: SKU %2$s belongs to a variable or grouped parent. Update its child product or variation.', 'aspire-core' ), $row['line'], $row['sku'] ) );
				continue;
			}

			if ( $dry_run ) {
				++$result['updated'];
				continue;
			}
			$pending_updates[] = array(
				'product' => $product,
				'price'   => $price,
				'id'      => $product_id,
				'line'    => $row['line'],
			);
		}

		foreach ( $pending_updates as $update ) {
			try {
				$update['product']->set_regular_price( $update['price'] );
				$saved_id = absint( $update['product']->save() );
				if ( $saved_id !== $update['id'] ) {
					throw new RuntimeException( 'The WooCommerce product save could not be verified.' );
				}
				self::refresh_product_price_state( $update['id'] );
				++$result['updated'];
			} catch ( Throwable $exception ) {
				self::add_error( $result, sprintf( __( 'CSV row %1$d: product %2$d could not be saved.', 'aspire-core' ), $update['line'], $update['id'] ) );
			}
		}

		return $result;
	}

	/** Validate the exact two-column price CSV header, allowing either order/case. */
	private static function get_price_header_indexes( array $headers ): array|WP_Error {
		$indexes = array();
		foreach ( $headers as $index => $header ) {
			if ( ! is_string( $header ) ) {
				return new WP_Error( 'aspire_rate_invalid_header', __( 'CSV column names must be text.', 'aspire-core' ) );
			}
			if ( 0 === (int) $index ) {
				$header = preg_replace( '/^\xEF\xBB\xBF/', '', $header );
			}
			$normalized = strtolower( trim( (string) preg_replace( '/\s+/', ' ', $header ) ) );
			if ( ! in_array( $normalized, self::CSV_REQUIRED_COLUMNS, true ) ) {
				return new WP_Error( 'aspire_rate_unexpected_header', __( 'CSV headers must be exactly SKU and Regular Price.', 'aspire-core' ) );
			}
			if ( isset( $indexes[ $normalized ] ) ) {
				return new WP_Error( 'aspire_rate_duplicate_header', __( 'The CSV contains a duplicate column header.', 'aspire-core' ) );
			}
			$indexes[ $normalized ] = (int) $index;
		}

		$missing = array_diff( self::CSV_REQUIRED_COLUMNS, array_keys( $indexes ) );
		if ( ! empty( $missing ) || count( $indexes ) !== count( self::CSV_REQUIRED_COLUMNS ) ) {
			return new WP_Error( 'aspire_rate_missing_headers', __( 'CSV headers must contain exactly these two columns: SKU, Regular Price.', 'aspire-core' ) );
		}
		return $indexes;
	}

	/** Return a trimmed scalar CSV cell for a normalized header. */
	private static function get_price_csv_cell( array $row, array $indexes, string $header ): string {
		if ( ! isset( $indexes[ $header ] ) ) {
			return '';
		}
		$index = $indexes[ $header ];
		return isset( $row[ $index ] ) && is_string( $row[ $index ] ) ? trim( $row[ $index ] ) : '';
	}

	/** Test whether a parsed CSV row contains only blank cells. */
	private static function is_empty_csv_row( array $row ): bool {
		foreach ( $row as $cell ) {
			if ( is_string( $cell ) && '' !== trim( $cell ) ) {
				return false;
			}
		}
		return true;
	}

	/** Sanitize a SKU as plain text and cap its byte length before WooCommerce lookup. */
	private static function sanitize_sku( string $sku ): string {
		$sku = sanitize_text_field( trim( $sku ) );
		if ( 200 < strlen( $sku ) ) {
			return '';
		}
		return $sku;
	}

	/** Accept a non-negative decimal using a period separator and WooCommerce precision. */
	private static function sanitize_price( string $value ): string|WP_Error {
		$value = trim( $value );
		if ( '' === $value || 32 < strlen( $value ) || 1 !== preg_match( '/\A(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)\z/', $value ) ) {
			return new WP_Error( 'aspire_rate_invalid_price', __( 'Regular Price must be a non-negative decimal number using a period as the decimal separator.', 'aspire-core' ) );
		}

		$formatted = wc_format_decimal( $value, wc_get_price_decimals(), false );
		if ( ! is_string( $formatted ) || ! is_numeric( $formatted ) || 0 > (float) $formatted ) {
			return new WP_Error( 'aspire_rate_invalid_price', __( 'Regular Price is not a valid WooCommerce price.', 'aspire-core' ) );
		}
		return $formatted;
	}

	/** A variable or grouped parent has no single editable regular price. */
	private static function supports_regular_price_update( object $product ): bool {
		if ( ! method_exists( $product, 'get_type' ) ) {
			return false;
		}
		return ! in_array( $product->get_type(), array( 'variable', 'grouped' ), true );
	}

	/** Clear product caches and verify WooCommerce's active price is reflected in _price. */
	private static function refresh_product_price_state( int $product_id ): void {
		try {
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $product_id );
			}
			$product = wc_get_product( $product_id );
			if ( ! is_object( $product ) || ! method_exists( $product, 'get_price' ) ) {
				return;
			}
			$active_price = $product->get_price( 'edit' );
			if ( ! is_scalar( $active_price ) ) {
				return;
			}
			$active_price = (string) $active_price;
			$stored_price = get_post_meta( $product_id, '_price', true );
			if ( ! is_scalar( $stored_price ) || $active_price !== (string) $stored_price ) {
				update_post_meta( $product_id, '_price', $active_price );
			}
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $product_id );
			}
		} catch ( Throwable $exception ) {
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $product_id );
			}
		}
	}

	/** Query all normal product records and variations with bounded pagination. */
	private static function query_products( int $page ): WP_Query {
		return new WP_Query(
			array(
				'post_type'              => array( 'product', 'product_variation' ),
				'post_status'            => self::PRODUCT_STATUSES,
				'posts_per_page'         => self::PRODUCTS_PER_PAGE,
				'paged'                  => max( 1, $page ),
				'orderby'                => 'title',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => false,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);
	}

	/** Render safe, paginated navigation for the product list. */
	private function render_pagination( int $page, int $total_pages, int $total_products ): void {
		if ( 1 < $total_pages ) {
			$pagination = paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', menu_page_url( self::PAGE_SLUG, false ) ),
					'format'    => '',
					'current'   => $page,
					'total'     => $total_pages,
					'type'      => 'list',
					'prev_text' => esc_html__( 'Previous', 'aspire-core' ),
					'next_text' => esc_html__( 'Next', 'aspire-core' ),
				)
			);
			if ( is_string( $pagination ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- paginate_links() generates escaped core navigation markup.
				echo $pagination;
			}
		}
		printf(
			'<p class="description">%s</p>',
			esc_html( sprintf( __( '%1$d product record(s) found; showing %2$d per page.', 'aspire-core' ), $total_products, self::PRODUCTS_PER_PAGE ) )
		);
	}

	/** Render one-time results; all messages are escaped before output. */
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
				? sprintf( __( 'Bulk Rate dry-run preview queued: %1$d row(s) in %2$d resumable batch(es). No prices will be changed.', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) )
				: sprintf( __( 'Bulk Rate CSV import queued: %1$d row(s) in %2$d resumable batch(es).', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) );
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( $message ) );
			return;
		}

		$updated = isset( $result['updated'] ) ? absint( $result['updated'] ) : 0;
		$failed  = isset( $result['failed'] ) ? absint( $result['failed'] ) : 0;
		$message = isset( $result['message'] ) && is_string( $result['message'] ) ? $result['message'] : '';
		$notice_class = 0 === $failed ? 'notice-success' : 'notice-warning';
		printf(
			'<div class="notice %1$s"><p>%2$s</p></div>',
			esc_attr( $notice_class ),
			esc_html( sprintf( __( 'Prices updated: %1$d. Rows needing attention: %2$d.', 'aspire-core' ), $updated, $failed ) )
		);
		if ( '' !== $message ) {
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( $message ) );
		}
		if ( isset( $result['errors'] ) && is_array( $result['errors'] ) && ! empty( $result['errors'] ) ) {
			?>
			<div class="notice notice-warning"><p><?php esc_html_e( 'Some rows were not updated:', 'aspire-core' ); ?></p><ul>
				<?php foreach ( array_slice( $result['errors'], 0, self::MAX_RESULT_ERRORS ) as $error ) : ?>
					<?php if ( is_string( $error ) ) : ?><li><?php echo esc_html( $error ); ?></li><?php endif; ?>
				<?php endforeach; ?>
			</ul></div>
			<?php
		}
	}

	/** Require the WooCommerce product-editing capability or stop with HTTP 403. */
	private function require_edit_products_capability(): void {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit product prices.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
	}

	/** Check the public WooCommerce APIs needed by this module. */
	private static function woocommerce_available(): bool {
		return function_exists( 'wc_get_product' )
			&& function_exists( 'wc_get_product_id_by_sku' )
			&& function_exists( 'wc_format_decimal' )
			&& function_exists( 'wc_get_price_decimals' );
	}

	/** Read a strictly positive page number from the request. */
	private static function get_requested_page(): int {
		if ( ! isset( $_GET['paged'] ) || ! is_string( $_GET['paged'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
			return 1;
		}
		return max( 1, absint( wp_unslash( $_GET['paged'] ) ) );
	}

	/** Read the submitted current product-list page for the post/redirect/get flow. */
	private static function get_posted_page(): int {
		if ( ! isset( $_POST['aspire_rate_page'] ) || ! is_string( $_POST['aspire_rate_page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called after nonce verification.
			return 1;
		}
		return max( 1, absint( wp_unslash( $_POST['aspire_rate_page'] ) ) );
	}

	/** Parse a positive integer from a form array key without accepting partial values. */
	private static function parse_positive_integer( int|string $value ): int {
		$value = (string) $value;
		if ( 1 !== preg_match( '/\A[1-9][0-9]*\z/', $value ) ) {
			return 0;
		}
		$parsed = filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return is_int( $parsed ) ? $parsed : 0;
	}

	/** Start an empty summary for manual or CSV updates. */
	private static function empty_result(): array {
		return array(
			'updated' => 0,
			'failed'  => 0,
			'errors'  => array(),
			'fatal'   => '',
			'message' => '',
		);
	}

	/** Add one sanitized failure message, retaining only a bounded number for display. */
	private static function add_error( array &$result, string $message ): void {
		++$result['failed'];
		if ( self::MAX_RESULT_ERRORS > count( $result['errors'] ) ) {
			$result['errors'][] = sanitize_text_field( $message );
		}
	}

	/** Store a one-time result scoped to the current user and safely redirect back. */
	private function redirect_with_result( array $result, int $page ): void {
		$user_id = get_current_user_id();
		$token   = strtolower( wp_generate_password( 32, false, false ) );
		$key     = self::RESULT_TRANSIENT_PREFIX . $user_id . '_' . $token;
		set_transient( $key, $result, self::TRANSIENT_TTL );

		$url = add_query_arg(
			array(
				'page'                 => self::PAGE_SLUG,
				'paged'                => max( 1, $page ),
				self::RESULT_QUERY_ARG => $token,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/** Consume and delete the current user's one-time update result. */
	private function consume_result(): ?array {
		if ( ! isset( $_GET[ self::RESULT_QUERY_ARG ] ) || ! is_string( $_GET[ self::RESULT_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token only retrieves a user-scoped one-time notice.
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
}
