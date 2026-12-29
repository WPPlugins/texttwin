<?php
/**
 * The TextTwin settings screen: branded header, tabs, number tiles and charts.
 * Charts are drawn here as plain SVG, so nothing is loaded from outside the site.
 *
 * @package TextTwin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_Screen {

	/** Fixed colour per AI tool, so a tool keeps its colour whatever its rank. */
	const COLORS = array(
		'chatgpt'    => '#257de0',
		'claude'     => '#f47230',
		'perplexity' => '#00b894',
		'meta'       => '#f2a600',
		'mistral'    => '#ee7fac',
		'_other'     => '#8c8f94',
	);

	/** Tabs: key => label. */
	public static function tabs() {
		return array(
			'overview' => __( 'Overview', 'texttwin' ),
			'visits'   => __( 'AI Visits', 'texttwin' ),
			'settings' => __( 'Settings', 'texttwin' ),
			'plugins'  => __( 'More plugins', 'texttwin' ),
		);
	}

	/** The open tab. */
	public static function current() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks which tab to show.
		return array_key_exists( $tab, self::tabs() ) ? $tab : 'overview';
	}

	/** Small line icons. */
	public static function icon( $name, $size = 18 ) {
		$paths = array(
			'overview' => '<rect x="3" y="3" width="7" height="9" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="16" width="7" height="5" rx="1.5"/>',
			'visits'   => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
			'settings' => '<path d="M4 6h10M18 6h2M4 12h4M12 12h8M4 18h12M20 18h0"/><circle cx="16" cy="6" r="2"/><circle cx="10" cy="12" r="2"/><circle cx="18" cy="18" r="2"/>',
			'plugins'  => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><path d="M17.5 14v7M14 17.5h7"/>',
			'page'     => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5M9 13h6M9 17h6"/>',
			'eye'      => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'spark'    => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"/><path d="M19 15l.8 2.2L22 18l-2.2.8L19 21l-.8-2.2L16 18l2.2-.8z"/>',
			'chat'     => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
			'check'    => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
			'pause'    => '<circle cx="12" cy="12" r="9"/><path d="M10 9v6M14 9v6"/>',
			'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
			'arrow'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
		);
		$d = isset( $paths[ $name ] ) ? $paths[ $name ] : '';
		return '<svg class="tt-icon" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $d . '</svg>';
	}

	/** Prints an icon (static SVG). */
	public static function icon_echo( $name, $size = 18 ) {
		self::i( $name, $size );
	}

	/** Prints an icon (static SVG). */
	private static function i( $name, $size = 18 ) {
		echo self::icon( $name, $size ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG from a fixed list.
	}

	/** Colour key for an AI tool: its own colour, or "other". */
	public static function color_key( $key ) {
		return isset( self::COLORS[ $key ] ) ? $key : '_other';
	}

	/** Label for a colour key. */
	public static function color_label( $key ) {
		return '_other' === $key ? __( 'Other AI tools', 'texttwin' ) : TextTwin_Visits::label( $key );
	}

	/**
	 * Daily visits for the last N days, grouped by colour key, oldest first.
	 *
	 * @return array( 'days' => array( 'Y-m-d' => array( colour key => n ) ), 'keys' => colour keys in fixed order )
	 */
	public static function daily( $days ) {
		$data = TextTwin_Visits::data()['days'];
		$out  = array();
		$used = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day          = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$out[ $day ]  = array();
			$counts       = isset( $data[ $day ] ) && is_array( $data[ $day ] ) ? $data[ $day ] : array();
			foreach ( $counts as $key => $n ) {
				if ( '_live' === $key ) {
					continue;
				}
				$ck                 = self::color_key( $key );
				$out[ $day ][ $ck ] = ( isset( $out[ $day ][ $ck ] ) ? $out[ $day ][ $ck ] : 0 ) + (int) $n;
				$used[ $ck ]        = true;
			}
		}
		$keys = array_values( array_filter( array_keys( self::COLORS ), function ( $k ) use ( $used ) {
			return isset( $used[ $k ] );
		} ) );
		return array(
			'days' => $out,
			'keys' => $keys,
		);
	}

	/** A whole-number gridline step (1, 2, 5, 10, 20...) so four steps cover $n. */
	private static function nice_step( $n ) {
		$raw = max( 1, $n ) / 4;
		if ( $raw <= 1 ) {
			return 1;
		}
		$mag = pow( 10, floor( log10( $raw ) ) );
		foreach ( array( 1, 2, 5, 10 ) as $m ) {
			if ( $m * $mag >= $raw ) {
				return (int) ( $m * $mag );
			}
		}
		return (int) ceil( $raw );
	}

	/** A rectangle with only its top corners rounded. */
	private static function top_rounded( $x, $y, $w, $h, $r ) {
		$r = min( $r, $w / 2, $h );
		return sprintf( 'M%1$.2f %2$.2fV%3$.2fQ%1$.2f %4$.2f %5$.2f %4$.2fH%6$.2fQ%7$.2f %4$.2f %7$.2f %3$.2fV%2$.2fZ', $x, $y + $h, $y + $r, $y, $x + $r, $x + $w - $r, $x + $w );
	}

	/** Legend: swatch and name per series. */
	private static function legend( array $keys ) {
		echo '<ul class="tt-legend">';
		foreach ( $keys as $k ) {
			echo '<li><span class="tt-swatch" style="background:' . esc_attr( self::COLORS[ $k ] ) . '"></span>' . esc_html( self::color_label( $k ) ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * Stacked bar chart of daily AI visits.
	 *
	 * @param int $days Number of days.
	 */
	public static function bar_chart( $days = 30, $w = 720 ) {
		$d      = self::daily( $days );
		$totals = array_map( 'array_sum', $d['days'] );
		$step   = self::nice_step( max( $totals ) );
		$max    = $step * 4;
		$w      = (int) $w;
		$h      = 230;
		$left   = 34;
		$bottom = 26;
		$top    = 10;
		$plot_w = $w - $left - 4;
		$plot_h = $h - $top - $bottom;
		$slot   = $plot_w / $days;
		$bar_w  = max( 4, min( 24, $slot * 0.62 ) );
		$sum    = array_sum( $totals );
		/* translators: 1: number of visits, 2: number of days */
		$label = sprintf( __( 'Bar chart: %1$s AI visits over the last %2$d days, one bar per day.', 'texttwin' ), number_format_i18n( $sum ), $days );
		if ( $d['keys'] ) {
			self::legend( $d['keys'] );
		}
		echo '<div class="tt-chart"><div class="tt-chart__scroll"><svg viewBox="0 0 ' . (int) $w . ' ' . (int) $h . '" role="img" aria-label="' . esc_attr( $label ) . '" preserveAspectRatio="xMidYMid meet">';
		for ( $g = 0; $g <= 4; $g++ ) {
			$v = $step * $g;
			$y = $top + $plot_h - $plot_h * $g / 4;
			echo '<line class="tt-grid' . ( 0 === $g ? ' tt-base' : '' ) . '" x1="' . (int) $left . '" x2="' . (int) ( $w - 4 ) . '" y1="' . esc_attr( round( $y, 1 ) ) . '" y2="' . esc_attr( round( $y, 1 ) ) . '"/>';
			echo '<text class="tt-axis" x="' . (int) ( $left - 8 ) . '" y="' . esc_attr( round( $y + 4, 1 ) ) . '" text-anchor="end">' . esc_html( number_format_i18n( $v ) ) . '</text>';
		}
		$i = 0;
		foreach ( $d['days'] as $day => $parts ) {
			$x     = $left + $slot * $i + ( $slot - $bar_w ) / 2;
			$base  = $top + $plot_h;
			$total = array_sum( $parts );
			$time  = strtotime( $day . ' 12:00:00 UTC' );
			$date  = wp_date( 'M j', $time );
			$tip   = $date . ': ' . sprintf( /* translators: %s: number of visits */ _n( '%s visit', '%s visits', $total, 'texttwin' ), number_format_i18n( $total ) );
			$lines = array();
			$shown = array_values( array_filter( $d['keys'], function ( $k ) use ( $parts ) {
				return ! empty( $parts[ $k ] );
			} ) );
			foreach ( $shown as $n => $k ) {
				$hgt = $plot_h * $parts[ $k ] / $max;
				$gap = ( $n < count( $shown ) - 1 ) ? 2 : 0;
				$y   = $base - $hgt;
				$seg = max( 0.5, $hgt - $gap );
				if ( $n === count( $shown ) - 1 ) {
					echo '<path fill="' . esc_attr( self::COLORS[ $k ] ) . '" d="' . esc_attr( self::top_rounded( $x, $y, $bar_w, $seg, 4 ) ) . '"/>';
				} else {
					echo '<rect fill="' . esc_attr( self::COLORS[ $k ] ) . '" x="' . esc_attr( round( $x, 2 ) ) . '" y="' . esc_attr( round( $y + $gap, 2 ) ) . '" width="' . esc_attr( round( $bar_w, 2 ) ) . '" height="' . esc_attr( round( $seg, 2 ) ) . '"/>';
				}
				$base    = $y;
				$lines[] = self::color_label( $k ) . ': ' . number_format_i18n( $parts[ $k ] );
			}
			$tipfull = $tip . ( $lines ? "\n" . implode( "\n", $lines ) : '' );
			echo '<rect class="tt-hit" x="' . esc_attr( round( $left + $slot * $i, 2 ) ) . '" y="' . (int) $top . '" width="' . esc_attr( round( $slot, 2 ) ) . '" height="' . (int) $plot_h . '" data-tip="' . esc_attr( $tipfull ) . '" tabindex="0" aria-label="' . esc_attr( str_replace( "\n", ', ', $tipfull ) ) . '"/>';
			if ( 0 === ( $days - 1 - $i ) % 7 ) {
				echo '<text class="tt-axis" x="' . esc_attr( round( $left + $slot * $i + $slot / 2, 1 ) ) . '" y="' . (int) ( $h - 6 ) . '" text-anchor="middle">' . esc_html( $date ) . '</text>';
			}
			++$i;
		}
		echo '</svg></div>';
		if ( ! $sum ) {
			echo '<p class="tt-chart__empty">' . esc_html__( 'No AI visits yet. Bars appear here as AI tools open your text copies.', 'texttwin' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Donut of visits by AI tool, with names and figures beside it.
	 *
	 * @param int $days Window.
	 */
	public static function donut( $days = 30 ) {
		$t     = TextTwin_Visits::totals( $days );
		$parts = array();
		foreach ( $t['agents'] as $key => $n ) {
			$ck           = self::color_key( $key );
			$parts[ $ck ] = ( isset( $parts[ $ck ] ) ? $parts[ $ck ] : 0 ) + $n;
		}
		$order = array_values( array_filter( array_keys( self::COLORS ), function ( $k ) use ( $parts ) {
			return isset( $parts[ $k ] );
		} ) );
		$total = (int) $t['total'];
		$r     = 70;
		$c     = 2 * M_PI * $r;
		echo '<div class="tt-donut">';
		/* translators: %s: number of visits */
		echo '<svg viewBox="0 0 200 200" role="img" aria-label="' . esc_attr( sprintf( __( 'Donut chart of %s AI visits by tool. The figures are listed beside it.', 'texttwin' ), number_format_i18n( $total ) ) ) . '">';
		echo '<circle cx="100" cy="100" r="' . (int) $r . '" class="tt-donut__track"/>';
		$offset = 0;
		foreach ( $order as $k ) {
			$share = $total ? $parts[ $k ] / $total : 0;
			$len   = max( 0, $c * $share - ( count( $order ) > 1 ? 3 : 0 ) );
			/* translators: 1: AI tool, 2: visits, 3: share */
			$tip = sprintf( __( '%1$s: %2$s visits (%3$s%%)', 'texttwin' ), self::color_label( $k ), number_format_i18n( $parts[ $k ] ), number_format_i18n( $share * 100 ) );
			echo '<circle cx="100" cy="100" r="' . (int) $r . '" fill="none" stroke="' . esc_attr( self::COLORS[ $k ] ) . '" stroke-width="26" stroke-dasharray="' . esc_attr( round( $len, 2 ) . ' ' . round( $c, 2 ) ) . '" stroke-dashoffset="' . esc_attr( round( -$offset, 2 ) ) . '" transform="rotate(-90 100 100)" class="tt-donut__seg" data-tip="' . esc_attr( $tip ) . '" tabindex="0" aria-label="' . esc_attr( $tip ) . '"/>';
			$offset += $c * $share;
		}
		echo '<text x="100" y="100" text-anchor="middle" class="tt-donut__num">' . esc_html( number_format_i18n( $total ) ) . '</text>';
		echo '<text x="100" y="122" text-anchor="middle" class="tt-donut__cap">' . esc_html( _n( 'visit', 'visits', $total, 'texttwin' ) ) . '</text>';
		echo '</svg><ul class="tt-donut__list">';
		if ( ! $order ) {
			echo '<li class="tt-muted">' . esc_html__( 'Each AI tool gets its own slice once it visits.', 'texttwin' ) . '</li>';
		}
		foreach ( $order as $k ) {
			$share = $total ? round( $parts[ $k ] / $total * 100 ) : 0;
			echo '<li><span class="tt-swatch" style="background:' . esc_attr( self::COLORS[ $k ] ) . '"></span><span class="tt-donut__name">' . esc_html( self::color_label( $k ) ) . '</span><span class="tt-donut__fig">' . esc_html( number_format_i18n( $parts[ $k ] ) ) . ' <span class="tt-muted">' . esc_html( $share ) . '%</span></span></li>';
		}
		echo '</ul></div>';
	}

	/** A number tile. */
	private static function tile( $icon, $label, $value, $note = '' ) {
		echo '<div class="tt-tile"><span class="tt-tile__icon">';
		self::i( $icon, 20 );
		echo '</span><span class="tt-tile__label">' . esc_html( $label ) . '</span><span class="tt-tile__value">' . esc_html( $value ) . '</span>';
		if ( '' !== $note ) {
			echo '<span class="tt-tile__note">' . esc_html( $note ) . '</span>';
		}
		echo '</div>';
	}

	/** Header and tabs. */
	public static function open( $current ) {
		$s = TextTwin_Settings::get();
		?>
		<div class="tt-admin">
			<hr class="wp-header-end">
			<header class="tt-header">
				<div class="tt-header__inner">
					<div class="tt-brand">
						<img class="tt-brand__logo" src="<?php echo esc_url( plugins_url( 'assets/logo.png', TEXTTWIN_FILE ) ); ?>" width="44" height="44" alt="" />
						<span>
							<span class="tt-brand__name"><?php esc_html_e( 'TextTwin', 'texttwin' ); ?></span>
							<span class="tt-brand__tag">
								<?php
								/* translators: %s: version number */
								echo esc_html( sprintf( __( 'Clean text copies of your pages for AI tools. Version %s', 'texttwin' ), TEXTTWIN_VERSION ) );
								?>
							</span>
						</span>
					</div>
					<div class="tt-header__right">
						<span class="tt-pill <?php echo $s['enabled'] ? 'is-on' : 'is-off'; ?>"><span class="tt-dot"></span><?php echo $s['enabled'] ? esc_html__( 'Turned on', 'texttwin' ) : esc_html__( 'Turned off', 'texttwin' ); ?></span>
						<span class="tt-byline">
							<?php
							/* translators: %s: author name with a link */
							printf( esc_html__( 'by %s', 'texttwin' ), '<a href="https://usmaaan.com/" target="_blank" rel="noopener noreferrer">Usman</a>' );
							?>
						</span>
					</div>
				</div>
			</header>
			<nav class="tt-nav" aria-label="<?php esc_attr_e( 'TextTwin sections', 'texttwin' ); ?>">
				<div class="tt-nav__inner">
					<?php foreach ( self::tabs() as $key => $label ) : ?>
						<a href="<?php echo esc_url( TextTwin_Admin::page_url( 'overview' === $key ? array() : array( 'tab' => $key ) ) ); ?>" class="tt-nav__tab<?php echo $key === $current ? ' is-active' : ''; ?>"<?php echo $key === $current ? ' aria-current="page"' : ''; ?>><?php self::i( $key, 17 ); ?><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
			</nav>
			<main class="tt-content">
				<h1 class="screen-reader-text"><?php echo esc_html( self::tabs()[ $current ] . ' ‹ TextTwin' ); ?></h1>
		<?php
	}

	public static function close() {
		echo '</main></div><div class="tt-tip" role="tooltip" hidden></div>';
	}

	/** Pages included, and pages published, from the built cache. */
	public static function pages() {
		$data = get_transient( TextTwin_Builder::CACHE );
		if ( ! is_array( $data ) || ! isset( $data['count'] ) ) {
			return null;
		}
		return array( (int) $data['count'], isset( $data['total'] ) ? (int) $data['total'] : (int) $data['count'] );
	}

	/** The Overview tab. */
	public static function overview() {
		$s     = TextTwin_Settings::get();
		if ( $s['enabled'] && null === self::pages() ) {
			TextTwin_Builder::data(); // First look: make the list now, so the numbers below are real.
		}
		$pages = self::pages();
		$month = TextTwin_Visits::totals( TextTwin_Visits::DAYS );
		$week  = TextTwin_Visits::totals( 7 );
		$top   = $month['agents'] ? TextTwin_Visits::label( key( $month['agents'] ) ) : '';
		if ( ! $s['enabled'] ) {
			echo '<div class="tt-banner tt-banner--off">';
			self::i( 'pause', 22 );
			echo '<div><strong>' . esc_html__( 'TextTwin is turned off.', 'texttwin' ) . '</strong> ' . esc_html__( 'AI tools get your normal pages until you turn it back on.', 'texttwin' ) . '</div><a class="button button-primary" href="' . esc_url( TextTwin_Admin::page_url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Open settings', 'texttwin' ) . '</a></div>';
		}
		self::empty_note( $s );
		echo '<div class="tt-tiles">';
		self::tile( 'page', __( 'Pages with a text twin', 'texttwin' ), null === $pages ? '–' : number_format_i18n( $pages[0] ), null === $pages ? __( 'Counted when the list is first opened', 'texttwin' ) : ( $pages[1] > $pages[0] ? sprintf( /* translators: %s: published pages */ __( 'of %s published', 'texttwin' ), number_format_i18n( $pages[1] ) ) : __( 'All your chosen content', 'texttwin' ) ) );
		self::tile( 'eye', __( 'AI visits, last 30 days', 'texttwin' ), number_format_i18n( $month['total'] ), sprintf( /* translators: %s: visits */ __( '%s in the last 7 days', 'texttwin' ), number_format_i18n( $week['total'] ) ) );
		self::tile( 'spark', __( 'Most active AI tool', 'texttwin' ), '' !== $top ? $top : '–', '' !== $top ? sprintf( /* translators: %s: visits */ __( '%s visits this month', 'texttwin' ), number_format_i18n( reset( $month['agents'] ) ) ) : __( 'Waiting for the first visit', 'texttwin' ) );
		self::tile( 'chat', __( 'Opened during a chat', 'texttwin' ), number_format_i18n( $month['live'] ), __( 'While someone asked an AI a question', 'texttwin' ) );
		echo '</div>';

		echo '<div class="tt-row">';
		echo '<section class="tt-card tt-card--wide"><div class="tt-card__head"><h2>' . esc_html__( 'AI visits per day', 'texttwin' ) . '</h2><a href="' . esc_url( TextTwin_Admin::page_url( array( 'tab' => 'visits' ) ) ) . '">' . esc_html__( 'See details', 'texttwin' ) . '</a></div>';
		self::bar_chart( 30 );
		echo '</section>';
		echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html__( 'Who reads your site', 'texttwin' ) . '</h2><span class="tt-muted">' . esc_html__( 'Last 30 days', 'texttwin' ) . '</span></div>';
		self::donut( 30 );
		echo '</section></div>';

		self::files_card( $s );
		self::how_it_works();
	}

	/** Names the pages that have no text copy, and why. */
	private static function empty_note( array $s ) {
		$data  = get_transient( TextTwin_Builder::CACHE );
		$empty = ( $s['enabled'] && is_array( $data ) && ! empty( $data['empty'] ) ) ? array_map( 'intval', $data['empty'] ) : array();
		if ( ! $empty ) {
			return;
		}
		$count = count( $empty );
		$links = array();
		foreach ( array_slice( $empty, 0, 5 ) as $id ) {
			$links[] = '<a href="' . esc_url( (string) get_permalink( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a>';
		}
		echo '<div class="tt-banner"><span>';
		self::i( 'page', 22 );
		echo '</span><div><strong>' . esc_html( sprintf( /* translators: %s: number of pages */ _n( '%s page has no text copy.', '%s pages have no text copy.', $count, 'texttwin' ), number_format_i18n( $count ) ) ) . '</strong> ';
		echo esc_html__( 'TextTwin found no text in the WordPress editor there. The page may be empty, or its text may live in another page builder or in custom fields. AI tools are sent to the normal page instead.', 'texttwin' );
		echo '<br>' . wp_kses_post( implode( ', ', $links ) );
		if ( $count > 5 ) {
			/* translators: %s: number of pages */
			echo ' ' . esc_html( sprintf( __( 'and %s more', 'texttwin' ), number_format_i18n( $count - 5 ) ) );
		}
		echo '</div></div>';
	}

	/** Links to the files TextTwin makes. */
	public static function files_card( array $s ) {
		if ( ! $s['enabled'] ) {
			return;
		}
		$rows = array();
		if ( home_url( '/llms.txt' ) !== $s['list_url'] ) {
			$rows[] = array( __( 'TextTwin\'s list of all pages', 'texttwin' ), $s['list_url'], __( 'Your SEO plugin makes llms.txt, so TextTwin keeps its own list here.', 'texttwin' ) );
		}
		/* translators: %s: plugin or file that makes llms.txt */
		$rows[] = array( 'llms.txt', home_url( '/llms.txt' ), '' !== $s['index_owner'] ? sprintf( __( 'Made by %s. TextTwin leaves it alone.', 'texttwin' ), $s['index_owner'] ) : __( 'The list of every page, for AI tools.', 'texttwin' ) );
		/* translators: %s: plugin or file that makes llms-full.txt */
		$rows[] = array( 'llms-full.txt', home_url( '/llms-full.txt' ), '' !== $s['full_owner'] ? sprintf( __( 'Made by %s. TextTwin leaves it alone.', 'texttwin' ), $s['full_owner'] ) : __( 'Every page in one file.', 'texttwin' ) );
		echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html__( 'Your Files', 'texttwin' ) . '</h2></div><ul class="tt-files">';
		foreach ( $rows as $row ) {
			echo '<li><span class="tt-files__icon">';
			self::i( 'page', 18 );
			echo '</span><span class="tt-files__text"><strong>' . esc_html( $row[0] ) . '</strong><span class="tt-muted">' . esc_html( $row[2] ) . '</span></span><a class="button" href="' . esc_url( $row[1] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open', 'texttwin' ) . ' ';
			self::i( 'external', 14 );
			echo '</a></li>';
		}
		echo '<li><span class="tt-files__icon">';
		self::i( 'page', 18 );
		echo '</span><span class="tt-files__text"><strong>' . esc_html__( 'Each page', 'texttwin' ) . '</strong><code>' . esc_html( home_url( '/' . $s['guides_dir'] . '/' ) . '[slug].txt' ) . '</code></span></li>';
		echo '</ul></section>';
	}

	/** Three steps that show what TextTwin does. */
	public static function how_it_works() {
		$steps = array(
			array( 'page', __( 'Your page', 'texttwin' ), __( 'Menus, pop-ups, scripts and page builder code around your words.', 'texttwin' ) ),
			array( 'spark', __( 'Its text twin', 'texttwin' ), __( 'TextTwin keeps the headings, text, lists, tables and links, and nothing else.', 'texttwin' ) ),
			array( 'chat', __( 'AI reads it', 'texttwin' ), __( 'ChatGPT, Claude and others read the clean copy quickly and correctly.', 'texttwin' ) ),
		);
		echo '<section class="tt-how"><h2>' . esc_html__( 'How TextTwin Works', 'texttwin' ) . '</h2><ol class="tt-how__steps">';
		foreach ( $steps as $n => $step ) {
			echo '<li><span class="tt-how__icon">';
			self::i( $step[0], 22 );
			echo '</span><strong>' . esc_html( $step[1] ) . '</strong><span>' . esc_html( $step[2] ) . '</span></li>';
			if ( $n < 2 ) {
				echo '<li class="tt-how__arrow" aria-hidden="true">';
				self::i( 'arrow', 22 );
				echo '</li>';
			}
		}
		echo '</ol></section>';
	}

	/** The AI Visits tab. */
	public static function visits() {
		$s     = TextTwin_Settings::get();
		$week  = TextTwin_Visits::totals( 7 );
		$month = TextTwin_Visits::totals( TextTwin_Visits::DAYS );
		$data  = TextTwin_Visits::data();
		if ( isset( $_GET['texttwin_reset'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message.
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'The counts were cleared. Counting starts again from now.', 'texttwin' ) . '</p></div>';
		}
		if ( empty( $s['count_visits'] ) ) {
			echo '<div class="tt-banner tt-banner--off"><div>' . esc_html__( 'Counting is turned off with the texttwin_settings filter.', 'texttwin' ) . '</div></div>';
		}
		$lead = TextTwin_Visits::sentence( 7 ) ? TextTwin_Visits::sentence( 7 ) : TextTwin_Visits::sentence( TextTwin_Visits::DAYS );
		echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html__( 'AI visits per day', 'texttwin' ) . '</h2><span class="tt-muted">' . esc_html__( 'Last 30 days', 'texttwin' ) . '</span></div>';
		echo '<p class="tt-lead">' . esc_html( '' !== $lead ? $lead : __( 'No AI tool has opened your text copies yet. AI tools find new files at their own pace, so this can take a few weeks.', 'texttwin' ) ) . '</p>';
		self::bar_chart( 30, 1080 );
		echo '</section>';

		echo '<div class="tt-row">';
		echo '<section class="tt-card tt-card--wide"><div class="tt-card__head"><h2>' . esc_html__( 'By AI tool', 'texttwin' ) . '</h2></div>';
		if ( $month['agents'] ) {
			echo '<table class="tt-table"><thead><tr><th>' . esc_html__( 'AI tool', 'texttwin' ) . '</th><th class="tt-num">' . esc_html__( 'Last 7 days', 'texttwin' ) . '</th><th class="tt-num">' . esc_html__( 'Last 30 days', 'texttwin' ) . '</th></tr></thead><tbody>';
			foreach ( $month['agents'] as $key => $n ) {
				echo '<tr><td><span class="tt-swatch" style="background:' . esc_attr( self::COLORS[ self::color_key( $key ) ] ) . '"></span>' . esc_html( TextTwin_Visits::label( $key ) ) . '</td><td class="tt-num">' . esc_html( number_format_i18n( isset( $week['agents'][ $key ] ) ? $week['agents'][ $key ] : 0 ) ) . '</td><td class="tt-num">' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
			}
			echo '</tbody></table>';
			if ( $month['total'] ) {
				$live = round( $month['live'] / $month['total'] * 100 );
				echo '<div class="tt-split"><div class="tt-split__bar" role="img" aria-label="' . esc_attr( sprintf( /* translators: 1: percent during chats, 2: percent other */ __( '%1$s%% opened during a chat, %2$s%% by crawlers', 'texttwin' ), $live, 100 - $live ) ) . '"><span class="tt-split__live" style="width:' . esc_attr( $live ) . '%"></span><span class="tt-split__crawl" style="width:' . esc_attr( 100 - $live ) . '%"></span></div>';
				echo '<ul class="tt-legend"><li><span class="tt-swatch tt-swatch--live"></span>' . esc_html( sprintf( /* translators: 1: number, 2: percent */ __( 'During a chat: %1$s (%2$s%%)', 'texttwin' ), number_format_i18n( $month['live'] ), $live ) ) . '</li><li><span class="tt-swatch tt-swatch--crawl"></span>' . esc_html( sprintf( /* translators: 1: number, 2: percent */ __( 'Crawling and search: %1$s (%2$s%%)', 'texttwin' ), number_format_i18n( $month['total'] - $month['live'] ), 100 - $live ) ) . '</li></ul></div>';
			}
		} else {
			echo '<p class="tt-muted">' . esc_html__( 'Each AI tool appears here after its first visit.', 'texttwin' ) . '</p>';
		}
		echo '</section>';
		echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html__( 'Share by tool', 'texttwin' ) . '</h2></div>';
		self::donut( 30 );
		echo '</section></div>';

		echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html__( 'Most opened pages', 'texttwin' ) . '</h2></div>';
		$pages = TextTwin_Visits::top_pages( 10 );
		if ( $pages ) {
			$most = max( 1, (int) reset( $pages )['n'] );
			echo '<ul class="tt-meters">';
			foreach ( $pages as $path => $page ) {
				echo '<li><span class="tt-meters__name"><a href="' . esc_url( home_url( $path ) ) . '" target="_blank" rel="noopener">' . esc_html( $path ) . '</a><span class="tt-muted">';
				/* translators: 1: AI tool name, 2: how long ago */
				echo esc_html( sprintf( __( 'Last opened by %1$s, %2$s ago', 'texttwin' ), TextTwin_Visits::label( $page['by'] ), human_time_diff( (int) $page['last'] ) ) );
				echo '</span></span><span class="tt-meters__bar"><span style="width:' . esc_attr( max( 2, round( (int) $page['n'] / $most * 100 ) ) ) . '%"></span></span><span class="tt-meters__fig">' . esc_html( number_format_i18n( (int) $page['n'] ) ) . '</span></li>';
			}
			echo '</ul>';
		} else {
			echo '<p class="tt-muted">' . esc_html__( 'The pages AI tools open most will be listed here.', 'texttwin' ) . '</p>';
		}
		echo '</section>';

		echo '<p class="tt-note">' . esc_html__( 'AI tools say who they are when they visit, and TextTwin counts the ones that name themselves. Visits answered by a page cache or CDN never reach WordPress, and any program can claim to be an AI tool, so treat these numbers as a guide. TextTwin stores only the tool\'s name, the day and the address it opened, never IP addresses, and nothing is sent anywhere.', 'texttwin' );
		if ( $data['since'] ) {
			/* translators: %s: date */
			echo ' ' . esc_html( sprintf( __( 'Counting since %s.', 'texttwin' ), wp_date( get_option( 'date_format' ), $data['since'] ) ) );
		}
		echo '</p>';
		if ( $month['total'] || $data['pages'] ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'' . esc_js( __( 'Clear all AI visit counts? This cannot be undone.', 'texttwin' ) ) . '\');"><input type="hidden" name="action" value="texttwin_reset_visits" />';
			wp_nonce_field( 'texttwin_reset_visits' );
			echo '<button type="submit" class="button-link tt-reset">' . esc_html__( 'Clear the counts', 'texttwin' ) . '</button></form>';
		}
	}
}
