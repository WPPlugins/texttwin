<?php
/**
 * Settings page, per-item box, setup check and notices.
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Admin {

	const PAGE  = 'texttwin';
	const GROUP = 'texttwin';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_box' ), 20, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TEXTTWIN_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 10, 2 );
		add_action( 'admin_post_texttwin_reset_visits', array( __CLASS__, 'reset_visits' ) );
	}

	public static function menu() {
		add_options_page( __( 'TextTwin', 'texttwin' ), __( 'TextTwin', 'texttwin' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function assets( $hook ) {
		if ( 'settings_page_' . self::PAGE === $hook ) {
			TextTwin_Promo::assets();
			wp_enqueue_style( 'texttwin-admin', plugins_url( 'assets/admin.css', TEXTTWIN_FILE ), array(), TEXTTWIN_VERSION );
			wp_enqueue_script( 'texttwin-admin', plugins_url( 'assets/admin.js', TEXTTWIN_FILE ), array(), TEXTTWIN_VERSION, true );
			$steps = array( array( 'start', __( 'Opening your page as a normal visitor...', 'texttwin' ) ) );
			foreach ( TextTwin_Access::tools() as $key => $tool ) {
				/* translators: %s: AI tool name */
				$steps[] = array( $key, sprintf( __( 'Opening it as %s...', 'texttwin' ), $tool[0] ) );
			}
			wp_localize_script(
				'texttwin-admin',
				'texttwinCheck',
				array(
					'url'    => admin_url( 'admin-ajax.php' ),
					'action' => TextTwin_Access::ACTION,
					'nonce'  => wp_create_nonce( TextTwin_Access::ACTION ),
					'steps'  => $steps,
					'done'   => self::page_url( array( 'tab' => 'access' ) ),
					'copied' => __( 'Copied', 'texttwin' ),
					'failed' => __( 'The check stopped before it finished. Please reload this page and try again.', 'texttwin' ),
				)
			);
		}
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'texttwin' ) . '</a>' );
		return $links;
	}

	/** Clears the AI visit counts after the owner confirms. */
	public static function reset_visits() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'texttwin' ), 403 );
		}
		check_admin_referer( 'texttwin_reset_visits' );
		TextTwin_Visits::reset();
		wp_safe_redirect( self::page_url( array( 'tab' => 'visits', 'texttwin_reset' => 1 ) ) );
		exit;
	}

	public static function page_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'options-general.php?page=' . self::PAGE ) );
	}

	/* ------------------------------------------------------------------
	 * Notices
	 * ---------------------------------------------------------------- */

	/**
	 * Clash alerts, kept to the places the review guidelines allow: always on this
	 * plugin's settings page, and once on the Plugins screen right after activation.
	 */
	public static function notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}
		$ours = ( 'settings_page_' . self::PAGE === $screen->id );
		$just = ( 'plugins' === $screen->id && get_transient( 'texttwin_activated' ) );
		if ( ! $ours && ! $just ) {
			return;
		}
		if ( $just ) {
			delete_transient( 'texttwin_activated' );
		}
		$classes = array(
			'block' => 'notice-error',
			'warn'  => 'notice-warning',
			'info'  => 'notice-info',
		);
		$shown = $ours && 'access' === TextTwin_Screen::current() && TextTwin_Access::statuses();
		foreach ( TextTwin_Conflicts::find( $ours ) as $item ) {
			if ( $shown && isset( $item['about'] ) && 'robots' === $item['about'] ) {
				continue; // The AI Access tab already says this, from the robots.txt that visitors really get.
			}
			echo '<div class="notice is-dismissible ' . esc_attr( $classes[ $item['level'] ] ) . ' texttwin-conflict"><p><strong>' . esc_html__( 'TextTwin:', 'texttwin' ) . '</strong> ' . esc_html( $item['message'] );
			if ( '' !== $item['url'] ) {
				echo ' <a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>';
			}
			echo '</p></div>';
		}
	}

	/** A quiet line under TextTwin on the Plugins screen when something clashes, instead of a site-wide banner. */
	public static function row_meta( $links, $file ) {
		if ( plugin_basename( TEXTTWIN_FILE ) !== $file || ! current_user_can( 'manage_options' ) ) {
			return $links;
		}
		$count = count( TextTwin_Conflicts::find( false ) );
		if ( $count ) {
			/* translators: %d: number of issues */
			$links[] = '<a href="' . esc_url( self::page_url() ) . '" style="color:#b32d2e">' . esc_html( sprintf( _n( '%d issue to fix: see settings', '%d issues to fix: see settings', $count, 'texttwin' ), $count ) ) . '</a>';
		}
		return $links;
	}

	/* ------------------------------------------------------------------
	 * One checkbox on the edit screen of included content
	 * ---------------------------------------------------------------- */

	public static function add_box( $post_type ) {
		$s = TextTwin_Settings::get();
		if ( $s['enabled'] && in_array( $post_type, $s['post_types'], true ) ) {
			add_meta_box( 'texttwin_box', __( 'TextTwin', 'texttwin' ), array( __CLASS__, 'render_box' ), $post_type, 'side', 'low' );
		}
	}

	public static function render_box( $post ) {
		wp_nonce_field( 'texttwin_box_' . $post->ID, 'texttwin_box_nonce' );
		$checked = '1' === (string) get_post_meta( $post->ID, TextTwin_Builder::EXCLUDE_KEY, true );
		echo '<label><input type="checkbox" name="texttwin_exclude" value="1" ' . checked( $checked, true, false ) . ' /> ' . esc_html__( 'Leave this out of the AI text files', 'texttwin' ) . '</label>';
	}

	public static function save_box( $post_id, $post ) {
		if ( ! isset( $_POST['texttwin_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['texttwin_box_nonce'] ) ), 'texttwin_box_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['texttwin_exclude'] ) ) {
			update_post_meta( $post_id, TextTwin_Builder::EXCLUDE_KEY, '1' );
		} else {
			delete_post_meta( $post_id, TextTwin_Builder::EXCLUDE_KEY );
		}
		TextTwin_Builder::touch();
	}

	/* ------------------------------------------------------------------
	 * Settings page
	 * ---------------------------------------------------------------- */

	/** Page builder parts, templates and other internal types that are never real content. */
	public static function is_internal_type( $name ) {
		$internal = array( 'attachment', 'elementor_library', 'e-floating-buttons', 'e-landing-page-template', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'wp_global_styles', 'wp_font_family', 'wp_font_face' );
		if ( in_array( $name, $internal, true ) ) {
			return true;
		}
		return (bool) preg_match( '/^(?:elementor_|e-floating|fl-builder|et_pb_|ct_template|brizy|bricks_|oxy_|tb_|jet-|ae_global|kadence_|blocksy_|astra-|generate_element|uagb|spectra|wpcode)|template|layout|library|popup|snippet|floating/i', $name );
	}

	/** Content types worth offering: public, not builder internals, plus anything already chosen. */
	public static function content_types( array $chosen ) {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type ) {
			if ( ! self::is_internal_type( $type->name ) || in_array( $type->name, $chosen, true ) ) {
				$types[] = $type;
			}
		}
		return $types;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s   = TextTwin_Settings::get();
		$tab = TextTwin_Screen::current();
		TextTwin_Screen::open( $tab );
		if ( 'visits' === $tab ) {
			TextTwin_Screen::visits();
		} elseif ( 'access' === $tab ) {
			TextTwin_Screen::access();
		} elseif ( 'settings' === $tab ) {
			self::settings_tab( $s );
		} elseif ( 'plugins' === $tab ) {
			TextTwin_Promo::plugins();
		} else {
			TextTwin_Screen::overview();
		}
		$pages = TextTwin_Screen::pages();
		$pages = $pages ? $pages[0] : 0;
		$seen  = TextTwin_Visits::totals( TextTwin_Visits::DAYS );
		if ( $s['enabled'] && $seen['total'] >= 10 ) {
			// The best moment to ask: the owner can see AI tools using what TextTwin made.
			TextTwin_Promo::review_popup( TextTwin_Visits::sentence( TextTwin_Visits::DAYS ) );
		} elseif ( $s['enabled'] && $pages >= 5 && TextTwin_Promo::working_for_a_while() ) {
			/* translators: %s: number of pages. */
			TextTwin_Promo::review_popup( sprintf( _n( 'TextTwin has made an AI-readable copy of %s page on your site.', 'TextTwin has made AI-readable copies of %s pages on your site.', $pages, 'texttwin' ), number_format_i18n( $pages ) ) );
		}
		TextTwin_Screen::close();
	}

	/** The Settings tab: the three choices, with a short guide beside them. */
	private static function settings_tab( array $s ) {
		$saved = TextTwin_Settings::raw();
		$name  = TextTwin_Settings::OPTION;
		$on    = isset( $saved['enabled'] ) ? ! empty( $saved['enabled'] ) : true;
		?>
		<div class="tt-row">
			<section class="tt-card tt-card--wide">
				<div class="tt-card__head"><h2><?php esc_html_e( 'Settings', 'texttwin' ); ?></h2></div>
				<p class="tt-muted"><?php esc_html_e( 'Makes plain text copies of your content that AI tools can read easily. The files update on their own whenever you edit content.', 'texttwin' ); ?></p>
				<form method="post" action="options.php">
					<?php settings_fields( self::GROUP ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Turn On', 'texttwin' ); ?></th>
							<td><label class="tt-switch"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $on ); ?> /> <?php esc_html_e( 'Create the AI text files', 'texttwin' ); ?></label></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'What To Include', 'texttwin' ); ?></th>
							<td>
								<?php foreach ( self::content_types( $s['post_types'] ) as $type ) : ?>
									<label class="tt-check"><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[post_types][]" value="<?php echo esc_attr( $type->name ); ?>" <?php checked( in_array( $type->name, $s['post_types'], true ) ); ?> /> <?php echo esc_html( $type->labels->name ); ?></label>
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Only published content is used. To leave out one page, tick the box on its edit screen.', 'texttwin' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="texttwin_summary"><?php esc_html_e( 'Site Description', 'texttwin' ); ?></label></th>
							<td><input id="texttwin_summary" type="text" class="large-text" name="<?php echo esc_attr( $name ); ?>[summary]" value="<?php echo esc_attr( isset( $saved['summary'] ) ? (string) $saved['summary'] : '' ); ?>" placeholder="<?php echo esc_attr( $s['summary'] ); ?>" />
							<p class="description"><?php esc_html_e( 'One sentence about your site for AI tools. Leave it empty to use your tagline.', 'texttwin' ); ?></p></td>
						</tr>
					</table>
					<?php submit_button(); ?>
				</form>
			</section>
			<section class="tt-card tt-card--side">
				<div class="tt-card__head"><h2><?php esc_html_e( 'Good to Know', 'texttwin' ); ?></h2></div>
				<ul class="tt-points">
					<li><?php TextTwin_Screen::icon_echo( 'check' ); ?><span><?php esc_html_e( 'Your visitors see no change. The copies are only for AI tools.', 'texttwin' ); ?></span></li>
					<li><?php TextTwin_Screen::icon_echo( 'check' ); ?><span><?php esc_html_e( 'Copies are marked noindex, so Google keeps ranking your real pages.', 'texttwin' ); ?></span></li>
					<li><?php TextTwin_Screen::icon_echo( 'check' ); ?><span><?php esc_html_e( 'If your SEO plugin makes llms.txt, TextTwin leaves it alone and adds the page copies.', 'texttwin' ); ?></span></li>
					<li><?php TextTwin_Screen::icon_echo( 'check' ); ?><span><?php esc_html_e( 'Drafts, private and password-protected content never appear.', 'texttwin' ); ?></span></li>
				</ul>
			</section>
		</div>
		<?php
		TextTwin_Screen::files_card( $s );
	}
}
