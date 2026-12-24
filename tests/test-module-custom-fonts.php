<?php
/**
 * Custom Fonts module: who manages fonts, and how font names reach the CSS.
 *
 * @package Orbit_Fox
 */

/**
 * Class Test_Module_Custom_Fonts
 */
class Test_Module_Custom_Fonts extends WP_UnitTestCase {

	const TAXONOMY = 'obfx_custom_fonts';

	const UNSAFE_NAME = 'x;} body{color:red} a{b:c';

	const CLEAN_NAME = 'x bodycolorred abc';

	public function setUp(): void {
		parent::setUp();

		$loader = new Orbit_Fox_Loader();
		$module = new Custom_Fonts_OBFX_Module();
		$module->register_loader( $loader );
		$module->hooks();
		$loader->run();

		( new Custom_Fonts_Admin() )->create_taxonomy();
	}

	public function tearDown(): void {
		unregister_taxonomy( self::TAXONOMY );

		parent::tearDown();
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public function roles(): array {
		return array(
			'editor'        => array( 'editor', false ),
			'administrator' => array( 'administrator', true ),
		);
	}

	/**
	 * @dataProvider roles
	 */
	public function test_only_theme_managers_can_manage_fonts( string $role, bool $allowed ): void {
		$term_id = $this->create_font( 'Open Sans' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		$caps = get_taxonomy( self::TAXONOMY )->cap;
		foreach ( array( 'manage_terms', 'edit_terms', 'delete_terms', 'assign_terms' ) as $cap ) {
			$this->assertSame( $allowed, current_user_can( $caps->$cap ), $cap );
		}
		$this->assertSame( $allowed, current_user_can( 'edit_term', $term_id ) );
		$this->assertSame( $allowed, current_user_can( 'delete_term', $term_id ) );
	}

	public function test_new_font_name_is_stored_without_css_syntax(): void {
		$term_id = $this->create_font( self::UNSAFE_NAME );

		$this->assertSame( self::CLEAN_NAME, get_term( $term_id, self::TAXONOMY )->name );
	}

	public function test_renamed_font_is_stored_without_css_syntax(): void {
		$term_id = $this->create_font( 'Open Sans' );

		$this->assertNotWPError( wp_update_term( $term_id, self::TAXONOMY, array( 'name' => self::UNSAFE_NAME ) ) );

		$this->assertSame( self::CLEAN_NAME, get_term( $term_id, self::TAXONOMY )->name );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function stored_unsafe_names(): array {
		return array(
			'closes the rule'      => array( self::UNSAFE_NAME, self::CLEAN_NAME ),
			'closes a string'      => array( 'x";} body{color:red', 'x bodycolorred' ),
			'escapes a quote'      => array( 'x\\', 'x' ),
			'encoded special char' => array( 'A &amp; B', 'A B' ),
		);
	}

	/**
	 * @dataProvider stored_unsafe_names
	 */
	public function test_stored_unsafe_name_stays_inside_font_family( string $stored, string $clean ): void {
		$this->create_stored_font( $stored, array( 'font_woff' => 'https://example.org/x.woff' ) );

		$this->assertSame(
			'@font-face { font-family:"' . $clean . '";src:url(https://example.org/x.woff) format(\'woff\');font-display: swap;}',
			$this->render_css()
		);
	}

	public function test_font_file_address_stays_inside_its_url(): void {
		$url = 'https://example.org/x);font-family:y;src:url(z';
		$this->create_stored_font( 'Open Sans', array_fill_keys( array( 'font_woff_2', 'font_woff', 'font_ttf', 'font_otf', 'font_svg' ), $url ) );

		$css = $this->render_css();

		$this->assertStringNotContainsString( ';font-family:y', $css );
		$this->assertSame( 4, substr_count( $css, 'url(https://example.org/x%29%3Bfont-family:y%3Bsrc:url%28z) format' ) );
		$this->assertStringContainsString( "url(https://example.org/x%29%3Bfont-family:y%3Bsrc:url%28z#open_sans) format('svg')", $css );
	}

	public function test_builders_and_themes_get_no_unsafe_name(): void {
		$this->create_stored_font( self::UNSAFE_NAME );
		$fonts = new Custom_Fonts_Public();

		$this->assertSame( array( self::CLEAN_NAME ), $fonts->get_fonts() );
		$this->assertSame( array( self::CLEAN_NAME => 'obfx-custom-fonts' ), $fonts->add_elementor_fonts( array() ) );
		$this->assertSame( array( self::CLEAN_NAME ), array_keys( $fonts->bb_custom_fonts( array() ) ) );
		$this->assertSame( array( 'fonts' => array( 'Custom' => array( self::CLEAN_NAME ) ) ), $fonts->add_custom_fonts( array() ) );
	}

	public function test_exact_name_wins_over_a_name_that_only_matches_once_cleaned(): void {
		$this->create_stored_font( 'Open Sans', array( 'font_woff' => 'https://example.org/exact.woff' ) );
		$this->create_stored_font( 'Open Sans+', array( 'font_woff' => 'https://example.org/cleaned.woff' ) );

		$this->assertSame( array( 'Open Sans' ), ( new Custom_Fonts_Public() )->get_fonts() );
		$this->assertSame( 'https://example.org/exact.woff', Custom_Fonts_Public::get_links_by_name( 'Open Sans' )['Open Sans']['font_woff'] );
	}

	public function test_beaver_builder_keeps_a_name_made_of_digits(): void {
		$this->create_stored_font( '123+' );
		$bb_fonts = ( new Custom_Fonts_Public() )->bb_custom_fonts( array( 'Arial' => array( 'weights' => array( '400' ) ) ) );

		$this->assertSame( array( 'Arial', 123 ), array_keys( $bb_fonts ) );
		$this->assertArrayHasKey( '123', $bb_fonts );
	}

	public function test_theme_manager_without_manage_options_can_save_font_files(): void {
		$user = self::factory()->user->create_and_get( array( 'role' => 'subscriber' ) );
		$user->add_cap( 'edit_theme_options' );
		wp_set_current_user( $user->ID );
		$_POST['obfx_custom_fonts'] = array(
			'font_woff'    => 'https://example.org/x.woff',
			'font-display' => 'block',
		);

		$term_id = $this->create_font( 'Open Sans' );
		unset( $_POST['obfx_custom_fonts'] );

		$links = Custom_Fonts_Admin::get_font_links( $term_id );
		$this->assertSame( 'https://example.org/x.woff', $links['font_woff'] );
		$this->assertSame( 'block', $links['font-display'] );
	}

	public function test_deleting_a_font_clears_a_theme_mod_holding_its_cleaned_name(): void {
		// Nothing else in the plugin reads this constant.
		if ( ! defined( 'NEVE_VERSION' ) ) {
			define( 'NEVE_VERSION', '1.0.0' );
		}
		$term_id = $this->create_stored_font( self::UNSAFE_NAME );
		set_theme_mod( 'neve_body_font_family', self::CLEAN_NAME );
		set_theme_mod( 'neve_headings_font_family', 'Open Sans' );

		wp_delete_term( $term_id, self::TAXONOMY );

		$this->assertSame( '', get_theme_mod( 'neve_body_font_family' ) );
		$this->assertSame( 'Open Sans', get_theme_mod( 'neve_headings_font_family' ) );
	}

	public function test_font_without_a_usable_name_is_not_listed(): void {
		$this->create_stored_font( '{};' );

		$this->assertSame( array(), ( new Custom_Fonts_Public() )->get_fonts() );
	}

	public function test_unknown_font_display_falls_back_to_swap(): void {
		$this->create_stored_font( 'Open Sans', array( 'font-display' => 'block;} body{color:red' ) );

		$this->assertStringEndsWith( 'font-display: swap;}', $this->render_css() );
	}

	public function test_chosen_font_display_is_kept(): void {
		$this->create_stored_font( 'Open Sans', array( 'font-display' => 'optional' ) );

		$this->assertStringEndsWith( 'font-display: optional;}', $this->render_css() );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public function ordinary_names(): array {
		return array(
			'spaces'          => array( 'Open Sans' ),
			'dash underscore' => array( 'My_Font-2' ),
			'dot'             => array( 'St. Ryde' ),
			'accents'         => array( 'Söhne' ),
			'cjk'             => array( '思源黑体' ),
		);
	}

	/**
	 * Themes and builders match fonts by name, so ordinary names must not change.
	 *
	 * @dataProvider ordinary_names
	 */
	public function test_ordinary_name_is_unchanged( string $name ): void {
		$term_id = $this->create_font( $name );

		$this->assertSame( $name, get_term( $term_id, self::TAXONOMY )->name );
		$this->assertSame( array( $name ), ( new Custom_Fonts_Public() )->get_fonts() );
		$this->assertSame( array( $name ), array_keys( Custom_Fonts_Public::get_links_by_name( $name ) ) );
	}

	private function create_font( string $name ): int {
		$term = wp_insert_term( wp_slash( $name ), self::TAXONOMY );
		$this->assertNotWPError( $term );

		return $term['term_id'];
	}

	/**
	 * Create a font whose name is in the database as given, without the filters that run on save.
	 *
	 * @param array<string, string> $links Font files and font-display.
	 */
	private function create_stored_font( string $name, array $links = array() ): int {
		global $wpdb;

		$term_id = $this->create_font( 'Placeholder' );
		$wpdb->update( $wpdb->terms, array( 'name' => $name ), array( 'term_id' => $term_id ) );
		clean_term_cache( $term_id, self::TAXONOMY );
		update_option( "taxonomy_obfx_custom_fonts_{$term_id}", $links );

		return $term_id;
	}

	/**
	 * The CSS inside the module's style element.
	 */
	private function render_css(): string {
		ob_start();
		( new Custom_Fonts_Public() )->add_style();

		return trim( strip_tags( ob_get_clean() ) );
	}
}
