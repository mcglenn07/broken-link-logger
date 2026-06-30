<?php

/**
 * Broken Link Logger Plugin
 *
 * Handles creation/upgrade of the plugin's two custom tables.
 *
 * @package Broken_Link_Logger
 * @version 1.0.0
 */
if ( ! class_exists( 'BLL_DB' ) ) {

    class BLL_DB {

        /**
         * Current schema version. Bump this and the create_tables() SQL
         * together whenever the table structure changes — dbDelta() takes
         * care of applying the diff for existing installs.
         */
        const DB_VERSION = '1.0.0';

        function __construct() {
            add_action( 'plugins_loaded', array( $this, 'maybe_upgrade' ) );
        }

        /**
         * Runs on every page load (cheap option check) so updates to the
         * plugin that ship schema changes get applied without requiring a
         * deactivate/reactivate cycle.
         *
         * @return void
         */
        public function maybe_upgrade() {
            if ( get_option( BLL_OPTION_DB_VERSION ) !== self::DB_VERSION ) {
                self::create_tables();
                update_option( BLL_OPTION_DB_VERSION, self::DB_VERSION );
            }
        }

        /**
         * Create (or update, via dbDelta) the plugin's two tables.
         *
         * @return void
         */
        public static function create_tables() {
            global $wpdb;

            require_once ABSPATH . 'wp-admin/includes/upgrade.php';

            $charset_collate = $wpdb->get_charset_collate();
            $hits_table       = $wpdb->prefix . BLL_TABLE_HITS;
            $redirects_table  = $wpdb->prefix . BLL_TABLE_REDIRECTS;

            $sql_hits = "CREATE TABLE {$hits_table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                url VARCHAR(2048) NOT NULL,
                url_hash CHAR(32) NOT NULL,
                referrer VARCHAR(2048) DEFAULT '' NOT NULL,
                user_agent VARCHAR(255) DEFAULT '' NOT NULL,
                ip_hash CHAR(64) DEFAULT '' NOT NULL,
                hit_count BIGINT UNSIGNED DEFAULT 1 NOT NULL,
                is_resolved TINYINT(1) DEFAULT 0 NOT NULL,
                first_seen DATETIME NOT NULL,
                last_seen DATETIME NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY url_hash (url_hash),
                KEY last_seen (last_seen),
                KEY hit_count (hit_count)
            ) {$charset_collate};";

            $sql_redirects = "CREATE TABLE {$redirects_table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                source_url VARCHAR(2048) NOT NULL,
                source_hash CHAR(32) NOT NULL,
                target_url VARCHAR(2048) NOT NULL,
                redirect_type SMALLINT UNSIGNED DEFAULT 301 NOT NULL,
                hit_count BIGINT UNSIGNED DEFAULT 0 NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY source_hash (source_hash)
            ) {$charset_collate};";

            dbDelta( $sql_hits );
            dbDelta( $sql_redirects );
        }
    }
}
