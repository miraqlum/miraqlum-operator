<?php
namespace MiraQlum\WPConnector;
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-local-state.php';

class Connection {
    private Gateway_Client $gateway;
    private Audit $audit;
    private ?array $lease = null;
    public function __construct( Gateway_Client $gateway, Audit $audit ) {
        $this->gateway = $gateway; $this->audit = $audit;
        add_action( $this->revoke_hook(), array( $this, 'retry_pending_revocation' ) );
        if ( $this->revocation_pending() ) { $this->schedule_revocation(); }
    }
    public function revocation_pending(): bool {
        $snapshot = Local_State::read( $this->revoke_option() );
        return is_wp_error( $snapshot ) || ! empty( $snapshot['value'] );
    }
    private function revoke_option(): string { return OPTION_CONNECTION . '_revoke_pending'; }
    private function revoke_hook(): string { return OPTION_CONNECTION . '_revoke_retry'; }

    /** Serialize network actions without blocking the independent local revoke. */
    private function connection_action( callable $action ): array|\WP_Error {
        $key = OPTION_CONNECTION . '_action_lock';
        $previous = Local_State::read( $key );
        if ( is_wp_error( $previous ) ) { return $previous; }
        $lock = array( 'id' => wp_generate_uuid4(), 'expires' => time() + 120 );
        if ( ( ! empty( $previous['value'] ) && ( $previous['value']['expires'] ?? PHP_INT_MAX ) >= time() ) || ! Local_State::write( $key, $previous, $lock ) ) {
            return new \WP_Error( 'mqwc_connection_action_pending', __( 'A connection action is finishing. Please retry shortly. Local revocation, if requested, is already effective.', 'miraqlum-operator' ) );
        }
        $this->lease = $lock;
        try { return $action(); }
        finally {
            Local_State::remove( $key, array( 'raw' => maybe_serialize( $lock ) ) );
            $this->lease = null;
        }
    }
    private function owns_action(): bool {
        return null !== $this->lease && $this->lease['expires'] >= time() && Local_State::value( OPTION_CONNECTION . '_action_lock' ) === $this->lease;
    }
    public function connect(): array|\WP_Error { return $this->connection_action( function () { return $this->connect_current(); } ); }
    public function reconnect_wordpress_access(): array|\WP_Error { return $this->connection_action( function () { return $this->reconnect_current(); } ); }
    public function get(): array { return Local_State::value( OPTION_CONNECTION ); }
    private function has_connection( array $c ): bool {
        return 'connected' === ( $c['status'] ?? '' ) && ! empty( $c['site_id'] ) && ! empty( $c['control_token'] ) && 'connector_authority_v1' === ( $c['authority_kind'] ?? '' ) && ! empty( $c['authority_generation'] );
    }
    public function is_connected(): bool {
        $c = $this->get();
        return ! $this->revocation_pending() && $this->has_connection( $c ) && $this->grant_is_current( $c['authority_generation'] );
    }

