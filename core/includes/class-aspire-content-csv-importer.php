<?php
declare( strict_types=1 );
/**
 * Secure title-based CSV upserts for Aspire staff, clients, reviews, and instruments.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Adds separate bounded CSV import pages for the four supported Aspire content post types. */
final class Aspire_Content_CSV_Importer {

	public const MAX_FILE_SIZE       = 10485760;
	public const MAX_ROWS            = 150;
	public const IMAGE_QUEUE_CRON_HOOK = 'aspire_core_process_content_image_queue';

	private const RESULT_QUERY_ARG       = 'aspire_content_import_result';
	private const RESULT_TRANSIENT_PREFIX = 'aspire_content_import_result_';
	private const IMAGE_QUEUE_META       = '_aspire_cpt_import_image_url';
	private const IMAGE_ERROR_META       = '_aspire_cpt_import_image_error';
	private const IMAGE_WORKER_LOCK_OPTION = 'aspire_core_content_image_worker_lock';
	private const MAX_DISPLAYED_MESSAGES = 20;
	private const TRANSIENT_TTL          = 600;
	private const IMAGE_QUEUE_DELAY      = 5;
	private const IMAGE_RETRY_DELAY      = 30;
	private const IMAGE_WATCHDOG_DELAY   = 60;
	private const IMAGE_WORKER_LOCK_TTL  = 180;
	private const IMAGE_HTTP_TIMEOUT     = 8;
	private const IMAGE_MAX_RESPONSE_SIZE = 15728640;

	/** Importer definitions are also the allow-list for post types and CSV fields. */
	private const IMPORTERS = array(
		'aspire_staff' => array(
			'page_slug'   => 'aspire-import-staff',
			'page_title'  => 'Import Staff & Doctors',
			'menu_title'  => 'Import Staff CSV',
			'action'      => 'aspire_core_import_staff_csv',
			'nonce_action' => 'aspire_core_import_staff_csv',
			'nonce_name'  => 'aspire_core_import_staff_csv_nonce',
			'file_field'  => 'aspire_staff_csv',
			'headers'     => array( 'Name', 'Designation', 'Specialization', 'Description', 'Image URL' ),
			'title_column' => 'name',
			'match_meta_key' => '',
			'image_column' => 'image url',
			'fields'      => array(
				'designation' => array( 'column' => 'designation', 'meta_key' => '_aspire_staff_designation', 'type' => 'text', 'max' => 120 ),
				'specialization' => array( 'column' => 'specialization', 'meta_key' => '_aspire_staff_specialization', 'type' => 'text', 'max' => 160 ),
				'description' => array( 'column' => 'description', 'meta_key' => '_aspire_staff_description', 'type' => 'textarea' ),
			),
		),
		'aspire_client' => array(
			'page_slug'   => 'aspire-import-clients',
			'page_title'  => 'Import Happy Clients',
			'menu_title'  => 'Import Clients CSV',
			'action'      => 'aspire_core_import_clients_csv',
			'nonce_action' => 'aspire_core_import_clients_csv',
			'nonce_name'  => 'aspire_core_import_clients_csv_nonce',
			'file_field'  => 'aspire_clients_csv',
			'headers'     => array( 'Client Name', 'Image URL' ),
			'title_column' => 'client name',
			'match_meta_key' => '_aspire_client_name',
			'image_column' => 'image url',
			'fields'      => array(
				'client_name' => array( 'column' => 'client name', 'meta_key' => '_aspire_client_name', 'type' => 'text', 'max' => 180 ),
			),
		),
		'aspire_review' => array(
			'page_slug'   => 'aspire-import-reviews',
			'page_title'  => 'Import Reviews',
			'menu_title'  => 'Import Reviews CSV',
			'action'      => 'aspire_core_import_reviews_csv',
			'nonce_action' => 'aspire_core_import_reviews_csv',
			'nonce_name'  => 'aspire_core_import_reviews_csv_nonce',
			'file_field'  => 'aspire_reviews_csv',
			'headers'     => array( 'Reviewer Name', 'Review Text', 'Rating', 'Image URL' ),
			'title_column' => 'reviewer name',
			'match_meta_key' => '_aspire_review_reviewer_name',
			'image_column' => 'image url',
			'fields'      => array(
				'reviewer_name' => array( 'column' => 'reviewer name', 'meta_key' => '_aspire_review_reviewer_name', 'type' => 'text', 'max' => 180 ),
				'review_text' => array( 'column' => 'review text', 'meta_key' => '_aspire_review_text', 'type' => 'textarea' ),
				'rating' => array( 'column' => 'rating', 'meta_key' => '_aspire_review_rating', 'type' => 'rating' ),
			),
		),
		'aspire_instrument' => array(
			'page_slug'   => 'aspire-import-instruments',
			'page_title'  => 'Import Instruments',
			'menu_title'  => 'Import Instruments CSV',
			'action'      => 'aspire_core_import_instruments_csv',
			'nonce_action' => 'aspire_core_import_instruments_csv',
			'nonce_name'  => 'aspire_core_import_instruments_csv_nonce',
			'file_field'  => 'aspire_instruments_csv',
			'headers'     => array( 'Instrument Name', 'Sub-heading', 'Description' ),
			'optional_headers' => array( 'Image URL' ),
			'title_column' => 'instrument name',
			'match_meta_key' => '',
			'image_column' => 'image url',
			'fields'      => array(
				'highlighted_name' => array( 'column' => 'instrument name', 'meta_key' => '_aspire_instrument_highlighted_name', 'type' => 'text', 'max' => 180 ),
				'subheading' => array( 'column' => 'sub-heading', 'meta_key' => '_aspire_instrument_subheading', 'type' => 'text', 'max' => 180 ),
				'description' => array( 'column' => 'description', 'meta_key' => '_aspire_instrument_description', 'type' => 'textarea' ),
			),
		),
	);

