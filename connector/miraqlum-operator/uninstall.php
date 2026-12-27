<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
$miraqlum_profile = require __DIR__ . '/channel-profile.php';
$miraqlum_connection_option = (string) ( $miraqlum_profile['option_connection'] ?? '' );
$miraqlum_audit_option = (string) ( $miraqlum_profile['option_audit'] ?? '' );
if ( '' === $miraqlum_connection_option || '' === $miraqlum_audit_option ) { exit; }

delete_option( $miraqlum_connection_option . '_authority_v1' );
delete_option( $miraqlum_connection_option . '_pairing_pending' );
// Explicit removal discards this channel's cleanup-only state; the Connection UI
// tells administrators to wait for server-side confirmation before uninstalling.
delete_option( $miraqlum_connection_option . '_revoke_pending' );
delete_option( $miraqlum_connection_option . '_action_lock' );
wp_clear_scheduled_hook( $miraqlum_connection_option . '_revoke_retry' );
delete_option( $miraqlum_connection_option );
delete_option( $miraqlum_audit_option );
delete_metadata( 'user', 0, $miraqlum_connection_option . '_review_closed', '', true );
// Delete only this channel's replay markers. Never touch native content or design.
global $wpdb;
$miraqlum_replay_options = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $miraqlum_profile['option_replay_prefix'] ) . '%' ) );
foreach ( $miraqlum_replay_options as $miraqlum_option_name ) { delete_option( $miraqlum_option_name ); }