    private function connect_current(): array|\WP_Error {
        $cleanup = $this->finish_pending_revocation();
        if ( is_wp_error( $cleanup ) ) { return $cleanup; }
        $before = Local_State::read( OPTION_CONNECTION );
        if ( is_wp_error( $before ) ) { return $before; }
        // Explicit re-consent may require replacing the previous server generation.
        if ( $this->has_connection( $before['value'] ) ) { return $this->reconnect_current(); }
        $credential = $this->local_credential();
        if ( is_wp_error( $credential ) ) { return $credential; }
        $pending_before = Local_State::read( OPTION_CONNECTION . '_pairing_pending' );
        if ( is_wp_error( $pending_before ) ) { return $pending_before; }
        $pending = $pending_before['value'];
        if ( ( $pending['generation'] ?? '' ) !== $credential['generation'] ) {
            $pending = array( 'request_id' => wp_generate_uuid4(), 'pairing_state' => wp_generate_password( 48, false, false ), 'generation' => $credential['generation'] );
            if ( ! Local_State::write( OPTION_CONNECTION . '_pairing_pending', $pending_before, $pending ) ) { return Local_State::failure(); }
        }
        $pending_snapshot = array( 'raw' => maybe_serialize( $pending ) );
        $staged = array( 'pending_connection_action' => $this->lease['id'], 'pending_authority_generation' => $credential['generation'] );
        if ( ! $this->owns_action() || ! Local_State::write( OPTION_CONNECTION, $before, $staged ) ) { return Local_State::failure(); }
        $staged_snapshot = array( 'raw' => maybe_serialize( $staged ) );
        $request_id = $pending['request_id'];
        $result = $this->gateway->pair( array_merge( $this->endpoints(), array(
            'request_id' => $request_id, 'pairing_state' => $pending['pairing_state'],
            'connector_version' => VERSION, 'authority' => $credential,
        ) ) );
        if ( is_wp_error( $result ) ) { $this->audit->add( 'connect', 'failed', $request_id, $result->get_error_code() ); return $result; }
        if ( empty( $result['site_id'] ) || empty( $result['control_token'] ) || true !== ( $result['verified'] ?? false ) ) {
            return new \WP_Error( 'mqwc_pairing_incomplete', __( 'The local WordPress connection could not be verified.', 'miraqlum-operator' ) );
        }
        $connection = array( 'status' => 'connected', 'site_id' => sanitize_text_field( $result['site_id'] ), 'control_token' => sanitize_text_field( $result['control_token'] ), 'user_id' => get_current_user_id(), 'authority_kind' => 'connector_authority_v1', 'authority_generation' => $credential['generation'], 'connected_at' => gmdate( 'c' ), 'last_error' => '' );
        if ( ! $this->grant_is_current( $credential['generation'] ) ) { return $this->close_cancelled_connection( $result['site_id'], $result['control_token'], $credential['generation'], '', $staged_snapshot, $connection, $credential['site_key'] ); }
        if ( ! $this->owns_action() || ! Local_State::write( OPTION_CONNECTION, $staged_snapshot, $connection ) ) { return Local_State::failure(); }
        Local_State::remove( OPTION_CONNECTION . '_pairing_pending', $pending_snapshot );
        if ( ! $this->grant_is_current( $credential['generation'] ) ) { return $this->close_cancelled_connection( $connection['site_id'], $connection['control_token'], $credential['generation'], '', array( 'raw' => maybe_serialize( $connection ) ), $connection, $credential['site_key'] ); }
        $this->audit->add( 'connect', 'success', $request_id );
        return $connection;
    }

