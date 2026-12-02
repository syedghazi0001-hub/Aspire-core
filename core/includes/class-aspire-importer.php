<?php
declare( strict_types=1 );
/**
 * Secure Branches CSV importer with bounded background image sideloading.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Handles the Branches > Import Branches screen and CSV processing. */
final class Aspire_Importer {

	public const PAGE_SLUG   = 'aspire-core-import-branches';
	public const POST_ACTION = 'aspire_core_import_branches';
	public const NONCE_ACTION = 'aspire_core_import_branches';
	public const NONCE_NAME  = 'aspire_core_import_branches_nonce';
	public const FILE_FIELD  = 'aspire_branch_csv';
	public const MAX_FILE_SIZE = 10485760;
	public const MAX_ROWS    = 150;
	public const IMAGE_QUEUE_CRON_HOOK = 'aspire_core_process_branch_image_queue';

	private const RESULT_QUERY_ARG = 'aspire_import_result';
	private const RESULT_TRANSIENT_PREFIX = 'aspire_branch_import_result_';
	private const MAX_DISPLAYED_MESSAGES = 20;
	private const IMAGE_QUEUE_META = '_aspire_branch_image_import_url';
	private const IMAGE_ERROR_META = '_aspire_branch_image_import_error';
	private const IMAGE_WORKER_LOCK_OPTION = 'aspire_core_branch_image_worker_lock';
	private const IMAGE_QUEUE_DELAY = 5;
	private const IMAGE_LOCK_RETRY_DELAY = 30;
	private const IMAGE_WATCHDOG_DELAY = 60;
	private const IMAGE_WORKER_LOCK_TTL = 180;
	private const IMAGE_HTTP_TIMEOUT = 8;
	private const IMAGE_MAX_RESPONSE_SIZE = 15728640;

	private const REQUIRED_CSV_COLUMNS = array(
		'branch name',
		'city',
		'address',
		'maps link',
		'status',
		'image url',
	);

	private const OPTIONAL_CSV_COLUMNS = array(
		'phone',
		'timings',
	);

