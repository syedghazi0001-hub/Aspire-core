<?php
declare( strict_types=1 );
/**
 * Secure admin meta boxes for Aspire staff, licenses, instruments, clients, and reviews.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Registers and saves metadata for the private Aspire content post types. */
final class Aspire_Content_Meta {

	public const NONCE_ACTION_PREFIX = 'aspire_content_meta_save_';
	public const NONCE_NAME          = 'aspire_content_meta_nonce';
	public const INPUT_NAME          = 'aspire_content_meta';
	public const MAX_LICENSE_VARIABLES = 50;
	public const MAX_VARIABLE_LABEL_LENGTH = 100;
	public const MAX_VARIABLE_VALUE_LENGTH = 500;

	/** Field definitions are shared by the render and save handlers. */
	private const FIELDS = array(
		'aspire_staff' => array(
			'designation' => array(
				'meta_key' => '_aspire_staff_designation',
				'label'    => 'Designation',
				'type'     => 'text',
				'max'      => 120,
			),
			'specialization' => array(
				'meta_key' => '_aspire_staff_specialization',
				'label'    => 'Specialization',
				'type'     => 'text',
				'max'      => 160,
			),
			'description' => array(
				'meta_key' => '_aspire_staff_description',
				'label'    => 'Description',
				'type'     => 'textarea',
			),
		),
		'aspire_license' => array(
			'status' => array(
				'meta_key' => '_aspire_license_status',
				'label'    => 'Status',
				'type'     => 'status',
			),
			'description' => array(
				'meta_key' => '_aspire_license_description',
				'label'    => 'Description',
				'type'     => 'textarea',
			),
			'pdf' => array(
				'meta_key' => '_aspire_license_pdf_id',
				'label'    => 'Accreditation PDF',
				'type'     => 'pdf',
			),
			'variables' => array(
				'meta_key' => '_aspire_license_variables',
				'label'    => 'Variables',
				'type'     => 'variables',
			),
		),
		'aspire_instrument' => array(
			'highlighted_name' => array(
				'meta_key' => '_aspire_instrument_highlighted_name',
				'label'    => 'Highlighted Name',
				'type'     => 'text',
				'max'      => 180,
			),
			'subheading' => array(
				'meta_key' => '_aspire_instrument_subheading',
				'label'    => 'Sub-heading',
				'type'     => 'text',
				'max'      => 180,
			),
			'description' => array(
				'meta_key' => '_aspire_instrument_description',
				'label'    => 'Description',
				'type'     => 'textarea',
			),
		),
		'aspire_client' => array(
			'client_name' => array(
				'meta_key' => '_aspire_client_name',
				'label'    => 'Client Name',
				'type'     => 'text',
				'max'      => 180,
			),
		),
		'aspire_review' => array(
			'reviewer_name' => array(
				'meta_key' => '_aspire_review_reviewer_name',
				'label'    => 'Reviewer Name',
				'type'     => 'text',
				'max'      => 180,
			),
			'review_text' => array(
				'meta_key' => '_aspire_review_text',
				'label'    => 'Review Text',
				'type'     => 'textarea',
			),
			'rating' => array(
				'meta_key' => '_aspire_review_rating',
				'label'    => 'Rating (1–5)',
				'type'     => 'rating',
			),
		),
	);

