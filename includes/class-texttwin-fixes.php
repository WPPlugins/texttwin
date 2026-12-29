<?php
/**
 * Turns the result of the AI access check into numbered steps that let the AI tools in,
 * worked out for this site: which service blocks them, which file or setting to change,
 * and what to send to the host when only the host can change it.
 *
 * @package TextTwin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Fixes {

	/**
	 * The guides for one result. Each: title, for (names), intro, steps, copy (label, text),
	 * links (label, url), undo, and allow (names the one-click robots.txt button would let in).
	 *
	 * Every step has to be safe for a site that works: change only what keeps the AI tools out, keep
	 * other protection on, and be easy to put back. Anything riskier goes to the host in a message.
	 *
	 * @param array $result   The stored result.
	 * @param bool  $training Guides for crawlers that only collect training data, instead of the rest.
	 */
	public static function guides( array $result, $training = false ) {
		$pick   = function ( array $names ) use ( $training ) {
			$train = TextTwin_Access::training_only();
			return array_values( $training ? array_intersect( $names, $train ) : array_diff( $names, $train ) );
		};
		$guides = array();

		// Who turned which crawlers away.
		$walls = array();
		foreach ( $result['tools'] as $key => $got ) {
			$names = $pick( array_keys( $got['page'], 'blocked', true ) );
			$only  = false;
			if ( ! $names && ! $training && 'blocked' === $got['copy'] ) {
				$names = array( (string) key( $got['page'] ) );
				$only  = true;
			}
			if ( $names ) {
				$by = '' !== $got['by'] ? $got['by'] : 'other';
				if ( ! isset( $walls[ $by ] ) ) {
					$walls[ $by ] = array(
						'names' => array(),
						'code'  => 0,
						'copy'  => true,
					);
				}
				$walls[ $by ]['names'] = array_merge( $walls[ $by ]['names'], $names );
				$walls[ $by ]['code']  = ! empty( $got['code'] ) ? (int) $got['code'] : $walls[ $by ]['code'];
				$walls[ $by ]['copy']  = $walls[ $by ]['copy'] && $only;
			}
		}
		foreach ( $walls as $by => $wall ) {
			$guides[] = self::wall( $by, $wall, $result );
		}

		if ( ! $training && ! empty( $result['hidden'] ) ) {
			$guides[] = self::guide(
				__( 'WordPress asks search tools to leave your site out', 'texttwin' ),
				array(),
				__( 'A setting puts a hidden "noindex" tag on every page. AI tools can open your pages, but the ones that search the web leave them out of their answers, and so does Google. It is meant for sites that are not finished yet.', 'texttwin' ),
				array(
					__( 'Do this only when your site is ready for the public: open Settings > Reading.', 'texttwin' ),
					__( 'Untick "Discourage search engines from indexing this site" and click Save Changes.', 'texttwin' ),
					self::again(),
				),
				array(
					'links' => array( array( __( 'Open Reading settings', 'texttwin' ), admin_url( 'options-reading.php' ) ) ),
					'undo'  => __( 'Tick the same box again.', 'texttwin' ),
				)
			);
		}
		$guides = array_merge( $guides, self::robots( $result, $pick ) );

		if ( ! $training && ! empty( $result['copy']['url'] ) && ( 200 !== (int) $result['copy']['code'] || empty( $result['copy']['text'] ) ) ) {
			$guides[] = self::copies( $result );
		}
		if ( ! $training && in_array( 'busy', TextTwin_Access::statuses(), true ) ) {
			$guides[] = self::guide(
				__( 'Your site asked the check to slow down', 'texttwin' ),
				array(),
				__( 'Some answers are missing, so those tools are marked "Not sure". This is usually a rate limit, not a block.', 'texttwin' ),
				array(
					__( 'Wait five minutes, then click Check again.', 'texttwin' ),
					__( 'If it happens every time, open your security plugin or CDN and look for "rate limiting". Write down the number it uses now.', 'texttwin' ),
					__( 'Raise that number a little, and keep the limit itself on. It protects your site from being overloaded.', 'texttwin' ),
				),
				array( 'undo' => __( 'Set the limit back to the number you wrote down.', 'texttwin' ) )
			);
		}
		return $guides;
	}

	private static function guide( $title, array $names, $intro, array $steps, array $more = array() ) {
		return $more + array(
			'title' => $title,
			'for'   => $names,
			'intro' => $intro,
			'steps' => $steps,
			'copy'  => array(),
			'links' => array(),
			'undo'  => '',
			'allow' => array(),
		);
	}

	private static function again() {
		return __( 'Come back to this page and click Check again.', 'texttwin' );
	}

	/* ------------------------------------------------------------------
	 * Firewalls, hosts and security plugins
	 * ---------------------------------------------------------------- */

	private static function wall( $by, array $wall, array $result ) {
		$names = $wall['names'];
		$list  = array( __( 'Names to allow', 'texttwin' ), implode( "\n", $names ) );
		$note  = array( __( 'Message for your host', 'texttwin' ), self::host_message( $names, $wall['code'], $wall['copy'] ? $result['copy']['url'] : $result['page']['url'] ) );
		$intro = $wall['copy'] ? __( 'Your normal pages open, but the text copies are refused.', 'texttwin' ) . ' ' : '';

		if ( 'cloudflare' === $by ) {
			return self::guide(
				__( 'Cloudflare is blocking them', 'texttwin' ),
				$names,
				$intro . __( 'Cloudflare stands in front of your site and stops these before they reach WordPress. You change this in your Cloudflare account, not here.', 'texttwin' ),
				array(
					__( 'Sign in to Cloudflare and open this website.', 'texttwin' ),
					__( 'Open AI Crawl Control. In its list of crawlers, set only the names below to Allow.', 'texttwin' ),
					__( 'Wait a minute, come back to this page and click Check again.', 'texttwin' ),
					__( 'Still blocked? In Cloudflare, open the security events and find a visit with one of these names. It shows which rule stopped it.', 'texttwin' ),
					__( 'If that rule is "Block AI bots", you can turn it off. That lets in other AI bots too, not only these. Your protection against attacks stays on.', 'texttwin' ),
					__( 'If it is any other rule, leave it as it is and ask Cloudflare support or the person who set it up.', 'texttwin' ),
				),
				array(
					'copy'  => array( $list ),
					'links' => array(
						array( __( 'Cloudflare\'s guide to AI Crawl Control', 'texttwin' ), 'https://developers.cloudflare.com/ai-crawl-control/' ),
						array( __( 'Cloudflare\'s guide to "Block AI bots"', 'texttwin' ), 'https://developers.cloudflare.com/bots/additional-configurations/block-ai-bots/' ),
					),
					'undo'  => __( 'Set the same names back to Block in AI Crawl Control.', 'texttwin' ),
				)
			);
		}
		if ( 'wordfence' === $by ) {
			return self::guide(
				__( 'Wordfence is blocking them', 'texttwin' ),
				$names,
				$intro . __( 'Wordfence runs inside your WordPress, so you can change this yourself.', 'texttwin' ),
				array(
					__( 'Open Wordfence > Tools > Live Traffic and find a blocked visit with one of the names below. It says which rule stopped it.', 'texttwin' ),
					__( 'If it was a blocking rule, open Wordfence > Blocking and write down what the rule says. Delete it only if it is about these names and nothing else.', 'texttwin' ),
					__( 'If it was rate limiting, open Wordfence > All Options > Rate Limiting. Write down the limit for crawlers, then raise it a little.', 'texttwin' ),
					__( 'Leave the Wordfence firewall on. These changes do not need it to be off.', 'texttwin' ),
					self::again(),
				),
				array(
					'copy'  => array( $list ),
					'undo'  => __( 'Add the rule again, or set the limit back, using what you wrote down.', 'texttwin' ),
					'links' => defined( 'WORDFENCE_VERSION' ) ? array( array( __( 'Open Wordfence', 'texttwin' ), admin_url( 'admin.php?page=Wordfence' ) ) ) : array(),
				)
			);
		}
		if ( 'sucuri' === $by ) {
			return self::guide(
				__( 'The Sucuri firewall is blocking them', 'texttwin' ),
				$names,
				$intro . __( 'Sucuri stands in front of your site, so you change this in your Sucuri account.', 'texttwin' ),
				array(
					__( 'Sign in to Sucuri and open the firewall settings for this website.', 'texttwin' ),
					__( 'Open Access Control and look for blocked user agents. Remove only the names below and leave the rest.', 'texttwin' ),
					__( 'If they are not listed there, send Sucuri support the message below.', 'texttwin' ),
					self::again(),
				),
				array(
					'copy' => array( $list, array( __( 'Message for Sucuri support', 'texttwin' ), $note[1] ) ),
					'undo' => __( 'Add the same names to the blocked user agents again.', 'texttwin' ),
				)
			);
		}
		if ( 'siteground' === $by || 'imunify' === $by ) {
			return self::guide(
				'siteground' === $by ? __( 'SiteGround is asking them to prove they are human', 'texttwin' ) : __( 'Your host\'s security tool, Imunify360, is blocking them', 'texttwin' ),
				$names,
				$intro . __( 'This protection runs on your host\'s servers. Only the host can change it, but it is a common request.', 'texttwin' ),
				array(
					__( 'Copy the message below.', 'texttwin' ),
					__( 'Sign in to your hosting account, open a support chat or ticket, and paste it.', 'texttwin' ),
					__( 'When they reply that it is done, come back to this page and click Check again.', 'texttwin' ),
				),
				array(
					'copy' => array( $note ),
					'undo' => __( 'Ask your host to block the same names again.', 'texttwin' ),
				)
			);
		}

		// Nobody signed the refusal, so look for signs on this site first.
		$steps   = array();
		$plugins = self::security_plugins();
		$lines   = self::htaccess_lines();
		if ( $plugins ) {
			/* translators: %s: names of security plugins */
			$steps[] = sprintf( __( 'You use %s. Open its settings and look for a list of blocked bots or user agents. If the names below are on it, remove only those.', 'texttwin' ), implode( ', ', $plugins ) );
		} else {
			$steps[] = __( 'If you use a security plugin, open its settings and look for a list of blocked bots or user agents. If the names below are on it, remove only those.', 'texttwin' );
		}
		$steps[] = __( 'If you use a CDN such as Cloudflare or your host\'s own, look there for a setting about AI bots, and allow only the names below.', 'texttwin' );
		$steps[] = __( 'Click Check again. If they are still blocked, send your host the message below. Keep your firewall and security plugin on the whole time.', 'texttwin' );
		if ( $lines ) {
			$steps[] = __( 'Your .htaccess file has rules that name AI tools, and the message includes them. Please leave that file to your host: one wrong line there can take a whole site down.', 'texttwin' );
			$note[1] = str_replace( "\n\nThank you.", "\n\nThese lines in my .htaccess file may be the cause:\n" . implode( "\n", $lines ) . "\n\nThank you.", $note[1] );
		}
		return self::guide(
			$wall['copy'] ? __( 'Something is blocking the text copies', 'texttwin' ) : __( 'Something in front of WordPress is blocking them', 'texttwin' ),
			$names,
			/* translators: %d: HTTP status code, such as 403 */
			$intro . ( $wall['code'] ? sprintf( __( 'They get answer code %d, but the answer does not say who sent it. These steps start with the most common causes.', 'texttwin' ), $wall['code'] ) : __( 'The answer does not say who sent it. These steps start with the most common causes.', 'texttwin' ) ),
			$steps,
			array(
				'copy' => array( $list, $note ),
				'undo' => __( 'Put the same names back on the list you removed them from.', 'texttwin' ),
			)
		);
	}

	/** A ready message for the host's support. In English, because that is what support desks share. */
	private static function host_message( array $names, $code, $url ) {
		return "Hello,\n\nAI tools are being blocked when they open my website, " . home_url( '/' ) . ".\n\n"
			. "Please allow these user agents in the server firewall, including ModSecurity and any bot protection:\n" . implode( "\n", $names ) . "\n\n"
			. ( $code ? 'They get answer code ' . (int) $code . ' when they open ' . $url . ' but a normal browser can open it.' : 'They cannot open ' . $url . ' but a normal browser can.' )
			. "\n\nPlease keep all other protection on. The companies behind these tools publish their network addresses, so you can also check that the visits are real.\n\nThank you.";
	}

	/** Lines in .htaccess that name an AI crawler, with their numbers. */
	private static function htaccess_lines() {
		$file = ABSPATH . '.htaccess';
		if ( ! is_readable( $file ) || filesize( $file ) > 500000 ) {
			return array();
		}
		$found = array();
		foreach ( (array) file( $file, FILE_IGNORE_NEW_LINES ) as $n => $line ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file -- Reads a local file.
			$line = trim( (string) $line, " \t\r\n\0\x0B" );
			if ( '' !== $line && '#' !== $line[0] && preg_match( '/GPTBot|ChatGPT|OAI-SearchBot|ClaudeBot|Claude-|anthropic|Perplexity/i', $line ) ) {
				$found[] = 'Line ' . ( $n + 1 ) . ': ' . substr( $line, 0, 200 );
			}
		}
		return array_slice( $found, 0, 6 );
	}

	/** Active plugins that are known to block bots. */
	private static function security_plugins() {
		$known  = array(
			'wordfence'                           => 'Wordfence',
			'better-wp-security'                  => 'Solid Security',
			'all-in-one-wp-security-and-firewall' => 'All-In-One Security',
			'wp-simple-firewall'                  => 'Shield Security',
			'ninjafirewall'                       => 'NinjaFirewall',
			'sucuri-scanner'                      => 'Sucuri Security',
			'wp-cerber'                           => 'WP Cerber',
			'malcare-security'                    => 'MalCare',
			'block-bad-queries'                   => 'BBQ Firewall',
			'blackhole-bad-bots'                  => 'Blackhole for Bad Bots',
			'defender-security'                   => 'Defender',
			'sg-security'                         => 'Security Optimizer',
			'dark-visitors'                       => 'Dark Visitors',
		);
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$found = array();
		foreach ( $active as $file ) {
			$folder = strtok( (string) $file, '/' );
			if ( isset( $known[ $folder ] ) ) {
				$found[ $folder ] = $known[ $folder ];
			}
		}
		return array_values( $found );
	}

	/* ------------------------------------------------------------------
	 * robots.txt
	 * ---------------------------------------------------------------- */

	private static function robots( array $result, $pick ) {
		$own    = isset( $result['robots_own'] ) ? $result['robots_own'] : array();
		$mine   = $pick( array_values( array_intersect( $result['robots'], $own ) ) );
		$other  = $pick( array_values( array_diff( $result['robots'], $own ) ) );
		$guides = array();
		if ( $other ) {
			$guides[] = ( 'cloudflare' === $result['robots_by'] )
				? self::guide(
					__( 'Cloudflare adds rules to your robots.txt', 'texttwin' ),
					$other,
					__( 'Your own robots.txt lets these in. Cloudflare adds lines on top of it that ask them to stay away.', 'texttwin' ),
					array(
						__( 'Sign in to Cloudflare and open this website.', 'texttwin' ),
						__( 'Open Security > Settings and find the managed robots.txt setting. It can also be reached from AI Crawl Control.', 'texttwin' ),
						__( 'Choose the option that turns it off, so Cloudflare leaves your robots.txt alone.', 'texttwin' ),
						__( 'Wait a minute, come back to this page and click Check again.', 'texttwin' ),
					),
					array(
						'links' => array( array( __( 'Cloudflare\'s guide to managed robots.txt', 'texttwin' ), 'https://developers.cloudflare.com/bots/additional-configurations/managed-robots-txt/' ) ),
						'undo'  => __( 'Turn the same setting on again.', 'texttwin' ),
					)
				)
				: self::guide(
					__( 'Visitors get an old copy of your robots.txt', 'texttwin' ),
					$other,
					__( 'The robots.txt that WordPress makes lets these in, but the one visitors get does not. An older copy is probably still stored in a cache.', 'texttwin' ),
					array(
						__( 'Clear the cache in your caching plugin.', 'texttwin' ),
						__( 'If you use a CDN such as Cloudflare, clear its cache too.', 'texttwin' ),
						self::again(),
					),
					array( 'links' => array( array( __( 'View your robots.txt', 'texttwin' ), self::robots_url() ) ) )
				);
		}
		if ( ! $mine ) {
			return $guides;
		}
		if ( is_readable( ABSPATH . 'robots.txt' ) ) {
			$now      = TextTwin_Conflicts::robots_txt();
			$new      = TextTwin_Conflicts::robots_with( $now, $mine );
			$guides[] = self::guide(
				__( 'Your robots.txt file asks them to stay away', 'texttwin' ),
				$mine,
				__( 'Your site has a real robots.txt file, and TextTwin never edits your files. Below is your own file again, with only these tools let in. Everything else in it stays the same.', 'texttwin' ),
				$new === $now ? array(
					__( 'Your file has rules that TextTwin cannot change safely. Ask the person who manages your site, or your SEO plugin\'s support, to let in the names above.', 'texttwin' ),
					self::again(),
				) : array(
					__( 'Open robots.txt with your host\'s file manager. It is in the main folder of your site.', 'texttwin' ),
					__( 'Save a copy of it on your computer first.', 'texttwin' ),
					__( 'Replace the text in the file with the text below, and save it.', 'texttwin' ),
					self::again(),
				),
				array(
					'copy'  => $new === $now ? array() : array( array( __( 'Your new robots.txt', 'texttwin' ), rtrim( $new, "\n" ) ) ),
					'links' => array( array( __( 'View your robots.txt', 'texttwin' ), self::robots_url() ) ),
					'undo'  => $new === $now ? '' : __( 'Put the text from your saved copy back.', 'texttwin' ),
				)
			);
		} else {
			$guides[] = self::guide(
				__( 'Your robots.txt asks them to stay away', 'texttwin' ),
				$mine,
				__( 'WordPress makes your robots.txt, so TextTwin can change this for you. The button lets in only the tools named here. It edits no files, and your other rules stay as they are.', 'texttwin' ),
				array(
					__( 'Click the button below. TextTwin lets them in and runs the check again.', 'texttwin' ),
					__( 'Would you rather do it yourself? The rule usually comes from an SEO or security plugin. Look there for a robots.txt or "AI bots" setting.', 'texttwin' ),
				),
				array(
					'allow' => $mine,
					'undo'  => __( 'Click Undo, which appears on this page afterwards. Turning TextTwin off undoes it too.', 'texttwin' ),
					'links' => array( array( __( 'View your robots.txt', 'texttwin' ), self::robots_url() ) ),
				)
			);
		}
		return $guides;
	}

	public static function robots_url() {
		$home = wp_parse_url( home_url( '/' ) );
		return $home['scheme'] . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) . '/robots.txt';
	}

	/* ------------------------------------------------------------------
	 * Copies that open for nobody, and checks that could not run
	 * ---------------------------------------------------------------- */

	private static function copies( array $result ) {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return self::guide(
				__( 'Your text copies do not open', 'texttwin' ),
				array(),
				__( 'Your site uses plain addresses such as ?p=123, and the text copies need readable ones. Changing this gives every page on your site a new address, so ask the person who manages your site first if other people link to it.', 'texttwin' ),
				array(
					__( 'Open Settings > Permalinks, choose "Post name" and click Save Changes. WordPress sends visitors from the old addresses to the new ones.', 'texttwin' ),
					__( 'Open two or three of your pages to see that they still work. If one shows an error, choose "Plain" again and save.', 'texttwin' ),
					self::again(),
				),
				array(
					'links' => array( array( __( 'Open Permalinks', 'texttwin' ), admin_url( 'options-permalink.php' ) ) ),
					'undo'  => __( 'Choose "Plain" again under Settings > Permalinks.', 'texttwin' ),
				)
			);
		}
		$dir  = TextTwin_Settings::get()['guides_dir'];
		$base = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$rule = 'location ~ "^' . $base . '/(llms(-full)?|' . $dir . '(/[^/]+)?)\.txt$" { try_files $uri ' . $base . '/index.php?$args; }';
		return self::guide(
			__( 'Your text copies do not open', 'texttwin' ),
			array(),
			__( 'Even a normal visitor cannot open them. Your server probably looks for a real .txt file and never asks WordPress.', 'texttwin' ),
			array(
				__( 'Open Settings > Permalinks and click Save Changes without changing anything. This refreshes the address rules.', 'texttwin' ),
				__( 'Click Check again. If the copies still do not open, send your host the message below.', 'texttwin' ),
			),
			array(
				'copy'  => array(
					array(
						__( 'Message for your host', 'texttwin' ),
						"Hello,\n\nMy WordPress site makes some .txt addresses itself, such as " . $result['copy']['url'] . ", but the server answers them with an error instead of passing them to WordPress.\n\nPlease send .txt addresses that are not real files to WordPress (index.php). On nginx this rule does it:\n" . $rule . "\n\nThank you.",
					),
				),
				'links' => array( array( __( 'Open Permalinks', 'texttwin' ), admin_url( 'options-permalink.php' ) ), array( __( 'Open the copy', 'texttwin' ), $result['copy']['url'] ) ),
			)
		);
	}

	/** What to do when the check could not start. */
	public static function stopped( array $result ) {
		$code = (int) $result['page']['code'];
		if ( 401 === $code ) {
			return self::guide(
				__( 'Your site asks visitors for a password', 'texttwin' ),
				array(),
				__( 'AI tools cannot get past a password, so they cannot read your site while it is there.', 'texttwin' ),
				array(
					__( 'Find where the password comes from. It is usually "password protection" or "directory privacy" in your hosting panel, or a staging site setting.', 'texttwin' ),
					__( 'When the site is ready for the public, turn it off there.', 'texttwin' ),
					self::again(),
				)
			);
		}
		if ( 503 === $code ) {
			return self::guide(
				__( 'Your site says it is temporarily unavailable', 'texttwin' ),
				array(),
				__( 'This is normal in maintenance mode. AI tools get the same message as everyone else.', 'texttwin' ),
				array(
					__( 'Turn off maintenance or "coming soon" mode in your maintenance plugin, theme or hosting panel.', 'texttwin' ),
					self::again(),
				)
			);
		}
		$url = $result['page']['url'];
		return self::guide(
			__( 'Your server cannot open its own pages', 'texttwin' ),
			array(),
			/* translators: %d: HTTP status code, such as 403 */
			( $code ? sprintf( __( 'It answered itself with code %d, so there is nothing to compare the AI tools with.', 'texttwin' ), $code ) : __( 'Many hosts limit this, so the check cannot run here.', 'texttwin' ) ) . ' ' . __( 'It does not mean that AI tools are blocked.', 'texttwin' ),
			array(
				__( 'Send your host the message below, then click Check again when they have changed it.', 'texttwin' ),
				__( 'Meanwhile, look at the AI Visits tab. If a tool shows up there, it can get in.', 'texttwin' ),
			),
			array(
				'copy' => array(
					array(
						__( 'Message for your host', 'texttwin' ),
						"Hello,\n\nMy WordPress site cannot open its own pages (loopback requests). When the server requests " . $url . ( $code ? ' it gets answer code ' . $code . '.' : ' the connection fails' . ( ! empty( $result['page']['error'] ) ? ': ' . $result['page']['error'] : '' ) . '.' ) . "\n\nPlease allow the server to make requests to its own address.\n\nThank you.",
					),
				),
			)
		);
	}
}
