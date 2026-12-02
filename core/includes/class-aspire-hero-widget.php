<?php
declare( strict_types=1 );
/**
 * Editable diagnostic-services hero Elementor widget.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( \Elementor\Widget_Base::class ) ) {
	return;
}

final class Aspire_Hero_Widget extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'aspire-hero-widget';
	}

	public function get_title(): string {
		return esc_html__( 'Aspire Hero', 'aspire-core' );
	}

	public function get_icon(): string {
		return 'eicon-banner';
	}

	public function get_categories(): array {
		return array( 'aspire-ui' );
	}

	public function get_keywords(): array {
		return array( 'aspire', 'hero', 'healthcare', 'diagnostics', 'services' );
	}

	public function get_style_depends(): array {
		return array( 'aspire-hero-widget' );
	}

	/** Register the hero copy, CTA buttons, image, and editable service strip. */
	protected function register_controls(): void {
		$this->start_controls_section(
			'aspire_hero_content',
			array(
				'label' => esc_html__( 'Hero Content', 'aspire-core' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'heading',
			array(
				'label'       => esc_html__( 'Main Heading', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( 'Trusted Healthcare for', 'aspire-core' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'heading_highlight',
			array(
				'label'       => esc_html__( 'Red Highlight Text', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'This phrase is highlighted in red after the main heading.', 'aspire-core' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'subheading',
			array(
				'label'       => esc_html__( 'Subheading', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'default'     => esc_html__( 'Trusted diagnostics, accurate results, and compassionate care for every family.', 'aspire-core' ),
				'rows'        => 3,
				'label_block' => true,
			)
		);

		$this->add_control(
			'background_image',
			array(
				'label'      => esc_html__( 'Background Image', 'aspire-core' ),
				'type'       => \Elementor\Controls_Manager::MEDIA,
				'media_type' => 'image',
				'default'    => array( 'url' => ASPIRE_CORE_URL . 'assets/images/aspire-hero-default.jpg' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'aspire_hero_buttons',
			array(
				'label' => esc_html__( 'Call to Action Buttons', 'aspire-core' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'button_one_text',
			array(
				'label'   => esc_html__( 'Button 1 Text', 'aspire-core' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Book a Test', 'aspire-core' ),
			)
		);
		$this->add_control(
			'button_one_url',
			array(
				'label'       => esc_html__( 'Button 1 URL', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
				'default'     => array( 'url' => '' ),
				'options'     => array( 'url', 'is_external', 'nofollow' ),
			)
		);
		$this->add_control(
			'button_two_text',
			array(
				'label'   => esc_html__( 'Button 2 Text', 'aspire-core' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'View Services', 'aspire-core' ),
			)
		);
		$this->add_control(
			'button_two_url',
			array(
				'label'       => esc_html__( 'Button 2 URL', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
				'default'     => array( 'url' => '' ),
				'options'     => array( 'url', 'is_external', 'nofollow' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'aspire_hero_services',
			array(
				'label' => esc_html__( 'Services Strip', 'aspire-core' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$service_repeater = new \Elementor\Repeater();
		$service_repeater->add_control(
			'service_title',
			array(
				'label'       => esc_html__( 'Service Name', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
				'placeholder' => esc_html__( 'e.g. Pathology', 'aspire-core' ),
			)
		);
		$this->add_control(
			'service_items',
			array(
				'label'       => esc_html__( 'Services', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $service_repeater->get_controls(),
				'title_field' => '{{{ service_title }}}',
				'default'     => array(
					array( 'service_title' => esc_html__( 'Pathology', 'aspire-core' ) ),
					array( 'service_title' => esc_html__( 'Radiology', 'aspire-core' ) ),
					array( 'service_title' => esc_html__( 'Clinics', 'aspire-core' ) ),
					array( 'service_title' => esc_html__( 'Home Nursing', 'aspire-core' ) ),
					array( 'service_title' => esc_html__( 'Pharmacy', 'aspire-core' ) ),
				),
			)
		);
		$this->end_controls_section();
	}

	/** Render the hero, highlighting the configured phrase without allowing editor HTML. */
	protected function render(): void {
		$settings          = $this->get_settings_for_display();
		$heading           = isset( $settings['heading'] ) && is_string( $settings['heading'] ) ? sanitize_text_field( $settings['heading'] ) : '';
		$highlight         = isset( $settings['heading_highlight'] ) && is_string( $settings['heading_highlight'] ) ? sanitize_text_field( $settings['heading_highlight'] ) : '';
		$subheading        = isset( $settings['subheading'] ) && is_string( $settings['subheading'] ) ? sanitize_textarea_field( $settings['subheading'] ) : '';
		$image             = isset( $settings['background_image'] ) && is_array( $settings['background_image'] ) ? $settings['background_image'] : array();
		$image_id          = isset( $image['id'] ) ? absint( $image['id'] ) : 0;
		$image_url         = isset( $image['url'] ) && is_string( $image['url'] ) ? esc_url_raw( $image['url'], array( 'http', 'https' ) ) : '';
		$button_one_text   = isset( $settings['button_one_text'] ) && is_string( $settings['button_one_text'] ) ? sanitize_text_field( $settings['button_one_text'] ) : '';
		$button_one_link   = isset( $settings['button_one_url'] ) && is_array( $settings['button_one_url'] ) ? $settings['button_one_url'] : array();
		$button_two_text   = isset( $settings['button_two_text'] ) && is_string( $settings['button_two_text'] ) ? sanitize_text_field( $settings['button_two_text'] ) : '';
		$button_two_link   = isset( $settings['button_two_url'] ) && is_array( $settings['button_two_url'] ) ? $settings['button_two_url'] : array();
		$services          = isset( $settings['service_items'] ) && is_array( $settings['service_items'] ) ? $settings['service_items'] : array();
		$title_id          = wp_unique_id( 'aspire-hero-title-' );
		$services_id       = wp_unique_id( 'aspire-hero-services-' );
		?>
		<div class="aspire-hero-widget">
			<section class="aspire-hero" aria-labelledby="<?php echo esc_attr( $title_id ); ?>">
				<div class="aspire-hero__background" aria-hidden="true">
					<?php if ( 0 < $image_id ) : ?>
						<?php
						$image_html = wp_get_attachment_image(
							$image_id,
						'full',
						false,
						array(
							'class'       => 'aspire-hero__background-image',
							'alt'         => '',
							'aria-hidden' => 'true',
							'loading'     => 'eager',
							'decoding'    => 'async',
						)
						);
						if ( is_string( $image_html ) ) {
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() returns escaped image markup.
							echo $image_html;
						}
						?>
					<?php elseif ( '' !== $image_url ) : ?>
						<img class="aspire-hero__background-image" src="<?php echo esc_url( $image_url, array( 'http', 'https' ) ); ?>" alt="" aria-hidden="true" loading="eager" decoding="async" />
					<?php endif; ?>
				</div>
				<div class="aspire-hero__container">
					<div class="aspire-hero__copy">
						<h1 class="aspire-hero__heading aspire-hero__fade-in" id="<?php echo esc_attr( $title_id ); ?>"><?php $this->render_heading( $heading, $highlight ); ?></h1>
						<?php if ( '' !== $subheading ) : ?>
							<p class="aspire-hero__subheading aspire-hero__fade-in"><?php echo nl2br( esc_html( $subheading ) ); ?></p>
						<?php endif; ?>
						<div class="aspire-hero__buttons aspire-hero__fade-in">
							<?php $this->render_button( $button_one_text, $button_one_link, 'aspire-hero__button--primary' ); ?>
							<?php $this->render_button( $button_two_text, $button_two_link, 'aspire-hero__button--secondary' ); ?>
						</div>
					</div>
				</div>
			</section>

			<?php if ( ! empty( $services ) ) : ?>
				<section class="aspire-hero__services" id="<?php echo esc_attr( $services_id ); ?>" aria-label="<?php echo esc_attr__( 'Our services', 'aspire-core' ); ?>">
					<ul class="aspire-hero__services-list">
						<?php foreach ( $services as $service ) : ?>
							<?php
							if ( ! is_array( $service ) ) {
								continue;
							}
							$service_title = isset( $service['service_title'] ) && is_string( $service['service_title'] ) ? sanitize_text_field( $service['service_title'] ) : '';
							if ( '' === $service_title ) {
								continue;
							}
							$icon_html = self::get_service_icon_markup( $service_title );
							?>
							<li class="aspire-hero__service-item">
								<span class="aspire-hero__service-icon" aria-hidden="true">
									<?php if ( '' !== $icon_html ) : ?>
										<?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Elementor's Icons_Manager returns rendered icon markup. ?>
										<?php echo $icon_html; ?>
									<?php else : ?>
										<svg viewBox="0 0 24 24" focusable="false"><path d="M12 3v18M3 12h18"/><circle cx="12" cy="12" r="9"/></svg>
									<?php endif; ?>
								</span>
								<span class="aspire-hero__service-title"><?php echo esc_html( $service_title ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>
		</div>
		<?php
	}

	/** Print escaped heading segments and only the selected red phrase as markup. */
	private function render_heading( string $heading, string $highlight ): void {
		if ( '' === $heading && '' === $highlight ) {
			return;
		}
		if ( '' === $highlight ) {
			echo esc_html( $heading );
			return;
		}

		$position = stripos( $heading, $highlight );
		if ( false === $position ) {
			echo esc_html( $heading );
			if ( '' !== $heading ) {
				echo ' ';
			}
			?>
			<span class="aspire-hero__heading-highlight"><?php echo esc_html( $highlight ); ?></span>
			<?php
			return;
		}

		echo esc_html( substr( $heading, 0, $position ) );
		$matched = substr( $heading, $position, strlen( $highlight ) );
		?>
		<span class="aspire-hero__heading-highlight"><?php echo esc_html( $matched ); ?></span><?php echo esc_html( substr( $heading, $position + strlen( $highlight ) ) ); ?>
		<?php
	}

	/** Render a button or a non-interactive preview until its URL is supplied. */
	private function render_button( string $text, array $link, string $class_name ): void {
		if ( '' === $text ) {
			return;
		}
		$url = isset( $link['url'] ) && is_string( $link['url'] ) ? esc_url_raw( $link['url'] ) : '';
		?>
		<?php if ( '' !== $url ) : ?>
			<a class="aspire-hero__button <?php echo esc_attr( $class_name ); ?>" href="<?php echo esc_url( $url ); ?>"<?php echo self::get_link_target_attributes( $link ); ?>><?php echo esc_html( $text ); ?></a>
		<?php else : ?>
			<span class="aspire-hero__button <?php echo esc_attr( $class_name ); ?>" aria-disabled="true"><?php echo esc_html( $text ); ?></span>
		<?php endif; ?>
		<?php
	}

	/** Return fixed inline SVG icons selected by the sanitized service label. */
	private static function get_service_icon_markup( string $service_title ): string {
		$icons = array(
			'pathology'    => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 3h6M10 3v6l-5.2 8.4A2 2 0 0 0 6.5 20h11a2 2 0 0 0 1.7-2.6L14 9V3M7.5 16h9"/></svg>',
			'radiology'    => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.5v4M12 17.5v4M2.5 12h4m11 0h4M5.3 5.3l2.8 2.8m7.8 7.8 2.8 2.8m0-13.4-2.8 2.8m-7.8 7.8-2.8 2.8"/><circle cx="12" cy="12" r="3.5"/><circle cx="12" cy="12" r="8.5"/></svg>',
			'clinics'      => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 21h18M5 21V6h14v15M9 6V3h6v3M9 10h2m2 0h2M9 14h2m2 0h2M10 21v-3h4v3"/></svg>',
			'home-nursing' => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m3 10 9-7 9 7M5.5 9v11h13V9M12 12v6m-3-3h6"/></svg>',
			'pharmacy'     => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M8.2 4.2a4.5 4.5 0 0 0-6.4 6.4l11.6 11.6a4.5 4.5 0 0 0 6.4-6.4L8.2 4.2Z"/><path d="m5 13 6.4-6.4"/></svg>',
			'default'      => '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="9"/><path d="M12 7v10M7 12h10"/></svg>',
		);

		$key = sanitize_title( $service_title );
		return $icons[ $key ] ?? $icons['default'];
	}

	/** Build safe target/rel attributes for a URL control setting. */
	private static function get_link_target_attributes( array $link ): string {
		if ( ! empty( $link['is_external'] ) ) {
			$rel = ! empty( $link['nofollow'] ) ? 'noopener noreferrer nofollow' : 'noopener noreferrer';
			return ' target="_blank" rel="' . esc_attr( $rel ) . '"';
		}
		return ! empty( $link['nofollow'] ) ? ' rel="nofollow"' : '';
	}
}
