<?php
/**
 * Turns page HTML into clean Markdown-style plain text.
 *
 * Every pattern here is written to finish in one pass over the text (possessive
 * quantifiers, no lazy ".*?" across the whole document), so very long articles
 * cannot exhaust PCRE's stack or backtracking limits.
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Converter {

	const WS        = " \t\n\r\0\x0B";
	const MAX_BYTES = 2000000;

	/** @var array Unique post slug => text file key, for pointing internal links at text versions. */
	private static $link_map = array();

	/** @var string Guides folder used when building text file addresses. */
	private static $guides_dir = 'llms-guides';

	/** @var array Last parts of the site's own addresses linked from the text being converted, as slug => true. */
	private static $linked = array();

	/** @var array Code blocks set aside during the conversion, so nothing touches their spacing. */
	private static $code = array();

	/** @var array Image descriptions already used in the text being converted, as text => true. */
	private static $images = array();

	public static function configure( array $link_map, $guides_dir ) {
		self::$link_map   = $link_map;
		self::$guides_dir = (string) $guides_dir;
	}

	/** Which of the site's own addresses the last converted text linked to. */
	public static function linked_slugs() {
		return array_map( 'strval', array_keys( self::$linked ) );
	}

	/* ------------------------------------------------------------------
	 * Small helpers
	 * ---------------------------------------------------------------- */

	public static function re( $pattern, $replacement, $subject ) {
		$result = preg_replace( $pattern, $replacement, $subject );
		return ( null === $result ) ? $subject : $result;
	}

	public static function re_cb( $pattern, $callback, $subject ) {
		$result = preg_replace_callback( $pattern, $callback, $subject );
		return ( null === $result ) ? $subject : $result;
	}

	public static function utf8( $text ) {
		$text = (string) $text;
		if ( '' === $text || preg_match( '//u', $text ) ) {
			return $text;
		}
		$fixed = htmlspecialchars_decode( htmlspecialchars( $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' ), ENT_NOQUOTES );
		return str_replace( "\xEF\xBF\xBD", '', $fixed );
	}

	public static function decode( $text ) {
		return html_entity_decode( self::utf8( $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/** Escapes text that is put back into the HTML before tags are stripped, so a "<" in it survives. */
	public static function esc( $text ) {
		return htmlspecialchars( (string) $text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/** Plain strip_tags: script and style are already gone, so no extra regex pass is needed. */
	public static function strip( $html ) {
		return preg_replace( '/<[^>]*+>/', '', (string) $html );
	}

	public static function squash( $text ) {
		return trim( self::re( '/\s+/u', ' ', (string) $text ), self::WS );
	}

	/** "Inner HTML up to the matching closing tag", without backtracking. */
	private static function inner( $tag ) {
		return '((?:[^<]++|<(?!/' . $tag . '\s*>))*+)';
	}

	public static function attr( $tag, $name ) {
		$pattern = '/\s' . preg_quote( $name, '/' ) . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+))/i';
		if ( ! preg_match( $pattern, ' ' . $tag, $m ) ) {
			return '';
		}
		$value = '';
		if ( isset( $m[3] ) && '' !== $m[3] ) {
			$value = $m[3];
		} elseif ( isset( $m[2] ) && '' !== $m[2] ) {
			$value = $m[2];
		} elseif ( isset( $m[1] ) ) {
			$value = $m[1];
		}
		return trim( self::decode( $value ), self::WS );
	}

	public static function abs_url( $url ) {
		$url = trim( (string) $url, self::WS );
		if ( '' === $url ) {
			return '';
		}
		if ( 0 === strpos( $url, '//' ) ) {
			return 'https:' . $url;
		}
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $url ) ) {
			return $url;
		}
		if ( '#' === $url[0] || '?' === $url[0] ) {
			return '';
		}
		$home   = wp_parse_url( home_url( '/' ) );
		$origin = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . '://'
			. ( isset( $home['host'] ) ? $home['host'] : '' )
			. ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		if ( '/' === $url[0] ) {
			return $origin . $url;
		}
		return trailingslashit( home_url() ) . $url;
	}

	public static function md_link( $text, $url ) {
		$text = str_replace( array( '[', ']' ), array( '\[', '\]' ), self::squash( $text ) );
		$url  = str_replace( array( ' ', '(', ')' ), array( '%20', '%28', '%29' ), trim( (string) $url, self::WS ) );
		return '[' . $text . '](' . $url . ')';
	}

	public static function guide_url( $key ) {
		return home_url( '/' . self::$guides_dir . '/' . $key . '.txt' );
	}

	/** Points a link to one of the site's own included pages at that page's text version. */
	public static function map_internal_url( $url ) {
		$host  = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return $url;
		}
		$strip = function ( $h ) {
			return preg_replace( '/^www\./', '', strtolower( $h ) );
		};
		if ( $strip( $parts['host'] ) !== $strip( $host ) ) {
			return $url;
		}
		$path = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		if ( '' === $path ) {
			return $url;
		}
		$segments = explode( '/', $path );
		$slug     = strtolower( (string) end( $segments ) );
		self::$linked[ $slug ] = true;
		return isset( self::$link_map[ $slug ] ) ? self::guide_url( self::$link_map[ $slug ] ) : $url;
	}

	public static function video_url( $src ) {
		$src = self::abs_url( $src );
		if ( preg_match( '#(?:youtube(?:-nocookie)?\.com/(?:embed/|v/|shorts/|live/|watch\?(?:[^\s"\'<>]*&)?v=)|youtu\.be/)([A-Za-z0-9_-]{6,})#i', $src, $m ) ) {
			$start = preg_match( '#[?&](?:start|t)=(\d+)s?(?:&|$)#i', $src, $t ) ? '&t=' . $t[1] : '';
			return array( 'https://www.youtube.com/watch?v=' . $m[1] . $start, true );
		}
		if ( preg_match( '#vimeo\.com/(?:video/)?(\d+)#i', $src, $m ) ) {
			return array( 'https://vimeo.com/' . $m[1], true );
		}
		if ( preg_match( '#loom\.com/(?:embed|share)/([A-Za-z0-9]+)#i', $src, $m ) ) {
			return array( 'https://www.loom.com/share/' . $m[1], true );
		}
		// WordPress adds ?_=1 to [video] sources; it is not part of the real address.
		$src = self::re( '/([?&])_=\d+(?:&|$)/', '$1', $src );
		$src = rtrim( $src, '?&' );
		if ( preg_match( '#^https?://\S+\.(?:mp4|webm|mov|m4v|ogv)(?:\?\S*)?$#i', $src ) ) {
			return array( $src, true );
		}
		return array( $src, false );
	}

	/* ------------------------------------------------------------------
	 * Linear removal of elements whose content is never text
	 * ---------------------------------------------------------------- */

	private static function boundary_at( $html, $at ) {
		$char = substr( $html, $at, 1 );
		return '' === $char || 1 === preg_match( '/[\s>\/]/', $char );
	}

	public static function remove_elements( $html, array $tags ) {
		foreach ( $tags as $tag ) {
			$open_len  = strlen( $tag ) + 1;
			$close_len = strlen( $tag ) + 2;
			$out       = '';
			$pos       = 0;
			$len       = strlen( $html );
			while ( $pos < $len ) {
				$start = stripos( $html, '<' . $tag, $pos );
				if ( false === $start ) {
					break;
				}
				if ( ! self::boundary_at( $html, $start + $open_len ) ) {
					$out .= substr( $html, $pos, $start + $open_len - $pos );
					$pos  = $start + $open_len;
					continue;
				}
				$out .= substr( $html, $pos, $start - $pos );
				$gt   = strpos( $html, '>', $start );
				if ( false === $gt ) {
					$pos = $len;
					break;
				}
				if ( '/' === substr( $html, $gt - 1, 1 ) ) {
					$pos = $gt + 1;
					continue;
				}
				$search = $gt + 1;
				$close  = false;
				while ( false !== ( $found = stripos( $html, '</' . $tag, $search ) ) ) {
					if ( self::boundary_at( $html, $found + $close_len ) ) {
						$close = $found;
						break;
					}
					$search = $found + $close_len;
				}
				if ( false === $close ) {
					$pos = $gt + 1;
					continue;
				}
				$end = strpos( $html, '>', $close );
				$pos = ( false === $end ) ? $len : $end + 1;
			}
			$html = $out . ( $pos < $len ? substr( $html, $pos ) : '' );
		}
		return $html;
	}

	public static function remove_comments( $html ) {
		$out = '';
		$pos = 0;
		while ( false !== ( $start = strpos( $html, '<!--', $pos ) ) ) {
			$out .= substr( $html, $pos, $start - $pos );
			$end  = strpos( $html, '-->', $start + 4 );
			if ( false === $end ) {
				return $out;
			}
			$pos = $end + 3;
		}
		return $out . substr( $html, $pos );
	}

	/**
	 * Counts opening tags that never close. Badly broken markup with hundreds of
	 * them would make the paired-tag patterns slow, so such content takes a
	 * simpler path instead.
	 */
	public static function unclosed_tags( $html ) {
		$total = 0;
		foreach ( array( 'a', 'strong', 'b', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'iframe', 'video', 'audio', 'picture', 'table', 'tr', 'td', 'th', 'ol', 'ul' ) as $tag ) {
			$open   = preg_match_all( '#<' . $tag . '\b#i', $html );
			$close  = preg_match_all( '#</' . $tag . '\s*>#i', $html );
			$total += max( 0, (int) $open - (int) $close );
		}
		return $total;
	}

	/* ------------------------------------------------------------------
	 * Code, buttons and images
	 * ---------------------------------------------------------------- */

	/** Sets code blocks aside, with their line breaks and indentation, until restore_code(). */
	public static function keep_code( $html ) {
		if ( false === stripos( $html, '<pre' ) ) {
			return $html;
		}
		return self::re_cb(
			'#<pre\b([^>]*+)>' . self::inner( 'pre' ) . '</pre\s*>#i',
			function ( $m ) {
				$verse = ( false !== stripos( $m[1], 'wp-block-verse' ) );
				$tags  = $m[1] . ( preg_match( '#^\s*<code\b([^>]*+)>#i', $m[2], $inner ) ? ' ' . $inner[1] : '' );
				$text  = TextTwin_Converter::re( '#<br\s*/?>#i', "\n", $m[2] );
				$text  = str_replace( array( "\r\n", "\r" ), "\n", TextTwin_Converter::decode( TextTwin_Converter::strip( $text ) ) );
				$text  = trim( rtrim( $text, TextTwin_Converter::WS ), "\n" );
				if ( '' === trim( $text, TextTwin_Converter::WS ) ) {
					return "\n\n";
				}
				$language = preg_match( '/\blang(?:uage)?-([a-z0-9+#]{1,20})\b/i', $tags, $found ) ? strtolower( $found[1] ) : '';
				return "\n\n" . TextTwin_Converter::set_aside( $text, $language, $verse ) . "\n\n";
			},
			$html
		);
	}

	/** Stores one block and returns the mark that stands in for it. */
	public static function set_aside( $text, $language, $plain ) {
		self::$code[] = array( (string) $text, (string) $language, (bool) $plain );
		return "\x02" . ( count( self::$code ) - 1 ) . "\x02";
	}

	/** Puts the code blocks back, fenced as Markdown and lined up with the list item they belong to. */
	public static function restore_code( $text ) {
		if ( ! self::$code ) {
			return $text;
		}
		$code = self::$code;
		$text = self::re_cb(
			'/^( *)\x02(\d+)\x02$/m',
			function ( $m ) use ( $code ) {
				if ( ! isset( $code[ (int) $m[2] ] ) ) {
					return '';
				}
				list( $body, $language, $plain ) = $code[ (int) $m[2] ];
				if ( ! $plain ) {
					$fence = '```';
					while ( false !== strpos( $body, $fence ) ) {
						$fence .= '`';
					}
					$body = $fence . $language . "\n" . $body . "\n" . $fence;
				}
				return $m[1] . str_replace( "\n", "\n" . $m[1], $body );
			},
			$text
		);
		// A mark in the middle of a line, such as in a table cell, becomes one line of code.
		return self::re_cb(
			'/\x02(\d+)\x02/',
			function ( $m ) use ( $code ) {
				return isset( $code[ (int) $m[1] ] ) ? '`' . str_replace( '`', "'", TextTwin_Converter::squash( $code[ (int) $m[1] ][0] ) ) . '`' : '';
			},
			$text
		);
	}

	/**
	 * Questions in FAQ sections are often buttons that open the answer. Those keep their words;
	 * every other button (Subscribe, Copy, Add to cart) is left for remove_elements() to drop.
	 */
	public static function keep_toggles( $html ) {
		if ( false === stripos( $html, '<button' ) || preg_match_all( '#<button\b#i', $html ) - preg_match_all( '#</button\s*>#i', $html ) > 50 ) {
			return $html;
		}
		$words = function ( $inner ) {
			// The plus, minus and arrow signs next to the question.
			$inner = TextTwin_Converter::re( '#<(span|i)\b[^>]*\saria-hidden\s*=\s*["\']?true[^>]*+>[^<]*+</\1\s*>#i', '', $inner );
			$inner = TextTwin_Converter::remove_elements( $inner, array( 'svg' ) );
			return trim( $inner, TextTwin_Converter::WS );
		};
		$button = '#<button\b([^>]*+)>' . self::inner( 'button' ) . '</button\s*>#i';
		// Inside a heading the button is the heading.
		$html = self::re_cb(
			'#<h([1-6])\b[^>]*+>((?:[^<]++|<(?!/h\1\s*>))*+)</h\1\s*>#i',
			function ( $m ) use ( $button, $words ) {
				if ( false === stripos( $m[0], '<button' ) ) {
					return $m[0];
				}
				return TextTwin_Converter::re_cb(
					$button,
					function ( $b ) use ( $words ) {
						return $words( $b[2] );
					},
					$m[0]
				);
			},
			$html
		);
		// Elsewhere, a button that opens or closes a part of the page.
		return self::re_cb(
			$button,
			function ( $m ) use ( $words ) {
				if ( ! preg_match( '/\saria-(?:expanded|controls)\s*=/i', $m[1] ) || preg_match( '/\saria-haspopup\s*=|(?:^|[\s"\'_-])(?:nav|menu|search|cart|modal|popup|share|copy|close|dropdown|hamburger)(?:[\s"\'_-]|$)/i', $m[1] ) ) {
					return $m[0];
				}
				$text = TextTwin_Converter::squash( TextTwin_Converter::strip( $words( $m[2] ) ) );
				return ( '' === $text ) ? '' : '<p><strong>' . $text . '</strong></p>';
			},
			$html
		);
	}

	/** The description of an image worth keeping, or '' for icons, file names and repeats. */
	public static function image_text( $tag ) {
		$alt = self::squash( str_replace( array( '[', ']' ), array( '(', ')' ), self::strip( self::attr( $tag, 'alt' ) ) ) );
		if ( '' === $alt || mb_strlen( $alt ) < 3 || isset( self::$images[ $alt ] ) ) {
			return '';
		}
		if ( preg_match( '/\srole\s*=\s*["\']?(?:presentation|none)\b|\saria-hidden\s*=\s*["\']?true/i', $tag ) ) {
			return '';
		}
		$words = count( explode( ' ', $alt ) );
		// One English word ("Screenshot", "IMG_2041.jpg") says nothing; languages without spaces are kept.
		if ( 1 === $words && preg_match( '/^[\x20-\x7E]+$/', $alt ) ) {
			return '';
		}
		if ( $words <= 3 && preg_match( '/\b(?:icon|logo|arrow|bullet|check ?mark|spacer|divider|separator|avatar|placeholder|image|img|dsc|screenshot)\b/i', $alt ) ) {
			return '';
		}
		if ( preg_match( '/\.(?:png|jpe?g|gif|webp|svg|avif)$/i', $alt ) ) {
			return '';
		}
		self::$images[ $alt ] = true;
		return $alt;
	}

	/* ------------------------------------------------------------------
	 * Pieces of the conversion
	 * ---------------------------------------------------------------- */

	public static function bold( $html ) {
		$cb = function ( $m ) {
			$attrs = $m[2];
			$inner = $m[3];
			// Google Docs wraps whole pastes in <b style="font-weight:normal" id="docs-internal-guid-...">.
			if ( preg_match( '/font-weight\s*:\s*(?:normal|[1-5]00\b)|docs-internal-guid/i', $attrs ) ) {
				return $inner;
			}
			// Bold wrapped around whole paragraphs or blocks is not inline emphasis.
			if ( preg_match( '#<(?:p|div|h[1-6]|ul|ol|li|table|figure|blockquote|section)\b#i', $inner ) || false !== strpos( $inner, "\n\n" ) ) {
				return $inner;
			}
			if ( '' === trim( TextTwin_Converter::strip( $inner ), TextTwin_Converter::WS ) ) {
				return $inner;
			}
			if ( ! preg_match( '/^(\s*)(.*?)(\s*)$/s', $inner, $p ) ) {
				return $inner;
			}
			return $p[1] . '**' . $p[2] . '**' . $p[3];
		};
		$pattern = '#<(strong|b)\b([^>]*+)>' . '((?:[^<]++|<(?!/\1\s*>))*+)' . '</\1\s*>#i';
		// Twice, so bold inside a skipped wrapper is still converted.
		return self::re_cb( $pattern, $cb, self::re_cb( $pattern, $cb, $html ) );
	}

	public static function link_cb( $m ) {
		$text = self::squash( self::strip( $m[2] ) );
		$href = self::attr( $m[1], 'href' );
		if ( preg_match( '/^\[Image: ([^\]]*+)\]$/', $text, $image ) ) {
			// A picture that opens itself stays a picture; one that leads somewhere is a link with those words.
			if ( '' === $href || preg_match( '#\.(?:png|jpe?g|gif|webp|svg|avif)(?:\?|$)#i', $href ) ) {
				return ' ' . $text . ' ';
			}
			$text = $image[1];
		}
		if ( '' === $href || '#' === $href[0] || preg_match( '#^(?:javascript|data):#i', $href ) ) {
			return $text;
		}
		$href = self::abs_url( $href );
		if ( '' === $href ) {
			return $text;
		}
		if ( '' === $text ) {
			return '';
		}
		$href       = self::map_internal_url( $href );
		$plain_href = untrailingslashit( self::re( '#^(?:https?://|mailto:)#i', '', $href ) );
		$plain_text = untrailingslashit( self::re( '#^(?:https?://|mailto:)#i', '', self::decode( $text ) ) );
		if ( strtolower( $plain_text ) === strtolower( $plain_href ) ) {
			return self::esc( ( 0 === stripos( $href, 'mailto:' ) ) ? substr( $href, 7 ) : $href );
		}
		return self::md_link( $text, self::esc( $href ) );
	}

	public static function inline_text( $html ) {
		$html = self::re( '#<br\s*/?>#i', ' ', $html );
		$html = self::re( '#</?(?:p|div|li|ul|ol|h[1-6]|figure|blockquote|section)\b[^>]*+>#i', ' ', $html );
		$html = self::re_cb( '#<a\b([^>]*+)>' . self::inner( 'a' ) . '</a\s*>#i', array( __CLASS__, 'link_cb' ), $html );
		$html = self::bold( $html );
		return self::squash( self::strip( $html ) );
	}

	public static function table_cb( $m ) {
		if ( ! preg_match_all( '#<tr\b[^>]*+>' . self::inner( 'tr' ) . '</tr\s*>#i', $m[1], $rows ) ) {
			return "\n\n" . self::inline_text( $m[1] ) . "\n\n";
		}
		$raw   = array();
		$width = 0;
		foreach ( $rows[1] as $row ) {
			if ( ! preg_match_all( '#<t([hd])\b[^>]*+>((?:[^<]++|<(?!/t\1\s*>))*+)</t\1\s*>#i', $row, $cells ) ) {
				continue;
			}
			$raw[] = $cells[2];
			$width = max( $width, count( $cells[2] ) );
		}
		if ( ! $raw ) {
			return "\n\n";
		}
		// One-column tables are callout boxes (tips, notes, examples): keep them as normal text.
		if ( $width <= 1 ) {
			$parts = array();
			foreach ( $raw as $row ) {
				foreach ( $row as $cell ) {
					$parts[] = $cell;
				}
			}
			return "\n\n" . implode( "\n\n", $parts ) . "\n\n";
		}
		$out = array();
		foreach ( $raw as $i => $row ) {
			$line = array();
			foreach ( $row as $cell ) {
				$line[] = str_replace( '|', '\|', self::inline_text( $cell ) );
			}
			$line  = array_pad( $line, $width, '' );
			$out[] = '| ' . implode( ' | ', $line ) . ' |';
			if ( 0 === $i ) {
				$out[] = '|' . str_repeat( ' --- |', $width );
			}
		}
		return "\n\n" . implode( "\n", $out ) . "\n\n";
	}

	public static function list_cb( $m ) {
		$ordered = ( 'ol' === strtolower( $m[1] ) );
		$number  = 1;
		if ( $ordered ) {
			$start = self::attr( $m[2], 'start' );
			if ( is_numeric( $start ) ) {
				$number = (int) $start;
			}
		}
		$parts = preg_split( '#<li\b[^>]*+>#i', $m[3] );
		if ( ! is_array( $parts ) || count( $parts ) < 2 ) {
			return "\n\n" . $m[3] . "\n\n";
		}
		array_shift( $parts );
		$items = array();
		foreach ( $parts as $part ) {
			$part  = self::re( '#</li\s*>#i', '', $part );
			$part  = self::re( '#<br\s*/?>#i', "\n", $part );
			$part  = self::re( '#</?(?:p|div|figure|blockquote)\b[^>]*+>#i', "\n", $part );
			$lines = array();
			foreach ( explode( "\n", self::strip( $part ) ) as $line ) {
				$line = rtrim( $line, self::WS );
				if ( "\x01" !== substr( $line, 0, 1 ) ) {
					$line = trim( $line, self::WS );
				}
				if ( '' !== trim( $line, " \t\x01" ) ) {
					$lines[] = $line;
				}
			}
			if ( ! $lines ) {
				continue;
			}
			$marker = $ordered ? $number . '.' : '-';
			$text   = $marker . ' ' . array_shift( $lines );
			foreach ( $lines as $line ) {
				$text .= "\n\x01\x01\x01" . $line;
			}
			$items[] = $text;
			$number++;
		}
		return $items ? "\n\n" . implode( "\n", $items ) . "\n\n" : "\n\n";
	}

	/* ------------------------------------------------------------------
	 * Main conversion
	 * ---------------------------------------------------------------- */

	public static function to_text( $html ) {
		$html = self::utf8( $html );
		if ( '' === trim( $html, self::WS ) ) {
			return '';
		}
		$html         = str_replace( array( "\x01", "\x02" ), '', $html );
		self::$linked = array();
		self::$code   = array();
		self::$images = array();

		// Code and page furniture that is never content (removed first: it is usually the bulk of a huge page).
		$html = self::remove_comments( $html );
		$html = self::keep_code( $html );
		$html = self::keep_toggles( $html );
		$html = self::remove_elements( $html, array( 'script', 'style', 'noscript', 'template', 'form', 'button', 'select', 'textarea', 'svg', 'nav' ) );
		if ( strlen( $html ) > self::MAX_BYTES ) {
			$html = substr( $html, 0, self::MAX_BYTES );
		}
		// A "<" that cannot start a tag (as in "5<10") would make strip_tags() eat the rest of the text.
		$html = self::re( '/<(?![a-zA-Z\/!?])/', '&lt;', $html );
		$html     = self::re( '#<(?:link|meta|input)\b[^>]*+>#i', '', $html );
		$degraded = self::unclosed_tags( $html ) > 500;

		// Elementor video widgets keep the video address in data-settings.
		$html = self::re_cb(
			'#<[a-z][a-z0-9]*+\b[^>]*?\sdata-settings\s*=\s*(?:"([^"]*+)"|\'([^\']*+)\')[^>]*+>#i',
			function ( $m ) {
				$raw  = ( isset( $m[2] ) && '' !== $m[2] ) ? $m[2] : $m[1];
				$json = json_decode( TextTwin_Converter::decode( $raw ), true );
				if ( ! is_array( $json ) ) {
					return $m[0];
				}
				foreach ( array( 'youtube_url', 'vimeo_url', 'dailymotion_url', 'hosted_url', 'external_url' ) as $key ) {
					$value = isset( $json[ $key ] ) ? $json[ $key ] : '';
					if ( is_array( $value ) ) {
						$value = isset( $value['url'] ) ? $value['url'] : '';
					}
					if ( is_string( $value ) && '' !== trim( $value, TextTwin_Converter::WS ) ) {
						$video = TextTwin_Converter::video_url( $value );
						return $m[0] . "\n\nVideo: " . TextTwin_Converter::esc( $video[0] ) . "\n\n";
					}
				}
				return $m[0];
			},
			$html
		);

		// Embedded players become "Video:" lines.
		$iframe_cb = function ( $m ) {
			$tag = $m[0];
			if ( preg_match( '#^<iframe\b[^>]*+>#i', $tag, $open ) ) {
				$tag = $open[0];
			}
			$src = '';
			foreach ( array( 'data-src', 'data-lazy-src', 'src' ) as $attr ) {
				$candidate = TextTwin_Converter::attr( $tag, $attr );
				if ( '' !== $candidate && ! preg_match( '#^(?:about|data|javascript):#i', $candidate ) ) {
					$src = $candidate;
					break;
				}
			}
			if ( '' === $src ) {
				return '';
			}
			$video = TextTwin_Converter::video_url( $src );
			if ( '' === $video[0] ) {
				return '';
			}
			$title = TextTwin_Converter::attr( $tag, 'title' );
			$label = $video[1] ? 'Video' : 'Embedded content';
			$link  = ( '' !== $title ) ? TextTwin_Converter::md_link( $title, $video[0] ) : $video[0];
			return "\n\n" . $label . ': ' . TextTwin_Converter::esc( $link ) . "\n\n";
		};
		if ( ! $degraded ) {
			$html = self::re_cb( '#<iframe\b[^>]*+>' . self::inner( 'iframe' ) . '</iframe\s*>#i', $iframe_cb, $html );
		}
		$html = self::re_cb( '#<iframe\b[^>]*+>#i', $iframe_cb, $html );

		// Uploaded videos.
		$video_cb = function ( $m ) {
			$src = '';
			if ( preg_match( '#^<video\b[^>]*+>#i', $m[0], $open ) ) {
				$src = TextTwin_Converter::attr( $open[0], 'src' );
			}
			if ( '' === $src && preg_match( '#<source\b[^>]*+>#i', $m[0], $source ) ) {
				$src = TextTwin_Converter::attr( $source[0], 'src' );
			}
			if ( '' === $src ) {
				return '';
			}
			$video = TextTwin_Converter::video_url( $src );
			return ( '' === $video[0] ) ? '' : "\n\nVideo: " . TextTwin_Converter::esc( $video[0] ) . "\n\n";
		};
		if ( ! $degraded ) {
			$html = self::re_cb( '#<video\b[^>]*+>' . self::inner( 'video' ) . '</video\s*>#i', $video_cb, $html );
			$html = self::re( '#<audio\b[^>]*+>' . self::inner( 'audio' ) . '</audio\s*>#i', '', $html );
		}
		$html = self::re_cb( '#<video\b[^>]*+>#i', $video_cb, $html );

		// Trademark marks written as superscript letters, like Tool<sup>TM</sup>.
		$html = self::re( '#<sup\b[^>]*+>\s*(?:TM|&trade;|&\#8482;|&\#x2122;|™)\s*</sup>#i', '™', $html );
		$html = self::re( '#<sup\b[^>]*+>\s*(?:&reg;|&\#174;|®)\s*</sup>#i', '®', $html );

		// An image leaves its description, when it has a real one.
		$html = self::re_cb(
			'#<img\b[^>]*+>#i',
			function ( $m ) {
				$alt = TextTwin_Converter::image_text( $m[0] );
				return ( '' === $alt ) ? '' : ' [Image: ' . TextTwin_Converter::esc( $alt ) . '] ';
			},
			$html
		);
		$html = self::re( '#<(?:source|track|object|embed)\b[^>]*+>#i', '', $html );

		// Short code inside a sentence.
		if ( ! $degraded ) {
			$html = self::re_cb(
				'#<code\b[^>]*+>' . self::inner( 'code' ) . '</code\s*>#i',
				function ( $m ) {
					$text = trim( TextTwin_Converter::strip( $m[1] ), TextTwin_Converter::WS );
					if ( '' === $text || false !== strpos( $text, '`' ) || false !== strpos( $text, "\n" ) || preg_match( '#<(?:a|br)\b#i', $m[1] ) ) {
						return $m[1];
					}
					return '`' . $text . '`';
				},
				$html
			);
		}

		if ( $degraded ) {
			// Broken markup: keep the words and line breaks, skip the formatting.
			$html = self::re( '#<(?:li)\b[^>]*+>#i', "\n- ", $html );
			$html = self::re( '#</?(?:h[1-6]|tr|table|ol|ul)\b[^>]*+>#i', "\n\n", $html );
			$html = self::re( '#</?t[hd]\b[^>]*+>#i', ' ', $html );
		}

		// Headings.
		$html = $degraded ? $html : self::re_cb(
			'#<h([1-6])\b[^>]*+>((?:[^<]++|<(?!/h\1\s*>))*+)</h\1\s*>#i',
			function ( $m ) {
				$text = TextTwin_Converter::squash( TextTwin_Converter::strip( $m[2] ) );
				// An icon beside a heading is not part of it; a heading that is only a picture is its description.
				$bare = TextTwin_Converter::squash( TextTwin_Converter::re( '/\[Image: [^\]]*+\]/', '', $text ) );
				$text = ( '' !== $bare ) ? $bare : TextTwin_Converter::re( '/\[Image: ([^\]]*+)\]/', '$1', $text );
				$text = trim( str_replace( '**', '', $text ), TextTwin_Converter::WS );
				if ( '' === $text ) {
					return "\n\n";
				}
				$level = max( 2, min( 6, (int) $m[1] ) );
				return "\n\n" . str_repeat( '#', $level ) . ' ' . $text . "\n\n";
			},
			$html
		);

		// Tables, links and bold text.
		if ( ! $degraded ) {
			$html = self::re_cb( '#<table\b[^>]*+>' . self::inner( 'table' ) . '</table\s*>#i', array( __CLASS__, 'table_cb' ), $html );
			$html = self::re_cb( '#<a\b([^>]*+)>' . self::inner( 'a' ) . '</a\s*>#i', array( __CLASS__, 'link_cb' ), $html );
			$html = self::bold( $html );
		}

		// Lists, innermost first so nested lists stay indented.
		for ( $pass = 0; ! $degraded && $pass < 8; $pass++ ) {
			$before = $html;
			$html   = self::re_cb( '#<(ol|ul)\b([^>]*+)>((?:[^<]++|<(?!/?(?:ol|ul)\b))*+)</\1\s*>#i', array( __CLASS__, 'list_cb' ), $html );
			if ( $html === $before ) {
				break;
			}
		}

		// Line breaks and block edges.
		$html = self::re( '#<br\s*/?>#i', "\n", $html );
		$html = self::re( '#<hr\b[^>]*+>#i', "\n\n---\n\n", $html );
		$html = self::re( '#</?(?:p|div|section|article|aside|header|footer|main|blockquote|figure|figcaption|details|summary|dl|dt|dd|pre|address|center)\b[^>]*+>#i', "\n\n", $html );

		$text = self::decode( self::strip( $html ) );
		$text = str_replace( array( "\r\n", "\r", "\xC2\xA0" ), array( "\n", "\n", ' ' ), $text );
		$text = self::re( '/[\x{200B}\x{200C}\x{200D}\x{2060}\x{FEFF}]/u', '', $text );

		$lines = array();
		foreach ( explode( "\n", $text ) as $line ) {
			if ( "\x01" === substr( $line, 0, 1 ) ) {
				$indent = strspn( $line, "\x01" );
				$line   = str_repeat( "\x01", $indent ) . self::squash( substr( $line, $indent ) );
			} else {
				$line = self::squash( $line );
			}
			if ( preg_match( '#^https?://\S+$#i', $line ) ) {
				$video = self::video_url( $line );
				if ( $video[1] ) {
					$line = 'Video: ' . $video[0];
				}
			}
			$lines[] = $line;
		}
		$text = implode( "\n", $lines );
		$text = str_replace( '****', '', $text );
		$text = self::re( '/\*\*([ \t]+)\*\*/', '$1', $text );
		$text = self::re( "/\n{3,}/", "\n\n", $text );
		$text = self::re( '/^(\x01*(?:-|\d+\.) [^\n]*+)\n\n(?=\x01*(?:-|\d+\.) )/m', "$1\n", $text );
		// A caption that only repeats the description of its image.
		$text = self::re( '/^\[Image: ([^\]\n]++)\]\n\n(?=\1$)/m', '', $text );
		$text = str_replace( "\x01", ' ', $text );
		return self::restore_code( trim( $text, self::WS ) );
	}
}
