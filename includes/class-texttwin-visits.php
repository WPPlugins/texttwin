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

	/** Days of daily counts kept. */
	const DAYS = 30;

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
			if ( null === $found ) {
				return;
			}
			$path = preg_replace( '/[^\x21-\x7E]/', '', substr( (string) $path, 0, 200 ) );
			$line = gmdate( 'Y-m-d' ) . ' ' . time() . ' ' . $found[0] . ' ' . ( $found[1] ? '1' : '0' ) . ' ' . $path . "\n";
			global $wpdb;
			// One statement adds the line, so visits arriving at the same moment never overwrite each other.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- update_option() cannot add to a value safely; this row is never read through the cache.
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no') ON DUPLICATE KEY UPDATE option_value = CONCAT(option_value, VALUES(option_value))", self::LOG, $line ) );
			// Now and then, so the waiting list stays short on sites whose owner rarely looks.
			if ( 1 === wp_rand( 1, 50 ) ) {
				self::collect();
			}
		} catch ( \Throwable $e ) {
			return;
		}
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
		$agents = self::agents();
		foreach ( explode( "\n", (string) $lines ) as $line ) {
			$part = explode( ' ', $line, 5 );
			if ( count( $part ) < 5 || ! isset( $agents[ $part[2] ] ) || ! preg_match( '/^\d{4}-\d\d-\d\d$/', $part[0] ) ) {
				continue;
			}
			list( $date, $time, $key, $live, $path ) = $part;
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
		$data['days'] = self::trim_days( $data['days'] );
		if ( count( $data['pages'] ) > self::PAGES ) {
			uasort( $data['pages'], array( __CLASS__, 'by_visits' ) );
			$data['pages'] = array_slice( $data['pages'], 0, self::PAGES, true );
		}
		return $data;
	}

	/** Sorts pages by visits, then by the most recent one. */
	public static function by_visits( $a, $b ) {
		return ( (int) $b['n'] - (int) $a['n'] ) ?: ( (int) $b['last'] - (int) $a['last'] );
	}

	/** Drops days older than the window. */
	private static function trim_days( array $days ) {
		$oldest = gmdate( 'Y-m-d', time() - ( self::DAYS - 1 ) * DAY_IN_SECONDS );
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
		return array(
			'days'  => isset( $data['days'] ) && is_array( $data['days'] ) ? $data['days'] : array(),
			'pages' => isset( $data['pages'] ) && is_array( $data['pages'] ) ? $data['pages'] : array(),
			'since' => isset( $data['since'] ) ? (int) $data['since'] : 0,
		);
	}

	/**
	 * Totals for the last few days.
	 *
	 * @param int $days How many days, today included.
	 * @return array( 'total' => int, 'live' => int, 'agents' => array( key => count ) ), agents sorted by count.
	 */
	public static function totals( $days ) {
		$from   = gmdate( 'Y-m-d', time() - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
		$out    = array(
			'total'  => 0,
			'live'   => 0,
			'agents' => array(),
		);
		foreach ( self::data()['days'] as $day => $counts ) {
			if ( strcmp( (string) $day, $from ) < 0 || ! is_array( $counts ) ) {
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

	/** Clears every count. */
	public static function reset() {
		self::collect(); // Empties the waiting list first, so old visits cannot come back.
		delete_option( self::OPTION );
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
