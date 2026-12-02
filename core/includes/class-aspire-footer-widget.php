<?php
declare( strict_types=1 );
/**
 * Editable four-column Aspire footer Elementor widget.
 *
 * @package Aspire_Core
 */

if ( ! defined( 'ABSPATH' ) || ! class_exists( \Elementor\Widget_Base::class ) ) {
	return;
}

final class Aspire_Footer_Widget extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'aspire-footer-widget';
	}

	public function get_title(): string {
		return esc_html__( 'Aspire Footer', 'aspire-core' );
	}

	public function get_icon(): string {
		return 'eicon-footer';
	}

	public function get_categories(): array {
		return array( 'aspire-ui' );
	}

	public function get_keywords(): array {
		return array( 'aspire', 'footer', 'about', 'quick links', 'services', 'contact' );
	}

	public function get_style_depends(): array {
		return array( 'aspire-footer-widget' );
	}

	/** Register the four footer columns and copyright text. */
	protected function register_controls(): void {
		$this->start_controls_section(
			'aspire_footer_columns',
			array(
				'label' => esc_html__( 'Footer Columns', 'aspire-core' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'about_heading',
			array(
				'label'   => esc_html__( 'About Heading', 'aspire-core' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'About Aspire', 'aspire-core' ),
			)
		);
		$this->add_control(
			'about_text',
			array(
				'label'       => esc_html__( 'About Text', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'default'     => esc_html__( 'Aspire Lahore Lab provides diagnostic services to patients and healthcare partners in the community.', 'aspire-core' ),
				'rows'        => 5,
				'label_block' => true,
			)
		);

		$this->add_control(
			'quick_links_heading',
			array(
				'label'   => esc_html__( 'Quick Links Heading', 'aspire-core' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Quick Links', 'aspire-core' ),
			)
		);
		$quick_links_repeater = new \Elementor\Repeater();
		$quick_links_repeater->add_control(
			'link_title',
			array(
				'label'       => esc_html__( 'Link Text', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
			)
		);
		$quick_links_repeater->add_control(
			'link_url',
			array(
				'label'       => esc_html__( 'Link URL', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
				'default'     => array( 'url' => '' ),
				'options'     => array( 'url', 'is_external', 'nofollow' ),
			)
		);
		$this->add_control(
			'quick_links',
			array(
				'label'       => esc_html__( 'Quick Links', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $quick_links_repeater->get_controls(),
				'title_field' => '{{{ link_title }}}',
				'default'     => array(
					array( 'link_title' => esc_html__( 'Home', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/' ) ) ),
					array( 'link_title' => esc_html__( 'Branches', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/branches/' ) ) ),
					array( 'link_title' => esc_html__( 'Book a Test', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/book-a-test/' ) ) ),
					array( 'link_title' => esc_html__( 'Contact Us', 'aspire-core' ), 'link_url' => array( 'url' => home_url( '/contact-us/' ) ) ),
				),
			)
		);

		$this->add_control(
			'services_heading',
			array(
				'label'   => esc_html__( 'Services Heading', 'aspire-core' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Our Services', 'aspire-core' ),
			)
		);
		$services_repeater = new \Elementor\Repeater();
		$services_repeater->add_control(
			'service_title',
			array(
				'label'       => esc_html__( 'Service Text', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => '',
				'label_block' => true,
			)
		);
		$services_repeater->add_control(
			'service_url',
			array(
				'label'       => esc_html__( 'Service URL', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::URL,
				'placeholder' => 'https://',
				'default'     => array( 'url' => '' ),
				'options'     => array( 'url', 'is_external', 'nofollow' ),
			)
		);
		$this->add_control(
			'service_links',
			array(
				'label'       => esc_html__( 'Services', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::REPEATER,
				'fields'      => $services_repeater->get_controls(),
				'title_field' => '{{{ service_title }}}',
				'default'     => array(
					array( 'service_title' => esc_html__( 'Pathology', 'aspire-core' ), 'service_url' => array( 'url' => '' ) ),
					array( 'service_title' => esc_html__( 'Radiology', 'aspire-core' ), 'service_url' => array( 'url' => '' ) ),
					array( 'service_title' => esc_html__( 'Clinics', 'aspire-core' ), 'service_url' => array( 'url' => '' ) ),
					array( 'service_title' => esc_html__( 'Home Nursing', 'aspire-core' ), 'service_url' => array( 'url' => '' ) ),
					array( 'service_title' => esc_html__( 'Pharmacy', 'aspire-core' ), 'service_url' => array( 'url' => '' ) ),
				),
			)
		);

		$this->add_control(
			'contact_heading',
			array(
				'label'   => esc_html__( 'Contact Heading', 'aspire-core' ),
				'type'    => \Elementor\Controls_Manager::TEXT,
				'default' => esc_html__( 'Contact Us', 'aspire-core' ),
			)
		);
		$this->add_control(
			'contact_info',
			array(
				'label'       => esc_html__( 'Contact Info', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXTAREA,
				'default'     => esc_html__( 'Add your phone, email, address, and opening hours here.', 'aspire-core' ),
				'rows'        => 5,
				'label_block' => true,
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'aspire_footer_copyright',
			array(
				'label' => esc_html__( 'Copyright Bar', 'aspire-core' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'copyright_text',
			array(
				'label'       => esc_html__( 'Copyright Text', 'aspire-core' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'default'     => esc_html__( '© {year} Aspire Lahore Lab. All rights reserved.', 'aspire-core' ),
				'description' => esc_html__( 'Use {year} to insert the current year automatically.', 'aspire-core' ),
				'label_block' => true,
			)
		);
		$this->end_controls_section();
	}

	/** Render the four editable footer columns and the copyright bar. */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$about_heading = self::get_setting_text( $settings, 'about_heading' );
		$about_text = isset( $settings['about_text'] ) && is_string( $settings['about_text'] ) ? sanitize_textarea_field( $settings['about_text'] ) : '';
		$quick_heading = self::get_setting_text( $settings, 'quick_links_heading' );
		$quick_links = isset( $settings['quick_links'] ) && is_array( $settings['quick_links'] ) ? $settings['quick_links'] : array();
		$services_heading = self::get_setting_text( $settings, 'services_heading' );
		$service_links = isset( $settings['service_links'] ) && is_array( $settings['service_links'] ) ? $settings['service_links'] : array();
		$contact_heading = self::get_setting_text( $settings, 'contact_heading' );
		$contact_info = isset( $settings['contact_info'] ) && is_string( $settings['contact_info'] ) ? sanitize_textarea_field( $settings['contact_info'] ) : '';
		$copyright = self::get_setting_text( $settings, 'copyright_text' );
		$copyright = str_replace( '{year}', wp_date( 'Y' ), $copyright );
		?>
		<footer class="aspire-footer" aria-label="<?php echo esc_attr__( 'Aspire footer', 'aspire-core' ); ?>">
			<div class="aspire-footer__container">
				<div class="aspire-footer__grid">
					<section class="aspire-footer__column aspire-footer__about">
						<h2 class="aspire-footer__heading"><?php echo esc_html( $about_heading ); ?></h2>
						<?php if ( '' !== $about_text ) : ?>
							<p class="aspire-footer__text"><?php echo nl2br( esc_html( $about_text ) ); ?></p>
						<?php endif; ?>
					</section>

					<section class="aspire-footer__column aspire-footer__quick-column">
						<h2 class="aspire-footer__heading"><?php echo esc_html( $quick_heading ); ?></h2>
						<?php $this->render_link_list( $quick_links, 'link_title', 'link_url', 'aspire-footer__quick-links' ); ?>
					</section>

					<section class="aspire-footer__column aspire-footer__services-column">
						<h2 class="aspire-footer__heading"><?php echo esc_html( $services_heading ); ?></h2>
						<?php $this->render_link_list( $service_links, 'service_title', 'service_url', 'aspire-footer__service-links' ); ?>
					</section>

					<section class="aspire-footer__column aspire-footer__contact-column">
						<h2 class="aspire-footer__heading"><?php echo esc_html( $contact_heading ); ?></h2>
						<?php if ( '' !== $contact_info ) : ?>
							<p class="aspire-footer__text"><?php echo nl2br( esc_html( $contact_info ) ); ?></p>
						<?php endif; ?>
					</section>
				</div>
			</div>
			<div class="aspire-footer__copyright-bar">
				<div class="aspire-footer__copyright-inner">
					<p><?php echo esc_html( $copyright ); ?></p>
				</div>
			</div>
		</footer>
		<?php
	}

	/** Render a sanitized list of Elementor URL repeater items. */
	private function render_link_list( array $items, string $title_key, string $url_key, string $list_class ): void {
		if ( empty( $items ) ) {
			return;
		}
		?>
		<ul class="aspire-footer__links <?php echo esc_attr( $list_class ); ?>">
			<?php foreach ( $items as $item ) : ?>
				<?php
				if ( ! is_array( $item ) ) {
					continue;
				}
				$title = isset( $item[ $title_key ] ) && is_string( $item[ $title_key ] ) ? sanitize_text_field( $item[ $title_key ] ) : '';
				$link = isset( $item[ $url_key ] ) && is_array( $item[ $url_key ] ) ? $item[ $url_key ] : array();
				$url = isset( $link['url'] ) && is_string( $link['url'] ) ? esc_url_raw( $link['url'] ) : '';
				if ( '' === $title ) {
					continue;
				}
				?>
				<li>
					<?php if ( '' !== $url ) : ?>
						<a href="<?php echo esc_url( $url ); ?>"<?php echo self::get_link_target_attributes( $link ); ?>><?php echo esc_html( $title ); ?></a>
					<?php else : ?>
						<span><?php echo esc_html( $title ); ?></span>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/** Retrieve a scalar control value as sanitized text. */
	private static function get_setting_text( array $settings, string $key ): string {
		return isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) ? sanitize_text_field( $settings[ $key ] ) : '';
	}

	/** Build safe target and rel attributes for external links. */
	private static function get_link_target_attributes( array $link ): string {
		if ( ! empty( $link['is_external'] ) ) {
			$rel = ! empty( $link['nofollow'] ) ? 'noopener noreferrer nofollow' : 'noopener noreferrer';
			return ' target="_blank" rel="' . esc_attr( $rel ) . '"';
		}
		return ! empty( $link['nofollow'] ) ? ' rel="nofollow"' : '';
	}
}
