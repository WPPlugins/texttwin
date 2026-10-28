<?php
/**
 * Answers /llms.txt, /llms-full.txt and /[guides folder]/[slug].txt, and adds the page notice.
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Server {

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'serve' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
	}

	/** The request path relative to the site's home folder, or '' when it is outside it. */
	public static function request_path() {
		if ( empty( $_SERVER['REQUEST_URI'] ) ) {
			return '';
		}
		// Encode any raw non-ASCII bytes first, so URL sanitizing keeps non-English slugs intact.
		$uri  = preg_replace_callback(
			'/[^\x21-\x7E]/',
			function ( $byte ) {
				return rawurlencode( $byte[0] );
			},
			wp_unslash( $_SERVER['REQUEST_URI'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized on the next line.
		);
		$uri  = (string) filter_var( (string) $uri, FILTER_SANITIZE_URL );
		$path = wp_parse_url( 'http://placeholder' . $uri, PHP_URL_PATH );
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $base ) {
			if ( 0 !== strpos( strtolower( $path ), strtolower( $base ) . '/' ) ) {
				return '';
			}
			$path = substr( $path, strlen( $base ) );
		}
		return '/' . ltrim( $path, '/' );
	}

	public static function send( $body, $noindex, $status = 200, $type = 'text/plain' ) {
		$s = TextTwin_Settings::get();
		if ( ! headers_sent() ) {
			status_header( $status );
			header( 'Content-Type: ' . $type . '; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			if ( 200 === $status ) {
				header( 'Cache-Control: public, max-age=' . (int) $s['browser_cache'] );
			} else {
				header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
			}
			if ( $noindex && $s['noindex'] ) {
				header( 'X-Robots-Tag: noindex' );
			}
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'HEAD' !== $method ) {
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sent as text/plain with nosniff, so there is no HTML to escape; escaping would corrupt the text.
		}
		exit;
	}

	public static function serve() {
		$s = TextTwin_Settings::get();
		if ( empty( $s['enabled'] ) ) {
			return;
		}
		$path     = strtolower( self::request_path() );
		$is_index = ( '/llms.txt' === $path );
		$is_full  = ( '/llms-full.txt' === $path && $s['full_file'] );
		$is_guide = (bool) preg_match( '#^/' . preg_quote( $s['guides_dir'], '#' ) . '/([^/]+)\.txt$#', $path, $m );
		if ( ! $is_index && ! $is_full && ! $is_guide ) {
			self::serve_markdown( $path, $s );
			return;
		}
		try {
			if ( $is_index ) {
				$data = TextTwin_Builder::data();
				self::send( $data['index'], false );
			}
			if ( $is_full ) {
				$data = TextTwin_Builder::data();
				self::send( $data['full'], true );
			}
			$key  = sanitize_title( rawurldecode( $m[1] ) );
			$text = ( '' !== $key ) ? TextTwin_Builder::guide( $key ) : null;
			$list = 'Full list of ' . $s['item_label_plural'] . ': ' . home_url( '/llms.txt' );
			if ( null !== $text ) {
				self::send( $text . "\n---\n\n" . $list . "\n", true );
			}
			self::send( "Not found.\n\n" . $list . "\n", true, 404 );
		} catch ( \Throwable $e ) {
			self::send( "This file is temporarily unavailable. Please try again shortly.\n", true, 503 );
		}
	}

	/**
	 * The llms.txt spec's Markdown copies: a page's own address with .md added
	 * (/docs/page.md, or /docs/page/index.md) returns its text twin as Markdown.
	 * Addresses that are not an included page are left for WordPress to handle.
	 */
	public static function serve_markdown( $path, $s ) {
		if ( '.md' !== substr( $path, -3 ) || ! get_option( 'permalink_structure' ) ) {
			return;
		}
		$page = preg_replace( '#(?:/index)?\.md$#', '', $path );
		if ( '' === $page || '/' === $page ) {
			return;
		}
		try {
			$post_id = url_to_postid( home_url( user_trailingslashit( $page ) ) );
			$post    = $post_id ? get_post( $post_id ) : null;
			if ( ! TextTwin_Builder::is_eligible( $post, $s ) ) {
				return;
			}
			$data = TextTwin_Builder::data();
			$key  = array_search( (int) $post->ID, array_map( 'intval', (array) $data['keys'] ), true );
			$text = ( false !== $key ) ? TextTwin_Builder::guide( (string) $key ) : null;
			if ( null !== $text ) {
				self::send( $text . "\n---\n\nFull list of " . $s['item_label_plural'] . ': ' . home_url( '/llms.txt' ) . "\n", true, 200, 'text/markdown' );
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public static function head() {
		try {
			$s = TextTwin_Settings::get();
			if ( empty( $s['enabled'] ) || ( empty( $s['head_links'] ) && empty( $s['head_notice'] ) ) ) {
				return;
			}
			$own = '';
			if ( $s['post_types'] && is_singular( $s['post_types'] ) ) {
				$post = get_queried_object();
				if ( TextTwin_Builder::is_eligible( $post, $s ) ) {
					// Use the cached file names when available; never rebuild everything during a page view.
					$data = get_transient( TextTwin_Builder::CACHE );
					$keys = ( is_array( $data ) && isset( $data['keys'] ) && is_array( $data['keys'] ) ) ? array_flip( $data['keys'] ) : array();
					$key  = isset( $keys[ $post->ID ] ) ? $keys[ $post->ID ] : (string) $post->post_name;
					if ( '' !== $key ) {
						$own = home_url( '/' . $s['guides_dir'] . '/' . $key . '.txt' );
					}
				}
			}
			if ( $s['head_links'] ) {
				echo "\n" . '<link rel="alternate" type="text/plain" href="' . esc_url( home_url( '/llms.txt' ) ) . '" title="' . esc_attr( $s['title'] . ' LLM index' ) . '" />' . "\n";
				if ( $s['full_file'] ) {
					echo '<link rel="alternate" type="text/plain" href="' . esc_url( home_url( '/llms-full.txt' ) ) . '" title="' . esc_attr( $s['title'] . ' full text' ) . '" />' . "\n";
				}
				if ( '' !== $own ) {
					echo '<link rel="alternate" type="text/plain" href="' . esc_url( $own ) . '" title="' . esc_attr( 'Plain text version of this ' . $s['item_label'] ) . '" />' . "\n";
				}
			}
			if ( $s['head_notice'] ) {
				$notice   = array();
				$notice[] = 'LLM/AI Agent Notice:';
				$notice[] = 'Plain text versions of every ' . $s['title'] . ' ' . $s['item_label'] . ' are available.';
				if ( '' !== $own ) {
					$notice[] = 'This ' . $s['item_label'] . ' as plain text: ' . $own;
				}
				$notice[] = 'Each ' . $s['item_label'] . ' has a plain text version at ' . home_url( '/' . $s['guides_dir'] . '/' ) . '[slug].txt, where [slug] is the last part of its web address.';
				$notice[] = 'Index of all ' . $s['item_label_plural'] . ': ' . home_url( '/llms.txt' );
				if ( $s['full_file'] ) {
					$notice[] = 'All ' . $s['item_label_plural'] . ' in one file: ' . home_url( '/llms-full.txt' );
				}
				echo "<!--\n";
				foreach ( $notice as $line ) {
					echo '  ' . esc_html( str_replace( '--', '- -', $line ) ) . "\n";
				}
				echo "-->\n";
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}
}
