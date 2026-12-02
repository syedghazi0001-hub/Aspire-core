<?php
declare( strict_types=1 );
/**
 * Aspire global image settings and WordPress Media Library uploaders.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Manages the Global Default Branch Image URL option. */
final class Aspire_Branch_Settings {

	public const PAGE_SLUG   = 'aspire-core-settings';
	public const OPTION_GROUP      = 'aspire_core_settings';
	public const OPTION_NAME       = 'aspire_core_default_branch_image_url';
	public const POPUP_OPTION_NAME = 'aspire_core_popup_image_url';

	private ?string $settings_page_hook = null;

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_filter( 'option_page_capability_' . self::OPTION_GROUP, array( $this, 'settings_capability' ) );
	}

	/** Add the settings screen beneath Branches. */
	public function register_admin_page(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=' . Aspire_Branch_CPT::POST_TYPE,
			__( 'Aspire Settings', 'aspire-core' ),
			__( 'Aspire Settings', 'aspire-core' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_settings_page' )
		);

		$this->settings_page_hook = is_string( $hook ) ? $hook : null;
	}

	/** Keep options.php writes restricted to administrators. */
	public function settings_capability( string $capability ): string {
		return 'manage_options';
	}

	/** Register the option with Settings API nonce/capability handling. */
	public function register_setting(): void {
		register_setting(
			self::OPTION_GROUP,
			self::OPTION_NAME,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( self::class, 'sanitize_default_image_url' ),
			)
		);
		register_setting(
			self::OPTION_GROUP,
			self::POPUP_OPTION_NAME,
			array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( self::class, 'sanitize_popup_image_url' ),
			)
		);
	}

	/** Validate and store only a non-empty HTTP(S) URL or an empty value. */
	public static function sanitize_default_image_url( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			self::add_invalid_url_error();
			return self::get_default_image_url();
		}

		$value = trim( wp_unslash( $value ) );
		if ( '' === $value ) {
			return '';
		}

		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		if ( '' === $url || ! self::has_valid_web_url_parts( $url ) ) {
			self::add_invalid_url_error();
			return self::get_default_image_url();
		}

		return $url;
	}

	/** Validate and store only an HTTP(S) popup image URL or an empty value. */
	public static function sanitize_popup_image_url( mixed $value ): string {
		if ( ! is_string( $value ) ) {
			self::add_invalid_popup_url_error();
			return self::get_popup_image_url();
		}

		$value = trim( wp_unslash( $value ) );
		if ( '' === $value ) {
			return '';
		}

		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		if ( '' === $url || ! self::has_valid_web_url_parts( $url ) ) {
			self::add_invalid_popup_url_error();
			return self::get_popup_image_url();
		}

		return $url;
	}

	/** Return the saved popup URL only if it is still a safe HTTP(S) URL. */
	public static function get_popup_image_url(): string {
		$value = get_option( self::POPUP_OPTION_NAME, '' );
		if ( ! is_string( $value ) ) {
			return '';
		}

		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		return '' !== $url && self::has_valid_web_url_parts( $url ) ? $url : '';
	}

	/** Return the saved default URL only if it is still a safe HTTP(S) URL. */
	public static function get_default_image_url(): string {
		$value = get_option( self::OPTION_NAME, '' );
		if ( ! is_string( $value ) ) {
			return '';
		}

		$url = esc_url_raw( $value, array( 'http', 'https' ) );
		return '' !== $url && self::has_valid_web_url_parts( $url ) ? $url : '';
	}

	/** Render the settings form, Media Library chooser, and image preview. */
	public function render_settings_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Aspire settings.', 'aspire-core' ), '', array( 'response' => 403 ) );
		}

		$saved_url   = self::get_default_image_url();
		$preview_url = '' !== $saved_url ? $saved_url : ASPIRE_CORE_URL . 'assets/images/default-branch.svg';
		$popup_url   = self::get_popup_image_url();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Aspire Settings', 'aspire-core' ); ?></h1>
			<p><?php esc_html_e( 'Choose a global image for branches without a featured image. A branch featured image always takes priority.', 'aspire-core' ); ?></p>
			<?php settings_errors(); ?>
			<form action="options.php" method="post">
				<?php settings_fields( self::OPTION_GROUP ); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( self::OPTION_NAME ); ?>"><?php esc_html_e( 'Global Default Branch Image', 'aspire-core' ); ?></label></th>
							<td>
								<input type="url" class="regular-text" id="<?php echo esc_attr( self::OPTION_NAME ); ?>" name="<?php echo esc_attr( self::OPTION_NAME ); ?>" value="<?php echo esc_attr( $saved_url ); ?>" maxlength="2048" autocomplete="url" />
								<p class="description"><?php esc_html_e( 'Select an image from the Media Library or enter a public HTTP/HTTPS image URL. Leave empty to use the bundled placeholder.', 'aspire-core' ); ?></p>
								<p class="aspire-branch-image-controls">
									<button type="button" class="button" id="aspire-branch-image-upload" data-uploader-title="<?php echo esc_attr__( 'Select Global Default Branch Image', 'aspire-core' ); ?>" data-uploader-button="<?php echo esc_attr__( 'Use this image', 'aspire-core' ); ?>"><?php esc_html_e( 'Choose from Media Library', 'aspire-core' ); ?></button>
									<button type="button" class="button button-secondary" id="aspire-branch-image-remove" <?php disabled( '' === $saved_url ); ?>><?php esc_html_e( 'Use Bundled Placeholder', 'aspire-core' ); ?></button>
								</p>
								<img id="aspire-branch-image-preview" class="aspire-branch-image-preview" src="<?php echo esc_url( $preview_url, array( 'http', 'https' ) ); ?>" alt="<?php echo esc_attr__( 'Global default branch image preview', 'aspire-core' ); ?>" data-fallback-url="<?php echo esc_url( ASPIRE_CORE_URL . 'assets/images/default-branch.svg', array( 'http', 'https' ) ); ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( self::POPUP_OPTION_NAME ); ?>"><?php esc_html_e( 'Website Popup Image', 'aspire-core' ); ?></label></th>
							<td>
								<input type="url" class="regular-text" id="<?php echo esc_attr( self::POPUP_OPTION_NAME ); ?>" name="<?php echo esc_attr( self::POPUP_OPTION_NAME ); ?>" value="<?php echo esc_attr( $popup_url ); ?>" maxlength="2048" autocomplete="url" />
								<p class="description"><?php esc_html_e( 'Choose an image from the Media Library or enter a public HTTP/HTTPS image URL. Leave empty when no global popup image is configured.', 'aspire-core' ); ?></p>
								<p class="aspire-branch-image-controls">
									<button type="button" class="button" id="aspire-popup-image-upload" data-uploader-title="<?php echo esc_attr__( 'Select Website Popup Image', 'aspire-core' ); ?>" data-uploader-button="<?php echo esc_attr__( 'Use this image', 'aspire-core' ); ?>"><?php esc_html_e( 'Choose from Media Library', 'aspire-core' ); ?></button>
									<button type="button" class="button button-secondary" id="aspire-popup-image-remove" <?php disabled( '' === $popup_url ); ?>><?php esc_html_e( 'Remove Popup Image', 'aspire-core' ); ?></button>
								</p>
								<img id="aspire-popup-image-preview" class="aspire-branch-image-preview"<?php if ( '' !== $popup_url ) : ?> src="<?php echo esc_url( $popup_url, array( 'http', 'https' ) ); ?>"<?php endif; ?> alt="<?php echo esc_attr__( 'Website popup image preview', 'aspire-core' ); ?>"<?php echo '' === $popup_url ? ' hidden="hidden"' : ''; ?> />
							</td>
						</tr>
					</tbody>
				</table>
				<?php submit_button( __( 'Save Aspire Settings', 'aspire-core' ) ); ?>
			</form>
		</div>
		<?php
	}

	/** Load the Media Library uploader script only on the settings screen. */
	public function enqueue_admin_assets( string $hook_suffix ): void {
		if ( null === $this->settings_page_hook || $this->settings_page_hook !== $hook_suffix ) {
			return;
		}

		wp_enqueue_media();
		wp_enqueue_style(
			'aspire-branch-settings',
			ASPIRE_CORE_URL . 'assets/css/aspire-branch-settings.css',
			array(),
			ASPIRE_CORE_VERSION
		);
		wp_enqueue_script(
			'aspire-branch-settings',
			ASPIRE_CORE_URL . 'assets/admin/aspire-branch-settings.js',
			array( 'jquery', 'media-editor', 'media-views' ),
			ASPIRE_CORE_VERSION,
			true
		);
	}

	/** Check URL scheme/host and reject embedded credentials or invalid ports. */
	private static function has_valid_web_url_parts( string $url ): bool {
		$parts  = wp_parse_url( $url );
		$scheme = is_array( $parts ) && isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = is_array( $parts ) && isset( $parts['host'] ) ? (string) $parts['host'] : '';
		$credentials = is_array( $parts ) && ( isset( $parts['user'] ) || isset( $parts['pass'] ) );
		$invalid_port = is_array( $parts ) && isset( $parts['port'] ) && ( 1 > (int) $parts['port'] || 65535 < (int) $parts['port'] );

		return in_array( $scheme, array( 'http', 'https' ), true ) && '' !== $host && ! $credentials && ! $invalid_port;
	}

	/** Add a Settings API validation error for an invalid URL. */
	private static function add_invalid_url_error(): void {
		add_settings_error(
			self::OPTION_NAME,
			'aspire_invalid_default_branch_image_url',
			__( 'Enter a valid HTTP or HTTPS URL, or choose an image from the Media Library.', 'aspire-core' ),
			'error'
		);
	}

	/** Add a Settings API validation error for an invalid popup image URL. */
	private static function add_invalid_popup_url_error(): void {
		add_settings_error(
			self::POPUP_OPTION_NAME,
			'aspire_invalid_popup_image_url',
			__( 'Enter a valid HTTP or HTTPS popup image URL, or choose an image from the Media Library.', 'aspire-core' ),
			'error'
		);
	}
}
