<?php
declare( strict_types=1 );
/**
 * Editable, responsive three-bar Aspire header Elementor widget.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( \Elementor\Widget_Base::class ) ) {
	return;
}

final class Aspire_Header_Widget extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'aspire-header-widget';
	}

	public function get_title(): string {
		return esc_html__( 'Aspire Header', 'aspire-core' );
	}

	public function get_icon(): string {
		return 'eicon-nav-menu';
	}

	public function get_categories(): array {
		return array( 'aspire-ui' );
	}

	public function get_keywords(): array {
		return array( 'aspire', 'header', 'navigation', 'logo', 'reports', 'cart' );
	}

	public function get_style_depends(): array {
		return array( 'aspire-header-widget' );
	}

	/** Register a compact control panel for the content specified by the site owner. */
	protected function register_controls(): void {
		$this->start_controls_section(
			'aspire_header_content',
			array(
				'label' => esc_html__( 'Header Content', 'aspire-core' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'logo_image',
			array(
				'label'      => esc_html__( 'Logo', 'aspire-core' ),
				'type'       => \Elementor\Controls_Manager::MEDIA,
				'media_type' => 'image',
				'default'    => array( 'url' => '' ),
			)
		);

		$this->add_control(
			'phone_number',
			array(
				'label'       => esc_html__( 'Phone', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => (string) get_option( 'aspire_lab_helpline', '' ),
				'placeholder' => esc_html__( 'Enter a phone number', 'aspire-core' ),
			)
		);

		$this->add_control(
			'reports_text',
			array(
				'label'   => esc_html__( 'Download Reports Button Text', 'aspire-core' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Download Reports', 'aspire-core' ),
			)
		);

		$this->add_control(
			'reports_url',
			array(
				'label'       => esc_html__( 'Download Reports Button URL', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://example.com/reports', 'aspire-core' ),
				'default'     => array( 'url' => '' ),
				'options'     => array( 'url', 'is_external', 'nofollow' ),
			)
		);

		$nav_repeater = new \Elementor\Repeater();
		$nav_repeater->add_control(
			'link_title',
			array(
				'label'       => esc_html__( 'Link Text', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
				'placeholder' => esc_html__( 'e.g. Services', 'aspire-core' ),
			)
		);
		$nav_repeater->add_control(
			'link_url',
			array(
				'label'       => esc_html__( 'Link URL', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => esc_html__( 'https://example.com/page', 'aspire-core' ),
				'default'     => array( 'url' => '' ),
				'options'     => array( 'url', 'is_external', 'nofollow' ),
			)
		);
		$this->add_control(
			'navigation_links',
			array(
				'label'       => esc_html__( 'Nav Links', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $nav_repeater->get_controls(),
				'title_field' => '{{{ link_title }}}',
				'default'     => array(
					array( 'link_title' => esc_html__( 'Services', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/services/' ) ) ),
					array( 'link_title' => esc_html__( 'Branches', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/branches/' ) ) ),
					array( 'link_title' => esc_html__( 'Book a Test', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/book-a-test/' ) ) ),
					array( 'link_title' => esc_html__( 'About Us', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/about-us/' ) ) ),
					array( 'link_title' => esc_html__( 'Contact', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/contact-us/' ) ) ),
				),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'aspire_header_social_links',
			array(
				'label' => esc_html__( 'Top Bar Social Links', 'aspire-core' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		foreach ( self::get_social_networks() as $network => $label ) {
			$this->add_control(
				'social_' . $network,
				array(
					'label'       => sprintf( esc_html__( '%s URL', 'aspire-core' ), $label ),
					'type'        => \Elementor\Controls_Manager::URL,
					'placeholder' => 'https://',
					'default'     => array( 'url' => '' ),
					'options'     => array( 'url', 'is_external', 'nofollow' ),
				)
			);
		}
		$this->end_controls_section();
	}

	/** Render a three-bar responsive header with accessible inline SVG icons. */
	protected function render(): void {
		$settings        = $this->get_settings_for_display();
		$logo            = isset( $settings['logo_image'] ) && is_array( $settings['logo_image'] ) ? $settings['logo_image'] : array();
		$logo_url        = isset( $logo['url'] ) && is_string( $logo['url'] ) ? esc_url_raw( $logo['url'], array( 'http', 'https' ) ) : '';
		$logo_alt        = isset( $logo['alt'] ) && is_string( $logo['alt'] ) ? sanitize_text_field( $logo['alt'] ) : '';
		$site_name       = sanitize_text_field( (string) get_bloginfo( 'name' ) );
		$phone_number    = isset( $settings['phone_number'] ) && is_string( $settings['phone_number'] ) ? sanitize_text_field( $settings['phone_number'] ) : '';
		$phone_href      = preg_replace( '/[^0-9+]/', '', $phone_number );
		$phone_href      = is_string( $phone_href ) ? $phone_href : '';
		$reports_text    = isset( $settings['reports_text'] ) && is_string( $settings['reports_text'] ) ? sanitize_text_field( $settings['reports_text'] ) : '';
		$reports_link    = isset( $settings['reports_url'] ) && is_array( $settings['reports_url'] ) ? $settings['reports_url'] : array();
		$reports_url     = isset( $reports_link['url'] ) && is_string( $reports_link['url'] ) ? esc_url_raw( $reports_link['url'] ) : '';
		$navigation      = isset( $settings['navigation_links'] ) && is_array( $settings['navigation_links'] ) ? $settings['navigation_links'] : array();
		$search_input_id = wp_unique_id( 'aspire-header-search-' );
		$cart_url        = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
		$cart_url        = is_string( $cart_url ) && '' !== $cart_url ? $cart_url : home_url( '/' );
		$cart_count      = self::get_cart_count();
		?>
		<header class="aspire-header" aria-label="<?php echo esc_attr( __( 'Aspire site header', 'aspire-core' ) ); ?>">
			<div class="aspire-header__top-bar">
				<div class="aspire-header__container aspire-header__top-inner">
					<div class="aspire-header__socials" role="group" aria-label="<?php echo esc_attr__( 'Social media', 'aspire-core' ); ?>">
						<?php foreach ( self::get_social_networks() as $network => $label ) : ?>
							<?php
							$link_settings = isset( $settings[ 'social_' . $network ] ) && is_array( $settings[ 'social_' . $network ] ) ? $settings[ 'social_' . $network ] : array();
							$social_url    = isset( $link_settings['url'] ) && is_string( $link_settings['url'] ) ? esc_url_raw( $link_settings['url'] ) : '';
							$icon_markup   = self::get_social_icon( $network );
							?>
							<?php if ( '' !== $social_url ) : ?>
								<a class="aspire-header__social-link" href="<?php echo esc_url( $social_url ); ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>"<?php echo self::get_link_target_attributes( $link_settings ); ?>>
									<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG selected by a fixed network key. ?>
									<?php echo $icon_markup; ?>
								</a>
							<?php else : ?>
								<span class="aspire-header__social-link aspire-header__social-link--static" role="img" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>">
									<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static inline SVG selected by a fixed network key. ?>
									<?php echo $icon_markup; ?>
								</span>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
					<p class="aspire-header__top-note"><?php esc_html_e( 'Trusted care. Clear answers.', 'aspire-core' ); ?></p>
				</div>
			</div>

			<div class="aspire-header__middle-bar">
				<div class="aspire-header__container aspire-header__middle-inner">
					<a class="aspire-header__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $site_name !== '' ? $site_name : __( 'Home', 'aspire-core' ) ); ?>">
						<?php if ( '' !== $logo_url ) : ?>
							<img src="<?php echo esc_url( $logo_url, array( 'http', 'https' ) ); ?>" alt="<?php echo esc_attr( '' !== $logo_alt ? $logo_alt : $site_name ); ?>" loading="eager" decoding="async" />
						<?php else : ?>
							<span class="aspire-header__site-name"><?php echo esc_html( $site_name ); ?></span>
						<?php endif; ?>
					</a>

					<div class="aspire-header__reports-wrap">
						<?php if ( '' !== $reports_text && '' !== $reports_url ) : ?>
							<a class="aspire-header__reports-button" href="<?php echo esc_url( $reports_url ); ?>"<?php echo self::get_link_target_attributes( $reports_link ); ?>>
								<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3v11m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
								<span><?php echo esc_html( $reports_text ); ?></span>
							</a>
						<?php elseif ( '' !== $reports_text ) : ?>
							<span class="aspire-header__reports-button aspire-header__reports-button--unlinked" aria-disabled="true">
								<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3v11m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
								<span><?php echo esc_html( $reports_text ); ?></span>
							</span>
						<?php endif; ?>
					</div>

					<div class="aspire-header__phone-wrap">
						<div class="aspire-header__phone">
							<span class="aspire-header__phone-icon" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M6.6 2.8 9.4 2a1.7 1.7 0 0 1 2 1l1.1 3.1a1.7 1.7 0 0 1-.5 1.9l-1.7 1.4a14.1 14.1 0 0 0 5.3 5.3l1.4-1.7a1.7 1.7 0 0 1 1.9-.5l3.1 1.1a1.7 1.7 0 0 1 1 2l-.8 2.8a2.4 2.4 0 0 1-2.3 1.8C10.5 20.2 3.8 13.5 3.5 4.9a2.4 2.4 0 0 1 1.8-2.1z"/></svg></span>
							<span class="aspire-header__phone-copy">
								<span class="aspire-header__phone-label"><?php esc_html_e( 'Call us', 'aspire-core' ); ?></span>
								<?php if ( '' !== $phone_href ) : ?>
									<a class="aspire-header__phone-number" href="<?php echo esc_url( 'tel:' . $phone_href ); ?>"><?php echo esc_html( $phone_number ); ?></a>
								<?php else : ?>
									<span class="aspire-header__phone-number"><?php echo esc_html( $phone_number ); ?></span>
								<?php endif; ?>
							</span>
						</div>
					</div>

					<form class="aspire-header__search" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
						<label class="screen-reader-text" for="<?php echo esc_attr( $search_input_id ); ?>"><?php esc_html_e( 'Search this site', 'aspire-core' ); ?></label>
						<input id="<?php echo esc_attr( $search_input_id ); ?>" type="search" name="s" placeholder="<?php echo esc_attr__( 'Search tests and services…', 'aspire-core' ); ?>" value="<?php echo esc_attr( get_search_query( false ) ); ?>" />
						<button type="submit" aria-label="<?php echo esc_attr__( 'Search', 'aspire-core' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="10.8" cy="10.8" r="6.5"/><path d="m16 16 5 5"/></svg></button>
					</form>

					<a class="aspire-header__cart" href="<?php echo esc_url( $cart_url ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Cart, %d items', 'aspire-core' ), $cart_count ) ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 4h2l2.1 10.1a2 2 0 0 0 2 1.6h8.7a2 2 0 0 0 1.9-1.5L21 8H6"/><circle cx="10" cy="20" r="1.2"/><circle cx="18" cy="20" r="1.2"/></svg>
						<span class="aspire-header__cart-count" aria-hidden="true"><?php echo esc_html( (string) $cart_count ); ?></span>
					</a>
				</div>
			</div>

			<div class="aspire-header__bottom-bar">
				<nav class="aspire-header__container aspire-header__navigation" aria-label="<?php echo esc_attr__( 'Primary navigation', 'aspire-core' ); ?>">
					<a class="aspire-header__home-link" href="<?php echo esc_url( home_url( '/' ) ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m3 10 9-7 9 7M5.5 9v11h13V9M9 20v-7h6v7"/></svg>
						<span><?php esc_html_e( 'Home', 'aspire-core' ); ?></span>
					</a>
					<ul class="aspire-header__nav-list">
						<?php foreach ( $navigation as $item ) : ?>
							<?php
							if ( ! is_array( $item ) ) {
								continue;
							}
							$link_title = isset( $item['link_title'] ) && is_string( $item['link_title'] ) ? sanitize_text_field( $item['link_title'] ) : '';
							$link_settings = isset( $item['link_url'] ) && is_array( $item['link_url'] ) ? $item['link_url'] : array();
							$link_url = isset( $link_settings['url'] ) && is_string( $link_settings['url'] ) ? esc_url_raw( $link_settings['url'] ) : '';
							if ( '' === $link_title ) {
								continue;
							}
							?>
							<li>
								<?php if ( '' !== $link_url ) : ?>
									<a href="<?php echo esc_url( $link_url ); ?>"<?php echo self::get_link_target_attributes( $link_settings ); ?>><?php echo esc_html( $link_title ); ?></a>
								<?php else : ?>
									<span><?php echo esc_html( $link_title ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				</nav>
			</div>
		</header>
		<?php
	}

	/** Return exactly the five requested networks in display order. */
	private static function get_social_networks(): array {
		return array(
			'facebook'  => __( 'Facebook', 'aspire-core' ),
			'twitter'   => __( 'Twitter', 'aspire-core' ),
			'linkedin'  => __( 'LinkedIn', 'aspire-core' ),
			'instagram' => __( 'Instagram', 'aspire-core' ),
			'youtube'   => __( 'YouTube', 'aspire-core' ),
		);
	}

	/** Return fixed, sanitized SVG markup for one of the five known social networks. */
	private static function get_social_icon( string $network ): string {
		$icons = array(
			'facebook'  => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M13.6 21v-8.2h2.8l.4-3.2h-3.2v-2c0-.9.3-1.5 1.6-1.5H17V3.2c-.3 0-1.3-.2-2.5-.2-2.5 0-4.2 1.5-4.2 4.3v2.3H7.5v3.2h2.8V21h3.3z"/></svg>',
			'twitter'   => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M23.95 4.57a10 10 0 0 1-2.83.78 4.96 4.96 0 0 0 2.17-2.72 9.9 9.9 0 0 1-3.13 1.2 4.92 4.92 0 0 0-8.39 4.49A13.98 13.98 0 0 1 1.64 3.16a4.93 4.93 0 0 0 1.52 6.58 4.9 4.9 0 0 1-2.23-.62v.06a4.93 4.93 0 0 0 3.95 4.83 4.9 4.9 0 0 1-2.22.08 4.94 4.94 0 0 0 4.6 3.42A9.9 9.9 0 0 1 0 19.54a13.96 13.96 0 0 0 7.56 2.22c9.05 0 14-7.5 14-14v-.64a10 10 0 0 0 2.46-2.55z"/></svg>',
			'linkedin'  => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M5.17 3.5a2.17 2.17 0 1 1 0 4.34 2.17 2.17 0 0 1 0-4.34zM3.3 9.3h3.75V21H3.3V9.3zm5.9 0h3.6v1.6h.05a3.95 3.95 0 0 1 3.55-1.95c3.8 0 4.5 2.5 4.5 5.75V21h-3.75v-5.6c0-1.33-.03-3.05-1.86-3.05-1.86 0-2.14 1.45-2.14 2.95V21H9.2V9.3z"/></svg>',
			'instagram' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="17.5" cy="6.8" r="1"/></svg>',
			'youtube'   => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M23.5 6.2a3 3 0 0 0-2.1-2.1C19.5 3.6 12 3.6 12 3.6s-7.5 0-9.4.5A3 3 0 0 0 .5 6.2 31 31 0 0 0 0 12a31 31 0 0 0 .5 5.8 3 3 0 0 0 2.1 2.1c1.9.5 9.4.5 9.4.5s7.5 0 9.4-.5a3 3 0 0 0 2.1-2.1A31 31 0 0 0 24 12a31 31 0 0 0-.5-5.8z"/><path fill="#B30000" d="M9.6 15.6V8.4L15.8 12l-6.2 3.6z"/></svg>',
		);
		return $icons[ $network ] ?? '';
	}

	/** Build safe target/rel attributes for Elementor URL control settings. */
	private static function get_link_target_attributes( array $link ): string {
		if ( ! empty( $link['is_external'] ) ) {
			$rel = ! empty( $link['nofollow'] ) ? 'noopener noreferrer nofollow' : 'noopener noreferrer';
			return ' target="_blank" rel="' . esc_attr( $rel ) . '"';
		}
		return ! empty( $link['nofollow'] ) ? ' rel="nofollow"' : '';
	}

	/** Get cart count using WooCommerce's public API when the cart is available. */
	private static function get_cart_count(): int {
		if ( ! function_exists( 'WC' ) ) {
			return 0;
		}
		$woocommerce = WC();
		$cart = is_object( $woocommerce ) && isset( $woocommerce->cart ) ? $woocommerce->cart : null;
		return is_object( $cart ) && method_exists( $cart, 'get_cart_contents_count' ) ? absint( $cart->get_cart_contents_count() ) : 0;
	}
}
