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
	 * A number with an optional unit, a keyword or a hex color; an rgb() or hsl() color; or a CSS variable.
	 */
	const VALUE_PATTERN = '/^(?:[a-z0-9.%#+-]*|(?:rgb|hsl)a?\([a-z0-9.,%\s\/+-]*\)|var\(\s*--[a-z0-9_-]+\s*(?:,[a-z0-9.%#\s-]*)?\))$/iD';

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
	 * Copy page builder settings for use in a CSS template, with every value that is not a plain CSS value emptied.
	 *
	 * Font families keep their commas, so font stacks still work. Text settings, such as titles, are emptied too.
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
		if ( in_array( $key, array( 'family', 'font_family' ), true ) ) {
			return implode( ', ', array_filter( array_map( array( __CLASS__, 'sanitize_font_name' ), explode( ',', $value ) ), 'strlen' ) );
		}

		$value = trim( $value );

		return preg_match( self::VALUE_PATTERN, $value ) ? $value : '';
	}
}
