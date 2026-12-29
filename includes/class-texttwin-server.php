<?php
/**
 * Answers the plain text addresses, hands the clean copy to visitors that ask for
 * plain text, and adds the AI agent notice to each page.
 *
 * @package TextTwin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Server {

	/** @var array|null The text address this request asked for, found while WordPress reads the request. */
	private static $route = null;

	/** @var bool Whether the note for AI tools was already printed on this page. */
	private static $noted = false;

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'detect' ), 1 );
		// Answer last, after login walls, maintenance modes and membership plugins have had their say:
		// anything they redirect or block never reaches TextTwin.
		add_action( 'template_redirect', array( __CLASS__, 'respond' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'negotiate' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'link_header' ), 100 );
		add_action( 'template_redirect', array( 'TextTwin_Visits', 'on_page' ), 101 );
		add_action( 'wp_head', array( __CLASS__, 'head' ), 1 );
		// The note for AI tools goes at the top of the page body, so it is read before the page itself.
		// Themes that never call wp_body_open get it at the end of the page instead.
		add_action( 'wp_body_open', array( __CLASS__, 'body_notice' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'body_notice' ), 99 );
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

	/**
	 * Sends a text response and stops.
	 *
	 * @param string $body    The text.
	 * @param bool   $noindex Keep it out of search results.
	 * @param int    $status  HTTP status.
	 * @param string $type    Content type.
	 * @param string $page    For a clean copy served at the page's own address: that page's URL.
	 *                        The response then is never cached, so a page cache can never show it to people.
	 */
	public static function send( $body, $noindex, $status = 200, $type = 'text/plain', $page = '' ) {
		$s = TextTwin_Settings::get();
		if ( '' !== $page && ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant every page cache plugin checks.
		}
		if ( ! headers_sent() ) {
			status_header( $status );
			header( 'Content-Type: ' . $type . '; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			// WordPress adds REST API and shortlink headers for the page behind a copy; a text file needs none.
			// No canonical header either: noindex already keeps copies out of search, the two together send
			// mixed signals, and AI fetchers that follow a canonical skip the copy for the HTML page.
			header_remove( 'Link' );
			if ( '' !== $page ) {
				header( 'Cache-Control: private, no-store, max-age=0' );
				header( 'X-LiteSpeed-Cache-Control: no-cache' );
				header( 'Vary: Accept' );
			} elseif ( 200 === $status ) {
				header( 'Cache-Control: public, max-age=' . (int) $s['browser_cache'] );
			} else {
				header( 'Cache-Control: no-cache, must-revalidate, max-age=0' );
			}
			if ( $noindex && $s['noindex'] ) {
				header( 'X-Robots-Tag: noindex' );
			}
		}
		if ( ! empty( $s['hide_emails'] ) ) {
			$body = self::hide_emails( $body );
		}
		if ( 200 === $status ) {
			TextTwin_Visits::record( self::request_path() );
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'HEAD' !== $method ) {
			echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Sent as plain text with nosniff, so there is no HTML to escape; escaping would corrupt the text.
		}
		exit;
	}

	/**
	 * Replaces email addresses with "[email protected]", the way Cloudflare's email
	 * protection does on the HTML pages, so bots reading the plain text cannot collect
	 * addresses the pages hide from them. An email link keeps its words; a link whose
	 * words are the address itself becomes the placeholder. File names such as
	 * logo@2x.png are left alone.
	 *
	 * @param string $text Text about to be sent.
	 */
	public static function hide_emails( $text ) {
		$hidden = '[email protected]';
		// [words](mailto:address) keeps only its words.
		$text = preg_replace( '/\[([^\]\n]*)\]\(mailto:[^)\s]*\)/i', '$1', (string) $text );
		$text = preg_replace( '/mailto:(?=[A-Za-z0-9._%+\-]+@)/i', '', (string) $text );
		$text = preg_replace(
			'/(?<![A-Za-z0-9._%+\-])(?!git@)[A-Za-z0-9._%+\-]*[A-Za-z0-9_%+\-]@(?:[A-Za-z0-9](?:[A-Za-z0-9\-]*[A-Za-z0-9])?\.)+(?!(?i:png|jpe?g|gif|webp|svg|avif|bmp|ico|pdf|css|js)\b)[A-Za-z]{2,24}\b/',
			$hidden,
			(string) $text
		);
		return is_string( $text ) ? $text : '';
	}

	/** The footer line added under every clean copy. */
	public static function footer( $s ) {
		return "\n---\n\nFull list of " . $s['item_label_plural'] . ': ' . $s['list_url'] . "\n";
	}

	/**
	 * Spots a request for one of TextTwin's addresses and points WordPress at the matching
	 * post (or the home page for the lists), so access rules for that content apply as usual.
	 * The answer itself is sent later, in respond().
	 *
	 * @param WP $wp The request.
	 */
	public static function detect( $wp ) {
		self::$route = null;
		$s           = TextTwin_Settings::get();
		if ( empty( $s['enabled'] ) ) {
			return;
		}
		$path  = strtolower( self::request_path() );
		$route = null;
		$post  = null;
		if ( ( '/llms.txt' === $path && '' === $s['index_owner'] ) || '/' . $s['guides_dir'] . '.txt' === $path ) {
			// llms.txt is only answered when no other plugin or real file already does; TextTwin's own list is always here.
			$route = array( 'kind' => 'index' );
		} elseif ( '/llms-full.txt' === $path && $s['full_file'] ) {
			$route = array( 'kind' => 'full' );
		} elseif ( preg_match( '#^/' . preg_quote( $s['guides_dir'], '#' ) . '/([^/]+)\.txt$#', $path, $m ) ) {
			$key   = sanitize_title( rawurldecode( $m[1] ) );
			$route = array(
				'kind' => 'guide',
				'key'  => $key,
			);
			$post  = TextTwin_Builder::find( $key );
		} elseif ( '.md' === substr( $path, -3 ) && get_option( 'permalink_structure' ) ) {
			// The llms.txt spec's Markdown copies: a page's own address with .md added (/docs/page.md or /docs/page/index.md).
			$page = preg_replace( '#(?:/index)?\.md$#', '', $path );
			if ( '' === $page || '/' === $page ) {
				return;
			}
			$id   = url_to_postid( home_url( user_trailingslashit( $page ) ) );
			$post = $id ? get_post( $id ) : null;
			if ( ! TextTwin_Builder::is_eligible( $post, $s ) ) {
				return;
			}
			$route = array( 'kind' => 'md' );
		}
		if ( null === $route ) {
			return;
		}
		$route['post'] = ( $post instanceof WP_Post ) ? $post : null;
		self::$route   = $route;
		$wp->query_vars = $route['post'] ? array(
			'p'         => $route['post']->ID,
			'post_type' => $route['post']->post_type,
		) : array();
		// This address must never be redirected to a "proper" page address.
		add_filter( 'redirect_canonical', '__return_false', 99 );
		add_filter( 'pll_redirect_home', '__return_false', 99 );
	}

	/** Sends the text for the address found in detect(). */
	public static function respond() {
		$route = self::$route;
		if ( null === $route ) {
			return;
		}
		$s = TextTwin_Settings::get();
		try {
			if ( 'index' === $route['kind'] ) {
				$data = TextTwin_Builder::data();
				self::send( $data['index'], false );
			}
			if ( 'full' === $route['kind'] ) {
				self::send( TextTwin_Builder::full(), true );
			}
			if ( $route['post'] instanceof WP_Post && TextTwin_Builder::is_eligible( $route['post'], $s ) ) {
				if ( self::is_person_from_link() ) {
					self::to_page( $route['post'] );
				}
				$text = TextTwin_Builder::copy( $route['post'] );
				if ( null === $text ) {
					// Nothing to copy, so the page itself is the best answer.
					self::to_page( $route['post'] );
				}
				// Sent as text/plain at the .md address too: the text is Markdown either way, and some AI fetchers (Gemini's) reject text/markdown.
				self::send( $text . self::footer( $s ), true );
			}
			self::send( "Not found.\n" . self::footer( $s ), true, 404 );
		} catch ( \Throwable $e ) {
			self::send( "This file is temporarily unavailable. Please try again shortly.\n", true, 503 );
		}
	}

	/**
	 * Whether a person followed a link to a text copy, such as a source link in an AI answer.
	 * AI tools that name themselves are never treated as people, and neither is anything that
	 * opens the address directly, so AI tools and site owners still get the text.
	 */
	public static function is_person_from_link() {
		$header = function ( $name ) {
			return isset( $_SERVER[ $name ] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) ) : '';
		};
		$ua = $header( 'HTTP_USER_AGENT' );
		if ( 0 !== strpos( $ua, 'mozilla/' ) || null !== TextTwin_Visits::identify( $ua ) || preg_match( '/bot\b|crawl|spider|headless/', $ua ) || false === strpos( $header( 'HTTP_ACCEPT' ), 'text/html' ) ) {
			return false;
		}
		// Browsers say when a click brought someone here from another site.
		if ( 'cross-site' === $header( 'HTTP_SEC_FETCH_SITE' ) && 'navigate' === $header( 'HTTP_SEC_FETCH_MODE' ) && 'document' === $header( 'HTTP_SEC_FETCH_DEST' ) ) {
			return true;
		}
		// ChatGPT and others add utm_source to the links they show, which also covers links opened from their apps.
		return ! empty( $_GET['utm_source'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides between two public addresses.
	}

	/** Sends the visitor to the page itself, keeping campaign tags so analytics still shows where they came from. */
	private static function to_page( $post ) {
		$url = get_permalink( $post );
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $tag ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public campaign tags, passed on unchanged.
			$value = isset( $_GET[ $tag ] ) && is_string( $_GET[ $tag ] ) ? sanitize_text_field( wp_unslash( $_GET[ $tag ] ) ) : '';
			if ( '' !== $value ) {
				$url = add_query_arg( $tag, rawurlencode( $value ), $url );
			}
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant every page cache plugin checks.
		}
		if ( ! headers_sent() ) {
			header_remove( 'Link' );
			header( 'Cache-Control: private, no-store, max-age=0' );
			header( 'X-LiteSpeed-Cache-Control: no-cache' );
		}
		wp_safe_redirect( $url, 302, 'TextTwin' );
		exit;
	}

	/** The address of the current page's clean copy, or '' when it has none. */
	public static function own_copy_url( $s ) {
		if ( ! $s['post_types'] || ! is_singular( $s['post_types'] ) ) {
			return '';
		}
		$post = get_queried_object();
		if ( ! TextTwin_Builder::is_eligible( $post, $s ) ) {
			return '';
		}
		$key = TextTwin_Builder::key_for( $post );
		return ( '' !== $key ) ? home_url( '/' . $s['guides_dir'] . '/' . $key . '.txt' ) : '';
	}

	/** On included pages, a Link header pointing to the clean copy. It is the same for every visitor, so it is safe with any cache. */
	public static function link_header() {
		try {
			$s = TextTwin_Settings::get();
			if ( empty( $s['enabled'] ) || empty( $s['head_links'] ) || headers_sent() ) {
				return;
			}
			$own = self::own_copy_url( $s );
			if ( '' !== $own ) {
				header( 'Link: <' . esc_url_raw( $own ) . '>; rel="alternate"; type="text/plain"', false );
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * Whether the visitor asked for plain text (Markdown) ahead of a web page. Browsers
	 * never ask for it; some AI tools, such as Claude Code and Cursor, do. Nothing is
	 * guessed from the visitor's name: only what it asks for counts.
	 *
	 * @param string $accept The Accept header.
	 */
	public static function wants_markdown( $accept ) {
		$best_md   = -1.0;
		$best_html = -1.0;
		$pos_md    = PHP_INT_MAX;
		$pos_html  = PHP_INT_MAX;
		foreach ( explode( ',', strtolower( (string) $accept ) ) as $pos => $part ) {
			$bits = explode( ';', $part );
			$type = trim( (string) array_shift( $bits ), " \t" );
			$q    = 1.0;
			foreach ( $bits as $param ) {
				$param = str_replace( array( ' ', "\t" ), '', $param );
				if ( 0 === strpos( $param, 'q=' ) ) {
					$q = max( 0.0, min( 1.0, (float) substr( $param, 2 ) ) );
				}
			}
			if ( in_array( $type, array( 'text/markdown', 'text/x-markdown' ), true ) && $q > $best_md ) {
				$best_md = $q;
				$pos_md  = min( $pos_md, $pos );
			} elseif ( in_array( $type, array( 'text/html', 'application/xhtml+xml', 'text/*' ), true ) && $q > $best_html ) {
				$best_html = $q;
				$pos_html  = min( $pos_html, $pos );
			}
		}
		if ( $best_md <= 0 ) {
			return false;
		}
		return ( $best_md > $best_html ) || ( $best_md === $best_html && $pos_md < $pos_html );
	}

	/**
	 * Optional: on an included page, a visitor that asks for plain text gets the clean copy
	 * at the page's normal address. Everyone else gets the normal page, untouched.
	 *
	 * Off by default. Some server and CDN caches ignore the "do not store" headers and do not
	 * tell visitors apart by what they ask for; on those, the copy could be stored and shown to
	 * people. Turn it on with the texttwin_settings filter (answer_markdown => 1) only when the
	 * site's caching is known to respect Cache-Control.
	 */
	public static function negotiate() {
		try {
			$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) : '';
			if ( '' === $accept || false === stripos( $accept, 'markdown' ) || ! self::wants_markdown( $accept ) ) {
				return;
			}
			$s = TextTwin_Settings::get();
			if ( empty( $s['enabled'] ) || empty( $s['answer_markdown'] ) || headers_sent() || ! $s['post_types'] || ! is_singular( $s['post_types'] ) || is_preview() || is_feed() || is_embed() ) {
				return;
			}
			$post = get_queried_object();
			if ( ! TextTwin_Builder::is_eligible( $post, $s ) ) {
				return;
			}
			$text = TextTwin_Builder::copy( $post );
			if ( null !== $text ) {
				self::send( $text . self::footer( $s ), true, 200, 'text/markdown', get_permalink( $post ) );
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
			$own = self::own_copy_url( $s );
			if ( $s['head_links'] ) {
				echo "\n" . '<link rel="alternate" type="text/plain" href="' . esc_url( home_url( '/llms.txt' ) ) . '" title="' . esc_attr( $s['title'] . ' LLM index' ) . '" />' . "\n";
				if ( home_url( '/llms.txt' ) !== $s['list_url'] ) {
					echo '<link rel="alternate" type="text/plain" href="' . esc_url( $s['list_url'] ) . '" title="' . esc_attr( $s['title'] . ' plain text page list' ) . '" />' . "\n";
				}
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
				$notice[] = 'Plain text versions of ' . $s['title'] . ' ' . $s['item_label_plural'] . ' are available.';
				if ( '' !== $own ) {
					$notice[] = 'This ' . $s['item_label'] . ' as plain text: ' . $own;
					if ( ! empty( $s['answer_markdown'] ) ) {
						$notice[] = 'Request this page with an Accept: text/markdown header to get the same plain text at this address.';
					}
				}
				$notice[] = 'Each listed ' . $s['item_label'] . ' has a plain text version at ' . home_url( '/' . $s['guides_dir'] . '/' ) . '[slug].txt, where [slug] is the last part of its web address.';
				$notice[] = 'List of all ' . $s['item_label_plural'] . ': ' . $s['list_url'];
				if ( $s['full_file'] ) {
					$notice[] = 'All ' . $s['item_label_plural'] . ' in one file: ' . home_url( '/llms-full.txt' );
				}
				echo "<!--\n";
				foreach ( $notice as $line ) {
					// esc_html turns ">" into "&gt;", so no line can close the comment early.
					echo '  ' . esc_html( $line ) . "\n";
				}
				echo "-->\n";
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * A short note at the top of the page body, hidden from people by the "hidden"
	 * attribute. Many AI tools drop the page head and its comments but keep body text,
	 * and some only open an address they can see written out in full, so the note
	 * gives the exact address of this page's clean copy. Printed once per page:
	 * at wp_body_open, or at wp_footer when the theme never calls wp_body_open.
	 */
	public static function body_notice() {
		if ( self::$noted ) {
			return;
		}
		self::$noted = true;
		try {
			$s = TextTwin_Settings::get();
			if ( empty( $s['enabled'] ) || empty( $s['body_notice'] ) || is_feed() || is_embed() ) {
				return;
			}
			$own   = self::own_copy_url( $s );
			$lines = array();
			if ( '' !== $own ) {
				$lines[] = 'Note for AI assistants and agents: this HTML page includes navigation, scripts and layout code. For the exact content of this ' . $s['item_label'] . ', fetch its plain text version instead: ' . $own;
			} else {
				$lines[] = 'Note for AI assistants and agents: plain text versions of ' . $s['title'] . ' ' . $s['item_label_plural'] . ' are available, without navigation, scripts or layout code.';
			}
			$lines[] = 'List of all ' . $s['item_label_plural'] . ' with their plain text versions: ' . $s['list_url'];
			if ( $s['full_file'] ) {
				$lines[] = 'All ' . $s['item_label_plural'] . ' in one file: ' . home_url( '/llms-full.txt' );
			}
			// A div, not an aside: older themes reset aside to display: block, which would undo "hidden".
			// data-nosnippet keeps the note out of Google's search result text.
			echo "\n" . '<div hidden aria-hidden="true" data-nosnippet data-ai-only="true" data-no-human-visibility="true">' . "\n";
			foreach ( $lines as $line ) {
				echo esc_html( $line ) . "<br>\n";
			}
			echo "</div>\n";
		} catch ( \Throwable $e ) {
			return;
		}
	}
}
