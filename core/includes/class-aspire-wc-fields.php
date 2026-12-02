<?php
declare( strict_types=1 );
/**
 * WooCommerce Lab Test Details product tab and secure meta saving.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Adds the Lab Test Details tab to the classic WooCommerce product editor. */
final class Aspire_WC_Fields {

	public const TAB_KEY             = 'aspire_lab_test';
	public const PANEL_ID            = 'aspire_lab_test_options';
	public const NONCE_ACTION        = 'aspire_wc_fields_save';
	public const NONCE_NAME          = 'aspire_wc_fields_nonce';
	public const META_SAMPLE_TYPE    = '_aspire_sample_type';
	public const META_FASTING_REQ    = '_aspire_fasting_req';
	public const META_FASTING_HOURS  = '_aspire_fasting_hours';
	public const META_REPORT_TIME_VAL = '_aspire_report_time_val';
	public const META_REPORT_TIME_UNIT = '_aspire_report_time_unit';
	public const META_HOME_SAMPLING  = '_aspire_home_sampling';
	public const META_HOME_SAMPLING_REVIEWED = '_aspire_home_sampling_reviewed';
	public const REPORT_TIME_UNITS   = array( 'hours', 'days' );
	public const FASTING_VALUES      = array( 'yes', 'no' );
	public const HOME_SAMPLING_VALUES = array( 'yes', 'no' );
	public const DEFAULT_HOME_SAMPLING = 'no';