	private string $active_image_import_url = '';
	private ?string $worker_lock_token = null;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_pages' ) );
		add_filter( 'aspire_csv_batch_process', array( $this, 'process_csv_batch' ), 10, 4 );
		foreach ( self::IMPORTERS as $post_type => $config ) {
			add_action(
				'admin_post_' . $config['action'],
				function () use ( $post_type ): void {
					$this->handle_import( $post_type );
				}
			);
		}
		add_action( self::IMAGE_QUEUE_CRON_HOOK, array( $this, 'process_next_content_image' ) );
	}

	/** Process one queued content CSV chunk using its allow-listed importer definition. */
	public function process_csv_batch( mixed $result, array $job, string $chunk_path, array $row_numbers = array() ): mixed {
		$context = isset( $job['context'] ) && is_array( $job['context'] ) ? $job['context'] : array();
		$post_type = isset( $context['post_type'] ) && is_string( $context['post_type'] ) ? $context['post_type'] : '';
		if ( ! isset( self::IMPORTERS[ $post_type ] ) || ( $job['type'] ?? '' ) !== 'content_' . $post_type ) {
			return $result;
		}
		$preview_seen = isset( $context['preview_seen'] ) && is_array( $context['preview_seen'] ) ? $context['preview_seen'] : array();
		return $this->import_csv_file( $chunk_path, $post_type, self::IMPORTERS[ $post_type ], ! empty( $context['dry_run'] ), $preview_seen, $row_numbers );
	}

	/** Add separately permissioned importer pages to the Aspire Core admin menu. */
	public function register_admin_pages(): void {
		foreach ( self::IMPORTERS as $config ) {
			add_submenu_page(
				Aspire_Admin_Menu::MENU_SLUG,
				__( $config['page_title'], 'aspire-core' ),
				__( $config['menu_title'], 'aspire-core' ),
				'edit_posts',
				$config['page_slug'],
				array( $this, 'render_admin_page' )
			);
		}
	}

	/** Render the CSV form selected by the current importer page slug. */
	public function render_admin_page(): void {
		$page_slug = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$post_type = self::get_post_type_for_page( $page_slug );
		if ( null === $post_type ) {
			wp_die( esc_html__( 'The requested Aspire CSV importer does not exist.', 'aspire-core' ), '', array( 'response' => 404 ) );
		}
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to import Aspire content.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}

		$config = self::IMPORTERS[ $post_type ];
		$result = $this->consume_result( $post_type );
		?>
		<div class="wrap">
			<h1><?php echo esc_html( __( $config['page_title'], 'aspire-core' ) ); ?></h1>
			<p><?php esc_html_e( 'Each CSV row updates the record matching its name/title, or creates a record when no match exists. A blank Image URL leaves the existing Featured Image unchanged.', 'aspire-core' ); ?></p>
			<p><strong><?php esc_html_e( 'Required columns:', 'aspire-core' ); ?></strong> <code><?php echo esc_html( implode( ', ', $config['headers'] ) ); ?></code></p>
			<?php if ( ! empty( $config['optional_headers'] ) ) : ?>
				<p><strong><?php esc_html_e( 'Optional columns:', 'aspire-core' ); ?></strong> <code><?php echo esc_html( implode( ', ', $config['optional_headers'] ) ); ?></code></p>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Column order and case do not matter. UTF-8 CSV only. Maximum 150 non-empty rows and 10 MiB. New image URLs are validated and queued for one-at-a-time background downloads using media_sideload_image(); the new image becomes the record Featured Image after a successful download. Existing media attachments are not deleted.', 'aspire-core' ); ?></p>
			<?php $this->render_result( $result ); ?>
			<?php Aspire_CSV_Batch_Queue::render_status( 'content_' . $post_type ); ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<input type="hidden" name="action" value="<?php echo esc_attr( $config['action'] ); ?>" />
				<input type="hidden" name="MAX_FILE_SIZE" value="<?php echo esc_attr( (string) self::MAX_FILE_SIZE ); ?>" />
				<?php wp_nonce_field( $config['nonce_action'], $config['nonce_name'] ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $config['file_field'] ); ?>"><?php esc_html_e( 'CSV file', 'aspire-core' ); ?></label></th>
							<td>
								<input type="file" id="<?php echo esc_attr( $config['file_field'] ); ?>" name="<?php echo esc_attr( $config['file_field'] ); ?>" accept=".csv,text/csv" required />
								<p class="description"><?php printf( esc_html__( 'Maximum file size: %s.', 'aspire-core' ), esc_html( size_format( self::MAX_FILE_SIZE ) ) ); ?></p>
							</td>
						</tr>
					</tbody>
				</table>
				<p><label><input type="checkbox" name="aspire_csv_dry_run" value="1" /> <?php esc_html_e( 'Dry-run preview only (count new and matching records without saving imported content)', 'aspire-core' ); ?></label></p>
				<?php submit_button( __( 'Import and Update Records', 'aspire-core' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** Validate authorization, the upload, and the CSV before upserting records. */
	private function handle_import( string $post_type ): void {
		if ( ! isset( self::IMPORTERS[ $post_type ] ) || ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You do not have permission to import Aspire content.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		$config = self::IMPORTERS[ $post_type ];
		check_admin_referer( $config['nonce_action'], $config['nonce_name'] );

		if ( ! isset( $_FILES[ $config['file_field'] ] ) || ! is_array( $_FILES[ $config['file_field'] ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below and passed to the WordPress upload API.
			$this->redirect_with_result( $post_type, self::fatal_result( __( 'Choose a CSV file to import.', 'aspire-core' ) ) );
		}
		$file = $_FILES[ $config['file_field'] ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below and passed to the WordPress upload API.
		if ( ! isset( $file['error'], $file['name'], $file['size'], $file['tmp_name'] ) || ! is_int( $file['error'] ) || ! is_string( $file['name'] ) || ! is_string( $file['tmp_name'] ) || ! is_numeric( $file['size'] ) ) {
			$this->redirect_with_result( $post_type, self::fatal_result( __( 'The uploaded file information is invalid.', 'aspire-core' ) ) );
		}
		if ( UPLOAD_ERR_NO_FILE === $file['error'] ) {
			$this->redirect_with_result( $post_type, self::fatal_result( __( 'Choose a CSV file to import.', 'aspire-core' ) ) );
		}
		if ( UPLOAD_ERR_OK !== $file['error'] ) {
			$this->redirect_with_result( $post_type, self::fatal_result( __( 'The CSV upload did not complete. Check the server upload-size limits and try again.', 'aspire-core' ) ) );
		}
		if ( 'csv' !== strtolower( (string) pathinfo( $file['name'], PATHINFO_EXTENSION ) ) ) {
			$this->redirect_with_result( $post_type, self::fatal_result( __( 'The uploaded file must have a .csv extension.', 'aspire-core' ) ) );
		}
		if ( self::MAX_FILE_SIZE < (int) $file['size'] ) {
			$this->redirect_with_result( $post_type, self::fatal_result( __( 'The CSV file exceeds the 10 MiB upload limit.', 'aspire-core' ) ) );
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
			$this->redirect_with_result( $post_type, self::fatal_result( __( 'WordPress could not safely store the uploaded CSV file.', 'aspire-core' ) ) );
		}

		$actual_size = filesize( $upload['file'] );
		if ( false === $actual_size || self::MAX_FILE_SIZE < $actual_size ) {
			wp_delete_file( $upload['file'] );
			$this->redirect_with_result( $post_type, self::fatal_result( __( 'The uploaded CSV file exceeds the size limit or could not be checked.', 'aspire-core' ) ) );
		}

		$dry_run = isset( $_POST['aspire_csv_dry_run'] ) && is_string( $_POST['aspire_csv_dry_run'] ) && '1' === wp_unslash( $_POST['aspire_csv_dry_run'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Request nonce was verified above.
		try {
			$queued = Aspire_CSV_Batch_Queue::start( 'content_' . $post_type, $upload['file'], self::MAX_ROWS, '', false, array( 'post_type' => $post_type, 'dry_run' => $dry_run ) );
		} finally {
			wp_delete_file( $upload['file'] );
		}
		if ( is_wp_error( $queued ) ) {
			$this->redirect_with_result( $post_type, self::fatal_result( $queued->get_error_message() ) );
		}
		$result = self::empty_result();
		$result['queued'] = true;
		$result['dry_run'] = $dry_run;
		$result['queue_rows_total'] = absint( $queued['rows_total'] );
		$result['queue_batches'] = absint( $queued['batches'] );
		$this->redirect_with_result( $post_type, $result );
	}

	/** Read and bound the entire file before any row is written to WordPress. */
	private function import_csv_file( string $file_path, string $post_type, array $config, bool $dry_run = false, array $preview_seen = array(), array $row_numbers = array() ): array {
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
			$header_indexes = self::get_header_indexes( $headers, $config );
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
				if ( self::MAX_ROWS <= count( $records ) ) {
					$result['fatal'] = sprintf(
						/* translators: %d: maximum number of CSV rows. */
						__( 'The CSV contains more than %d data rows. No records were changed; split the file into smaller uploads.', 'aspire-core' ),
						self::MAX_ROWS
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
			$result['fatal'] = __( 'The CSV contains a header but no content rows.', 'aspire-core' );
			return $result;
		}

		foreach ( $records as $record ) {
			if ( count( $record['row'] ) !== count( $header_indexes ) ) {
				self::add_message( $result, 'errors', $record['number'], __( 'The row must contain exactly the number of fields shown in the CSV header.', 'aspire-core' ) );
				continue;
			}
			$clean_record = self::validate_row( $record['row'], $header_indexes, $config );
			if ( is_wp_error( $clean_record ) ) {
				self::add_message( $result, 'errors', $record['number'], $clean_record->get_error_message() );
				continue;
			}

			if ( $dry_run ) {
				$key = strtolower( trim( $clean_record['title'] ) );
				$existing_id = self::find_existing_post_id( $post_type, $clean_record['title'], $config['match_meta_key'] );
				$already_seen = isset( $preview_seen[ $key ] );
				$created = 0 === $existing_id && ! $already_seen;
				if ( 0 < $existing_id && ! current_user_can( 'edit_post', $existing_id ) ) {
					self::add_message( $result, 'errors', $record['number'], __( 'You are not allowed to update the record matching this name.', 'aspire-core' ) );
					continue;
				}
				if ( ! current_user_can( 'edit_posts' ) ) {
					self::add_message( $result, 'errors', $record['number'], __( 'You are not allowed to create or update this record.', 'aspire-core' ) );
					continue;
				}
				$preview_seen[ $key ] = true;
				++$result[ $created ? 'created' : 'updated' ];
				continue;
			}

			$upsert = self::upsert_record( $post_type, $config, $clean_record );
			if ( is_wp_error( $upsert ) ) {
				self::add_message( $result, 'errors', $record['number'], $upsert->get_error_message() );
				continue;
			}
			++$result[ $upsert['created'] ? 'created' : 'updated' ];

			if ( '' !== $clean_record['image_url'] ) {
				if ( self::queue_content_image( $upsert['post_id'], $clean_record['image_url'] ) ) {
					++$result['images_queued'];
				} else {
					self::add_message( $result, 'warnings', $record['number'], __( 'The record was saved, but its image could not be queued.', 'aspire-core' ) );
				}
			}
		}
		if ( $dry_run ) {
			$result['preview_seen'] = $preview_seen;
		} elseif ( 0 < $result['images_queued'] ) {
			self::schedule_pending_images();
		}
		return $result;
	}

	/** Validate the row values using the same scalar/HTML rules as the editor meta boxes. */
	private static function validate_row( array $row, array $header_indexes, array $config ): array|WP_Error {
		$title_column = $config['title_column'];
		$title_index  = $header_indexes[ $title_column ];
		$title        = sanitize_text_field( trim( (string) $row[ $title_index ] ) );
		if ( '' === $title ) {
			return new WP_Error( 'aspire_content_import_empty_name', __( 'The record name is required.', 'aspire-core' ) );
		}
		if ( 1000 < strlen( $title ) ) {
			return new WP_Error( 'aspire_content_import_name_too_long', __( 'The record name must not exceed 1,000 bytes.', 'aspire-core' ) );
		}

		$meta = array();
		$provided_fields = array();
		foreach ( $config['fields'] as $field => $definition ) {
			$column = $definition['column'];
			$raw    = isset( $header_indexes[ $column ], $row[ $header_indexes[ $column ] ] ) && is_string( $row[ $header_indexes[ $column ] ] )
				? trim( $row[ $header_indexes[ $column ] ] )
				: '';
			$provided_fields[ $field ] = '' !== $raw;
			if ( '' === $raw ) { $meta[ $field ] = ''; continue; }
			$value = self::sanitize_field( $definition, $raw );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$meta[ $field ] = $value;
		}

		$image_url = '';
		if ( '' !== $config['image_column'] && isset( $header_indexes[ $config['image_column'] ] ) ) {
			$image_index = $header_indexes[ $config['image_column'] ];
			$raw_url = isset( $row[ $image_index ] ) && is_string( $row[ $image_index ] ) ? trim( $row[ $image_index ] ) : '';
			$image_url = self::validate_image_url( $raw_url, false );
			if ( is_wp_error( $image_url ) ) {
				return $image_url;
			}
		}

		return array(
			'title'     => $title,
			'meta'      => $meta,
			'provided_fields' => $provided_fields,
			'image_url' => $image_url,
		);
	}

	/** Sanitize one metadata value according to the field's matching admin editor. */
	private static function sanitize_field( array $definition, string $value ): string|int|WP_Error {
		switch ( $definition['type'] ) {
			case 'text':
				$text = sanitize_text_field( $value );
				if ( isset( $definition['max'] ) ) {
					$text = self::limit_text( $text, (int) $definition['max'] );
				}
				return $text;
			case 'textarea':
				return wp_kses_post( $value );
			case 'rating':
				if ( 1 !== preg_match( '/\A[1-5]\z/', trim( $value ) ) ) {
					return new WP_Error( 'aspire_content_import_invalid_rating', __( 'Rating must be a whole number from 1 to 5.', 'aspire-core' ) );
				}
				return (int) $value;
			default:
				return new WP_Error( 'aspire_content_import_unknown_field', __( 'The CSV contains an unsupported content field.', 'aspire-core' ) );
		}
	}

	/** Find an existing record by exact title, then by the configured name metadata if present. */
	private static function find_existing_post_id( string $post_type, string $title, string $match_meta_key ): int {
		$base_query = array(
			'post_type'              => $post_type,
			'post_status'            => 'any',
			'numberposts'            => 1,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'suppress_filters'       => true,
		);
		$matches = get_posts( array_merge( $base_query, array( 'title' => $title ) ) );
		if ( ! empty( $matches ) ) {
			return absint( $matches[0] );
		}
		if ( '' === $match_meta_key ) {
			return 0;
		}

		$matches = get_posts(
			array_merge(
				$base_query,
				array(
					'meta_query' => array(
						array(
							'key'     => $match_meta_key,
						'value'   => $title,
						'compare' => '=',
					),
					),
				)
			)
		);
		return ! empty( $matches ) ? absint( $matches[0] ) : 0;
	}

	/** Create a record or update its title/meta after checking the individual post capability. */
	private static function upsert_record( string $post_type, array $config, array $record ): array|WP_Error {
		$post_id = self::find_existing_post_id( $post_type, $record['title'], $config['match_meta_key'] );
		$created = 0 === $post_id;
		if ( $created && ! current_user_can( 'edit_posts' ) ) {
			return new WP_Error( 'aspire_content_import_create_forbidden', __( 'You are not allowed to create this record.', 'aspire-core' ) );
		}
		if ( ! $created && ! current_user_can( 'edit_post', $post_id ) ) {
			return new WP_Error( 'aspire_content_import_edit_forbidden', __( 'You are not allowed to update the record matching this name.', 'aspire-core' ) );
		}

		$post_data = array(
			'post_type'  => $post_type,
			'post_title' => $record['title'],
		);
		if ( $created ) {
			$post_data['post_status'] = current_user_can( 'publish_posts' ) ? 'publish' : 'draft';
		} else {
			$post_data['ID'] = $post_id;
		}
		$saved_id = $created ? wp_insert_post( $post_data, true ) : wp_update_post( $post_data, true );
		if ( is_wp_error( $saved_id ) || 0 >= (int) $saved_id ) {
			return is_wp_error( $saved_id ) ? $saved_id : new WP_Error( 'aspire_content_import_save_failed', __( 'WordPress could not save this record.', 'aspire-core' ) );
		}
		$post_id = absint( $saved_id );

		foreach ( $config['fields'] as $field => $definition ) {
			if ( empty( $record['provided_fields'][ $field ] ) ) { continue; }
			$value    = $record['meta'][ $field ];
			$meta_key = $definition['meta_key'];
			$updated  = update_post_meta( $post_id, $meta_key, $value );
			$current  = get_post_meta( $post_id, $meta_key, true );
			$matches  = is_scalar( $value ) && is_scalar( $current )
				? (string) $value === (string) $current
				: $value === $current;
			if ( false === $updated && ! $matches ) {
				if ( $created ) {
					wp_delete_post( $post_id, true );
				}
				return new WP_Error( 'aspire_content_import_meta_failed', __( 'WordPress could not save the imported metadata.', 'aspire-core' ) );
			}
		}

		return array(
			'post_id' => $post_id,
			'created' => $created,
		);
	}

	/** Store a validated image URL for bounded background sideloading. */
	private static function queue_content_image( int $post_id, string $image_url ): bool {
		$stored = update_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
		if ( false === $stored && $image_url !== get_post_meta( $post_id, self::IMAGE_QUEUE_META, true ) ) {
			return false;
		}
		delete_post_meta( $post_id, self::IMAGE_ERROR_META );
		return true;
	}

	/** Schedule one queued image worker; each run processes at most one record. */
	public static function schedule_pending_images(): void {
		if ( false !== wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) || 0 === self::get_next_queued_image_post_id() ) {
			return;
		}
		wp_schedule_single_event( time() + self::IMAGE_QUEUE_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
	}

	/** Download and replace one content record's featured image with media_sideload_image(). */
	public function process_next_content_image(): void {
		if ( ! $this->acquire_image_worker_lock() ) {
			if ( false === wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) && 0 < self::get_next_queued_image_post_id() ) {
				wp_schedule_single_event( time() + self::IMAGE_RETRY_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
			}
			return;
		}
		if ( false === wp_next_scheduled( self::IMAGE_QUEUE_CRON_HOOK ) && 0 < self::get_next_queued_image_post_id() ) {
			wp_schedule_single_event( time() + self::IMAGE_WATCHDOG_DELAY, self::IMAGE_QUEUE_CRON_HOOK );
		}

		try {
			$post_id = self::get_next_queued_image_post_id();
			if ( 0 === $post_id ) {
				return;
			}
			$raw_url = get_post_meta( $post_id, self::IMAGE_QUEUE_META, true );
			$image_url = self::validate_image_url( is_string( $raw_url ) ? $raw_url : '', true );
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
				$attachment_id = media_sideload_image( $image_url, $post_id, null, 'id' );
			} catch ( Throwable $exception ) {
				$attachment_id = new WP_Error( 'aspire_content_image_download_failed', __( 'WordPress could not download the image.', 'aspire-core' ) );
			} finally {
				remove_filter( 'http_request_args', array( $this, 'limit_sideload_http_request' ), 10 );
				$this->active_image_import_url = '';
			}

			if ( is_wp_error( $attachment_id ) ) {
				self::record_image_error( $post_id, $attachment_id->get_error_message() );
				delete_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
				return;
			}
			$attachment_id = absint( $attachment_id );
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
				self::record_image_error( $post_id, __( 'WordPress could not set the new Featured Image.', 'aspire-core' ) );
				wp_delete_attachment( $attachment_id, true );
				delete_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
				return;
			}

			delete_post_meta( $post_id, self::IMAGE_ERROR_META );
			delete_post_meta( $post_id, self::IMAGE_QUEUE_META, $image_url );
		} finally {
			$this->release_image_worker_lock();
			wp_clear_scheduled_hook( self::IMAGE_QUEUE_CRON_HOOK );
			self::schedule_pending_images();
		}
	}

	/** Limit only the active sideload URL; do not alter unrelated HTTP requests. */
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

	/** Validate image URLs without fetching them during CSV parsing. */
	private static function validate_image_url( string $value, bool $validate_public_host ): string|WP_Error {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( 2048 < strlen( $value ) ) {
			return new WP_Error( 'aspire_content_import_image_url_too_long', __( 'Image URL must not exceed 2,048 characters.', 'aspire-core' ) );
		}
		$url   = esc_url_raw( $value, array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		$scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host = is_array( $parts ) && isset( $parts['host'] ) ? (string) $parts['host'] : '';
		$credentials = is_array( $parts ) && ( isset( $parts['user'] ) || isset( $parts['pass'] ) );
		$invalid_port = is_array( $parts ) && isset( $parts['port'] ) && ( 1 > (int) $parts['port'] || 65535 < (int) $parts['port'] );
		if ( '' === $url || ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host || $credentials || $invalid_port || ( $validate_public_host && false === wp_http_validate_url( $url ) ) ) {
			return new WP_Error( 'aspire_content_import_invalid_image_url', __( 'Image URL must be a valid public HTTP or HTTPS URL.', 'aspire-core' ) );
		}
		return $url;
	}

	/** Locate one image-capable Aspire content record with a pending image URL. */
	private static function get_next_queued_image_post_id(): int {
		$posts = get_posts(
			array(
				'post_type'              => array( 'aspire_staff', 'aspire_client', 'aspire_review', 'aspire_instrument' ),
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

	/** Acquire a short-lived atomic image-worker lock. */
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
			array( 'token' => $this->worker_lock_token, 'timestamp' => time() ),
			'',
			false
		);
	}

	/** Release only the worker lock created by this process. */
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

	/** Store a plain-text image processing error on the affected record. */
	private static function record_image_error( int $post_id, string $message ): void {
		update_post_meta( $post_id, self::IMAGE_ERROR_META, sanitize_text_field( $message ) );
	}

	/** Validate required headers and allow only explicitly configured optional columns. */
	private static function get_header_indexes( array $headers, array $config ): array|WP_Error {
		$required = array();
		foreach ( $config['headers'] as $header ) {
			$required[] = self::normalize_header( $header );
		}
		$optional = array();
		foreach ( $config['optional_headers'] ?? array() as $header ) {
			$optional[] = self::normalize_header( $header );
		}
		$allowed = array_merge( $required, $optional );
		if ( count( $headers ) < count( $required ) || count( $headers ) > count( $allowed ) ) {
			return new WP_Error( 'aspire_content_import_header_count', sprintf( __( 'CSV headers must include all required columns: %s.', 'aspire-core' ), implode( ', ', $config['headers'] ) ) );
		}
		$indexes = array();
		foreach ( $headers as $index => $header ) {
			if ( ! is_string( $header ) ) {
				return new WP_Error( 'aspire_content_import_header_invalid', __( 'CSV column names must be text.', 'aspire-core' ) );
			}
			if ( 0 === (int) $index ) {
				$header = preg_replace( '/^\xEF\xBB\xBF/', '', $header );
			}
			$normalized = self::normalize_header( (string) $header );
			if ( ! in_array( $normalized, $allowed, true ) ) {
				return new WP_Error( 'aspire_content_import_header_unknown', sprintf( __( 'Unexpected CSV column: %s.', 'aspire-core' ), sanitize_text_field( $header ) ) );
			}
			if ( isset( $indexes[ $normalized ] ) ) {
				return new WP_Error( 'aspire_content_import_header_duplicate', __( 'The CSV contains a duplicate column header.', 'aspire-core' ) );
			}
			$indexes[ $normalized ] = (int) $index;
		}
		$missing = array_diff( $required, array_keys( $indexes ) );
		if ( ! empty( $missing ) ) {
			return new WP_Error( 'aspire_content_import_header_missing', sprintf( __( 'CSV headers must include all required columns: %s.', 'aspire-core' ), implode( ', ', $config['headers'] ) ) );
		}
		return $indexes;
	}

	/** Normalize header spacing/case without changing punctuation such as Sub-heading. */
	private static function normalize_header( string $header ): string {
		return strtolower( trim( (string) preg_replace( '/\s+/', ' ', $header ) ) );
	}

	/** Check whether a parsed CSV record has no data. */
	private static function is_empty_row( array $row ): bool {
		foreach ( $row as $cell ) {
			if ( is_string( $cell ) && '' !== trim( $cell ) ) {
				return false;
			}
		}
		return true;
	}

	/** Return the page's post type, if this slug belongs to a supported importer. */
	private static function get_post_type_for_page( string $page_slug ): ?string {
		foreach ( self::IMPORTERS as $post_type => $config ) {
			if ( $config['page_slug'] === $page_slug ) {
				return $post_type;
			}
		}
		return null;
	}

	/** Store a user-scoped result then return to this CPT's importer page. */
	private function redirect_with_result( string $post_type, array $result ): void {
		$config = self::IMPORTERS[ $post_type ];
		$token  = strtolower( wp_generate_password( 32, false, false ) );
		$key    = self::RESULT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $post_type . '_' . $token;
		set_transient( $key, $result, self::TRANSIENT_TTL );
		$url = add_query_arg(
			array(
				'page'                   => $config['page_slug'],
				self::RESULT_QUERY_ARG   => $token,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/** Retrieve and delete one notice token belonging to the current user/post type. */
	private function consume_result( string $post_type ): ?array {
		if ( ! isset( $_GET[ self::RESULT_QUERY_ARG ] ) || ! is_string( $_GET[ self::RESULT_QUERY_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Token only retrieves a one-time user-scoped notice.
			return null;
		}
		$token = sanitize_key( wp_unslash( $_GET[ self::RESULT_QUERY_ARG ] ) );
		if ( '' === $token ) {
			return null;
		}
		$key    = self::RESULT_TRANSIENT_PREFIX . get_current_user_id() . '_' . $post_type . '_' . $token;
		$result = get_transient( $key );
		delete_transient( $key );
		return is_array( $result ) ? $result : null;
	}

	/** Make a fresh importer result array. */
	private static function empty_result(): array {
		return array(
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

	/** Create a result for a fatal upload/file error. */
	private static function fatal_result( string $message ): array {
		$result = self::empty_result();
		$result['fatal'] = $message;
		return $result;
	}

	/** Append bounded row-level error/warning output. */
	private static function add_message( array &$result, string $type, int $record_number, string $message ): void {
		if ( 'errors' === $type ) {
			++$result['failed'];
		} else {
			++$result['warning_count'];
		}
		if ( self::MAX_DISPLAYED_MESSAGES > count( $result[ $type ] ) ) {
			$result[ $type ][] = sprintf(
				/* translators: 1: CSV record number, 2: message. */
				__( 'CSV record %1$d: %2$s', 'aspire-core' ),
				$record_number,
				sanitize_text_field( $message )
			);
		}
	}

	/** Render bounded, escaped notices after the post/redirect/get flow. */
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
				? sprintf( __( 'Dry-run preview queued: %1$d row(s) in %2$d resumable batch(es). No imported records will be changed.', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) )
				: sprintf( __( 'Content import queued: %1$d row(s) in %2$d resumable batch(es).', 'aspire-core' ), absint( $result['queue_rows_total'] ?? 0 ), absint( $result['queue_batches'] ?? 0 ) );
			printf( '<div class="notice notice-info"><p>%s</p></div>', esc_html( $message ) );
			return;
		}
		$created = isset( $result['created'] ) ? absint( $result['created'] ) : 0;
		$updated = isset( $result['updated'] ) ? absint( $result['updated'] ) : 0;
		$failed  = isset( $result['failed'] ) ? absint( $result['failed'] ) : 0;
		$images  = isset( $result['images_queued'] ) ? absint( $result['images_queued'] ) : 0;
		if ( 0 < $created || 0 < $updated ) {
			printf(
				'<div class="notice notice-success"><p>%s</p></div>',
				esc_html( sprintf( __( 'Import complete. Created: %1$d. Updated: %2$d. Rows with errors: %3$d. Image downloads queued: %4$d.', 'aspire-core' ), $created, $updated, $failed, $images ) )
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

	/** Render a bounded list of escaped row messages. */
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

	/** Truncate sanitized field text without requiring mbstring. */
	private static function limit_text( string $value, int $maximum ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $maximum );
		}
		return wp_html_excerpt( $value, $maximum, '' );
	}
}
