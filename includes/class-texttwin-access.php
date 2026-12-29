<?php
/**
 * The AI access check: opens this site's own addresses under each AI tool's name, the way the
 * tool would, and reports which ones get in. Runs only when the owner clicks the button, and
 * only ever contacts this site.
 *
 * @package TextTwin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Access {

	/** Option holding the last result. Never autoloaded. */
	const OPTION = 'texttwin_access';

	const ACTION = 'texttwin_check';

	/** A normal browser, to compare the AI tools with. */
	const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0.0.0 Safari/537.36';

	public static function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( 'admin_post_texttwin_let_in', array( __CLASS__, 'let_in' ) );
	}

	/**
	 * The AI tools that are tested by opening the site.
	 * key => array( label, array( crawler name => array( job, user agent ) ) ). Jobs: "chat" opens pages
	 * while someone asks a question, "search" finds pages to answer with, "train" collects training data.
	 */
	public static function tools() {
		$ua = function ( $name, $about ) {
			return 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ' . $name . '; +' . $about . ')';
		};
		return array(
			'chatgpt'    => array(
				'ChatGPT',
				array(
					'ChatGPT-User'  => array( 'chat', $ua( 'ChatGPT-User/1.0', 'https://openai.com/bot' ) ),
					'OAI-SearchBot' => array( 'search', $ua( 'OAI-SearchBot/1.0', 'https://openai.com/searchbot' ) ),
					'GPTBot'        => array( 'train', $ua( 'GPTBot/1.2', 'https://openai.com/gptbot' ) ),
				),
			),
			'claude'     => array(
				'Claude',
				array(
					'Claude-User'      => array( 'chat', $ua( 'Claude-User/1.0', 'Claude-User@anthropic.com' ) ),
					'Claude-SearchBot' => array( 'search', $ua( 'Claude-SearchBot/1.0', 'Claude-SearchBot@anthropic.com' ) ),
					'ClaudeBot'        => array( 'train', $ua( 'ClaudeBot/1.0', 'claudebot@anthropic.com' ) ),
				),
			),
			'perplexity' => array(
				'Perplexity',
				array(
					'Perplexity-User' => array( 'chat', $ua( 'Perplexity-User/1.0', 'https://perplexity.ai/perplexity-user' ) ),
					'PerplexityBot'   => array( 'search', $ua( 'PerplexityBot/1.0', 'https://perplexity.ai/perplexitybot' ) ),
				),
			),
		);
	}

	/**
	 * Services whose crawlers firewalls recognize by network address. Opening the site under their
	 * name from here would be refused as a fake even when the real one is welcome, so only
	 * robots.txt is checked for them. Label => crawler names.
	 */
	public static function robots_only() {
		return array(
			__( 'Google Search and AI Overviews', 'texttwin' ) => array( 'Googlebot' ),
			__( 'Gemini', 'texttwin' )            => array( 'Google-Extended' ),
			__( 'Microsoft Copilot', 'texttwin' ) => array( 'Bingbot' ),
			__( 'Mistral Le Chat', 'texttwin' )   => array( 'MistralAI-User' ),
			__( 'DuckDuckGo AI', 'texttwin' )     => array( 'DuckAssistBot' ),
			__( 'Meta AI', 'texttwin' )           => array( 'meta-externalagent' ),
		);
	}

	/**
	 * Crawlers that only collect training data. Keeping them out does not keep a site out of AI answers.
	 * Google-Extended is not one of them: it also decides whether Gemini may use a site in its answers.
	 */
	public static function training_only() {
		$names = array();
		foreach ( self::tools() as $tool ) {
			foreach ( $tool[1] as $name => $crawler ) {
				if ( 'train' === $crawler[0] ) {
					$names[] = $name;
				}
			}
		}
		return $names;
	}

	/* ------------------------------------------------------------------
	 * Running the check
	 * ---------------------------------------------------------------- */

	/** One step of the check, asked for by the button: "start", then one per AI tool. */
	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) || ! check_ajax_referer( self::ACTION, 'nonce', false ) ) {
			wp_send_json_error( null, 403 );
		}
		$step  = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$tools = self::tools();
		if ( 'start' === $step ) {
			$result = self::start();
			update_option( self::OPTION, $result, false );
			wp_send_json_success( array( 'go' => ! $result['stop'] ) );
		}
		$result = self::last();
		if ( ! isset( $tools[ $step ] ) || ! $result ) {
			wp_send_json_error( null, 400 );
		}
		$result['tools'][ $step ] = self::test_tool( $step, $result );
		$result['time']           = time();
		update_option( self::OPTION, $result, false );
		wp_send_json_success( array( 'go' => true ) );
	}

	/** The "Let them in" and "Undo" buttons for the robots.txt that WordPress makes. */
	public static function let_in() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'texttwin' ), 403 );
		}
		check_admin_referer( 'texttwin_let_in' );
		$known = array();
		foreach ( self::tools() as $tool ) {
			$known = array_merge( $known, array_keys( $tool[1] ) );
		}
		foreach ( self::robots_only() as $list ) {
			$known = array_merge( $known, $list );
		}
		$names = isset( $_POST['names'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['names'] ) ) : array();
		$names = array_values( array_intersect( $known, $names ) );
		if ( isset( $_POST['undo'] ) ) {
			delete_option( TextTwin_Conflicts::LET_IN );
		} elseif ( $names ) {
			update_option( TextTwin_Conflicts::LET_IN, array_values( array_unique( array_merge( TextTwin_Conflicts::let_in_names(), $names ) ) ), false );
		}
		wp_safe_redirect( TextTwin_Admin::page_url( array( 'tab' => 'access', 'texttwin_run' => 1 ) ) );
		exit;
	}

	/** The last result, or an empty array. */
	public static function last() {
		$result = get_option( self::OPTION, array() );
		return ( is_array( $result ) && isset( $result['time'], $result['page'], $result['copy'], $result['tools'] ) ) ? $result : array();
	}

	/** Opens a page, its text copy and robots.txt as a normal browser, to know what "working" looks like. */
	private static function start() {
		$page = home_url( '/' );
		$copy = '';
		$s    = TextTwin_Settings::get();
		if ( $s['enabled'] ) {
			$copy = $s['list_url'];
			$data = TextTwin_Builder::data();
			$id   = $data['order'] ? (int) $data['order'][0] : 0;
			$key  = $id ? array_search( $id, array_map( 'intval', $data['keys'] ), true ) : false;
			if ( false !== $key ) {
				$page = get_permalink( $id );
				$copy = home_url( '/' . $s['guides_dir'] . '/' . $key . '.txt' );
			}
		}
		$result = array(
			'time'      => time(),
			'page'      => array( 'url' => $page ) + self::open( $page, self::BROWSER ),
			'copy'      => array( 'url' => $copy ) + ( '' !== $copy ? self::open( $copy, self::BROWSER ) : array( 'code' => 0 ) ),
			'robots'    => array(),
			'hidden'    => '0' === (string) get_option( 'blog_public' ), // "Discourage search engines" is on.
			'robots_by'  => '',
			'robots_own' => array(),
			'tools'     => array(),
			'stop'      => false,
		);
		// Without a normal page to compare with, nothing can be said about the AI tools.
		if ( 200 !== $result['page']['code'] || $result['page']['challenge'] ) {
			$result['stop'] = true;
			return $result;
		}
		$robots = self::served_robots();
		$names  = array();
		foreach ( self::tools() as $tool ) {
			$names = array_merge( $names, array_keys( $tool[1] ) );
		}
		foreach ( self::robots_only() as $list ) {
			$names = array_merge( $names, $list );
		}
		$result['robots']    = TextTwin_Conflicts::blocked_ai_agents( $robots, $names );
		// The same names in WordPress's own robots.txt; any others were added on the way out.
		$result['robots_own'] = TextTwin_Conflicts::blocked_ai_agents( null, $names );
		$result['robots_by']  = ( false !== stripos( $robots, 'cloudflare managed' ) ) ? 'cloudflare' : '';
		return $result;
	}

	/**
	 * The robots.txt visitors really get. A CDN such as Cloudflare can add its own rules on the
	 * way out, which WordPress never sees, so the public address is read first.
	 */
	private static function served_robots() {
		$got = self::fetch( TextTwin_Fixes::robots_url(), self::BROWSER );
		if ( is_wp_error( $got ) ) {
			return TextTwin_Conflicts::robots_txt();
		}
		$code = (int) wp_remote_retrieve_response_code( $got );
		$body = (string) wp_remote_retrieve_body( $got );
		if ( 404 === $code || 410 === $code ) {
			return ''; // No robots.txt means everything is allowed.
		}
		return ( 200 === $code && false === stripos( substr( $body, 0, 500 ), '<html' ) ) ? $body : TextTwin_Conflicts::robots_txt();
	}

	/** Opens the page as each of a tool's crawlers, and the text copy as the first one. */
	private static function test_tool( $key, array $result ) {
		$tools = self::tools();
		$out   = array(
			'page' => array(),
			'copy' => '',
			'by'   => '',
			'code' => 0, // The answer a refused crawler got.
		);
		foreach ( $tools[ $key ][1] as $name => $crawler ) {
			$got                  = self::open( $result['page']['url'], $crawler[1] );
			$out['page'][ $name ] = self::verdict( $got, $result['page'] );
			if ( 'blocked' === $out['page'][ $name ] ) {
				$out['by']   = '' === $out['by'] ? $got['by'] : $out['by'];
				$out['code'] = $out['code'] ? $out['code'] : $got['code'];
			}
		}
		if ( 200 === $result['copy']['code'] && ! empty( $result['copy']['text'] ) ) {
			$first       = reset( $tools[ $key ][1] );
			$got         = self::open( $result['copy']['url'], $first[1] );
			$out['copy'] = self::verdict( $got, $result['copy'] );
			if ( 'blocked' === $out['copy'] ) {
				$out['by']   = '' === $out['by'] ? $got['by'] : $out['by'];
				$out['code'] = $out['code'] ? $out['code'] : $got['code'];
			}
		}
		return $out;
	}

	/** Compares an answer with what a browser got: "open", "blocked" or "busy". */
	private static function verdict( array $got, array $normal ) {
		if ( 429 === $got['code'] ) {
			return 'busy';
		}
		if ( 200 !== $got['code'] || $got['challenge'] || $got['text'] !== $normal['text'] ) {
			return 'blocked';
		}
		// A block page can also arrive as a normal answer, but never with the page's own title.
		return ( '' !== $normal['title'] && $got['title'] !== $normal['title'] ) ? 'blocked' : 'open';
	}

	/** One request to this site, marked so that TextTwin never counts it as an AI visit. */
	private static function fetch( $url, $ua, $most = 200000 ) {
		return wp_remote_get(
			$url,
			array(
				'timeout'             => 10, // phpcs:ignore WordPressVIPMinimum.Performance.RemoteRequestTimeout.timeout_timeout -- Runs only when the owner clicks the button.
				'redirection'         => 3,
				'user-agent'          => $ua,
				'limit_response_size' => $most,
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter for requests a site makes to itself.
				'headers'             => array(
					'Accept'           => 'text/html,application/xhtml+xml,text/plain;q=0.9,*/*;q=0.8',
					'X-TextTwin-Check' => TextTwin_Visits::check_token( true ),
				),
			)
		);
	}

	/** Opens an address and keeps only what matters about the answer. */
	private static function open( $url, $ua ) {
		// A browser's answer is read in full, to measure the page.
		$most = self::BROWSER === $ua ? 3000000 : 200000;
		$got  = self::fetch( $url, $ua, $most );
		if ( is_wp_error( $got ) ) {
			$got = self::fetch( $url, $ua, $most ); // Once more, in case it was a hiccup.
		}
		if ( is_wp_error( $got ) ) {
			return array(
				'code'      => 0,
				'title'     => '',
				'text'      => false,
				'challenge' => false,
				'by'        => '',
				'error'     => substr( $got->get_error_message(), 0, 200 ),
				'bytes'     => 0,
			);
		}
		$body  = (string) wp_remote_retrieve_body( $got );
		$title = preg_match( '#<title[^>]*>([^<]*)</title>#i', $body, $m ) ? TextTwin_Converter::squash( TextTwin_Converter::decode( $m[1] ) ) : '';
		$type  = strtolower( (string) self::header( $got, 'content-type' ) );
		return array(
			'code'      => (int) wp_remote_retrieve_response_code( $got ),
			'title'     => substr( $title, 0, 300 ),
			'text'      => ( 0 === strpos( $type, 'text/plain' ) ),
			// "Prove you are human" pages, which no AI tool gets past.
			'challenge' => ( '' !== self::header( $got, 'cf-mitigated' ) || false !== stripos( $body, 'sgcaptcha' ) || (bool) preg_match( '/^(?:just a moment|attention required|one moment, please|checking your browser|access denied)\b/i', $title ) ),
			'by'        => self::blocker( $got, $body ),
			'error'     => '',
			'bytes'     => strlen( $body ),
		);
	}

	private static function header( $got, $name ) {
		$value = wp_remote_retrieve_header( $got, $name );
		return is_array( $value ) ? (string) end( $value ) : (string) $value;
	}

	/** Who sent a refusal, from the signs each service leaves, or ''. */
	private static function blocker( $got, $body ) {
		if ( '' !== self::header( $got, 'cf-mitigated' ) || preg_match( '/Attention Required! \| Cloudflare|cf-error-details|error code: 10\d\d/i', $body ) ) {
			return 'cloudflare';
		}
		foreach ( array(
			'wordfence'  => 'wordfence',
			'sucuri'     => 'sucuri',
			'sgcaptcha'  => 'siteground',
			'imunify360' => 'imunify',
		) as $sign => $who ) {
			if ( false !== stripos( $body, $sign ) ) {
				return $who;
			}
		}
		if ( '' !== self::header( $got, 'x-sucuri-id' ) ) {
			return 'sucuri';
		}
		return ( false !== stripos( self::header( $got, 'server' ), 'imunify360' ) ) ? 'imunify' : '';
	}

	/* ------------------------------------------------------------------
	 * Reading the result
	 * ---------------------------------------------------------------- */

	/**
	 * One tool's result in a word. "open": everything that answers people gets in. "part": some of
	 * it does. "blocked": none of it does. "busy": the site asked to slow down, so nothing is known.
	 *
	 * @param string $key    Tool key.
	 * @param array  $result The stored result.
	 */
	public static function status( $key, array $result ) {
		$tools = self::tools();
		if ( ! isset( $result['tools'][ $key ], $tools[ $key ] ) ) {
			return 'unknown';
		}
		$got  = $result['tools'][ $key ];
		$in   = 0;
		$out  = 0;
		$busy = 0;
		foreach ( $tools[ $key ][1] as $name => $crawler ) {
			if ( 'train' === $crawler[0] ) {
				continue; // Refusing training is a choice, and it does not keep a site out of answers.
			}
			$page = isset( $got['page'][ $name ] ) ? $got['page'][ $name ] : 'busy';
			if ( 'blocked' === $page || in_array( $name, $result['robots'], true ) ) {
				++$out;
			} elseif ( 'busy' === $page ) {
				++$busy;
			} else {
				++$in;
			}
		}
		if ( $out ) {
			return $in ? 'part' : 'blocked';
		}
		if ( ! empty( $result['hidden'] ) ) {
			return 'part'; // It can open pages, but every page asks to be left out of search.
		}
		if ( ! $in ) {
			return 'busy';
		}
		return ( 'blocked' === $got['copy'] ) ? 'part' : ( $busy ? 'busy' : 'open' );
	}

	/** How big the tested page and its text copy are, as array( page bytes, copy bytes ), or null. */
	public static function sizes() {
		$result = self::last();
		$page   = isset( $result['page']['bytes'] ) ? (int) $result['page']['bytes'] : 0;
		$copy   = ( ! empty( $result['copy']['text'] ) && isset( $result['copy']['bytes'] ) ) ? (int) $result['copy']['bytes'] : 0;
		return ( $page && $copy && $copy < $page ) ? array( $page, $copy ) : null;
	}

	/** Every tool's status, as key => status, or an empty array before a complete check. */
	public static function statuses() {
		$result = self::last();
		if ( ! $result || ! empty( $result['stop'] ) || ! $result['tools'] ) {
			return array();
		}
		$out = array();
		foreach ( array_keys( self::tools() ) as $key ) {
			$out[ $key ] = self::status( $key, $result );
		}
		return $out;
	}
}
