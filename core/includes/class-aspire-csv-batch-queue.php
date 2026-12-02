<?php
declare( strict_types=1 );
/**
 * Private, resumable batch queue for the plugin's admin CSV importers.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Splits validated-size CSV uploads into resumable batches and runs them through WP-Cron. */
final class Aspire_CSV_Batch_Queue {

	public const PROCESS_HOOK = 'aspire_core_process_csv_import_batch';

	private const JOB_OPTION_PREFIX = 'aspire_csv_batch_job_';
	private const JOB_INDEX_OPTION  = 'aspire_csv_batch_job_ids';
	private const LOCK_OPTION_PREFIX = 'aspire_csv_batch_lock_';
	private const BATCH_SIZE = 50;
	private const MAX_ACTIVE_JOBS = 10;
	private const LOCK_TTL = 300;
	private const MAX_BATCH_RETRIES = 3;
	private const JOB_TTL = DAY_IN_SECONDS;
	private const MAX_DISPLAYED_MESSAGES = 20;

	public function __construct() {
		add_action( self::PROCESS_HOOK, array( self::class, 'process_next_batch' ) );
		add_action( 'init', array( self::class, 'schedule_pending_jobs' ), 40 );
	}

	/** Preflight a CSV and persist private 50-row chunks without changing imported records. */
	public static function start( string $type, string $source_path, int $max_rows, string $key_header = '', bool $deduplicate_keys = false, array $context = array() ): array|WP_Error {
		if ( ! is_readable( $source_path ) ) {
			return new WP_Error( 'aspire_csv_batch_unreadable', __( 'The uploaded CSV file cannot be read.', 'aspire-core' ) );
		}

		$index = self::get_job_ids();
		$active_jobs = 0;
		foreach ( $index as $existing_id ) {
			$existing = get_option( self::job_option_name( (string) $existing_id ), false );
			if ( is_array( $existing ) && in_array( $existing['status'] ?? '', array( 'queued', 'processing' ), true ) ) {
				++$active_jobs;
			}
		}
		if ( self::MAX_ACTIVE_JOBS <= $active_jobs ) {
			return new WP_Error( 'aspire_csv_batch_queue_full', __( 'Too many CSV imports are already queued. Wait for one to finish and try again.', 'aspire-core' ) );
		}

		$handle = fopen( $source_path, 'rb' );
		if ( false === $handle ) {
			return new WP_Error( 'aspire_csv_batch_open_failed', __( 'The uploaded CSV file could not be opened.', 'aspire-core' ) );
		}

		$headers = fgetcsv( $handle, 0, ',', '"', '' );
		if ( false === $headers || ! is_array( $headers ) || empty( $headers ) ) {
			fclose( $handle );
			return new WP_Error( 'aspire_csv_batch_missing_header', __( 'The CSV file is empty or has no header row.', 'aspire-core' ) );
		}
		$headers = self::strip_header_bom( $headers );
		$header_indexes = self::get_header_indexes( $headers );
		$key_index = '' !== $key_header && isset( $header_indexes[ self::normalize_header( $key_header ) ] )
			? $header_indexes[ self::normalize_header( $key_header ) ]
			: null;
		if ( $deduplicate_keys && null === $key_index ) {
			fclose( $handle );
			return new WP_Error( 'aspire_csv_batch_key_missing', __( 'The CSV is missing the column needed to check duplicate rows.', 'aspire-core' ) );
		}

		$row_count = 0;
		$key_counts = array();
		while ( false !== ( $row = fgetcsv( $handle, 0, ',', '"', '' ) ) ) {
			if ( ! is_array( $row ) || self::is_empty_row( $row ) ) {
				continue;
			}
			++$row_count;
			if ( $max_rows < $row_count ) {
				fclose( $handle );
				return new WP_Error(
					'aspire_csv_batch_too_many_rows',
					sprintf(
						/* translators: %d: maximum number of CSV data rows. */
						__( 'The CSV contains more than %d data rows. No records were changed; split the file into smaller uploads.', 'aspire-core' ),
						$max_rows
					)
				);
			}
			if ( $deduplicate_keys && isset( $row[ $key_index ] ) && is_string( $row[ $key_index ] ) ) {
				$key = self::normalize_key( $row[ $key_index ] );
				if ( '' !== $key ) {
					$key_counts[ $key ] = isset( $key_counts[ $key ] ) ? $key_counts[ $key ] + 1 : 1;
				}
			}
		}
		fclose( $handle );
		if ( 0 === $row_count ) {
			return new WP_Error( 'aspire_csv_batch_no_rows', __( 'The CSV contains a header but no data rows.', 'aspire-core' ) );
		}

		$private_dir = self::get_private_directory();
		if ( false === $private_dir ) {
			return new WP_Error( 'aspire_csv_batch_temp_dir_failed', __( 'A private temporary directory could not be created for this import.', 'aspire-core' ) );
		}

		$duplicate_keys = array();
		foreach ( $key_counts as $key => $count ) {
			if ( 1 < $count ) {
				$duplicate_keys[ $key ] = true;
			}
		}
		$initial_result = self::empty_result();
		$chunk_paths = array();
		$chunk_row_numbers = array();
		$chunk_handle = false;
		$chunk_rows = 0;
		$record_number = 1;
		$queued_rows = 0;
		$input = fopen( $source_path, 'rb' );
		if ( false === $input ) {
			return new WP_Error( 'aspire_csv_batch_reopen_failed', __( 'The uploaded CSV file could not be reopened for batching.', 'aspire-core' ) );
		}
		$chunk_header = fgetcsv( $input, 0, ',', '"', '' );
		if ( false === $chunk_header || ! is_array( $chunk_header ) ) {
			fclose( $input );
			return new WP_Error( 'aspire_csv_batch_header_failed', __( 'The CSV header could not be read for batching.', 'aspire-core' ) );
		}
		$chunk_header = self::strip_header_bom( $chunk_header );

		try {
			while ( false !== ( $row = fgetcsv( $input, 0, ',', '"', '' ) ) ) {
				++$record_number;
				if ( ! is_array( $row ) || self::is_empty_row( $row ) ) {
					continue;
				}
				if ( $deduplicate_keys && null !== $key_index && isset( $row[ $key_index ] ) && is_string( $row[ $key_index ] ) ) {
					$key = self::normalize_key( $row[ $key_index ] );
					if ( '' !== $key && isset( $duplicate_keys[ $key ] ) ) {
						self::add_message( $initial_result, sprintf( __( 'CSV row %1$d duplicates %2$s; all rows with that value were skipped.', 'aspire-core' ), $record_number, sanitize_text_field( trim( $row[ $key_index ] ) ) ) );
						continue;
					}
				}
				if ( false === $chunk_handle ) {
					$chunk_path = self::create_temp_file( $private_dir );
					if ( false === $chunk_path ) {
						throw new RuntimeException( 'The private CSV batch file could not be created.' );
					}
					$chunk_handle = fopen( $chunk_path, 'wb' );
					if ( false === $chunk_handle ) {
						self::delete_file( $chunk_path );
						throw new RuntimeException( 'The private CSV batch file could not be opened.' );
					}
					$chunk_paths[] = $chunk_path;
					$chunk_row_numbers[] = array();
					if ( false === fputcsv( $chunk_handle, $chunk_header, ',', '"', '' ) ) {
						throw new RuntimeException( 'The CSV batch header could not be written.' );
					}
				}
				if ( false === fputcsv( $chunk_handle, $row, ',', '"', '' ) ) {
					throw new RuntimeException( 'A CSV data row could not be written to its batch.' );
				}
				$chunk_row_numbers[ count( $chunk_paths ) - 1 ][] = $record_number;
				++$chunk_rows;
				++$queued_rows;
				if ( self::BATCH_SIZE <= $chunk_rows ) {
					fclose( $chunk_handle );
					$chunk_handle = false;
					$chunk_rows = 0;
				}
			}
		} catch ( Throwable $exception ) {
			if ( is_resource( $chunk_handle ) ) {
				fclose( $chunk_handle );
			}
			fclose( $input );
			foreach ( $chunk_paths as $chunk_path ) {
				self::delete_file( $chunk_path );
			}
			return new WP_Error( 'aspire_csv_batch_split_failed', __( 'The CSV could not be split into private processing batches.', 'aspire-core' ) );
		}
		if ( is_resource( $chunk_handle ) ) {
			fclose( $chunk_handle );
		}
		fclose( $input );

		$job_id = strtolower( wp_generate_uuid4() );
		$job = array(
			'id'          => $job_id,
			'type'        => sanitize_key( $type ),
			'context'     => $context,
			'user_id'     => absint( get_current_user_id() ),
			'status'      => 'queued',
			'chunks'      => $chunk_paths,
			'row_numbers' => $chunk_row_numbers,
			'next_chunk'  => 0,
			'chunk_attempts' => 0,
			'rows_total'  => $row_count,
			'rows_queued' => $queued_rows,
			'created_at'  => time(),
			'updated_at'  => time(),
			'result'      => $initial_result,
		);
		$option_name = self::job_option_name( $job_id );
		if ( ! add_option( $option_name, $job, '', false ) ) {
			foreach ( $chunk_paths as $chunk_path ) {
				self::delete_file( $chunk_path );
			}
			return new WP_Error( 'aspire_csv_batch_job_save_failed', __( 'The import job could not be saved.', 'aspire-core' ) );
		}

		$index[] = $job_id;
		update_option( self::JOB_INDEX_OPTION, array_values( array_unique( $index ) ), false );
		self::schedule_job( $job_id, 2 );
		return array(
			'job_id'     => $job_id,
			'batches'    => count( $chunk_paths ),
			'rows_total' => $row_count,
		);
	}

