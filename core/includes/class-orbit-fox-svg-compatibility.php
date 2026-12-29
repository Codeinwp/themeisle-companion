<?php
/**
 * Shared helpers for SVG uploads.
 *
 * @package Orbit_Fox
 */

/**
 * Normalizes legacy SVG namespace references and sanitizes SVG files that skip the upload prefilters.
 */
class Orbit_Fox_Svg_Compatibility {

	/**
	 * Namespace entities of older Adobe SVG exports, and the only values they may hold.
	 *
	 * @var array<string, string>
	 */
	const LEGACY_NAMESPACES = array(
		'ns_svg'         => 'http://www.w3.org/2000/svg',
		'ns_xlink'       => 'http://www.w3.org/1999/xlink',
		'ns_extend'      => 'http://ns.adobe.com/Extensibility/1.0/',
		'ns_ai'          => 'http://ns.adobe.com/AdobeIllustrator/10.0/',
		'ns_graphs'      => 'http://ns.adobe.com/Graphs/1.0/',
		'ns_vars'        => 'http://ns.adobe.com/Variables/1.0/',
		'ns_imrep'       => 'http://ns.adobe.com/ImageReplacement/1.0/',
		'ns_sfw'         => 'http://ns.adobe.com/SaveForWeb/1.0/',
		'ns_custom'      => 'http://ns.adobe.com/GenericCustomNamespace/1.0/',
		'ns_adobe_xpath' => 'http://ns.adobe.com/XPath/1.0/',
	);

	/**
	 * Replace the fixed namespace entities used by older Adobe SVG exports.
	 *
	 * The sanitizer removes DTD declarations before parsing. Resolving only this
	 * fixed namespace allowlist in exact attribute values keeps those exports
	 * readable without processing document-defined entities.
	 *
	 * @param string $svg SVG markup.
	 *
	 * @return string
	 */
	public static function resolve_legacy_namespace_entities( $svg ) {
		if ( false === stripos( $svg, '&ns_' ) ) {
			return $svg;
		}

		$namespaces = self::LEGACY_NAMESPACES;

		$output   = '';
		$offset   = 0;
		$length   = strlen( $svg );
		$sections = array(
			'<!--'      => '-->',
			'<![CDATA[' => ']]>',
			'<?'        => '?>',
		);

		while ( true ) {
			$start = strpos( $svg, '<', $offset );
			if ( false === $start ) {
				break;
			}

			$output .= substr( $svg, $offset, $start - $offset );

			foreach ( $sections as $opener => $closer ) {
				$opener_length = strlen( $opener );
				if ( $opener !== substr( $svg, $start, $opener_length ) ) {
					continue;
				}

				$closer_length = strlen( $closer );
				$end           = strpos( $svg, $closer, $start + $opener_length );
				if ( false === $end ) {
					return $output . substr( $svg, $start );
				}

				$end    += $closer_length;
				$output .= substr( $svg, $start, $end - $start );
				$offset  = $end;
				continue 2;
			}

			$is_doctype = 0 === strncasecmp( substr( $svg, $start, 9 ), '<!DOCTYPE', 9 );
			$is_markup  = isset( $svg[ $start + 1 ] ) && ( '!' === $svg[ $start + 1 ] || '/' === $svg[ $start + 1 ] );
			$end        = self::find_markup_end( $svg, $start + 1, $is_doctype );
			if ( false === $end ) {
				return $output . substr( $svg, $start );
			}

			$markup = substr( $svg, $start, $end - $start + 1 );
			if ( ! $is_doctype && ! $is_markup ) {
				$markup = self::resolve_attribute_entities( $markup, $namespaces );
			}

			$output .= $markup;
			$offset  = $end + 1;
		}

		return $output . substr( $svg, $offset, $length - $offset );
	}

	/**
	 * Whether a file name is an SVG, by extension only.
	 *
	 * A fixed map, since some uploads (font files) swap the allowed mimes and some writers never sniff the content.
	 *
	 * @param string $name File name.
	 *
	 * @return bool
	 */
	public static function is_svg_name( $name ) {
		$filetype = wp_check_filetype(
			$name,
			array(
				'svg'  => 'image/svg+xml',
				'svgz' => 'image/svg+xml',
			)
		);

		return false !== $filetype['ext'];
	}

	/**
	 * Sanitize the stored file of a new attachment.
	 *
	 * Covers importers that copy files into uploads without the upload prefilters.
	 *
	 * @param int                    $attachment_id Attachment ID.
	 * @param callable(string): bool $sanitize_file Sanitizes an SVG file in place; false when it can not.
	 *
	 * @return void
	 */
	public static function sanitize_attachment_file( $attachment_id, $sanitize_file ) {
		$file = get_attached_file( $attachment_id );
		if ( $file ) {
			self::sanitize_stored_file( $file, $sanitize_file );
		}
	}

