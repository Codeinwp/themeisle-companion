<?php
/**
 * Module and Elementor widget settings in the generated CSS.
 *
 * @package Orbit_Fox
 */

use ThemeIsle\ElementorExtraWidgets\Pricing_Table;
use ThemeIsle\ElementorExtraWidgets\Services;

require_once __DIR__ . '/stubs/elementor.php';
require_once __DIR__ . '/stubs/hestia.php';
require_once dirname( __DIR__ ) . '/obfx_modules/companion-legacy/inc/hestia/inc/sections/hestia-features-section.php';
require_once dirname( __DIR__ ) . '/obfx_modules/companion-legacy/inc/hestia/inc/sections/hestia-ribbon-section.php';
require_once dirname( __DIR__ ) . '/obfx_modules/companion-legacy/inc/zerif-lite/widgets/widget-focus.php';

if ( ORBIT_FOX_ELEMENTOR_DOUBLE_ACTIVE ) {
	require_once dirname( __DIR__ ) . '/obfx_modules/elementor-extra-widgets/widgets/elementor/pricing-table.php';
	require_once dirname( __DIR__ ) . '/obfx_modules/elementor-extra-widgets/widgets/elementor/services.php';
}

/**
 * Class Test_Module_Css_Settings
 */
class Test_Module_Css_Settings extends WP_UnitTestCase {

	const BREAKOUT = 'red;}body{display:none';

	const BREAKOUT_URL = 'https://example.com/a);color:red;x:url(b&#41;&#59;color:blue.jpg';

	const SAFE_URL = 'url(https://example.com/a%29%3Bcolor:red%3Bx:url%28b\26 #41%3B\26 #59%3Bcolor:blue.jpg)';

	public function tearDown(): void {
		remove_theme_mod( 'shop_isle_slider' );
		remove_theme_mod( 'hestia_ribbon_background' );

		parent::tearDown();
	}

