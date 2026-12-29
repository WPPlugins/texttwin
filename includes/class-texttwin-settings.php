<?php
/**
 * Settings: defaults, auto-detection and sanitizing.
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Settings {

	const OPTION = 'texttwin_settings';

	/** @var array|null */
	private static $cache = null;

	/**
	 * Registers the option with its sanitizer in every context (front end, admin,
	 * WP-CLI, REST), so values saved by any route are cleaned the same way.
	 */
	public static function register() {
		register_setting(
			'texttwin',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => array(),
				'show_in_rest'      => false,
			)
		);
	}

	/** Reads a list setting stored either as a list or as text with one entry per line. */
	public static function as_list( $value ) {
		return self::lines( $value );
	}

	/** Extra links as [title, url, description], from a list or "Title | URL | Description" lines. */
	public static function parse_links( $value, $report = false ) {
		$links = array();
		foreach ( self::lines( $value ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$url   = isset( $parts[1] ) ? esc_url_raw( $parts[1], array( 'http', 'https' ) ) : '';
			if ( '' === $parts[0] || '' === $url ) {
				if ( $report && function_exists( 'add_settings_error' ) ) {
					add_settings_error( self::OPTION, 'texttwin_bad_link', sprintf( /* translators: %s: the line that was skipped */ __( 'Skipped an extra link that was not in "Title | https://address | Description" form: %s', 'texttwin' ), $line ) );
				}
				continue;
			}
			$links[] = array( sanitize_text_field( $parts[0] ), $url, isset( $parts[2] ) ? sanitize_text_field( $parts[2] ) : '' );
		}
		return $links;
	}

	/**
	 * Helpdesk and documentation plugins the plugin recognizes on its own:
	 * post type, category taxonomy, singular label, plural label.
	 */
	public static function known_sources() {
		return array(
			array( 'ht_kb', 'ht_kb_category', 'article', 'articles' ),                        // Heroic Knowledge Base.
			array( 'docs', 'doc_category', 'article', 'articles' ),                           // BetterDocs.
			array( 'epkb_post_type_1', 'epkb_post_type_1_category', 'article', 'articles' ), // Echo Knowledge Base.
			array( 'kb', 'kb_category', 'article', 'articles' ),
			array( 'knowledgebase', 'knowledgebase_category', 'article', 'articles' ),
		);
	}

	/** Option holding the version whose defaults this site uses. */
	const DEFAULTS = 'texttwin_defaults';

	/** Runs on activation: clears the cache and flags the one-time clash check. */
	public static function activate() {
		self::upgrade();
		TextTwin_Builder::flush();
		set_transient( 'texttwin_activated', 1, HOUR_IN_SECONDS );
	}

	/**
	 * Until 1.3.0 a site that never saved its settings got blog posts only. Sites that already
	 * ran TextTwin keep exactly that, saved as their own choice; new sites get pages as well.
	 */
	public static function upgrade() {
		$done = (int) get_option( self::DEFAULTS );
		if ( $done >= 3 ) {
			return;
		}
		if ( 2 === $done ) {
			update_option( self::DEFAULTS, '3', true );
			TextTwin_Visits::start();
			return;
		}
		$used = ( false !== get_option( TextTwin_Builder::CHANGED ) || false !== get_option( 'texttwin_since' ) );
		update_option( self::DEFAULTS, '3', true );
		TextTwin_Visits::start();
		$saved = self::raw();
		if ( $used && empty( $saved['post_types'] ) ) {
			$saved['enabled']    = isset( $saved['enabled'] ) ? $saved['enabled'] : 1;
			$saved['post_types'] = array( 'post' );
			foreach ( self::known_sources() as $source ) {
				if ( post_type_exists( $source[0] ) ) {
					$saved['post_types'] = array( $source[0] );
					break;
				}
			}
			update_option( self::OPTION, $saved );
		}
		self::reset_cache();
	}

	/** Content to use before the first save: a recognized helpdesk plugin, otherwise pages, posts and products. */
	public static function detect_types() {
		foreach ( self::known_sources() as $source ) {
			if ( post_type_exists( $source[0] ) ) {
				return array( $source[0] );
			}
		}
		return ( function_exists( 'WC' ) && post_type_exists( 'product' ) ) ? array( 'page', 'product', 'post' ) : array( 'page', 'post' );
	}

	/** Grouping and item words worked out from the chosen content, so nobody has to set them. */
	public static function auto( array $types ) {
		foreach ( self::known_sources() as $source ) {
			if ( array( $source[0] ) === $types ) {
				return array(
					'group_by'          => taxonomy_exists( $source[1] ) ? $source[1] : '_none',
					'item_label'        => $source[2],
					'item_label_plural' => $source[3],
				);
			}
		}
		$group = '';
		$flat  = '';
		foreach ( get_taxonomies( array( 'show_ui' => true ), 'objects' ) as $tax ) {
			if ( in_array( $tax->name, array( 'post_format', 'post_tag', 'product_tag' ), true ) || array_diff( $types, (array) $tax->object_type ) ) {
				continue;
			}
			if ( $tax->hierarchical && '' === $group ) {
				$group = $tax->name;
			} elseif ( '' === $flat ) {
				$flat = $tax->name;
			}
		}
		if ( '' === $group ) {
			$group = ( count( $types ) > 1 ) ? '_post_type' : ( '' !== $flat ? $flat : '_none' );
		}
		$label  = 'page';
		$plural = 'pages';
		if ( 1 === count( $types ) ) {
			$object = get_post_type_object( $types[0] );
			if ( $object ) {
				$label  = strtolower( (string) $object->labels->singular_name );
				$plural = strtolower( (string) $object->labels->name );
			}
		}
		return array(
			'group_by'          => $group,
			'item_label'        => $label,
			'item_label_plural' => $plural,
		);
	}

	/** Intro phrases that make a poor one-line summary, so the next paragraph is used instead. */
	public static function default_skip() {
		return array( 'we offer two ways', 'prefer to watch', 'prefer to read', 'start with our short walkthrough', 'scroll down for the', 'continue below for', 'pick whichever works best', 'choose what suits you best', 'watch the video below', 'in this article', 'in this guide' );
	}

	/** Everything that is not on the settings page. Developers can change it with the texttwin_settings filter. */
	public static function defaults() {
		return array(
			'enabled'           => 1,
			'post_types'        => array( 'post' ),
			'group_by'          => '_none',
			'section_order'     => array(),
			'title'             => '',
			'summary'           => '',
			'item_label'        => 'page',
			'item_label_plural' => 'pages',
			'guides_dir'        => 'llms-guides',
			'full_file'         => 1,
			'head_links'        => 1,
			'head_notice'       => 1,
			'body_notice'       => 1,
			'hide_emails'       => 1,
			'noindex'           => 1,
			'skip_seo_noindex'  => 1,
			'extra_links'       => array(),
			'summary_skip'      => self::default_skip(),
			'max_items'         => 2000,
			'cache_hours'       => 12,
			'browser_cache'     => 900,
			'answer_markdown'   => 0,
			'count_visits'      => 1,
		);
	}

	/** The saved option exactly as stored (empty array before the first save). */
	public static function raw() {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/** Settings in use: the three saved choices plus everything worked out automatically. */
	public static function get() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$saved = self::raw();
		$s     = self::defaults();

		$s['enabled'] = isset( $saved['enabled'] ) ? ( empty( $saved['enabled'] ) ? 0 : 1 ) : 1;
		// A saved choice is kept even if its plugin is switched off, so the files never swap to other content.
		$chosen          = ( isset( $saved['post_types'] ) && (array) $saved['post_types'] ) ? array_values( array_map( 'strval', (array) $saved['post_types'] ) ) : self::detect_types();
		$s['post_types'] = array_values( array_filter( $chosen, 'post_type_exists' ) );
		$s['summary']    = isset( $saved['summary'] ) ? (string) $saved['summary'] : '';
		$s               = array_merge( $s, self::auto( $s['post_types'] ? $s['post_types'] : $chosen ) );

		$filtered = apply_filters( 'texttwin_settings', $s );
		$s        = is_array( $filtered ) ? array_merge( $s, $filtered ) : $s;

		$s['post_types'] = array_values( array_filter( (array) $s['post_types'], 'post_type_exists' ) );
		if ( ! in_array( $s['group_by'], array( '_post_type', '_none' ), true ) && ! taxonomy_exists( $s['group_by'] ) ) {
			$s['group_by'] = '_none';
		}
		$s['title'] = trim( (string) $s['title'], " \t\n\r\0\x0B" );
		if ( '' === $s['title'] ) {
			$s['title'] = trim( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), " \t\n\r\0\x0B" );
		}
		if ( '' === $s['title'] ) {
			$s['title'] = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		}
		$s['item_label']        = ( '' !== trim( (string) $s['item_label'], " \t\n\r\0\x0B" ) ) ? (string) $s['item_label'] : 'page';
		$s['item_label_plural'] = ( '' !== trim( (string) $s['item_label_plural'], " \t\n\r\0\x0B" ) ) ? (string) $s['item_label_plural'] : $s['item_label'] . 's';
		$s['summary']           = trim( (string) $s['summary'], " \t\n\r\0\x0B" );
		if ( '' === $s['summary'] ) {
			$tagline      = trim( wp_specialchars_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES ), " \t\n\r\0\x0B" );
			$s['summary'] = ( '' !== $tagline ) ? $tagline : sprintf( 'Plain text versions of the %s on %s.', $s['item_label_plural'], $s['title'] );
		}
		$s['guides_dir']    = self::clean_dir( $s['guides_dir'] );
		$s['max_items']     = max( 1, min( 5000, (int) $s['max_items'] ) );
		$s['cache_hours']   = max( 1, min( 168, (int) $s['cache_hours'] ) );
		$s['browser_cache'] = max( 0, min( 86400, (int) $s['browser_cache'] ) );
		$s['answer_markdown'] = empty( $s['answer_markdown'] ) ? 0 : 1;
		$s['body_notice']     = empty( $s['body_notice'] ) ? 0 : 1;
		$s['hide_emails']     = empty( $s['hide_emails'] ) ? 0 : 1;
		$s['count_visits']    = empty( $s['count_visits'] ) ? 0 : 1;
		$order                = array();
		foreach ( self::lines( $s['section_order'] ) as $slug ) {
			$slug = sanitize_title( $slug );
			if ( '' !== $slug && ! in_array( $slug, $order, true ) ) {
				$order[] = $slug;
			}
		}
		$s['section_order'] = $order;
		$s['extra_links']   = self::parse_links( $s['extra_links'] );
		$s['summary_skip']  = array_values( array_filter( array_map( 'sanitize_text_field', self::lines( $s['summary_skip'] ) ) ) );
		// Step aside on addresses another plugin or a real file already answers.
		$elsewhere          = TextTwin_Conflicts::handled_elsewhere();
		$s['index_owner']   = isset( $elsewhere['llms.txt'] ) ? (string) $elsewhere['llms.txt'] : '';
		$s['full_owner']    = isset( $elsewhere['llms-full.txt'] ) ? (string) $elsewhere['llms-full.txt'] : '';
		if ( '' !== $s['full_owner'] ) {
			$s['full_file'] = 0;
		}
		// Where TextTwin's own list lives: llms.txt itself, or its second address when another plugin owns llms.txt.
		$s['list_url']      = ( '' === $s['index_owner'] ) ? home_url( '/llms.txt' ) : home_url( '/' . $s['guides_dir'] . '.txt' );
		self::$cache        = $s;
		return $s;
	}

	public static function reset_cache() {
		self::$cache = null;
		if ( class_exists( 'TextTwin_Conflicts' ) ) {
			TextTwin_Conflicts::reset();
		}
	}

	public static function clean_dir( $dir ) {
		$dir      = sanitize_title( (string) $dir );
		$reserved = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'comments', 'page', 'search', 'author', 'embed' );
		return ( '' === $dir || in_array( $dir, $reserved, true ) ) ? 'llms-guides' : $dir;
	}

	/**
	 * Lines of a textarea, trimmed, empties removed. Also accepts an already
	 * cleaned list, because WordPress runs this callback a second time on the
	 * first save and on every update_option() call.
	 */
	private static function lines( $value ) {
		if ( is_array( $value ) ) {
			$items = array();
			foreach ( $value as $item ) {
				$items[] = is_array( $item ) ? implode( ' | ', array_map( 'strval', $item ) ) : (string) $item;
			}
		} else {
			$items = preg_split( '/\r\n|\r|\n/', (string) $value );
			$items = is_array( $items ) ? $items : array();
		}
		$out = array();
		foreach ( $items as $line ) {
			$line = trim( $line, " \t\n\r\0\x0B" );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/** Sanitize callback: only the three choices on the settings page are stored. */
	public static function sanitize( $in ) {
		$in    = is_array( $in ) ? $in : array();
		$types = array();
		foreach ( isset( $in['post_types'] ) ? (array) $in['post_types'] : array() as $type ) {
			$type = sanitize_key( $type );
			if ( post_type_exists( $type ) && ! in_array( $type, $types, true ) ) {
				$types[] = $type;
			}
		}
		if ( ! $types ) {
			if ( function_exists( 'add_settings_error' ) ) {
				add_settings_error( self::OPTION, 'texttwin_no_types', __( 'Choose at least one type of content. Your previous choice was kept.', 'texttwin' ) );
			}
			$types = self::get()['post_types'];
		}
		return array(
			'enabled'    => empty( $in['enabled'] ) ? 0 : 1,
			'post_types' => $types,
			'summary'    => isset( $in['summary'] ) ? sanitize_text_field( $in['summary'] ) : '',
		);
	}
}
