<?php
/**
 * Counts how often AI tools open TextTwin's text copies, so site owners can see it working.
 * Stores only the tool's name, the day and the address opened. Never an IP address or anything
 * else about a visitor, and nothing leaves the site.
 *
 * @package TextTwin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Visits {

	/** Option holding the counts. Never autoloaded. */
	const OPTION = 'texttwin_ai_visits';

	/** New visits, one line each, waiting to be added to the counts. Written in one step so none are lost. */
	const LOG = 'texttwin_ai_log';

	/** Held while waiting visits are being added to the counts. */
	const LOCK = 'texttwin_ai_lock';

	/** Days shown on the settings page. */
	const DAYS = 30;

	/** Days of daily counts kept, so one month can be compared with the one before. */
	const KEEP = 180;

	/** Most pages remembered in the "most opened" list. */
	const PAGES = 100;

	/**
	 * AI tools that name themselves in the User-Agent header.
	 * key => array( label, user agent words, whether the tool fetches while someone is asking it a question ).
	 */
	public static function agents() {
		return array(
			'chatgpt'    => array( 'ChatGPT', array( 'ChatGPT-User', 'OAI-SearchBot', 'GPTBot' ), array( 'ChatGPT-User' ) ),
			'claude'     => array( 'Claude', array( 'Claude-User', 'Claude-SearchBot', 'ClaudeBot', 'Claude-Web', 'anthropic-ai' ), array( 'Claude-User' ) ),
			'perplexity' => array( 'Perplexity', array( 'Perplexity-User', 'PerplexityBot' ), array( 'Perplexity-User' ) ),
			'mistral'    => array( 'Mistral Le Chat', array( 'MistralAI-User' ), array( 'MistralAI-User' ) ),
			'duckduckgo' => array( 'DuckDuckGo AI', array( 'DuckAssistBot' ), array( 'DuckAssistBot' ) ),
			'meta'       => array( 'Meta AI', array( 'meta-externalagent', 'meta-externalfetcher' ), array( 'meta-externalfetcher' ) ),
			'apple'      => array( 'Apple', array( 'Applebot' ), array() ),
			'amazon'     => array( 'Amazon', array( 'Amazonbot' ), array() ),
			'you'        => array( 'You.com', array( 'YouBot' ), array() ),
			'cohere'     => array( 'Cohere', array( 'cohere-ai', 'cohere-training-data-crawler' ), array() ),
			'commoncrawl' => array( 'Common Crawl', array( 'CCBot' ), array() ),
			'bytedance'  => array( 'ByteDance', array( 'Bytespider' ), array() ),
		);
	}

	/** AI tools that send people to websites. key => array( label, words in the referring address or utm_source ). */
	public static function senders() {
		return array(
			'chatgpt'    => array( 'ChatGPT', array( 'chatgpt.com', 'chat.openai.com' ) ),
			'perplexity' => array( 'Perplexity', array( 'perplexity.ai' ) ),
			'claude'     => array( 'Claude', array( 'claude.ai' ) ),
			'gemini'     => array( 'Gemini', array( 'gemini.google.com' ) ),
			'copilot'    => array( 'Microsoft Copilot', array( 'copilot.microsoft.com' ) ),
			'mistral'    => array( 'Mistral Le Chat', array( 'chat.mistral.ai' ) ),
			'duckduckgo' => array( 'DuckDuckGo AI', array( 'duck.ai' ) ),
			'meta'       => array( 'Meta AI', array( 'meta.ai' ) ),
			'grok'       => array( 'Grok', array( 'grok.com' ) ),
			'deepseek'   => array( 'DeepSeek', array( 'chat.deepseek.com' ) ),
			'you'        => array( 'You.com', array( 'you.com' ) ),
		);
	}

	/** The AI tool a person came from, by the referring address or the utm_source tag, or ''. */
	public static function sender( $referer, $source ) {
		$hosts = array( strtolower( (string) wp_parse_url( (string) $referer, PHP_URL_HOST ) ), strtolower( trim( (string) $source, ' /' ) ) );
		foreach ( $hosts as $host ) {
			if ( '' === $host ) {
				continue;
			}
			foreach ( self::senders() as $key => $sender ) {
				foreach ( $sender[1] as $name ) {
					if ( $host === $name || '.' . $name === substr( $host, -strlen( $name ) - 1 ) ) {
						return $key;
					}
				}
			}
		}
		return '';
	}

	/**
	 * Notes a normal page being opened by an AI tool, or by a person who came from one. For everyone
	 * else this only looks at two request headers and stops.
	 */
	public static function on_page() {
		try {
			$get = function ( $name ) {
				return isset( $_SERVER[ $name ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $name ] ) ) : '';
			};
			$source = isset( $_GET['utm_source'] ) && is_string( $_GET['utm_source'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A public campaign tag, only compared with a fixed list.
			$ua     = $get( 'HTTP_USER_AGENT' );
			$tool   = self::identify( $ua );
			$sender = ( null === $tool && 0 === stripos( $ua, 'mozilla/' ) ) ? self::sender( $get( 'HTTP_REFERER' ), $source ) : '';
			if ( null === $tool && '' === $sender ) {
				return;
			}
			$s = TextTwin_Settings::get();
			if ( empty( $s['enabled'] ) || empty( $s['count_visits'] ) || 'GET' !== $get( 'REQUEST_METHOD' ) || is_404() || is_feed() || is_robots() || is_preview() || self::is_own_check() ) {
				return;
			}
			if ( null !== $tool ) {
				self::note( $tool[0], 'h', '' );
			} elseif ( ! current_user_can( 'edit_posts' ) && ! preg_match( '/bot\b|crawl|spider|headless/i', $ua ) ) {
				self::note( $sender, 'p', TextTwin_Server::request_path() );
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * Which AI tool sent this request, as array( key, live ), or null.
	 *
	 * @param string $ua User-Agent header.
	 */
	public static function identify( $ua ) {
		$ua = (string) $ua;
		if ( '' === $ua ) {
			return null;
		}
		foreach ( self::agents() as $key => $agent ) {
			foreach ( $agent[1] as $word ) {
				if ( false !== stripos( $ua, $word ) ) {
					$live = false;
					foreach ( $agent[2] as $live_word ) {
						if ( false !== stripos( $ua, $live_word ) ) {
							$live = true;
						}
					}
					return array( $key, $live );
				}
			}
		}
		return null;
	}

	/**
	 * Notes one successful answer to an AI tool. Never throws and never slows the answer down
	 * for anyone else: ordinary visitors and search engines return straight away.
	 *
	 * @param string $path Address that was opened, relative to the site.
	 */
	public static function record( $path ) {
		try {
			$s = TextTwin_Settings::get();
			if ( empty( $s['count_visits'] ) ) {
				return;
			}
			$ua    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			$found = self::identify( $ua );
			if ( null === $found || self::is_own_check() ) {
				return;
			}
			self::note( $found[0], $found[1] ? '1' : '0', $path );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * Adds one line to the waiting list.
	 *
	 * @param string $key  AI tool.
	 * @param string $kind "1" or "0": a text copy opened during a chat or not. "h": a normal page
	 *                     opened by an AI tool. "p": a person who came from an AI tool.
	 * @param string $path Address opened, or ''.
	 */
	private static function note( $key, $kind, $path ) {
		$path = preg_replace( '/[^\x21-\x7E]/', '', substr( (string) $path, 0, 200 ) );
		$line = gmdate( 'Y-m-d' ) . ' ' . time() . ' ' . $key . ' ' . $kind . ' ' . $path . "\n";
		global $wpdb;
		// One statement adds the line, so visits arriving at the same moment never overwrite each other.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- update_option() cannot add to a value safely; this row is never read through the cache.
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = CONCAT(option_value, VALUES(option_value))", self::LOG, $line ) );
		// Now and then, so the waiting list stays short on sites whose owner rarely looks.
		if ( 1 === wp_rand( 1, 50 ) ) {
			self::collect();
		}
	}

	/** The mark that TextTwin's own access check carries, valid for a few minutes. */
	public static function check_token( $create = false ) {
		$token = get_transient( 'texttwin_check_token' );
		if ( ! is_string( $token ) || '' === $token ) {
			$token = $create ? wp_generate_password( 32, false ) : '';
			if ( $create ) {
				set_transient( 'texttwin_check_token', $token, 10 * MINUTE_IN_SECONDS );
			}
		}
		return $token;
	}

	/** Whether this request is TextTwin's own access check using an AI tool's name. */
	private static function is_own_check() {
		if ( empty( $_SERVER['HTTP_X_TEXTTWIN_CHECK'] ) ) {
			return false;
		}
		$token = self::check_token();
		return '' !== $token && hash_equals( $token, sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_TEXTTWIN_CHECK'] ) ) );
	}

	/** The last day an AI tool really visited, as a timestamp, or 0. */
	public static function last_seen( $key ) {
		$last = '';
		foreach ( self::data()['days'] as $day => $counts ) {
			if ( ! empty( $counts[ $key ] ) && strcmp( (string) $day, $last ) > 0 ) {
				$last = (string) $day;
			}
		}
		return '' !== $last ? (int) strtotime( $last . ' 12:00:00 UTC' ) : 0;
	}

	/** Adds the waiting visits to the counts. Only one request does this at a time; the others leave them waiting. */
	public static function collect() {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The waiting list and its lock must be read and changed in the database itself, never through a cache.
		$waiting = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOG ) );
		if ( null === $waiting || '' === $waiting ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value < %s", self::LOCK, (string) ( time() - 60 ) ) );
		if ( ! $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, (string) time() ) ) ) {
			return;
		}
		// Read again now that nobody else can take these lines.
		$waiting = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOG ) );
		if ( '' !== $waiting ) {
			wp_cache_delete( self::OPTION, 'options' );
			$data = self::add_lines( self::stored(), $waiting );
			update_option( self::OPTION, $data, false );
			// Lines added in the meantime stay. The list is plain ASCII, so its length is the same in bytes and characters.
			$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = SUBSTRING(option_value, %d) WHERE option_name = %s", strlen( $waiting ) + 1, self::LOG ) );
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		// phpcs:enable
	}

	/** Counts waiting lines into the stored data. */
	private static function add_lines( array $data, $lines ) {
		$agents  = self::agents();
		$senders = self::senders();
		foreach ( explode( "\n", (string) $lines ) as $line ) {
			$part = explode( ' ', $line, 5 );
			if ( count( $part ) < 5 || ! preg_match( '/^\d{4}-\d\d-\d\d$/', $part[0] ) ) {
				continue;
			}
			list( $date, $time, $key, $live, $path ) = $part;
			if ( 'p' === $live ) {
				if ( isset( $senders[ $key ] ) ) {
					$data['people'][ $date ][ $key ] = ( isset( $data['people'][ $date ][ $key ] ) ? (int) $data['people'][ $date ][ $key ] : 0 ) + 1;
					if ( '' !== $path ) {
						$data['landing'][ $path ] = array(
							'n'    => ( isset( $data['landing'][ $path ]['n'] ) ? (int) $data['landing'][ $path ]['n'] : 0 ) + 1,
							'last' => (int) $time,
							'by'   => $key,
						);
					}
				}
				continue;
			}
			if ( ! isset( $agents[ $key ] ) ) {
				continue;
			}
			if ( 'h' === $live ) {
				$data['html'][ $date ] = ( isset( $data['html'][ $date ] ) ? (int) $data['html'][ $date ] : 0 ) + 1;
				continue;
			}
			$day = isset( $data['days'][ $date ] ) ? $data['days'][ $date ] : array();
			$day[ $key ] = isset( $day[ $key ] ) ? (int) $day[ $key ] + 1 : 1;
			if ( '1' === $live ) {
				$day['_live'] = isset( $day['_live'] ) ? (int) $day['_live'] + 1 : 1;
			}
			$data['days'][ $date ] = $day;
			if ( '' !== $path ) {
				$n                      = isset( $data['pages'][ $path ]['n'] ) ? (int) $data['pages'][ $path ]['n'] : 0;
				$data['pages'][ $path ] = array(
					'n'    => $n + 1,
					'last' => (int) $time,
					'by'   => $key,
				);
			}
			if ( empty( $data['since'] ) ) {
				$data['since'] = (int) $time;
			}
		}
		foreach ( array( 'days', 'people', 'html' ) as $part ) {
			$data[ $part ] = self::trim_days( $data[ $part ] );
		}
		foreach ( array( 'pages', 'landing' ) as $part ) {
			if ( count( $data[ $part ] ) > self::PAGES ) {
				uasort( $data[ $part ], array( __CLASS__, 'by_visits' ) );
				$data[ $part ] = array_slice( $data[ $part ], 0, self::PAGES, true );
			}
		}
		return $data;
	}

	/** Sorts pages by visits, then by the most recent one. */
	public static function by_visits( $a, $b ) {
		return ( (int) $b['n'] - (int) $a['n'] ) ?: ( (int) $b['last'] - (int) $a['last'] );
	}

	/** Drops days older than the window. */
	private static function trim_days( array $days ) {
		$oldest = gmdate( 'Y-m-d', time() - ( self::KEEP - 1 ) * DAY_IN_SECONDS );
		foreach ( array_keys( $days ) as $day ) {
			if ( strcmp( (string) $day, $oldest ) < 0 ) {
				unset( $days[ $day ] );
			}
		}
		ksort( $days );
		return $days;
	}

	/** @var bool Whether this request already added the waiting visits. */
	private static $collected = false;

	/** The counts, with every waiting visit added. */
	public static function data() {
		if ( ! self::$collected ) {
			self::$collected = true;
			self::collect();
		}
		return self::stored();
	}

	/** The stored counts, always in the same shape. */
	private static function stored() {
		$data = get_option( self::OPTION, array() );
		$data = is_array( $data ) ? $data : array();
		$out  = array();
		foreach ( array( 'days', 'pages', 'people', 'landing', 'html' ) as $part ) {
			$out[ $part ] = isset( $data[ $part ] ) && is_array( $data[ $part ] ) ? $data[ $part ] : array();
		}
		$out['since']     = isset( $data['since'] ) ? (int) $data['since'] : 0;
		$out['since_all'] = isset( $data['since_all'] ) ? (int) $data['since_all'] : 0;
		return $out;
	}

	/**
	 * Totals for the last few days.
	 *
	 * @param int $days How many days, today included.
	 * @param int $ago  How many days ago the period ended, to look at an earlier one.
	 * @return array( 'total' => int, 'live' => int, 'agents' => array( key => count ) ), agents sorted by count.
	 */
	public static function totals( $days, $ago = 0 ) {
		list( $from, $to ) = self::period( $days, $ago );
		$out    = array(
			'total'  => 0,
			'live'   => 0,
			'agents' => array(),
		);
		foreach ( self::data()['days'] as $day => $counts ) {
			if ( strcmp( (string) $day, $from ) < 0 || strcmp( (string) $day, $to ) > 0 || ! is_array( $counts ) ) {
				continue;
			}
			foreach ( $counts as $key => $n ) {
				if ( '_live' === $key ) {
					$out['live'] += (int) $n;
					continue;
				}
				$out['agents'][ $key ] = ( isset( $out['agents'][ $key ] ) ? $out['agents'][ $key ] : 0 ) + (int) $n;
				$out['total']         += (int) $n;
			}
		}
		arsort( $out['agents'] );
		return $out;
	}

	/** First and last day of a period, as dates. */
	private static function period( $days, $ago ) {
		$end = time() - (int) $ago * DAY_IN_SECONDS;
		return array( gmdate( 'Y-m-d', $end - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS ), gmdate( 'Y-m-d', $end ) );
	}

	/** People who came from AI tools in a period, as array( total, array( key => count ) ). */
	public static function people( $days, $ago = 0 ) {
		list( $from, $to ) = self::period( $days, $ago );
		$by                = array();
		foreach ( self::data()['people'] as $day => $counts ) {
			if ( strcmp( (string) $day, $from ) >= 0 && strcmp( (string) $day, $to ) <= 0 ) {
				foreach ( (array) $counts as $key => $n ) {
					$by[ $key ] = ( isset( $by[ $key ] ) ? $by[ $key ] : 0 ) + (int) $n;
				}
			}
		}
		arsort( $by );
		return array( array_sum( $by ), $by );
	}

	/** Normal pages opened by AI tools in a period. */
	public static function html_reads( $days, $ago = 0 ) {
		list( $from, $to ) = self::period( $days, $ago );
		$sum               = 0;
		foreach ( self::data()['html'] as $day => $n ) {
			if ( strcmp( (string) $day, $from ) >= 0 && strcmp( (string) $day, $to ) <= 0 ) {
				$sum += (int) $n;
			}
		}
		return $sum;
	}

	/**
	 * Whether things are getting better, from real counts only.
	 *
	 * Compares the last 30 days with the 30 before them, or 7 with 7 on newer sites. A change
	 * counts only when it is clearly more than chance: at least 15% and at least 5 visits.
	 *
	 * @return array verdict "early", "up", "same", "down" or "mixed"; days compared (0 when early);
	 *               wait: days until there is enough to compare; copies and people: each now, before, way.
	 */
	public static function progress() {
		$data = self::data();
		$out  = array(
			'verdict' => 'early',
			'days'    => 0,
			'wait'    => 0,
		);
		$ways = array();
		foreach ( array(
			'copies' => $data['since'],
			'people' => $data['since_all'],
		) as $what => $since ) {
			$age  = $since ? (int) floor( ( time() - $since ) / DAY_IN_SECONDS ) : 0;
			$days = $age >= 61 ? 30 : ( $age >= 15 ? 7 : 0 );
			$now  = 0;
			$was  = 0;
			if ( $days ) { // Full days only: today is not over yet, so it would always look like a drop.
				$now = 'copies' === $what ? self::totals( $days, 1 )['total'] : self::people( $days, 1 )[0];
				$was = 'copies' === $what ? self::totals( $days, $days + 1 )['total'] : self::people( $days, $days + 1 )[0];
			}
			$way  = '';
			if ( $days && $now + $was >= 10 ) {
				$gap = $now - $was;
				$way = ( abs( $gap ) < 5 || abs( $gap ) < 0.15 * max( 1, $was ) ) ? 'same' : ( $gap > 0 ? 'up' : 'down' );
			}
			if ( '' !== $way ) {
				$ways[ $what ] = $way;
				$out['days']   = max( $out['days'], $days );
			}
			if ( 'copies' === $what ) {
				$out['wait'] = max( 0, 15 - $age );
			}
			$out[ $what ] = array(
				'now'  => $now,
				'was'  => $was,
				'days' => $days,
				'way'  => $way,
			);
		}
		if ( $ways ) {
			$up             = in_array( 'up', $ways, true );
			$down           = in_array( 'down', $ways, true );
			$out['verdict'] = $up && $down ? 'mixed' : ( $up ? 'up' : ( $down ? 'down' : 'same' ) );
		}
		return $out;
	}

	/** Display name of an AI tool that sends people. */
	public static function sender_label( $key ) {
		$senders = self::senders();
		return isset( $senders[ $key ] ) ? $senders[ $key ][0] : (string) $key;
	}

	/** The pages people from AI tools landed on most, highest first. */
	public static function top_landing( $limit = 5 ) {
		$pages = self::data()['landing'];
		uasort( $pages, array( __CLASS__, 'by_visits' ) );
		return array_slice( $pages, 0, (int) $limit, true );
	}

	/** Display name for an agent key. */
	public static function label( $key ) {
		$agents = self::agents();
		return isset( $agents[ $key ] ) ? $agents[ $key ][0] : (string) $key;
	}

	/** The pages AI tools opened most, highest first. */
	public static function top_pages( $limit = 5 ) {
		$pages = self::data()['pages'];
		uasort( $pages, array( __CLASS__, 'by_visits' ) );
		return array_slice( $pages, 0, (int) $limit, true );
	}

	/** Notes when counting began, so a month without visits is not mistaken for a month without counting. */
	public static function start() {
		$data = self::stored();
		if ( $data['since'] && $data['since_all'] ) {
			return;
		}
		$data['since']     = $data['since'] ? $data['since'] : time();
		$data['since_all'] = time(); // People and normal pages are counted since 1.4.0.
		update_option( self::OPTION, $data, false );
	}

	/** Clears every count. */
	public static function reset() {
		self::collect(); // Empties the waiting list first, so old visits cannot come back.
		delete_option( self::OPTION );
		self::start();
	}

	/**
	 * One sentence such as "ChatGPT and Claude opened your text copies 23 times in the last 30 days.",
	 * or '' when no AI tool did.
	 *
	 * @param int $days Window in days.
	 */
	public static function sentence( $days ) {
		$t = self::totals( $days );
		if ( ! $t['total'] ) {
			return '';
		}
		$names = array_map( array( __CLASS__, 'label' ), array_slice( array_keys( $t['agents'] ), 0, 2 ) );
		$who   = 1 === count( $t['agents'] ) ? $names[0] : ( 2 === count( $t['agents'] )
			/* translators: 1, 2: AI tool names */
			? sprintf( __( '%1$s and %2$s', 'texttwin' ), $names[0], $names[1] )
			/* translators: 1, 2: AI tool names */
			: sprintf( __( '%1$s, %2$s and other AI tools', 'texttwin' ), $names[0], $names[1] ) );
		/* translators: 1: AI tool names, 2: number of times, 3: number of days */
		return sprintf( _n( '%1$s opened your text copies %2$s time in the last %3$d days.', '%1$s opened your text copies %2$s times in the last %3$d days.', $t['total'], 'texttwin' ), $who, number_format_i18n( $t['total'] ), (int) $days );
	}
}
