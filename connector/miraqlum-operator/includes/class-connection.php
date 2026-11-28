<?php
namespace MiraQlum\WPConnector;
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Connection {
    private Gateway_Client $gateway;
    private Audit $audit;
    public function __construct( Gateway_Client $gateway, Audit $audit ) { $this->gateway = $gateway; $this->audit = $audit; }
    public function get(): array { $value = get_option( OPTION_CONNECTION, array() ); return is_array( $value ) ? $value : array(); }
    public function is_connected(): bool { $c = $this->get(); return 'connected' === ( $c['status'] ?? '' ) && ! empty( $c['site_id'] ) && ! empty( $c['control_token'] ) && 'connector_authority_v1' === ( $c['authority_kind'] ?? '' ) && ! empty( $c['authority_generation'] ); }

    public function connect(): array|\WP_Error {
        if ( $this->is_connected() ) { return $this->reconnect_wordpress_access(); }
        $credential = $this->local_credential();
        if ( is_wp_error( $credential ) ) { return $credential; }
        $pending = get_option( OPTION_CONNECTION . '_pairing_pending', array() );
        if ( ! is_array( $pending ) || ( $pending['generation'] ?? '' ) !== $credential['generation'] ) {
            $pending = array( 'request_id' => wp_generate_uuid4(), 'pairing_state' => wp_generate_password( 48, false, false ), 'generation' => $credential['generation'] );
            update_option( OPTION_CONNECTION . '_pairing_pending', $pending, false );
        }
        $request_id = $pending['request_id'];
        $result = $this->gateway->pair( array_merge( $this->endpoints(), array(
            'request_id' => $request_id,
            'pairing_state' => $pending['pairing_state'],
            'connector_version' => VERSION,
            'authority' => $credential,
        ) ) );
        if ( is_wp_error( $result ) ) { $this->audit->add( 'connect', 'failed', $request_id, $result->get_error_code() ); return $result; }
        if ( empty( $result['site_id'] ) || empty( $result['control_token'] ) || true !== ( $result['verified'] ?? false ) ) {
            return new \WP_Error( 'mqwc_pairing_incomplete', __( 'The local WordPress connection could not be verified.', 'miraqlum-operator' ) );
        }
        $connection = array( 'status' => 'connected', 'site_id' => sanitize_text_field( $result['site_id'] ), 'control_token' => sanitize_text_field( $result['control_token'] ), 'user_id' => get_current_user_id(), 'authority_kind' => 'connector_authority_v1', 'authority_generation' => $credential['generation'], 'connected_at' => gmdate( 'c' ), 'last_error' => '' );
        update_option( OPTION_CONNECTION, $connection, false );
        delete_option( OPTION_CONNECTION . '_pairing_pending' );
        $this->audit->add( 'connect', 'success', $request_id );
        return $connection;
    }

    /** Reconnect the existing Connector-only grant without changing site/account ownership. */
    public function reconnect_wordpress_access(): array|\WP_Error {
        $connection = $this->get();
        if ( ! $this->is_connected() ) { return new \WP_Error( 'mqwc_not_connected', __( 'Connect this WordPress site first.', 'miraqlum-operator' ) ); }
        if ( ! current_user_can( 'manage_options' ) ) {
            return new \WP_Error( 'mqwc_wordpress_principal_mismatch', __( 'Local WordPress administrator permission is required to secure this connection.', 'miraqlum-operator' ) );
        }
        $credential = $this->local_credential();
        if ( is_wp_error( $credential ) ) { return $credential; }
        // Persist the expected old identity until a committed response is obtained.
        // On response loss, the exact same generation is reconciled, not recreated.
        $request_id = wp_generate_uuid4();
        $result = $this->gateway->replace_authority( $connection['site_id'], $connection['control_token'], array(
            'request_id' => $request_id,
            'expected_generation' => $connection['authority_generation'],
            'authority' => $credential,
            'connector_version' => VERSION,
        ) );
        if ( is_wp_error( $result ) ) { $this->audit->add( 'authority_replace', 'pending', $request_id, $result->get_error_code() ); return $result; }
        if ( true !== ( $result['verified'] ?? false ) || $credential['generation'] !== ( $result['generation'] ?? '' ) ) {
            return new \WP_Error( 'mqwc_authority_outcome_pending', __( 'Connection verification is pending. Retry this same local connection action.', 'miraqlum-operator' ) );
        }
        $connection['user_id'] = get_current_user_id();
        $connection['authority_kind'] = 'connector_authority_v1';
        $connection['authority_generation'] = $credential['generation'];
        $connection['last_error'] = '';
        update_option( OPTION_CONNECTION, $connection, false );
        $this->audit->add( 'authority_replace', 'success', $request_id );
        return $connection;
    }

    private function endpoints(): array {
        return array( 'site_url' => home_url( '/' ), 'site_info_url' => rest_url( 'miraqlum/v1/site-info' ), 'draft_url' => rest_url( 'miraqlum/v1/create-test-draft' ), 'audit_url' => rest_url( 'miraqlum/v1/audit' ) );
    }
    private function local_credential(): array|\WP_Error {
        $state = Site_Authority::state();
        if ( ! current_user_can( 'manage_options' ) || empty( $state['active'] ) || (int) ( $state['actor_id'] ?? 0 ) !== get_current_user_id() ) {
            return new \WP_Error( 'mqwc_local_consent_required', __( 'Choose and save the local WordPress permissions before connecting.', 'miraqlum-operator' ) );
        }
        if ( 'https' !== wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) ) { return new \WP_Error( 'mqwc_https_required', __( 'A public HTTPS WordPress site is required.', 'miraqlum-operator' ) ); }
        if ( empty( $state['secret'] ) ) { $state['secret'] = bin2hex( random_bytes( 32 ) ); update_option( Site_Authority::option(), $state, false ); }
        return array( 'kind' => 'connector_authority_v1', 'secret' => $state['secret'], 'generation' => $state['generation'], 'site_key' => $state['site_key'], 'channel' => CHANNEL, 'endpoint' => rest_url( 'miraqlum/v1/authority/request' ) );
    }

    public function disconnect(): array|\WP_Error {
        if ( ! current_user_can( 'manage_options' ) ) { return new \WP_Error( 'mqwc_forbidden', __( 'Local administrator permission is required.', 'miraqlum-operator' ) ); }
        $connection = $this->get();
        Site_Authority::revoke();
        $proof = 'local_authority_revoked';
        if ( ! empty( $connection['site_id'] ) && ! empty( $connection['control_token'] ) ) {
            $result = $this->gateway->revoke( $connection['site_id'], $connection['control_token'] );
            $proof = is_wp_error( $result ) ? 'local_authority_revoked_gateway_unreachable' : ( $result['revoke_proof'] ?? $proof );
        }
        delete_option( OPTION_CONNECTION );
        delete_option( OPTION_CONNECTION . '_pairing_pending' );
        $this->audit->add( 'disconnect', 'success', wp_generate_uuid4() );
        return array( 'disconnected' => true, 'revoke_proof' => $proof );
    }
}
