<?php
/**
 * Finds other plugins and settings that affect TextTwin, and explains them in plain words.
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Conflicts {

	/** AI crawlers worth checking in robots.txt. */
	const AI_AGENTS = array( 'GPTBot', 'ChatGPT-User', 'OAI-SearchBot', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'anthropic-ai', 'PerplexityBot', 'Perplexity-User', 'MistralAI-User', 'DuckAssistBot', 'Bingbot', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent' );

	/**
	 * Everything that needs attention. Each item:
	 * level   "block" (stops this plugin working), "warn" (competes with it) or "info" (worth knowing),
	 * message plain-language explanation and what to do,
	 * url     where to fix it (may be empty),
	 * label   text for the link.
	 */
	public static function find( $include_info = true ) {
		$items = array();

		if ( function_exists( 'tip_llms_config' ) ) {
			$items[] = self::item( 'block', __( 'The older WPCode snippet that serves llms.txt is still active. Switch that snippet to Inactive in WPCode, so only this plugin answers those addresses.', 'texttwin' ), admin_url( 'admin.php?page=wpcode' ), __( 'Open WPCode', 'texttwin' ) );
		}

		$guides = TextTwin_Settings::get()['guides_dir'];
		// A real folder with the same name as the page copies' folder hides every copy.
		if ( file_exists( ABSPATH . $guides ) ) {
			$items[] = self::item( 'warn', sprintf( /* translators: %s: folder name */ __( 'A real folder named "%s" sits in your site folder, so the server shows it instead of TextTwin\'s page copies. Rename or remove that folder with your host\'s file manager.', 'texttwin' ), $guides ), '', '' );
		}

		if ( ! $include_info ) {
			return $items;
		}

		$elsewhere = self::handled_elsewhere();
		if ( isset( $elsewhere['llms.txt'] ) ) {
			$items[] = self::item( 'info', sprintf( /* translators: 1: plugin or file that makes llms.txt, 2: address of TextTwin's own list */ __( 'Your llms.txt comes from %1$s, so TextTwin leaves it alone. TextTwin still makes a clean copy of every page, with its own list at %2$s. Nothing needs changing.', 'texttwin' ), $elsewhere['llms.txt'], home_url( '/' . $guides . '.txt' ) ), '', '' );
		}
		if ( isset( $elsewhere['llms-full.txt'] ) ) {
			$items[] = self::item( 'info', sprintf( /* translators: %s: plugin or file that makes llms-full.txt */ __( 'Your llms-full.txt comes from %s, so TextTwin leaves it alone. Nothing needs changing.', 'texttwin' ), $elsewhere['llms-full.txt'] ), '', '' );
		}

		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$items[] = self::item( 'info', __( '"Discourage search engines from indexing this site" is ticked under Settings > Reading. That also asks AI search tools to leave your site out of their answers. Untick it when the site is ready for the public.', 'texttwin' ), admin_url( 'options-reading.php' ), __( 'Open Reading settings', 'texttwin' ) );
		} else {
			$blocked = self::blocked_ai_agents();
			if ( $blocked ) {
				$items[] = self::item( 'warn', sprintf( /* translators: %s: crawler names */ __( 'Your robots.txt keeps these crawlers away from your pages or their text copies: %s. If you want AI tools to find and read your site, the AI Access tab shows how to let them in.', 'texttwin' ), implode( ', ', $blocked ) ), admin_url( 'options-general.php?page=texttwin&tab=access' ), __( 'See how to fix it', 'texttwin' ) ) + array( 'about' => 'robots' );
			}
		}

		return $items;
	}

	/** @var array|null */
	private static $elsewhere = null;

	/**
	 * Addresses another plugin or a real file already answers, as file => who answers it.
	 * TextTwin steps aside on these instead of competing. Only confirmed signs count: a real
	 * file the server shows first, or a plugin setting known to switch its llms.txt on. Only
	 * quick checks run here, because this is used on every visit.
	 */
	public static function handled_elsewhere() {
		if ( null !== self::$elsewhere ) {
			return self::$elsewhere;
		}
		$found = array();
		// Yoast SEO and All in One SEO write real files; whoever wrote one, the server shows it.
		$writer = '';
		if ( defined( 'WPSEO_VERSION' ) ) {
			$wpseo  = get_option( 'wpseo', array() );
			$writer = ( is_array( $wpseo ) && ! empty( $wpseo['enable_llms_txt'] ) ) ? 'Yoast SEO' : '';
		}
		if ( '' === $writer && ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) ) {
			$options = json_decode( (string) get_option( 'aioseo_options', '' ), true );
			$writer  = ( is_array( $options ) && ! empty( $options['sitemap']['llms']['enable'] ) ) ? 'All in One SEO' : '';
		}
		// A real file in the site folder only answers for the main site; subsites in subfolders have their own address.
		$folder_site = ! is_multisite() || is_main_site() || ( function_exists( 'is_subdomain_install' ) && is_subdomain_install() );
		foreach ( array( 'llms.txt', 'llms-full.txt' ) as $file ) {
			if ( $folder_site && file_exists( ABSPATH . $file ) ) {
				if ( '' !== $writer ) {
					$found[ $file ] = $writer;
					continue;
				}
				$tool = is_admin() ? self::file_signature( ABSPATH . $file ) : '';
				/* translators: %s: the tool that wrote the file, such as Hostinger Tools. */
				$found[ $file ] = ( '' !== $tool ) ? sprintf( __( 'a file in your site folder (from %s)', 'texttwin' ), $tool ) : __( 'a file in your site folder', 'texttwin' );
			}
		}
		if ( ! isset( $found['llms.txt'] ) ) {
			$modules = get_option( 'rank_math_modules', array() );
			if ( ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) && is_array( $modules ) && in_array( 'llms-txt', $modules, true ) ) {
				$found['llms.txt'] = 'Rank Math';
			} elseif ( defined( 'SEOPRESS_PRO_VERSION' ) && 'on' === self::seopress_llms_state() ) {
				$found['llms.txt'] = 'SEOPress PRO';
			}
		}
		self::$elsewhere = $found;
		return $found;
	}

	/**
	 * The tool named in a file's "Generated by ..." line, such as "Hostinger Tools", or ''.
	 * Only used on admin screens, and reads at most the last 2 KB of the file.
	 *
	 * @param string $path Full path of the file.
	 */
	private static function file_signature( $path ) {
		$size = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing or unreadable file simply has no signature.
		if ( $size <= 0 || ! is_readable( $path ) ) {
			return '';
		}
		$text = (string) file_get_contents( $path, false, null, max( 0, $size - 2048 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, partial read.
		if ( preg_match( '/Generated by ([A-Za-z0-9 .\-]{2,40}?)(?: plugin)?\s*[)\]\n]/i', $text, $m ) ) {
			return trim( $m[1] );
		}
		return '';
	}

	public static function reset() {
		self::$elsewhere = null;
	}

	private static function item( $level, $message, $url, $label ) {
		return array(
			'level'   => $level,
			'message' => $message,
			'url'     => $url,
			'label'   => $label,
		);
	}

	/** "on", "off" or "unknown" for SEOPress PRO's llms.txt feature. */
	public static function seopress_llms_state() {
		$saw_key = false;
		foreach ( array( 'seopress_pro_option_name', 'seopress_toggle' ) as $option ) {
			$value = get_option( $option, array() );
			if ( ! is_array( $value ) ) {
				continue;
			}
			foreach ( $value as $key => $setting ) {
				if ( false === stripos( (string) $key, 'llms' ) ) {
					continue;
				}
				$saw_key = true;
				if ( in_array( $setting, array( 1, '1', true, 'yes', 'on' ), true ) ) {
					return 'on';
				}
			}
		}
		return $saw_key ? 'off' : 'unknown';
	}

	/** The robots.txt the site serves: the real file if there is one, otherwise WordPress's virtual one. */
	public static function robots_txt() {
		$file = ABSPATH . 'robots.txt';
		if ( is_readable( $file ) ) {
			$text = file_get_contents( $file, false, null, 0, 200000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file in the site folder, never a URL.
			return is_string( $text ) ? $text : '';
		}
		$public = get_option( 'blog_public' );
		// The same lines WordPress prints. "Discourage search engines" adds a noindex tag to pages, not a rule here.
		$path   = (string) wp_parse_url( site_url(), PHP_URL_PATH );
		$output = "User-agent: *\nDisallow: $path/wp-admin/\nAllow: $path/wp-admin/admin-ajax.php\n";
		return (string) apply_filters( 'robots_txt', $output, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress filter, applied the same way core does.
	}

	/**
	 * AI crawlers that robots.txt keeps away from the site's pages or from their text copies.
	 * Follows the robots.txt standard: a crawler obeys the group that names it, or else the "*"
	 * group, and the longest matching rule wins (Allow wins a tie).
	 *
	 * @param string|null $robots The robots.txt text, or null to read the site's own.
	 * @param array       $names  Crawler names to look up.
	 */
	public static function blocked_ai_agents( $robots = null, array $names = self::AI_AGENTS ) {
		$robots = ( null === $robots ) ? self::robots_txt() : (string) $robots;
		$groups = array();
		$agents = array();
		$rules  = false;
		foreach ( preg_split( '/\r\n|\r|\n/', $robots ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ), " \t\n\r\0\x0B" );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $field, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$field = strtolower( $field );
			if ( 'user-agent' === $field ) {
				if ( $rules ) {
					$agents = array();
					$rules  = false;
				}
				$agents[] = strtolower( $value );
				foreach ( $agents as $agent ) {
					if ( ! isset( $groups[ $agent ] ) ) {
						$groups[ $agent ] = array();
					}
				}
			} elseif ( in_array( $field, array( 'disallow', 'allow' ), true ) ) {
				$rules = true;
				if ( '' !== $value ) {
					foreach ( $agents as $agent ) {
						$groups[ $agent ][] = array( 'allow' === $field, $value );
					}
				}
			}
		}
		$tests   = self::robots_tests();
		$blocked = array();
		foreach ( $names as $name ) {
			$key   = strtolower( $name );
			$group = isset( $groups[ $key ] ) ? $groups[ $key ] : ( isset( $groups['*'] ) ? $groups['*'] : array() );
			foreach ( $tests as $path ) {
				if ( ! self::robots_allows( $group, $path ) ) {
					$blocked[] = $name;
					break;
				}
			}
		}
		return $blocked;
	}

	/** Addresses every AI tool should be able to open: the home page, any page and any text copy. */
	private static function robots_tests() {
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		return array( $base . '/', $base . '/any-page/', $base . '/' . TextTwin_Settings::get()['guides_dir'] . '/any-page.txt' );
	}

	/** Whether one Disallow rule, on its own, keeps a crawler out of those addresses. */
	private static function robots_rule_blocks( $value ) {
		foreach ( self::robots_tests() as $path ) {
			if ( ! self::robots_allows( array( array( false, $value ) ), $path ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A robots.txt split into its groups. Each: agents (lower-case names by line number) and
	 * lines (every line by number, as array( text, field, value )).
	 */
	private static function robots_groups( $text ) {
		$groups = array();
		$now    = array(
			'agents' => array(),
			'lines'  => array(),
		);
		$rules  = false;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $n => $line ) {
			$bare  = trim( preg_replace( '/#.*$/', '', $line ), " \t\0\x0B" );
			$parts = array_map( 'trim', explode( ':', $bare, 2 ) );
			$field = isset( $parts[1] ) ? strtolower( $parts[0] ) : '';
			if ( 'user-agent' === $field ) {
				if ( $rules ) {
					$groups[] = $now;
					$now      = array(
						'agents' => array(),
						'lines'  => array(),
					);
					$rules    = false;
				}
				$now['agents'][ $n ] = strtolower( $parts[1] );
			} elseif ( in_array( $field, array( 'allow', 'disallow', 'crawl-delay' ), true ) ) {
				$rules = true;
			}
			$now['lines'][ $n ] = array( $line, $field, isset( $parts[1] ) ? $parts[1] : '' );
		}
		$groups[] = $now;
		return $groups;
	}

	/**
	 * A robots.txt group that lets the named crawlers in. A crawler with a group of its own ignores the
	 * "*" group, so every rule that applied to it and does not keep it out is carried over.
	 */
	private static function allow_group( $text, array $names ) {
		$out   = array( '# Lets these AI tools in (made by TextTwin)' );
		$lower = array_map( 'strtolower', $names );
		foreach ( $names as $name ) {
			$out[] = 'User-agent: ' . $name;
		}
		$rules = array();
		foreach ( self::robots_groups( $text ) as $group ) {
			if ( ! array_intersect( $group['agents'], array_merge( array( '*' ), $lower ) ) ) {
				continue;
			}
			foreach ( $group['lines'] as $line ) {
				if ( '' !== $line[2] && ( in_array( $line[1], array( 'allow', 'crawl-delay' ), true ) || ( 'disallow' === $line[1] && ! self::robots_rule_blocks( $line[2] ) ) ) ) {
					$rules[] = ucfirst( $line[1] ) . ': ' . $line[2];
				}
			}
		}
		return implode( "\n", array_merge( $out, $rules ? array_unique( $rules ) : array( 'Allow: /' ) ) );
	}

	/**
	 * The same robots.txt with only the named crawlers let in: takes their names out of the groups
	 * that turn them away and gives them a group of their own. If that would change anything for
	 * another crawler, or would not let these in, the text comes back exactly as it was.
	 */
	public static function robots_with( $text, array $names ) {
		$text  = (string) $text;
		$lower = array_map( 'strtolower', $names );
		$out   = array();
		foreach ( self::robots_groups( $text ) as $group ) {
			$gone = array_intersect( $group['agents'], $lower );
			$bare = $gone && count( $gone ) === count( $group['agents'] );
			foreach ( $group['lines'] as $n => $line ) {
				// Without a name left, the group's rules would fall to the group above it.
				if ( isset( $gone[ $n ] ) || ( $bare && in_array( $line[1], array( 'allow', 'disallow', 'crawl-delay' ), true ) ) ) {
					continue;
				}
				$out[] = $line[0];
			}
		}
		$new    = rtrim( implode( "\n", $out ), "\n" ) . "\n\n" . self::allow_group( $text, $names ) . "\n";
		$others = array_diff( array_merge( self::AI_AGENTS, array( 'Googlebot', 'Some-Other-Crawler' ) ), $names );
		$same   = self::blocked_ai_agents( $new, $others ) === self::blocked_ai_agents( $text, $others );
		return ( $same && ! self::blocked_ai_agents( $new, $names ) ) ? $new : $text;
	}

	/** Crawlers the owner let in with the button on the AI Access tab. */
	const LET_IN = 'texttwin_robots_allow';

	public static function let_in_names() {
		$names = get_option( self::LET_IN, array() );
		return is_array( $names ) ? array_values( array_filter( array_map( 'strval', $names ) ) ) : array();
	}

	/** Lets the chosen crawlers in, in the robots.txt that WordPress makes. Runs after every other plugin. */
	public static function let_in( $text ) {
		$names = self::let_in_names();
		return ( $names && ! empty( TextTwin_Settings::get()['enabled'] ) ) ? self::robots_with( $text, $names ) : $text;
	}

	/** Whether a group of robots.txt rules lets a crawler open a path. */
	private static function robots_allows( array $rules, $path ) {
		$longest = -1;
		$allowed = true;
		foreach ( $rules as $rule ) {
			$end     = ( '$' === substr( $rule[1], -1 ) );
			$pattern = str_replace( '\*', '.*', preg_quote( $end ? substr( $rule[1], 0, -1 ) : $rule[1], '#' ) );
			$length  = strlen( $rule[1] );
			if ( preg_match( '#^' . $pattern . ( $end ? '$' : '' ) . '#', $path ) && ( $length > $longest || ( $length === $longest && $rule[0] ) ) ) {
				$longest = $length;
				$allowed = $rule[0];
			}
		}
		return $allowed;
	}
}
