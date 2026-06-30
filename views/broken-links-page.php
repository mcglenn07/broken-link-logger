<div class="wrap bll-wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

    <p class="description">
        <?php esc_html_e( 'Every 404 hit on your site, with the option to send visitors straight to a working URL.', 'broken-link-logger' ); ?>
    </p>

    <p>
        <a href="<?php echo esc_url( $export_url ); ?>" class="page-title-action">
            <?php esc_html_e( 'Export CSV', 'broken-link-logger' ); ?>
        </a>
    </p>

    <form method="get">
        <input type="hidden" name="page" value="broken-link-logger" />
        <?php $list_table->search_box( esc_html__( 'Search URLs', 'broken-link-logger' ), 'bll-search' ); ?>
    </form>

    <form method="post">
        <?php $list_table->display(); ?>
    </form>
</div>
