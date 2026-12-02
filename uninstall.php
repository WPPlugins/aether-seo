<?php
/**
 * Uninstall: scheduled events and cached files always go. Settings, SEO
 * fields, redirects, the 404 log, the link index, AI traffic counts and the
 * change history stay (reinstalling brings everything back) unless
 * wp-config.php defines AETHER_SEO_REMOVE_DATA as true.
 *
 * @package AetherSEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Clean one site.
 *
 * @param bool $all Remove settings and data too.
 */
function aether_seo_uninstall_site( $all ) {
	global $wpdb;
	foreach ( array( 'aether_seo_daily', 'aether_seo_license_check', 'aether_seo_404_prune', 'aether_seo_links_cron', 'aether_seo_broken_cron', 'aether_seo_traffic_prune', 'aether_seo_history_prune', 'aether_seo_report_check', 'aether_seo_visibility_week', 'aether_seo_visibility_prompt', 'aether_seo_alt_job' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
	// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_aether\\_%' OR option_name LIKE '\\_transient\\_timeout\\_aether\\_%'" );
	delete_option( 'aether_seo_content_v' );
	delete_transient( 'aether_seo_health' );
	if ( ! $all ) {
		return;
	}
	foreach ( array( 'aether_seo', 'aether_seo_db', 'aether_seo_import_log', 'aether_seo_license', 'aether_seo_indexnow_key', 'aether_seo_indexnow_log', 'aether_seo_visibility', 'aether_seo_report_last', 'aether_seo_report_base', 'aether_seo_report_token', 'aether_seo_report_history', 'aether_seo_report_sent', 'aether_seo_setup_done', 'aether_seo_links_cursor', 'aether_seo_own_tabs' ) as $option ) {
		delete_option( $option );
	}
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_aether\\_%'" );
	$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE '\\_aether\\_%'" );
	foreach ( array( 'redirects', '404', 'links', 'bots', 'refs', 'history', 'visibility' ) as $aether_seo_table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'aether_' . $aether_seo_table ) );
	}
	// phpcs:enable
}

$aether_seo_all = defined( 'AETHER_SEO_REMOVE_DATA' ) && AETHER_SEO_REMOVE_DATA;
if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $aether_seo_blog ) {
		switch_to_blog( $aether_seo_blog );
		aether_seo_uninstall_site( $aether_seo_all );
		restore_current_blog();
	}
	if ( $aether_seo_all ) {
		delete_site_option( 'aether_seo_network' );
		delete_site_option( 'aether_seo_network_off' );
		delete_site_option( 'aether_seo_network_v' );
		delete_site_option( 'aether_seo_license' );
	}
} else {
	aether_seo_uninstall_site( $aether_seo_all );
}