	/**
	 * Values that must not reach CSS.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public function unsafe_values(): array {
		return array(
			'closes the rule'        => array( self::BREAKOUT ),
			'adds a declaration'     => array( 'red;color:blue' ),
			'closes the style tag'   => array( 'red</style>' ),
			'opens a comment'        => array( 'red/*' ),
			'opens a string'         => array( 'red"' ),
			'escapes a character'    => array( 'red\\' ),
			'opens a parenthesis'    => array( 'calc(1px' ),
			'closes a parenthesis'   => array( '1px)' ),
			'loads a remote address' => array( 'url(//example.com/a)' ),
			'is not a string'        => array( array( 'red' ) ),
		);
	}

	/**
	 * @dataProvider unsafe_values
	 *
	 * @param mixed $value Value to sanitize.
	 */
	public function test_unsafe_value_is_emptied( $value ): void {
		$this->assertSame( '', Orbit_Fox_Css::sanitize_value( $value ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public function safe_values(): array {
		return array(
			'border'       => array( '1px solid rgba(0,0,0,.5)' ),
			'sizing'       => array( '26px 24px' ),
			'calculation'  => array( 'calc(100% - (2 * var(--gap, 10px)))' ),
			'font stack'   => array( 'Open Sans, sans-serif' ),
			'single space' => array( ' ' ),
		);
	}

	/**
	 * @dataProvider safe_values
	 */
	public function test_safe_value_is_unchanged( string $value ): void {
		$this->assertSame( $value, Orbit_Fox_Css::sanitize_value( $value ) );
	}

	public function test_login_page_css_falls_back_for_unsafe_settings(): void {
		$css = $this->login_css(
			array(
				'form_text_color'      => self::BREAKOUT,
				'form_border'          => '1px solid ' . self::BREAKOUT,
				'page_bg_image'        => self::BREAKOUT_URL,
				'custom_logo_url'      => self::BREAKOUT_URL,
				'page_bg_image_size'   => self::BREAKOUT,
				'form_field_padding'   => '4px 6px',
				'form_field_border'    => '2px dashed rgba(1,2,3,0.5)',
				'button_display_below' => true,
				'button_alignment'     => self::BREAKOUT,
			)
		);

		$this->assertStringNotContainsString( 'body{', $css );
		$this->assertStringNotContainsString( 'display:none', $css );
		$this->assertStringContainsString( '--obfx-login-bg-image:' . self::SAFE_URL . ';', $css );
		$this->assertStringContainsString( 'background-image:' . self::SAFE_URL . ';', $css );
		$this->assertStringContainsString( '--obfx-login-bg-size:cover;', $css );
		$this->assertStringContainsString( '--obfx-login-form-text-color:' . OBFX_Login_Values::get_defaults()['form_text_color'] . ';', $css );
		$this->assertStringContainsString( '--obfx-login-form-field-padding:4px 6px;', $css );
		$this->assertStringContainsString( '--obfx-login-form-field-border:2px dashed rgba(1,2,3,0.5);', $css );
	}

	public function test_login_page_css_keeps_every_default(): void {
		$defaults = $this->login_css( array() );

		foreach ( array( 'form_border', 'form_padding', 'button_padding', 'button_border', 'form_field_border', 'form_field_padding' ) as $name ) {
			$this->assertStringContainsString( '--obfx-login-' . str_replace( '_', '-', $name ) . ':' . OBFX_Login_Values::get_defaults()[ $name ] . ';', $defaults );
		}
	}

	public function test_progress_bar_css_falls_back_for_an_unsafe_color(): void {
		$css = $this->progress_bar_css( self::BREAKOUT );

		$this->assertStringNotContainsString( 'body{', $css );
		$this->assertStringContainsString( 'background-color: #6366f1;', $css );
	}

	public function test_progress_bar_css_keeps_a_chosen_color(): void {
		$this->assertStringContainsString( 'background-color: rgba(1, 2, 3, 0.5);', $this->progress_bar_css( 'rgba(1, 2, 3, 0.5)' ) );
	}

	public function test_elementor_widget_css_is_sanitized_before_it_is_parsed(): void {
		$widget = $this->elementor_widget( Pricing_Table::class );

		$css = $this->parse_elementor_css( $widget );

		$this->assertStringNotContainsString( 'body{', $css );
		$this->assertStringContainsString( 'font-size:20px', $css );
		$this->assertStringContainsString( 'color:#112233', $css );
		$this->assertSame( 'Basic; {plan}', $widget->get_settings()['title'], 'Content settings must not change.' );
	}

	public function test_elementor_services_icon_color_stays_in_its_declaration(): void {
		if ( ! ORBIT_FOX_ELEMENTOR_DOUBLE_ACTIVE ) {
			$this->markTestSkipped( 'Elementor is loaded.' );
		}
		$service = array(
			'type'     => 'icon',
			'title'    => '',
			'text'     => '',
			'link'     => array(),
			'icon'     => 'fa',
			'icon_new' => array( 'value' => 'fa' ),
		);
		$legacy  = array( 'color' => 'red;display:none' ) + $service;
		$current = array( 'icon' => '' ) + $legacy;
		$valid   = array( 'color' => '#112233' ) + $service;

		ob_start();
		$this->call( new Services( array( 'services_list' => array( $legacy, $current, $valid ) ) ), 'render' );

		$this->assertSame( array( 'color: ', 'color:', 'color: #112233' ), $this->styles( ob_get_clean() ) );
	}

	public function test_beaver_services_icon_color_stays_in_its_declaration(): void {
		$services = array();
		foreach ( array( 'red;display:none', '112233', '' ) as $color ) {
			$services[] = (object) array(
				'title'      => '',
				'text'       => '',
				'link'       => '',
				'icon'       => 'fa',
				'icon_color' => $color,
			);
		}
		$settings = (object) array(
			'column_number' => '3',
			'card_layout'   => 'yes',
			'services'      => $services,
		);

		ob_start();
		include OBX_PATH . '/obfx_modules/beaver-widgets/modules/services/includes/frontend.php';

		$this->assertSame( array( 'color:#d6d6d6', 'color:#112233', 'color:#d6d6d6' ), $this->styles( ob_get_clean() ) );
	}

	public function test_hestia_feature_color_stays_in_its_declaration(): void {
		$features = array();
		foreach ( array( 'red;display:none', '#112233' ) as $color ) {
			$features[] = array(
				'icon_value' => 'fa',
				'color'      => $color,
			);
		}

		ob_start();
		hestia_features_content( wp_json_encode( $features ) );

		$this->assertSame( array( 'color:#112233' ), $this->styles( ob_get_clean() ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function image_urls(): array {
		return array(
			'closes the declaration' => array( self::BREAKOUT_URL, self::SAFE_URL ),
			'has a query'            => array( 'https://example.com/a.jpg?w=1&h=2.jpg', 'url(https://example.com/a.jpg?w=1\26 h=2.jpg)' ),
			'ordinary'               => array( 'https://example.com/a-b_1.jpg', 'url(https://example.com/a-b_1.jpg)' ),
		);
	}

	/**
	 * @dataProvider image_urls
	 */
	public function test_zerif_focus_image_stays_inside_its_url( string $url, string $expected ): void {
		$args = array(
			'before_widget' => '',
			'after_widget'  => '',
		);

		ob_start();
		( new Zerif_ourfocus() )->widget( $args, array( 'image_uri' => $url ) );
		( new Zerif_ourfocus() )->widget(
			$args,
			array(
				'image_uri' => $url,
				'link'      => 'https://example.com',
			)
		);

		$style = 'background:' . $expected . ' no-repeat center;width:100%; height:100%;';
		$this->assertSame( array( $style, $style ), $this->styles( ob_get_clean() ) );
	}

	/**
	 * @dataProvider image_urls
	 */
	public function test_shop_isle_slide_image_stays_inside_its_url( string $url, string $expected ): void {
		set_theme_mod( 'shop_isle_slider', wp_json_encode( array( array( 'image_url' => $url ) ) ) );

		ob_start();
		include OBX_PATH . '/obfx_modules/companion-legacy/inc/shop-isle/content-slider.php';

		$this->assertSame( array( 'background-image:' . $expected ), $this->styles( ob_get_clean() ) );
	}

	/**
	 * @dataProvider image_urls
	 */
	public function test_hestia_ribbon_image_stays_inside_its_url( string $url, string $expected ): void {
		set_theme_mod( 'hestia_ribbon_background', $url );

		ob_start();
		hestia_ribbon( true );
		$styles = $this->styles( ob_get_clean() );

		$this->assertStringContainsString( $expected, $styles[0] );
		$this->assertStringNotContainsString( ';color:', $styles[0] );
	}

	public function test_other_elementor_widgets_are_left_alone(): void {
		$widget = $this->elementor_widget( \Elementor\Widget_Base::class );

		$this->assertStringContainsString( self::BREAKOUT, $this->parse_elementor_css( $widget ) );
	}

	/**
	 * @param array<string, bool|int|string> $settings Settings stored without the Customizer's own sanitizing.
	 */
	private function login_css( array $settings ): string {
		$module = new Login_Customizer_OBFX_Module();
		require_once OBX_PATH . '/obfx_modules/login-customizer/inc/class-obfx-login-values.php';
		update_option( Login_Customizer_OBFX_Module::OPTION_KEY, $settings );

		return $this->call( $module, 'get_css' );
	}

	private function progress_bar_css( string $color ): string {
		$module = new Reading_Progress_Bar_OBFX_Module();
		$module->register_model( new Orbit_Fox_Model() );
		$module->set_option( 'color', $color );

		ob_start();
		$this->call( $module, 'render_inline_styles' );

		return ob_get_clean();
	}

	/**
	 * Read the style attributes as a browser decodes them.
	 *
	 * @return list<string>
	 */
	private function styles( string $markup ): array {
		$document = new DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( $markup );
		libxml_clear_errors();

		$styles = array();
		foreach ( ( new DOMXPath( $document ) )->query( '//@style' ) as $attribute ) {
			$styles[] = $attribute->nodeValue;
		}

		return $styles;
	}

	/**
	 * @return mixed
	 */
	private function call( object $instance, string $method ) {
		$reflection = new ReflectionMethod( $instance, $method );
		$reflection->setAccessible( true );

		return $reflection->invoke( $instance );
	}

	/**
	 * A widget with an unsafe value in each kind of style control: direct, per device, and read only by another control.
	 *
	 * @param class-string<\Elementor\Widget_Base> $class_name Widget class.
	 */
	private function elementor_widget( string $class_name ): \Elementor\Widget_Base {
		if ( ! ORBIT_FOX_ELEMENTOR_DOUBLE_ACTIVE ) {
			$this->markTestSkipped( 'Elementor is loaded.' );
		}
		$settings = array(
			'title'                  => 'Basic; {plan}',
			'typography_font_family' => self::BREAKOUT,
			'typography_font_size'   => array(
				'size' => 20,
				'unit' => 'px',
			),
			'align_mobile'           => self::BREAKOUT,
			'background_color'       => '#445566',
			'background_color_b'     => self::BREAKOUT,
			'background_angle'       => self::BREAKOUT,
			'title_color'            => '#112233',
		);
		$widget   = Pricing_Table::class === $class_name ? new Pricing_Table( $settings ) : new class( $settings ) extends \Elementor\Widget_Base {};

		$widget->controls = array(
			'title'                  => array(),
			'typography_font_family' => array(
				'selectors' => array( '.title' => 'font-family:"{{VALUE}}"' ),
			),
			'typography_font_size'   => array(
				'selectors' => array( '.title' => 'font-size:{{SIZE}}{{UNIT}}' ),
			),
			'align'                  => array( 'selectors' => array( '.title' => 'text-align:{{VALUE}}' ) ),
			'background_color'       => array(
				'selectors'                 => array( '.title' => 'background-image:linear-gradient({{VALUE}},{{background_color_b.VALUE}})' ),
				'unit_selectors_dictionary' => array( 'custom' => 'background-image:linear-gradient({{background_angle.SIZE}},{{VALUE}})' ),
			),
			'background_color_b'     => array(),
			'background_angle'       => array(),
			'title_color'            => array( 'selectors' => array( '.title' => 'color:{{VALUE}}' ) ),
		);

		return $widget;
	}

	/**
	 * Fires the action Elementor fires before it reads the settings, then prints each style setting as a rule.
	 */
	private function parse_elementor_css( \Elementor\Widget_Base $widget ): string {
		do_action( 'elementor/element/before_parse_css', new stdClass(), $widget );

		$properties = array(
			'typography_font_family' => 'font-family',
			'typography_font_size'   => 'font-size',
			'align_mobile'           => 'text-align',
			'background_color'       => 'background-color',
			'background_color_b'     => 'background-image',
			'background_angle'       => 'background-position',
			'title_color'            => 'color',
		);
		$css        = '';
		foreach ( $properties as $name => $property ) {
			$css .= '.title{' . $property . ':' . implode( '', (array) $widget->get_settings()[ $name ] ) . '}';
		}

		return $css;
	}
}
