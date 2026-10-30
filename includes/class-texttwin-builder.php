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

	const CACHE       = 'texttwin_cache';
	const KEYS        = 'texttwin_keys';
	const CHANGED     = 'texttwin_changed';
	const LOCK        = 'texttwin_lock';
	const EXCLUDE_KEY = '_texttwin_exclude';

	/** @var int Included items before the item limit was applied, from the last build. */
	private static $total = 0;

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
	}

	/** Marks the copies as out of date. The previous copy is still served while one rebuild runs. */
	public static function flush() {
		TextTwin_Settings::reset_cache();
		update_option( self::CHANGED, (string) microtime( true ), true );
	}

	/** Removes everything cached, for deactivation and uninstall. */
	public static function purge() {
		TextTwin_Settings::reset_cache();
		delete_transient( self::CACHE );
		delete_transient( self::KEYS );
		delete_option( self::CHANGED );
		delete_option( self::LOCK );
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
			self::flush();
		}
	}

	public static function on_transition( $new_status, $old_status, $post ) {
		if ( $new_status !== $old_status && $post instanceof WP_Post && in_array( $post->post_type, TextTwin_Settings::get()['post_types'], true ) ) {
			self::flush();
		}
	}

	public static function on_set_terms( $object_id, $terms, $tt_ids, $taxonomy ) {
		if ( TextTwin_Settings::get()['group_by'] === $taxonomy ) {
			self::flush();
		}
	}

	public static function on_term_relationship( $object_id, $tt_ids, $taxonomy = '' ) {
		if ( '' === $taxonomy || TextTwin_Settings::get()['group_by'] === $taxonomy ) {
			self::flush_for_post( $object_id );
		}
	}

	public static function on_term_change( $term_id, $tt_id, $taxonomy ) {
		if ( TextTwin_Settings::get()['group_by'] === $taxonomy ) {
			self::flush();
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

	public static function html( $post ) {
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

	public static function item( $post, $key, $s ) {
		$title = self::title( $post );
		$body  = TextTwin_Converter::to_text( self::html( $post ) );
		$body  = trim( TextTwin_Converter::re( '/^#{1,6} ' . preg_quote( $title, '/' ) . '[ \t]*(?:\n|$)/iu', '', $body ), TextTwin_Converter::WS );
		$names = array();
		foreach ( self::item_terms( $post, $s ) as $term ) {
			$names[] = self::term_name( $term );
		}
		$text  = '# ' . $title . "\n\n";
		$text .= 'Source: ' . get_permalink( $post ) . "\n";
		if ( $names ) {
			$text .= 'Category: ' . implode( ', ', $names ) . "\n";
		}
		$text .= 'Last updated: ' . get_post_modified_time( 'Y-m-d', true, $post ) . "\n\n";
		$text .= ( '' !== $body ) ? $body : sprintf( 'This %s has no text content yet. Open the source page to view it.', $s['item_label'] );
		return array(
			'title' => $title,
			'key'   => $key,
			'body'  => $body,
			'text'  => $text . "\n",
		);
	}

	public static function summary( $post, $body, $s ) {
		$candidate  = TextTwin_Converter::squash( TextTwin_Converter::decode( wp_strip_all_tags( (string) $post->post_excerpt ) ) );
		$paragraphs = preg_split( "/\n{2,}/", (string) $body );
		if ( '' === $candidate && is_array( $paragraphs ) ) {
			foreach ( $paragraphs as $paragraph ) {
				$paragraph = trim( $paragraph, TextTwin_Converter::WS );
				if ( mb_strlen( $paragraph ) < 60 || preg_match( '/^(?:#|-|\d+\.|\||Video:|Embedded content:)/', $paragraph ) ) {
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
		$candidate = TextTwin_Converter::squash( str_replace( array( '**', '\[', '\]' ), array( '', '[', ']' ), $candidate ) );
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

	public static function build() {
		$s     = TextTwin_Settings::get();
		$posts = self::posts( $s );
		$keys  = self::assign_keys( $posts );
		$links = self::link_map( $posts, $keys );
		TextTwin_Converter::configure( $links, $s['guides_dir'] );

		$label     = $s['item_label'];
		$plural    = $s['item_label_plural'];
		$index_url = $s['list_url'];
		$full_url  = home_url( '/llms-full.txt' );
		$listing   = array();
		$full      = array();
		$example   = '';
		foreach ( self::sections( $posts, $s ) as $section ) {
			$listing[] = '## ' . $section[0];
			$listing[] = '';
			foreach ( $section[1] as $post ) {
				$item = self::item( $post, $keys[ $post->ID ], $s );
				$url  = TextTwin_Converter::guide_url( $item['key'] );
				if ( '' === $example ) {
					$example = get_permalink( $post ) . ' -> ' . $url;
				}
				$full[]    = $item['text'];
				$summary   = self::summary( $post, $item['body'], $s );
				$listing[] = '- ' . TextTwin_Converter::md_link( $item['title'], $url ) . ( '' !== $summary ? ': ' . $summary : '' );
			}
			$listing[] = '';
		}

		$index   = array();
		$index[] = '# ' . $s['title'];
		$index[] = '';
		$index[] = '> ' . $s['summary'];
		$index[] = '';
		$index[] = '- Each ' . $label . ' has a plain text version at ' . home_url( '/' . $s['guides_dir'] . '/' ) . '[slug].txt, where [slug] is the last part of its web address.';
		if ( '' !== $example ) {
			$index[] = '- Example: ' . $example;
			$page = (string) strtok( $example, ' ' );
			if ( false === strpos( $page, '?' ) ) {
				$index[] = '- The same text is also available as Markdown at each ' . $label . '\'s own address with .md added, for example ' . preg_replace( '#/?$#', '.md', $page, 1 );
			}
		}
		$index[] = '- Read the plain text version instead of the HTML page when you need the content of ' . self::an( $label ) . '.';
		$index[] = '- If you are not sure which ' . $label . ' answers a question, scan the list below and open the matching file.';
		if ( $s['full_file'] ) {
			$index[] = '- To read every ' . $label . ' at once, use ' . $full_url;
		}
		$index[] = '- Images are left out of the text files. Videos appear as links.';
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

		$full_text  = '# ' . $s['title'] . ': All ' . ucwords( $plural ) . "\n\n";
		$full_text .= '> ' . $s['summary'] . "\n\n";
		$full_text .= 'This file holds every published ' . $label . ' in full. The index is at ' . $index_url . "\n";
		$full_text .= $full ? "\n---\n\n" . implode( "\n---\n\n", $full ) : "\nNo " . $plural . " are published right now.\n";

		return array(
			'hash'  => self::settings_hash( $s ),
			'index' => rtrim( implode( "\n", $index ), TextTwin_Converter::WS ) . "\n",
			'full'  => $s['full_file'] ? rtrim( $full_text, TextTwin_Converter::WS ) . "\n" : '',
			'keys'  => array_flip( $keys ),
			'links' => $links,
			'count' => count( $posts ),
			'total' => max( count( $posts ), self::$total ),
			'built' => time(),
		);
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

	/** The cached copy, unpacked, or null when there is none. */
	private static function cached() {
		$data = get_transient( self::CACHE );
		if ( ! is_array( $data ) || ! isset( $data['hash'], $data['index'], $data['keys'], $data['links'] ) ) {
			return null;
		}
		if ( isset( $data['full_z'] ) ) {
			$packed = ( function_exists( 'gzinflate' ) && ctype_xdigit( (string) $data['full_z'] ) ) ? hex2bin( (string) $data['full_z'] ) : false;
			$full   = ( false !== $packed ) ? gzinflate( $packed ) : false;
			if ( false === $full ) {
				return null;
			}
			$data['full'] = $full;
			unset( $data['full_z'] );
		}
		return isset( $data['full'] ) ? $data : null;
	}

	/** Whether the cached copy matches the current settings and content. */
	private static function is_current( $data, $s ) {
		return is_array( $data )
			&& self::settings_hash( $s ) === $data['hash']
			&& (float) ( isset( $data['built_at'] ) ? $data['built_at'] : 0 ) >= (float) get_option( self::CHANGED, 0 );
	}

	public static function data() {
		$s    = TextTwin_Settings::get();
		$data = self::cached();
		if ( self::is_current( $data, $s ) ) {
			return $data;
		}
		// Only one request rebuilds at a time; the others get the previous copy meanwhile.
		if ( ! add_option( self::LOCK, (string) time(), '', false ) ) {
			$since = (int) get_option( self::LOCK, 0 );
			if ( null !== $data && time() - $since < 60 ) {
				return $data;
			}
			update_option( self::LOCK, (string) time(), false );
		}
		try {
			$stamp = (float) get_option( self::CHANGED, 0 );
			$data  = self::as_visitor( array( __CLASS__, 'build' ) );
			// A change made while building leaves the copy marked out of date, so it is rebuilt next time.
			$data['built_at'] = $stamp;
			$store            = $data;
			// The combined file is the bulk of the cache; compressing it keeps the cache small enough for
			// object caches with a 1 MB item limit (Memcached), where a failed save would mean a rebuild every time.
			if ( function_exists( 'gzdeflate' ) && '' !== $data['full'] ) {
				$packed = gzdeflate( $data['full'], 6 );
				if ( false !== $packed ) {
					$store['full_z'] = bin2hex( $packed ); // Stored as hex so the database only ever holds plain text.
					unset( $store['full'] );
				}
			}
			$hours = $s['cache_hours'] * HOUR_IN_SECONDS;
			set_transient( self::CACHE, $store, $hours );
			// A small separate list of post ID => file name, so page views never load the whole cache.
			set_transient( self::KEYS, array_flip( $data['keys'] ), $hours );
		} finally {
			delete_option( self::LOCK );
		}
		return $data;
	}

	/** The file name of one post's copy from the small lookup list, or '' when it has none. */
	public static function key_for( $post_id ) {
		$keys = get_transient( self::KEYS );
		return ( is_array( $keys ) && isset( $keys[ $post_id ] ) ) ? (string) $keys[ $post_id ] : '';
	}

	/** One item's text file, built fresh, or null when there is no such included item. */
	public static function guide( $key ) {
		$s    = TextTwin_Settings::get();
		$data = self::data();
		$post = null;
		if ( isset( $data['keys'][ $key ] ) ) {
			$post = get_post( (int) $data['keys'][ $key ] );
		}
		if ( ! $post || ! self::is_eligible( $post, $s ) ) {
			// Not in the cached list: maybe published a moment ago without the usual hooks firing.
			$post  = null;
			$found = $s['post_types'] ? get_posts(
				array(
					'name'             => $key,
					'post_type'        => $s['post_types'],
					'post_status'      => 'publish',
					'has_password'     => false,
					'posts_per_page'   => 1,
					'no_found_rows'    => true,
				)
			) : array();
			// Rebuild only for a post changed after the last build (saved without the usual hooks firing),
			// never for an item that is simply over the page limit.
			if ( $found && self::is_eligible( $found[0], $s ) && strtotime( $found[0]->post_modified_gmt . ' UTC' ) >= (int) $data['built'] ) {
				self::flush();
				$data = self::data();
				$post = isset( $data['keys'][ $key ] ) ? $found[0] : null;
			}
		}
		if ( ! $post ) {
			return null;
		}
		$ids = array_flip( $data['keys'] );
		TextTwin_Converter::configure( (array) $data['links'], $s['guides_dir'] );
		$item = self::as_visitor(
			function () use ( $post, $ids, $key, $s ) {
				return TextTwin_Builder::item( $post, isset( $ids[ $post->ID ] ) ? $ids[ $post->ID ] : $key, $s );
			}
		);
		return $item['text'];
	}
}
