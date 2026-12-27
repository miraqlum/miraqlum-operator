<?php
namespace MiraQlum\Operator;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Plain-language text for the codes this Connector stores or receives. Display only. */
final class Messages {
    /** What an audit entry was about. An unknown action stays visible as it was recorded. */
    public static function action( string $action ): string {
        switch ( $action ) {
            case 'authority_native':            return __( 'Request from your AI', 'miraqlum-operator' );
            case 'connect':                     return __( 'Connect WordPress access', 'miraqlum-operator' );
            case 'authority_replace':           return __( 'Reconnect WordPress access', 'miraqlum-operator' );
            case 'disconnect':                  return __( 'Disconnect site', 'miraqlum-operator' );
            case 'account_link_start':          return __( 'Start account sign-in', 'miraqlum-operator' );
            case 'create_test_draft':           return __( 'Create Test Draft', 'miraqlum-operator' );
            case 'global_configuration_update': return __( 'Change site settings', 'miraqlum-operator' );
        }
        return $action;
    }

    /** What happened and what to do. Empty when the code is not known here. */
    public static function explain( string $code ): string {
        if ( preg_match( '/^native_2[0-9]{2}$/D', $code ) ) { return __( 'WordPress completed the request.', 'miraqlum-operator' ); }
        if ( preg_match( '/^native_[45][0-9]{2}$/D', $code ) ) { return __( 'WordPress did not complete the request. Ask your AI to check the current state before you try again.', 'miraqlum-operator' ); }
        $code = (string) preg_replace( '/^mqwc_authority_/', 'authority_', $code );
        switch ( $code ) {
            // The connection between this site and the hosted service.
            case 'http_request_failed':
                return __( 'WordPress could not reach MiraQlum. Wait a few minutes and try again. If it keeps failing, ask your hosting provider whether outgoing HTTPS connections are blocked.', 'miraqlum-operator' );
            case 'mqwc_invalid_gateway_response':
            case 'mqwc_gateway_error':
            case 'mqwc_invalid_claim_url':
                return __( 'MiraQlum sent an answer this site could not use. Try again in a few minutes. If it happens again, contact support.', 'miraqlum-operator' );
            case 'authority_wordpress_verification_failed':
            case 'wordpress_verification_failed':
            case 'wordpress_read_failed':
                return __( 'MiraQlum could not reach this site to check it. Make sure the site is public and that no security plugin or firewall blocks the WordPress REST API, then try again.', 'miraqlum-operator' );
            case 'wordpress_write_failed':
            case 'unexpected_wordpress_response':
                return __( 'WordPress did not confirm the test draft. Check that content work is allowed under Connection, then try again.', 'miraqlum-operator' );
            case 'unauthorized':
                return __( 'MiraQlum could not verify this site’s connection. Contact support so we can restore it. Your content stays in WordPress.', 'miraqlum-operator' );
            case 'site_not_connected':
            case 'authority_unavailable':
            case 'authority_previous_generation_mismatch':
                return __( 'MiraQlum no longer accepts this site’s connection. Open Connection, disconnect the site, save your permissions again and connect. Your content stays in WordPress.', 'miraqlum-operator' );
            case 'mqwc_local_state_changed':
            case 'mqwc_connection_action_pending':
            case 'pairing_state_collision':
            case 'pairing_state_reused':
            case 'pairing_generation_closed':
            case 'authority_generation_collision':
            case 'authority_commit_conflict':
                return __( 'Another connection step was running at the same time. Reload the Connection tab, check the status and try again.', 'miraqlum-operator' );
            case 'remote_revocation_confirmed':
                return __( 'MiraQlum confirmed that the connection is closed.', 'miraqlum-operator' );
            case 'prior_generation_superseded':
                return __( 'The old connection was already replaced by a newer one.', 'miraqlum-operator' );
            case 'remote_revoke_unverified':
            case 'unknown_pair_identity_locally_revoked':
                return __( 'Access is closed on this site. MiraQlum has not confirmed the cleanup on its side.', 'miraqlum-operator' );
            case 'mqwc_canary_meta_init_failed':
                return __( 'WordPress could not prepare the test draft, so it was removed. Try again.', 'miraqlum-operator' );
            // Requests that arrive from the AI client.
            case 'authority_active_input_forbidden':
                return __( 'The safety check stopped the content before WordPress ran the request. Ask your AI to leave out scripts and embedded code.', 'miraqlum-operator' );
            case 'authority_local_consent_required':
                return __( 'Content work is not allowed on this site. Allow it under Connection, save, then reconnect WordPress access.', 'miraqlum-operator' );
            case 'authority_native_outcome_requires_readback':
                return __( 'WordPress did not confirm the result. Ask your AI to check the current state before you try again.', 'miraqlum-operator' );
            case 'authority_verify_first':
                return __( 'This request had already arrived, so it was not run a second time. Ask your AI to check the current state.', 'miraqlum-operator' );
            case 'authority_authentication_failed':
            case 'authority_binding_mismatch':
                return __( 'The request did not match the current connection. If it happens again, reconnect WordPress access under Connection.', 'miraqlum-operator' );
            case 'authority_pairing_required':
                return __( 'The connection is not complete. Open Connection and connect this site.', 'miraqlum-operator' );
            case 'authority_actor_unavailable':
                return __( 'The administrator who gave the permission is no longer available. Save the permissions again with your own account, then reconnect WordPress access.', 'miraqlum-operator' );
            case 'authority_upload_invalid':
                return __( 'The image did not arrive correctly and was not uploaded. Ask your AI to send it again.', 'miraqlum-operator' );
            case 'authority_upload_type_forbidden':
                return __( 'This file type cannot be uploaded. Use a JPEG, PNG, WebP, GIF or AVIF image.', 'miraqlum-operator' );
            case 'authority_replay_storage_full':
                return __( 'Too many old request records are stored on this site. Try again in a few minutes. If it happens again, contact support.', 'miraqlum-operator' );
            case 'authority_effect_not_delegated':
            case 'authority_settings_forbidden':
            case 'authority_core_post_not_delegated':
            case 'authority_method_effect_mismatch':
            case 'authority_native_contract_not_qualified':
            case 'authority_native_content_frame_invalid':
            case 'authority_override_forbidden':
            case 'authority_target_override':
            case 'authority_route_invalid':
            case 'authority_query_invalid':
            case 'authority_invalid_body':
            case 'authority_invalid_envelope':
            case 'authority_operation_required':
                return __( 'MiraQlum does not allow or support this action on your site, so nothing was changed. Ask your AI for another way to do it.', 'miraqlum-operator' );
        }
        return '';
    }

    /** The known explanation, or the message that came with the error. */
    public static function for_error( \WP_Error $error ): string {
        $known = self::explain( (string) $error->get_error_code() );
        return '' !== $known ? $known : (string) $error->get_error_message();
    }

    /** A stored UTC time in the site's own time zone and format. */
    public static function local_time( string $utc ): string {
        $timestamp = strtotime( $utc );
        return false === $timestamp ? $utc : (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
    }
}
