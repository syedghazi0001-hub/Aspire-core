<?php
declare( strict_types=1 );
/**
 * AJAX search for Aspire content administration lists, plus native search support.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Search Aspire CPT titles, content, and Aspire-owned metadata without page reloads. */
final class Aspire_Admin_List_Search {

	/** Search only the fields owned by Aspire Core on each listed post type. */
	private const META_KEYS_BY_POST_TYPE = array(
		'aspire_branch' => array(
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
		),
		'aspire_staff' => array(
			'_aspire_staff_designation',
			'_aspire_staff_specialization',
			'_aspire_staff_description',
		),
		'aspire_instrument' => array(
			'_aspire_instrument_highlighted_name',
			'_aspire_instrument_subheading',
			'_aspire_instrument_description',
		),
		'aspire_license' => array(
			'_aspire_license_status',
			'_aspire_license_description',
			'_aspire_license_variables',
		),
		'aspire_client' => array(
			'_aspire_client_name',
		),
		'aspire_review' => array(
			'_aspire_review_reviewer_name',
			'_aspire_review_text',
			'_aspire_review_rating',
		),
	);

	private const AJAX_ACTION = 'aspire_admin_list_search';
	private const NONCE_ACTION = 'aspire_admin_list_search_ajax';
	private const RESULTS_PER_PAGE = 25;

