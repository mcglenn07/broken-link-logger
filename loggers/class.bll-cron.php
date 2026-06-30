<?php

/**
 * Broken Link Logger Plugin
 *
 * Scheduled daily cleanup of old hits beyond the configured retention
 * window, so the table doesn't grow forever on busy sites.
 *
 * @package Broken_Link_Logger
 * @version 1.0.0
 */
if ( ! class_exists( 'BLL_Cron' ) ) {

    class BLL_Cron {

        function __construct() {
            add_action( 'bll_daily_cleanup', array( $this, 'run_cleanup' ) );
        }

        public function run_cleanup() {
            $days = (int) BLL_Settings::get( 'retention_days', 90 );
            if ( $days <= 0 ) {
                return; // 0 = keep forever.
            }

            global $wpdb;
            $table  = $wpdb->prefix . BLL_TABLE_HITS;
            $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_seen < %s", $cutoff ) );
        }
    }
}
