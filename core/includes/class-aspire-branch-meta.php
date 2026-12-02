<?php
declare( strict_types=1 );
/**
 * Branch meta registration, editor fields, and secure saving.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Manages the four public Branch Details metadata fields. */
final class Aspire_Branch_Meta {

	public const POST_TYPE      = 'aspire_branch';
	public const META_PREFIX    = '_aspire_';
	public const META_CITY      = '_aspire_city';
	public const META_ADDRESS   = '_aspire_address';
	public const META_MAPS_LINK = '_aspire_maps_link';
	public const META_STATUS    = '_aspire_status';
	public const META_PHONE     = '_aspire_branch_phone';
	public const META_TIMINGS   = '_aspire_branch_timings';
	public const META_CUSTOM_FIELDS = '_aspire_branch_custom_fields';
	public const NONCE_ACTION   = 'aspire_branch_meta_save';
	public const NONCE_NAME     = 'aspire_branch_meta_nonce';
	public const DEFAULT_STATUS = 'active';

	/** Canonical metadata keys, indexed by field name. */
	private const META_KEYS = array(
		'city'      => self::META_CITY,
		'address'   => self::META_ADDRESS,
		'maps_link' => self::META_MAPS_LINK,
		'status'    => self::META_STATUS,
		'phone'     => self::META_PHONE,
		'timings'   => self::META_TIMINGS,
	);

	/** Field labels keyed by the suffix of each canonical meta key. */
	private const FIELDS = array(
		'city'      => 'City',
		'address'   => 'Address',
		'maps_link' => 'Maps Link',
		'status'    => 'Status',
		'phone'     => 'Phone',
		'timings'   => 'Timings',
	);

	public function __construct() {
		add_action( 'init', array( self::class, 'register_meta' ) );
		add_action( 'add_meta_boxes_' . self::POST_TYPE, array( $this, 'add_meta_box' ) );
		add_action( 'admin_footer-post.php', array( $this, 'custom_fields_script' ) );
		add_action( 'admin_footer-post-new.php', array( $this, 'custom_fields_script' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ), 10, 2 );
	}