	public function __construct() {
		add_filter( 'posts_search', array( $this, 'extend_admin_list_search' ), 20, 2 );
		add_filter( 'posts_search', array( $this, 'filter_ajax_search_query' ), 25, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_ajax_search_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_ajax_search_panel' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_search_posts' ) );
	}

	/** Load the scoped Vanilla JS/CSS only on one of the six Aspire CPT list screens. */
	public function enqueue_ajax_search_assets( string $hook_suffix ): void {
		if ( 'edit.php' !== $hook_suffix || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$post_type = is_object( $screen ) && isset( $screen->post_type ) && is_string( $screen->post_type ) ? $screen->post_type : '';
		if ( ! isset( self::META_KEYS_BY_POST_TYPE[ $post_type ] ) ) {
			return;
		}
		$handle = 'aspire-admin-list-search-ajax';
		wp_enqueue_style(
			$handle,
			ASPIRE_CORE_URL . 'assets/admin/aspire-cpt-ajax-search.css',
			array(),
			ASPIRE_CORE_VERSION
		);
		wp_enqueue_script(
			$handle,
			ASPIRE_CORE_URL . 'assets/admin/aspire-cpt-ajax-search.js',
			array(),
			ASPIRE_CORE_VERSION,
			true
		);
		wp_localize_script(
			$handle,
			'AspireCptAjaxSearch',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( self::NONCE_ACTION ),
				'action'   => self::AJAX_ACTION,
				'postType' => $post_type,
				'strings'  => array(
					'loading'       => __( 'Searching Aspire content…', 'aspire-core' ),
					'empty'         => __( 'No matching content was found.', 'aspire-core' ),
					'enterSearch'   => __( 'Enter a search term to find matching Aspire content.', 'aspire-core' ),
					'requestFailed' => __( 'The search could not be completed. Please try again.', 'aspire-core' ),
				),
			)
		);
	}

	/** Insert the AJAX search interface above the standard list table. */
	public function render_ajax_search_panel(): void {
		$post_type = self::get_current_list_post_type();
		if ( '' === $post_type || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div id="aspire-admin-ajax-search" class="aspire-admin-ajax-search" data-post-type="<?php echo esc_attr( $post_type ); ?>">
			<p>
				<label for="aspire-admin-ajax-search-input"><strong><?php esc_html_e( 'Search Aspire content', 'aspire-core' ); ?></strong></label>
				<input type="search" id="aspire-admin-ajax-search-input" class="regular-text" maxlength="200" autocomplete="off" placeholder="<?php esc_attr_e( 'Title, content, or Aspire fields…', 'aspire-core' ); ?>" />
			</p>
			<p class="description"><?php esc_html_e( 'Searches titles, content, and relevant Aspire metadata without reloading this page.', 'aspire-core' ); ?></p>
			<div id="aspire-admin-ajax-search-status" role="status" aria-live="polite"></div>
			<div id="aspire-admin-ajax-search-results"></div>
			<div id="aspire-admin-ajax-search-pagination"></div>
		</div>
		<?php
	}

	/** Validate the AJAX nonce and administrator capability, then return search results. */
	public function ajax_search_posts(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The security token is invalid or expired. Refresh the page and try again.', 'aspire-core' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to search this Aspire content.', 'aspire-core' ) ), 403 );
		}
		$post_type = isset( $_POST['post_type'] ) && is_string( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		if ( ! isset( self::META_KEYS_BY_POST_TYPE[ $post_type ] ) || ! post_type_exists( $post_type ) ) {
			wp_send_json_error( array( 'message' => __( 'This content type is not supported by Aspire search.', 'aspire-core' ) ), 400 );
		}
		$search = isset( $_POST['search'] ) && is_string( $_POST['search'] ) ? sanitize_text_field( trim( wp_unslash( $_POST['search'] ) ) ) : '';
		if ( 200 < strlen( $search ) || 200 < self::text_length( $search ) ) {
			wp_send_json_error( array( 'message' => __( 'Search terms may not exceed 200 characters.', 'aspire-core' ) ), 400 );
		}
		$page = 1;
		if ( isset( $_POST['page'] ) ) {
			if ( ! is_string( $_POST['page'] ) || 1 !== preg_match( '/\\A[1-9][0-9]*\\z/', wp_unslash( $_POST['page'] ) ) ) {
				wp_send_json_error( array( 'message' => __( 'The selected search-results page is invalid.', 'aspire-core' ) ), 400 );
			}
			$page = min( 1000000, absint( wp_unslash( $_POST['page'] ) ) );
		}
		if ( '' === $search ) {
			wp_send_json_success( array( 'html' => '', 'pagination' => '', 'count' => 0, 'page' => 1, 'message' => __( 'Enter a search term to find matching Aspire content.', 'aspire-core' ) ) );
		}

		$args = array(
			'post_type'              => $post_type,
			'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ),
			'posts_per_page'         => self::RESULTS_PER_PAGE,
			'paged'                  => $page,
			'orderby'                => array( 'date' => 'DESC', 'ID' => 'DESC' ),
			'ignore_sticky_posts'    => true,
			'no_found_rows'          => false,
			'aspire_admin_ajax_search' => $search,
		);
		$query = new WP_Query( $args );
		ob_start();
		$this->render_ajax_result_rows( $query->posts, $post_type, $search );
		$html = (string) ob_get_clean();
		$max_pages = max( 1, (int) $query->max_num_pages );
		ob_start();
		$this->render_ajax_pagination( $page, $max_pages );
		$pagination = (string) ob_get_clean();
		wp_send_json_success(
			array(
				'html'       => $html,
				'pagination' => $pagination,
				'count'      => max( 0, (int) $query->found_posts ),
				'page'       => $page,
				'max_pages'  => $max_pages,
				'message'    => 0 < (int) $query->found_posts
					? sprintf( __( '%1$d result(s) found. Showing page %2$d of %3$d.', 'aspire-core' ), (int) $query->found_posts, $page, $max_pages )
					: __( 'No matching content was found.', 'aspire-core' ),
			)
		);
	}

	/** Build an OR search across title, content, and this CPT's Aspire metadata. */
	public function filter_ajax_search_query( string $search_sql, WP_Query $query ): string {
		$search = $query->get( 'aspire_admin_ajax_search' );
		$post_types = $query->get( 'post_type' );
		if ( ! is_string( $search ) || '' === trim( $search ) || ! is_string( $post_types ) || ! isset( self::META_KEYS_BY_POST_TYPE[ $post_types ] ) ) {
			return $search_sql;
		}
		global $wpdb;
		$terms = preg_split( '/\\s+/u', trim( $search ) );
		$terms = is_array( $terms ) ? array_values( array_filter( $terms, 'is_string' ) ) : array();
		if ( empty( $terms ) ) {
			return $search_sql;
		}
		$keys = self::META_KEYS_BY_POST_TYPE[ $post_types ];
		$key_placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
		$clauses = array();
		foreach ( $terms as $term ) {
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			$sql = $wpdb->prepare(
				"( {$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_content LIKE %s OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS aspire_admin_ajax_meta WHERE aspire_admin_ajax_meta.post_id = {$wpdb->posts}.ID AND aspire_admin_ajax_meta.meta_key IN ( {$key_placeholders} ) AND aspire_admin_ajax_meta.meta_value LIKE %s ) )",
				array_merge( array( $like, $like ), $keys, array( $like ) )
			);
			if ( is_string( $sql ) && '' !== $sql ) {
				$clauses[] = $sql;
			}
		}
		return empty( $clauses ) ? $search_sql : ' AND (' . implode( ' AND ', $clauses ) . ')';
	}

	/**
	 * Keep the native edit.php search useful for the same six CPTs when JavaScript is unavailable.
	 *
	 * @param string   $search Search SQL generated by WordPress.
	 * @param WP_Query $query  Current post query.
	 * @return string
	 */
	public function extend_admin_list_search( string $search, WP_Query $query ): string {
		global $pagenow, $wpdb;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! $query->is_main_query() ) {
			return $search;
		}
		$post_types = $query->get( 'post_type' );
		$post_types = is_array( $post_types ) ? $post_types : array( $post_types );
		$searchable_types = array_values( array_intersect( array_keys( self::META_KEYS_BY_POST_TYPE ), $post_types ) );
		if ( empty( $searchable_types ) ) {
			return $search;
		}
		$raw_search = $query->get( 's' );
		if ( ! is_string( $raw_search ) || '' === trim( $raw_search ) || 1 === preg_match( '/(?:^|\\s)-\\S/u', trim( $raw_search ) ) ) {
			return $search;
		}
		$terms = $query->get( 'search_terms' );
		if ( ! is_array( $terms ) || empty( $terms ) ) {
			$terms = preg_split( '/\\s+/u', trim( $raw_search ) );
		}
		$terms = is_array( $terms ) ? array_values( array_filter( $terms, 'is_string' ) ) : array();
		if ( empty( $terms ) ) {
			return $search;
		}
		$meta_keys = array();
		foreach ( $searchable_types as $post_type ) {
			$meta_keys = array_merge( $meta_keys, self::META_KEYS_BY_POST_TYPE[ $post_type ] );
		}
		$meta_keys = array_values( array_unique( $meta_keys ) );
		if ( empty( $meta_keys ) ) {
			return $search;
		}
		$key_placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$meta_terms = array();
		foreach ( $terms as $term ) {
			$term = trim( $term );
			if ( '' === $term ) {
				continue;
			}
			$like = '%' . $wpdb->esc_like( $term ) . '%';
			$meta_terms[] = $wpdb->prepare(
				"EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS aspire_admin_list_search_meta WHERE aspire_admin_list_search_meta.post_id = {$wpdb->posts}.ID AND aspire_admin_list_search_meta.meta_key IN ( {$key_placeholders} ) AND aspire_admin_list_search_meta.meta_value LIKE %s )",
				array_merge( $meta_keys, array( $like ) )
			);
		}
		$meta_terms = array_values( array_filter( $meta_terms, 'is_string' ) );
		if ( empty( $meta_terms ) ) {
			return $search;
		}
		$native_search = preg_replace( '/^\\s*AND\\s*/i', '', $search, 1 );
		if ( ! is_string( $native_search ) || '' === trim( $native_search ) ) {
			return $search;
		}
		return ' AND ((' . $native_search . ') OR (' . implode( ' AND ', $meta_terms ) . '))';
	}

	/** Render one custom AJAX result table using escaped title, status, date, and matching fields. */
	private function render_ajax_result_rows( array $posts, string $post_type, string $search ): void {
		if ( empty( $posts ) ) {
			echo '<p class="aspire-admin-search-empty">' . esc_html__( 'No matching content was found.', 'aspire-core' ) . '</p>';
			return;
		}
		?>
		<table class="widefat fixed striped aspire-admin-ajax-results-table">
			<thead><tr>
				<th scope="col"><?php esc_html_e( 'Title', 'aspire-core' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'aspire-core' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Date', 'aspire-core' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Matching Aspire Fields', 'aspire-core' ); ?></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $posts as $post ) : ?>
				<?php if ( ! ( $post instanceof WP_Post ) ) : ?>
					<?php continue; ?>
				<?php endif; ?>
				<?php
				$post_id = absint( $post->ID );
				$status_object = get_post_status_object( $post->post_status );
				$status_label = is_object( $status_object ) && isset( $status_object->label ) ? (string) $status_object->label : (string) $post->post_status;
				$edit_link = current_user_can( 'edit_post', $post_id ) ? get_edit_post_link( $post_id, 'raw' ) : '';
				$matching_fields = self::get_matching_meta_values( $post_id, $post_type, $search );
				?>
				<tr>
					<td>
						<strong>
						<?php if ( is_string( $edit_link ) && '' !== $edit_link ) : ?>
							<a href="<?php echo esc_url( $edit_link ); ?>"><?php echo esc_html( get_the_title( $post_id ) ?: __( '(no title)', 'aspire-core' ) ); ?></a>
						<?php else : ?>
							<?php echo esc_html( get_the_title( $post_id ) ?: __( '(no title)', 'aspire-core' ) ); ?>
						<?php endif; ?>
						</strong>
					</td>
					<td><?php echo esc_html( $status_label ); ?></td>
					<td><?php echo esc_html( get_the_date( '', $post ) ); ?></td>
					<td><?php echo $matching_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped field labels and values are assembled in get_matching_meta_values(). ?></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** Build escaped snippets only from metadata values that matched the search. */
	private static function get_matching_meta_values( int $post_id, string $post_type, string $search ): string {
		if ( ! isset( self::META_KEYS_BY_POST_TYPE[ $post_type ] ) ) {
			return '—';
		}
		$terms = preg_split( '/\\s+/u', trim( $search ) );
		$terms = is_array( $terms ) ? array_values( array_filter( $terms, 'is_string' ) ) : array();
		$matches = array();
		foreach ( self::META_KEYS_BY_POST_TYPE[ $post_type ] as $key ) {
			$value = get_post_meta( $post_id, $key, true );
			if ( ! is_scalar( $value ) ) {
				continue;
			}
			$value = trim( (string) $value );
			if ( '' === $value ) {
				continue;
			}
			foreach ( $terms as $term ) {
				if ( '' !== $term && false !== stripos( $value, $term ) ) {
					$label = ucwords( str_replace( '_', ' ', preg_replace( '/^_?aspire_/', '', $key ) ) );
					$matches[] = '<strong>' . esc_html( $label ) . ':</strong> ' . esc_html( self::truncate_text( $value, 240 ) );
					break;
				}
			}
			if ( 3 <= count( $matches ) ) {
				break;
			}
		}
		return empty( $matches ) ? '—' : implode( '<br />', $matches );
	}

	/** Render compact page controls, consumed by the page's no-reload controller. */
	private function render_ajax_pagination( int $page, int $max_pages ): void {
		if ( 1 >= $max_pages ) {
			return;
		}
		echo '<nav class="aspire-admin-ajax-pagination" aria-label="' . esc_attr__( 'Search results pages', 'aspire-core' ) . '"><button type="button" class="button" data-page="' . esc_attr( (string) max( 1, $page - 1 ) ) . '"' . ( 1 >= $page ? ' disabled' : '' ) . '>' . esc_html__( 'Previous', 'aspire-core' ) . '</button> ';
		echo '<span>' . sprintf( esc_html__( 'Page %1$d of %2$d', 'aspire-core' ), $page, $max_pages ) . '</span> ';
		echo '<button type="button" class="button" data-page="' . esc_attr( (string) min( $max_pages, $page + 1 ) ) . '"' . ( $page >= $max_pages ? ' disabled' : '' ) . '>' . esc_html__( 'Next', 'aspire-core' ) . '</button></nav>';
	}

	/** Resolve the selected CPT only on its own edit.php list page. */
	private static function get_current_list_post_type(): string {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! isset( $_GET['post_type'] ) || ! is_string( $_GET['post_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen routing only.
			return '';
		}
		$post_type = sanitize_key( wp_unslash( $_GET['post_type'] ) );
		return isset( self::META_KEYS_BY_POST_TYPE[ $post_type ] ) ? $post_type : '';
	}

	/** Count Unicode characters when available. */
	private static function text_length( string $value ): int {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/** Truncate a matched metadata snippet while preserving UTF-8 when possible. */
	private static function truncate_text( string $value, int $limit ): string {
		if ( self::text_length( $value ) <= $limit ) {
			return $value;
		}
		$truncated = function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $limit, 'UTF-8' ) : substr( $value, 0, $limit );
		return $truncated . '…';
	}
}