    /** Reconcile the same site/account, including a lost replace response. */
    private function reconnect_current(): array|\WP_Error {
        $cleanup = $this->finish_pending_revocation();
        if ( is_wp_error( $cleanup ) ) { return $cleanup; }
        $before = Local_State::read( OPTION_CONNECTION );
        if ( is_wp_error( $before ) ) { return $before; }
        $connection = $before['value'];
        if ( ! $this->has_connection( $connection ) ) { return new \WP_Error( 'mqwc_not_connected', __( 'Connect this WordPress site first.', 'miraqlum-operator' ) ); }
        if ( ! current_user_can( 'manage_options' ) ) {
            return new \WP_Error( 'mqwc_wordpress_principal_mismatch', __( 'Local WordPress administrator permission is required to secure this connection.', 'miraqlum-operator' ) );
        }
        $credential = $this->local_credential();
        if ( is_wp_error( $credential ) ) { return $credential; }
        $request_id = wp_generate_uuid4();
        $connection['pending_authority_generation'] = $credential['generation'];
        $connection['pending_connection_action'] = $this->lease['id'];
        if ( ! $this->owns_action() || ! Local_State::write( OPTION_CONNECTION, $before, $connection ) ) { return Local_State::failure(); }
        $staged = array( 'raw' => maybe_serialize( $connection ) );
        $result = $this->gateway->replace_authority( $connection['site_id'], $connection['control_token'], array(
            'request_id' => $request_id, 'expected_generation' => $connection['authority_generation'],
            'authority' => $credential, 'connector_version' => VERSION,
        ) );
        if ( is_wp_error( $result ) ) { $this->audit->add( 'authority_replace', 'pending', $request_id, $result->get_error_code() ); return $result; }
        if ( true !== ( $result['verified'] ?? false ) || $credential['generation'] !== ( $result['generation'] ?? '' ) ) {
            return new \WP_Error( 'mqwc_authority_outcome_pending', __( 'Connection verification is pending. Retry this same local connection action.', 'miraqlum-operator' ) );
        }
        $previous_generation = $connection['authority_generation'];
        $connection['user_id'] = get_current_user_id();
        $connection['authority_kind'] = 'connector_authority_v1';
        $connection['authority_generation'] = $credential['generation'];
        unset( $connection['pending_authority_generation'], $connection['pending_connection_action'] );
        $connection['last_error'] = '';
        if ( ! $this->grant_is_current( $credential['generation'] ) ) { return $this->close_cancelled_connection( $connection['site_id'], $connection['control_token'], $credential['generation'], $previous_generation, $staged, $connection, $credential['site_key'] ); }
        if ( ! $this->owns_action() || ! Local_State::write( OPTION_CONNECTION, $staged, $connection ) ) { return Local_State::failure(); }
        if ( ! $this->grant_is_current( $credential['generation'] ) ) { return $this->close_cancelled_connection( $connection['site_id'], $connection['control_token'], $credential['generation'], '', array( 'raw' => maybe_serialize( $connection ) ), $connection, $credential['site_key'] ); }
        $this->audit->add( 'authority_replace', 'success', $request_id );
        return $connection;
    }