	/** Schedule pending jobs again on ordinary requests so missed cron events resume. */
	public static function schedule_pending_jobs(): void {
		$index = self::get_job_ids();
		$remaining = array();
		foreach ( $index as $job_id ) {
			$job = get_option( self::job_option_name( (string) $job_id ), false );
			if ( ! is_array( $job ) ) {
				continue;
			}
			$status = isset( $job['status'] ) && is_string( $job['status'] ) ? $job['status'] : '';
			$created_at = isset( $job['created_at'] ) ? absint( $job['created_at'] ) : time();
			if ( in_array( $status, array( 'completed', 'failed' ), true ) && self::JOB_TTL < time() - $created_at ) {
				self::delete_job_files( $job );
				delete_option( self::job_option_name( (string) $job_id ) );
				delete_option( self::lock_option_name( (string) $job_id ) );
				continue;
			}
			$remaining[] = (string) $job_id;
			if ( in_array( $status, array( 'queued', 'processing' ), true ) && isset( $job['chunks'], $job['next_chunk'] ) && ( empty( $job['chunks'] ) || absint( $job['next_chunk'] ) < count( $job['chunks'] ) ) ) {
				self::schedule_job( (string) $job_id, 2 );
			}
		}
		if ( $remaining !== $index ) {
			update_option( self::JOB_INDEX_OPTION, array_values( array_unique( $remaining ) ), false );
		}
	}

