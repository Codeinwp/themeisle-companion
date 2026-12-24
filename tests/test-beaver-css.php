<?php
/**
 * Beaver Builder widget settings in the generated CSS.
 *
 * @package Orbit_Fox
 */

require_once __DIR__ . '/stubs/beaver.php';

/**
 * Class Test_Beaver_Css
 */
class Test_Beaver_Css extends WP_UnitTestCase {

	const BREAKOUT = '1; } body { color: red';

	/**
	 * Each widget, and a setting of every kind its CSS prints.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public function widgets(): array {
		return array(
			'pricing table' => array(
				'pricing-table',
				array( 'text_position', 'top', 'header_bg_color', 'title_color', 'title_font_size', 'title_font_family', 'title_transform', 'title_font_style', 'title_line_height', 'title_letter_spacing', 'price_font_family', 'feature_font_family', 'button_font_family', 'button_bg_color_hover' ),
			),
			'post grid'     => array(
				'post-grid',
				array( 'columns', 'card_vertical_align', 'post_bg_color', 'card_margin_top', 'title_font_size', 'title_font_family', 'title_transform', 'meta_font_family', 'content_font_family', 'pagination_font_family', 'pagination_alignment' ),
			),
			'services'      => array(
				'services',
				array( 'column_number', 'background_color', 'icon_size', 'icon_position', 'title_color', 'title_font_size', 'title_font_family', 'title_transform', 'content_font_family', 'content_alignment' ),
			),
		);
	}

	/**
	 * @dataProvider widgets
	 *
	 * @param list<string> $names Settings to fill with a value that closes the rule.
	 */
	public function test_widget_setting_cannot_close_its_css_rule( string $widget, array $names ): void {
		$settings = array();
		foreach ( $names as $name ) {
			$settings[ $name ] = '_font_family' === substr( $name, -12 )
				? array(
					'family' => self::BREAKOUT,
					'weight' => self::BREAKOUT,
				)
				: self::BREAKOUT;
		}

		$css = $this->render_widget( $widget, $settings );

		$this->assertStringNotContainsString( 'body {', $css );
		$this->assertStringNotContainsString( 'color: red', $css );
		$this->assertSame( substr_count( $css, '{' ), substr_count( $css, '}' ) );
	}

