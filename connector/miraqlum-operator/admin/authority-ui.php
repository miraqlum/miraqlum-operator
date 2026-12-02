<?php
namespace MiraQlum\WPConnector;
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! current_user_can( 'manage_options' ) ) { exit; }
$miraqlum_local_grant = Site_Authority::state();
$miraqlum_dynamic = 'locally_trusted_dynamic' === ( $miraqlum_local_grant['maintenance_policy']['mode'] ?? '' );
if ( ! function_exists( 'get_plugins' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
?>
<section class="mqwc-card">
    <h3><?php esc_html_e( 'Local WordPress permissions', 'miraqlum-operator' ); ?></h3>
    <p><strong><?php echo esc_html( ! empty( $miraqlum_local_grant['active'] ) ? __( 'Local permission is active', 'miraqlum-operator' ) : __( 'Local permission is not active. Save your choices before connecting.', 'miraqlum-operator' ) ); ?></strong></p>
    <p><?php esc_html_e( 'You choose the maximum access on this site. MiraQlum cannot increase it remotely. Your WordPress account must still have the native permission for every action.', 'miraqlum-operator' ); ?></p>
    <p class="description"><?php esc_html_e( 'If this site already embeds the MiraQlum account interface, saving also protects its existing service scripts against remote replacement. No new script or page is added.', 'miraqlum-operator' ); ?></p>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <input type="hidden" name="action" value="mqwc_authority_save">
        <?php wp_nonce_field( 'mqwc_authority_save' ); ?>
        <p><label><input type="checkbox" name="content" value="1" <?php checked( ! empty( $miraqlum_local_grant['content'] ) ); ?>> <?php esc_html_e( 'Manage content, appearance and SEO', 'miraqlum-operator' ); ?></label></p>
        <p class="description"><?php esc_html_e( 'Supported native pages, posts, media, menus, visual styles and qualified SEO/editor operations. This does not allow users, roles, passwords, sessions, executable code or changing these permissions.', 'miraqlum-operator' ); ?></p>
        <p><label><input type="checkbox" name="maintenance" value="1" <?php checked( ! empty( $miraqlum_local_grant['maintenance'] ) ); ?>> <?php esc_html_e( 'Allow maintenance and recovery', 'miraqlum-operator' ); ?></label></p>
        <fieldset class="mqwc-maintenance-mode" aria-describedby="mqwc-maintenance-help">
            <legend><?php esc_html_e( 'Which installed plugins can MiraQlum maintain?', 'miraqlum-operator' ); ?></legend>
            <p><label><input type="radio" name="maintenance_mode" value="selected" <?php checked( ! $miraqlum_dynamic ); ?>> <?php esc_html_e( 'Only the plugins I choose below', 'miraqlum-operator' ); ?></label></p>
            <p><label><input type="radio" name="maintenance_mode" value="locally_trusted_dynamic" <?php checked( $miraqlum_dynamic ); ?>> <?php esc_html_e( 'Plugins I install now or later, except those I exclude', 'miraqlum-operator' ); ?></label></p>
            <p id="mqwc-maintenance-help" class="description"><?php esc_html_e( 'This permission does not run updates by itself. MiraQlum only acts on approved tasks from your AI client. Install new plugins locally in WordPress. Select installed themes below if you want MiraQlum to manage them.', 'miraqlum-operator' ); ?></p>
        </fieldset>
        <details class="mqwc-package-details" data-mqwc-package-permissions><summary><?php esc_html_e( 'Advanced: choose plugins and exceptions', 'miraqlum-operator' ); ?></summary>
            <p><?php esc_html_e( 'In "Only the plugins I choose" mode, select the ones MiraQlum may maintain. Exclusions block maintenance in either mode. The MiraQlum Connector and its copies are always protected.', 'miraqlum-operator' ); ?></p>
            <label for="mqwc-package-search"><?php esc_html_e( 'Search installed plugins', 'miraqlum-operator' ); ?></label>
            <input type="search" id="mqwc-package-search" class="regular-text" data-mqwc-package-search autocomplete="off">
            <p>
                <strong><?php esc_html_e( 'Allow:', 'miraqlum-operator' ); ?></strong>
                <button type="button" class="button" data-mqwc-package-select="all"><?php esc_html_e( 'Select all', 'miraqlum-operator' ); ?></button>
                <button type="button" class="button" data-mqwc-package-select="none"><?php esc_html_e( 'Deselect all', 'miraqlum-operator' ); ?></button>
            </p>
            <p class="description"><?php esc_html_e( 'Changes Allow selections for all listed plugins, including those hidden by search. Exclusions still apply.', 'miraqlum-operator' ); ?></p>
            <ul class="mqwc-package-list">
            <?php foreach ( get_plugins() as $miraqlum_file => $miraqlum_metadata ) : ?>
                <?php if ( Site_Authority::protected_plugin( $miraqlum_file ) ) { continue; } ?>
                <li data-mqwc-package-row>
                    <strong><?php echo esc_html( $miraqlum_metadata['Name'] . ' — ' . $miraqlum_metadata['Version'] ); ?></strong>
                    <label><input type="checkbox" name="packages[]" value="<?php echo esc_attr( $miraqlum_file ); ?>" <?php checked( isset( $miraqlum_local_grant['packages'][ $miraqlum_file ] ) ); ?>> <?php esc_html_e( 'Allow', 'miraqlum-operator' ); ?><span class="screen-reader-text"> <?php echo esc_html( $miraqlum_metadata['Name'] ); ?></span></label>
                    <label><input type="checkbox" name="excluded_plugins[]" value="<?php echo esc_attr( $miraqlum_file ); ?>" <?php checked( in_array( $miraqlum_file, $miraqlum_local_grant['maintenance_policy']['excluded'] ?? array(), true ) ); ?>> <?php esc_html_e( 'Exclude', 'miraqlum-operator' ); ?><span class="screen-reader-text"> <?php echo esc_html( $miraqlum_metadata['Name'] ); ?></span></label>
                </li>
            <?php endforeach; ?>
            </ul>
            <p class="description"><?php esc_html_e( 'An excluded plugin stays excluded after removal or reinstallation. Removing that exception is a local administrator decision.', 'miraqlum-operator' ); ?></p>
        </details>
        <details><summary><?php esc_html_e( 'Advanced: installed themes', 'miraqlum-operator' ); ?></summary>
            <?php foreach ( wp_get_themes() as $miraqlum_slug => $miraqlum_theme ) : ?>
                <p><label><input type="checkbox" name="themes[]" value="<?php echo esc_attr( $miraqlum_slug ); ?>" <?php checked( isset( $miraqlum_local_grant['packages'][ 'theme:' . $miraqlum_slug ] ) ); ?>> <?php echo esc_html( $miraqlum_theme->get( 'Name' ) . ' — ' . $miraqlum_theme->get( 'Version' ) ); ?></label></p>
            <?php endforeach; ?>
            <p class="description"><?php esc_html_e( 'New plugins and themes are installed locally by the site owner. MiraQlum only maintains supported already-installed software within these permissions.', 'miraqlum-operator' ); ?></p>
        </details>
        <p><?php esc_html_e( 'After changing permissions, reconnect WordPress access to apply the new grant. Normal plugin version updates do not require reconnecting.', 'miraqlum-operator' ); ?></p>
        <?php submit_button( __( 'Save local permissions', 'miraqlum-operator' ), 'primary', 'submit', false ); ?>
    </form>
    <?php if ( ! empty( $miraqlum_local_grant['consented_at'] ) ) : ?>
        <p><?php echo esc_html( sprintf( /* translators: 1: local user ID, 2: consent date. */ __( 'Granted by WordPress user %1$d on %2$s.', 'miraqlum-operator' ), (int) $miraqlum_local_grant['actor_id'], $miraqlum_local_grant['consented_at'] ) ); ?></p>
    <?php endif; ?>
    <?php if ( ! empty( $miraqlum_local_grant['active'] ) ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="mqwc_authority_revoke">
            <?php wp_nonce_field( 'mqwc_authority_revoke' ); ?>
            <?php submit_button( __( 'Revoke local permissions now', 'miraqlum-operator' ), 'secondary', 'submit', false ); ?>
        </form>
    <?php endif; ?>
</section>
