<?php
declare( strict_types=1 );
/**
 * Optional Elementor category, widget registration, and stylesheet handles.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Registers three Aspire widgets without making Elementor a hard dependency. */
final class Aspire_Elementor_Manager {

	private const CATEGORY = 'aspire-ui';

	private const WIDGETS = array(
		'Aspire_Header_Widget' => 'includes/class-aspire-header-widget.php',
		'Aspire_Hero_Widget'   => 'includes/class-aspire-hero-widget.php',
		'Aspire_Footer_Widget' => 'includes/class-aspire-footer-widget.php',
	);

	private const STYLES = array(
		'aspire-header-widget' => 'assets/css/aspire-header-widget.css',
		'aspire-hero-widget'   => 'assets/css/aspire-hero-widget.css',
		'aspire-footer-widget' => 'assets/css/aspire-footer-widget.css',
	);

	private bool $widgets_registered = false;

	public function __construct() {
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_widget_styles' ), 5 );
		add_action( 'admin_menu', array( $this, 'register_header_settings_page' ), 25 );
		add_action( 'admin_init', array( $this, 'register_header_setting' ) );
	}

	/** Add the one Aspire-owned category; third-party categories are not changed. */
	public function register_category( mixed $elements_manager ): void {
		if ( ! is_object( $elements_manager ) || ! method_exists( $elements_manager, 'add_category' ) ) {
			return;
		}

		$elements_manager->add_category(
			self::CATEGORY,
			array(
				'title' => esc_html__( 'Aspire UI', 'aspire-core' ),
				'icon'  => 'eicon-star',
			)
		);
	}

	/** Load and register the three widget classes when Elementor is available. */
	public function register_widgets( mixed $widgets_manager ): void {
		if ( $this->widgets_registered || ! class_exists( \Elementor\Widget_Base::class ) || ! is_object( $widgets_manager ) || ! method_exists( $widgets_manager, 'register' ) ) {
			return;
		}

		foreach ( self::WIDGETS as $class_name => $relative_path ) {
			$file_path = ASPIRE_CORE_PATH . $relative_path;
			if ( ! is_file( $file_path ) ) {
				continue;
			}
			require_once $file_path;
			if ( class_exists( $class_name, false ) ) {
				$widgets_manager->register( new $class_name() );
			}
		}

		$this->widgets_registered = true;
	}

	/** Add a free-Elementor global header template selector. */
	public function register_header_settings_page(): void {
		add_submenu_page( 'aspire-core', __( 'Elementor Header', 'aspire-core' ), __( 'Elementor Header', 'aspire-core' ), 'manage_options', 'aspire-elementor-header', array( $this, 'render_header_settings_page' ) );
	}

	/** Register the selected Elementor saved-section ID. */
	public function register_header_setting(): void {
		register_setting( 'aspire_elementor_header_group', 'aspire_core_header_template_id', array( 'type' => 'integer', 'sanitize_callback' => array( $this, 'sanitize_header_template_id' ), 'default' => 0 ) );
		register_setting( 'aspire_elementor_header_group', 'aspire_core_footer_template_id', array( 'type' => 'integer', 'sanitize_callback' => array( $this, 'sanitize_header_template_id' ), 'default' => 0 ) );
	}

	/** Only accept saved Elementor library templates. */
	public function sanitize_header_template_id( mixed $value ): int {
		$id = absint( $value );
		return $id > 0 && 'elementor_library' === get_post_type( $id ) && '' !== (string) get_post_meta( $id, '_elementor_data', true ) ? $id : 0;
	}

	/** Render a selector for templates that contain the Aspire Header widget. */
	public function render_header_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$templates = post_type_exists( 'elementor_library' ) ? get_posts( array( 'post_type' => 'elementor_library', 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC' ) ) : array();
		$current = absint( get_option( 'aspire_core_header_template_id', 0 ) );
		?>
		<div class="wrap"><h1><?php esc_html_e( 'Elementor Global Header', 'aspire-core' ); ?></h1>
		<p><?php esc_html_e( 'Create Saved Sections in Elementor, add the Aspire Header or Footer widget, then select the template here. Each selected section replaces the built-in site-wide part. Edit the widget to add, remove, reorder, or change its links, buttons and content. Leave either selector on the built-in option to keep that theme part.', 'aspire-core' ); ?></p>
		<form method="post" action="options.php"><?php settings_fields( 'aspire_elementor_header_group' ); ?><table class="form-table">
		<tr><th><label for="aspire_core_header_template_id"><?php esc_html_e( 'Header template', 'aspire-core' ); ?></label></th><td><select name="aspire_core_header_template_id" id="aspire_core_header_template_id"><option value="0"><?php esc_html_e( 'Built-in theme header', 'aspire-core' ); ?></option><?php foreach ( $templates as $template ) : ?><option value="<?php echo esc_attr( (string) $template->ID ); ?>" <?php selected( $current, $template->ID ); ?>><?php echo esc_html( $template->post_title . ' (#' . $template->ID . ')' ); ?></option><?php endforeach; ?></select></td></tr>
		<tr><th><label for="aspire_core_footer_template_id"><?php esc_html_e( 'Footer template', 'aspire-core' ); ?></label></th><td><select name="aspire_core_footer_template_id" id="aspire_core_footer_template_id"><option value="0"><?php esc_html_e( 'Built-in theme footer', 'aspire-core' ); ?></option><?php foreach ( $templates as $template ) : ?><option value="<?php echo esc_attr( (string) $template->ID ); ?>" <?php selected( absint( get_option( 'aspire_core_footer_template_id', 0 ) ), $template->ID ); ?>><?php echo esc_html( $template->post_title . ' (#' . $template->ID . ')' ); ?></option><?php endforeach; ?></select></td></tr>
		</table><?php submit_button(); ?></form></div>
		<?php
	}

	/** Register handles only; Elementor enqueues only the active widget dependencies. */
	public function register_widget_styles(): void {
		foreach ( self::STYLES as $handle => $relative_path ) {
			wp_register_style(
				$handle,
				ASPIRE_CORE_URL . $relative_path,
				array(),
				ASPIRE_CORE_VERSION
			);
		}
	}
}