	public function test_widget_keeps_ordinary_values(): void {
		$css = $this->render_widget(
			'pricing-table',
			array(
				'text_position'        => 'center',
				'top'                  => '-10',
				'title_color'          => 'ff00aa',
				'title_font_size'      => '1.5',
				'title_font_family'    => array(
					'family' => 'Open Sans',
					'weight' => 300,
				),
				'title_transform'      => 'uppercase',
				'title_letter_spacing' => 2,
				'price_font_family'    => array(
					'family' => 'Helvetica, Arial, sans-serif',
					'weight' => '700italic',
				),
				'button_text_color'    => 'rgba(0, 10, 20, 0.5)',
			)
		);

		foreach ( array( 'text-align:center;', 'padding-top: -10px;', 'color: #ff00aa;', 'font-size: 1.5px;', 'font-family: Open Sans;', 'font-weight: 300;', 'text-transform: uppercase;', 'letter-spacing: 2px;', 'font-family: Helvetica, Arial, sans-serif;', 'font-weight: 700italic;', 'color: rgba(0, 10, 20, 0.5);' ) as $declaration ) {
			$this->assertStringContainsString( $declaration, $css );
		}
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function gradient_orientations(): array {
		return array(
			'vertical'        => array( 'vertical', 'linear-gradient(to bottom, #112233 0%, #445566 100%)' ),
			'diagonal bottom' => array( 'diagonal_bottom', 'linear-gradient(135deg, #112233 0%, #445566 100%)' ),
			'diagonal top'    => array( 'diagonal_top', 'linear-gradient(45deg, #112233 0%, #445566 100%)' ),
		);
	}

	/**
	 * @dataProvider gradient_orientations
	 */
	public function test_pricing_table_gradient_follows_its_orientation( string $orientation, string $gradient ): void {
		$css = $this->render_widget(
			'pricing-table',
			array(
				'bg_type'              => 'gradient',
				'gradient_color1'      => '112233',
				'gradient_color2'      => '445566',
				'gradient_orientation' => $orientation,
			)
		);

		$this->assertStringContainsString( $gradient, $css );
	}

	public function test_form_typography_and_borders_reach_beaver_builder_sanitized(): void {
		if ( ! ORBIT_FOX_BEAVER_DOUBLE_ACTIVE ) {
			$this->markTestSkipped( 'Beaver Builder is loaded.' );
		}
		$typography = array(
			'font_family' => 'Open Sans' . self::BREAKOUT,
			'font_weight' => self::BREAKOUT,
			'font_size'   => array(
				'length' => '12',
				'unit'   => 'px' . self::BREAKOUT,
			),
			'text_align'  => 'center',
		);
		$settings   = (object) array(
			'label_typography'  => $typography,
			'button_typography' => (object) $typography,
			'field_border'      => array(
				'style' => 'solid',
				'color' => 'var(--fl-global-accent, #fff)',
				'width' => array( 'top' => self::BREAKOUT ),
			),
			'submit_position'   => self::BREAKOUT,
		);
		$original   = unserialize( serialize( $settings ) );

		FLBuilderCSS::$rules = array();
		$css                 = $this->render_template( 'content-forms/includes/widgets-admin/beaver/includes/frontend.css.php', $settings );
		$rules               = FLBuilderCSS::$rules;
		FLBuilderCSS::$rules = array();

		$clean = array(
			'font_family' => 'Open Sans1 body color red',
			'font_weight' => '',
			'font_size'   => array(
				'length' => '12',
				'unit'   => '',
			),
			'text_align'  => 'center',
		);
		$this->assertSame( $clean, $rules['label_typography'] );
		$this->assertSame( $clean, (array) $rules['button_typography'] );
		$this->assertSame(
			array(
				'style' => 'solid',
				'color' => 'var(--fl-global-accent, #fff)',
				'width' => array( 'top' => '' ),
			),
			$rules['field_border']
		);
		$this->assertStringNotContainsString( 'color: red', $css );
		$this->assertEquals( $original, $settings, 'The saved settings must not change.' );
	}

	/**
	 * @param array<string, mixed> $settings Settings to add to the widget's defaults.
	 */
	private function render_widget( string $widget, array $settings ): string {
		$font     = array(
			'family' => 'Roboto',
			'weight' => 300,
		);
		$defaults = array(
			'pricing-table' => array( 'bg_type' => 'color' ),
			'post-grid'     => array( 'display_type' => 'grid' ),
			'services'      => array_merge(
				array_fill_keys( array( 'background_color', 'icon_size', 'icon_top', 'icon_bottom', 'icon_left', 'icon_right', 'icon_position', 'title_color', 'title_font_size', 'title_font_style', 'title_transform', 'title_line_height', 'title_letter_spacing', 'content_color', 'content_font_size', 'content_font_style', 'content_transform', 'content_line_height', 'content_alignment', 'content_letter_spacing' ), '' ),
				array(
					'column_number'       => '3',
					'title_font_family'   => $font,
					'content_font_family' => $font,
				)
			),
		);

		return $this->render_template( "beaver-widgets/modules/{$widget}/includes/frontend.css.php", (object) array_merge( $defaults[ $widget ], $settings ) );
	}

	private function render_template( string $template, object $settings ): string {
		$id     = 'node1';
		$module = new class() {
			public function get_type(): string {
				return 'contact';
			}

			public function check_numeric_property( object $settings, string $name ): bool {
				return isset( $settings->$name ) && is_numeric( $settings->$name );
			}

			public function check_color_property( object $settings, string $name ): bool {
				return isset( $settings->$name ) && ctype_xdigit( $settings->$name );
			}

			public function check_not_empty_property( object $settings, string $name ): bool {
				return ! empty( $settings->$name );
			}
		};

		ob_start();
		include OBX_PATH . '/obfx_modules/' . $template;

		return ob_get_clean();
	}
}
