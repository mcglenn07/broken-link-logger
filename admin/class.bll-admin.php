<?php

/**
 * Broken Link Logger Plugin
 *
 * Registers the Tools > Broken Links admin screen and handles its actions
 * (redirect/delete/bulk/export). Rendering itself lives in views/.
 *
 * @package Broken_Link_Logger
 * @version 1.0.0
 */
if ( ! class_exists( 'BLL_Admin' ) ) {

    class BLL_Admin {

        const CAPABILITY = 'manage_options';

        function __construct() {
            add_action( 'admin_menu', array( $this, 'add_admin_menu' ) );
            add_action( 'admin_post_bll_save_redirect', array( $this, 'handle_save_redirect' ) );
            add_action( 'admin_post_bll_export_csv', array( $this, 'handle_export_csv' ) );
            add_action( 'admin_notices', array( $this, 'render_notices' ) );
        }

        /**
         * Add the "Broken Links" item under Tools.
         *
         * @return void
         */
        public function add_admin_menu() {
            $hook = add_management_page(
                esc_html__( '404 & Broken Link Logger', 'broken-link-logger' ), // Page title
                esc_html__( 'Broken Links', 'broken-link-logger' ), // Menu title
                self::CAPABILITY, // Capability
                'broken-link-logger', // Menu slug
                array( $this, 'render_page' ) // Callback function to display the page content
            );
            add_action( 'load-' . $hook, array( $this, 'handle_row_actions' ) );
        }

        /**
         * Handles GET row actions (delete, redirect_form) and bulk POST
         * actions that arrive on the list table screen itself, before any
         * output is sent (so wp_safe_redirect() can still run).
         *
         * @return void
         */
        public function handle_row_actions() {
            if ( ! current_user_can( self::CAPABILITY ) ) {
                return;
            }

            $action      = isset( $_REQUEST['action'] ) ? sanitize_key( $_REQUEST['action'] ) : '';
            $bulk_action = $this->current_bulk_action();

            if ( 'delete' === $action && isset( $_GET['id'] ) ) {
                check_admin_referer( 'bll_row_action_' . absint( $_GET['id'] ) );
                $this->delete_hits( array( absint( $_GET['id'] ) ) );
                $this->redirect_with_notice( 'deleted' );
            }

            if ( $bulk_action && ! empty( $_REQUEST['hit_ids'] ) && is_array( $_REQUEST['hit_ids'] ) ) {
                check_admin_referer( 'bulk-broken_links' );
                $ids = array_map( 'absint', $_REQUEST['hit_ids'] );

                if ( 'bulk_delete' === $bulk_action ) {
                    $this->delete_hits( $ids );
                    $this->redirect_with_notice( 'deleted' );
                } elseif ( 'bulk_resolved' === $bulk_action ) {
                    $this->mark_resolved( $ids );
                    $this->redirect_with_notice( 'resolved' );
                }
            }
        }

        private function current_bulk_action() {
            foreach ( array( 'action', 'action2' ) as $key ) {
                if ( isset( $_REQUEST[ $key ] ) && '-1' !== $_REQUEST[ $key ] ) {
                    $val = sanitize_key( $_REQUEST[ $key ] );
                    if ( in_array( $val, array( 'bulk_delete', 'bulk_resolved' ), true ) ) {
                        return $val;
                    }
                }
            }
            return '';
        }

        private function delete_hits( array $ids ) {
            global $wpdb;
            $table = $wpdb->prefix . BLL_TABLE_HITS;
            $ids   = array_filter( array_map( 'absint', $ids ) );
            if ( empty( $ids ) ) {
                return;
            }
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", $ids ) );
        }

        private function mark_resolved( array $ids ) {
            global $wpdb;
            $table = $wpdb->prefix . BLL_TABLE_HITS;
            $ids   = array_filter( array_map( 'absint', $ids ) );
            if ( empty( $ids ) ) {
                return;
            }
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET is_resolved = 1 WHERE id IN ({$placeholders})", $ids ) );
        }

        private function redirect_with_notice( $notice ) {
            wp_safe_redirect(
                add_query_arg(
                    array(
                        'page'       => 'broken-link-logger',
                        'bll_notice' => $notice,
                    ),
                    admin_url( 'tools.php' )
                )
            );
            exit;
        }

        /**
         * Print an admin notice after a redirect-back action.
         *
         * @return void
         */
        public function render_notices() {
            if ( empty( $_GET['bll_notice'] ) || empty( $_GET['page'] ) || 'broken-link-logger' !== $_GET['page'] ) {
                return;
            }
            $messages = array(
                'deleted'         => esc_html__( 'Logged 404 entry deleted.', 'broken-link-logger' ),
                'resolved'        => esc_html__( 'Marked as resolved.', 'broken-link-logger' ),
                'redirect_saved'  => esc_html__( 'Redirect saved — future visitors will be sent straight to the new URL.', 'broken-link-logger' ),
            );
            $key = sanitize_key( $_GET['bll_notice'] );
            if ( isset( $messages[ $key ] ) ) {
                printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $messages[ $key ] ) );
            }
        }

        /**
         * Render the Tools > Broken Links screen (list table, or the
         * "redirect this" form when ?action=redirect_form&id=).
         *
         * @return void
         */
        public function render_page() {
            if ( ! current_user_can( self::CAPABILITY ) ) {
                wp_die( esc_html__( 'You do not have permission to access this page.', 'broken-link-logger' ) );
            }

            $action = isset( $_GET['action'] ) ? sanitize_key( $_GET['action'] ) : '';

            if ( 'redirect_form' === $action && isset( $_GET['id'] ) ) {
                global $wpdb;
                $table = $wpdb->prefix . BLL_TABLE_HITS;
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
                $hit = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $_GET['id'] ) ) );

                if ( ! $hit ) {
                    wp_die( esc_html__( 'That logged 404 no longer exists.', 'broken-link-logger' ) );
                }

                require( BLL_PATH . 'views/redirect-form.php' );
                return;
            }

            $list_table = new BLL_List_Table();
            $list_table->prepare_items();

            $export_url = wp_nonce_url(
                add_query_arg( array( 'action' => 'bll_export_csv' ), admin_url( 'admin-post.php' ) ),
                'bll_export_csv'
            );

            require( BLL_PATH . 'views/broken-links-page.php' );
        }

        /**
         * Handles the "Save Redirect" form submission.
         *
         * @return void
         */
        public function handle_save_redirect() {
            if ( ! current_user_can( self::CAPABILITY ) ) {
                wp_die( esc_html__( 'You do not have permission to do that.', 'broken-link-logger' ) );
            }
            check_admin_referer( 'bll_save_redirect' );

            $source = isset( $_POST['source_url'] ) ? wp_unslash( $_POST['source_url'] ) : '';
            $target = isset( $_POST['target_url'] ) ? trim( wp_unslash( $_POST['target_url'] ) ) : '';
            $type   = ( isset( $_POST['redirect_type'] ) && '302' === $_POST['redirect_type'] ) ? 302 : 301;

            if ( '' === $source || ! bll_is_safe_redirect_target( $target ) ) {
                wp_die( esc_html__( 'Please provide a valid redirect target (a site-relative path starting with "/" or a full https:// URL).', 'broken-link-logger' ) );
            }

            global $wpdb;
            $redirects_table = $wpdb->prefix . BLL_TABLE_REDIRECTS;
            $hits_table      = $wpdb->prefix . BLL_TABLE_HITS;
            $hash            = md5( $source );

            $wpdb->replace(
                $redirects_table,
                array(
                    'source_url'    => mb_substr( $source, 0, 2048 ),
                    'source_hash'   => $hash,
                    'target_url'    => mb_substr( $target, 0, 2048 ),
                    'redirect_type' => $type,
                    'hit_count'     => 0,
                    'created_at'    => current_time( 'mysql' ),
                ),
                array( '%s', '%s', '%s', '%d', '%d', '%s' )
            );

            // A redirect now exists for this URL, so resolve the logged hit too.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $wpdb->query( $wpdb->prepare( "UPDATE {$hits_table} SET is_resolved = 1 WHERE url_hash = %s", $hash ) );

            $this->redirect_with_notice( 'redirect_saved' );
        }

        /**
         * Streams a CSV export of every logged hit.
         *
         * @return void
         */
        public function handle_export_csv() {
            if ( ! current_user_can( self::CAPABILITY ) ) {
                wp_die( esc_html__( 'You do not have permission to do that.', 'broken-link-logger' ) );
            }
            check_admin_referer( 'bll_export_csv' );

            global $wpdb;
            $table = $wpdb->prefix . BLL_TABLE_HITS;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $rows = $wpdb->get_results( "SELECT url, referrer, hit_count, is_resolved, first_seen, last_seen FROM {$table} ORDER BY hit_count DESC" );

            nocache_headers();
            header( 'Content-Type: text/csv; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="broken-links-' . gmdate( 'Y-m-d' ) . '.csv"' );

            echo bll_csv_row( array( 'URL', 'Last Referrer', 'Hits', 'Resolved', 'First Seen', 'Last Seen' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

            foreach ( $rows as $row ) {
                echo bll_csv_row( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                    array(
                        $row->url,
                        $row->referrer,
                        $row->hit_count,
                        $row->is_resolved ? 'yes' : 'no',
                        $row->first_seen,
                        $row->last_seen,
                    )
                );
            }
            exit;
        }
    }
}