	/** Register branch fields for authenticated REST API access. */
	public static function register_meta(): void {
		$descriptions = array(
			'city'      => __( 'Branch city.', 'aspire-core' ),
			'address'   => __( 'Branch street or postal address.', 'aspire-core' ),
			'maps_link' => __( 'Public map URL for this branch.', 'aspire-core' ),
			'status'    => __( 'Branch status: active or inactive.', 'aspire-core' ),
			'phone'     => __( 'Public phone number for this branch.', 'aspire-core' ),
			'timings'   => __( 'Opening hours or operating schedule for this branch.', 'aspire-core' ),
		);

		foreach ( array_keys( self::FIELDS ) as $field ) {
			register_post_meta(
				self::POST_TYPE,
				self::META_KEYS[ $field ],
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'description'       => $descriptions[ $field ],
					'sanitize_callback' => array( self::class, 'sanitize_rest_meta' ),
					'auth_callback'     => array( self::class, 'authorize_rest_meta' ),
				)
			);
		}
	}

	/** Add the Branch Details editor meta box. */
	public function add_meta_box(): void {
		add_meta_box(
			'aspire_branch_details',
			__( 'Branch Details', 'aspire-core' ),
			array( $this, 'render_meta_box' ), self::POST_TYPE, 'normal', 'default'
		);
		add_meta_box(
			'aspire_branch_custom_fields',
			__( 'Custom Branch Details', 'aspire-core' ),
			array( $this, 'render_custom_fields_box' ), self::POST_TYPE, 'normal', 'default'
		);
	}

	/** Render the City, Address, Maps Link, and Status controls. */
	public function render_meta_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$city      = self::get_meta( $post->ID, 'city' );
		$address   = self::get_meta( $post->ID, 'address' );
		$maps_link = self::get_meta( $post->ID, 'maps_link' );
		$status    = self::get_meta( $post->ID, 'status', self::DEFAULT_STATUS );
		$phone     = self::get_meta( $post->ID, 'phone' );
		$timings   = self::get_meta( $post->ID, 'timings' );
		?>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><label for="aspire_branch_city"><?php esc_html_e( 'City', 'aspire-core' ); ?></label></th>
					<td><input type="text" class="regular-text" id="aspire_branch_city" name="aspire_branch_city" value="<?php echo esc_attr( $city ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="aspire_branch_address"><?php esc_html_e( 'Address', 'aspire-core' ); ?></label></th>
					<td><textarea class="large-text" rows="3" id="aspire_branch_address" name="aspire_branch_address"><?php echo esc_textarea( $address ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="aspire_branch_maps_link"><?php esc_html_e( 'Maps Link', 'aspire-core' ); ?></label></th>
					<td><input type="url" class="regular-text" id="aspire_branch_maps_link" name="aspire_branch_maps_link" value="<?php echo esc_url( $maps_link, array( 'http', 'https' ) ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="aspire_branch_status"><?php esc_html_e( 'Status', 'aspire-core' ); ?></label></th>
					<td>
						<select id="aspire_branch_status" name="aspire_branch_status">
							<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'aspire-core' ); ?></option>
							<option value="inactive" <?php selected( $status, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'aspire-core' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="aspire_branch_phone"><?php esc_html_e( 'Phone', 'aspire-core' ); ?></label></th>
					<td><input type="text" class="regular-text" id="aspire_branch_phone" name="aspire_branch_phone" value="<?php echo esc_attr( $phone ); ?>" maxlength="80" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="aspire_branch_timings"><?php esc_html_e( 'Timings', 'aspire-core' ); ?></label></th>
					<td><input type="text" class="regular-text" id="aspire_branch_timings" name="aspire_branch_timings" value="<?php echo esc_attr( $timings ); ?>" maxlength="180" /></td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/** Render user-defined label/value rows without creating predefined fields. */
	public function render_custom_fields_box( WP_Post $post ): void {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		$rows = get_post_meta( $post->ID, self::META_CUSTOM_FIELDS, true );
		$rows = is_array( $rows ) ? $rows : array();
		?>
		<p><?php esc_html_e( 'Add only details you want to store for this branch. Empty rows are ignored. CSV imports do not alter these rows unless a supported custom field column is explicitly provided.', 'aspire-core' ); ?></p>
		<table class="widefat striped" id="aspire-branch-custom-fields"><thead><tr><th><?php esc_html_e( 'Field label', 'aspire-core' ); ?></th><th><?php esc_html_e( 'Value', 'aspire-core' ); ?></th><th></th></tr></thead><tbody>
		<?php foreach ( $rows as $row ) : if ( ! is_array( $row ) ) { continue; } ?>
		<tr><td><input class="regular-text" name="aspire_branch_custom_fields[label][]" value="<?php echo esc_attr( (string) ( $row['label'] ?? '' ) ); ?>" maxlength="80"></td><td><input class="large-text" name="aspire_branch_custom_fields[value][]" value="<?php echo esc_attr( (string) ( $row['value'] ?? '' ) ); ?>" maxlength="240"></td><td><button type="button" class="button aspire-remove-custom-field"><?php esc_html_e( 'Remove', 'aspire-core' ); ?></button></td></tr>
		<?php endforeach; ?>
		</tbody></table><p><button type="button" class="button" id="aspire-add-custom-field"><?php esc_html_e( 'Add custom field', 'aspire-core' ); ?></button></p>
		<?php
	}

	/** Add/remove controls for branch custom field rows. */
	public function custom_fields_script(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof WP_Screen || self::POST_TYPE !== $screen->post_type ) { return; }
		?>
		<script>(function(){var table=document.getElementById('aspire-branch-custom-fields');if(!table)return;var body=table.querySelector('tbody');document.getElementById('aspire-add-custom-field').addEventListener('click',function(){var tr=document.createElement('tr');tr.innerHTML='<td><input class="regular-text" name="aspire_branch_custom_fields[label][]" maxlength="80"></td><td><input class="large-text" name="aspire_branch_custom_fields[value][]" maxlength="240"></td><td><button type="button" class="button aspire-remove-custom-field">Remove</button></td>';body.appendChild(tr);});table.addEventListener('click',function(e){if(e.target.classList.contains('aspire-remove-custom-field'))e.target.closest('tr').remove();});})();</script>
		<?php
	}

	/** Save branch fields after checking the post, capability, autosave, and nonce. */
	public function save_meta( int $post_id, WP_Post $post ): void {
		if ( self::POST_TYPE !== $post->post_type || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) || ! isset( $_POST[ self::NONCE_NAME ] ) || ! is_string( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		foreach ( array_keys( self::FIELDS ) as $field ) {
			$input_name = 'aspire_branch_' . $field;
			if ( ! isset( $_POST[ $input_name ] ) || ! is_string( $_POST[ $input_name ] ) ) {
				continue;
			}

			$value = self::sanitize_value( $field, wp_unslash( $_POST[ $input_name ] ) );
			if ( is_wp_error( $value ) ) {
				continue;
			}

			update_post_meta( $post_id, self::META_KEYS[ $field ], $value );
		}

		// A missing custom-field form payload means leave existing custom metadata untouched.
		if ( isset( $_POST['aspire_branch_custom_fields'] ) && is_array( $_POST['aspire_branch_custom_fields'] ) ) {
			$raw = wp_unslash( $_POST['aspire_branch_custom_fields'] );
			$labels = isset( $raw['label'] ) && is_array( $raw['label'] ) ? $raw['label'] : array();
			$values = isset( $raw['value'] ) && is_array( $raw['value'] ) ? $raw['value'] : array();
			$custom = array();
			foreach ( array_slice( $labels, 0, 25 ) as $index => $label ) {
				$label = sanitize_text_field( is_scalar( $label ) ? (string) $label : '' );
				$value = sanitize_textarea_field( isset( $values[ $index ] ) && is_scalar( $values[ $index ] ) ? (string) $values[ $index ] : '' );
				if ( '' !== $label && '' !== trim( $value ) ) { $custom[] = array( 'label' => function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 80 ) : substr( $label, 0, 80 ), 'value' => function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 240 ) : substr( $value, 0, 240 ) ); }
			}
			if ( empty( $custom ) ) { delete_post_meta( $post_id, self::META_CUSTOM_FIELDS ); } else { update_post_meta( $post_id, self::META_CUSTOM_FIELDS, $custom ); }
		}
	}

	/** Retrieve one canonical branch field; preserve legacy branch values as a fallback. */
	public static function get_meta( int $post_id, string $field, string $default = '' ): string {
		if ( ! array_key_exists( $field, self::FIELDS ) ) {
			return $default;
		}

		if ( 'status' === $field && '' === $default ) {
			$default = self::DEFAULT_STATUS;
		}

		$key = self::META_KEYS[ $field ];
		if ( metadata_exists( 'post', $post_id, $key ) ) {
			$value = get_post_meta( $post_id, $key, true );
		} else {
			$value = get_post_meta( $post_id, '_aspire_branch_' . $field, true );
		}

		if ( ! is_scalar( $value ) || '' === (string) $value ) {
			return $default;
		}

		return (string) $value;
	}

	/** Return the canonical meta key for a known Branch Details field. */
	public static function get_meta_key( string $field ): ?string {
		return isset( self::META_KEYS[ $field ] ) ? self::META_KEYS[ $field ] : null;
	}

	/** Sanitize a branch field; return WP_Error for invalid maps URLs/status values. */
	public static function sanitize_value( string $field, mixed $value ): string|WP_Error {
		if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
			return new WP_Error( 'aspire_invalid_branch_value', __( 'Invalid branch field value.', 'aspire-core' ) );
		}

		$value = (string) $value;
		switch ( $field ) {
			case 'city':
				return sanitize_text_field( $value );
			case 'phone':
				return self::limit_text( sanitize_text_field( $value ), 80 );
			case 'timings':
				return self::limit_text( sanitize_text_field( $value ), 180 );
			case 'address':
				return sanitize_textarea_field( $value );
			case 'maps_link':
				if ( '' === trim( $value ) ) {
					return '';
				}
				$url = esc_url_raw( $value, array( 'http', 'https' ) );
				if ( '' === $url || ! self::has_valid_web_url_parts( $url ) ) {
					return new WP_Error( 'aspire_invalid_maps_link', __( 'Maps Link must be a valid HTTP or HTTPS URL.', 'aspire-core' ) );
				}
				return $url;
			case 'status':
				$status = strtolower( sanitize_text_field( $value ) );
				if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
					return new WP_Error( 'aspire_invalid_branch_status', __( 'Status must be Active or Inactive.', 'aspire-core' ) );
				}
				return $status;
			default:
				return new WP_Error( 'aspire_unknown_branch_field', __( 'Unknown branch field.', 'aspire-core' ) );
		}
	}

	/** REST meta sanitization adapter. */
	public static function sanitize_rest_meta( mixed $value, string $meta_key, string $object_type ): string {
		$field = array_search( $meta_key, self::META_KEYS, true );
		$field = is_string( $field ) ? $field : '';
		$clean = self::sanitize_value( $field, $value );
		if ( is_wp_error( $clean ) ) {
			return 'status' === $field ? self::DEFAULT_STATUS : '';
		}

		return $clean;
	}

	/** Restrict REST writes to users who can edit the individual branch post. */
	public static function authorize_rest_meta( bool $allowed, string $meta_key, int $post_id, int $user_id, string $cap, array $caps ): bool {
		return current_user_can( 'edit_post', $post_id );
	}

	/** Truncate plain text by characters where possible without requiring mbstring. */
	private static function limit_text( string $value, int $maximum ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $maximum );
		}
		return wp_html_excerpt( $value, $maximum, '' );
	}

	/** Validate an HTTP(S) URL without performing a network request. */
	private static function has_valid_web_url_parts( string $url ): bool {
		$parts  = wp_parse_url( $url );
		$scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = is_array( $parts ) && isset( $parts['host'] ) ? (string) $parts['host'] : '';
		$credentials = is_array( $parts ) && ( isset( $parts['user'] ) || isset( $parts['pass'] ) );
		$port_invalid = is_array( $parts ) && isset( $parts['port'] ) && ( 1 > (int) $parts['port'] || 65535 < (int) $parts['port'] );

		return in_array( $scheme, array( 'http', 'https' ), true ) && '' !== $host && ! $credentials && ! $port_invalid;
	}
}