	private string $active_image_import_url = '';
	private ?string $worker_lock_token = null;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_post_' . self::POST_ACTION, array( $this, 'handle_branch_import' ) );
		add_action( self::IMAGE_QUEUE_CRON_HOOK, array( $this, 'process_next_branch_image' ) );
		add_filter( 'aspire_csv_batch_process', array( $this, 'process_csv_batch' ), 10, 4 );
	}

	/** Process one queued Branch CSV chunk in import or read-only preview mode. */
	public function process_csv_batch( mixed $result, array $job, string $chunk_path, array $row_numbers = array() ): mixed {
		if ( 'branches' !== ( $job['type'] ?? '' ) ) {
			return $result;
		}
		$context = isset( $job['context'] ) && is_array( $job['context'] ) ? $job['context'] : array();
		$preview_seen = isset( $context['preview_seen'] ) && is_array( $context['preview_seen'] ) ? $context['preview_seen'] : array();
		return $this->import_csv_file( $chunk_path, ! empty( $context['dry_run'] ), $preview_seen, $row_numbers );
	}

	/** Register the importer screen beneath the Branches menu. */
	public function register_admin_page(): void {
		add_submenu_page(
			'edit.php?post_type=' . Aspire_Branch_CPT::POST_TYPE,
			__( 'Import Branches', 'aspire-core' ),
			__( 'Import Branches', 'aspire-core' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_admin_page' )
		);
	}

	/** Render the nonce-protected CSV upload form and any recent result. */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to import branches.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}

		$result = $this->consume_import_result();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Import Branches', 'aspire-core' ); ?></h1>
			<p><?php esc_html_e( 'Upload a UTF-8 CSV file. Each row updates a branch with the same Branch Name, or creates it if no match exists. Existing featured images are retained when Image URL is blank.', 'aspire-core' ); ?></p>
			<p><?php esc_html_e( 'The full format is:', 'aspire-core' ); ?> <code>Branch Name, City, Address, Maps Link, Phone, Timings, Status, Image URL</code></p>
			<p class="description"><?php esc_html_e( 'The six legacy columns Branch Name, City, Address, Maps Link, Status, and Image URL remain required; Phone and Timings are optional so existing six-column files still work. Column order/case do not matter. Status accepts Active or Inactive and defaults to Active when blank. Maximum 150 non-empty data rows and 10 MiB. New Image URLs are downloaded with media_sideload_image() in a bounded WordPress background job and then become the featured image.', 'aspire-core' ); ?></p>
			<?php $this->render_import_notices( $result ); ?>
			<?php Aspire_CSV_Batch_Queue::render_status( 'branches' ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::POST_ACTION ); ?>" />
				<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) self::MAX_FILE_SIZE ); ?>" />
				<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( self::FILE_FIELD ); ?>"><?php esc_html_e( 'Branch CSV file', 'aspire-core' ); ?></label></th>
							<td>
								<input type="file" id="<?php echo esc_attr( self::FILE_FIELD ); ?>" name="<?php echo esc_attr( self::FILE_FIELD ); ?>" accept=".csv,text/csv" required />
								<p class="description"><?php printf( esc_html__( 'CSV only. Maximum file size: %s.', 'aspire-core' ), esc_html( size_format( self::MAX_FILE_SIZE ) ) ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<p><label><input type="checkbox" name="aspire_csv_dry_run" value="1" /> <?php esc_html_e( 'Dry-run preview only (validate rows and count new/updated branches without saving imported records)', 'aspire-core' ); ?></label></p>
				<?php submit_button( __( 'Import Branches', 'aspire-core' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** Validate the upload request, nonce, and capability before parsing the CSV. */
	public function handle_branch_import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to import branches.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::NONCE_ACTION, self::NONCE_NAME );

		if ( ! isset( $_FILES[ self::FILE_FIELD ] ) || ! is_array( $_FILES[ self::FILE_FIELD ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below and passed through wp_handle_upload().
			$this->redirect_with_result( $this->fatal_result( __( 'Choose a CSV file to import.', 'aspire-core' ) ) );
		}

		$file = $_FILES[ self::FILE_FIELD ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WordPress upload API validates the file structure and upload origin.
		if ( ! isset( $file['error'], $file['name'], $file['size'], $file['tmp_name'] ) || ! is_int( $file['error'] ) || ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] ) || ! is_numeric( $file['size'] ) ) {
			$this->redirect_with_result( $this->fatal_result( __( 'The uploaded file information is invalid.', 'aspire-core' ) ) );
		}

		$error = (int) $file['error'];
		if ( UPLOAD_ERR_NO_FILE === $error ) {
			$this->redirect_with_result( $this->fatal_result( __( 'Choose a CSV file to import.', 'aspire-core' ) ) );
		}
		if ( UPLOAD_ERR_OK !== $error ) {
			$this->redirect_with_result( $this->fatal_result( __( 'The CSV upload did not complete. Check the server upload-size limits and try again.', 'aspire-core' ) ) );
		}
		if ( 'csv' !== strtolower( (string) pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			$this->redirect_with_result( $this->fatal_result( __( 'The uploaded file must have a .csv extension.', 'aspire-core' ) ) );
		}
		if ( self::MAX_FILE_SIZE < (int) $file['size'] ) {
			$this->redirect_with_result( $this->fatal_result( __( 'The CSV file exceeds the 10 MiB upload limit.', 'aspire-core' ) ) );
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
			$message = is_array( $upload ) && isset( $upload['error'] ) && is_string( $upload['error'] )
				? $upload['error']
				: __( 'WordPress could not safely store the uploaded CSV file.', 'aspire-core' );
			$this->redirect_with_result( $this->fatal_result( $message ) );
		}

		$actual_size = filesize( $upload['file'] );
		if ( false === $actual_size || self::MAX_FILE_SIZE < $actual_size ) {
			wp_delete_file( $upload['file'] );
			$this->redirect_with_result( $this->fatal_result( __( 'The uploaded CSV file exceeds the size limit or could not be checked.', 'aspire-core' ) ) );
		}

		$dry_run = isset( $_POST['aspire_csv_dry_run'] ) && is_string( $_POST['aspire_csv_dry_run'] ) && '1' === wp_unslash( $_POST['aspire_csv_dry_run'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce was verified above.
		try {
			$queued = Aspire_CSV_Batch_Queue::start( 'branches', $upload['file'], self::MAX_ROWS, 'Branch Name', true, array( 'dry_run' => $dry_run ) );
		} finally {
			wp_delete_file( $upload['file'] );
		}
		if ( is_wp_error( $queued ) ) {
			$this->redirect_with_result( $this->fatal_result( $queued->get_error_message() ) );
		}
		$result = self::empty_result();
		$result['queued'] = true;
		$result['dry_run'] = $dry_run;
		$result['queue_rows_total'] = absint( $queued['rows_total'] );
		$result['queue_batches'] = absint( $queued['batches'] );
		$this->redirect_with_result( $result );
	}

	/**
	 * Parse and import a CSV after a read-only row-count pass prevents partial imports over the limit.
	 *
	 * @param string $file_path Temporarily uploaded CSV path.
	 * @return array<string, mixed>
	 */
	private function import_csv_file( string $file_path, bool $dry_run = false, array $preview_seen = array(), array $row_numbers = array() ): array {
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

			$data_rows = 0;
			while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
				if ( ! is_array( $row ) || self::is_empty_row( $row ) ) {
					continue;
				}
				++$data_rows;
				if ( self::MAX_ROWS < $data_rows ) {
					$result['fatal'] = sprintf(
						/* translators: %d: maximum number of CSV data rows. */
						__( 'The CSV contains more than %d data rows. No rows were imported; split the file into smaller uploads.', 'aspire-core' ),
						self::MAX_ROWS
					);
					return $result;
				}
			}
			if ( 0 === $data_rows ) {
				$result['fatal'] = __( 'The CSV contains a header but no branch data rows.', 'aspire-core' );
				return $result;
			}
			if ( ! rewind( $handle ) ) {
				$result['fatal'] = __( 'The CSV could not be read a second time.', 'aspire-core' );
				return $result;
			}
			$headers = fgetcsv( $handle, 0, ',', '"', '' );
			if ( false === $headers || ! is_array( $headers ) ) {
				$result['fatal'] = __( 'The CSV header could not be read.', 'aspire-core' );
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
				if ( count( $row ) !== count( $header_indexes ) ) {
					self::add_message( $result, 'errors', $record_number, __( 'The row must contain exactly the number of fields shown in the CSV header.', 'aspire-core' ) );
					continue;
				}

				$branch = self::validate_branch_row( $row, $header_indexes );
				if ( is_wp_error( $branch ) ) {
					self::add_message( $result, 'errors', $record_number, $branch->get_error_message() );
					continue;
				}

				if ( $dry_run ) {
					$key = strtolower( trim( $branch['name'] ) );
					$existing_id = self::find_existing_branch_id( $branch['name'] );
					$already_seen = isset( $preview_seen[ $key ] );
					$created = 0 === $existing_id && ! $already_seen;
					if ( 0 < $existing_id && ! current_user_can( 'edit_post', $existing_id ) ) {
						self::add_message( $result, 'errors', $record_number, __( 'You are not allowed to update the branch matching this Branch Name.', 'aspire-core' ) );
						continue;
					}
					if ( ! current_user_can( 'edit_posts' ) ) {
						self::add_message( $result, 'errors', $record_number, __( 'You are not allowed to create or update this branch.', 'aspire-core' ) );
						continue;
					}
					$preview_seen[ $key ] = true;
					++$result['imported'];
					++$result[ $created ? 'created' : 'updated' ];
					continue;
				}

				$upsert = self::upsert_branch( $branch );
				if ( is_wp_error( $upsert ) ) {
					self::add_message( $result, 'errors', $record_number, $upsert->get_error_message() );
					continue;
				}
				$post_id = absint( $upsert['post_id'] );
				++$result['imported'];
				if ( $upsert['created'] ) {
					++$result['created'];
				} else {
					++$result['updated'];
				}

				if ( '' !== $branch['image_url'] ) {
					if ( self::queue_branch_image( $post_id, $branch['image_url'] ) ) {
						++$result['images_queued'];
					} else {
						self::add_message( $result, 'warnings', $record_number, __( 'The branch was saved, but its image could not be queued.', 'aspire-core' ) );
					}
				}
			}
		} finally {
			fclose( $handle );
		}

		if ( $dry_run ) {
			$result['preview_seen'] = $preview_seen;
		}
		if ( 0 < $result['images_queued'] ) {
			self::schedule_pending_branch_images();
		}
		return $result;
	}

	/** Sanitize one CSV data row before creating a branch. */
	private static function validate_branch_row( array $row, array $header_indexes ): array|WP_Error {
		$name = sanitize_text_field( self::get_csv_cell( $row, $header_indexes, 'branch name' ) );
		if ( '' === $name ) {
			return new WP_Error( 'aspire_import_missing_name', __( 'Branch Name is required.', 'aspire-core' ) );
		}

		$city = self::sanitize_branch_value( 'city', self::get_csv_cell( $row, $header_indexes, 'city' ) );
		$address = self::sanitize_branch_value( 'address', self::get_csv_cell( $row, $header_indexes, 'address' ) );
		$maps_link = self::sanitize_branch_value( 'maps_link', self::get_csv_cell( $row, $header_indexes, 'maps link' ) );
		$status = self::sanitize_branch_value( 'status', self::get_csv_cell( $row, $header_indexes, 'status' ) );
		$phone = self::sanitize_branch_value( 'phone', self::get_csv_cell( $row, $header_indexes, 'phone' ) );
		$timings = self::sanitize_branch_value( 'timings', self::get_csv_cell( $row, $header_indexes, 'timings' ) );
		foreach ( array( $city, $address, $maps_link, $status, $phone, $timings ) as $value ) {
			if ( is_wp_error( $value ) ) {
				return $value;
			}
		}

		$image_url = self::validate_image_url( self::get_csv_cell( $row, $header_indexes, 'image url' ), false );
		if ( is_wp_error( $image_url ) ) {
			return $image_url;
		}

		return array(
			'name'      => $name,
			'meta'      => array(
				'city'      => $city,
				'address'   => $address,
				'maps_link' => $maps_link,
				'status'    => '' === $status ? Aspire_Branch_Meta::DEFAULT_STATUS : $status,
				'phone'     => $phone,
				'timings'   => $timings,
			),
			'optional_columns' => array(
				'phone'   => isset( $header_indexes['phone'] ),
				'timings' => isset( $header_indexes['timings'] ),
			),
			'provided_fields' => array(
				'city' => '' !== trim( self::get_csv_cell( $row, $header_indexes, 'city' ) ),
				'address' => '' !== trim( self::get_csv_cell( $row, $header_indexes, 'address' ) ),
				'maps_link' => '' !== trim( self::get_csv_cell( $row, $header_indexes, 'maps link' ) ),
				'status' => '' !== trim( self::get_csv_cell( $row, $header_indexes, 'status' ) ),
				'phone' => '' !== trim( self::get_csv_cell( $row, $header_indexes, 'phone' ) ),
				'timings' => '' !== trim( self::get_csv_cell( $row, $header_indexes, 'timings' ) ),
			),
			'image_url' => $image_url,
		);
	}

	/** Use the same field-specific sanitizer as the Branch Details editor. */
	private static function sanitize_branch_value( string $field, string $value ): string|WP_Error {
		if ( 'status' === $field && '' === trim( $value ) ) {
			return Aspire_Branch_Meta::DEFAULT_STATUS;
		}
		return Aspire_Branch_Meta::sanitize_value( $field, $value );
	}

	/** Find the oldest non-trashed branch whose title matches the imported Branch Name. */
	private static function find_existing_branch_id( string $name ): int {
		$matches = get_posts(
			array(
				'post_type'              => Aspire_Branch_CPT::POST_TYPE,
				'post_status'            => 'any',
				'title'                  => $name,
				'numberposts'            => 1,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'suppress_filters'       => true,
			)
		);
		return ! empty( $matches ) ? absint( $matches[0] ) : 0;
	}

	/** Insert or update a branch, preserving optional legacy-column data and existing content. */
	private static function upsert_branch( array $branch ): array|WP_Error {
		$post_id = self::find_existing_branch_id( $branch['name'] );
		$created = 0 === $post_id;
		if ( ! $created && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'aspire_import_branch_forbidden', __( 'You are not allowed to update the branch matching this Branch Name.', 'aspire-core' ) );
		}

		$post_data = array(
			'post_type'  => Aspire_Branch_CPT::POST_TYPE,
			'post_title' => $branch['name'],
		);
		if ( $created ) {
			$post_data['post_status']  = 'publish';
			$post_data['post_content'] = '';
		} else {
			$post_data['ID'] = $post_id;
		}
		$saved_id = $created ? wp_insert_post( $post_data, true ) : wp_update_post( $post_data, true );
		if ( is_wp_error( $saved_id ) || 0 >= (int) $saved_id ) {
			return is_wp_error( $saved_id ) ? $saved_id : new WP_Error( 'aspire_import_branch_save_failed', __( 'WordPress could not save this branch.', 'aspire-core' ) );
		}
		$post_id = absint( $saved_id );

		foreach ( $branch['meta'] as $field => $value ) {
			if ( empty( $branch['provided_fields'][ $field ] ) && ! ( $created && 'status' === $field ) ) { continue; }
			if ( ! $created && in_array( $field, array( 'phone', 'timings' ), true ) && empty( $branch['optional_columns'][ $field ] ) ) {
				continue;
			}
			$meta_key = Aspire_Branch_Meta::get_meta_key( (string) $field );
			if ( null === $meta_key ) {
				if ( $created ) {
					wp_delete_post( $post_id, true );
				}
				return new WP_Error( 'aspire_import_unknown_branch_meta', __( 'The import contains an unknown Branch Details field.', 'aspire-core' ) );
			}
			$updated = update_post_meta( $post_id, $meta_key, $value );
			$current = get_post_meta( $post_id, $meta_key, true );
			$matches = is_scalar( $value ) && is_scalar( $current )
				? (string) $value === (string) $current
				: $value === $current;
			if ( false === $updated && ! $matches ) {
				if ( $created ) {
					wp_delete_post( $post_id, true );
				}
				return new WP_Error( 'aspire_import_meta_failed', __( 'WordPress could not save the Branch Details fields.', 'aspire-core' ) );
			}
		}

		return array(
			'post_id' => $post_id,
			'created' => $created,
		);
	}

	/** Store a validated image URL on the branch for one-at-a-time background processing. */
	private static function queue_branch_image( int $post_id, string $image_url ): bool {
		$stored = update_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
		return false !== $stored || $image_url === get_post_meta( $post_id, self::IMAGE_QUEUE_META, true );
	}

	/** Schedule background image work if there are queued branches. */
	public static function schedule_pending_branch_images(): void {
		if ( false !== wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) || ! self::has_queued_images() ) {
			return;
		}
		wp_schedule_single_event( time() + self::IMAGE_QUEUE_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
	}

	/**
	 * Download and attach a single queued image. Each request is bounded so bulk imports do not wait on network downloads.
	 */
	public function process_next_branch_image(): void {
		if ( ! $this->acquire_image_worker_lock() ) {
			if ( false === wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) && self::has_queued_images() ) {
				wp_schedule_single_event( time() + self::IMAGE_LOCK_RETRY_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
			}
			return;
		}

		// Keep a watchdog event in case the worker request is interrupted.
		if ( false === wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) && self::has_queued_images() ) {
			wp_schedule_single_event( time() + self::IMAGE_WATCHDOG_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
		}

		try {
			$post_id = self::get_next_queued_branch_id();
			if ( 0 === $post_id ) {
				return;
			}

			$raw_url = get_post_meta( $post_id, self::IMAGE_QUEUE_META, true );
			$image_url = self::validate_image_url( is_string( $raw_url ) ? $raw_url : '' );
			if ( is_wp_error( $image_url ) || '' === $image_url ) {
				$message = is_wp_error( $image_url ) ? $image_url->get_error_message() : __( 'Image URL is empty or invalid.', 'aspire-core' );
				self::record_image_error( $post_id, $message );
				delete_post_meta( $post_id, self::IMAGE_QUEUE_META, $raw_url );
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
				$attachment = media_sideload_image( $image_url, $post_id, null, 'id' );
			} catch ( Throwable $exception ) {
				$attachment = new WP_Error( 'aspire_branch_image_download_failed', __( 'WordPress could not download the branch image.', 'aspire-core' ) );
			} finally {
				remove_filter( 'http_request_args', array( $this, 'limit_sideload_http_request' ), 10 );
				$this->active_image_import_url = '';
			}

			if ( is_wp_error( $attachment ) ) {
				self::record_image_error( $post_id, $attachment->get_error_message() );
				delete_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
				return;
			}

			$attachment_id = absint( $attachment );
			if ( 0 === $attachment_id || 'attachment' !== get_post_type( $attachment_id ) || ! wp_attachment_is_image( $attachment_id ) ) {
				self::record_image_error( $post_id, __( 'The downloaded file is not a valid image attachment.', 'aspire-core' ) );
				if ( 0 < $attachment_id && 'attachment' === get_post_type( $attachment_id ) ) {
					wp_delete_attachment( $attachment_id, true );
				}
				delete_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
				return;
			}

			$current_queue = get_post_meta( $post_id, self::IMAGE_QUEUE_META, true );
			if ( ! is_string( $current_queue ) || ! hash_equals( $image_url, $current_queue ) ) {
				wp_delete_attachment( $attachment_id, true );
				return;
			}

			$thumbnail_set = set_post_thumbnail( $post_id, $attachment_id );
			if ( ! $thumbnail_set && $attachment_id !== get_post_thumbnail_id( $post_id ) ) {
				self::record_image_error( $post_id, __( 'WordPress could not set the downloaded image as the branch featured image.', 'aspire-core' ) );
				wp_delete_attachment( $attachment_id, true );
				delete_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
				return;
			}

			delete_post_meta( $post_id, self::IMAGE_ERROR_META );
			delete_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
		} finally {
			$this->release_image_worker_lock();
			wp_clear_scheduled_hook( self::IMAGE_QUEUE_CRON_HOOK );
			self::schedule_pending_branch_images();
		}
	}

	/** Bound the image download request made by media_sideload_image(). */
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

	/** Validate a public HTTP(S) URL before queuing or downloading an image. */
	private static function validate_image_url( string $value, bool $validate_public_host = true ): string|WP_Error {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 2048 < strlen( $value ) ) {
			return new WP_Error( 'aspire_import_image_url_too_long', __( 'Image URL must not exceed 2,048 characters.', 'aspire-core' ) );
		}

		$url   = esc_url_raw( $value, array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		$scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host = is_array( $parts ) && isset( $parts['host'] ) ? (string) $parts['host'] : '';
		$credentials = is_array( $parts ) && ( isset( $parts['user'] ) || isset( $parts['pass'] ) );
		$invalid_port = is_array( $parts ) && isset( $parts['port'] ) && ( 1 > (int) $parts['port'] || 65535 < (int) $parts['port'] );

		if ( '' === $url || ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host || $credentials || $invalid_port || ( $validate_public_host && false === wp_http_validate_url( $url ) ) ) {
			return new WP_Error( 'aspire_import_invalid_image_url', __( 'Image URL must be a valid public HTTP or HTTPS URL.', 'aspire-core' ) );
		}
		return $url;
	}

	/** Validate the six required headers plus any supported optional columns (case-insensitive). */
	private static function get_header_indexes( array $headers ): array|WP_Error {
		$indexes         = array();
		$allowed_columns = array_merge( self::REQUIRED_CSV_COLUMNS, self::OPTIONAL_CSV_COLUMNS );
		foreach ( $headers as $index => $header ) {
			if ( ! is_string( $header ) ) {
				return new WP_Error( 'aspire_import_invalid_header', __( 'CSV column names must be text.', 'aspire-core' ) );
			}
			if ( 0 === (int) $index ) {
				$header = preg_replace( '/^\xEF\xBB\xBF/', '', $header );
			}
			$normalized = strtolower( trim( (string) preg_replace( '/\s+/', ' ', $header ) ) );
			if ( '' === $normalized || ! in_array( $normalized, $allowed_columns, true ) ) {
				return new WP_Error( 'aspire_import_unexpected_header', __( 'CSV headers must contain the six required columns (Branch Name, City, Address, Maps Link, Status, Image URL) and may also contain Phone and Timings.', 'aspire-core' ) );
			}
			if ( isset( $indexes[ $normalized ] ) ) {
				return new WP_Error( 'aspire_import_duplicate_header', __( 'The CSV contains a duplicate column header.', 'aspire-core' ) );
			}
			$indexes[ $normalized ] = (int) $index;
		}

		$missing = array_diff( self::REQUIRED_CSV_COLUMNS, array_keys( $indexes ) );
		if ( ! empty( $missing ) ) {
			return new WP_Error( 'aspire_import_missing_headers', __( 'CSV headers must include the six required columns: Branch Name, City, Address, Maps Link, Status, Image URL. Phone and Timings are optional.', 'aspire-core' ) );
		}
		return $indexes;
	}

	/** Return a trimmed string cell for the requested normalized column. */
	private static function get_csv_cell( array $row, array $header_indexes, string $header ): string {
		if ( ! isset( $header_indexes[ $header ] ) ) {
			return '';
		}
		$index = $header_indexes[ $header ];
		return isset( $row[ $index ] ) && is_string( $row[ $index ] ) ? trim( $row[ $index ] ) : '';
	}

	/** Check whether a parsed row contains only empty cells. */
	private static function is_empty_row( array $row ): bool {
		foreach ( $row as $cell ) {
			if ( is_string( $cell ) && '' !== trim( $cell ) ) {
				return false;
			}
		}
		return true;
	}

	/** Locate one branch with an outstanding image sideload request. */
	private static function get_next_queued_branch_id(): int {
		$posts = get_posts(
			array(
				'post_type'              => Aspire_Branch_CPT::POST_TYPE,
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

	/** Whether any branch image URLs remain queued. */
	private static function has_queued_images(): bool {
		return 0 < self::get_next_queued_branch_id();
	}

	/** Acquire an atomic option lock, reclaiming stale locks from interrupted jobs. */
	private function acquire_image_worker_lock(): bool {
		$existing_lock = get_option( self::IMAGE_WORKER_LOCK_OPTION, false );
		$lock_time = 0;
		if ( is_array( $existing_lock ) && isset( $existing_lock['timestamp'] ) ) {
			$lock_time = absint( $existing_lock['timestamp'] );
		} elseif ( is_numeric( $existing_lock ) ) {
			$lock_time = absint( $existing_lock );
		}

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

	/** Release only the lock owned by this worker run. */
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

	/** Save a sanitized image import error for the branch. */
	private static function record_image_error( int $post_id, string $message ): void {
		update_post_meta( $post_id, self::IMAGE_ERROR_META, sanitize_text_field( $message ) );
	}

	/** Store a result for the current administrator, then redirect to the importer page. */
	private function redirect_with_result( array $result ): void {
		$user_id = get_current_user_id();
		$token = strtolower( wp_generate_password( 24, false, false ) );
		$key = self::RESULT_TRANSIENT_PREFIX . $user_id . '_' . $token;
		set_transient( $key, $result, 10 * MINUTE_IN_SECONDS );

		$url = add_query_arg(
			array(
				'page'                    => self::PAGE_SLUG,
				self::RESULT_QUERY_ARG    => $token,
			),
			admin_url( 'edit.php?post_type=' . Aspire_Branch_CPT::POST_TYPE )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/** Read and delete the one-time import result for the current administrator. */
	private function consume_import_result(): ?array {
		if ( ! isset( $_GET[ self::RESULT_QUERY_ARG ] ) || ! is_string( $_GET[ self::RESULT_QUERY_ARG ] ) ) {
			return null;
		}
		$token = sanitize_key( wp_unslash( $_GET[ self::RESULT_QUERY_ARG ] ) );
		if ( '' === $token ) {
			return null;
		}
		$key = self::RESULT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $token;
		$result = get_transient( $key );
		delete_transient( $key );
		return is_array( $result ) ? $result : null;
	}

	/** Create a fresh structured result. */
	private static function empty_result(): array {
		return array(
			'imported'      => 0,
			'created'       => 0,
			'updated'       => 0,
			'failed'        => 0,
			'images_queued' => 0,
			'warning_count' => 0,
			'errors'        => array(),
			'warnings'      => array(),
			'fatal'         => '',
		);
	}

	/** Create a result with a fatal upload/CSV error. */
	private function fatal_result( string $message ): array {
		$result = self::empty_result();
		$result['fatal'] = $message;
		return $result;
	}

	/** Append a bounded, escaped-later row error or warning. */
	private static function add_message( array &$result, string $type, int $record_number, string $message ): void {
		if ( 'errors' === $type ) {
			++$result['failed'];
		} elseif ( 'warnings' === $type ) {
			++$result['warning_count'];
		}
		if ( self::MAX_DISPLAYED_MESSAGES > count( $result[ $type ] ) ) {
			$result[ $type ][] = sprintf(
				/* translators: 1: CSV record number, 2: validation message. */
				__( 'CSV record %1$d: %2$s', 'aspire-core' ),
				$record_number,
				$message
			);
		}
	}

	/** Render escaped success/error/warning notices. */
	private function render_import_notices( ?array $result ): void {
		if ( null === $result ) {
			return;
		}
		if ( isset( $result['fatal'] ) && is_string( $result['fatal'] ) && '' !== $result['fatal'] ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', esc_html( $result['fatal'] ) );
			return;
		}
		if ( ! empty( $result['queued'] ) ) {
			$message = ! empty( $result['dry_run'] )
				? sprintf( __( 'Dry-run preview queued: %1$d row(s) in %2$d resumable batch(es). No imported records will be changed.', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) )
				: sprintf( __( 'Branch import queued: %1$d row(s) in %2$d resumable batch(es).', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) );
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( $message ) );
			return;
		}

		$imported = isset( $result['imported'] ) ? absint( $result['imported'] ) : 0;
		$created  = isset( $result['created'] ) ? absint( $result['created'] ) : 0;
		$updated  = isset( $result['updated'] ) ? absint( $result['updated'] ) : 0;
		$failed   = isset( $result['failed'] ) ? absint( $result['failed'] ) : 0;
		$images_queued = isset( $result['images_queued'] ) ? absint( $result['images_queued'] ) : 0;
		if ( 0 < $imported ) {
			printf(
				'<div class="notice notice-success"><p>%s</p></div>',
				esc_html( sprintf( __( 'Branch import finished. Created: %1$d. Updated: %2$d. Rows with errors: %3$d. Image downloads queued: %4$d.', 'aspire-core' ), $created, $updated, $failed, $images_queued ) )
			);
		}
		if ( 0 < $failed ) {
			printf( '<div class="notice notice-error"><p>%s</p>', esc_html( sprintf( __( '%d CSV record(s) could not be imported.', 'aspire-core' ), $failed ) ) );
			$this->render_message_list( $result, 'errors' );
			echo '</div>';
		}
		$warning_count = isset( $result['warning_count'] ) ? absint( $result['warning_count'] ) : 0;
		if ( 0 < $warning_count ) {
			printf( '<div class="notice notice-warning"><p>%s</p>', esc_html( sprintf( __( 'The import completed with %d warning(s).', 'aspire-core' ), $warning_count ) ) );
			$this->render_message_list( $result, 'warnings' );
			echo '</div>';
		}
	}

	/** Render a bounded list of row messages with escaping. */
	private function render_message_list( array $result, string $key ): void {
		if ( ! isset( $result[ $key ] ) || ! is_array( $result[ $key ] ) || empty( $result[ $key ] ) ) {
			return;
		}
		echo '<ul>';
		foreach ( $result[ $key ] as $message ) {
			if ( is_string( $message ) ) {
				printf( '<li>%s</li>', esc_html( $message ) );
			}
		}
		echo '</ul>';
	}
}
