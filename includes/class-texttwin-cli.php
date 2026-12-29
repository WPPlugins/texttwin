<?php
/**
 * WP-CLI commands: wp texttwin status | rebuild | print <index|full|slug>
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TextTwin_CLI {

	/**
	 * Shows the file addresses and how many items are included.
	 */
	public function status() {
		$s    = TextTwin_Settings::get();
		$data = TextTwin_Builder::data();
		WP_CLI::line( 'Enabled:     ' . ( $s['enabled'] ? 'yes' : 'no' ) );
		WP_CLI::line( 'Content:     ' . implode( ', ', $s['post_types'] ) );
		WP_CLI::line( 'Grouped by:  ' . $s['group_by'] );
		WP_CLI::line( 'Items:       ' . (int) $data['count'] );
		WP_CLI::line( 'Index:       ' . home_url( '/llms.txt' ) );
		if ( $s['full_file'] ) {
			WP_CLI::line( 'Full file:   ' . home_url( '/llms-full.txt' ) );
		}
		WP_CLI::line( 'Item files:  ' . home_url( '/' . $s['guides_dir'] . '/' ) . '[slug].txt' );
	}

	/**
	 * Clears the cache and builds the files again.
	 */
	public function rebuild() {
		TextTwin_Builder::flush();
		$data = TextTwin_Builder::data();
		WP_CLI::success( sprintf( 'Rebuilt with %d items.', (int) $data['count'] ) );
	}

	/**
	 * Prints a file.
	 *
	 * <which>
	 * : "index", "full", or an item slug.
	 *
	 * @subcommand print
	 */
	public function print_file( $args ) {
		$which = isset( $args[0] ) ? $args[0] : 'index';
		$data  = TextTwin_Builder::data();
		if ( 'index' === $which ) {
			WP_CLI::line( $data['index'] );
			return;
		}
		if ( 'full' === $which ) {
			WP_CLI::line( TextTwin_Builder::full() );
			return;
		}
		$text = TextTwin_Builder::guide( sanitize_title( $which ) );
		if ( null === $text ) {
			WP_CLI::error( 'No included item with that slug.' );
		}
		WP_CLI::line( $text );
	}
}
