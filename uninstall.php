<?php

/**
 * Broken Link Logger Plugin
 *
 * Fires when the plugin is deleted from the Plugins screen (not on simple
 * deactivation). Removes both custom tables, all options, and the
 * scheduled cron event so nothing is left behind.
 *
 * @package Broken_Link_Logger
 * @version 1.0.0
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    die;
}

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bll_404_hits" );
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bll_redirects" );

delete_option( 'bll_settings' );
delete_option( 'bll_db_version' );

$timestamp = wp_next_scheduled( 'bll_daily_cleanup' );
if ( $timestamp ) {
    wp_unschedule_event( $timestamp, 'bll_daily_cleanup' );
}
