<?php
/**
 * SVG sanitization across every core upload path.
 *
 * @package Orbit_Fox
 */

/**
 * Class Test_Svg_Upload_Paths
 */
class Test_Svg_Upload_Paths extends WP_UnitTestCase {

	const MALICIOUS_SVG = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><circle r="5"/></svg>';

	const CLEAN_SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><circle r="5"/></svg>';

	/**
	 * @var list<string>
	 */
	private $files = array();

	public function setUp(): void {
		parent::setUp();

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
	}

	public function tearDown(): void {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}

		parent::tearDown();
	}

	/**
	 * Each module that allows SVG uploads, enabled on its own.
	 *
	 * @return array<string, array{0: class-string<Orbit_Fox_Module_Abstract>}>
	 */
	public function svg_modules(): array {
		return array(
			'svg uploads'  => array( 'Svg_Uploads_OBFX_Module' ),
			'custom fonts' => array( 'Custom_Fonts_OBFX_Module' ),
		);
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_raw_body_rest_upload_stores_sanitized_svg( string $module_class ): void {
		$this->enable_module( $module_class );
		$this->sniff_svg_as_svg();

		$request = new WP_REST_Request( 'POST', '/wp/v2/media' );
		$request->set_header( 'Content-Type', 'image/svg+xml' );
		$request->set_header( 'Content-Disposition', 'attachment; filename="raw-body.svg"' );
		$request->set_body( self::MALICIOUS_SVG );
		// Custom Fonts stores no SVG dimensions, which makes core warn while listing image sizes.
		$request->set_param( '_fields', 'id' );
		$response = rest_do_request( $request );

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		$this->assertSanitizedFile( get_attached_file( $response->get_data()['id'] ) );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_media_sideload_stores_sanitized_svg( string $module_class ): void {
		$this->enable_module( $module_class );
		$this->sniff_svg_as_svg();

		$tmp_name = wp_tempnam( 'sideload.svg' );
		file_put_contents( $tmp_name, self::MALICIOUS_SVG );

		$attachment_id = media_handle_sideload(
			array(
				'name'     => 'sideload.svg',
				'tmp_name' => $tmp_name,
			),
			0
		);

		$this->assertIsInt( $attachment_id, is_wp_error( $attachment_id ) ? $attachment_id->get_error_message() : '' );

		$this->assertSanitizedFile( get_attached_file( $attachment_id ) );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_upload_bits_refuses_svg_the_sanitizer_would_change( string $module_class ): void {
		$this->enable_module( $module_class );

		$upload = wp_upload_bits( 'upload-bits.svg', null, self::MALICIOUS_SVG );
		if ( ! empty( $upload['file'] ) ) {
			$this->files[] = $upload['file'];
		}

		$this->assertSame( 'This SVG can not be sanitized!', $upload['error'] );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_upload_bits_stores_svg_the_sanitizer_leaves_unchanged( string $module_class ): void {
		$this->enable_module( $module_class );

		$upload        = wp_upload_bits( 'upload-bits-clean.svg', null, self::CLEAN_SVG );
		$this->files[] = $upload['file'];

		$this->assertFalse( $upload['error'] );
		$this->assertSame( self::CLEAN_SVG, file_get_contents( $upload['file'] ) );
	}

	public function test_upload_bits_refuses_unsafe_gzipped_svg(): void {
		$this->enable_module( 'Svg_Uploads_OBFX_Module' );

		$upload = wp_upload_bits( 'upload-bits.svgz', null, gzencode( self::MALICIOUS_SVG ) );
		if ( ! empty( $upload['file'] ) ) {
			$this->files[] = $upload['file'];
		}

		$this->assertSame( 'This SVG can not be sanitized!', $upload['error'] );
	}

	public function test_upload_bits_keeps_empty_placeholder_files(): void {
		$this->enable_module( 'Svg_Uploads_OBFX_Module' );

		$upload        = wp_upload_bits( 'placeholder.svg', null, '' );
		$this->files[] = $upload['file'];

		$this->assertFalse( $upload['error'] );
	}

	/**
	 * Register the module's hooks the way the plugin does for an active module.
	 */
	private function enable_module( string $module_class ): void {
		$loader = new Orbit_Fox_Loader();
		$module = new $module_class();
		$module->register_loader( $loader );
		$module->hooks();
		$loader->run();
	}

	/**
	 * Core accepts an .svg only when fileinfo reports image/svg+xml, which depends on the host's libmagic.
	 * Pin that result so the sanitizer is exercised on every host, as on the hosts where the bypass works.
	 */
	private function sniff_svg_as_svg(): void {
		add_filter(
			'wp_check_filetype_and_ext',
			function ( $data, $file, $filename ) {
				if ( '.svg' === substr( $filename, -4 ) ) {
					$data['ext']  = 'svg';
					$data['type'] = 'image/svg+xml';
				}

				return $data;
			},
			5,
			3
		);
	}

	private function assertSanitizedFile( string $file ): void {
		$this->files[] = $file;

		$stored = file_get_contents( $file );
		$this->assertStringNotContainsString( '<script', $stored );
		$this->assertStringContainsString( '<circle', $stored );
	}
}
