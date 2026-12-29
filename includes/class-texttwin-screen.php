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
			'access'   => __( 'AI Access', 'texttwin' ),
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
			'access'   => '<path d="M12 3l7 3v5c0 4.6-2.9 8.3-7 10-4.1-1.7-7-5.4-7-10V6z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
			'cross'    => '<path d="M6 6l12 12M18 6L6 18"/>',
			'alert'    => '<path d="M12 4 3 20h18z"/><path d="M12 10v4M12 17v.01"/>',
			'wait'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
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

	/** AI visits per week for the last full weeks, as a line. Prints nothing until there are three weeks. */
	private static function trend_line() {
		$data  = TextTwin_Visits::data();
		$weeks = $data['since'] ? min( 10, (int) floor( ( time() - $data['since'] ) / WEEK_IN_SECONDS ) ) : 0;
		if ( $weeks < 3 ) {
			return false;
		}
		$counts = array();
		for ( $n = $weeks - 1; $n >= 0; $n-- ) {
			$counts[] = TextTwin_Visits::totals( 7, 1 + 7 * $n )['total'];
		}
		$most = max( $counts );
		if ( ! $most ) {
			return false;
		}
		$points = array();
		foreach ( $counts as $n => $count ) {
			$points[] = round( 4 + 252 * $n / ( $weeks - 1 ), 1 ) . ',' . round( 62 - 52 * $count / $most, 1 );
		}
		$last  = explode( ',', end( $points ) );
		$label = sprintf( /* translators: 1: number of weeks, 2: visits in the first week, 3: visits in the last week */ __( 'AI visits per week over %1$d weeks, from %2$s to %3$s', 'texttwin' ), $weeks, number_format_i18n( $counts[0] ), number_format_i18n( end( $counts ) ) );
		echo '<figure class="tt-hero__trend"><svg viewBox="0 0 260 68" role="img" aria-label="' . esc_attr( $label ) . '"><polygon points="4,66 ' . esc_attr( implode( ' ', $points ) ) . ' 256,66"/><polyline points="' . esc_attr( implode( ' ', $points ) ) . '"/><circle cx="' . esc_attr( $last[0] ) . '" cy="' . esc_attr( $last[1] ) . '" r="4"/></svg>';
		/* translators: 1: visits in the first week, 2: visits in the last week */
		echo '<figcaption><span>' . esc_html( number_format_i18n( $counts[0] ) ) . '</span><span>' . esc_html__( 'AI visits per week', 'texttwin' ) . '</span><strong>' . esc_html( number_format_i18n( end( $counts ) ) ) . '</strong></figcaption></figure>';
		return true;
	}

	/**
	 * One figure with the bars that explain it.
	 *
	 * @param string $color  blue, orange, green or purple.
	 * @param string $number The figure.
	 * @param string $label  What it counts.
	 * @param array  $bars   Up to two: array( label, amount for the bar, amount in words ).
	 * @param string $change Such as "+151%", or ''.
	 * @param string $note   Shown when there are no bars.
	 */
	private static function fact( $color, $number, $label, array $bars, $change = '', $note = '' ) {
		echo '<div class="tt-fact tt-fact--' . esc_attr( $color ) . '"><div class="tt-fact__top"><span class="tt-fact__number">' . esc_html( $number ) . '</span>';
		echo '' !== $change ? '<span class="tt-fact__change">' . esc_html( $change ) . '</span>' : '';
		echo '</div><h3>' . esc_html( $label ) . '</h3>';
		if ( $bars ) {
			$most = max( 1, max( array_map( 'intval', array_column( $bars, 1 ) ) ) );
			echo '<ul class="tt-fact__bars">';
			foreach ( $bars as $n => $bar ) {
				echo '<li' . ( $n === count( $bars ) - 1 ? ' class="is-now"' : '' ) . '><span>' . esc_html( $bar[0] ) . '</span><i><b style="width:' . esc_attr( $bar[1] ? max( 1.5, round( $bar[1] / $most * 100, 1 ) ) : 0 ) . '%"></b></i><em>' . esc_html( $bar[2] ) . '</em></li>';
			}
			echo '</ul>';
		} elseif ( '' !== $note ) {
			echo '<p class="tt-muted">' . esc_html( $note ) . '</p>';
		}
		echo '</div>';
	}

	/** Bars and change for something compared with the period before. */
	private static function compared( array $part ) {
		if ( ! $part['days'] || ! ( $part['now'] + $part['was'] ) ) {
			return array( array(), '' );
		}
		$gap = $part['now'] - $part['was'];
		// A percentage of a small number sounds bigger than it is, so small numbers show the difference itself.
		$change = $part['was'] >= 20 ? round( $gap / $part['was'] * 100 ) : $gap;
		$change = $gap ? ( $gap > 0 ? '+' : '−' ) . number_format_i18n( abs( $change ) ) . ( $part['was'] >= 20 ? '%' : '' ) : '';
		return array(
			array(
				/* translators: %d: number of days */
				array( sprintf( __( '%d days before', 'texttwin' ), $part['days'] ), $part['was'], number_format_i18n( $part['was'] ) ),
				/* translators: %d: number of days */
				array( sprintf( __( 'Last %d days', 'texttwin' ), $part['days'] ), $part['now'], number_format_i18n( $part['now'] ) ),
			),
			$change,
		);
	}

	/** "Is it working?": the honest answer from this site's own counts, including "too early to tell". */
	private static function progress_card( array $s, array $progress, $pages ) {
		if ( ! $s['enabled'] || empty( $s['count_visits'] ) ) {
			return;
		}
		$says = array(
			'up'    => array( __( 'Yes, it is getting better', 'texttwin' ), __( 'AI tools do more with your site than before.', 'texttwin' ) ),
			'same'  => array( __( 'Steady', 'texttwin' ), __( 'AI tools do about as much with your site as before.', 'texttwin' ) ),
			'mixed' => array( __( 'Mixed', 'texttwin' ), __( 'One number is up and the other is down.', 'texttwin' ) ),
			'down'  => array( __( 'It is going down', 'texttwin' ), __( 'AI tools do less with your site than before. Run the AI access check to see whether something started blocking them.', 'texttwin' ) ),
			'early' => array( __( 'Too early to tell', 'texttwin' ), $progress['wait'] ? __( 'TextTwin compares only when it has enough days.', 'texttwin' ) : __( 'There are too few AI visits to compare. Small numbers go up and down by chance, so TextTwin does not guess.', 'texttwin' ) ),
		);
		$say  = $says[ $progress['verdict'] ];
		$data = TextTwin_Visits::data();
		echo '<section class="tt-hero tt-hero--' . esc_attr( $progress['verdict'] ) . '"><div class="tt-hero__side"><p class="tt-hero__ask">' . esc_html__( 'Is it working?', 'texttwin' ) . '</p><h2>' . esc_html( $say[0] ) . '</h2><p>' . esc_html( $say[1] ) . '</p>';
		if ( $progress['wait'] ) {
			$day = max( 1, 15 - $progress['wait'] );
			/* translators: 1: day number, 2: days needed */
			echo '<div class="tt-hero__wait"><i><b style="width:' . esc_attr( round( $day / 15 * 100 ) ) . '%"></b></i><span>' . esc_html( sprintf( __( 'Day %1$d of %2$d', 'texttwin' ), $day, 15 ) ) . '</span></div>';
		} else {
			self::trend_line();
		}
		if ( $pages ) {
			$words = $pages[1] > $pages[0]
				/* translators: 1: pages with a copy, 2: published pages */
				? sprintf( __( '%1$s of %2$s pages have a text twin', 'texttwin' ), number_format_i18n( $pages[0] ), number_format_i18n( $pages[1] ) )
				/* translators: %s: number of pages */
				: sprintf( _n( '%s page has a text twin', '%s pages have a text twin', $pages[0], 'texttwin' ), number_format_i18n( $pages[0] ) );
			echo '<p class="tt-hero__pages">';
			self::i( 'page', 16 );
			echo esc_html( $words ) . '</p>';
		}
		echo '</div><div class="tt-hero__facts">';

		$from = $data['since_all'] ? sprintf( /* translators: %s: date */ __( 'Counting since %s', 'texttwin' ), wp_date( get_option( 'date_format' ), $data['since_all'] ) ) : '';
		list( $bars, $change ) = self::compared( $progress['copies'] );
		self::fact( 'blue', number_format_i18n( $bars ? $progress['copies']['now'] : TextTwin_Visits::totals( TextTwin_Visits::DAYS )['total'] ), __( 'times AI tools opened your text copies', 'texttwin' ), $bars, $change, __( 'In the last 30 days', 'texttwin' ) );
		list( $bars, $change ) = self::compared( $progress['people'] );
		self::fact( 'orange', number_format_i18n( $bars ? $progress['people']['now'] : TextTwin_Visits::people( TextTwin_Visits::DAYS )[0] ), __( 'people came to you from AI tools', 'texttwin' ), $bars, $change, $from );

		$sizes = TextTwin_Access::sizes();
		if ( $sizes ) {
			$small = size_format( $sizes[1], $sizes[1] < 10240 ? 1 : 0 );
			self::fact(
				'green',
				/* translators: %s: percent */
				sprintf( __( '%s%%', 'texttwin' ), number_format_i18n( min( 99, floor( ( 1 - $sizes[1] / $sizes[0] ) * 100 ) ) ) ),
				__( 'less for an AI tool to dig through', 'texttwin' ),
				array( array( __( 'Your page', 'texttwin' ), $sizes[0], size_format( $sizes[0] ) ), array( __( 'Its text twin', 'texttwin' ), $sizes[1], $small ) )
			);
		} else {
			self::fact( 'green', '?', __( 'less for an AI tool to dig through', 'texttwin' ), array(), '', __( 'Run the AI access check to measure it', 'texttwin' ) );
		}

		// The same days as the first figure, so the two agree, but never from before both were counted.
		$ago    = $progress['copies']['days'] ? 1 : 0;
		$days   = $progress['copies']['days'] ? $progress['copies']['days'] : TextTwin_Visits::DAYS;
		$days   = $data['since_all'] ? min( $days, (int) floor( ( time() - $data['since_all'] ) / DAY_IN_SECONDS ) + 1 - $ago ) : 0;
		$copies = $days > 0 ? TextTwin_Visits::totals( $days, $ago )['total'] : 0;
		$html   = $days > 0 ? TextTwin_Visits::html_reads( $days, $ago ) : 0;
		if ( $copies + $html >= 10 ) {
			self::fact(
				'purple',
				/* translators: %s: percent */
				sprintf( __( '%s%%', 'texttwin' ), number_format_i18n( round( $copies / ( $copies + $html ) * 100 ) ) ),
				__( 'of what AI tools opened was a text copy', 'texttwin' ),
				array( array( __( 'Normal pages', 'texttwin' ), $html, number_format_i18n( $html ) ), array( __( 'Text copies', 'texttwin' ), $copies, number_format_i18n( $copies ) ) )
			);
		} else {
			self::fact( 'purple', '?', __( 'of what AI tools opened was a text copy', 'texttwin' ), array(), '', __( 'Shown after 10 AI visits', 'texttwin' ) );
		}
		echo '<p class="tt-hero__note">' . esc_html__( 'Real counts from your own site. They cannot show how often AI tools mention you, and other things, such as new content, can move them too. Visits answered by a page cache are not counted.', 'texttwin' ) . '</p></div></section>';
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
		if ( ! $s['enabled'] ) {
			echo '<div class="tt-banner tt-banner--off">';
			self::i( 'pause', 22 );
			echo '<div><strong>' . esc_html__( 'TextTwin is turned off.', 'texttwin' ) . '</strong> ' . esc_html__( 'AI tools get your normal pages until you turn it back on.', 'texttwin' ) . '</div><a class="button button-primary" href="' . esc_url( TextTwin_Admin::page_url( array( 'tab' => 'settings' ) ) ) . '">' . esc_html__( 'Open settings', 'texttwin' ) . '</a></div>';
		}
		$progress = TextTwin_Visits::progress();
		self::progress_card( $s, $progress, $pages );
		self::access_note( $s );
		self::empty_note( $s );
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

	/** What each status of the access check looks like: class, icon, words. */
	private static function access_states() {
		return array(
			'open'    => array( 'good', 'check', __( 'Can get in', 'texttwin' ) ),
			'part'    => array( 'warn', 'alert', __( 'Partly blocked', 'texttwin' ) ),
			'blocked' => array( 'bad', 'cross', __( 'Blocked', 'texttwin' ) ),
			'busy'    => array( 'none', 'wait', __( 'Not sure', 'texttwin' ) ),
			'unknown' => array( 'none', 'wait', __( 'Not checked', 'texttwin' ) ),
		);
	}

	/** A status with its icon, so it never depends on colour alone. */
	private static function chip( $status ) {
		$states = self::access_states();
		$state  = isset( $states[ $status ] ) ? $states[ $status ] : $states['unknown'];
		echo '<span class="tt-chip tt-chip--' . esc_attr( $state[0] ) . '">';
		self::i( $state[1], 14 );
		echo esc_html( $state[2] ) . '</span>';
	}

	/** One line on the Overview: the last access check, or an invitation to run it. */
	private static function access_note( array $s ) {
		if ( ! $s['enabled'] ) {
			return;
		}
		$result   = TextTwin_Access::last();
		$statuses = TextTwin_Access::statuses();
		$tools    = TextTwin_Access::tools();
		$url      = TextTwin_Admin::page_url( array( 'tab' => 'access' ) );
		echo '<section class="tt-access-line"><span class="tt-tile__icon">';
		self::i( 'access', 20 );
		echo '</span><div class="tt-access-line__text"><strong>' . esc_html__( 'Can AI tools open your site?', 'texttwin' ) . '</strong>';
		if ( ! $statuses ) {
			echo '<span class="tt-muted">' . esc_html( $result ? __( 'The last check could not finish.', 'texttwin' ) : __( 'Firewalls and hosts sometimes block them without telling you.', 'texttwin' ) ) . '</span></div>';
			echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Check now', 'texttwin' ) . '</a></section>';
			return;
		}
		/* translators: %s: how long ago, such as "2 days" */
		echo '<span class="tt-muted">' . esc_html( sprintf( __( 'Checked %s ago', 'texttwin' ), human_time_diff( (int) $result['time'] ) ) ) . '</span></div><ul class="tt-access-line__list">';
		foreach ( $statuses as $key => $status ) {
			echo '<li><span>' . esc_html( $tools[ $key ][0] ) . '</span>';
			self::chip( $status );
			echo '</li>';
		}
		echo '</ul><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'See details', 'texttwin' ) . '</a></section>';
	}

	/** The AI Access tab. */
	public static function access() {
		$result   = TextTwin_Access::last();
		$statuses = TextTwin_Access::statuses();
		$tools    = TextTwin_Access::tools();
		echo '<section class="tt-card tt-access-lead"><div><h2>' . esc_html__( 'Can AI tools open your site?', 'texttwin' ) . '</h2>';
		echo '<p class="tt-muted">' . esc_html__( 'A firewall, a host or a security plugin can turn AI tools away without telling you, and then they cannot read your site at all. This opens one of your pages under each AI tool\'s name to see who gets in.', 'texttwin' ) . '</p>';
		echo '<p class="tt-access-progress" role="status" aria-live="polite">';
		if ( $result ) {
			/* translators: %s: how long ago, such as "2 days" */
			echo esc_html( sprintf( __( 'Last checked %s ago.', 'texttwin' ), human_time_diff( (int) $result['time'] ) ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only starts the check after a change; the check has its own nonce.
		echo '</p></div><button type="button" class="button button-primary button-hero" data-tt-check' . ( isset( $_GET['texttwin_run'] ) ? ' data-tt-run' : '' ) . '>' . esc_html( $result ? __( 'Check again', 'texttwin' ) : __( 'Check now', 'texttwin' ) ) . '</button></section>';
		echo '<noscript><div class="tt-banner"><div>' . esc_html__( 'The check needs JavaScript. Please turn it on in your browser.', 'texttwin' ) . '</div></div></noscript>';

		if ( $result && ! empty( $result['stop'] ) ) {
			self::guide( TextTwin_Fixes::stopped( $result ) );
			return;
		}
		if ( ! $statuses ) {
			return;
		}

		self::access_advice( $result );
		$jobs = array(
			'chat'   => __( 'Opens pages during a chat', 'texttwin' ),
			'search' => __( 'Finds pages for answers', 'texttwin' ),
			'train'  => __( 'Collects training data', 'texttwin' ),
		);
		echo '<div class="tt-access-grid">';
		foreach ( $tools as $key => $tool ) {
			$got = isset( $result['tools'][ $key ] ) ? $result['tools'][ $key ] : array( 'page' => array(), 'copy' => '' );
			echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html( $tool[0] ) . '</h2>';
			self::chip( $statuses[ $key ] );
			echo '</div><ul class="tt-access-rows">';
			foreach ( $tool[1] as $name => $crawler ) {
				$row = isset( $got['page'][ $name ] ) ? $got['page'][ $name ] : 'unknown';
				$say = '';
				if ( 'open' === $row && in_array( $name, $result['robots'], true ) ) {
					$row = 'blocked';
					$say = __( 'Your robots.txt asks it to stay away', 'texttwin' );
				} elseif ( 'blocked' === $row ) {
					$say = __( 'Turned away when it opened your page', 'texttwin' );
				} elseif ( 'busy' === $row ) {
					$say = __( 'Your site asked it to slow down', 'texttwin' );
				}
				self::access_row( $jobs[ $crawler[0] ], $name, $row, $say, 'train' === $crawler[0] );
			}
			if ( '' !== $got['copy'] ) {
				// The copy is opened by the crawler that works during chats, so its robots.txt rules count here too.
				$asked = ( 'open' === $got['copy'] && in_array( (string) key( $tool[1] ), $result['robots'], true ) );
				$say   = $asked ? __( 'Your robots.txt asks it to stay away', 'texttwin' ) : ( 'blocked' === $got['copy'] ? __( 'Turned away when it opened the copy', 'texttwin' ) : '' );
				self::access_row( __( 'Reads the text copy', 'texttwin' ), '', $asked ? 'blocked' : $got['copy'], $say, false );
			}
			echo '</ul>';
			$seen = TextTwin_Visits::last_seen( $key );
			echo '<p class="tt-access-seen">';
			self::i( 'eye', 15 );
			/* translators: %s: date */
			echo esc_html( $seen ? sprintf( __( 'Last real visit to a copy: %s', 'texttwin' ), wp_date( get_option( 'date_format' ), $seen ) ) : __( 'No real visit to a copy yet', 'texttwin' ) ) . '</p></section>';
		}
		echo '</div>';

		echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html__( 'Your robots.txt and other AI tools', 'texttwin' ) . '</h2><a href="' . esc_url( TextTwin_Fixes::robots_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'View robots.txt', 'texttwin' ) . '</a></div><ul class="tt-access-robots">';
		foreach ( TextTwin_Access::robots_only() as $label => $names ) {
			echo '<li><span>' . esc_html( $label ) . '</span>';
			self::chip( array_intersect( $names, $result['robots'] ) ? 'blocked' : 'open' );
			echo '</li>';
		}
		echo '</ul><p class="tt-muted">' . esc_html__( 'Firewalls recognize these by their network address, so only their robots.txt rules can be checked from here.', 'texttwin' ) . '</p></section>';

		echo '<p class="tt-note">' . esc_html__( 'The check uses each tool\'s name, but it runs from your own server. A firewall that also looks at network addresses can treat the real tool differently, and a server that reaches itself directly can skip your CDN. A real visit is the surest sign that a tool gets in. The check only opens your own site, and it is never counted as an AI visit.', 'texttwin' ) . '</p>';
	}

	/** One crawler or address in a tool's card. */
	private static function access_row( $job, $name, $status, $say, $optional ) {
		$states = self::access_states();
		$state  = isset( $states[ $status ] ) ? $states[ $status ] : $states['unknown'];
		$tone   = ( $optional && 'blocked' === $status ) ? 'none' : $state[0];
		echo '<li><span class="tt-access-mark tt-access-mark--' . esc_attr( $tone ) . '">';
		self::i( $state[1], 14 );
		echo '</span><span class="tt-access-rows__text"><strong>' . esc_html( $job ) . '</strong>';
		if ( '' !== $name ) {
			echo '<code>' . esc_html( $name ) . '</code>';
		}
		if ( '' !== $say ) {
			echo '<span class="tt-muted">' . esc_html( $say . ( $optional ? '. ' . __( 'This does not keep you out of answers.', 'texttwin' ) : '' ) ) . '</span>';
		} else {
			echo '<span class="screen-reader-text">' . esc_html( $state[2] ) . '</span>';
		}
		echo '</span></li>';
	}

	/** What was found, in one line, then a numbered guide for everything that needs fixing. */
	private static function access_advice( array $result ) {
		$guides   = TextTwin_Fixes::guides( $result );
		$training = TextTwin_Fixes::guides( $result, true );
		$let_in   = TextTwin_Conflicts::let_in_names();
		if ( ! $guides ) {
			echo '<div class="tt-banner tt-banner--good"><span>';
			self::i( 'check', 22 );
			echo '</span><div><strong>' . esc_html__( 'AI tools can get in.', 'texttwin' ) . '</strong> ' . esc_html__( 'ChatGPT, Claude and Perplexity can all open your page to answer questions.', 'texttwin' ) . '</div></div>';
		} else {
			echo '<div class="tt-banner"><span>';
			self::i( 'alert', 22 );
			echo '</span><div><strong>' . esc_html( sprintf( /* translators: %s: number of things */ _n( '%s thing to look at.', '%s things to look at.', count( $guides ), 'texttwin' ), number_format_i18n( count( $guides ) ) ) ) . '</strong> ' . esc_html__( 'The steps below let the AI tools in. Each one changes only what keeps them out, so your firewall and your other settings stay on. If you keep some out on purpose, leave those as they are.', 'texttwin' ) . '</div></div>';
			foreach ( $guides as $guide ) {
				self::guide( $guide );
			}
		}
		if ( $training ) {
			echo '<details class="tt-card tt-access-more"><summary>' . esc_html__( 'Crawlers that only collect training data are kept out. Want to let them in too?', 'texttwin' ) . '</summary><p class="tt-muted">' . esc_html__( 'This does not affect whether AI tools can use your site in answers, so there is nothing you need to do.', 'texttwin' ) . '</p>';
			foreach ( $training as $guide ) {
				self::guide( $guide );
			}
			echo '</details>';
		}
		if ( $let_in ) {
			echo '<section class="tt-card tt-access-letin"><div><strong>' . esc_html__( 'TextTwin lets these in through your robots.txt:', 'texttwin' ) . '</strong> ' . esc_html( implode( ', ', $let_in ) ) . '</div>';
			self::let_in_form( array(), __( 'Undo', 'texttwin' ) );
			echo '</section>';
		}
	}

	/** One numbered guide. */
	private static function guide( array $guide ) {
		echo '<section class="tt-card tt-guide"><h2>' . esc_html( $guide['title'] ) . '</h2>';
		if ( $guide['for'] ) {
			echo '<p class="tt-guide__for">';
			foreach ( $guide['for'] as $name ) {
				echo '<code>' . esc_html( $name ) . '</code> ';
			}
			echo '</p>';
		}
		echo '<p class="tt-guide__intro">' . esc_html( $guide['intro'] ) . '</p><ol class="tt-guide__steps">';
		foreach ( $guide['steps'] as $step ) {
			echo '<li><span>' . esc_html( $step ) . '</span></li>';
		}
		echo '</ol>';
		if ( $guide['allow'] ) {
			self::let_in_form( $guide['allow'], __( 'Let them in', 'texttwin' ) );
		}
		foreach ( $guide['copy'] as $copy ) {
			if ( '' === trim( $copy[1], " \n" ) ) {
				continue;
			}
			echo '<div class="tt-copy"><div class="tt-copy__head"><strong>' . esc_html( $copy[0] ) . '</strong><button type="button" class="button button-small" data-tt-copy>' . esc_html__( 'Copy', 'texttwin' ) . '</button></div><pre tabindex="0">' . esc_html( $copy[1] ) . '</pre></div>';
		}
		if ( '' !== $guide['undo'] ) {
			echo '<p class="tt-guide__undo"><strong>' . esc_html__( 'To undo it:', 'texttwin' ) . '</strong> ' . esc_html( $guide['undo'] ) . '</p>';
		}
		if ( $guide['links'] ) {
			echo '<p class="tt-guide__links">';
			foreach ( $guide['links'] as $link ) {
				$here = 0 === strpos( $link[1], admin_url() );
				echo '<a href="' . esc_url( $link[1] ) . '"' . ( $here ? '' : ' target="_blank" rel="noopener noreferrer"' ) . '>' . esc_html( $link[0] );
				if ( ! $here ) {
					echo ' ';
					self::i( 'external', 13 );
				}
				echo '</a>';
			}
			echo '</p>';
		}
		echo '</section>';
	}

	/** The button that changes the robots.txt WordPress makes, or puts it back. */
	private static function let_in_form( array $names, $label ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tt-letin"><input type="hidden" name="action" value="texttwin_let_in" />';
		wp_nonce_field( 'texttwin_let_in' );
		foreach ( $names as $name ) {
			echo '<input type="hidden" name="names[]" value="' . esc_attr( $name ) . '" />';
		}
		echo $names ? '' : '<input type="hidden" name="undo" value="1" />';
		echo '<button type="submit" class="button' . ( $names ? ' button-primary' : '' ) . '">' . esc_html( $label ) . '</button></form>';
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

	/** People who came from AI tools: which tool, and where they landed. */
	private static function people_cards() {
		$month = TextTwin_Visits::people( TextTwin_Visits::DAYS );
		$week  = TextTwin_Visits::people( 7 );
		echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html__( 'People who came from AI tools', 'texttwin' ) . '</h2></div>';
		if ( ! $month[1] ) {
			echo '<p class="tt-muted">' . esc_html__( 'When someone clicks a link to your site in ChatGPT, Perplexity or another AI tool, they are counted here. This is the clearest sign that AI tools recommend your site.', 'texttwin' ) . '</p></section>';
			return;
		}
		echo '<div class="tt-people"><table class="tt-table"><thead><tr><th>' . esc_html__( 'Came from', 'texttwin' ) . '</th><th class="tt-num">' . esc_html__( 'Last 7 days', 'texttwin' ) . '</th><th class="tt-num">' . esc_html__( 'Last 30 days', 'texttwin' ) . '</th></tr></thead><tbody>';
		foreach ( $month[1] as $key => $n ) {
			echo '<tr><td>' . esc_html( TextTwin_Visits::sender_label( $key ) ) . '</td><td class="tt-num">' . esc_html( number_format_i18n( isset( $week[1][ $key ] ) ? $week[1][ $key ] : 0 ) ) . '</td><td class="tt-num">' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
		}
		echo '</tbody></table><div><h3>' . esc_html__( 'Where they landed so far', 'texttwin' ) . '</h3><ul class="tt-landing">';
		foreach ( TextTwin_Visits::top_landing( 5 ) as $path => $page ) {
			echo '<li><a href="' . esc_url( home_url( $path ) ) . '" target="_blank" rel="noopener">' . esc_html( $path ) . '</a><strong>' . esc_html( number_format_i18n( (int) $page['n'] ) ) . '</strong></li>';
		}
		echo '</ul></div></div><p class="tt-muted">' . esc_html__( 'Google does not say which of its visitors came from AI Overviews, so those cannot be counted.', 'texttwin' ) . '</p></section>';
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

		self::people_cards();

		echo '<section class="tt-card"><div class="tt-card__head"><h2>' . esc_html__( 'Text copies AI tools open most', 'texttwin' ) . '</h2></div>';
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

		echo '<p class="tt-note">' . esc_html__( 'AI tools say who they are when they visit, and TextTwin counts the ones that name themselves. Visits answered by a page cache or CDN never reach WordPress, and any program can claim to be an AI tool, so treat these numbers as a guide. TextTwin stores only the tool\'s name, the day and the address that was opened, never IP addresses or anything else about a person, and nothing is sent anywhere.', 'texttwin' );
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
