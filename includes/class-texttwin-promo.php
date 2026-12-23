<?php
/**
 * Review request and the author's other free plugins. Both appear only on TextTwin's own screens.
 *
 * @package AI_Text_Files
 */

defined( 'ABSPATH' ) || exit;

class TextTwin_Promo {

	/** User meta: "done", or the time after which the review popup may be shown once more. */
	const META = 'texttwin_review';

	/** Option: when TextTwin was first seen working on this site. */
	const SINCE = 'texttwin_since';

	/** Days TextTwin must have been working before it asks for a review. */
	const DAYS = 3;

	public static function init() {
		add_action( 'wp_ajax_texttwin_review', array( __CLASS__, 'ajax_review' ) );
	}

	/** Loads the popup and card styles. Call only on TextTwin's own screens. */
	public static function assets() {
		wp_enqueue_style( 'texttwin-promo', plugins_url( 'assets/promo.css', TEXTTWIN_FILE ), array(), TEXTTWIN_VERSION );
		wp_enqueue_script( 'texttwin-promo', plugins_url( 'assets/promo.js', TEXTTWIN_FILE ), array(), TEXTTWIN_VERSION, true );
		wp_localize_script(
			'texttwin-promo',
			'texttwinPromo',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'texttwin_review' ),
			)
		);
		if ( current_user_can( 'install_plugins' ) ) {
			add_thickbox();
			wp_enqueue_script( 'plugin-install' );
		}
	}

	/**
	 * Whether TextTwin has been working for a few days. Call it only once it works:
	 * the first call starts the clock.
	 *
	 * @return bool
	 */
	public static function working_for_a_while() {
		$since = (int) get_option( self::SINCE, 0 );
		if ( ! $since ) {
			add_option( self::SINCE, (string) time(), '', false );
			return false;
		}
		return time() - $since >= self::DAYS * DAY_IN_SECONDS;
	}

	/**
	 * The review popup. "Leave a review" ends it for good; closing it any other way
	 * asks once more after a month, then never again.
	 *
	 * @param string $text One sentence about what TextTwin did on this site.
	 */
	public static function review_popup( $text ) {
		$state = (string) get_user_meta( get_current_user_id(), self::META, true );
		if ( '' !== $state && ( ! ctype_digit( $state ) || time() < (int) $state ) ) {
			return;
		}
		?>
		<dialog class="texttwin-ask" aria-labelledby="texttwin-ask-title" aria-describedby="texttwin-ask-text">
			<button type="button" class="texttwin-ask__close" aria-label="<?php esc_attr_e( 'Close', 'texttwin' ); ?>">&times;</button>
			<span class="texttwin-ask__stars" aria-hidden="true">&#9733;&#9733;&#9733;&#9733;&#9733;</span>
			<h2 id="texttwin-ask-title" tabindex="-1" autofocus><?php esc_html_e( 'Is TextTwin helping?', 'texttwin' ); ?></h2>
			<p id="texttwin-ask-text"><?php echo esc_html( $text . ' ' . __( 'A short, honest review helps other people decide whether to use it.', 'texttwin' ) ); ?></p>
			<a class="button button-primary texttwin-ask__yes" href="<?php echo esc_url( 'https://wordpress.org/support/plugin/texttwin/reviews/#new-post' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'texttwin' ); ?></a>
			<button type="button" class="button-link texttwin-ask__later"><?php esc_html_e( 'Maybe later', 'texttwin' ); ?></button>
		</dialog>
		<?php
	}

	/** The current user answered the popup. */
	public static function ajax_review() {
		check_ajax_referer( 'texttwin_review', 'nonce' );
		$user  = get_current_user_id();
		$first = '' === (string) get_user_meta( $user, self::META, true );
		$later = isset( $_POST['answer'] ) && 'later' === sanitize_key( wp_unslash( $_POST['answer'] ) );
		update_user_meta( $user, self::META, $later && $first ? (string) ( time() + MONTH_IN_SECONDS ) : 'done' );
		wp_send_json_success();
	}

	/**
	 * The author's free plugins. Fixed text and bundled logos, so nothing is loaded from outside.
	 *
	 * @return array slug => name, text, points
	 */
	private static function catalogue() {
		return array(
			'mediaxray' => array(
				'name'   => 'MediaXray',
				'text'   => __( 'Finds unused images and media, and shows every page where each file is used.', 'texttwin' ),
				'points' => array(
					__( 'Reads blocks, Elementor, WooCommerce and theme settings', 'texttwin' ),
					__( 'Cleans up through a quarantine you can undo', 'texttwin' ),
					__( 'Never deletes anything on its own', 'texttwin' ),
				),
			),
			'texttwin'  => array(
				'name'   => 'TextTwin',
				'text'   => __( 'Helps AI tools like ChatGPT and Claude read your pages.', 'texttwin' ),
				'points' => array(
					__( 'Gives every page a clean text copy', 'texttwin' ),
					__( 'Works alongside Yoast SEO, Rank Math and others', 'texttwin' ),
					__( 'Your visitors see nothing different', 'texttwin' ),
				),
			),
			'youwall'   => array(
				'name'   => 'YouWall',
				'text'   => __( 'Shows your YouTube Shorts and videos on your site.', 'texttwin' ),
				'points' => array(
					__( 'Grid or slider, with Shorts and Videos tabs', 'texttwin' ),
					__( 'Videos play in a popup, so visitors stay on your page', 'texttwin' ),
					__( 'Block, Elementor widget or shortcode', 'texttwin' ),
				),
			),
		);
	}

	/** Cards for the author's other free plugins, with their state on this site. */
	public static function plugins() {
		$list = self::catalogue();
		unset( $list['texttwin'] );
		$check = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';
		$popup = current_user_can( 'install_plugins' );
		echo '<section class="texttwin-apps"><div class="texttwin-apps__head"><h2>' . esc_html__( 'More free plugins from the maker of TextTwin', 'texttwin' ) . '</h2><p>' . esc_html__( 'Both are free on WordPress.org.', 'texttwin' ) . '</p></div><div class="texttwin-apps__list">';
		foreach ( $list as $slug => $p ) {
			$file  = $slug . '/' . $slug . '.php';
			$state = is_plugin_active( $file ) ? __( 'Active on this site', 'texttwin' ) : ( file_exists( WP_PLUGIN_DIR . '/' . $file ) ? __( 'Installed, not active', 'texttwin' ) : '' );
			$url   = $popup ? self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . $slug . '&TB_iframe=true&width=772&height=600' ) : 'https://wordpress.org/plugins/' . $slug . '/';
			echo '<article class="texttwin-app"><header><img src="' . esc_url( plugins_url( 'assets/' . $slug . '.png', TEXTTWIN_FILE ) ) . '" width="64" height="64" alt=""><div><h3>' . esc_html( $p['name'] ) . '</h3><p>' . esc_html( $p['text'] ) . '</p></div></header><ul>';
			foreach ( $p['points'] as $point ) {
				echo '<li>' . $check . esc_html( $point ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
			}
			printf(
				'</ul><footer><a class="%1$s" href="%2$s" data-title="%3$s" aria-label="%4$s"%5$s>%6$s</a>',
				esc_attr( ( '' === $state ? 'button button-primary' : 'button' ) . ( $popup ? ' thickbox open-plugin-details-modal' : '' ) ),
				esc_url( $url ),
				esc_attr( $p['name'] ),
				/* translators: %s: plugin name. */
				esc_attr( sprintf( __( 'View details of %s', 'texttwin' ), $p['name'] ) ),
				$popup ? '' : ' target="_blank" rel="noopener noreferrer"',
				esc_html__( 'View details', 'texttwin' )
			);
			if ( '' !== $state ) {
				echo '<span class="texttwin-app__state">' . $check . esc_html( $state ) . '</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
			}
			echo '</footer></article>';
		}
		echo '</div></section>';
	}
}
