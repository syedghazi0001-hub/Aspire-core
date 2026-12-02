<?php
declare( strict_types=1 );
/** Editable CEO message and portrait settings shared with the Aspire Lab theme. @package Aspire_Core */
if ( ! defined( 'ABSPATH' ) ) { exit; }
final class Aspire_CEO_Settings {
	public const OPTION = 'aspire_core_ceo';
	public function __construct() { add_action( 'admin_menu', array( $this, 'menu' ), 20 ); add_action( 'admin_init', array( $this, 'register' ) ); add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) ); }
	public function menu(): void { add_submenu_page( Aspire_Admin_Menu::MENU_SLUG, __( 'CEO Message', 'aspire-core' ), __( 'CEO Message', 'aspire-core' ), 'manage_options', 'aspire-ceo-message', array( $this, 'render' ) ); }
	public function register(): void { register_setting( 'aspire_core_ceo_group', self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( $this, 'sanitize' ), 'default' => array() ) ); }
	public function sanitize( mixed $input ): array {
		$input = is_array( $input ) ? $input : array();
		return array(
			'name' => sanitize_text_field( (string) ( $input['name'] ?? '' ) ),
			'role' => sanitize_text_field( (string) ( $input['role'] ?? '' ) ),
			'message' => sanitize_textarea_field( (string) ( $input['message'] ?? '' ) ),
			'image_id' => absint( $input['image_id'] ?? 0 ),
		);
	}
	public function assets( string $hook ): void { if ( false !== strpos( $hook, 'aspire-ceo-message' ) ) { wp_enqueue_media(); } }
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$data = get_option( self::OPTION, array() ); $data = is_array( $data ) ? $data : array();
		$id = absint( $data['image_id'] ?? 0 ); $image = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';
		?>
		<div class="wrap"><h1><?php esc_html_e( 'CEO Message', 'aspire-core' ); ?></h1><p><?php esc_html_e( 'Set only the CEO information that Aspire has approved. These values are available as Elementor widget defaults; a non-empty Elementor value takes precedence.', 'aspire-core' ); ?></p>
		<form method="post" action="options.php"><?php settings_fields( 'aspire_core_ceo_group' ); ?>
		<table class="form-table" role="presentation"><tbody>
		<tr><th><label for="aspire-ceo-name"><?php esc_html_e( 'Name', 'aspire-core' ); ?></label></th><td><input id="aspire-ceo-name" class="regular-text" name="<?php echo esc_attr( self::OPTION ); ?>[name]" value="<?php echo esc_attr( (string) ( $data['name'] ?? '' ) ); ?>"></td></tr>
		<tr><th><label for="aspire-ceo-role"><?php esc_html_e( 'Role', 'aspire-core' ); ?></label></th><td><input id="aspire-ceo-role" class="regular-text" name="<?php echo esc_attr( self::OPTION ); ?>[role]" value="<?php echo esc_attr( (string) ( $data['role'] ?? '' ) ); ?>"></td></tr>
		<tr><th><label for="aspire-ceo-message"><?php esc_html_e( 'Message', 'aspire-core' ); ?></label></th><td><textarea id="aspire-ceo-message" class="large-text" rows="8" name="<?php echo esc_attr( self::OPTION ); ?>[message]"><?php echo esc_textarea( (string) ( $data['message'] ?? '' ) ); ?></textarea></td></tr>
		<tr><th><?php esc_html_e( 'Portrait', 'aspire-core' ); ?></th><td><input type="hidden" id="aspire-ceo-image-id" name="<?php echo esc_attr( self::OPTION ); ?>[image_id]" value="<?php echo esc_attr( (string) $id ); ?>"><div id="aspire-ceo-image-preview"><?php if ( $image ) : ?><img src="<?php echo esc_url( $image ); ?>" alt="" style="max-width:180px;height:auto;display:block;margin-bottom:10px"><?php endif; ?></div><button type="button" class="button" id="aspire-ceo-choose"><?php esc_html_e( 'Choose / replace image', 'aspire-core' ); ?></button> <button type="button" class="button" id="aspire-ceo-remove"><?php esc_html_e( 'Remove image', 'aspire-core' ); ?></button></td></tr>
		</tbody></table><?php submit_button(); ?></form></div>
		<script>(function($){$(function(){var frame;$('#aspire-ceo-choose').on('click',function(e){e.preventDefault();if(frame){frame.open();return;}frame=wp.media({title:'Choose CEO portrait',button:{text:'Use this image'},multiple:false,library:{type:'image'}});frame.on('select',function(){var a=frame.state().get('selection').first().toJSON();$('#aspire-ceo-image-id').val(a.id);$('#aspire-ceo-image-preview').html('<img style="max-width:180px;height:auto;display:block;margin-bottom:10px" alt="" src="'+a.url+'">');});frame.open();});$('#aspire-ceo-remove').on('click',function(){ $('#aspire-ceo-image-id').val('0');$('#aspire-ceo-image-preview').empty();});});})(jQuery);</script>
		<?php
	}
}
