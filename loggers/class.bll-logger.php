<?php

/**
 * Broken Link Logger Plugin
 *
 * Logs genuine 404 hits into the bll_404_hits table.
 *
 * @package Broken_Link_Logger
 * @version 1.0.0
 */
if ( ! class_exists( 'BLL_Logger' ) ) {

    class BLL_Logger {

        function __construct() {
            // Priority 99: after the redirector (priority 1) has had a
            // chance to short-circuit the request.
            add_action( 'template_redirect', array( $this, 'maybe_log' ), 99 );
        }

        public function maybe_log() {
            if ( ! is_404() || is_admin() ) {
                return;
            }

            if ( BLL_Settings::get( 'ignore_logged_in_users' ) && is_user_logged_in() ) {
                return;
            }

            $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
            $user_agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : '';
            $referrer    = isset( $_SERVER['HTTP_REFERER'] ) ? wp_unslash( $_SERVER['HTTP_REFERER'] ) : '';

            $path = bll_normalize_url( $request_uri, BLL_Settings::ignore_patterns_array() );

            $ignored = bll_should_ignore_hit(
                $path,
                $user_agent,
                BLL_Settings::ignore_patterns_array(),
                bll_default_bot_substrings(),
                (bool) BLL_Settings::get( 'ignore_bots' )
            );

            if ( $ignored ) {
                return;
            }

            $this->record_hit( $path, $referrer, $user_agent );
        }

        /**
         * Insert a new hit row, or bump the hit_count of an existing one.
         *
         * @param string $path       Normalized request path.
         * @param string $referrer   Raw Referer header.
         * @param string $user_agent Raw User-Agent header.
         * @return void
         */
        private function record_hit( $path, $referrer, $user_agent ) {
            global $wpdb;
            $table   = $wpdb->prefix . BLL_TABLE_HITS;
            $now     = current_time( 'mysql' );
            $hash    = md5( $path );
            $ip_hash = $this->hashed_ip();

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE url_hash = %s LIMIT 1", $hash ) );

            if ( $existing ) {
                $wpdb->update(
                    $table,
                    array(
                        'hit_count'  => $this->current_hit_count( $table, $existing ) + 1,
                        'last_seen'  => $now,
                        'referrer'   => mb_substr( $referrer, 0, 2048 ),
                        'user_agent' => mb_substr( $user_agent, 0, 255 ),
                        'ip_hash'    => $ip_hash,
                    ),
                    array( 'id' => $existing ),
                    array( '%d', '%s', '%s', '%s', '%s' ),
                    array( '%d' )
                );
                return;
            }

            $wpdb->insert(
                $table,
                array(
                    'url'         => mb_substr( $path, 0, 2048 ),
                    'url_hash'    => $hash,
                    'referrer'    => mb_substr( $referrer, 0, 2048 ),
                    'user_agent'  => mb_substr( $user_agent, 0, 255 ),
                    'ip_hash'     => $ip_hash,
                    'hit_count'   => 1,
                    'is_resolved' => 0,
                    'first_seen'  => $now,
                    'last_seen'   => $now,
                ),
                array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
            );
        }

        private function current_hit_count( $table, $id ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            return (int) $wpdb->get_var( $wpdb->prepare( "SELECT hit_count FROM {$table} WHERE id = %d", $id ) );
        }

        /**
         * We never store raw IPs (privacy) — only a salted hash, useful for
         * rough unique-visitor de-duping in a future iteration but not for
         * identifying anyone.
         *
         * @return string
         */
        private function hashed_ip() {
            $ip = isset( $_SERVER['REMOTE_ADDR'] ) ? $_SERVER['REMOTE_ADDR'] : '';
            if ( '' === $ip ) {
                return '';
            }
            return hash( 'sha256', $ip . wp_salt( 'auth' ) );
        }
    }
}
