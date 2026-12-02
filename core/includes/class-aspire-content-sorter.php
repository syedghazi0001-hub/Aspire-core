<?php
declare( strict_types=1 );
/**
 * Drag-and-drop ordering for Aspire's CSV-managed content records.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Stores the order of Staff, Clients, Reviews, and Instruments in menu_order. */
final class Aspire_Content_Sorter {

	public const PAGE_SLUG      = 'aspire-content-order';
	public const AJAX_ACTION    = 'aspire_core_save_content_order';
	public const NONCE_ACTION   = 'aspire_core_save_content_order';

	public const POST_TYPES = array(
		'aspire_staff'      => 'Staff & Doctors',
		'aspire_client'     => 'Happy Clients',
		'aspire_review'     => 'Reviews',
		'aspire_instrument' => 'Instruments',
	);

	private const MAX_RECORDS = 5000;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_save_order' ) );
		add_action( 'pre_get_posts', array( $this, 'apply_frontend_order' ), 20 );
	}

	/** Add the reorder screen under the Aspire Core admin menu. */
	public function register_admin_page(): void {
		add_submenu_page(
			Aspire_Admin_Menu::MENU_SLUG,
			__( 'Reorder Aspire Content', 'aspire-core' ),
			__( 'Reorder Content', 'aspire-core' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_admin_page' )
		);
	}

	/** Enqueue the no-dependency native drag/drop order saver on its admin page. */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! current_user_can( 'manage_options' ) || false === strpos( $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}
		wp_enqueue_script(
			'aspire-content-sort',
			ASPIRE_CORE_URL . 'assets/admin/aspire-content-sort.js',
			array(),
			ASPIRE_CORE_VERSION,
			true
		);
		wp_localize_script(
			'aspire-content-sort',
			'AspireContentSortConfig',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX_ACTION,
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'i18n'    => array(
					'saving'  => __( 'Saving order…', 'aspire-core' ),
					'saved'   => __( 'Order saved.', 'aspire-core' ),
					'failed'  => __( 'Order could not be saved. Reload the page and try again.', 'aspire-core' ),
					'changed' => __( 'Order changed. Save to apply it.', 'aspire-core' ),
				)
			)
		);
	}

	/** Render a drag-and-drop list for one selected content type. */
	public function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to reorder Aspire content.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}
		$post_type = self::get_requested_post_type();
		$post_ids = self::get_sortable_ids( $post_type );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Reorder Aspire Content', 'aspire-core' ); ?></h1>
			<p><?php esc_html_e( 'Drag records into the desired order and save. The order is stored in menu_order; front-end WordPress queries containing these four Aspire content types use menu_order ascending.', 'aspire-core' ); ?></p>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::PAGE_SLUG ); ?>" />
				<label for="aspire-sort-post-type"><?php esc_html_e( 'Content type', 'aspire-core' ); ?></label>
				<select id="aspire-sort-post-type" name="post_type">
					<?php foreach ( self::POST_TYPES as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $post_type, $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php submit_button( __( 'Load Records', 'aspire-core' ), 'secondary', '', false ); ?>
			</form>
			<?php if ( self::MAX_RECORDS < count( $post_ids ) ) : ?>
				<div class="notice notice-error"><p><?php printf( esc_html__( 'More than %1$d records were found for this content type. The drag-and-drop screen is limited to %1$d records and will not load or save a partial list; a paginated sorting workflow is required for larger sets.', 'aspire-core' ), self::MAX_RECORDS ); ?></p></div>
			<?php elseif ( empty( $post_ids ) ) : ?>
				<p><?php esc_html_e( 'No editable records were found for this content type.', 'aspire-core' ); ?></p>
			<?php else : ?>
				<ol id="aspire-content-sort-list" data-post-type="<?php echo esc_attr( $post_type ); ?>" style="max-width: 900px; margin-top: 16px;">
					<?php foreach ( $post_ids as $post_id ) : ?>
						<?php
						$post = get_post( $post_id );
						if ( ! $post instanceof WP_Post ) {
							continue;
						}
						?>
						<li class="aspire-content-sort-item" data-post-id="<?php echo esc_attr( (string) $post_id ); ?>" style="display: flex; align-items: center; gap: 10px; margin: 0; padding: 10px 12px; border: 1px solid #c3c4c7; background: #fff; cursor: move;">
							<button type="button" class="button-link aspire-content-sort-handle" draggable="true" aria-label="<?php echo esc_attr( sprintf( __( 'Drag to reorder %s', 'aspire-core' ), get_the_title( $post_id ) ) ); ?>" style="cursor: move;"><span class="dashicons dashicons-move" aria-hidden="true"></span></button>
							<strong><?php echo esc_html( get_the_title( $post_id ) ); ?></strong>
							<span class="description"><?php echo esc_html( $post->post_status ); ?></span>
						</li>
					<?php endforeach; ?>
				</ol>
				<p>
					<button type="button" id="aspire-content-sort-save" class="button button-primary"><?php esc_html_e( 'Save Order', 'aspire-core' ); ?></button>
					<span id="aspire-content-sort-status" role="status" aria-live="polite" style="margin-left: 8px;"></span>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Validate and persist a complete, permission-checked list of ordered post IDs. */
	public function ajax_save_order(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to reorder Aspire content.', 'aspire-core' ) ), 403 );
		}
		$post_type = isset( $_POST['post_type'] ) && is_string( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
		if ( ! isset( self::POST_TYPES[ $post_type ] ) ) {
			wp_send_json_error( array( 'message' => __( 'The selected Aspire content type is invalid.', 'aspire-core' ) ), 400 );
		}
		if ( ! isset( $_POST['post_ids'] ) || ! is_array( $_POST['post_ids'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- AJAX nonce was verified above.
			wp_send_json_error( array( 'message' => __( 'The submitted record order is invalid.', 'aspire-core' ) ), 400 );
		}
		$raw_ids = wp_unslash( $_POST['post_ids'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- AJAX nonce was verified above.
		if ( self::MAX_RECORDS < count( $raw_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many records were submitted in one reorder request.', 'aspire-core' ) ), 413 );
		}
		$ordered_ids = array();
		$seen_ids = array();
		foreach ( $raw_ids as $raw_id ) {
			if ( ( ! is_int( $raw_id ) && ! is_string( $raw_id ) ) || 1 !== preg_match( '/\A[1-9][0-9]*\z/', (string) $raw_id ) ) {
				wp_send_json_error( array( 'message' => __( 'A record ID in the submitted order is invalid.', 'aspire-core' ) ), 400 );
			}
			$post_id = absint( $raw_id );
			if ( 0 === $post_id || isset( $seen_ids[ $post_id ] ) ) {
				wp_send_json_error( array( 'message' => __( 'The submitted order contains an invalid or duplicate record ID.', 'aspire-core' ) ), 400 );
			}
			$post = get_post( $post_id );
			if ( ! $post instanceof WP_Post || $post_type !== $post->post_type || ! current_user_can( 'edit_post', $post_id ) ) {
				wp_send_json_error( array( 'message' => __( 'You are not allowed to reorder one of the submitted records.', 'aspire-core' ) ), 403 );
			}
			$seen_ids[ $post_id ] = true;
			$ordered_ids[] = $post_id;
		}

		$expected_ids = self::get_sortable_ids( $post_type );
		if ( self::MAX_RECORDS < count( $expected_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'This content type exceeds the safe reorder limit. No partial order was saved.', 'aspire-core' ) ), 413 );
		}
		$submitted_set = $ordered_ids;
		$expected_set = $expected_ids;
		sort( $submitted_set, SORT_NUMERIC );
		sort( $expected_set, SORT_NUMERIC );
		if ( $submitted_set !== $expected_set ) {
			wp_send_json_error( array( 'message' => __( 'The record list changed while the reorder screen was open. Reload it before saving.', 'aspire-core' ) ), 409 );
		}

		foreach ( $ordered_ids as $position => $post_id ) {
			$saved_id = wp_update_post(
				array(
					'ID'         => $post_id,
					'menu_order' => (int) $position,
				),
				true
			);
			if ( is_wp_error( $saved_id ) || $post_id !== absint( $saved_id ) ) {
				wp_send_json_error( array( 'message' => __( 'WordPress could not save the complete record order.', 'aspire-core' ) ), 500 );
			}
		}
		wp_send_json_success( array( 'message' => __( 'Order saved.', 'aspire-core' ), 'count' => count( $ordered_ids ) ) );
	}

	/** Force front-end queries containing the selected Aspire types to menu_order ascending. */
	public function apply_frontend_order( WP_Query $query ): void {
		if ( is_admin() ) {
			return;
		}
		$post_type = $query->get( 'post_type' );
		if ( is_string( $post_type ) ) {
			$post_types = array( $post_type );
		} elseif ( is_array( $post_type ) ) {
			$post_types = $post_type;
		} else {
			return;
		}
		if ( empty( array_intersect( array_keys( self::POST_TYPES ), $post_types ) ) ) {
			return;
		}
		$query->set( 'orderby', 'menu_order' );
		$query->set( 'order', 'ASC' );
	}

	/** Return at most 5,001 records; refuse partial reorder lists above the 5,000-record cap. */
	private static function get_sortable_ids( string $post_type ): array {
		if ( ! isset( self::POST_TYPES[ $post_type ] ) ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'              => $post_type,
				'post_status'            => 'any',
				'numberposts'            => self::MAX_RECORDS + 1,
				'orderby'                => 'menu_order',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'suppress_filters'       => true,
			)
		);
		if ( self::MAX_RECORDS < count( $ids ) ) {
			// Preserve an overflow sentinel even if this user cannot edit every record in the fetched page.
			return array_map( 'absint', $ids );
		}
		$editable_ids = array();
		foreach ( $ids as $post_id ) {
			$post_id = absint( $post_id );
			if ( 0 < $post_id && current_user_can( 'edit_post', $post_id ) ) {
				$editable_ids[] = $post_id;
			}
		}
		return $editable_ids;
	}

	/** Read a valid content type from GET or default to Staff & Doctors. */
	private static function get_requested_post_type(): string {
		if ( isset( $_GET['post_type'] ) && is_string( $_GET['post_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only content-type selector.
			$post_type = sanitize_key( wp_unslash( $_GET['post_type'] ) );
			if ( isset( self::POST_TYPES[ $post_type ] ) ) {
				return $post_type;
			}
		}
		return 'aspire_staff';
	}
}