	public function __construct() {
		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_lab_test_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'render_lab_test_panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save_fields' ) );
	}

	/** Declare High-Performance Order Storage compatibility with WooCommerce. */
	public function declare_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', ASPIRE_CORE_FILE, true );
		}
	}

	/** Add the Lab Test Details product-data tab. */
	public function add_lab_test_tab( array $tabs ): array {
		$tabs[ self::TAB_KEY ] = array(
			'label'    => __( 'Lab Test Details', 'aspire-core' ),
			'target'   => self::PANEL_ID,
			'class'    => array(),
			'priority' => 75,
		);

		return $tabs;
	}

	/** Render fields using WooCommerce's escaped product-field helpers. */
	public function render_lab_test_panel(): void {
		global $post;

		$post_id = ( $post instanceof WP_Post ) ? (int) $post->ID : 0;
		$product = ( 0 < $post_id && function_exists( 'wc_get_product' ) ) ? wc_get_product( $post_id ) : null;

		$sample_type = $product ? (string) $product->get_meta( self::META_SAMPLE_TYPE ) : '';
		$fasting_req = $product ? (string) $product->get_meta( self::META_FASTING_REQ ) : 'no';
		$fasting_hours = $product ? (string) $product->get_meta( self::META_FASTING_HOURS ) : '';
		$report_time_val = $product ? (string) $product->get_meta( self::META_REPORT_TIME_VAL ) : '';
		$report_time_unit = $product ? (string) $product->get_meta( self::META_REPORT_TIME_UNIT ) : 'days';
		$stored_home_sampling = $product ? $product->get_meta( self::META_HOME_SAMPLING ) : '';
		$stored_home_sampling = is_scalar( $stored_home_sampling ) ? (string) $stored_home_sampling : '';
		$reviewed_value = $product ? $product->get_meta( self::META_HOME_SAMPLING_REVIEWED ) : '';
		$home_sampling_reviewed = is_scalar( $reviewed_value ) && 'yes' === (string) $reviewed_value;
		$home_sampling = $home_sampling_reviewed ? $stored_home_sampling : self::DEFAULT_HOME_SAMPLING;

		if ( ! in_array( $fasting_req, self::FASTING_VALUES, true ) ) {
			$fasting_req = 'no';
		}
		if ( ! in_array( $report_time_unit, self::REPORT_TIME_UNITS, true ) ) {
			$report_time_unit = 'days';
		}
		if ( ! in_array( $home_sampling, self::HOME_SAMPLING_VALUES, true ) ) {
			$home_sampling = self::DEFAULT_HOME_SAMPLING;
		}
		?>
		<div id="<?php echo esc_attr( self::PANEL_ID ); ?>" class="panel woocommerce_options_panel">
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>
			<div class="options_group">
				<?php
				woocommerce_wp_text_input(
					array(
						'id'          => self::META_SAMPLE_TYPE,
						'label'       => __( 'Sample Type', 'aspire-core' ),
						'value'       => $sample_type,
						'description' => __( 'For example, blood, urine, or stool.', 'aspire-core' ),
						'desc_tip'    => true,
					)
				);

				woocommerce_wp_select(
					array(
						'id'          => self::META_FASTING_REQ,
						'label'       => __( 'Fasting Required', 'aspire-core' ),
						'value'       => $fasting_req,
						'options'     => array(
							'yes' => __( 'Yes', 'aspire-core' ),
							'no'  => __( 'No', 'aspire-core' ),
						),
						'description' => __( 'Choose Yes or No.', 'aspire-core' ),
						'desc_tip'    => true,
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => self::META_FASTING_HOURS,
						'label'             => __( 'Fasting Hours', 'aspire-core' ),
						'value'             => $fasting_hours,
						'type'              => 'number',
						'custom_attributes' => array(
							'min'  => '0',
							'step' => '1',
						),
						'description'       => __( 'Enter the fasting duration in whole hours.', 'aspire-core' ),
						'desc_tip'          => true,
					)
				);

				woocommerce_wp_text_input(
					array(
						'id'                => self::META_REPORT_TIME_VAL,
						'label'             => __( 'Report Time Value', 'aspire-core' ),
						'value'             => $report_time_val,
						'type'              => 'number',
						'custom_attributes' => array(
							'min'  => '0',
							'step' => '1',
						),
						'description'       => __( 'Expected time to receive the report, as a whole number.', 'aspire-core' ),
						'desc_tip'          => true,
					)
				);

				woocommerce_wp_select(
					array(
						'id'          => self::META_REPORT_TIME_UNIT,
						'label'       => __( 'Report Time Unit', 'aspire-core' ),
						'value'       => $report_time_unit,
						'options'     => array(
							'hours' => __( 'Hours', 'aspire-core' ),
							'days'  => __( 'Days', 'aspire-core' ),
						),
						'description' => __( 'Choose Hours or Days.', 'aspire-core' ),
						'desc_tip'    => true,
					)
				);

				woocommerce_wp_select(
					array(
						'id'          => self::META_HOME_SAMPLING,
						'label'       => __( 'Home Sampling Eligibility', 'aspire-core' ),
						'value'       => $home_sampling,
						'options'     => array(
							'no'  => __( 'Not approved — Lab Visit only', 'aspire-core' ),
							'yes' => __( 'Reviewed and approved for Home Sampling', 'aspire-core' ),
						),
						'description' => __( 'Home Sampling is opt-in per product. New or unreviewed products, including legacy yes values without a review marker, remain Lab Visit-only until explicitly reviewed and approved here.', 'aspire-core' ),
						'desc_tip'    => true,
					)
				);
				?>
			</div>
		</div>
		<?php
	}

	/** Return true only when this product was explicitly reviewed and approved for Home Sampling. */
	public static function is_home_sampling_eligible( mixed $product ): bool {
		if ( ( is_int( $product ) || ( is_string( $product ) && 1 === preg_match( '/\\A[0-9]+\\z/', $product ) ) ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( absint( $product ) );
		}
		if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product' ) || ! method_exists( $product, 'get_meta' ) ) {
			return false;
		}
		$eligibility = $product->get_meta( self::META_HOME_SAMPLING );
		$reviewed = $product->get_meta( self::META_HOME_SAMPLING_REVIEWED );
		return is_scalar( $eligibility ) && 'yes' === (string) $eligibility
			&& is_scalar( $reviewed ) && 'yes' === (string) $reviewed;
	}

	/** Save validated product fields through WooCommerce CRUD APIs. */
	public function save_fields( int $post_id ): void {
		if ( 'product' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! function_exists( 'wc_get_product' ) || ! isset( $_POST[ self::NONCE_NAME ] ) || ! is_string( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}

		$sample_type = self::get_posted_text( self::META_SAMPLE_TYPE );
		$fasting_req = self::get_posted_choice( self::META_FASTING_REQ, self::FASTING_VALUES, 'no' );
		$fasting_hours = self::get_posted_non_negative_integer( self::META_FASTING_HOURS );
		$report_time_val = self::get_posted_non_negative_integer( self::META_REPORT_TIME_VAL );
		$report_time_unit = self::get_posted_choice( self::META_REPORT_TIME_UNIT, self::REPORT_TIME_UNITS, 'days' );

		$product->update_meta_data( self::META_SAMPLE_TYPE, $sample_type );
		$product->update_meta_data( self::META_FASTING_REQ, $fasting_req );
		$product->update_meta_data( self::META_FASTING_HOURS, $fasting_hours );
		$product->update_meta_data( self::META_REPORT_TIME_VAL, $report_time_val );
		$product->update_meta_data( self::META_REPORT_TIME_UNIT, $report_time_unit );
		if ( isset( $_POST[ self::META_HOME_SAMPLING ] ) && is_string( $_POST[ self::META_HOME_SAMPLING ] ) ) {
			$product->update_meta_data(
				self::META_HOME_SAMPLING,
				self::get_posted_choice( self::META_HOME_SAMPLING, self::HOME_SAMPLING_VALUES, self::DEFAULT_HOME_SAMPLING )
			);
			// The marker differentiates a deliberate admin review from legacy saves that blindly wrote "yes".
			$product->update_meta_data( self::META_HOME_SAMPLING_REVIEWED, 'yes' );
		} elseif ( ! is_scalar( $product->get_meta( self::META_HOME_SAMPLING ) ) || '' === (string) $product->get_meta( self::META_HOME_SAMPLING ) ) {
			// New or unreviewed products remain Lab Visit-only when a save request omits this field.
			$product->update_meta_data( self::META_HOME_SAMPLING, self::DEFAULT_HOME_SAMPLING );
		}
		$product->save();
	}

	/** Get a scalar posted value and sanitize it as plain text. */
	private static function get_posted_text( string $key ): string {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return '';
		}

		return sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
	}

	/** Return an allow-listed select value, or its safe default. */
	private static function get_posted_choice( string $key, array $allowed, string $default ): string {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return $default;
		}

		$value = sanitize_key( wp_unslash( $_POST[ $key ] ) );
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/** Return a non-negative integer; malformed or missing values become zero. */
	private static function get_posted_non_negative_integer( string $key ): int {
		if ( ! isset( $_POST[ $key ] ) || ! is_string( $_POST[ $key ] ) ) {
			return 0;
		}

		$value = trim( wp_unslash( $_POST[ $key ] ) );
		if ( 1 !== preg_match( '/\A[0-9]+\z/', $value ) ) {
			return 0;
		}

		return absint( $value );
	}
}
