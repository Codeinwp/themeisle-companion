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

	const BROKEN_SVG = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script>';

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
	 * SVG payloads that are unsafe as given, per module, as an XML-RPC client would send them.
	 *
	 * @return array<string, array{0: class-string<Orbit_Fox_Module_Abstract>, 1: string, 2: string, 3: string}>
	 */
	public function xmlrpc_unsafe_payloads(): array {
		$payloads = array(
			'script'                 => array( 'xmlrpc.svg', 'image/svg+xml', self::MALICIOUS_SVG ),
			'claimed png type'       => array( 'xmlrpc.svg', 'image/png', self::MALICIOUS_SVG ),
			'attlist default'        => array( 'xmlrpc.svg', 'image/svg+xml', '<!DOCTYPE svg [<!ATTLIST svg onload CDATA "alert(1)">]><svg xmlns="http://www.w3.org/2000/svg"><circle r="5"/></svg>' ),
			'redefined namespace'    => array( 'xmlrpc.svg', 'image/svg+xml', '<!DOCTYPE svg [<!ENTITY ns_svg "javascript:alert(1)">]><svg xmlns="http://www.w3.org/2000/svg"><a href="&ns_svg;"><circle r="5"/></a></svg>' ),
			'stylesheet instruction' => array( 'xmlrpc.svg', 'image/svg+xml', '<?xml-stylesheet type="text/xsl" href="https://example.invalid/x.xsl"?><svg xmlns="http://www.w3.org/2000/svg"><circle r="5"/></svg>' ),
			'php tag'                => array( 'xmlrpc.svg', 'image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg"><?php echo 1; ?><circle r="5"/></svg>' ),
			'cdata fake comment'     => array( 'xmlrpc.svg', 'image/svg+xml', '<svg xmlns="http://www.w3.org/2000/svg"><text><![CDATA[<!--]]></text><script>alert(1)</script><text><![CDATA[-->]]></text><circle r="5"/></svg>' ),
			'doctype fake comment'   => array( 'xmlrpc.svg', 'image/svg+xml', '<!DOCTYPE svg [<!ENTITY ns_svg "http://www.w3.org/2000/svg<!--"><!ATTLIST svg onload CDATA "alert(1)"><!ENTITY ns_xlink "-->">]><svg xmlns="http://www.w3.org/2000/svg"><circle r="5"/></svg>' ),
		);

		$cases = array();
		foreach ( $this->svg_modules() as $label => $module ) {
			foreach ( $payloads as $payload_label => $payload ) {
				$cases[ $label . ': ' . $payload_label ] = array_merge( array( $module[0] ), $payload );
			}
		}
		$cases['svg uploads: gzipped script'] = array( 'Svg_Uploads_OBFX_Module', 'xmlrpc.svgz', 'image/svg+xml', gzencode( self::MALICIOUS_SVG ) );

		return $cases;
	}

	/**
	 * wp_upload_bits() makes the file public as soon as it writes it, so unsafe bits must never reach the disk.
	 *
	 * @dataProvider xmlrpc_unsafe_payloads
	 */
	public function test_xmlrpc_media_upload_refuses_svg_unsafe_as_given( string $module_class, string $name, string $type, string $bits ): void {
		$this->enable_module( $module_class );
		$file = wp_upload_dir()['path'] . '/' . wp_unique_filename( wp_upload_dir()['path'], $name );

		$result = $this->xmlrpc_new_media_object( $name, $type, $bits );

		$this->assertInstanceOf( 'IXR_Error', $result );
		$this->assertSame( 500, $result->code );
		$this->assertFalse( file_exists( $file ) );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_xmlrpc_media_upload_accepts_commented_clean_svg( string $module_class ): void {
		$this->enable_module( $module_class );

		$svg  = '<?xml version="1.0" encoding="utf-8"?>' . "\n" . '<!-- Generator: Adobe Illustrator 16.0.0 -->' . "\n" . '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><circle r="5"/></svg>';
		$file = get_attached_file( $this->xmlrpc_upload( 'commented.svg', 'image/svg+xml', $svg ) );

		$this->assertSanitizedFile( $file );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_xmlrpc_media_upload_keeps_legacy_illustrator_svg( string $module_class ): void {
		$this->enable_module( $module_class );

		$legacy = '<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd" [
	<!ENTITY ns_svg "http://www.w3.org/2000/svg">
	<!ENTITY ns_xlink "http://www.w3.org/1999/xlink">
]>
<svg xmlns="&ns_svg;" xmlns:xlink="&ns_xlink;" width="100" height="100"><circle r="5"/></svg>';

		$file   = get_attached_file( $this->xmlrpc_upload( 'legacy.svg', 'image/svg+xml', $legacy ) );
		$stored = $this->read_svg( $file );

		$this->assertSanitizedFile( $file );
		$this->assertStringContainsString( 'xmlns="http://www.w3.org/2000/svg"', $stored );
		$this->assertStringNotContainsString( '<!DOCTYPE', $stored );
	}

	/**
	 * XML-RPC writes the file before checking the parent post, and the request can keep running after that check fails.
	 *
	 * @dataProvider svg_modules
	 */
	public function test_xmlrpc_upload_with_denied_parent_never_writes_unsafe_svg( string $module_class ): void {
		$this->enable_module( $module_class );

		$other_post = self::factory()->post->create( array( 'post_author' => self::factory()->user->create( array( 'role' => 'editor' ) ) ) );
		$file       = wp_upload_dir()['path'] . '/' . wp_unique_filename( wp_upload_dir()['path'], 'denied.svg' );

		$result = $this->xmlrpc_new_media_object( 'denied.svg', 'image/svg+xml', self::MALICIOUS_SVG, $other_post );

		$this->assertInstanceOf( 'IXR_Error', $result );
		$this->assertFalse( file_exists( $file ) );
	}

	/**
	 * WordPress Importer checks the downloaded temp file's type, then copy()s it into uploads with no other hook.
	 *
	 * @dataProvider svg_modules
	 */
	public function test_temp_svg_is_sanitized_when_its_type_is_checked( string $module_class ): void {
		$this->enable_module( $module_class );

		$tmp_name      = wp_tempnam( 'import.svg' );
		$this->files[] = $tmp_name;
		file_put_contents( $tmp_name, self::MALICIOUS_SVG );

		wp_check_filetype_and_ext( $tmp_name, 'import.svg' );

		$this->assertSanitizedFile( $tmp_name );
	}

	public function test_unsanitizable_temp_svg_gets_no_type(): void {
		$this->enable_module( 'Svg_Uploads_OBFX_Module' );

		$tmp_name      = wp_tempnam( 'broken.svg' );
		$this->files[] = $tmp_name;
		file_put_contents( $tmp_name, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script>' );

		$filetype = wp_check_filetype_and_ext( $tmp_name, 'broken.svg' );

		$this->assertFalse( $filetype['type'] );
		$this->assertFalse( $filetype['ext'] );
	}

	/**
	 * Importers reserve an empty file with wp_upload_bits() and write the download into it afterwards.
	 *
	 * @dataProvider svg_modules
	 */
	public function test_upload_bits_placeholder_written_later_is_sanitized_at_shutdown( string $module_class ): void {
		remove_all_actions( 'shutdown' );
		$this->enable_module( $module_class );

		$upload = wp_upload_bits( 'placeholder.svg', null, '' );
		file_put_contents( $upload['file'], self::MALICIOUS_SVG );
		do_action( 'shutdown' );

		$this->assertFalse( $upload['error'] );
		$this->assertSanitizedFile( $upload['file'] );
	}

	/**
	 * WP-CLI imports run with no current user unless --user is given.
	 *
	 * @dataProvider svg_modules
	 */
	public function test_copied_clean_svg_is_kept_without_current_user( string $module_class ): void {
		$this->enable_module( $module_class );
		wp_set_current_user( 0 );

		$file          = wp_upload_dir()['path'] . '/' . wp_unique_filename( wp_upload_dir()['path'], 'cli-import.svg' );
		$this->files[] = $file;
		file_put_contents( $file, '<svg xmlns="http://www.w3.org/2000/svg"><circle r="5"/></svg>' );
		wp_insert_attachment( array( 'post_mime_type' => 'image/svg+xml' ), $file );

		$this->assertSanitizedFile( $file );
	}

	/**
	 * Importers such as WordPress Importer copy the file into uploads and only then insert the attachment.
	 *
	 * @dataProvider svg_modules
	 */
	public function test_copied_attachment_file_is_sanitized( string $module_class ): void {
		$this->enable_module( $module_class );

		$file = wp_upload_dir()['path'] . '/' . wp_unique_filename( wp_upload_dir()['path'], 'imported.svg' );
		file_put_contents( $file, self::MALICIOUS_SVG );
		wp_insert_attachment( array( 'post_mime_type' => 'image/svg+xml' ), $file );

		$this->assertSanitizedFile( $file );
	}

	public function test_copied_svgz_attachment_file_is_sanitized(): void {
		$this->enable_module( 'Svg_Uploads_OBFX_Module' );

		$file = wp_upload_dir()['path'] . '/' . wp_unique_filename( wp_upload_dir()['path'], 'imported.svgz' );
		file_put_contents( $file, gzencode( self::MALICIOUS_SVG ) );
		wp_insert_attachment( array( 'post_mime_type' => 'image/svg+xml' ), $file );

		$this->assertSanitizedFile( $file );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_attachment_file_the_sanitizer_rejects_is_deleted( string $module_class ): void {
		$this->enable_module( $module_class );

		$file          = wp_upload_dir()['path'] . '/' . wp_unique_filename( wp_upload_dir()['path'], 'broken.svg' );
		$this->files[] = $file;
		file_put_contents( $file, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script>' );
		wp_insert_attachment( array( 'post_mime_type' => 'image/svg+xml' ), $file );

		$this->assertFalse( file_exists( $file ) );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_copied_svg_is_sanitized_without_add_attachment( string $module_class ): void {
		$this->enable_module( $module_class );

		$attachment_id = $this->import_without_add_attachment( self::MALICIOUS_SVG );

		$this->assertSanitizedFile( get_attached_file( $attachment_id ) );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_copied_svg_the_sanitizer_rejects_is_deleted_without_add_attachment( string $module_class ): void {
		$this->enable_module( $module_class );

		$attachment_id = $this->import_without_add_attachment( self::BROKEN_SVG );

		$this->assertFalse( file_exists( end( $this->files ) ) );
		$this->assertEmpty( get_attached_file( $attachment_id ) );
	}

	/**
	 * @dataProvider svg_modules
	 */
	public function test_copied_svg_is_sanitized_without_add_attachment_or_current_user( string $module_class ): void {
		$this->enable_module( $module_class );
		wp_set_current_user( 0 );

		$attachment_id = $this->import_without_add_attachment( self::MALICIOUS_SVG );

		$this->assertSanitizedFile( get_attached_file( $attachment_id ) );
	}

	/**
	 * Each module, with the new path given as absolute and as relative to the uploads directory.
	 *
	 * @return array<string, array{0: class-string<Orbit_Fox_Module_Abstract>, 1: bool}>
	 */
	public function svg_modules_and_path_forms(): array {
		$cases = array();
		foreach ( $this->svg_modules() as $label => $module ) {
			$cases[ $label . ', absolute path' ] = array( $module[0], false );
			$cases[ $label . ', relative path' ] = array( $module[0], true );
		}

		return $cases;
	}

	/**
	 * @dataProvider svg_modules_and_path_forms
	 */
	public function test_svg_set_on_existing_attachment_is_sanitized( string $module_class, bool $is_relative ): void {
		$this->enable_module( $module_class );
		$attachment_id = wp_insert_attachment( array( 'post_mime_type' => 'image/svg+xml' ), 'previous.svg' );
		$file          = $this->copy_svg( self::MALICIOUS_SVG );

		update_attached_file( $attachment_id, $is_relative ? _wp_relative_upload_path( $file ) : $file );

		$this->assertSame( $file, get_attached_file( $attachment_id ) );
		$this->assertSanitizedFile( $file );
	}

	/**
	 * @dataProvider svg_modules_and_path_forms
	 */
	public function test_rejected_svg_set_on_existing_attachment_leaves_no_path( string $module_class, bool $is_relative ): void {
		$this->enable_module( $module_class );
		$attachment_id = wp_insert_attachment( array( 'post_mime_type' => 'image/svg+xml' ), 'previous.svg' );
		$file          = $this->copy_svg( self::BROKEN_SVG );

		update_attached_file( $attachment_id, $is_relative ? _wp_relative_upload_path( $file ) : $file );

		$this->assertFalse( file_exists( $file ) );
		$this->assertEmpty( get_attached_file( $attachment_id ) );
	}

	public function test_font_face_upload_stores_sanitized_svg(): void {
		if ( ! class_exists( 'WP_REST_Font_Faces_Controller' ) ) {
			$this->markTestSkipped( 'The font library REST routes need WordPress 6.5.' );
		}

		$this->enable_module( 'Svg_Uploads_OBFX_Module' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		// Core uses this action instead of wp_handle_upload under unit tests.
		add_filter(
			'wp_handle_mock_upload_prefilter',
			function ( $file ) {
				return apply_filters( 'wp_handle_upload_prefilter', $file );
			}
		);

		$family_id = self::factory()->post->create(
			array(
				'post_type'    => 'wp_font_family',
				'post_status'  => 'publish',
				'post_title'   => 'Test Family',
				'post_content' => wp_json_encode( array( 'fontFamily' => '"Test Family"' ) ),
			)
		);
		$tmp_name  = wp_tempnam( 'font.svg' );
		file_put_contents( $tmp_name, self::MALICIOUS_SVG );

		$request = new WP_REST_Request( 'POST', '/wp/v2/font-families/' . $family_id . '/font-faces' );
		$request->set_param( 'theme_json_version', WP_REST_Font_Faces_Controller::LATEST_THEME_JSON_VERSION_SUPPORTED );
		$request->set_param(
			'font_face_settings',
			wp_json_encode(
				array(
					'fontFamily' => '"Test Family"',
					'src'        => 'file-0',
				)
			)
		);
		$request->set_file_params(
			array(
				'file-0' => array(
					'name'     => 'font.svg',
					'type'     => 'image/svg+xml',
					'tmp_name' => $tmp_name,
					'error'    => 0,
					'size'     => filesize( $tmp_name ),
				),
			)
		);
		$response = rest_do_request( $request );

		$this->assertSame( 201, $response->get_status(), wp_json_encode( $response->get_data() ) );

		$this->assertSanitizedFile( wp_get_font_dir()['path'] . '/' . wp_basename( $response->get_data()['font_face_settings']['src'] ) );
	}

	/**
	 * Upload through XML-RPC metaWeblog.newMediaObject as an Author, which writes with wp_upload_bits().
	 *
	 * @return int Attachment ID.
	 */
	private function xmlrpc_upload( string $name, string $type, string $bits ): int {
		$result = $this->xmlrpc_new_media_object( $name, $type, $bits );

		$this->assertIsArray( $result, $result instanceof IXR_Error ? $result->message : '' );

		return (int) $result['id'];
	}

	/**
	 * Call XML-RPC metaWeblog.newMediaObject as an Author.
	 *
	 * @return array<string, mixed>|IXR_Error
	 */
	private function xmlrpc_new_media_object( string $name, string $type, string $bits, int $post_id = 0 ) {
		require_once ABSPATH . WPINC . '/class-IXR.php';
		require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';

		self::factory()->user->create(
			array(
				'role'       => 'author',
				'user_login' => 'xmlrpc_author',
				'user_pass'  => 'xmlrpc_author',
			)
		);

		$server = new wp_xmlrpc_server();

		return $server->mw_newMediaObject(
			array(
				1,
				'xmlrpc_author',
				'xmlrpc_author',
				array(
					'name'    => $name,
					'type'    => $type,
					'bits'    => $bits,
					'post_id' => $post_id,
				),
			)
		);
	}

	/**
	 * Copy an SVG into uploads and attach it as WP All Import does, with every add_attachment action removed.
	 *
	 * @return int Attachment ID.
	 */
	private function import_without_add_attachment( string $svg ): int {
		remove_all_actions( 'add_attachment' );

		return wp_insert_attachment( array( 'post_mime_type' => 'image/svg+xml' ), $this->copy_svg( $svg ) );
	}

	/**
	 * Write an SVG into uploads without any upload hook.
	 *
	 * @return string Path of the file.
	 */
	private function copy_svg( string $svg ): string {
		$dir           = wp_upload_dir()['path'];
		$file          = $dir . '/' . wp_unique_filename( $dir, 'imported.svg' );
		$this->files[] = $file;
		file_put_contents( $file, $svg );

		return $file;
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

		$stored = $this->read_svg( $file );
		$this->assertStringNotContainsString( '<script', $stored );
		$this->assertStringContainsString( '<circle', $stored );
	}

	private function read_svg( string $file ): string {
		$contents = file_get_contents( $file );

		return 0 === strpos( $contents, "\x1f\x8b\x08" ) ? gzdecode( $contents ) : $contents;
	}
}