	/**
	 * Sanitize an SVG when its path is saved on an attachment.
	 *
	 * Covers importers such as WP All Import, which remove every add_attachment action before inserting the attachment.
	 *
	 * @param string                 $file          Path to the attached file, absolute or relative to the uploads directory.
	 * @param callable(string): bool $sanitize_file Sanitizes an SVG file in place; false when it can not.
	 *
	 * @return string The path unchanged, or an empty string for a rejected file, so core stores no path to it.
	 */
	public static function sanitize_attached_path( $file, $sanitize_file ) {
		$path = is_file( $file ) ? $file : path_join( wp_get_upload_dir()['basedir'], $file );

		return self::sanitize_stored_file( $path, $sanitize_file ) ? $file : '';
	}

	/**
	 * Refuse an SVG that wp_upload_bits() would write unless its bits are safe as given, and sanitize the written file once the request ends.
	 *
	 * wp_upload_bits() writes the bits as given, and the file is public until sanitized; its callers (XML-RPC) can also bail out
	 * before creating an attachment. The final path is taken from the wp_unique_filename() call it makes right after this filter.
	 *
	 * @param array{name: string, bits: string, time: string|null}|string $upload_bits   Upload data, or an earlier callback's error message.
	 * @param callable(string): bool                                       $sanitize_file Sanitizes an SVG file in place; false when it can not.
	 *
	 * @return array{name: string, bits: string, time: string|null}|string The upload data unchanged, or an error message.
	 */
	public static function sanitize_upload_bits_file( $upload_bits, $sanitize_file ) {
		if ( ! is_array( $upload_bits ) || ! self::is_svg_name( $upload_bits['name'] ) ) {
			return $upload_bits;
		}

		// Importers pass empty bits to reserve a filename; the shutdown pass covers what they write into it.
		if ( ! empty( $upload_bits['bits'] ) && ! self::is_safe_as_given( $upload_bits['bits'] ) ) {
			return __( 'This SVG can not be sanitized!', 'themeisle-companion' );
		}

		$capture_path = function ( $filename, $ext, $dir ) use ( &$capture_path, $sanitize_file ) {
			remove_filter( 'wp_unique_filename', $capture_path, PHP_INT_MAX );

			$file = trailingslashit( $dir ) . $filename;
			add_action(
				'shutdown',
				function () use ( $file, $sanitize_file ) {
					self::sanitize_stored_file( $file, $sanitize_file );
				}
			);

			return $filename;
		};
		add_filter( 'wp_unique_filename', $capture_path, PHP_INT_MAX, 3 );

		return $upload_bits;
	}

	/**
	 * Sanitize a temporary SVG in place when its type is checked, before the caller copies it into uploads.
	 *
	 * WordPress Importer checks the downloaded temp file this way, then copy()s it into uploads with no other hook.
	 * A file the sanitizer rejects gets no type, so the caller refuses it.
	 *
	 * @param array{ext: string|false, type: string|false, proper_filename: string|false} $data          File type data.
	 * @param string                                                                     $file          Full path to the file.
	 * @param string                                                                     $filename      File name.
	 * @param callable(string): bool                                                     $sanitize_file Sanitizes an SVG file in place; false when it can not.
	 *
	 * @return array{ext: string|false, type: string|false, proper_filename: string|false}
	 */
	public static function sanitize_checked_temp_file( $data, $file, $filename, $sanitize_file ) {
		if ( ! self::is_svg_name( $filename ) || ! is_file( $file ) || ! self::is_in_temp_dir( $file ) ) {
			return $data;
		}

		if ( ! call_user_func( $sanitize_file, $file ) ) {
			$data['ext']  = false;
			$data['type'] = false;
		}

		return $data;
	}

	/**
	 * Whether a file sits inside the temp directory, after resolving symlinks.
	 *
	 * @param string $file File path.
	 *
	 * @return bool
	 */
	private static function is_in_temp_dir( $file ) {
		$temp_dir = realpath( get_temp_dir() );
		$path     = realpath( $file );

		return false !== $temp_dir && false !== $path && 0 === strpos( wp_normalize_path( $path ), trailingslashit( wp_normalize_path( $temp_dir ) ) );
	}

	/**
	 * Sanitize an SVG already stored in uploads, deleting it when it can not be sanitized.
	 *
	 * No capability check: the file is already stored, so only the sanitizer decides.
	 *
	 * @param string                 $file          Absolute file path.
	 * @param callable(string): bool $sanitize_file Sanitizes an SVG file in place; false when it can not.
	 *
	 * @return bool False when the file was rejected.
	 */
	private static function sanitize_stored_file( $file, $sanitize_file ) {
		if ( ! is_file( $file ) || ! self::is_svg_name( wp_basename( $file ) ) || call_user_func( $sanitize_file, $file ) ) {
			return true;
		}

		wp_delete_file( $file );

		return false;
	}

