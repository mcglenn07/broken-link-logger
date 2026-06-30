<?php

/**
 * Broken Link Logger Plugin
 *
 * WP_List_Table subclass rendering the logged 404 hits on the
 * Tools > Broken Links screen.
 *
 * @package Broken_Link_Logger
 * @version 1.0.0
 */
if ( ! class_exists( 'WP_List_Table' ) ) {
    require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

if ( ! class_exists( 'BLL_List_Table' ) ) {

    class BLL_List_Table extends WP_List_Table {

        function __construct() {
            parent::__construct(
                array(
                    'singular' => 'broken_link',
                    'plural'   => 'broken_links',
                    'ajax'     => false,
                )
            );
        }

        public function get_columns() {
            return array(
                'cb'         => '<input type="checkbox" />',
                'url'        => esc_html__( 'URL', 'broken-link-logger' ),
                'referrer'   => esc_html__( 'Last Referrer', 'broken-link-logger' ),
                'hit_count'  => esc_html__( 'Hits', 'broken-link-logger' ),
                'first_seen' => esc_html__( 'First Seen', 'broken-link-logger' ),
                'last_seen'  => esc_html__( 'Last Seen', 'broken-link-logger' ),
            );
        }

        public function get_sortable_columns() {
            return array(
                'url'        => array( 'url', false ),
                'hit_count'  => array( 'hit_count', true ),
                'first_seen' => array( 'first_seen', false ),
                'last_seen'  => array( 'last_seen', false ),
            );
        }

        public function get_bulk_actions() {
            return array(
                'bulk_delete'   => esc_html__( 'Delete', 'broken-link-logger' ),
                'bulk_resolved' => esc_html__( 'Mark Resolved', 'broken-link-logger' ),
            );
        }

        public function column_cb( $item ) {
            return sprintf( '<input type="checkbox" name="hit_ids[]" value="%d" />', (int) $item->id );
        }

        public function column_url( $item ) {
            $view_url = esc_url( home_url( $item->url ) );

            $redirect_url = esc_url(
                add_query_arg(
                    array(
                        'page'   => 'broken-link-logger',
                        'action' => 'redirect_form',
                        'id'     => (int) $item->id,
                    ),
                    admin_url( 'tools.php' )
                )
            );

            $delete_url = esc_url(
                wp_nonce_url(
                    add_query_arg(
                        array(
                            'page'   => 'broken-link-logger',
                            'action' => 'delete',
                            'id'     => (int) $item->id,
                        ),
                        admin_url( 'tools.php' )
                    ),
                    'bll_row_action_' . $item->id
                )
            );

            $resolved_badge = $item->is_resolved
                ? ' <span class="bll-badge bll-badge-resolved">' . esc_html__( 'Resolved', 'broken-link-logger' ) . '</span>'
                : '';

            $actions = array(
                'redirect' => sprintf( '<a href="%s">%s</a>', $redirect_url, esc_html__( 'Redirect this', 'broken-link-logger' ) ),
                'visit'    => sprintf( '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>', $view_url, esc_html__( 'Visit', 'broken-link-logger' ) ),
                'delete'   => sprintf(
                    '<a href="%s" onclick="return confirm(\'%s\')">%s</a>',
                    $delete_url,
                    esc_js( __( 'Delete this logged 404?', 'broken-link-logger' ) ),
                    esc_html__( 'Delete', 'broken-link-logger' )
                ),
            );

            return sprintf(
                '<code>%1$s</code>%2$s%3$s',
                esc_html( $item->url ),
                $resolved_badge,
                $this->row_actions( $actions )
            );
        }

        public function column_referrer( $item ) {
            if ( empty( $item->referrer ) ) {
                return '<span class="bll-muted">&mdash;</span>';
            }
            return sprintf( '<a href="%1$s" target="_blank" rel="noopener noreferrer">%1$s</a>', esc_url( $item->referrer ) );
        }

        public function column_hit_count( $item ) {
            return '<strong>' . number_format_i18n( (int) $item->hit_count ) . '</strong>';
        }

        public function column_first_seen( $item ) {
            return esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item->first_seen ) );
        }

        public function column_last_seen( $item ) {
            return esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $item->last_seen ) );
        }

        public function prepare_items() {
            global $wpdb;
            $table = $wpdb->prefix . BLL_TABLE_HITS;

            $per_page     = 20;
            $current_page = $this->get_pagenum();

            $search = isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '';

            $orderby_allowed = array( 'url', 'hit_count', 'first_seen', 'last_seen' );
            $orderby = ( isset( $_REQUEST['orderby'] ) && in_array( $_REQUEST['orderby'], $orderby_allowed, true ) )
                ? sanitize_key( $_REQUEST['orderby'] )
                : 'last_seen';
            $order = ( isset( $_REQUEST['order'] ) && 'asc' === strtolower( $_REQUEST['order'] ) ) ? 'ASC' : 'DESC';

            $where  = 'WHERE 1=1';
            $params = array();
            if ( '' !== $search ) {
                $where   .= ' AND (url LIKE %s OR referrer LIKE %s)';
                $like     = '%' . $wpdb->esc_like( $search ) . '%';
                $params[] = $like;
                $params[] = $like;
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- table/orderby/order are constants or allow-listed above.
            $count_sql   = "SELECT COUNT(*) FROM {$table} {$where}";
            $total_items = $params ? (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : (int) $wpdb->get_var( $count_sql );

            $offset = ( $current_page - 1 ) * $per_page;

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            $data_sql     = "SELECT * FROM {$table} {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d";
            $query_params = array_merge( $params, array( $per_page, $offset ) );
            $this->items  = $wpdb->get_results( $wpdb->prepare( $data_sql, $query_params ) );

            $this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );

            $this->set_pagination_args(
                array(
                    'total_items' => $total_items,
                    'per_page'    => $per_page,
                    'total_pages' => (int) ceil( $total_items / $per_page ),
                )
            );
        }
    }
}
