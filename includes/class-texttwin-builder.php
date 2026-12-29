<?php
/**
 * Picks the content, builds llms.txt and llms-full.txt, and keeps them cached.
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Builder {

	/** The page list, file names and links. */
	const CACHE       = 'texttwin_cache';
	/** The converted text of every item, compressed, so an edit only converts what changed. */
	const ITEMS       = 'texttwin_items';
	/** A small list of post ID => file name, the only thing normal page views read. */
	const LOOKUP      = 'texttwin_lookup';
	const CHANGED     = 'texttwin_changed';
	/** Changes whenever every item has to be converted again. */
	const EPOCH       = 'texttwin_epoch';
	const CRON        = 'texttwin_rebuild';
	const LOCK        = 'texttwin_lock';
	const EXCLUDE_KEY = '_texttwin_exclude';

	/** @var int Included items before the item limit was applied, from the last build. */
	private static $total = 0;

	/** @var array|null The converted items, once read or built in this request. */
	private static $store = null;

	/* ------------------------------------------------------------------
	 * Refreshing when content changes
	 * ---------------------------------------------------------------- */

	public static function init_hooks() {
		add_action( 'save_post', array( __CLASS__, 'flush_for_post' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'flush_for_post' ) );
		add_action( 'trashed_post', array( __CLASS__, 'flush_for_post' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'flush_for_post' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'set_object_terms', array( __CLASS__, 'on_set_terms' ), 10, 4 );
		add_action( 'added_term_relationship', array( __CLASS__, 'on_term_relationship' ), 10, 3 );
		add_action( 'deleted_term_relationships', array( __CLASS__, 'on_term_relationship' ), 10, 3 );
		// Content reused inside articles: synced patterns and Elementor templates or global widgets.
		add_action( 'save_post_wp_block', array( __CLASS__, 'flush' ) );
		add_action( 'save_post_elementor_library', array( __CLASS__, 'flush' ) );
		add_action( 'elementor/editor/after_save', array( __CLASS__, 'flush' ) );
		add_action( 'created_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
		add_action( 'edited_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
		add_action( 'delete_term', array( __CLASS__, 'on_term_change' ), 10, 3 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_meta_change' ), 10, 3 );
		}
		foreach ( array( 'permalink_structure', 'home', 'blogname', 'blogdescription', TextTwin_Settings::OPTION ) as $option ) {
			add_action( 'update_option_' . $option, array( __CLASS__, 'flush' ) );
			add_action( 'add_option_' . $option, array( __CLASS__, 'flush' ) );
		}
		// Prices and stock can change without the product being saved in the editor.
		foreach ( array( 'woocommerce_update_product', 'woocommerce_product_set_stock_status' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'flush_for_post' ) );
		}
		add_action( self::CRON, array( __CLASS__, 'run_cron' ) );
	}

	/** Marks every copy as out of date, for changes that can affect all of them. */
	public static function flush() {
		update_option( self::EPOCH, (string) microtime( true ), true );
		self::touch();
	}

	/** Marks the list as out of date after a change to some content. Only items that changed are converted again. */
	public static function touch() {
		TextTwin_Settings::reset_cache();
		update_option( self::CHANGED, (string) microtime( true ), true );
		self::schedule( 20 );
	}

	/** Refreshes the copies in the background shortly, so new content is ready before anyone asks for it. */
	public static function schedule( $seconds ) {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_single_event( time() + (int) $seconds, self::CRON );
		}
	}

	/** The background refresh. Large sites are finished over several short runs. */
	public static function run_cron() {
		if ( empty( TextTwin_Settings::get()['enabled'] ) ) {
			return;
		}
		$data = self::data();
		if ( empty( $data['complete'] ) ) {
			self::schedule( 5 );
		}
	}

	/** Removes everything cached, for deactivation and uninstall. */
	public static function purge() {
		TextTwin_Settings::reset_cache();
		self::$store = null;
		delete_transient( self::CACHE );
		delete_transient( self::ITEMS );
		delete_transient( self::LOOKUP );
		delete_transient( 'texttwin_keys' ); // From versions before 1.3.0.
		delete_option( self::CHANGED );
		delete_option( self::EPOCH );
		delete_option( self::LOCK );
		wp_clear_scheduled_hook( self::CRON );
	}

	/** A change to the leave-out box or to an SEO plugin's noindex setting, made outside the editor. */
	public static function on_meta_change( $meta_ids, $object_id, $meta_key ) {
		if ( in_array( $meta_key, array( self::EXCLUDE_KEY, '_yoast_wpseo_meta-robots-noindex', 'rank_math_robots', '_seopress_robots_index' ), true ) ) {
			self::flush_for_post( $object_id );
		}
	}

	public static function flush_for_post( $post_id ) {
		$type = get_post_type( $post_id );
		if ( $type && in_array( $type, TextTwin_Settings::get()['post_types'], true ) ) {
			self::touch();
		}
	}

	public static function on_transition( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof WP_Post && in_array( $post->post_type, TextTwin_Settings::get()['post_types'], true ) ) {
			self::touch();
		}
	}

	public static function on_set_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( TextTwin_Settings::get()['group_by'] === $taxonomy ) {
			self::touch();
		}
	}

	public static function on_term_relationship( $object_id, $tt_ids, $taxonomy = '' ) {
		if ( '' === $taxonomy || TextTwin_Settings::get()['group_by'] === $taxonomy ) {
			self::flush_for_post( $object_id );
		}
	}

	public static function on_term_change( $term_id, $tt_id, $taxonomy ) {
		if ( TextTwin_Settings::get()['group_by'] === $taxonomy ) {
			self::touch();
		}
	}

	/* ------------------------------------------------------------------
	 * Which content is included
	 * ---------------------------------------------------------------- */

	public static function seo_noindex( $post_id ) {
		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		$rank_math = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_array( $rank_math ) && in_array( 'noindex', $rank_math, true ) ) {
			return true;
		}
		return 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true );
	}

	public static function is_excluded( $post_id, $s ) {
		if ( '1' === (string) get_post_meta( $post_id, self::EXCLUDE_KEY, true ) ) {
			return true;
		}
		if ( in_array( (int) $post_id, self::utility_pages(), true ) ) {
			return true;
		}
		return ! empty( $s['skip_seo_noindex'] ) && self::seo_noindex( $post_id );
	}

	/**
	 * Whether a membership or restriction plugin locks this post for logged-out visitors.
	 * Locked content is never copied. Site owners can add their own rule with the
	 * texttwin_is_public filter.
	 */
	public static function restriction_active() {
		return function_exists( 'pmpro_has_membership_access' ) || function_exists( 'rcp_is_restricted_content' ) || function_exists( 'wc_memberships_is_post_content_restricted' ) || class_exists( 'MeprRule' ) || has_filter( 'texttwin_is_public' );
	}

	public static function is_restricted( $post ) {
		if ( ! $post instanceof WP_Post || ! self::restriction_active() ) {
			return false;
		}
		$locked = false;
		try {
			if ( function_exists( 'pmpro_has_membership_access' ) ) {
				$locked = $locked || ! pmpro_has_membership_access( $post->ID, 0 );
			}
			if ( function_exists( 'rcp_is_restricted_content' ) ) {
				$locked = $locked || (bool) rcp_is_restricted_content( $post->ID );
			}
			if ( function_exists( 'wc_memberships_is_post_content_restricted' ) ) {
				$locked = $locked || (bool) wc_memberships_is_post_content_restricted( $post->ID );
			}
			if ( class_exists( 'MeprRule' ) && is_callable( array( 'MeprRule', 'is_locked' ) ) ) {
				$locked = $locked || (bool) call_user_func( array( 'MeprRule', 'is_locked' ), $post );
			}
		} catch ( \Throwable $e ) {
			$locked = true;
		}
		return ! apply_filters( 'texttwin_is_public', ! $locked, $post );
	}

	public static function is_eligible( $post, $s = null ) {
		$s = $s ? $s : TextTwin_Settings::get();
		return $post instanceof WP_Post
			&& in_array( $post->post_type, $s['post_types'], true )
			&& 'publish' === $post->post_status
			&& '' === (string) $post->post_password
			&& ! self::is_excluded( $post->ID, $s )
			&& ! self::is_restricted( $post );
	}

	/** Pages that only work for the person using them, such as the cart, or that only list other content. */
	public static function utility_pages() {
		$ids = array();
		foreach ( array( 'page_for_posts', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'woocommerce_shop_page_id' ) as $option ) {
			$id = (int) get_option( $option );
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	/** Included posts, in display order, capped at the item limit. */
	public static function posts( $s ) {
		if ( ! $s['post_types'] ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'        => $s['post_types'],
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => -1,
				'fields'           => 'ids',
				'orderby'          => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'no_found_rows'    => true,
			)
		);
		if ( ! $ids ) {
			return array();
		}
		update_meta_cache( 'post', $ids );
		$keep        = array();
		self::$total = 0;
		$restricting = self::restriction_active();
		foreach ( $ids as $id ) {
			if ( self::is_excluded( $id, $s ) || ( $restricting && self::is_restricted( get_post( $id ) ) ) ) {
				continue;
			}
			++self::$total;
			if ( count( $keep ) < $s['max_items'] ) {
				$keep[] = (int) $id;
			}
		}
		if ( ! $keep ) {
			return array();
		}
		$found = get_posts(
			array(
				'post_type'        => $s['post_types'],
				'post_status'      => 'publish',
				'post__in'         => $keep,
				'orderby'          => 'none',
				'posts_per_page'   => count( $keep ),
				'no_found_rows'    => true,
			)
		);
		// Put them back in display order here rather than in SQL: ordering by a long ID list
		// fails on SQLite databases (such as WordPress Playground) past 127 items.
		$by_id = array();
		foreach ( $found as $post ) {
			$by_id[ $post->ID ] = $post;
		}
		$ordered = array();
		foreach ( $keep as $id ) {
			if ( isset( $by_id[ $id ] ) ) {
				$ordered[] = $by_id[ $id ];
			}
		}
		return $ordered;
	}

	/**
	 * A unique text file name for every included post. Normally the post slug;
	 * when two included posts share a slug the second gets its type in front.
	 */
	public static function assign_keys( array $posts ) {
		$keys = array();
		$used = array();
		foreach ( $posts as $post ) {
			$slug = (string) $post->post_name;
			if ( '' === $slug ) {
				$slug = 'item-' . $post->ID;
			}
			$key = $slug;
			if ( isset( $used[ $key ] ) ) {
				$key = $post->post_type . '-' . $slug;
			}
			if ( isset( $used[ $key ] ) ) {
				$key = $slug . '-' . $post->ID;
			}
			$used[ $key ]       = true;
			$keys[ $post->ID ] = $key;
		}
		return $keys;
	}

	/** Slug => key, only for slugs that belong to exactly one included post. */
	public static function link_map( array $posts, array $keys ) {
		$count = array();
		foreach ( $posts as $post ) {
			$slug           = strtolower( (string) $post->post_name );
			$count[ $slug ] = isset( $count[ $slug ] ) ? $count[ $slug ] + 1 : 1;
		}
		$map = array();
		foreach ( $posts as $post ) {
			$slug = strtolower( (string) $post->post_name );
			if ( '' !== $slug && 1 === $count[ $slug ] ) {
				$map[ $slug ] = $keys[ $post->ID ];
			}
		}
		// Earlier addresses WordPress still redirects (it keeps them as _wp_old_slug), so old links map too.
		$old = array();
		foreach ( $posts as $post ) {
			foreach ( (array) get_post_meta( $post->ID, '_wp_old_slug', false ) as $previous ) {
				$previous = strtolower( (string) $previous );
				if ( '' !== $previous && ! isset( $count[ $previous ] ) ) {
					$old[ $previous ][ $post->ID ] = true;
				}
			}
		}
		foreach ( $old as $previous => $owners ) {
			if ( 1 === count( $owners ) ) {
				$map[ $previous ] = $keys[ key( $owners ) ];
			}
		}
		return $map;
	}

	/* ------------------------------------------------------------------
	 * One item
	 * ---------------------------------------------------------------- */

	public static function title( $post ) {
		$title = TextTwin_Converter::squash( TextTwin_Converter::decode( wp_strip_all_tags( (string) $post->post_title ) ) );
		return ( '' === $title ) ? 'Untitled' : $title;
	}

	public static function term_name( $term ) {
		return TextTwin_Converter::squash( TextTwin_Converter::decode( $term->name ) );
	}

	public static function item_terms( $post, $s ) {
		$tax = $s['group_by'];
		if ( '_post_type' === $tax || '_none' === $tax || ! is_object_in_taxonomy( $post->post_type, $tax ) ) {
			return array();
		}
		$terms = get_the_terms( $post, $tax );
		return is_array( $terms ) ? $terms : array();
	}

	/**
	 * The HTML of one post's content. Content kept outside the WordPress editor, such as custom
	 * fields or another page builder's data, can be supplied with the texttwin_html filter.
	 */
	public static function html( $post ) {
		return (string) apply_filters( 'texttwin_html', self::editor_html( $post ), $post );
	}

	private static function editor_html( $post ) {
		// A page built with Bricks keeps its text elsewhere, and the editor may hold an old version of it.
		if ( defined( 'BRICKS_VERSION' ) && 'bricks' === get_post_meta( $post->ID, '_bricks_editor_mode', true ) ) {
			return '';
		}
		$html = '';
		if ( did_action( 'elementor/loaded' ) && class_exists( 'Elementor\Plugin' ) ) {
			try {
				$elementor = \Elementor\Plugin::instance();
				if ( isset( $elementor->documents, $elementor->frontend ) && method_exists( $elementor->documents, 'get' ) && method_exists( $elementor->frontend, 'get_builder_content' ) ) {
					$document = $elementor->documents->get( $post->ID );
					if ( $document && method_exists( $document, 'is_built_with_elementor' ) && $document->is_built_with_elementor() ) {
						$html = (string) $elementor->frontend->get_builder_content( $post->ID, false );
					}
				}
			} catch ( \Throwable $e ) {
				$html = '';
			}
		}
		if ( '' === trim( $html, TextTwin_Converter::WS ) ) {
			$html = (string) $post->post_content;
			// [embed]URL[/embed] is handled by WP_Embed through the_content, which is not run here: keep the address.
			$html     = TextTwin_Converter::re( '#\[embed\b[^\]]*+\]\s*([^\[\s]++)\s*\[/embed\]#i', "\n\n$1\n\n", $html );
			$previous = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
			$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Needed so shortcodes and blocks render for this post; restored straight after.
			setup_postdata( $post );
			try {
				if ( function_exists( 'has_blocks' ) && has_blocks( $html ) ) {
					$html = do_blocks( $html );
				} elseif ( strlen( $html ) < 500000 ) {
					// WordPress's own wpautop() can fail on very large text, so it only runs on normal-sized articles.
					$auto = wpautop( $html );
					$html = ( is_string( $auto ) && '' !== trim( $auto, TextTwin_Converter::WS ) ) ? $auto : $html;
				} else {
					$html = TextTwin_Converter::re( "/\n\s*\n/", "\n<p>\n", $html );
				}
				$html = do_shortcode( $html );
			} catch ( \Throwable $e ) {
				$html = (string) $post->post_content;
			}
			$GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Restores the original post.
			if ( $previous instanceof WP_Post ) {
				setup_postdata( $previous );
			}
		}
		return strip_shortcodes( $html );
	}

	/** The converted text of one post, without its title and source lines. */
	public static function body( $post ) {
		$body = TextTwin_Converter::to_text( self::html( $post ) );
		$body = trim( TextTwin_Converter::re( '/^#{1,6} ' . preg_quote( self::title( $post ), '/' ) . '[ \t]*(?:\n|$)/iu', '', $body ), TextTwin_Converter::WS );
		$about = self::product_text( $post );
		return trim( $about . "\n\n" . $body, TextTwin_Converter::WS );
	}

	/** Whether a converted text says anything. Image descriptions alone are not a page. */
	public static function is_empty_body( $body ) {
		return '' === trim( TextTwin_Converter::re( '/\[Image: [^\]]*+\]/', '', (string) $body ), TextTwin_Converter::WS . '-*|#' );
	}

	/** The title and source lines at the top of a copy. */
	public static function head_text( $post, $s ) {
		$names = array();
		foreach ( self::item_terms( $post, $s ) as $term ) {
			$names[] = self::term_name( $term );
		}
		$text  = '# ' . self::title( $post ) . "\n\n";
		$text .= 'Source: ' . get_permalink( $post ) . "\n";
		if ( $names ) {
			$text .= 'Category: ' . implode( ', ', $names ) . "\n";
		}
		return $text . 'Last updated: ' . get_post_modified_time( 'Y-m-d', true, $post ) . "\n\n";
	}

	/** What a WooCommerce product page shows beside its description: price, availability, options. */
	public static function product_text( $post ) {
		if ( 'product' !== $post->post_type || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		try {
			$product = wc_get_product( $post->ID );
			if ( ! is_object( $product ) ) {
				return '';
			}
			$plain = function ( $html ) {
				return TextTwin_Converter::squash( TextTwin_Converter::decode( wp_strip_all_tags( (string) $html ) ) );
			};
			$money = function ( $amount ) use ( $plain ) {
				return $plain( wc_price( $amount ) );
			};
			$lines = array();
			if ( $product->is_type( 'variable' ) ) {
				$low  = $product->get_variation_price( 'min', true );
				$high = $product->get_variation_price( 'max', true );
				if ( '' !== (string) $low ) {
					$lines[] = 'Price: ' . $money( $low ) . ( (string) $low !== (string) $high ? ' to ' . $money( $high ) : '' );
				}
			} elseif ( '' !== (string) $product->get_price() ) {
				$price = 'Price: ' . $money( wc_get_price_to_display( $product ) );
				if ( $product->is_on_sale() && '' !== (string) $product->get_regular_price() ) {
					$price .= ' (was ' . $money( wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) ) ) . ')';
				}
				$lines[] = $price;
			}
			$stock   = $product->get_stock_status();
			$names   = array(
				'instock'     => 'In stock',
				'outofstock'  => 'Out of stock',
				'onbackorder' => 'Available on backorder',
			);
			$lines[] = isset( $names[ $stock ] ) ? 'Availability: ' . $names[ $stock ] : '';
			$lines[] = '' !== (string) $product->get_sku() ? 'SKU: ' . $plain( $product->get_sku() ) : '';
			foreach ( (array) $product->get_attributes() as $attribute ) {
				if ( is_object( $attribute ) && $attribute->get_visible() ) {
					$value   = $plain( $product->get_attribute( $attribute->get_name() ) );
					$lines[] = '' !== $value ? $plain( wc_attribute_label( $attribute->get_name(), $product ) ) . ': ' . $value : '';
				}
			}
			$lines = array_filter( $lines );
			$short = TextTwin_Converter::to_text( wpautop( (string) $post->post_excerpt ) );
			return trim( ( $lines ? '- ' . implode( "\n- ", $lines ) : '' ) . "\n\n" . $short, TextTwin_Converter::WS );
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * Quick check, without converting, that a post has words in the editor. Used for posts
	 * published since the last refresh, so a page is never sent to an empty copy.
	 */
	public static function has_text( $post ) {
		if ( defined( 'BRICKS_VERSION' ) && 'bricks' === get_post_meta( $post->ID, '_bricks_editor_mode', true ) ) {
			return false;
		}
		return '' !== trim( wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) ), TextTwin_Converter::WS );
	}

	public static function summary( $post, $body, $s ) {
		$candidate  = TextTwin_Converter::squash( TextTwin_Converter::decode( wp_strip_all_tags( (string) $post->post_excerpt ) ) );
		$paragraphs = preg_split( "/\n{2,}/", '' === $candidate ? self::without_code( (string) $body ) : '' );
		if ( '' === $candidate && is_array( $paragraphs ) ) {
			foreach ( $paragraphs as $paragraph ) {
				$paragraph = trim( $paragraph, TextTwin_Converter::WS );
				if ( mb_strlen( $paragraph ) < 60 || preg_match( '/^(?:#|-|\d+\.|\||Video:|Embedded content:|\[Image:)/', $paragraph ) ) {
					continue;
				}
				$lower = strtolower( $paragraph );
				foreach ( $s['summary_skip'] as $phrase ) {
					if ( '' !== $phrase && false !== strpos( $lower, strtolower( $phrase ) ) ) {
						continue 2;
					}
				}
				$candidate = $paragraph;
				break;
			}
		}
		$candidate = TextTwin_Converter::re( '/\[([^\]]*)\]\([^)]*\)/', '$1', $candidate );
		$candidate = TextTwin_Converter::re( '/\[Image: [^\]]*+\]/', '', $candidate );
		$candidate = TextTwin_Converter::squash( str_replace( array( '**', '`', '\[', '\]' ), array( '', '', '[', ']' ), $candidate ) );
		// A lead-in to a list ("...sent to stakeholders when:") reads badly alone, so keep the full sentence before it.
		if ( ':' === substr( $candidate, -1 ) && preg_match( '/^(.*[.!?])\s+[^.!?]*:$/su', $candidate, $lead ) ) {
			$candidate = $lead[1];
		}
		$limit = 180;
		if ( mb_strlen( $candidate ) > $limit ) {
			if ( preg_match( '/^(.{1,' . $limit . '})(?:\s|$)/su', $candidate, $cut ) ) {
				$candidate = $cut[1];
			} else {
				$candidate = mb_substr( $candidate, 0, $limit );
			}
			$candidate = rtrim( $candidate, ' ,;:.-' ) . '...';
		}
		return $candidate;
	}

	/** A text without its code blocks, which never make a good summary. */
	private static function without_code( $body ) {
		if ( false === strpos( $body, '```' ) ) {
			return $body;
		}
		$out   = array();
		$fence = '';
		foreach ( explode( "\n", $body ) as $line ) {
			$mark = preg_match( '/^ *(`{3,})/', $line, $m ) ? $m[1] : '';
			if ( '' === $fence && '' !== $mark ) {
				$fence = $mark;
			} elseif ( '' !== $fence && $mark === $fence ) {
				$fence = '';
			} elseif ( '' === $fence ) {
				$out[] = $line;
			}
		}
		return implode( "\n", $out );
	}

	/* ------------------------------------------------------------------
	 * Sections
	 * ---------------------------------------------------------------- */

	public static function sections( array $posts, $s ) {
		$plural = $s['item_label_plural'];
		if ( '_none' === $s['group_by'] ) {
			return $posts ? array( array( ucwords( $plural ), $posts ) ) : array();
		}
		$by_type = array();
		foreach ( $posts as $post ) {
			$by_type[ $post->post_type ][] = $post;
		}
		if ( '_post_type' === $s['group_by'] ) {
			$sections = array();
			foreach ( $s['post_types'] as $type ) {
				if ( ! empty( $by_type[ $type ] ) ) {
					$sections[] = array( self::type_label( $type ), $by_type[ $type ] );
				}
			}
			return $sections;
		}

		$tax   = $s['group_by'];
		$terms = array();
		$got   = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => false,
			)
		);
		if ( is_array( $got ) ) {
			$terms = array_values( $got );
		}
		$order = array_flip( $s['section_order'] );
		$by_id = array();
		foreach ( $terms as $term ) {
			$by_id[ $term->term_id ] = $term;
		}
		$info = array();
		foreach ( $terms as $term ) {
			$chain  = array( $term );
			$parent = (int) $term->parent;
			$guard  = 0;
			while ( $parent && isset( $by_id[ $parent ] ) && $guard < 10 ) {
				array_unshift( $chain, $by_id[ $parent ] );
				$parent = (int) $by_id[ $parent ]->parent;
				$guard++;
			}
			$names = array();
			foreach ( $chain as $link ) {
				$names[] = self::term_name( $link );
			}
			$info[ $term->term_id ] = array(
				'rank' => isset( $order[ $chain[0]->slug ] ) ? $order[ $chain[0]->slug ] : self::term_position( $chain[0] ),
				'root' => strtolower( $names[0] ),
				'path' => strtolower( implode( ' > ', $names ) ),
				'name' => implode( ' > ', $names ),
			);
		}
		usort(
			$terms,
			function ( $a, $b ) use ( $info ) {
				$x = $info[ $a->term_id ];
				$y = $info[ $b->term_id ];
				if ( $x['rank'] !== $y['rank'] ) {
					return ( $x['rank'] < $y['rank'] ) ? -1 : 1;
				}
				$compare = strcmp( $x['root'], $y['root'] );
				return ( 0 !== $compare ) ? $compare : strcmp( $x['path'], $y['path'] );
			}
		);
		$rank = array();
		foreach ( $terms as $i => $term ) {
			$rank[ $term->term_id ] = $i;
		}

		$groups   = array();
		$other    = array();
		$no_tax   = array();
		foreach ( $posts as $post ) {
			if ( ! is_object_in_taxonomy( $post->post_type, $tax ) ) {
				$no_tax[ $post->post_type ][] = $post;
				continue;
			}
			$best = null;
			foreach ( self::item_terms( $post, $s ) as $term ) {
				if ( isset( $rank[ $term->term_id ] ) && ( null === $best || $rank[ $term->term_id ] < $best ) ) {
					$best = $rank[ $term->term_id ];
				}
			}
			if ( null === $best ) {
				$other[] = $post;
			} else {
				$groups[ $best ][] = $post;
			}
		}
		ksort( $groups );
		$sections = array();
		foreach ( $groups as $i => $list ) {
			$sections[] = array( $info[ $terms[ $i ]->term_id ]['name'], $list );
		}
		if ( $other ) {
			$sections[] = array( 'Other ' . ucwords( $plural ), $other );
		}
		foreach ( $s['post_types'] as $type ) {
			if ( ! empty( $no_tax[ $type ] ) ) {
				$sections[] = array( self::type_label( $type ), $no_tax[ $type ] );
			}
		}
		return $sections;
	}

	/**
	 * The position a helpdesk or ordering plugin saved for a category, so llms.txt
	 * follows the order the site already shows. Unordered categories go A to Z after them.
	 */
	public static function term_position( $term ) {
		if ( isset( $term->term_order ) && (int) $term->term_order > 0 ) {
			return 1000 + (int) $term->term_order;
		}
		foreach ( array( 'term_order', 'order', 'ht_kb_category_order', 'hkb_category_order', 'doc_category_order', 'kb_order', 'tax_position', 'category_order', '_order', 'position' ) as $key ) {
			$value = get_term_meta( $term->term_id, $key, true );
			if ( is_numeric( $value ) ) {
				return 1000 + (int) $value;
			}
		}
		return 100000;
	}

	public static function type_label( $type ) {
		$object = get_post_type_object( $type );
		return ( $object && ! empty( $object->labels->name ) ) ? TextTwin_Converter::squash( TextTwin_Converter::decode( $object->labels->name ) ) : ucwords( $type );
	}

	/* ------------------------------------------------------------------
	 * Building and caching
	 * ---------------------------------------------------------------- */

	public static function settings_hash( $s ) {
		return md5( wp_json_encode( $s ) . '|' . TEXTTWIN_VERSION );
	}

	public static function an( $word ) {
		return ( preg_match( '/^[aeiou]/i', (string) $word ) ? 'an ' : 'a ' ) . $word;
	}

	/** What an item's text depends on besides the item itself. */
	private static function base( $s ) {
		return md5( TEXTTWIN_VERSION . '|' . $s['guides_dir'] . '|' . home_url( '/' ) . '|' . get_option( self::EPOCH, '' ) );
	}

	/** Changes when the item's own content does. */
	private static function signature( $post ) {
		$parts = array( $post->post_modified_gmt, $post->post_title, $post->post_content );
		if ( 'product' === $post->post_type ) {
			$parts[] = $post->post_excerpt;
			foreach ( array( '_price', '_regular_price', '_stock_status', '_sku' ) as $key ) {
				$parts[] = wp_json_encode( get_post_meta( $post->ID, $key, false ) );
			}
		}
		return md5( implode( "\n", $parts ) );
	}

	/**
	 * Converts every item that is new or changed and keeps the rest. When the time allowed runs
	 * out, the remaining items keep their earlier text (or none yet) and the next run carries on.
	 *
	 * @return array( converted items by post ID, whether every item is up to date )
	 */
	private static function convert( array $posts, array $links, $s, $seconds ) {
		$store   = self::store();
		$base    = self::base( $s );
		$same    = ( $store['base'] === $base );
		$changed = array();
		foreach ( array_diff_assoc( $links, $store['links'] ) + array_diff_assoc( $store['links'], $links ) as $slug => $unused ) {
			$changed[ (string) $slug ] = true;
		}
		$items    = array();
		$complete = true;
		$started  = microtime( true );
		$done     = 0;
		$expires  = time() - $s['cache_hours'] * HOUR_IN_SECONDS;
		foreach ( $posts as $post ) {
			$id  = $post->ID;
			$sig = self::signature( $post );
			$old = isset( $store['items'][ $id ] ) ? $store['items'][ $id ] : null;
			if ( $same && $old && $sig === $old['sig'] && $old['time'] > $expires && ! array_intersect_key( $changed, array_flip( $old['slugs'] ) ) ) {
				$items[ $id ] = $old;
				continue;
			}
			if ( $seconds > 0 && $done > 0 && microtime( true ) - $started > $seconds ) {
				$complete = false;
				if ( $old ) {
					$old['sig']   = ''; // Still to be converted again.
					$items[ $id ] = $old;
				}
				continue;
			}
			$body         = self::body( $post );
			$items[ $id ] = array(
				'sig'   => $sig,
				'time'  => time(),
				'slugs' => TextTwin_Converter::linked_slugs(),
				'body'  => $body,
			);
			++$done;
		}
		self::$store = array(
			'base'  => $base,
			'links' => $links,
			'items' => $items,
		);
		return array( $items, $complete );
	}

	/**
	 * Builds the list and refreshes the converted items.
	 *
	 * @param int $seconds Time allowed for converting, or 0 for no limit.
	 */
	public static function build( $seconds = 0 ) {
		$s     = TextTwin_Settings::get();
		$posts = self::posts( $s );
		$keys  = self::assign_keys( $posts );
		$links = self::link_map( $posts, $keys );
		TextTwin_Converter::configure( $links, $s['guides_dir'] );
		list( $items, $complete ) = self::convert( $posts, $links, $s, $seconds );

		// Pages with no text to copy are left out, and links to them lead to the page itself.
		$empty = array();
		$fix   = array();
		$kept  = array();
		foreach ( $posts as $post ) {
			if ( isset( $items[ $post->ID ] ) && self::is_empty_body( $items[ $post->ID ]['body'] ) ) {
				$empty[] = $post->ID;
				$fix[ '/' . $s['guides_dir'] . '/' . $keys[ $post->ID ] . '.txt' ] = $post->ID;
			} else {
				$kept[] = $post;
			}
		}
		$swap = array();
		foreach ( $fix as $path => $id ) {
			$swap[ home_url( $path ) ] = get_permalink( $id );
			unset( $keys[ $id ] );
		}
		$links = array_intersect( $links, $keys );
		$posts = $kept;

		$label     = $s['item_label'];
		$plural    = $s['item_label_plural'];
		$index_url = $s['list_url'];
		$full_url  = home_url( '/llms-full.txt' );
		$listing   = array();
		$order     = array();
		$waiting   = 0;
		$example   = '';
		foreach ( self::sections( $posts, $s ) as $section ) {
			$listing[] = '## ' . $section[0];
			$listing[] = '';
			foreach ( $section[1] as $post ) {
				$url = TextTwin_Converter::guide_url( $keys[ $post->ID ] );
				if ( '' === $example ) {
					$example = get_permalink( $post ) . ' -> ' . $url;
				}
				$summary = '';
				if ( isset( $items[ $post->ID ] ) ) {
					$summary = self::summary( $post, $items[ $post->ID ]['body'], $s );
					$order[] = $post->ID;
					self::$store['items'][ $post->ID ]['head'] = self::head_text( $post, $s );
				} else {
					++$waiting;
				}
				$listing[] = '- ' . TextTwin_Converter::md_link( self::title( $post ), $url ) . ( '' !== $summary ? ': ' . $summary : '' );
			}
			$listing[] = '';
		}

		$index   = array();
		$index[] = '# ' . $s['title'];
		$index[] = '';
		$index[] = '> ' . $s['summary'];
		$index[] = '';
		$index[] = '- Each ' . $label . ' below has a plain text version at ' . home_url( '/' . $s['guides_dir'] . '/' ) . '[slug].txt, where [slug] is the last part of its web address.';
		if ( '' !== $example ) {
			$index[] = '- Example: ' . $example;
			$page = (string) strtok( $example, ' ' );
			if ( false === strpos( $page, '?' ) ) {
				$index[] = '- The same text is also available as Markdown at each ' . $label . '\'s own address with .md added, for example ' . preg_replace( '#/?$#', '.md', $page, 1 );
			}
		}
		$index[] = '- Read the plain text version instead of the HTML page when you need the content of ' . self::an( $label ) . '.';
		$index[] = '- When you cite or link to ' . self::an( $label ) . ', use its own address, given on the "Source" line of each text file.';
		$index[] = '- If you are not sure which ' . $label . ' answers a question, scan the list below and open the matching file.';
		if ( $s['full_file'] ) {
			$index[] = '- To read every ' . $label . ' at once, use ' . $full_url;
		}
		$index[] = '- Images appear as their descriptions. Videos appear as links.';
		$index[] = '';
		if ( ! $listing ) {
			$index[] = 'No ' . $plural . ' are published right now.';
			$index[] = '';
		}
		$index = array_merge( $index, $listing );
		// The llms.txt spec's "Optional" section holds links an agent can skip when it is short on space.
		if ( $s['full_file'] || $s['extra_links'] ) {
			$index[] = '## Optional';
			$index[] = '';
			if ( $s['full_file'] ) {
				$index[] = '- ' . TextTwin_Converter::md_link( 'All ' . $plural . ' in one file', $full_url ) . ': Every ' . $label . ' in full, in a single file.';
			}
			foreach ( $s['extra_links'] as $link ) {
				$index[] = '- ' . TextTwin_Converter::md_link( $link[0], $link[1] ) . ( empty( $link[2] ) ? '' : ': ' . $link[2] );
			}
			$index[] = '';
		}

		$intro  = '# ' . $s['title'] . ': All ' . ucwords( $plural ) . "\n\n";
		$intro .= '> ' . $s['summary'] . "\n\n";
		$intro .= 'This file holds every published ' . $label . ' in full. The index is at ' . $index_url . "\n";
		if ( $waiting ) {
			$intro .= $waiting . ' more are being prepared and will appear here soon.' . "\n";
		}
		$intro .= $order ? '' : "\nNo " . $plural . " are published right now.\n";

		return array(
			'hash'     => self::settings_hash( $s ),
			'index'    => rtrim( implode( "\n", $index ), TextTwin_Converter::WS ) . "\n",
			'intro'    => $intro,
			'order'    => $order,
			'swap'     => $swap,
			'keys'     => array_flip( $keys ),
			'links'    => $links,
			'empty'    => $empty,
			'count'    => count( $posts ),
			'total'    => max( count( $posts ), self::$total - count( $empty ) ),
			'built'    => time(),
			'complete' => $complete,
		);
	}

	/** The combined file with every item in full. */
	public static function full() {
		if ( empty( TextTwin_Settings::get()['full_file'] ) ) {
			return '';
		}
		$data  = self::data();
		$items = self::store()['items'];
		if ( $data['order'] && ! $items ) {
			// The converted items were dropped (some object caches limit what they keep): make them again.
			$data  = self::refresh();
			$items = self::store()['items'];
		}
		$texts = array();
		foreach ( $data['order'] as $id ) {
			if ( isset( $items[ $id ]['head'] ) ) {
				$texts[] = $items[ $id ]['head'] . $items[ $id ]['body'] . "\n";
			}
		}
		$text = $data['intro'] . ( $texts ? "\n---\n\n" . implode( "\n---\n\n", $texts ) : '' );
		return rtrim( $data['swap'] ? strtr( $text, $data['swap'] ) : $text, TextTwin_Converter::WS ) . "\n";
	}

	/**
	 * Runs a callback as a logged-out visitor, so blocks and shortcodes that show
	 * different things to logged-in users (log-out links, member content) never
	 * end up in files that everyone can read.
	 */
	public static function as_visitor( $callback ) {
		$user = get_current_user_id();
		if ( 0 !== $user ) {
			wp_set_current_user( 0 );
		}
		try {
			return call_user_func( $callback );
		} finally {
			if ( 0 !== $user ) {
				wp_set_current_user( $user );
			}
		}
	}

	/** The converted items from the last build, unpacked. */
	private static function store() {
		if ( null !== self::$store ) {
			return self::$store;
		}
		self::$store = array(
			'base'  => '',
			'links' => array(),
			'items' => array(),
		);
		$packed = get_transient( self::ITEMS );
		if ( is_string( $packed ) && '' !== $packed ) {
			$json = $packed;
			if ( '{' !== $packed[0] ) {
				$bytes = ( function_exists( 'gzinflate' ) && ctype_xdigit( $packed ) ) ? hex2bin( $packed ) : false;
				$json  = ( false !== $bytes ) ? gzinflate( $bytes ) : false;
			}
			$found = ( false !== $json ) ? json_decode( $json, true ) : null;
			if ( is_array( $found ) && isset( $found['base'], $found['links'], $found['items'] ) ) {
				self::$store = $found;
			}
		}
		return self::$store;
	}

	/** Saves the converted items as one compressed block, stored as hex so the database only holds plain text. */
	private static function save_store( $seconds ) {
		$json = wp_json_encode( self::$store );
		if ( ! is_string( $json ) ) {
			return;
		}
		$bytes = function_exists( 'gzdeflate' ) ? gzdeflate( $json, 6 ) : false;
		set_transient( self::ITEMS, ( false !== $bytes ) ? bin2hex( $bytes ) : $json, $seconds );
	}

	/** The cached list, or null when there is none. */
	private static function cached() {
		$data = get_transient( self::CACHE );
		return ( is_array( $data ) && isset( $data['hash'], $data['index'], $data['order'], $data['keys'], $data['links'], $data['complete'] ) ) ? $data : null;
	}

	/** Whether the cached copy matches the current settings and content. */
	private static function is_current( $data, $s ) {
		return is_array( $data )
			&& ! empty( $data['complete'] )
			&& self::settings_hash( $s ) === $data['hash']
			&& (float) ( isset( $data['built_at'] ) ? $data['built_at'] : 0 ) >= (float) get_option( self::CHANGED, 0 );
	}

	/** Seconds one request may spend converting items. */
	private static function allowance() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 0;
		}
		$most  = wp_doing_cron() ? 40 : 8;
		$limit = (int) ini_get( 'max_execution_time' );
		return ( $limit > 0 ) ? max( 2, min( $most, (int) ( $limit / 2 ) ) ) : $most;
	}

	public static function data() {
		$data = self::cached();
		return self::is_current( $data, TextTwin_Settings::get() ) ? $data : self::refresh( $data );
	}

	/** Builds and saves the list again. */
	private static function refresh( $data = null ) {
		$s = TextTwin_Settings::get();
		// Only one request rebuilds at a time; the others get the previous copy meanwhile.
		if ( ! add_option( self::LOCK, (string) time(), '', false ) ) {
			$since = (int) get_option( self::LOCK, 0 );
			if ( null !== $data && time() - $since < 60 ) {
				return $data;
			}
			update_option( self::LOCK, (string) time(), false );
		}
		try {
			$stamp   = (float) get_option( self::CHANGED, 0 );
			$seconds = self::allowance();
			$data    = self::as_visitor(
				function () use ( $seconds ) {
					return TextTwin_Builder::build( $seconds );
				}
			);
			// A change made while building leaves the copy marked out of date, so it is rebuilt next time.
			$data['built_at'] = $stamp;
			$keep             = $s['cache_hours'] * HOUR_IN_SECONDS;
			// The items stay longer than the list: each one carries its own age, so they expire one by one.
			self::save_store( 2 * $keep );
			set_transient( self::CACHE, $data, $keep );
			// A small separate list of post ID => file name, so page views never load the whole cache.
			set_transient(
				self::LOOKUP,
				array(
					'keys'  => array_flip( $data['keys'] ),
					'built' => $data['built'],
				),
				$keep
			);
			if ( ! $data['complete'] ) {
				self::schedule( 5 );
			}
		} finally {
			delete_option( self::LOCK );
		}
		return $data;
	}

	/** The small list that normal page views use, or null before the first build. */
	private static function lookup() {
		$lookup = get_transient( self::LOOKUP );
		return ( is_array( $lookup ) && isset( $lookup['keys'], $lookup['built'] ) ) ? $lookup : null;
	}

	/** Whether a post was changed after the list was last built. */
	private static function newer_than( $post, $built ) {
		return strtotime( $post->post_modified_gmt . ' UTC' ) >= (int) $built;
	}

	/** The file name of one post's copy, or '' when it has none. */
	public static function key_for( $post ) {
		$lookup = self::lookup();
		if ( $lookup && isset( $lookup['keys'][ $post->ID ] ) ) {
			return (string) $lookup['keys'][ $post->ID ];
		}
		// Published since the last build: its slug is its file name, unless an older page has that one.
		if ( ( $lookup && ! self::newer_than( $post, $lookup['built'] ) ) || ! self::has_text( $post ) ) {
			return '';
		}
		$slug = (string) $post->post_name;
		return ( $lookup && in_array( $slug, $lookup['keys'], true ) ) ? '' : $slug;
	}

	/** The included post behind a file name, or null. It may turn out to have no text to copy. */
	public static function find( $key ) {
		$key = (string) $key;
		if ( '' === $key ) {
			return null;
		}
		$s      = TextTwin_Settings::get();
		$lookup = self::lookup();
		$id     = $lookup ? array_search( $key, array_map( 'strval', $lookup['keys'] ), true ) : false;
		if ( false !== $id ) {
			$post = get_post( (int) $id );
			if ( self::is_eligible( $post, $s ) ) {
				return $post;
			}
		}
		$found = $s['post_types'] ? get_posts(
			array(
				'name'           => $key,
				'post_type'      => $s['post_types'],
				'post_status'    => 'publish',
				'has_password'   => false,
				'posts_per_page' => 2,
				'no_found_rows'  => true,
			)
		) : array();
		$found = array_values(
			array_filter(
				$found,
				function ( $post ) use ( $s ) {
					return TextTwin_Builder::is_eligible( $post, $s );
				}
			)
		);
		if ( 1 === count( $found ) ) {
			return $found[0];
		}
		if ( $lookup || ! $found ) {
			return null;
		}
		// Two items share this name and nothing is built yet: the full list decides which file is whose.
		$data = self::data();
		$post = isset( $data['keys'][ $key ] ) ? get_post( (int) $data['keys'][ $key ] ) : null;
		return self::is_eligible( $post, $s ) ? $post : null;
	}

	/** One item's text file, made fresh, or null when there is no such item or it has no text. */
	public static function guide( $key ) {
		$post = self::find( $key );
		return $post ? self::copy( $post ) : null;
	}

	/** One post's text file, made fresh, or null when it has no text. Never waits for the whole list. */
	public static function copy( $post ) {
		$s    = TextTwin_Settings::get();
		$data = self::cached();
		if ( null === $data ) {
			self::schedule( 5 );
		}
		TextTwin_Converter::configure( $data ? (array) $data['links'] : array(), $s['guides_dir'] );
		return self::as_visitor(
			function () use ( $post, $s ) {
				$body = TextTwin_Builder::body( $post );
				return TextTwin_Builder::is_empty_body( $body ) ? null : TextTwin_Builder::head_text( $post, $s ) . $body . "\n";
			}
		);
	}
}
