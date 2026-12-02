<?php
namespace MiraQlum\WPConnector;
if ( ! defined( 'ABSPATH' ) ) { exit; }

class Connection {
    private Gateway_Client $gateway;
    private Audit $audit;
    public function __construct( Gateway_Client $gateway, Audit $audit ) {
        $this->gateway = $gateway; $this->audit = $audit;
        add_action( $this->revoke_hook(), array( $this, 'retry_pending_revocation' ) );
        if ( $this->revocation_pending() ) { $this->schedule_revocation(); }
    }
    public function revocation_pending(): bool { return ! empty( get_option( $this->revoke_option(), array() ) ); }
    private function revoke_option(): string { return OPTION_CONNECTION . '_revoke_pending'; }
    private function revoke_hook(): string { return OPTION_CONNECTION . '_revoke_retry'; }

    /** Serialize only connection lifecycle changes, including cleanup retries. */
    private function connection_action( callable $action ): array|\WP_Error {
        $key = OPTION_CONNECTION . '_action_lock';
        $lock = array( 'id' => wp_generate_uuid4(), 'expires' => time() + 120 );
        $previous = get_option( $key, array() );
        if ( is_array( $previous ) && ! empty( $previous['expires'] ) && $previous['expires'] < time() ) {
            // Exact-value comparison prevents an expired request from removing a newer lock.
            global $wpdb;
            $removed = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, maybe_serialize( $previous ) ) );
            if ( $removed ) { wp_cache_delete( $key, 'options' ); }
        }
        if ( ! add_option( $key, $lock, '', false ) ) {
            return new \WP_Error( 'mqwc_connection_action_pending', __( 'A connection action is finishing. Please retry shortly. Local revocation, if requested, is already effective.', 'miraqlum-operator' ) );
        }
        try { return $action(); }
        finally {
            // The same exact comparison also contains a late request after lock expiry.
            global $wpdb;
            if ( $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $key, maybe_serialize( $lock ) ) ) ) { wp_cache_delete( $key, 'options' ); }
        }
    }

    public function connect(): array|\WP_Error { return $this->connection_action( function () { return $this->connect_current(); } ); }
    public function reconnect_wordpress_access(): array|\WP_Error { return $this->connection_action( function () { return $this->reconnect_current(); } ); }

    public function get(): array { $value = get_option( OPTION_CONNECTION, array() ); return is_array( $value ) ? $value : array(); }
    public function is_connected(): bool { $c = $this->get(); return ! $this->revocation_pending() && 'connected' === ( $c['status'] ?? '' ) && ! empty( $c['site_id'] ) && ! empty( $c['control_token'] ) && 'connector_authority_v1' === ( $c['authority_kind'] ?? '' ) && ! empty( $c['authority_generation'] ); }

    private function connect_current(): array|\WP_Error {
        $cleanup = $this->finish_pending_revocation();
        if ( is_wp_error( $cleanup ) ) { return $cleanup; }
        if ( $this->is_connected() ) { return $this->reconnect_current(); }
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
        if ( ! $this->grant_is_current( $credential['generation'] ) ) { return $this->close_cancelled_connection( $result['site_id'], $result['control_token'], $credential['generation'] ); }
        $connection = array( 'status' => 'connected', 'site_id' => sanitize_text_field( $result['site_id'] ), 'control_token' => sanitize_text_field( $result['control_token'] ), 'user_id' => get_current_user_id(), 'authority_kind' => 'connector_authority_v1', 'authority_generation' => $credential['generation'], 'connected_at' => gmdate( 'c' ), 'last_error' => '' );
        update_option( OPTION_CONNECTION, $connection, false );
        delete_option( OPTION_CONNECTION . '_pairing_pending' );
        $this->audit->add( 'connect', 'success', $request_id );
        return $connection;
    }

    /** Reconnect the existing Connector-only grant without changing site/account ownership. */
    private function reconnect_current(): array|\WP_Error {
        $cleanup = $this->finish_pending_revocation();
        if ( is_wp_error( $cleanup ) ) { return $cleanup; }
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
        $connection['pending_authority_generation'] = $credential['generation'];
        update_option( OPTION_CONNECTION, $connection, false );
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
        if ( ! $this->grant_is_current( $credential['generation'] ) ) { return $this->close_cancelled_connection( $connection['site_id'], $connection['control_token'], $credential['generation'], $connection['authority_generation'] ); }
        $connection['user_id'] = get_current_user_id();
        $connection['authority_kind'] = 'connector_authority_v1';
        $connection['authority_generation'] = $credential['generation'];
        unset( $connection['pending_authority_generation'] );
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

    private function grant_is_current( string $generation ): bool {
        $state = Site_Authority::state();
        return ! empty( $state['active'] ) && ( $state['generation'] ?? '' ) === $generation;
    }

    private function remember_revocation( string $site_id, string $token, string $generation, string $previous_generation = '' ): void {
        // This is cleanup-only material: no Connector secret, actor, grant or content data.
        $pending = array( 'site_id' => $site_id, 'control_token' => $token, 'generation' => $generation );
        if ( '' !== $previous_generation && $previous_generation !== $generation ) { $pending['previous_generation'] = $previous_generation; }
        update_option( $this->revoke_option(), $pending, false );
        $this->schedule_revocation();
    }

    private function remember_connection_revocation( array $connection ): void {
        // A lost replace response may have committed either of these two known
        // generations; no later or caller-selected generation is covered.
        $previous = (string) $connection['authority_generation'];
        $candidate = (string) ( $connection['pending_authority_generation'] ?? $previous );
        $this->remember_revocation( $connection['site_id'], $connection['control_token'], $candidate, $previous );
    }

    private function schedule_revocation(): void {
        if ( ! wp_next_scheduled( $this->revoke_hook() ) ) { wp_schedule_single_event( time() + 60, $this->revoke_hook() ); }
    }

    private function close_cancelled_connection( string $site_id, string $token, string $generation, string $previous_generation = '' ): \WP_Error {
        delete_option( OPTION_CONNECTION );
        delete_option( OPTION_CONNECTION . '_pairing_pending' );
        $this->remember_revocation( $site_id, $token, $generation, $previous_generation );
        $this->finish_pending_revocation();
        return new \WP_Error( 'mqwc_local_access_revoked', __( 'Local access was revoked while the connection was being verified. The cancelled connection cannot be used.', 'miraqlum-operator' ) );
    }

    /** WP-Cron can only finish the exact prior generation's revocation. */
    public function retry_pending_revocation(): void {
        $result = $this->connection_action( function () { return $this->finish_pending_revocation(); } );
        if ( is_wp_error( $result ) && $this->revocation_pending() ) { $this->schedule_revocation(); }
    }

    private function finish_pending_revocation(): array|\WP_Error {
        $pending = get_option( $this->revoke_option(), array() );
        if ( ! is_array( $pending ) || empty( $pending ) ) { return array( 'disconnected' => true, 'remote_revocation' => 'not_required' ); }
        if ( ! empty( $pending['awaiting_connection'] ) ) {
            // A Disconnect interrupted a locked request. Read its final connection
            // only after acquiring that same lifecycle lock; never overwrite it
            // with a stale snapshot taken while the earlier request was running.
            $connection = $this->get();
            if ( ! empty( $connection['site_id'] ) && ! empty( $connection['control_token'] ) && ! empty( $connection['authority_generation'] ) ) {
                $this->remember_connection_revocation( $connection );
                $pending = get_option( $this->revoke_option(), array() );
            }
        }
        if ( empty( $pending['site_id'] ) || empty( $pending['control_token'] ) || empty( $pending['generation'] ) ) {
            return new \WP_Error( 'mqwc_revoke_pending', __( 'Local access is revoked. Server-side cleanup could not be verified; contact support before removing the plugin.', 'miraqlum-operator' ) );
        }
        $result = $this->gateway->revoke( $pending['site_id'], $pending['control_token'], $pending['generation'], (string) ( $pending['previous_generation'] ?? '' ) );
        $known_generations = array( $pending['generation'], $pending['previous_generation'] ?? $pending['generation'] );
        $confirmed = ! is_wp_error( $result ) && true === ( $result['ok'] ?? false ) && $pending['site_id'] === ( $result['site_id'] ?? '' ) && in_array( $result['generation'] ?? '', $known_generations, true ) && ( true === ( $result['revoked'] ?? false ) || true === ( $result['superseded'] ?? false ) );
        if ( ! $confirmed ) {
            $this->schedule_revocation();
            $this->audit->add( 'disconnect', 'pending', wp_generate_uuid4(), is_wp_error( $result ) ? $result->get_error_code() : 'remote_revoke_unverified' );
            return new \WP_Error( 'mqwc_revoke_pending', __( 'Local access is revoked. Server-side revocation is pending and will retry automatically. Keep the plugin installed until cleanup is confirmed; Connect also retries cleanup first.', 'miraqlum-operator' ) );
        }
        $connection = $this->get();
        if ( ( $connection['site_id'] ?? '' ) === $pending['site_id'] && ( $connection['control_token'] ?? '' ) === $pending['control_token'] && in_array( $connection['authority_generation'] ?? '', $known_generations, true ) ) { delete_option( OPTION_CONNECTION ); }
        delete_option( $this->revoke_option() );
        wp_clear_scheduled_hook( $this->revoke_hook() );
        $this->audit->add( 'disconnect', 'success', wp_generate_uuid4(), ! empty( $result['superseded'] ) ? 'prior_generation_superseded' : 'remote_revocation_confirmed' );
        return array( 'disconnected' => true, 'remote_revocation' => ! empty( $result['superseded'] ) ? 'prior_generation_superseded' : 'confirmed', 'revoke_proof' => (string) ( $result['revoke_proof'] ?? '' ) );
    }

    public function disconnect(): array|\WP_Error {
        if ( ! current_user_can( 'manage_options' ) ) { return new \WP_Error( 'mqwc_forbidden', __( 'Local administrator permission is required.', 'miraqlum-operator' ) ); }
        // Close local access even when another connection request or the Gateway is unavailable.
        Site_Authority::revoke();
        $result = $this->connection_action( function () {
            $connection = $this->get();
            if ( ! empty( $connection['site_id'] ) && ! empty( $connection['control_token'] ) && ! empty( $connection['authority_generation'] ) ) {
                $this->remember_connection_revocation( $connection );
            }
            delete_option( OPTION_CONNECTION );
            delete_option( OPTION_CONNECTION . '_pairing_pending' );
            return $this->finish_pending_revocation();
        } );
        if ( is_wp_error( $result ) && 'mqwc_connection_action_pending' === $result->get_error_code() ) {
            // add_option is deliberate: an in-flight response may already have
            // retained a more precise cleanup identity; do not overwrite it.
            add_option( $this->revoke_option(), array( 'awaiting_connection' => true ), '', false );
            $this->schedule_revocation();
            return new \WP_Error( 'mqwc_revoke_pending', __( 'Local access is revoked. A connection action is finishing; server-side cleanup will retry automatically. Keep the plugin installed until confirmation.', 'miraqlum-operator' ) );
        }
        return $result;
    }
}