	/**
	 * Whether SVG bits can be stored unchanged.
	 *
	 * The prolog is checked as text, since libxml builds differ in whether the sanitizer sees nodes outside the root.
	 * It may hold only an XML declaration, comments, and a DOCTYPE that declares the legacy namespace entities
	 * with their exact values, so the browser resolves them as the sanitized copy did.
	 *
	 * @param string $svg SVG or gzipped SVG bits.
	 *
	 * @return bool
	 */
	private static function is_safe_as_given( $svg ) {
		if ( 0 === strpos( $svg, "\x1f\x8b\x08" ) ) {
			$svg = function_exists( 'gzdecode' ) ? gzdecode( $svg ) : false;
		}

		$body = false === $svg ? false : self::strip_prolog( $svg );
		if ( false === $body || false !== strpos( $body, '<?' ) || preg_match( '/<!(?!--|\[CDATA\[)/', $body ) ) {
			return false;
		}

		// Comments are inert, but the sanitizer reports them.
		$body = self::strip_comments( $body );
		if ( false === $body ) {
			return false;
		}

		$sanitizer = new \enshrined\svgSanitize\Sanitizer();

		return false !== $sanitizer->sanitize( self::resolve_legacy_namespace_entities( $body ) ) && array() === $sanitizer->getXmlIssues();
	}

	/**
	 * Remove the comments an XML parser would see, keeping CDATA sections and quoted values intact.
	 *
	 * @param string $markup Markup from the root element on.
	 *
	 * @return string|false False when a comment, CDATA section or tag is not closed.
	 */
	private static function strip_comments( $markup ) {
		$output = '';
		$offset = 0;
		while ( true ) {
			$start = strpos( $markup, '<', $offset );
			if ( false === $start ) {
				return $output . substr( $markup, $offset );
			}

			$output .= substr( $markup, $offset, $start - $offset );

			if ( '<!--' === substr( $markup, $start, 4 ) ) {
				$end = strpos( $markup, '-->', $start + 4 );
				if ( false === $end ) {
					return false;
				}
				$offset = $end + 3;
				continue;
			}

			if ( '<![CDATA[' === substr( $markup, $start, 9 ) ) {
				$end = strpos( $markup, ']]>', $start + 9 );
				$end = false === $end ? false : $end + 2;
			} else {
				$end = self::find_markup_end( $markup, $start + 1 );
			}

			if ( false === $end ) {
				return false;
			}

			$output .= substr( $markup, $start, $end - $start + 1 );
			$offset  = $end + 1;
		}
	}

	/**
	 * Remove an allowed prolog from SVG markup.
	 *
	 * @param string $svg SVG markup.
	 *
	 * @return string|false The markup from the root element on, or false when the prolog holds anything else.
	 */
	private static function strip_prolog( $svg ) {
		$offset = "\xEF\xBB\xBF" === substr( $svg, 0, 3 ) ? 3 : 0;
		if ( preg_match( '/<\?xml\s/A', $svg, $matches, 0, $offset ) ) {
			$end = strpos( $svg, '?>', $offset );
			if ( false === $end ) {
				return false;
			}
			$offset = $end + 2;
		}

		$has_doctype = false;
		while ( true ) {
			$offset += strspn( $svg, " \t\r\n", $offset );

			if ( '<!--' === substr( $svg, $offset, 4 ) ) {
				$end = strpos( $svg, '-->', $offset + 4 );
				if ( false === $end ) {
					return false;
				}
				$offset = $end + 3;
				continue;
			}

			if ( ! $has_doctype && 0 === strncasecmp( substr( $svg, $offset, 9 ), '<!DOCTYPE', 9 ) ) {
				$end = self::find_markup_end( $svg, $offset + 1, true );
				if ( false === $end || ! self::is_legacy_doctype( substr( $svg, $offset, $end - $offset + 1 ) ) ) {
					return false;
				}
				$offset      = $end + 1;
				$has_doctype = true;
				continue;
			}

			return substr( $svg, $offset );
		}
	}