	/** Human-readable meta box titles. */
	private const META_BOX_TITLES = array(
		'aspire_staff'      => 'Staff Details',
		'aspire_license'    => 'License & Accreditation Details',
		'aspire_instrument' => 'Instrument Details',
		'aspire_client'     => 'Client Details',
		'aspire_review'     => 'Review Details',
	);

	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ), 10, 2 );
		foreach ( array_keys( self::FIELDS ) as $post_type ) {
			add_action( 'save_post_' . $post_type, array( $this, 'save_meta' ), 10, 3 );
		}
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/** Add one focused meta box to the active Aspire content editor. */
	public function register_meta_box( string $post_type, $post ): void {
		// WooCommerce HPOS can pass a WC_Order to the global add_meta_boxes hook.
		// These Aspire content meta boxes apply only to regular WordPress posts.
		if ( ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( ! isset( self::FIELDS[ $post_type ] ) || $post->post_type !== $post_type ) {
			return;
		}

		add_meta_box(
			'aspire_' . $post_type . '_details',
			__( self::META_BOX_TITLES[ $post_type ], 'aspire-core' ),
			array( $this, 'render_meta_box' ),
			$post_type,
			'normal',
			'default'
		);
	}

	/** Render the editor-only fields, escaping values in their proper context. */
	public function render_meta_box( WP_Post $post, array $box ): void {
		$post_type = $post->post_type;
		if ( ! isset( self::FIELDS[ $post_type ] ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		wp_nonce_field( self::NONCE_ACTION_PREFIX . $post_type, self::NONCE_NAME );
		?>
		<table class="form-table" role="presentation">
			<tbody>
				<?php foreach ( self::FIELDS[ $post_type ] as $field => $definition ) : ?>
					<?php $this->render_field_row( $post, $field, $definition ); ?>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/** Render a single field row using the field's declared type. */
	private function render_field_row( WP_Post $post, string $field, array $definition ): void {
		$label = __( $definition['label'], 'aspire-core' );
		$id    = 'aspire-' . sanitize_html_class( $post->post_type . '-' . $field );
		$value = get_post_meta( $post->ID, $definition['meta_key'], true );
		$type  = $definition['type'];
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<?php if ( 'textarea' === $type ) : ?>
					<textarea class="large-text" rows="5" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::INPUT_NAME . '[' . $field . ']' ); ?>"><?php echo esc_textarea( is_string( $value ) ? $value : '' ); ?></textarea>
				<?php elseif ( 'status' === $type ) : ?>
					<?php $status = is_string( $value ) && in_array( $value, array( 'active', 'inactive' ), true ) ? $value : 'active'; ?>
					<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::INPUT_NAME . '[' . $field . ']' ); ?>">
						<option value="active" <?php selected( $status, 'active' ); ?>><?php esc_html_e( 'Active', 'aspire-core' ); ?></option>
						<option value="inactive" <?php selected( $status, 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'aspire-core' ); ?></option>
					</select>
				<?php elseif ( 'rating' === $type ) : ?>
					<?php $rating = is_scalar( $value ) && in_array( (string) $value, array( '1', '2', '3', '4', '5' ), true ) ? (string) $value : ''; ?>
					<input type="number" class="small-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::INPUT_NAME . '[' . $field . ']' ); ?>" value="<?php echo esc_attr( $rating ); ?>" min="1" max="5" step="1" />
				<?php elseif ( 'pdf' === $type ) : ?>
					<?php $attachment_id = absint( $value ); $pdf_url = $attachment_id && 'application/pdf' === get_post_mime_type( $attachment_id ) ? wp_get_attachment_url( $attachment_id ) : ''; ?>
					<input type="hidden" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::INPUT_NAME . '[' . $field . ']' ); ?>" value="<?php echo esc_attr( (string) $attachment_id ); ?>" />
					<button type="button" class="button aspire-license-pdf-select" data-target="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( $pdf_url ? 'Change PDF' : 'Select or upload PDF', 'aspire-core' ); ?></button>
					<button type="button" class="button-link-delete aspire-license-pdf-remove" data-target="<?php echo esc_attr( $id ); ?>" <?php disabled( ! $pdf_url ); ?>><?php esc_html_e( 'Remove PDF', 'aspire-core' ); ?></button>
					<span class="aspire-license-pdf-current" data-pdf-label-for="<?php echo esc_attr( $id ); ?>"><?php if ( $pdf_url ) : ?><a href="<?php echo esc_url( $pdf_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( wp_basename( $pdf_url ) ); ?></a><?php else : esc_html_e( 'No PDF selected.', 'aspire-core' ); endif; ?></span>
				<?php elseif ( 'variables' === $type ) : ?>
					<?php $this->render_variables_field( $post->ID, $id, $definition['meta_key'] ); ?>
				<?php else : ?>
					<?php $text_value = is_scalar( $value ) ? (string) $value : ''; ?>
					<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::INPUT_NAME . '[' . $field . ']' ); ?>" value="<?php echo esc_attr( $text_value ); ?>"<?php if ( isset( $definition['max'] ) ) : ?> maxlength="<?php echo esc_attr( (string) $definition['max'] ); ?>"<?php endif; ?> />
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/** Render the custom, lightweight label/value repeater for license variables. */
	private function render_variables_field( int $post_id, string $id, string $meta_key ): void {
		$variables = self::sanitize_license_variables( get_post_meta( $post_id, $meta_key, true ) );
		$base_name = self::INPUT_NAME . '[variables]';
		?>
			<input type="hidden" name="<?php echo esc_attr( self::INPUT_NAME . '[variables_present]' ); ?>" value="1" />
		<div id="<?php echo esc_attr( $id ); ?>-repeater" class="aspire-license-variables" data-next-index="<?php echo esc_attr( (string) count( $variables ) ); ?>" data-label-label="<?php echo esc_attr__( 'Label', 'aspire-core' ); ?>" data-value-label="<?php echo esc_attr__( 'Value', 'aspire-core' ); ?>" data-remove-label="<?php echo esc_attr__( 'Remove Variable', 'aspire-core' ); ?>">
				<div class="aspire-license-variables__rows">
					<?php foreach ( $variables as $index => $variable ) : ?>
						<?php $this->render_variable_row( $base_name, (int) $index, $variable, $id ); ?>
					<?php endforeach; ?>
				</div>
				<button type="button" class="button aspire-license-variables__add" data-action="add"><?php esc_html_e( 'Add Variable', 'aspire-core' ); ?></button>
				<p class="description"><?php esc_html_e( 'Add up to 50 label/value pairs. For example, Reg No and Valid Until. Empty labels are ignored.', 'aspire-core' ); ?></p>
			</div>
		<?php
	}

	/** Render one stored license variable; all field values remain plain text. */
	private function render_variable_row( string $base_name, int $index, array $variable, string $base_id ): void {
		$label_name = $base_name . '[' . $index . '][label]';
		$value_name = $base_name . '[' . $index . '][value]';
		$label_id   = $base_id . '-variable-' . $index . '-label';
		$value_id   = $base_id . '-variable-' . $index . '-value';
		?>
		<div class="aspire-license-variables__row" data-variable-row>
			<label for="<?php echo esc_attr( $label_id ); ?>">
				<span><?php esc_html_e( 'Label', 'aspire-core' ); ?></span>
				<input type="text" class="regular-text" id="<?php echo esc_attr( $label_id ); ?>" name="<?php echo esc_attr( $label_name ); ?>" value="<?php echo esc_attr( $variable['label'] ); ?>" maxlength="<?php echo esc_attr( (string) self::MAX_VARIABLE_LABEL_LENGTH ); ?>" />
			</label>
			<label for="<?php echo esc_attr( $value_id ); ?>">
				<span><?php esc_html_e( 'Value', 'aspire-core' ); ?></span>
				<input type="text" class="regular-text" id="<?php echo esc_attr( $value_id ); ?>" name="<?php echo esc_attr( $value_name ); ?>" value="<?php echo esc_attr( $variable['value'] ); ?>" maxlength="<?php echo esc_attr( (string) self::MAX_VARIABLE_VALUE_LENGTH ); ?>" />
			</label>
			<button type="button" class="button-link-delete aspire-license-variables__remove" data-action="remove"><?php esc_html_e( 'Remove Variable', 'aspire-core' ); ?></button>
		</div>
		<?php
	}

	/** Save only fields belonging to the current post type after nonce/capability checks. */
	public function save_meta( int $post_id, WP_Post $post, bool $update ): void {
		$post_type = $post->post_type;
		if ( ! isset( self::FIELDS[ $post_type ] ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! isset( $_POST[ self::NONCE_NAME ] ) || ! is_string( $_POST[ self::NONCE_NAME ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce is sanitized below.
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION_PREFIX . $post_type ) ) {
			return;
		}
		if ( ! isset( $_POST[ self::INPUT_NAME ] ) || ! is_array( $_POST[ self::INPUT_NAME ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Field data is unslashed and sanitized below.
			return;
		}

		$posted_fields = wp_unslash( $_POST[ self::INPUT_NAME ] );
		foreach ( self::FIELDS[ $post_type ] as $field => $definition ) {
			if ( 'pdf' === $definition['type'] ) {
				if ( ! isset( $posted_fields[ $field ] ) || ! is_scalar( $posted_fields[ $field ] ) ) {
					continue;
				}
				$attachment_id = absint( $posted_fields[ $field ] );
				if ( 0 === $attachment_id ) {
					delete_post_meta( $post_id, $definition['meta_key'] );
					continue;
				}
				if ( current_user_can( 'upload_files' ) && current_user_can( 'edit_post', $attachment_id ) && 'application/pdf' === get_post_mime_type( $attachment_id ) ) {
					update_post_meta( $post_id, $definition['meta_key'], $attachment_id );
				}
				continue;
			}
			if ( 'variables' === $definition['type'] ) {
				if ( ! array_key_exists( 'variables_present', $posted_fields ) ) {
					continue;
				}
				$raw_value  = isset( $posted_fields[ $field ] ) ? $posted_fields[ $field ] : array();
				$clean_value = self::sanitize_license_variables( $raw_value );
			} else {
				if ( ! array_key_exists( $field, $posted_fields ) || ! is_string( $posted_fields[ $field ] ) ) {
					continue;
				}
				$clean_value = self::sanitize_field_value( $definition, $posted_fields[ $field ] );
				if ( is_wp_error( $clean_value ) ) {
					continue;
				}
			}

			update_post_meta( $post_id, $definition['meta_key'], $clean_value );
		}
	}

	/** Sanitize scalar values according to the field's declared type. */
	private static function sanitize_field_value( array $definition, string $value ): string|int|WP_Error {
		switch ( $definition['type'] ) {
			case 'text':
				$value = sanitize_text_field( $value );
				return isset( $definition['max'] ) ? self::limit_text( $value, (int) $definition['max'] ) : $value;
			case 'textarea':
				return wp_kses_post( $value );
			case 'status':
				$value = sanitize_key( $value );
				if ( ! in_array( $value, array( 'active', 'inactive' ), true ) ) {
					return new WP_Error( 'aspire_invalid_license_status', __( 'Status must be Active or Inactive.', 'aspire-core' ) );
				}
				return $value;
			case 'rating':
				if ( 1 !== preg_match( '/\A[1-5]\z/', trim( $value ) ) ) {
					return new WP_Error( 'aspire_invalid_review_rating', __( 'Rating must be a whole number from 1 to 5.', 'aspire-core' ) );
				}
				return (int) $value;
			default:
				return new WP_Error( 'aspire_unknown_content_field', __( 'Unknown Aspire content field.', 'aspire-core' ) );
		}
	}

	/** Normalize and bound the license repeater to a serialized list of text pairs. */
	public static function sanitize_license_variables( mixed $raw_variables ): array {
		if ( ! is_array( $raw_variables ) ) {
			return array();
		}

		$variables = array();
		$rows_seen = 0;
		foreach ( $raw_variables as $row ) {
			if ( self::MAX_LICENSE_VARIABLES <= $rows_seen ) {
				break;
			}
			++$rows_seen;
			if ( ! is_array( $row ) || ! isset( $row['label'], $row['value'] ) || ! is_string( $row['label'] ) || ! is_string( $row['value'] ) ) {
				continue;
			}

			$label = self::limit_text( sanitize_text_field( $row['label'] ), self::MAX_VARIABLE_LABEL_LENGTH );
			$value = self::limit_text( sanitize_text_field( $row['value'] ), self::MAX_VARIABLE_VALUE_LENGTH );
			if ( '' === $label ) {
				continue;
			}
			$variables[] = array(
				'label' => $label,
				'value' => $value,
			);
		}

		return array_values( $variables );
	}

	/** Enqueue the non-jQuery repeater script only on the license editor screens. */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen instanceof WP_Screen || Aspire_Content_CPTs::LICENSE_POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_script(
			'aspire-license-variables',
			ASPIRE_CORE_URL . 'assets/admin/aspire-license-variables.js',
			array( 'jquery' ),
			ASPIRE_CORE_VERSION,
			true
		);
		wp_add_inline_script(
			'aspire-license-variables',
			"jQuery(function($){'use strict';$(document).on('click','.aspire-license-pdf-select',function(e){e.preventDefault();var b=$(this),t=$('#'+b.data('target')),f=wp.media({title:'Select accreditation PDF',button:{text:'Use this PDF'},library:{type:'application/pdf'},multiple:false});f.on('select',function(){var i=f.state().get('selection').first().toJSON();if(i.mime!=='application/pdf')return;t.val(i.id);b.text('Change PDF');b.siblings('.aspire-license-pdf-remove').prop('disabled',false);var a=$('<a/>',{href:i.url,target:'_blank',rel:'noopener noreferrer',text:i.filename||'Accreditation PDF'});b.siblings('.aspire-license-pdf-current').empty().append(a)});f.open()});$(document).on('click','.aspire-license-pdf-remove',function(e){e.preventDefault();var b=$(this),id=b.data('target');$('#'+id).val('0');b.prop('disabled',true);b.siblings('.aspire-license-pdf-select').text('Select or upload PDF');b.siblings('.aspire-license-pdf-current').text('No PDF selected.')})});",
			'after'
		);
	}

	/** Truncate plain text by characters where possible without requiring mbstring. */
	private static function limit_text( string $value, int $maximum ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $maximum );
		}
		return wp_html_excerpt( $value, $maximum, '' );
	}
}
