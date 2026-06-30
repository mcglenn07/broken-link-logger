<div class="wrap bll-wrap">
    <h1><?php esc_html_e( 'Redirect This URL', 'broken-link-logger' ); ?></h1>

    <p>
        <?php
        printf(
            /* translators: %s: the broken URL being redirected. */
            esc_html__( 'Send anyone who hits %s straight to a working URL instead.', 'broken-link-logger' ),
            '<code>' . esc_html( $hit->url ) . '</code>'
        );
        ?>
    </p>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'bll_save_redirect' ); ?>
        <input type="hidden" name="action" value="bll_save_redirect" />
        <input type="hidden" name="source_url" value="<?php echo esc_attr( $hit->url ); ?>" />

        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="bll_source_url"><?php esc_html_e( 'Broken URL', 'broken-link-logger' ); ?></label>
                    </th>
                    <td>
                        <input type="text" id="bll_source_url" class="regular-text code" value="<?php echo esc_attr( $hit->url ); ?>" readonly="readonly" />
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="bll_target_url"><?php esc_html_e( 'Redirect To', 'broken-link-logger' ); ?></label>
                    </th>
                    <td>
                        <input type="text" id="bll_target_url" name="target_url" class="regular-text code" placeholder="/new-page or https://example.com/new-page" required="required" />
                        <p class="description"><?php esc_html_e( 'A site-relative path starting with "/" or a full https:// URL.', 'broken-link-logger' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Redirect Type', 'broken-link-logger' ); ?></th>
                    <td>
                        <fieldset>
                            <label>
                                <input type="radio" name="redirect_type" value="301" checked="checked" />
                                <?php esc_html_e( '301 (Permanent)', 'broken-link-logger' ); ?>
                            </label>
                            <br />
                            <label>
                                <input type="radio" name="redirect_type" value="302" />
                                <?php esc_html_e( '302 (Temporary)', 'broken-link-logger' ); ?>
                            </label>
                        </fieldset>
                    </td>
                </tr>
            </tbody>
        </table>

        <?php submit_button( __( 'Save Redirect', 'broken-link-logger' ) ); ?>
    </form>

    <p>
        <a href="<?php echo esc_url( admin_url( 'tools.php?page=broken-link-logger' ) ); ?>">
            <?php esc_html_e( '&larr; Back to Broken Links', 'broken-link-logger' ); ?>
        </a>
    </p>
</div>
