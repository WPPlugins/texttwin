<?php
/**
 * Removes everything the plugin stored when it is deleted from the Plugins screen.
 *
 * @package AI_Text_Files
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

function texttwin_uninstall_site() {
	delete_option( 'texttwin_settings' );
	delete_transient( 'texttwin_cache' );
	delete_transient( 'texttwin_keys' );
	delete_transient( 'texttwin_items' );
	delete_transient( 'texttwin_lookup' );
	delete_option( 'texttwin_changed' );
	delete_option( 'texttwin_epoch' );
	delete_option( 'texttwin_defaults' );
	wp_clear_scheduled_hook( 'texttwin_rebuild' );
	delete_option( 'texttwin_lock' );
	delete_transient( 'texttwin_activated' );
	delete_post_meta_by_key( '_texttwin_exclude' );
	delete_option( 'texttwin_since' );
	delete_option( 'texttwin_ai_visits' );
	delete_option( 'texttwin_ai_log' );
	delete_option( 'texttwin_ai_lock' );
	delete_option( 'texttwin_access' );
	delete_option( 'texttwin_robots_allow' );
	delete_transient( 'texttwin_check_token' );
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $texttwin_site_id ) {
		switch_to_blog( $texttwin_site_id );
		texttwin_uninstall_site();
		restore_current_blog();
	}
} else {
	texttwin_uninstall_site();
}

delete_metadata( 'user', 0, 'texttwin_review', '', true );
