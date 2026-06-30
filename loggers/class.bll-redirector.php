<?php

/**
 * Broken Link Logger Plugin
 *
 * Checks incoming requests against the redirects table and, if a match is
 * found, issues the redirect before WordPress ever renders its 404
 * template. Runs before BLL_Logger so a freshly-redirected URL doesn't
 * also get logged as a fresh 404 on the same request.
 *
 * @package Broken_Link_Logger
 * @version 1.0.0
 */
if ( ! class_exists( 'BLL_Redirector' ) ) {

    class BLL_Redirector {

        function __construct() {
            // Priority 1: run as early as possible on template_redirect.
            add_action( 'template_redirect', array( $this, 'maybe_redirect' ), 1 );
        }

        public function maybe_redirect() {
            if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
                return;
            }

            $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/';
            $path        = bll_normalize_url( $request_uri, BLL_Settings::ignore_patterns_array() );
            $hash        = md5( $path );

            global $wpdb;
            $table = $wpdb->prefix . BLL_TABLE_REDIRECTS;

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table name is a constant, not user input.
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE source_hash = %s LIMIT 1", $hash ) );

            if ( ! $row ) {
                return;
            }

            if ( ! bll_is_safe_redirect_target( $row->target_url ) ) {
                return;
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET hit_count = hit_count + 1 WHERE id = %d", $row->id ) );

            $target = $row->target_url;
            if ( '/' === $target[0] ) {
                $target = home_url( $target );
            }

            $type = in_array( (int) $row->redirect_type, array( 301, 302, 307 ), true ) ? (int) $row->redirect_type : 301;

            wp_safe_redirect( $target, $type );
            exit;
        }
    }
}