    private function endpoints(): array {
        return array( 'site_url' => home_url( '/' ), 'site_info_url' => rest_url( 'miraqlum/v1/site-info' ), 'draft_url' => rest_url( 'miraqlum/v1/create-test-draft' ), 'audit_url' => rest_url( 'miraqlum/v1/audit' ) );
    }
    private function local_credential(): array|\WP_Error {
        $snapshot = Local_State::read( Site_Authority::option() );
        if ( is_wp_error( $snapshot ) ) { return $snapshot; }
        $state = $snapshot['value'];
        if ( ! current_user_can( 'manage_options' ) || empty( $state['active'] ) || (int) ( $state['actor_id'] ?? 0 ) !== get_current_user_id() || (int) ( $state['blog_id'] ?? 0 ) !== get_current_blog_id() || ( $state['site_url'] ?? '' ) !== home_url( '/' ) || ( $state['channel'] ?? '' ) !== CHANNEL || empty( $state['generation'] ) || empty( $state['site_key'] ) ) {
            return new \WP_Error( 'mqwc_local_consent_required', __( 'Choose and save the local WordPress permissions before connecting.', 'miraqlum-operator' ) );
        }
        if ( 'https' !== wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) ) { return new \WP_Error( 'mqwc_https_required', __( 'A public HTTPS WordPress site is required.', 'miraqlum-operator' ) ); }
        if ( empty( $state['secret'] ) ) {
            $state['secret'] = bin2hex( random_bytes( 32 ) );
            if ( ! Local_State::write( Site_Authority::option(), $snapshot, $state ) ) { return Local_State::failure(); }
        }
        return array( 'kind' => 'connector_authority_v1', 'secret' => $state['secret'], 'generation' => $state['generation'], 'site_key' => $state['site_key'], 'channel' => CHANNEL, 'endpoint' => rest_url( 'miraqlum/v1/authority/request' ) );
    }
    private function grant_is_current( string $generation ): bool {
        $state = Site_Authority::state();
        return ! empty( $state['active'] ) && ! empty( $state['secret'] ) && ( $state['generation'] ?? '' ) === $generation && (int) ( $state['blog_id'] ?? 0 ) === get_current_blog_id() && ( $state['site_url'] ?? '' ) === home_url( '/' ) && ( $state['channel'] ?? '' ) === CHANNEL;
    }

    private function remember_revocation( string $site_id, string $token, string $generation, string $previous_generation = '' ): bool {
        $snapshot = Local_State::read( $this->revoke_option() );
        if ( is_wp_error( $snapshot ) ) { return false; }
        $pending = array( 'site_id' => $site_id, 'control_token' => $token, 'generation' => $generation );
        if ( '' !== $previous_generation && $previous_generation !== $generation ) { $pending['previous_generation'] = $previous_generation; }
        // Never replace a newer cleanup identity with a late network response.
        if ( ! empty( $snapshot['value']['awaiting_connection'] ) && ! empty( $snapshot['value']['generation'] ) && $snapshot['value']['generation'] !== $generation ) { return false; }
        if ( ! empty( $snapshot['value'] ) && empty( $snapshot['value']['awaiting_connection'] ) && $snapshot['value'] !== $pending ) { return false; }
        $saved = $snapshot['value'] === $pending || Local_State::write( $this->revoke_option(), $snapshot, $pending );
        if ( $saved ) { $this->schedule_revocation(); }
        return $saved;
    }
    private function remember_connection_revocation( array $connection ): bool {
        $previous = (string) $connection['authority_generation'];
        $candidate = (string) ( $connection['pending_authority_generation'] ?? $previous );
        return $this->remember_revocation( $connection['site_id'], $connection['control_token'], $candidate, $previous );
    }
    private function schedule_revocation(): void {
        if ( ! wp_next_scheduled( $this->revoke_hook() ) ) { wp_schedule_single_event( time() + 60, $this->revoke_hook() ); }
    }
    private function close_cancelled_connection( string $site_id, string $token, string $generation, string $previous_generation, array $expected, array $verified_connection, string $site_key ): \WP_Error {
        $authority = Local_State::read( Site_Authority::option() );
        if ( is_wp_error( $authority ) ) { return $authority; }
        $a = $authority['value'];
        if ( ! empty( $a['active'] ) ) {
            // A newer explicit consent is not a Disconnect. Keep the verified
            // server identity, never its old grant, for normal same-site retry.
            if ( $this->owns_action() && ! $this->revocation_pending() && ( $a['site_key'] ?? '' ) === $site_key && (int) ( $a['blog_id'] ?? 0 ) === get_current_blog_id() && ( $a['site_url'] ?? '' ) === home_url( '/' ) && ( $a['channel'] ?? '' ) === CHANNEL ) { Local_State::write( OPTION_CONNECTION, $expected, $verified_connection ); }
            return Local_State::failure();
        }
        Local_State::remove( OPTION_CONNECTION, $expected );
        $pending = Local_State::read( OPTION_CONNECTION . '_pairing_pending' );
        if ( ! is_wp_error( $pending ) && ( $pending['value']['generation'] ?? '' ) === $generation ) { Local_State::remove( OPTION_CONNECTION . '_pairing_pending', $pending ); }
        if ( $this->remember_revocation( $site_id, $token, $generation, $previous_generation ) && $this->owns_action() ) { $this->finish_pending_revocation(); }
        return new \WP_Error( 'mqwc_local_access_revoked', __( 'Local access was revoked while the connection was being verified. The cancelled connection cannot be used.', 'miraqlum-operator' ) );
    }

    public function retry_pending_revocation(): void {
        $result = $this->connection_action( function () { return $this->finish_pending_revocation(); } );
        if ( is_wp_error( $result ) && $this->revocation_pending() ) { $this->schedule_revocation(); }
    }
    /** Compare pre-network snapshots before clearing any local identity. */
    private function finish_pending_revocation(): array|\WP_Error {
        $snapshot = Local_State::read( $this->revoke_option() );
        if ( is_wp_error( $snapshot ) ) { return $snapshot; }
        $pending = $snapshot['value'];
        if ( empty( $pending ) ) { return array( 'disconnected' => true, 'remote_revocation' => 'not_required' ); }
        $connection = Local_State::read( OPTION_CONNECTION );
        if ( is_wp_error( $connection ) ) { return $connection; }
        if ( ! empty( $pending['awaiting_connection'] ) ) {
            $cancelled = (string) ( $pending['generation'] ?? '' );
            $authority = Local_State::read( Site_Authority::option() );
            if ( is_wp_error( $authority ) ) { return $authority; }
            $a = $authority['value'];
            // Legacy unbound placeholders are not permission to revoke a new identity.
            if ( ! empty( $a['active'] ) && ( '' === $cancelled || ( $a['generation'] ?? '' ) === $cancelled ) ) { return Local_State::failure(); }
            $c = $connection['value'];
            if ( '' !== $cancelled && $this->has_connection( $c ) && ( $c['authority_generation'] ?? '' ) === $cancelled ) {
                if ( ! $this->remember_revocation( $c['site_id'], $c['control_token'], $cancelled ) ) { return Local_State::failure(); }
            } else {
                // A lost first-pair response may have no server identity to revoke.
                // The old local generation is closed; do not claim remote cleanup
                // or let this unknown identity prevent an explicitly new consent.
                $pairing = Local_State::read( OPTION_CONNECTION . '_pairing_pending' );
                if ( is_wp_error( $pairing ) ) { return $pairing; }
                if ( '' !== $cancelled && ( $pairing['value']['generation'] ?? '' ) === $cancelled ) { Local_State::remove( OPTION_CONNECTION . '_pairing_pending', $pairing ); }
                if ( ! $this->has_connection( $c ) && isset( $c['pending_connection_action'] ) && ( $c['pending_authority_generation'] ?? '' ) === $cancelled ) { Local_State::remove( OPTION_CONNECTION, $connection ); }
                if ( ! Local_State::remove( $this->revoke_option(), $snapshot ) ) { return Local_State::failure(); }
                wp_clear_scheduled_hook( $this->revoke_hook() );
                if ( $this->revocation_pending() ) { $this->schedule_revocation(); }
                $this->audit->add( 'disconnect', 'pending', wp_generate_uuid4(), 'unknown_pair_identity_locally_revoked' );
                return array( 'disconnected' => true, 'remote_revocation' => 'unverified_locally_revoked' );
            }
            $snapshot = Local_State::read( $this->revoke_option() );
            if ( is_wp_error( $snapshot ) ) { return $snapshot; }
            $pending = $snapshot['value'];
        }
        if ( empty( $pending['site_id'] ) || empty( $pending['control_token'] ) || empty( $pending['generation'] ) ) {
            return new \WP_Error( 'mqwc_revoke_pending', __( 'Local access is revoked. Server-side cleanup could not be verified; contact support before removing the plugin.', 'miraqlum-operator' ) );
        }
        if ( ! $this->owns_action() ) { return Local_State::failure(); }
        $result = $this->gateway->revoke( $pending['site_id'], $pending['control_token'], $pending['generation'], (string) ( $pending['previous_generation'] ?? '' ) );
        $known_generations = array( $pending['generation'], $pending['previous_generation'] ?? $pending['generation'] );
        $confirmed = ! is_wp_error( $result ) && true === ( $result['ok'] ?? false ) && $pending['site_id'] === ( $result['site_id'] ?? '' ) && in_array( $result['generation'] ?? '', $known_generations, true ) && ( true === ( $result['revoked'] ?? false ) || true === ( $result['superseded'] ?? false ) );
        if ( ! $confirmed ) {
            $this->schedule_revocation();
            $this->audit->add( 'disconnect', 'pending', wp_generate_uuid4(), is_wp_error( $result ) ? $result->get_error_code() : 'remote_revoke_unverified' );
            return new \WP_Error( 'mqwc_revoke_pending', __( 'Local access is revoked. Server-side revocation is pending and will retry automatically. Keep the plugin installed until cleanup is confirmed; Connect also retries cleanup first.', 'miraqlum-operator' ) );
        }
        if ( ! $this->owns_action() ) { return Local_State::failure(); }
        $c = $connection['value'];
        if ( ( $c['site_id'] ?? '' ) === $pending['site_id'] && ( $c['control_token'] ?? '' ) === $pending['control_token'] && in_array( $c['authority_generation'] ?? '', $known_generations, true ) && ! $this->grant_is_current( (string) ( $c['pending_authority_generation'] ?? '' ) ) ) { Local_State::remove( OPTION_CONNECTION, $connection ); }
        if ( ! Local_State::remove( $this->revoke_option(), $snapshot ) ) { return Local_State::failure(); }
        wp_clear_scheduled_hook( $this->revoke_hook() );
        if ( $this->revocation_pending() ) { $this->schedule_revocation(); }
        $this->audit->add( 'disconnect', 'success', wp_generate_uuid4(), ! empty( $result['superseded'] ) ? 'prior_generation_superseded' : 'remote_revocation_confirmed' );
        return array( 'disconnected' => true, 'remote_revocation' => ! empty( $result['superseded'] ) ? 'prior_generation_superseded' : 'confirmed', 'revoke_proof' => (string) ( $result['revoke_proof'] ?? '' ) );
    }

    public function disconnect(): array|\WP_Error {
        if ( ! current_user_can( 'manage_options' ) ) { return new \WP_Error( 'mqwc_forbidden', __( 'Local administrator permission is required.', 'miraqlum-operator' ) ); }
        // Only the pre-revoke identity belongs to this Disconnect.
        $connection = Local_State::read( OPTION_CONNECTION );
        if ( is_wp_error( $connection ) ) { return $connection; }
        $authority = Local_State::read( Site_Authority::option() );
        if ( is_wp_error( $authority ) ) { return $authority; }
        $cancelled = (string) ( $authority['value']['generation'] ?? '' );
        $revoked = Site_Authority::revoke( '' === $cancelled ? null : $cancelled );
        if ( is_wp_error( $revoked ) ) { return $revoked; }
        $result = $this->connection_action( function () use ( $connection ) {
            if ( $this->has_connection( $connection['value'] ) && ! $this->remember_connection_revocation( $connection['value'] ) ) { return Local_State::failure(); }
            Local_State::remove( OPTION_CONNECTION, $connection );
            $pending = Local_State::read( OPTION_CONNECTION . '_pairing_pending' );
            if ( ! is_wp_error( $pending ) && ! $this->grant_is_current( (string) ( $pending['value']['generation'] ?? '' ) ) ) { Local_State::remove( OPTION_CONNECTION . '_pairing_pending', $pending ); }
            return $this->finish_pending_revocation();
        } );
        if ( is_wp_error( $result ) && 'mqwc_connection_action_pending' === $result->get_error_code() ) {
            if ( $this->has_connection( $connection['value'] ) ) { $this->remember_connection_revocation( $connection['value'] ); }
            else {
                $pending = Local_State::read( $this->revoke_option() );
                if ( ! is_wp_error( $pending ) && null === $pending['raw'] ) { Local_State::write( $this->revoke_option(), $pending, array( 'awaiting_connection' => true, 'generation' => $cancelled, 'site_key' => (string) ( $authority['value']['site_key'] ?? '' ) ) ); }
            }
            $this->schedule_revocation();
            return new \WP_Error( 'mqwc_revoke_pending', __( 'Local access is revoked. A connection action is finishing; server-side cleanup will retry automatically. Keep the plugin installed until confirmation.', 'miraqlum-operator' ) );
        }
        return $result;
    }
}
