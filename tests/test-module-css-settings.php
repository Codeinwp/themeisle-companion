<?php
/**
 * Module and Elementor widget settings in the generated CSS.
 *
 * @package Orbit_Fox
 */

use ThemeIsle\ElementorExtraWidgets\Pricing_Table;

require_once __DIR__ . '/stubs/elementor.php';

if ( ORBIT_FOX_ELEMENTOR_DOUBLE_ACTIVE ) {
	require_once dirname( __DIR__ ) . '/obfx_modules/elementor-extra-widgets/widgets/elementor/pricing-table.php';
}

/**
 * Class Test_Module_Css_Settings
 */
class Test_Module_Css_Settings extends WP_UnitTestCase {

	const BREAKOUT = 'red;}body{display:none';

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
				'page_bg_image'        => 'https://example.com/a.png);color:red;}body{x:url(b',
				'page_bg_image_size'   => self::BREAKOUT,
				'form_field_padding'   => '4px 6px',
				'form_field_border'    => '2px dashed rgba(1,2,3,0.5)',
				'button_display_below' => true,
				'button_alignment'     => self::BREAKOUT,
			)
		);

		$this->assertStringNotContainsString( 'body{', $css );
		$this->assertStringNotContainsString( 'display:none', $css );
		$this->assertSame( 1, preg_match( '/--obfx-login-bg-image:url\("[^"]*"\);/', $css ) );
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
			'background_color_b'     => self::BREAKOUT,
			'title_color'            => '#112233',
		);
		$widget   = Pricing_Table::class === $class_name ? new Pricing_Table( $settings ) : new class( $settings ) extends \Elementor\Widget_Base {};

		$widget->controls = array(
			'title'                  => array(),
			'typography_font_family' => array(
				'groupType' => 'typography',
				'selectors' => array( '.title' => 'font-family:"{{VALUE}}"' ),
			),
			'typography_font_size'   => array(
				'groupType' => 'typography',
				'selectors' => array( '.title' => 'font-size:{{SIZE}}{{UNIT}}' ),
			),
			'align'                  => array( 'selectors' => array( '.title' => 'text-align:{{VALUE}}' ) ),
			'background_color_b'     => array( 'groupType' => 'background' ),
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
			'background_color_b'     => 'background-image',
			'title_color'            => 'color',
		);
		$css        = '';
		foreach ( $properties as $name => $property ) {
			$css .= '.title{' . $property . ':' . implode( '', (array) $widget->get_settings()[ $name ] ) . '}';
		}

		return $css;
	}
}