	/** Execute exactly one private chunk, commit progress, and schedule the next chunk. */
	public static function process_next_batch( string $job_id ): void {
		$job_id = sanitize_key( $job_id );
		if ( '' === $job_id || ! self::acquire_lock( $job_id, $lock_token ) ) {
			self::schedule_job( $job_id, 15 );
			return;
		}

		$previous_user_id = get_current_user_id();
		try {
			$job = get_option( self::job_option_name( $job_id ), false );
			if ( ! is_array( $job ) || ! in_array( $job['status'] ?? '', array( 'queued', 'processing' ), true ) ) {
				return;
			}
			$next_chunk = isset( $job['next_chunk'] ) ? absint( $job['next_chunk'] ) : 0;
			if ( ! isset( $job['chunks'][ $next_chunk ] ) ) {
				$job['status'] = 'completed';
				$job['updated_at'] = time();
				update_option( self::job_option_name( $job_id ), $job, false );
				self::delete_job_files( $job );
				return;
			}

			$chunk_path = $job['chunks'][ $next_chunk ];
			if ( ! is_string( $chunk_path ) || ! is_readable( $chunk_path ) ) {
				$job['status'] = 'failed';
				$job['result']['fatal'] = __( 'A queued CSV batch is missing or unreadable; the import could not resume.', 'aspire-core' );
				$job['updated_at'] = time();
				update_option( self::job_option_name( $job_id ), $job, false );
				self::delete_job_files( $job );
				return;
			}

			$job['status'] = 'processing';
			$job['updated_at'] = time();
			update_option( self::job_option_name( $job_id ), $job, false );
			wp_set_current_user( absint( $job['user_id'] ?? 0 ) );
			$row_numbers = isset( $job['row_numbers'][ $next_chunk ] ) && is_array( $job['row_numbers'][ $next_chunk ] ) ? $job['row_numbers'][ $next_chunk ] : array();
			$batch_result = apply_filters( 'aspire_csv_batch_process', null, $job, $chunk_path, $row_numbers );
			wp_set_current_user( $previous_user_id );
			if ( ! is_array( $batch_result ) ) {
				$batch_result = self::empty_result();
				$batch_result['fatal'] = __( 'No CSV importer accepted this queued batch.', 'aspire-core' );
			}

			$job['result'] = self::merge_results( $job['result'] ?? self::empty_result(), $batch_result );
			if ( ! empty( $job['context']['dry_run'] ) && isset( $batch_result['preview_seen'] ) && is_array( $batch_result['preview_seen'] ) ) {
				$job['context']['preview_seen'] = $batch_result['preview_seen'];
			}
			$job['next_chunk'] = $next_chunk + 1;
			$job['chunk_attempts'] = 0;
			$job['updated_at'] = time();
			if ( isset( $batch_result['fatal'] ) && is_string( $batch_result['fatal'] ) && '' !== $batch_result['fatal'] ) {
				$job['status'] = 'failed';
				$job['result']['fatal'] = $batch_result['fatal'];
			} elseif ( $job['next_chunk'] >= count( $job['chunks'] ) ) {
				$job['status'] = 'completed';
			} else {
				$job['status'] = 'queued';
			}
			update_option( self::job_option_name( $job_id ), $job, false );
			if ( in_array( $job['status'], array( 'completed', 'failed' ), true ) ) {
				self::delete_job_files( $job );
			} else {
				self::schedule_job( $job_id, 2 );
			}
		} catch ( Throwable $exception ) {
			$job = get_option( self::job_option_name( $job_id ), false );
			if ( is_array( $job ) ) {
				$attempts = absint( $job['chunk_attempts'] ?? 0 ) + 1;
				$job['chunk_attempts'] = $attempts;
				$job['updated_at'] = time();
				if ( self::MAX_BATCH_RETRIES <= $attempts ) {
					$job['status'] = 'failed';
					$job['result']['fatal'] = __( 'A CSV batch failed repeatedly and the import was stopped. Review the data/server logs and upload again after resolving the issue.', 'aspire-core' );
					update_option( self::job_option_name( $job_id ), $job, false );
					self::delete_job_files( $job );
				} else {
					$job['status'] = 'queued';
					update_option( self::job_option_name( $job_id ), $job, false );
					self::schedule_job( $job_id, 15 );
				}
			}
		} finally {
			wp_set_current_user( $previous_user_id );
			self::release_lock( $job_id, $lock_token );
		}
	}

