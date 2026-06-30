<div class="wrap">
    <h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

    <form action="options.php" method="post">
        <?php
            settings_fields( 'bll_settings_group' ); // Output nonce, action, and option_page fields for the settings group.
            do_settings_sections( 'bll_settings_page' ); // Output settings sections and fields for the settings page.
            submit_button( __( 'Save Settings', 'broken-link-logger' ) ); // Output the submit button.
        ?>
    </form>
</div>
