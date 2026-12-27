<?php
namespace MiraQlum\Operator;
if ( ! defined( 'ABSPATH' ) ) { exit; }
if ( ! current_user_can( 'manage_options' ) ) { exit; }
$miraqlum_local_grant = Site_Authority::state();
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
        <p class="description"><?php esc_html_e( 'Supported native pages, posts, media, menus, visual styles, content data, non-sensitive settings and qualified SEO/editor operations. This does not allow users, roles, passwords, sessions, executable code or changing these permissions.', 'miraqlum-operator' ); ?></p>
        <p><?php esc_html_e( 'Plugin and theme administration stays in WordPress. This Connector does not remotely install, update, activate, deactivate, delete or restore plugins, or install, update or switch themes. Read-only software inventories and update checks remain available.', 'miraqlum-operator' ); ?></p>
        <p><?php esc_html_e( 'After changing permissions, reconnect WordPress access to apply the new grant. Normal plugin version updates do not require reconnecting.', 'miraqlum-operator' ); ?></p>
        <?php submit_button( __( 'Save local permissions', 'miraqlum-operator' ), 'primary', 'submit', false ); ?>
    </form>
    <?php if ( ! empty( $miraqlum_local_grant['consented_at'] ) ) : ?>
        <p><?php echo esc_html( sprintf( /* translators: 1: local user ID, 2: consent date. */ __( 'Granted by WordPress user %1$d on %2$s.', 'miraqlum-operator' ), (int) $miraqlum_local_grant['actor_id'], Messages::local_time( (string) $miraqlum_local_grant['consented_at'] ) ) ); ?></p>
    <?php endif; ?>
    <?php if ( ! empty( $miraqlum_local_grant['active'] ) ) : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <input type="hidden" name="action" value="mqwc_authority_revoke">
            <?php wp_nonce_field( 'mqwc_authority_revoke' ); ?>
            <?php submit_button( __( 'Revoke local permissions now', 'miraqlum-operator' ), 'secondary', 'submit', false ); ?>
        </form>
    <?php endif; ?>
</section>