	/**
	 * Whether a DOCTYPE declares nothing but legacy namespace entities with their exact values.
	 *
	 * @param string $doctype Full DOCTYPE declaration.
	 *
	 * @return bool
	 */
	private static function is_legacy_doctype( $doctype ) {
		if ( ! preg_match( '/\A<!DOCTYPE\s+svg\b[^\[>]*(?:\[(.*)\])?\s*>\z/si', $doctype, $matches ) ) {
			return false;
		}

		// Read declarations in order, so a comment counts only where a parser would start one.
		$subset = isset( $matches[1] ) ? $matches[1] : '';
		$offset = 0;
		while ( preg_match( '/\s*(?:<!--.*?-->|<!ENTITY\s+(\w+)\s+(["\'])(.*?)\2\s*>)/As', $subset, $token, 0, $offset ) ) {
			$is_entity = isset( $token[1] ) && '' !== $token[1];
			if ( $is_entity && ( ! array_key_exists( $token[1], self::LEGACY_NAMESPACES ) || self::LEGACY_NAMESPACES[ $token[1] ] !== $token[3] ) ) {
				return false;
			}
			$offset += strlen( $token[0] );
		}

		return '' === trim( substr( $subset, $offset ) );
	}

	/**
	 * Find the closing bracket for a tag or declaration without resolving it.
	 *
	 * @param string $markup        Full SVG markup.
	 * @param int    $offset        Scan offset after the opening bracket.
	 * @param bool   $track_brackets Whether to track a DTD internal subset.
	 *
	 * @return int|false
	 */
	private static function find_markup_end( $markup, $offset, $track_brackets = false ) {
		$length = strlen( $markup );
		$depth  = 0;
		$quote  = '';

		for ( $index = $offset; $index < $length; $index++ ) {
			$character = $markup[ $index ];
			if ( '' !== $quote ) {
				if ( $character === $quote ) {
					$quote = '';
				}
				continue;
			}

			if ( $track_brackets && '<!--' === substr( $markup, $index, 4 ) ) {
				$comment_end = strpos( $markup, '-->', $index + 4 );
				if ( false === $comment_end ) {
					return false;
				}
				$index = $comment_end + 2;
				continue;
			}

			if ( '"' === $character || "'" === $character ) {
				$quote = $character;
				continue;
			}

			if ( $track_brackets && '[' === $character ) {
				$depth++;
				continue;
			}

			if ( $track_brackets && ']' === $character && $depth > 0 ) {
				$depth--;
				continue;
			}

			if ( '>' === $character && 0 === $depth ) {
				return $index;
			}
		}

		return false;
	}

	/**
	 * Resolve allowlisted namespace entity references used as attribute values.
	 *
	 * @param string               $tag        One complete start tag.
	 * @param array<string,string> $namespaces Fixed legacy namespace mapping.
	 *
	 * @return string
	 */
	private static function resolve_attribute_entities( $tag, $namespaces ) {
		$length       = strlen( $tag );
		$offset       = 1;
		$replacements = array();

		while ( $offset < $length && false === strpos( " \t\r\n/>", $tag[ $offset ] ) ) {
			$offset++;
		}

		while ( $offset < $length ) {
			while ( $offset < $length && false !== strpos( " \t\r\n", $tag[ $offset ] ) ) {
				$offset++;
			}

			if ( $offset >= $length || '/' === $tag[ $offset ] || '>' === $tag[ $offset ] ) {
				break;
			}

			if ( 1 !== preg_match( '/\G[^\s\/>=]+/', $tag, $name_match, 0, $offset ) ) {
				$offset++;
				continue;
			}

			$name    = $name_match[0];
			$offset += strlen( $name );
			while ( $offset < $length && false !== strpos( " \t\r\n", $tag[ $offset ] ) ) {
				$offset++;
			}

			if ( $offset >= $length || '=' !== $tag[ $offset ] ) {
				continue;
			}

			$offset++;
			while ( $offset < $length && false !== strpos( " \t\r\n", $tag[ $offset ] ) ) {
				$offset++;
			}

			if ( $offset >= $length || ( '"' !== $tag[ $offset ] && "'" !== $tag[ $offset ] ) ) {
				continue;
			}

			$quote       = $tag[ $offset ];
			$value_start = $offset + 1;
			$value_end   = strpos( $tag, $quote, $value_start );
			if ( false === $value_end ) {
				break;
			}

			$offset = $value_end + 1;
			$value  = substr( $tag, $value_start, $value_end - $value_start );
			if ( 1 !== preg_match( '/^&([A-Za-z_][A-Za-z0-9_.-]*);$/', $value, $entity_match ) ) {
				continue;
			}

			$entity_name = $entity_match[1];
			if ( isset( $namespaces[ $entity_name ] ) ) {
				$replacements[] = array( $value_start, $value_end - $value_start, $namespaces[ $entity_name ] );
			}
		}

		if ( empty( $replacements ) ) {
			return $tag;
		}

		$resolved = '';
		$cursor   = 0;
		foreach ( $replacements as $replacement ) {
			$resolved .= substr( $tag, $cursor, $replacement[0] - $cursor ) . $replacement[2];
			$cursor    = $replacement[0] + $replacement[1];
		}

		return $resolved . substr( $tag, $cursor );
	}
}