	/** Whether the current user has any queued or processing jobs of one importer type. */
	public static function has_active_jobs( string $type ): bool {
		foreach ( self::get_job_ids() as $job_id ) {
			$job = get_option( self::job_option_name( (string) $job_id ), false );
			if ( is_array( $job ) && ( $job['type'] ?? '' ) === $type && absint( $job['user_id'] ?? 0 ) === get_current_user_id() && in_array( $job['status'] ?? '', array( 'queued', 'processing' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/** Render recent per-user progress and completion notices for one importer type. */
	public static function render_status( string $type ): void {
		$jobs = array();
		foreach ( self::get_job_ids() as $job_id ) {
			$job = get_option( self::job_option_name( (string) $job_id ), false );
			if ( ! is_array( $job ) || ( $job['type'] ?? '' ) !== $type || absint( $job['user_id'] ?? 0 ) !== get_current_user_id() ) {
				continue;
			}
			$jobs[] = $job;
		}
		usort(
			$jobs,
			static function ( array $left, array $right ): int {
				return absint( $right['created_at'] ?? 0 ) <=> absint( $left['created_at'] ?? 0 );
			}
		);
		foreach ( array_slice( $jobs, 0, 3 ) as $job ) {
			$result = isset( $job['result'] ) && is_array( $job['result'] ) ? $job['result'] : self::empty_result();
			$status = isset( $job['status'] ) && is_string( $job['status'] ) ? $job['status'] : 'queued';
			$total_batches = isset( $job['chunks'] ) && is_array( $job['chunks'] ) ? count( $job['chunks'] ) : 0;
			$completed_batches = isset( $job['next_chunk'] ) ? absint( $job['next_chunk'] ) : 0;
			$updated = absint( $result['updated'] ?? 0 );
			$created = absint( $result['created'] ?? 0 );
			$failed = absint( $result['failed'] ?? 0 );
			$fatal = isset( $result['fatal'] ) && is_string( $result['fatal'] ) ? $result['fatal'] : '';
			$class = 'failed' === $status || '' !== $fatal ? 'notice-error' : ( 'completed' === $status ? ( 0 === $failed ? 'notice-success' : 'notice-warning' ) : 'notice-info' );
			$is_dry_run = ! empty( $job['context']['dry_run'] );
			if ( in_array( $status, array( 'queued', 'processing' ), true ) ) {
				if ( 'rate_list' === $type ) {
					$message = $is_dry_run
						? sprintf( __( 'CSV dry-run preview in progress: batch %1$d of %2$d. No imported records will be changed. Progress updates automatically while this page is open.', 'aspire-core' ), min( $completed_batches + 1, max( 1, $total_batches ) ), $total_batches )
						: sprintf( __( 'CSV import in progress: batch %1$d of %2$d. Progress updates automatically while this page is open.', 'aspire-core' ), min( $completed_batches + 1, max( 1, $total_batches ) ), $total_batches );
				} else {
					$message = $is_dry_run
						? sprintf( __( 'CSV dry-run preview in progress: batch %1$d of %2$d. No imported records will be changed. Refresh this page to check progress.', 'aspire-core' ), min( $completed_batches + 1, max( 1, $total_batches ) ), $total_batches )
						: sprintf( __( 'CSV import in progress: batch %1$d of %2$d. Refresh this page to check progress.', 'aspire-core' ), min( $completed_batches + 1, max( 1, $total_batches ) ), $total_batches );
				}
			} elseif ( '' !== $fatal ) {
				$message = $fatal;
			} elseif ( $is_dry_run ) {
				$message = sprintf( __( 'CSV dry run complete: %1$d new record(s), %2$d existing record(s) to update, %3$d row(s) with errors. No imported records were changed.', 'aspire-core' ), $created, $updated, $failed );
			} else {
				$message = sprintf( __( 'CSV import completed: %1$d created, %2$d updated, %3$d row(s) with errors.', 'aspire-core' ), $created, $updated, $failed );
			}
			printf( '<div class="notice %1$s"><p>%2$s</p>', esc_attr( $class ), esc_html( $message ) );
			if ( ! empty( $result['errors'] ) && is_array( $result['errors'] ) ) {
				echo '<ul>';
				foreach ( array_slice( $result['errors'], 0, self::MAX_DISPLAYED_MESSAGES ) as $error ) {
					if ( is_string( $error ) ) {
						printf( '<li>%s</li>', esc_html( $error ) );
					}
				}
				echo '</ul>';
			}
			echo '</div>';
		}
	}

	/** Remove all active batch jobs and their private temporary files during uninstall. */
	public static function cleanup_all(): void {
		foreach ( self::get_job_ids() as $job_id ) {
			$job = get_option( self::job_option_name( (string) $job_id ), false );
			if ( is_array( $job ) ) {
				self::delete_job_files( $job );
			}
			delete_option( self::job_option_name( (string) $job_id ) );
			delete_option( self::lock_option_name( (string) $job_id ) );
		}
		delete_option( self::JOB_INDEX_OPTION );
		wp_clear_scheduled_hook( self::PROCESS_HOOK );
	}

	/** Build a fresh cumulative result. */
	private static function empty_result(): array {
		return array(
			'created'       => 0,
			'updated'       => 0,
			'imported'      => 0,
			'failed'        => 0,
			'images_queued' => 0,
			'warning_count' => 0,
			'errors'        => array(),
			'warnings'      => array(),
			'fatal'         => '',
		);
	}

	/** Combine counters and bounded messages from one importer batch. */
	private static function merge_results( array $cumulative, array $batch ): array {
		foreach ( array( 'created', 'updated', 'imported', 'failed', 'images_queued', 'warning_count' ) as $key ) {
			$cumulative[ $key ] = absint( $cumulative[ $key ] ?? 0 ) + absint( $batch[ $key ] ?? 0 );
		}
		foreach ( array( 'errors', 'warnings' ) as $key ) {
			if ( ! isset( $cumulative[ $key ] ) || ! is_array( $cumulative[ $key ] ) ) {
				$cumulative[ $key ] = array();
			}
			if ( isset( $batch[ $key ] ) && is_array( $batch[ $key ] ) ) {
				foreach ( $batch[ $key ] as $message ) {
					if ( is_string( $message ) && self::MAX_DISPLAYED_MESSAGES > count( $cumulative[ $key ] ) ) {
						$cumulative[ $key ][] = $message;
					}
				}
			}
		}
		return $cumulative;
	}

	/** Add one bounded initial error for globally duplicated keys. */
	private static function add_message( array &$result, string $message ): void {
		++$result['failed'];
		if ( self::MAX_DISPLAYED_MESSAGES > count( $result['errors'] ) ) {
			$result['errors'][] = sanitize_text_field( $message );
		}
	}

	/** Strip a leading UTF-8 BOM from the first parsed header. */
	private static function strip_header_bom( array $headers ): array {
		if ( isset( $headers[0] ) && is_string( $headers[0] ) ) {
			$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $headers[0] );
		}
		return $headers;
	}

	/** Normalize header names in the same way as the importers. */
	private static function get_header_indexes( array $headers ): array {
		$indexes = array();
		foreach ( $headers as $index => $header ) {
			if ( is_string( $header ) ) {
				$indexes[ self::normalize_header( $header ) ] = (int) $index;
			}
		}
		return $indexes;
	}

	private static function normalize_header( string $header ): string {
		return strtolower( trim( (string) preg_replace( '/\s+/', ' ', $header ) ) );
	}

	private static function normalize_key( string $key ): string {
		return strtolower( sanitize_text_field( trim( $key ) ) );
	}

	private static function is_empty_row( array $row ): bool {
		foreach ( $row as $cell ) {
			if ( is_string( $cell ) && '' !== trim( $cell ) ) {
				return false;
			}
		}
		return true;
	}

	private static function get_private_directory(): string|false {
		$base = function_exists( 'sys_get_temp_dir' ) ? sys_get_temp_dir() : ABSPATH;
		if ( ! is_string( $base ) || '' === $base ) {
			return false;
		}
		$real_base = realpath( $base );
		if ( ! is_string( $real_base ) ) {
			return false;
		}
		$directory = rtrim( $real_base, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'aspire-core-imports-' . substr( md5( ABSPATH ), 0, 12 );
		$real_site_root = realpath( ABSPATH );
		if ( is_string( $real_site_root ) ) {
			$site_root_prefix = rtrim( $real_site_root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			$directory_prefix = rtrim( $directory, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			$is_inside_site_root = DIRECTORY_SEPARATOR === '\\'
				? 0 === strncasecmp( $directory_prefix, $site_root_prefix, strlen( $site_root_prefix ) )
				: 0 === strpos( $directory_prefix, $site_root_prefix );
			if ( $is_inside_site_root ) {
				return false;
			}
		}
		if ( is_link( $directory ) || ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) || is_link( $directory ) ) {
			return false;
		}
		$real_directory = realpath( $directory );
		if ( ! is_string( $real_directory ) || 0 !== strpos( $real_directory, rtrim( $real_base, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR ) ) {
			return false;
		}
		if ( is_string( $real_site_root ) ) {
			$directory_prefix = rtrim( $real_directory, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			$is_inside_site_root = DIRECTORY_SEPARATOR === '\\'
				? 0 === strncasecmp( $directory_prefix, $site_root_prefix, strlen( $site_root_prefix ) )
				: 0 === strpos( $directory_prefix, $site_root_prefix );
			if ( $is_inside_site_root ) {
				return false;
			}
		}
		if ( ! is_writable( $real_directory ) ) {
			return false;
		}
		if ( DIRECTORY_SEPARATOR !== '\\' ) {
			@chmod( $real_directory, 0700 );
			$permissions = fileperms( $real_directory );
			if ( false === $permissions || 0700 !== ( $permissions & 0777 ) ) {
				return false;
			}
		}
		return $real_directory;
	}

	private static function create_temp_file( string $directory ): string|false {
		$path = tempnam( $directory, 'aspire-batch-' );
		if ( ! is_string( $path ) ) {
			return false;
		}
		$real_directory = realpath( $directory );
		$real_path = realpath( $path );
		if ( ! is_string( $real_directory ) || ! is_string( $real_path ) || 0 !== strpos( $real_path, $real_directory . DIRECTORY_SEPARATOR ) ) {
			wp_delete_file( $path );
			return false;
		}
		if ( DIRECTORY_SEPARATOR !== '\\' ) {
			@chmod( $real_path, 0600 );
			$permissions = fileperms( $real_path );
			if ( false === $permissions || 0600 !== ( $permissions & 0777 ) ) {
				wp_delete_file( $real_path );
				return false;
			}
		}
		return $real_path;
	}

	private static function schedule_job( string $job_id, int $delay ): void {
		if ( '' === $job_id || false !== wp_next_scheduled( self::PROCESS_HOOK, array( $job_id ) ) ) {
			return;
		}
		wp_schedule_single_event( time() + max( 1, $delay ), self::PROCESS_HOOK, array( $job_id ) );
	}

	private static function acquire_lock( string $job_id, ?string &$token ): bool {
		$lock_name = self::lock_option_name( $job_id );
		$existing = get_option( $lock_name, false );
		$timestamp = is_array( $existing ) && isset( $existing['timestamp'] ) ? absint( $existing['timestamp'] ) : 0;
		if ( false !== $existing && 0 < $timestamp && self::LOCK_TTL >= time() - $timestamp ) {
			return false;
		}
		if ( false !== $existing ) {
			delete_option( $lock_name );
		}
		$token = wp_generate_uuid4();
		return add_option( $lock_name, array( 'token' => $token, 'timestamp' => time() ), '', false );
	}

	private static function release_lock( string $job_id, ?string $token ): void {
		if ( null === $token ) {
			return;
		}
		$lock_name = self::lock_option_name( $job_id );
		$existing = get_option( $lock_name, false );
		if ( is_array( $existing ) && isset( $existing['token'] ) && is_string( $existing['token'] ) && hash_equals( $token, $existing['token'] ) ) {
			delete_option( $lock_name );
		}
	}

	private static function delete_job_files( array $job ): void {
		if ( empty( $job['chunks'] ) || ! is_array( $job['chunks'] ) ) {
			return;
		}
		foreach ( $job['chunks'] as $path ) {
			if ( is_string( $path ) ) {
				self::delete_file( $path );
			}
		}
	}

	private static function delete_file( string $path ): void {
		$private_dir = self::get_private_directory();
		$real_dir = is_string( $private_dir ) ? realpath( $private_dir ) : false;
		$real_path = realpath( $path );
		if ( is_string( $real_dir ) && is_string( $real_path ) && 0 === strpos( $real_path, $real_dir . DIRECTORY_SEPARATOR ) && is_file( $real_path ) ) {
			wp_delete_file( $real_path );
		}
	}

	private static function job_option_name( string $job_id ): string {
		return self::JOB_OPTION_PREFIX . sanitize_key( $job_id );
	}

	private static function lock_option_name( string $job_id ): string {
		return self::LOCK_OPTION_PREFIX . sanitize_key( $job_id );
	}

	private static function get_job_ids(): array {
		$ids = get_option( self::JOB_INDEX_OPTION, array() );
		return is_array( $ids ) ? array_values( array_filter( $ids, 'is_string' ) ) : array();
	}
}
