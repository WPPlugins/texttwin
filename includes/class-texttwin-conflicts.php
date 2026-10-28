<?php
/**
 * Finds other plugins and settings that clash with TextTwin, and says what to switch off.
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Conflicts {

	/** AI crawlers worth checking in robots.txt. */
	const AI_AGENTS = array( 'GPTBot', 'ChatGPT-User', 'OAI-SearchBot', 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'anthropic-ai', 'PerplexityBot', 'Perplexity-User', 'Google-Extended', 'Applebot-Extended', 'CCBot', 'meta-externalagent' );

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

		// Yoast SEO writes a real llms.txt file into the site folder, which the server shows instead of this plugin's.
		if ( defined( 'WPSEO_VERSION' ) ) {
			$wpseo = get_option( 'wpseo', array() );
			if ( is_array( $wpseo ) && ! empty( $wpseo['enable_llms_txt'] ) ) {
				$items[] = self::item( 'block', __( 'Yoast SEO\'s llms.txt feature is on. It writes its own llms.txt file into the site folder, which replaces this plugin\'s. Turn it off at Yoast SEO > Settings > Site features > AI tools > llms.txt, then click Save changes.', 'texttwin' ), admin_url( 'admin.php?page=wpseo_page_settings#/site-features' ), __( 'Open Yoast site features', 'texttwin' ) );
			}
		}

		// All in One SEO also writes a real llms.txt file.
		if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
			$options = json_decode( (string) get_option( 'aioseo_options', '' ), true );
			if ( is_array( $options ) && ! empty( $options['sitemap']['llms']['enable'] ) ) {
				$items[] = self::item( 'block', __( 'All in One SEO\'s llms.txt feature is on. It writes its own llms.txt file into the site folder, which replaces this plugin\'s. Turn it off at All in One SEO > Sitemaps > LLMs.txt, then click Save Changes.', 'texttwin' ), admin_url( 'admin.php?page=aioseo-sitemaps' ), __( 'Open AIOSEO sitemaps', 'texttwin' ) );
			}
		}

		// Rank Math serves its llms.txt later in the page load than this plugin, so this plugin wins, but two generators is confusing.
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			$modules = get_option( 'rank_math_modules', array() );
			if ( is_array( $modules ) && in_array( 'llms-txt', $modules, true ) ) {
				$items[] = self::item( 'warn', __( 'Rank Math\'s LLMS Txt module is on. This plugin answers /llms.txt first, so Rank Math\'s version is never shown, but its settings will not change anything. Turn the module off at Rank Math SEO > Dashboard > LLMS Txt.', 'texttwin' ), admin_url( 'admin.php?page=rank-math' ), __( 'Open Rank Math modules', 'texttwin' ) );
			}
		}

		// SEOPress PRO serves a virtual llms.txt. Its option name is not public, so look for an llms setting that is switched on.
		if ( defined( 'SEOPRESS_PRO_VERSION' ) ) {
			$state = self::seopress_llms_state();
			if ( 'on' === $state ) {
				$items[] = self::item( 'warn', __( 'SEOPress PRO\'s llms.txt feature is on, so two plugins are trying to answer /llms.txt. Turn it off at SEO > PRO > llms.txt.', 'texttwin' ), admin_url( 'admin.php?page=seopress-pro-page' ), __( 'Open SEOPress PRO', 'texttwin' ) );
			} elseif ( 'unknown' === $state && $include_info ) {
				$items[] = self::item( 'info', __( 'SEOPress PRO is active. If its llms.txt feature is on, turn it off at SEO > PRO > llms.txt so only this plugin answers /llms.txt.', 'texttwin' ), admin_url( 'admin.php?page=seopress-pro-page' ), __( 'Open SEOPress PRO', 'texttwin' ) );
			}
		}

		foreach ( self::other_llms_plugins() as $name ) {
			$items[] = self::item( 'block', sprintf( /* translators: %s: plugin name */ __( '"%s" also creates llms.txt. Two plugins answering the same address will clash. Deactivate it on the Plugins screen.', 'texttwin' ), $name ), admin_url( 'plugins.php?plugin_status=active' ), __( 'Open Plugins', 'texttwin' ) );
		}

		$files = self::physical_files();
		if ( $files ) {
			$items[] = self::item( 'block', sprintf( /* translators: %s: file names */ __( 'Real files or folders with these names sit in the site folder, and the server shows them instead of this plugin\'s versions: %s. Rename or delete them with your host\'s file manager or FTP.', 'texttwin' ), implode( ', ', $files ) ), '', '' );
		}

		if ( ! $include_info ) {
			return $items;
		}

		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$items[] = self::item( 'info', __( '"Discourage search engines from indexing this site" is ticked under Settings > Reading. That also tells AI crawlers to stay away, so they will not read these files. Untick it when the site goes live.', 'texttwin' ), admin_url( 'options-reading.php' ), __( 'Open Reading settings', 'texttwin' ) );
		} else {
			$blocked = self::blocked_ai_agents();
			if ( $blocked ) {
				$items[] = self::item( 'info', sprintf( /* translators: %s: crawler names */ __( 'Your robots.txt tells these AI crawlers to stay away: %s. They will not read your text files. If you want AI tools to use them, remove those rules. They usually come from a setting in an SEO or security plugin, or from a robots.txt file on the server.', 'texttwin' ), implode( ', ', $blocked ) ), home_url( '/robots.txt' ), __( 'View robots.txt', 'texttwin' ) );
			}
		}

		return $items;
	}

	private static function item( $level, $message, $url, $label ) {
		return array(
			'level'   => $level,
			'message' => $message,
			'url'     => $url,
			'label'   => $label,
		);
	}

	public static function physical_files() {
		$s     = TextTwin_Settings::get();
		$found = array();
		foreach ( array( 'llms.txt', 'llms-full.txt', $s['guides_dir'] ) as $name ) {
			if ( file_exists( ABSPATH . $name ) ) {
				$found[] = $name;
			}
		}
		return $found;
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

	/** Names of other active plugins that look like llms.txt generators. */
	public static function other_llms_plugins() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$all   = get_plugins();
		$mine  = plugin_basename( TEXTTWIN_FILE );
		$names = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( $file === $mine || ! isset( $all[ $file ] ) ) {
				continue;
			}
			$name = (string) $all[ $file ]['Name'];
			if ( preg_match( '/llms?[\s._-]*(?:full[\s._-]*)?txt|llms\.txt|\bllms\b/i', $file . ' ' . $name ) ) {
				$names[] = wp_strip_all_tags( $name );
			}
		}
		return $names;
	}

	/** The robots.txt the site serves: the real file if there is one, otherwise WordPress's virtual one. */
	public static function robots_txt() {
		$file = ABSPATH . 'robots.txt';
		if ( is_readable( $file ) ) {
			$text = file_get_contents( $file, false, null, 0, 200000 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a local file in the site folder, never a URL.
			return is_string( $text ) ? $text : '';
		}
		$public = get_option( 'blog_public' );
		$output = "User-agent: *\n";
		if ( '0' === (string) $public ) {
			$output .= "Disallow: /\n";
		} else {
			$path    = (string) wp_parse_url( site_url(), PHP_URL_PATH );
			$output .= "Disallow: $path/wp-admin/\n";
			$output .= "Allow: $path/wp-admin/admin-ajax.php\n";
		}
		return (string) apply_filters( 'robots_txt', $output, $public ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core WordPress filter, applied the same way core does.
	}

	/** AI crawlers that robots.txt shuts out of the whole site. */
	public static function blocked_ai_agents( $robots = null ) {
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
						$groups[ $agent ] = array(
							'all'   => false,
							'allow' => false,
						);
					}
				}
				continue;
			}
			if ( in_array( $field, array( 'disallow', 'allow' ), true ) ) {
				$rules = true;
				foreach ( $agents as $agent ) {
					if ( 'disallow' === $field && in_array( $value, array( '/', '/*' ), true ) ) {
						$groups[ $agent ]['all'] = true;
					}
					if ( 'allow' === $field && in_array( $value, array( '/', '/*', '/llms.txt' ), true ) ) {
						$groups[ $agent ]['allow'] = true;
					}
				}
			}
		}
		$blocked = array();
		foreach ( self::AI_AGENTS as $name ) {
			$key   = strtolower( $name );
			$group = isset( $groups[ $key ] ) ? $groups[ $key ] : ( isset( $groups['*'] ) ? $groups['*'] : null );
			if ( $group && $group['all'] && ! $group['allow'] ) {
				$blocked[] = $name;
			}
		}
		return $blocked;
	}
}
