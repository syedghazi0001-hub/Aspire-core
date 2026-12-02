<?php
/** Optional Health Card and Health Package card fields. Lab-test fields are intentionally untouched. */
declare( strict_types=1 );
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Aspire_WC_Product_Card_Meta {
	private const NONCE_ACTION = 'aspire_card_meta_save';
	private const NONCE_NAME = 'aspire_card_meta_nonce';
	private const TAB = 'aspire_card_meta';
	private const PANEL = 'aspire_card_meta_panel';
	private const FIELDS = array(
		'subtitle' => 'Short card subtitle', 'validity' => 'Validity / duration',
		'included' => 'What is included', 'eligibility' => 'Eligibility / who it is for',
		'benefits' => 'Benefits / discount details', 'terms' => 'Terms and notes',
	);
	private const EXISTING = array(
		'summary' => 'Short description', 'price' => 'Price', 'category' => 'Category label',
		'sample' => 'Sample type', 'fasting' => 'Fasting', 'report' => 'Report time',
	);
	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'panel' ) );
		add_action( 'woocommerce_process_product_meta', array( $this, 'save' ), 20 );
	}
	public static function applies( int $product_id ): bool {
		$slugs = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'slugs' ) );
		if ( is_wp_error( $slugs ) ) { return false; }
		return (bool) array_intersect( array( 'health-card', 'health-cards', 'cards', 'health-package', 'health-packages', 'packages' ), $slugs );
	}
	public function tab( array $tabs ): array {
		$tabs[self::TAB] = array( 'label' => __( 'Card / Package Display', 'aspire-core' ), 'target' => self::PANEL, 'class' => array(), 'priority' => 76 );
		return $tabs;
	}
	public function panel(): void {
		global $post;
		$id = $post instanceof WP_Post ? (int) $post->ID : 0;
		if ( ! $id || ! self::applies( $id ) ) { return; }
		?>
		<div id="<?php echo esc_attr( self::PANEL ); ?>" class="panel woocommerce_options_panel">
			<?php wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME ); ?>
			<p class="form-field"><strong><?php esc_html_e( 'Optional card information', 'aspire-core' ); ?></strong><br><?php esc_html_e( 'These fields apply only to Health Cards and Health Packages. Existing records remain valid when left blank.', 'aspire-core' ); ?></p>
			<div class="options_group">
				<?php foreach ( self::FIELDS as $key => $label ) :
					woocommerce_wp_textarea_input( array( 'id' => '_aspire_card_' . $key, 'label' => __( $label, 'aspire-core' ), 'value' => (string) get_post_meta( $id, '_aspire_card_' . $key, true ), 'rows' => '2', 'desc_tip' => true, 'description' => __( 'Optional. Leave empty to omit this detail.', 'aspire-core' ) ) );
					woocommerce_wp_checkbox( array( 'id' => '_aspire_card_show_' . $key, 'label' => __( 'Show on product card', 'aspire-core' ), 'value' => get_post_meta( $id, '_aspire_card_show_' . $key, true ) ?: 'yes' ) );
				endforeach; ?>
			</div>
			<div class="options_group">
				<p class="form-field"><strong><?php esc_html_e( 'Existing card content visibility', 'aspire-core' ); ?></strong></p>
				<?php foreach ( self::EXISTING as $key => $label ) :
					woocommerce_wp_checkbox( array( 'id' => '_aspire_card_show_existing_' . $key, 'label' => sprintf( __( 'Show %s on card', 'aspire-core' ), $label ), 'value' => get_post_meta( $id, '_aspire_card_show_existing_' . $key, true ) ?: 'yes' ) );
				endforeach; ?>
			</div>
		</div>
		<?php
	}
	public function save( int $post_id ): void {
		if ( 'product' !== get_post_type( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! self::applies( $post_id ) ) { return; }
		if ( ! isset( $_POST[self::NONCE_NAME] ) || ! is_string( $_POST[self::NONCE_NAME] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[self::NONCE_NAME] ) ), self::NONCE_ACTION ) ) { return; }
		foreach ( self::FIELDS as $key => $_label ) {
			$meta = '_aspire_card_' . $key;
			$value = isset( $_POST[$meta] ) && is_string( $_POST[$meta] ) ? sanitize_textarea_field( wp_unslash( $_POST[$meta] ) ) : '';
			update_post_meta( $post_id, $meta, $value );
			$show = isset( $_POST['_aspire_card_show_' . $key] ) ? 'yes' : 'no';
			update_post_meta( $post_id, '_aspire_card_show_' . $key, $show );
		}
		foreach ( self::EXISTING as $key => $_label ) {
			update_post_meta( $post_id, '_aspire_card_show_existing_' . $key, isset( $_POST['_aspire_card_show_existing_' . $key] ) ? 'yes' : 'no' );
		}
	}
}
