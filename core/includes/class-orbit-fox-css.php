<?php
/**
 * Makes values safe to print in CSS.
 *
 * @package    Orbit_Fox
 * @subpackage Orbit_Fox/core/includes
 */

/**
 * Class Orbit_Fox_Css
 */
class Orbit_Fox_Css {

	/**
	 * Text that cannot end its declaration, open a string, comment or tag, or load a URL. Parentheses must be balanced.
	 */
	const VALUE_PATTERN = '/^(?!.*(?:\/\*|url\())((?:[^(){}\[\];:"\'\\\\<>@]|\((?1)\))*)$/isD';

	/**
	 * The widgets of this plugin that print control values in Elementor's CSS.
	 */
	const ELEMENTOR_WIDGETS = array(
		'ThemeIsle\ContentForms\Includes\Widgets_Admin\Elementor\Elementor_Widget_Base',
		'ThemeIsle\ElementorExtraWidgets\Posts_Grid',
		'ThemeIsle\ElementorExtraWidgets\Pricing_Table',
		'ThemeIsle\ElementorExtraWidgets\Services',
	);

	/**
	 * Remove the characters that have a meaning in CSS from a font name.
	 *
	 * @param string $name Font name.
	 *
	 * @return string Letters, digits, non-ASCII characters, spaces, dots, dashes and underscores. Empty when nothing usable is left.
	 */
	public static function sanitize_font_name( $name ) {
		$name = wp_specialchars_decode( $name, ENT_QUOTES );
		$name = preg_replace( '/[^a-zA-Z0-9\x{80}-\x{10FFFF} ._-]/u', '', $name );

		return trim( preg_replace( '/ {2,}/', ' ', (string) $name ) );
	}

	/**
	 * Empty a value that is not safe to print in a CSS declaration.
	 *
	 * @param mixed $value CSS value.
	 *
	 * @return string The unchanged value, or an empty string when it is unsafe or not a string.
	 */
	public static function sanitize_value( $value ) {
		return is_string( $value ) && preg_match( self::VALUE_PATTERN, $value ) ? $value : '';
	}

	/**
	 * Sanitize the style settings of this plugin's Elementor widgets before Elementor turns them into CSS.
	 *
	 * Content settings stay as they are, because style controls can depend on them.
	 *
	 * @param \Elementor\Core\Files\CSS\Post $post_css CSS file being generated.
	 * @param \Elementor\Element_Base        $element  Element being parsed.
	 *
	 * @return void
	 */
	public static function sanitize_elementor_element( $post_css, $element ) {
		if ( ! self::is_plugin_widget( $element ) ) {
			return;
		}

		$controls = $element->get_controls();
		foreach ( $element->get_settings() as $name => $value ) {
			$control = preg_replace( '/_(?:widescreen|laptop|tablet_extra|tablet|mobile_extra|mobile)$/', '', $name );
			if ( ! empty( $controls[ $control ]['selectors'] ) || ! empty( $controls[ $control ]['groupType'] ) ) {
				$element->set_settings( $name, self::sanitize_setting( $value, $name ) );
			}
		}
	}

	/**
	 * Check if an Elementor element is one of this plugin's widgets.
	 *
	 * @param \Elementor\Element_Base $element Element to check.
	 *
	 * @return bool
	 */
	private static function is_plugin_widget( $element ) {
		foreach ( self::ELEMENTOR_WIDGETS as $widget ) {
			if ( $element instanceof $widget ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Copy page builder settings for use in a CSS template, with every value that is not safe in CSS emptied.
	 *
	 * Font families keep their commas, so font stacks still work.
	 *
	 * @param object $settings Module settings.
	 *
	 * @return object
	 */
	public static function sanitize_settings( $settings ) {
		$settings = clone $settings;
		foreach ( get_object_vars( $settings ) as $key => $value ) {
			$settings->$key = self::sanitize_setting( $value, $key );
		}

		return $settings;
	}

	/**
	 * Sanitize one setting, and the settings nested in it.
	 *
	 * @param mixed      $value Setting value.
	 * @param string|int $key   Setting name.
	 *
	 * @return mixed The value, or an empty string in place of an unsafe one.
	 */
	private static function sanitize_setting( $value, $key ) {
		if ( is_object( $value ) ) {
			return self::sanitize_settings( $value );
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $nested_key => $nested_value ) {
				$value[ $nested_key ] = self::sanitize_setting( $nested_value, $nested_key );
			}

			return $value;
		}
		if ( ! is_string( $value ) ) {
			return $value;
		}
		if ( 'url' === $key ) {
			return esc_url_raw( $value );
		}
		if ( in_array( $key, array( 'family', 'font_family' ), true ) ) {
			return implode( ', ', array_filter( array_map( array( __CLASS__, 'sanitize_font_name' ), explode( ',', $value ) ), 'strlen' ) );
		}

		return self::sanitize_value( $value );
	}
}
