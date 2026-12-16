<?php
namespace MiraQlum\Operator;

if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/class-native-content-frame.php';
require_once __DIR__ . '/class-local-state.php';

/**
 * Site-local admission boundary. This is NOT a WordPress authentication provider.
 * No determine_current_user / application-password / XML-RPC hook is registered.
 * Trusted native PHP is not sandboxed. Admission precedes the bounded actor context.
 */
final class Site_Authority {
    private bool $executing = false;
    private static int $remote_depth = 0;
    private array $last_native_failure = array();
    private array $background_notice_levels = array();
    private array $admitted = array();
    
    private array $plain_url_literals = array();
    private array $portal_baselines = array();
    private bool $observing_url_metadata = false;
    private array $metadata_preservation_baselines = array();
    private array $metadata_preservation_hooks = array();
    private array $native_content_ids = array();
    private int $native_content_creates = 0;

    public static function option(): string { return OPTION_CONNECTION . '_authority_v1'; }

    public function register_hooks(): void {
        add_action( 'rest_api_init', function (): void {
            register_rest_route( 'miraqlum/v1', '/authority/request', array(
                'methods' => 'POST',
                'permission_callback' => array( $this, 'authenticate' ),
                'callback' => array( $this, 'dispatch' ),
            ) );
        } );
        add_action( 'admin_post_mqwc_authority_save', array( $this, 'save_local' ) );
        add_action( 'admin_post_mqwc_authority_revoke', array( $this, 'revoke_local' ) );
        add_filter( 'upgrader_pre_install', array( $this, 'guard_upgrader' ), PHP_INT_MAX, 2 );
        add_filter( 'upgrader_source_selection', array( $this, 'guard_upgrader_source' ), PHP_INT_MAX, 4 );
        add_filter( 'validate_plugin_requirements', array( $this, 'guard_software_requirements' ), PHP_INT_MAX, 2 );
        add_filter( 'validate_theme_requirements', array( $this, 'guard_software_requirements' ), PHP_INT_MAX, 2 );
        add_action( 'deactivate_plugin', array( $this, 'deny_software_effect' ), -9999 );
        add_action( 'pre_uninstall_plugin', array( $this, 'deny_software_effect' ), -9999 );
        add_action( 'delete_plugin', array( $this, 'deny_software_effect' ), -9999 );
        add_action( 'delete_theme', array( $this, 'deny_software_effect' ), -9999 );
        // Defense in depth during an admitted native callback, not a PHP sandbox.
        add_filter( 'user_has_cap', array( $this, 'filter_caps' ), PHP_INT_MAX, 4 );
        add_filter( 'map_meta_cap', array( $this, 'filter_meta_caps' ), PHP_INT_MAX, 4 );
        add_filter( 'get_post_metadata', array( $this, 'observe_url_metadata' ), PHP_INT_MAX, 5 );
        add_action( 'set_current_user', array( $this, 'assert_bound_actor' ), PHP_INT_MAX );
        add_action( 'switch_blog', array( $this, 'assert_bound_blog' ), -9999, 3 );
        foreach ( array( 'site_admins', 'active_sitewide_plugins', 'allowedthemes', 'registration', 'add_new_users', 'admin_email', 'siteurl', 'auto_update_plugins', 'auto_update_themes', 'auto_update_core_major', 'auto_update_core_minor', 'upload_filetypes' ) as $option ) {
            add_filter( 'pre_add_site_option_' . $option, array( $this, 'deny_network_write' ), -9999, 3 );
            add_filter( 'pre_update_site_option_' . $option, array( $this, 'deny_network_write' ), -9999, 4 );
            add_action( 'pre_delete_site_option_' . $option, array( $this, 'deny_network_write' ), -9999, 2 );
        }
        add_filter( 'wp_pre_insert_user_data', array( $this, 'deny_user_write' ), PHP_INT_MAX, 4 );
        add_action( 'delete_user', array( $this, 'deny_user_write' ), -9999 );
        add_action( 'wpmu_delete_user', array( $this, 'deny_user_write' ), -9999 );
        add_filter( 'add_user_metadata', array( $this, 'deny_user_meta' ), -9999, 5 );
        add_filter( 'update_user_metadata', array( $this, 'deny_user_meta' ), -9999, 5 );
        add_filter( 'delete_user_metadata', array( $this, 'deny_user_meta' ), -9999, 5 );
        add_filter( 'pre_update_option', array( $this, 'protect_option' ), -9999, 3 );
        // Recheck the final value: another native filter must not turn a no-op into an undelegated write.
        add_filter( 'pre_update_option', array( $this, 'protect_option' ), PHP_INT_MAX, 3 );
        add_action( 'add_option', array( $this, 'protect_option_add' ), -9999, 2 );
        add_action( 'delete_option', array( $this, 'protect_option_delete' ), -9999 );
        add_action( 'wp_before_execute_ability', array( $this, 'assert_core_input' ), PHP_INT_MAX, 2 );
        add_filter( 'wp_insert_post_data', array( $this, 'protect_post' ), PHP_INT_MAX, 4 );
        add_filter( 'add_post_metadata', array( $this, 'protect_meta' ), -9999, 5 );
        add_filter( 'update_post_metadata', array( $this, 'protect_meta' ), -9999, 5 );
        add_filter( 'delete_post_metadata', array( $this, 'protect_frame_meta_delete' ), -9999, 5 );
        add_action( 'wp_insert_post', array( $this, 'capture_frame_post' ), -9999, 3 );
        add_filter( 'pre_delete_post', array( $this, 'protect_frame_delete' ), -9999, 3 );
        add_filter( 'pre_delete_attachment', array( $this, 'protect_frame_delete' ), -9999, 3 );
        add_filter( 'pre_trash_post', array( $this, 'protect_frame_trash' ), -9999, 3 );
        add_filter( 'pre_insert_term', array( $this, 'protect_frame_term_create' ), -9999, 3 );
        add_action( 'edit_terms', array( $this, 'protect_frame_term_effect' ), -9999, 3 );
        add_action( 'pre_delete_term', array( $this, 'protect_frame_term_effect' ), -9999, 2 );
        add_action( 'add_term_relationship', array( $this, 'protect_frame_relationship' ), -9999, 3 );
        add_action( 'delete_term_relationships', array( $this, 'protect_frame_relationship' ), -9999, 3 );
    }

    public static function state(): array {
        return Local_State::value( self::option() );
    }

    /** Only called by a local, nonce-checked admin action (also used by isolated QA). */
    public static function consent( bool $content ): array|\WP_Error {
        if ( ! current_user_can( 'manage_options' ) ) {
            return self::error( 'local_admin_required', 403 );
        }
        $snapshot = Local_State::read( self::option() );
        if ( is_wp_error( $snapshot ) ) { return $snapshot; }
        $state = $snapshot['value'];
        // A remote request can never invoke this local-only action.
        if ( self::$remote_depth > 0 || defined( 'REST_REQUEST' ) && REST_REQUEST ) { return self::error( 'local_admin_required', 403 ); }
        $state['actor_id'] = get_current_user_id();
        $state['blog_id'] = get_current_blog_id();
        $state['site_url'] = home_url( '/' );
        $state['channel'] = CHANNEL;
        $state['content'] = $content;
        // Historical package selections are inert; this release has no remote software administration.
        $state['maintenance'] = false;
        $state['consented_at'] = gmdate( 'c' );
        $state['active'] = true;
        // Every local policy change invalidates requests made against the old grant.
        $state['generation'] = wp_generate_uuid4();
        unset( $state['secret'] );
        $state['site_key'] = $state['site_key'] ?? wp_generate_uuid4();
        if ( ! Local_State::write( self::option(), $snapshot, $state ) ) { return Local_State::failure(); }
        return $state;
    }

    public function save_local(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Local administrator permission is required.', 'miraqlum-operator' ) ); }
        check_admin_referer( 'mqwc_authority_save' );
        $secured = Portal_Integrity::secure_existing();
        if ( is_wp_error( $secured ) ) { wp_die( esc_html( $secured->get_error_code() ) ); }
        $result = self::consent( ! empty( $_POST['content'] ) );
        if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_code() ) ); }
        wp_safe_redirect( admin_url( 'admin.php?page=' . ADMIN_SLUG . '&tab=connection' ) );
        exit;
    }

    public function revoke_local(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Local administrator permission is required.', 'miraqlum-operator' ) ); }
        check_admin_referer( 'mqwc_authority_revoke' );
        $result = self::revoke();
        if ( is_wp_error( $result ) ) { wp_die( esc_html( $result->get_error_code() ) ); }
        wp_safe_redirect( admin_url( 'admin.php?page=' . ADMIN_SLUG . '&tab=connection' ) );
        exit;
    }

    public static function revoke( ?string $expected_generation = null ): bool|\WP_Error {
        $snapshot = Local_State::read( self::option() );
        if ( is_wp_error( $snapshot ) ) { return $snapshot; }
        $original = $snapshot['value'];
        $result = self::revoke_snapshot( $snapshot, $expected_generation );
        if ( ! is_wp_error( $result ) ) { return $result; }
        // The only same-generation writer initializes its secret once. If it
        // wins this CAS, revoke that same grant; never retry over a new consent.
        $current = Local_State::read( self::option() );
        if ( is_wp_error( $current ) || ! empty( $original['secret'] ) || empty( $current['value']['secret'] ) ) { return $result; }
        $without_secret = $current['value'];
        unset( $without_secret['secret'] );
        if ( $without_secret !== $original ) { return $result; }
        return self::revoke_snapshot( $current, $expected_generation );
    }

    private static function revoke_snapshot( array $snapshot, ?string $expected_generation ): bool|\WP_Error {
        $state = $snapshot['value'];
        if ( null !== $expected_generation && ( $state['generation'] ?? '' ) !== $expected_generation ) { return Local_State::failure(); }
        $state['active'] = false;
        $state['generation'] = wp_generate_uuid4();
        unset( $state['secret'] );
        return Local_State::write( self::option(), $snapshot, $state ) ? true : Local_State::failure();
    }

    public function authenticate( \WP_REST_Request $request ): bool|\WP_Error {
        $state = self::state();
        $stamp = (string) $request->get_header( 'x-miraqlum-time' );
        $signature = (string) $request->get_header( 'x-miraqlum-signature' );
        if ( empty( $state['active'] ) || empty( $state['secret'] ) || ! ctype_digit( $stamp ) || abs( time() - (int) $stamp ) > 300 ) {
            return self::error( 'authority_authentication_failed', 401 );
        }
        $wire = $this->wire( $request );
        if ( false === $wire || ! hash_equals( hash_hmac( 'sha256', $stamp . "\n" . $wire, $state['secret'] ), $signature ) ) {
            return self::error( 'authority_authentication_failed', 401 );
        }
        return true;
    }

    public function dispatch( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $result = $this->execute( $request );
        $wire = $this->wire( $request );
        $envelope = is_string( $wire ) ? json_decode( $wire, true ) : array();
        $write = ! in_array( $envelope['method'] ?? '', array( 'GET', 'OPTIONS' ), true );
        if ( $write || is_wp_error( $result ) ) {
            ( new Audit() )->add( 'authority_native', is_wp_error( $result ) || $result->get_status() >= 400 ? 'failed' : 'success', wp_generate_uuid4(), is_wp_error( $result ) ? $result->get_error_code() : 'native_' . $result->get_status() );
        }
        return $result;
    }

    private function execute( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $this->plain_url_literals = array();
        $this->portal_baselines = array();
        $this->observing_url_metadata = false;
        // Recheck authentication when called internally too, never assume a dispatcher did it.
        $authenticated = $this->authenticate( $request );
        if ( is_wp_error( $authenticated ) ) { return $authenticated; }
        $state = self::state();
        $envelope = json_decode( $this->wire( $request ), true );
        if ( ! is_array( $envelope ) || array_diff( array_keys( $envelope ), array( 'site_key', 'generation', 'channel', 'method', 'route', 'query', 'body', 'operation_id', 'files', 'content_effect' ) ) ) {
            return self::error( 'authority_invalid_envelope', 400 );
        }
        foreach ( array( 'site_key', 'generation', 'channel' ) as $key ) {
            if ( ! is_string( $envelope[ $key ] ?? null ) || ! hash_equals( (string) ( $state[ $key ] ?? '' ), $envelope[ $key ] ) ) {
                return self::error( 'authority_binding_mismatch', 403 );
            }
        }
        if ( (int) $state['blog_id'] !== get_current_blog_id() || $state['site_url'] !== home_url( '/' ) || CHANNEL !== $state['channel'] ) {
            return self::error( 'authority_binding_mismatch', 403 );
        }
        // A scoped connection may close itself, even after its local actor loses
        // a role. This operation cannot grant, replace or reactivate authority.
        if ( '/miraqlum/v1/authority/revoke' === ( $envelope['route'] ?? '' ) ) {
            if ( 'POST' !== ( $envelope['method'] ?? '' ) || ! empty( $envelope['body'] ) || ! empty( $envelope['query'] ) || ! empty( $envelope['files'] ) ) { return self::error( 'authority_revoke_invalid', 400 ); }
            $revoked = self::revoke( $state['generation'] );
            if ( is_wp_error( $revoked ) ) { return $revoked; }
            return new \WP_REST_Response( array( 'revoked' => true, 'generation_before' => $state['generation'] ), 200 );
        }
        $actor = get_userdata( (int) ( $state['actor_id'] ?? 0 ) );
        if ( ! $actor || ! user_can( $actor, 'manage_options' ) ) { return self::error( 'authority_actor_unavailable', 403 ); }
        $route = $envelope['route'] ?? '';
        $method = $envelope['method'] ?? '';
        $query = $this->native_query( $envelope['query'] ?? array() );
        if ( is_wp_error( $query ) ) { return $query; }
        $body = $envelope['body'] ?? array();
        if ( ! is_array( $body ) ) { return self::error( 'authority_invalid_body', 400 ); }
        $binding = $this->bind_native_captures( $route, $query, $body );
        if ( is_wp_error( $binding ) ) { return $binding; }
        $query = $binding['query'];
        $body = $binding['body'];
        $admission = $this->admit( $route, $method, $query, $body, $state, $envelope['content_effect'] ?? null );
        if ( is_wp_error( $admission ) ) { return $admission; }
        $files = $request->get_file_params();
        $raw_media = '';
        if ( ( isset( $envelope['files'] ) || $files ) && ( array_key_exists( 'url', $body ) || array_key_exists( 'url', $query ) ) ) { return self::error( 'authority_upload_invalid', 400 ); }
        if ( isset( $envelope['files'] ) && ( ! is_array( $envelope['files'] ) || count( $envelope['files'] ) !== 1 || ! is_array( $envelope['files'][0] ?? null ) ) ) { return self::error( 'authority_upload_invalid', 400 ); }
        if ( isset( $envelope['files'] ) && ! $files && '/wp/v2/media' === $route && 'POST' === $method && count( $envelope['files'] ) === 1 ) {
            // The same signed file intent may use Core's native raw upload representation.
            $expected = $envelope['files'][0];
            $raw_media = $request->get_body();
            $mime = $expected['type'] ?? '';
            if ( ! is_string( $expected['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $expected['sha256'] ) || 'file' !== ( $expected['field'] ?? '' ) || ! is_string( $expected['name'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_.-]+$/D', $expected['name'] ) || ! in_array( $mime, array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' ), true ) || $request->get_header( 'content-type' ) !== $mime || ! is_int( $expected['size'] ?? null ) || strlen( $raw_media ) !== $expected['size'] || strlen( $raw_media ) > 16777216 || '' === $raw_media || ! hash_equals( hash( 'sha256', $raw_media ), (string) ( $expected['sha256'] ?? '' ) ) ) { return self::error( 'authority_upload_invalid', 400 ); }
        } elseif ( isset( $envelope['files'] ) || $files ) {
            if ( '/wp/v2/media' !== $route || 'POST' !== $method || count( $files ) !== 1 || ! isset( $files['file'] ) || count( $envelope['files'] ?? array() ) !== 1 ) { return self::error( 'authority_upload_invalid', 400 ); }
            $file = $files['file'];
            $expected = $envelope['files'][0];
            if ( ! is_string( $file['tmp_name'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) || UPLOAD_ERR_OK !== $file['error'] || $file['name'] !== ( $expected['name'] ?? '' ) || $file['size'] !== ( $expected['size'] ?? null ) || $file['size'] > 16777216 || ! hash_equals( hash_file( 'sha256', $file['tmp_name'] ), (string) ( $expected['sha256'] ?? '' ) ) ) { return self::error( 'authority_upload_invalid', 400 ); }
            $type = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'] );
            if ( empty( $type['type'] ) || ! in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' ), true ) ) { return self::error( 'authority_upload_type_forbidden', 403 ); }
        }
        $write = $admission['mutation'] ?? ! in_array( $method, array( 'GET', 'OPTIONS' ), true );
        $key = '';
        if ( $write ) {
            $id = $envelope['operation_id'] ?? '';
            if ( ! is_string( $id ) || ! preg_match( '/^[a-f0-9]{64}$/D', $id ) ) { return self::error( 'authority_operation_required', 400 ); }
            $key = OPTION_REPLAY_PREFIX . hash( 'sha256', $state['generation'] . $id );
            if ( random_int( 1, 128 ) === 1 ) { $this->prune_replay_markers(); }
            global $wpdb;
            $count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( OPTION_REPLAY_PREFIX ) . '%' ) );
            if ( $count >= 100000 ) { $this->prune_replay_markers(); return self::error( 'authority_replay_storage_full', 503 ); }
            // add_option has a unique key. A lost response never causes a blind replay.
            if ( ! add_option( $key, array( 'state' => 'started', 'at' => time(), 'digest' => hash( 'sha256', $request->get_body() ) ), '', false ) ) {
                return self::error( 'authority_verify_first', 409 );
            }
        }
        $previous = get_current_user_id();
        $response = null;
        $raw_media_check = null;
        $this->last_native_failure = array();
        $this->native_content_ids = array();
        $this->native_content_creates = 0;
        try {
            $admission['actor_id'] = (int) $state['actor_id'];
            $admission['blog_id'] = (int) $state['blog_id'];
            $admission['generation'] = $state['generation'];
            $this->admitted = $admission;
            $this->executing = true;
            self::$remote_depth++;
            wp_set_current_user( (int) $state['actor_id'] );
            kses_init();
            $this->pin_plain_url_literals( array( $body, $query ) );
            // wp_set_current_user fires set_current_user -> kses_init with filtered capabilities.
            $native = new \WP_REST_Request( $method, $route );
            $native->set_query_params( $query );
            if ( $body ) { $native->set_header( 'content-type', 'application/json' ); $native->set_body( wp_json_encode( $body ) ); }
            if ( $files ) { $native->set_file_params( $files ); $native->set_body_params( $body ); }
            if ( '' !== $raw_media ) {
                $native->set_header( 'content-type', $expected['type'] );
                $native->set_header( 'content-disposition', 'attachment; filename="' . $expected['name'] . '"' );
                $native->set_body( $raw_media );
                $native->set_body_params( $body );
            }
            if ( '' !== $raw_media ) {
                // Reuse Core's actual temporary-file MIME inspection before insertion/optimization.
                $raw_media_check = static function ( array $file ) use ( $expected ): array {
                    $type = wp_check_filetype_and_ext( $file['tmp_name'], $expected['name'] );
                    if ( ( $type['type'] ?? '' ) !== $expected['type'] ) { $file['error'] = 'authority_upload_type_forbidden'; }
                    return $file;
                };
                add_filter( 'wp_handle_sideload_prefilter', $raw_media_check );
            }
            $response = rest_do_request( $native );
            if ( $write && $response->get_status() >= 400 ) {
                // A native provider may catch its own exception after a partial
                // effect. A returned error alone does not prove ZERO writes.
                return self::error( 'authority_native_outcome_requires_readback', 409, array_merge( self::native_failure( $response->get_data() ), $this->last_native_failure ) );
            }
            if ( 'DELETE' === $method && '/wp-abilities/v1/abilities/elementor/publish-document/run' === $route ) {
                $input = $body['input'] ?? $query['input'] ?? array();
                $target_id = (int) ( $input['post_id'] ?? 0 );
                $published = $response->get_data();
                if ( 200 !== $response->get_status() || $target_id < 1 || $target_id !== ( $published['post_id'] ?? null ) || 'publish' !== ( $published['status'] ?? null ) || 'publish' !== get_post_status( $target_id ) ) {
                    return self::error( 'authority_native_outcome_requires_readback', 409 );
                }
                // Elementor saves draft styles for previews, then publishes through Core without a document save.
                do_action( 'elementor/atomic-widgets/styles/clear', array( 'local', $target_id ) );
            }
            $content_frame = $admission['native_content_frame'] ?? null;
            if ( is_array( $content_frame ) && 'create' === $content_frame['operation'] && $response->get_status() < 400 ) {
                $native_data = $response->get_data();
                $created_id = $native_data[ $content_frame['output_container'] ]['id'] ?? null;
                if ( 1 !== count( $this->native_content_ids ) || $created_id !== $this->native_content_ids[0] ) { return self::error( 'authority_native_outcome_requires_readback', 409 ); }
            }
            if ( ! empty( $admission['core_post_target'] ) && $response->get_status() < 400 ) {
                if ( $response->get_data() !== $admission['core_post_target'] ) { return self::error( 'authority_native_outcome_requires_readback', 409 ); }
                $observed = Native_Core_Contract::read_post( array( 'ID' => $admission['core_post_target'] ) );
                if ( is_wp_error( $observed ) ) { return self::error( 'authority_native_outcome_requires_readback', 409 ); }
                $response->set_data( $observed );
            } elseif ( 'GET' === $method && str_starts_with( $route, '/wp-abilities/v1/abilities' ) && ! str_ends_with( $route, '/run' ) && $response->get_status() < 400 ) {
                $response->set_data( Native_Content_Frame::discovery( Native_Core_Contract::discovery( $response->get_data() ) ) );
            }
            // Complete the native sub-request response chain only after internal
            // outcome checks, as Core does for batch requests (including _fields).
            $response = apply_filters( 'rest_post_dispatch', rest_ensure_response( $response ), rest_get_server(), $native );
            if ( $this->background_notice_levels ) { $response->header( 'X-MiraQlum-Background-Notices', implode( ',', array_keys( $this->background_notice_levels ) ) ); }
            // Structural Connector revision report; not a permission grant or callback sandbox.
            if ( 'GET' === $method && str_starts_with( $route, '/wp-abilities/v1/abilities' ) && ! str_ends_with( $route, '/run' ) && $response->get_status() < 400 ) { $response->header( 'X-MiraQlum-Local-Contract', '1' ); }
            if ( 'GET' === $method && 'edit' === ( $query['context'] ?? '' ) && preg_match( '#^/wp/v2/pages/[1-9][0-9]*$#D', $route ) && 200 === $response->get_status() ) {
                $response->header( 'X-MiraQlum-Native-Preservation', '1' );
                // A native publisher may promote even an older autosave of this actor.
                // Expose only its presence on this exact authenticated edit read.
                if ( wp_get_post_autosave( (int) basename( $route ), get_current_user_id() ) ) {
                    $response->header( 'X-MiraQlum-Pending-Autosave', '1' );
                }
            }
            if ( 'OPTIONS' === $method && '/wp/v2/media' === $route && $response->get_status() < 400 ) { $response->header( 'X-MiraQlum-Media-Transport', 'raw-sha256-v1' ); }
            if ( $key ) { update_option( $key, array( 'state' => 'returned', 'at' => time(), 'status' => $response->get_status() ), false ); }
            return $response;
        } catch ( \Throwable $error ) {
            // Keep the started marker. Caller must inspect native state before another intent.
            return self::error( 'authority_native_outcome_requires_readback', 409, array_merge( self::native_failure( $error ), $this->last_native_failure ) );
        } finally {
            if ( $raw_media_check ) { remove_filter( 'wp_handle_sideload_prefilter', $raw_media_check ); }
            foreach ( $this->metadata_preservation_hooks as $hook ) { remove_filter( $hook, array( $this, 'preserve_observed_metadata' ), PHP_INT_MAX ); }
            $this->metadata_preservation_hooks = array();
            $this->metadata_preservation_baselines = array();
            $this->executing = false;
                $this->plain_url_literals = array();
            $this->portal_baselines = array();
            $this->observing_url_metadata = false;
            self::$remote_depth--;
            $this->admitted = array();
            $this->last_native_failure = array();
            $this->background_notice_levels = array();
            if ( function_exists( 'restore_current_blog' ) ) {
                while ( get_current_blog_id() !== (int) $state['blog_id'] && ! empty( $GLOBALS['_wp_switched_stack'] ) ) { restore_current_blog(); }
            }
            wp_set_current_user( $previous );
            kses_init();
        }
    }

    private function wire( \WP_REST_Request $request ): string|false {
        $encoded = (string) $request->get_header( 'x-miraqlum-envelope' );
        if ( strlen( $encoded ) > 65536 || strlen( $request->get_body() ) > 20971520 ) { return false; }
        return $encoded ? base64_decode( $encoded, true ) : $request->get_body();
    }

    private function prune_replay_markers(): void {
        global $wpdb;
        $names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT 512", $wpdb->esc_like( OPTION_REPLAY_PREFIX ) . '%' ) );
        foreach ( $names as $name ) {
            $record = get_option( $name, array() );
            if ( is_array( $record ) && ! in_array( $record['state'] ?? '', array( 'package_binding', 'installed_trust' ), true ) && (int) ( $record['at'] ?? PHP_INT_MAX ) < time() - 30 * DAY_IN_SECONDS ) { delete_option( $name ); }
        }
    }

    private function native_query( mixed $query ): array|\WP_Error {
        if ( ! is_array( $query ) ) { return self::error( 'authority_query_invalid', 400 ); }
        foreach ( $query as $key => $value ) {
            if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_-]*(?:\[[A-Za-z0-9_-]*\])*$/D', $key ) || ! is_string( $value ) ) { return self::error( 'authority_query_invalid', 400 ); }
            $root = explode( '[', $key, 2 )[0];
            if ( in_array( $root, array( 'rest_route', '_method', '_embed', '_envelope', 'callback', '_jsonp', '__proto__', 'constructor', 'prototype' ), true ) ) { return self::error( 'authority_override_forbidden', 403 ); }
        }
        // Match PHP's native HTTP query parsing, including Ability input[id].
        parse_str( http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ), $parsed );
        return $parsed;
    }

    /** REST JSON/query parameters otherwise outrank route captures such as id/name. */
    private function bind_native_captures( mixed $path, array $query, array $body ): array|\WP_Error {
        if ( ! is_string( $path ) ) { return self::error( 'authority_route_invalid', 400 ); }
        foreach ( rest_get_server()->get_routes() as $pattern => $handlers ) {
            if ( ! preg_match( '@^' . $pattern . '$@i', $path, $matches ) ) { continue; }
            foreach ( $matches as $name => $capture ) {
                if ( is_int( $name ) ) { continue; }
                foreach ( array( $query, $body ) as $params ) {
                    if ( array_key_exists( $name, $params ) && ( ! is_scalar( $params[ $name ] ) || (string) $params[ $name ] !== $capture ) ) { return self::error( 'authority_target_override', 403 ); }
                }
                unset( $query[ $name ], $body[ $name ] );
            }
        }
        return array( 'query' => $query, 'body' => $body );
    }

    /** Deterministic local contract admission. Caller metadata never supplies a permission. */
    public function admit( mixed $route, mixed $method, mixed $query, mixed $body, array $state, mixed $content_effect = null ): array|\WP_Error {
        if ( ! is_string( $route ) || ! preg_match( '#^/(?:[A-Za-z0-9_.-]+/?)*$#D', $route ) || str_contains( $route, '..' ) || ! in_array( $method, array( 'GET', 'OPTIONS', 'POST', 'PUT', 'PATCH', 'DELETE' ), true ) || ! is_array( $query ) || ! is_array( $body ) ) {
            return self::error( 'authority_route_invalid', 400 );
        }
        foreach ( array( 'rest_route', '_method', '_envelope', '_embed', 'callback', '_jsonp' ) as $key ) {
            if ( isset( $query[ $key ] ) || isset( $body[ $key ] ) ) { return self::error( 'authority_override_forbidden', 403 ); }
        }
        if ( null !== $content_effect && ! preg_match( '#^/wp-abilities/v1/abilities/[^/]+/[^/]+/run$#D', $route ) ) { return self::error( 'authority_native_content_frame_invalid', 403 ); }
        $read = in_array( $method, array( 'GET', 'OPTIONS' ), true );
        $transports = require __DIR__ . '/authority-transports.php';
        if ( '/miraqlum/v1/site-info' === $route && 'GET' === $method ) { return array( 'family' => 'bootstrap' ); }
        $connection = get_option( OPTION_CONNECTION, array() );
        if ( empty( $connection['site_id'] ) || 'connected' !== ( $connection['status'] ?? '' ) ) { return self::error( 'authority_pairing_required', 403 ); }
        if ( $read && ( '/' === $route || '/wp/v2' === $route || '/wp-abilities/v1/abilities' === $route || str_starts_with( $route, '/wp-abilities/v1/abilities/' ) && ! str_ends_with( $route, '/run' ) ) ) {
            return array( 'family' => 'discovery' );
        }
        if ( empty( $state['content'] ) ) { return self::error( 'authority_local_consent_required', 403 ); }
        // Credentials, arbitrary options, batches, code and other APIs have no default route.
        $family = '';
        if ( preg_match( '#^/wp/v2/(posts|pages|blocks|media|categories|tags|menus|menu-items|menu-locations|global-styles)(?:/[0-9]+)?(?:/revisions(?:/[0-9]+)?)?$#D', $route ) ) {
            $family = 'content';
        } elseif ( '/wp/v2/settings' === $route ) {
            if ( array_diff( array_keys( $body ), array_keys( Native_Core_Contract::settings_fields() ) ) ) { return self::error( 'authority_settings_forbidden', 403 ); }
            $family = 'content';
        } elseif ( $read && ( '/wp/v2/users/me' === $route || preg_match( '#^/wp/v2/(types|taxonomies|statuses|themes|plugins)(?:/[A-Za-z0-9_./-]+)?$#D', $route ) ) ) {
            $family = 'discovery';
        } elseif ( '/miraqlum/v1/global-configuration' === $route || '/miraqlum/v1/create-test-draft' === $route || '/miraqlum/v1/audit' === $route && $read ) {
            $family = 'content';
        } elseif ( isset( $transports[ $route ] ) ) {
            $contract = $this->native_proxy_contract( $transports[ $route ], $method, $query, $body );
            if ( is_wp_error( $contract ) ) { return $contract; }
            $family = $contract['family'];
        } elseif ( preg_match( '#^/wp-abilities/v1/abilities/([A-Za-z0-9_-]+/[A-Za-z0-9_-]+)/run$#D', $route, $match ) ) {
            $contracts = require __DIR__ . '/authority-contracts.php';
            $ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $match[1] ) : null;
            $contract = $contracts[ $match[1] ] ?? Native_Core_Contract::qualify( $ability ) ?? Native_Core_Contract::qualify_read( $ability, $body['input'] ?? $query['input'] ?? null );
            if ( null !== $content_effect ) {
                if ( empty( $state['content'] ) || ! $ability ) { return self::error( 'authority_effect_not_delegated', 403 ); }
                $frame_input = rest_sanitize_value_from_schema( $body['input'] ?? $query['input'] ?? array(), $ability->get_input_schema(), 'input' );
                if ( is_wp_error( $frame_input ) ) { return $frame_input; }
                $contract = Native_Content_Frame::admit( $ability, $content_effect, $frame_input, (int) $state['actor_id'] );
                if ( is_wp_error( $contract ) ) { return $contract; }
            }
            if ( ! is_array( $contract ) || ! function_exists( 'wp_get_ability' ) || ! wp_get_ability( $match[1] ) ) { return self::error( 'authority_native_contract_not_qualified', 403 ); }
            if ( $read && empty( $contract['read_only'] ) ) { return self::error( 'authority_method_effect_mismatch', 403 ); }
            $family = $contract['family'];
            if ( isset( $contract['core_primitive'] ) ) {
                if ( 'POST' !== $method || ! Native_Core_Contract::target_allowed( $body['input'] ?? null, (int) $state['actor_id'] ) ) { return self::error( 'authority_core_post_not_delegated', 403 ); }
                $core_post_target = $body['input']['ID'];
                $core_input = $body['input'];
                $core_ability = $match[1];
            }
        }
        if ( '' === $family ) { $family = $this->core_controller_family( $route, $method ); }
        if ( ! in_array( $family, array( 'content', 'discovery' ), true ) || 'content' === $family && empty( $state['content'] ) ) { return self::error( 'authority_effect_not_delegated', 403 ); }
        if ( ! $this->safe_native_body( $route, $method, $body ) || ! $this->safe_input( $query, 0, null, true ) ) { return self::error( 'authority_active_input_forbidden', 403 ); }
        return array( 'family' => $family, 'mutation' => isset( $contract ) ? ! $contract['read_only'] : ! $read, 'core_post_target' => $core_post_target ?? null, 'core_input' => $core_input ?? null, 'core_ability' => $core_ability ?? null, 'native_content_frame' => $contract['native_content_frame'] ?? null );
    }

    /** New registered resources using the reviewed Core controller family need no per-field adapter. */
    private function core_controller_family( string $path, string $method ): string {
        $read = in_array( $method, array( 'GET', 'OPTIONS' ), true );
        $content_classes = array( 'WP_REST_Posts_Controller', 'WP_REST_Attachments_Controller', 'WP_REST_Blocks_Controller', 'WP_REST_Terms_Controller', 'WP_REST_Templates_Controller', 'WP_REST_Global_Styles_Controller', 'WP_REST_Menu_Items_Controller', 'WP_REST_Menus_Controller', 'WP_REST_Menu_Locations_Controller' );
        $callbacks = $read ? array( 'get_items', 'get_item', 'get_item_schema', 'get_public_item_schema' ) : array( 'create_item', 'update_item', 'delete_item' );
        foreach ( rest_get_server()->get_routes() as $pattern => $handlers ) {
            if ( ! preg_match( '@^' . $pattern . '$@i', $path ) ) { continue; }
            foreach ( $handlers as $handler ) {
                $callback = $handler['callback'] ?? null;
                if ( ! is_array( $callback ) || ! is_object( $callback[0] ?? null ) || ! is_string( $callback[1] ?? null ) ) { continue; }
                $class = get_class( $callback[0] );
                if ( $read && 'WP_REST_Server' === $class && 'get_namespace_index' === $callback[1] ) { return 'discovery'; }
                if ( $read && 'WP_REST_Search_Controller' === $class && 'get_items' === $callback[1] ) { return 'content'; }
                if ( $read && 'WP_REST_Site_Health_Controller' === $class && str_starts_with( $callback[1], 'test_' ) && ( 'OPTIONS' === $method || ! empty( $handler['methods'][ $method ] ) ) ) { return 'discovery'; }
                $core_content = false;
                foreach ( $content_classes as $controller ) { if ( is_a( $callback[0], $controller ) ) { $core_content = true; break; } }
                if ( $read && ( is_a( $callback[0], 'WP_REST_Revisions_Controller' ) || is_a( $callback[0], 'WP_REST_Autosaves_Controller' ) ) ) { $core_content = true; }
                if ( $core_content && $this->registered_content_path( $path ) && in_array( $callback[1], $callbacks, true ) && ( 'OPTIONS' === $method || ! empty( $handler['methods'][ $method ] ) ) ) { return 'content'; }
            }
        }
        return '';
    }

    private function registered_content_path( string $path ): bool {
        foreach ( get_post_types( array( 'show_in_rest' => true ), 'objects' ) as $type ) {
            if ( ! $type->public && ! in_array( $type->name, array( 'attachment', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_global_styles' ), true ) ) { continue; }
            $base = '/' . ( $type->rest_namespace ?: 'wp/v2' ) . '/' . ( $type->rest_base ?: $type->name );
            if ( $path === $base || str_starts_with( $path, $base . '/' ) ) { return true; }
        }
        foreach ( get_taxonomies( array( 'show_in_rest' => true ), 'objects' ) as $taxonomy ) {
            if ( ! $taxonomy->public && ! in_array( $taxonomy->name, array( 'category', 'post_tag', 'nav_menu' ), true ) ) { continue; }
            $base = '/' . ( $taxonomy->rest_namespace ?: 'wp/v2' ) . '/' . ( $taxonomy->rest_base ?: $taxonomy->name );
            if ( $path === $base || str_starts_with( $path, $base . '/' ) ) { return true; }
        }
        return false;
    }


    /** Fixed native read preconditions, never a provider PHP executor or URL from the caller. */


    public function guard_upgrader( mixed $result, array $extra ): mixed {
        $this->deny_software_effect();
        return $result;
    }

    public function guard_upgrader_source( mixed $source, string $remote_source, mixed $upgrader, array $extra ): mixed {
        $this->deny_software_effect();
        return $source;
    }

    public function deny_software_effect( mixed ...$args ): void {
        if ( $this->executing ) { throw $this->violation( 'authority_software_effect_not_delegated' ); }
    }

    /** Block native software changes before callbacks; pure requirements reads remain available. */
    public function guard_software_requirements( mixed $requirements, string $software ): mixed {
        if ( ! $this->executing ) { return $requirements; }
        foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 32 ) as $frame ) {
            $function = $frame['function'] ?? '';
            $source = array( 'activate_plugin' => ABSPATH . 'wp-admin/includes/plugin.php', 'switch_theme' => ABSPATH . WPINC . '/theme.php' );
            if ( empty( $frame['class'] ) && isset( $source[ $function ] ) && realpath( ( new \ReflectionFunction( $function ) )->getFileName() ) === realpath( $source[ $function ] ) ) { $this->deny_software_effect(); }
        }
        return $requirements;
    }

    private function active_content_mutation(): bool {
        if ( ! $this->executing || empty( $this->admitted['mutation'] ) || 'content' !== ( $this->admitted['family'] ?? '' ) ) { return false; }
        $state = self::state();
        return ! empty( $state['active'] ) && ! empty( $state['content'] ) && ( $state['generation'] ?? '' ) === ( $this->admitted['generation'] ?? '' );
    }

    /** No option/value is accepted from the caller: only effects inside the closed native lifecycle. */
    private function native_lifecycle_option( string $option, mixed $value ): bool {
        global $wpdb;
        if ( ! $this->active_content_mutation() ) { return false; }
        // Access, identity, delegated policy and unrelated software selection remain outside the delegated lifecycle.
        if ( str_ends_with( $option, '_user_roles' ) || $option === $wpdb->get_blog_prefix() . 'user_roles' || str_starts_with( $option, OPTION_CONNECTION ) || in_array( $option, array( 'siteurl', 'home', 'admin_email', 'new_admin_email', 'users_can_register', 'default_role', 'site_admins', 'registration', 'registrationnotification', 'illegal_names', 'banned_email_domains', 'upload_path', 'upload_url_path', 'active_plugins', 'recently_activated', 'uninstall_plugins', 'auto_updater.lock', 'template', 'stylesheet', 'current_theme', 'theme_switched', 'theme_switch_menu_locations', 'auto_update_plugins', 'auto_update_themes', 'auto_update_core_dev', 'auto_update_core_minor', 'auto_update_core_major' ), true ) ) { return false; }
        foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 48 ) as $frame ) {
            $function = $frame['function'] ?? '';
            // Core content lifecycle owns its native callbacks and derived data.
            // A discovered provider or a manually fired hook is not this origin.
            if ( empty( $frame['class'] ) && in_array( $function, array( 'wp_insert_post', 'wp_trash_post', 'wp_untrash_post' ), true ) && wp_normalize_path( ( new \ReflectionFunction( $function ) )->getFileName() ) === wp_normalize_path( ABSPATH . WPINC . '/post.php' ) ) { return true; }
        }
        return self::native_css_purge_option( $option, $value );
    }

    /** Match the native CSS generation change or an emptied generated-file summary after an Elementor edit. */
    private static function native_css_purge_option( string $option, mixed $value ): bool {
        if ( ! doing_action( 'elementor/core/files/clear_cache' ) || ! doing_action( 'litespeed_purge_all' ) ) { return false; }
        $stamp = is_int( $value ) && defined( 'LiteSpeed\Optimize::ITEM_TIMESTAMP_PURGE_CSS' ) && $option === \LiteSpeed\Optimize::name( \LiteSpeed\Optimize::ITEM_TIMESTAMP_PURGE_CSS );
        $summary = '[]' === $value && class_exists( 'LiteSpeed\CSS', false ) && $option === \LiteSpeed\CSS::name( '_summary' );
        if ( ! $stamp && ! $summary ) { return false; }

        $root = realpath( WP_PLUGIN_DIR . '/litespeed-cache/src/root.cls.php' );
        $purge = realpath( WP_PLUGIN_DIR . '/litespeed-cache/src/purge.cls.php' );
        if ( ! $root || ! $purge ) { return false; }
        // Frame files are call sites. Bind the actual WP writer and the contiguous native calls that supplied its value.
        $chain = array( array( '', 'update_option', $root ), array( 'LiteSpeed\Root', 'update_option', $stamp ? $purge : $root ) );
        if ( $summary ) {
            $chain[] = array( 'LiteSpeed\Root', 'save_summary', $root );
            $chain[] = array( 'LiteSpeed\Root', 'rm_cache_folder', $purge );
        }
        $trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 48 );
        $writer = null;
        $listener = false;
        $manager = false;
        foreach ( $trace as $i => $frame ) {
            $class = $frame['class'] ?? '';
            $function = $frame['function'] ?? '';
            if ( null === $writer && '' === $class && in_array( $function, array( 'add_option', 'update_option' ), true ) ) {
                if ( 'add_option' === $function ) {
                    if ( 'update_option' !== ( $trace[ $i + 1 ]['function'] ?? '' ) || ! empty( $trace[ $i + 1 ]['class'] ) || realpath( ABSPATH . WPINC . '/option.php' ) !== ( $frame['file'] ?? '' ) ) { return false; }
                    continue;
                }
                foreach ( $chain as $offset => $expected ) {
                    $actual = $trace[ $i + $offset ] ?? array();
                    if ( $expected !== array( $actual['class'] ?? '', $actual['function'] ?? '', $actual['file'] ?? '' ) ) { return false; }
                }
                $origin = $trace[ $i + count( $chain ) ] ?? array();
                if ( 'LiteSpeed\Purge' !== ( $origin['class'] ?? '' ) || '_purge_all_cssjs' !== ( $origin['function'] ?? '' ) ) { return false; }
                $writer = $i + 1;
            }
            if ( 'LiteSpeed\Thirdparty\Elementor' === $class && 'regenerate_litespeed_cache' === $function ) {
                $listener = realpath( WP_PLUGIN_DIR . '/litespeed-cache/thirdparty/elementor.cls.php' ) === ( $trace[ $i - 1 ]['file'] ?? '' );
            }
            if ( 'Elementor\Core\Files\Manager' === $class && 'clear_cache' === $function ) {
                $manager = realpath( WP_PLUGIN_DIR . '/elementor/core/files/manager.php' ) === ( $trace[ $i - 1 ]['file'] ?? '' );
            }
        }
        if ( null === $writer || ! $listener || ! $manager ) { return false; }
        // Read arguments only up to the verified LiteSpeed writer. Core filters can transform its proposed value.
        $args = debug_backtrace( 0, $writer + 1 )[ $writer ]['args'];
        return $stamp ? \LiteSpeed\Optimize::ITEM_TIMESTAMP_PURGE_CSS === $args[0] && $value === $args[1] : '_summary' === $args[0] && array() === $args[1];
    }

    /** Admission only: the installed provider still executes its own REST callback. */
    private function native_proxy_contract( array $binding, string $method, array $query, array $body ): array|\WP_Error {
        if ( 'native_read' === ( $binding['kind'] ?? '' ) ) {
            return 'GET' === $method && ! $query && ! $body ? array( 'family' => $binding['family'], 'read_only' => true ) : self::error( 'authority_method_effect_mismatch', 403 );
        }
        if ( 'OPTIONS' === $method ) { return array( 'family' => 'discovery', 'read_only' => true ); }
        if ( ! function_exists( 'wp_get_ability' ) ) { return self::error( 'authority_native_contract_not_qualified', 403 ); }
        $contracts = require __DIR__ . '/authority-contracts.php';
        $selector = $binding['operation_selector'];
        $argument = $binding['argument_key'];
        $resource = $binding['resource_selector'];
        if ( 'POST' === $method && ! array_diff( array_keys( $body ), array( $selector, $argument ) ) && is_string( $body[ $selector ] ?? null ) && is_array( $body[ $argument ] ?? null ) ) {
            $name = $binding['ability_prefix'] . $body[ $selector ];
            $contract = $contracts[ $name ] ?? null;
            $ability = wp_get_ability( $name );
            if ( ! $ability || ! $contract ) { return self::error( 'authority_native_contract_not_qualified', 403 ); }
            $valid = rest_validate_value_from_schema( $body[ $argument ], $ability->get_input_schema(), $argument );
            return is_wp_error( $valid ) ? $valid : $contract;
        }
        if ( 'GET' === $method && isset( $query[ $resource ] ) && ! array_diff( array_keys( $query ), array( $resource ) ) && ! $body ) {
            foreach ( $contracts as $name => $contract ) {
                if ( ! $contract['read_only'] || ! str_starts_with( $name, $binding['ability_prefix'] ) ) { continue; }
                $ability = wp_get_ability( $name );
                if ( ! $ability ) { continue; }
                $meta = $ability->get_meta();
                foreach ( $binding['resource_meta_path'] as $key ) { $meta = is_array( $meta ) ? ( $meta[ $key ] ?? null ) : null; }
                if ( $meta === $query[ $resource ] ) { return $contract; }
            }
        }
        return self::error( 'authority_native_contract_not_qualified', 403 );
    }

    /** Only an existing Core post's content can claim its own stored presentation. */
    private function safe_native_body( string $route, string $method, array $body ): bool {
        if ( $this->safe_input( $body, 0, null, true ) ) { return true; }
        if ( ! in_array( $method, array( 'POST', 'PUT', 'PATCH' ), true ) || ! is_string( $body['content'] ?? null )
            || ! preg_match( '#^/wp/v2/(posts|pages|blocks)/([1-9][0-9]*)$#D', $route, $match ) ) { return false; }
        $post = get_post( (int) $match[2] );
        $types = array( 'posts' => 'post', 'pages' => 'page', 'blocks' => 'wp_block' );
        if ( ! $post || $post->post_type !== $types[ $match[1] ] ) { return false; }
        $content = $body['content'];
        unset( $body['content'] );
        return $this->safe_input( $body, 0, null, true )
            && $this->safe_input( $content, 1, $post->post_content, true, true );
    }

    /** Match a reordered native list only by unambiguous sibling identity, never across parents. */
    private static function aligned_baseline( array $value, mixed $baseline ): array {
        if ( ! is_array( $baseline ) ) { return array(); }
        foreach ( array( 'id', 'elType', 'widgetType' ) as $field ) {
            if ( ( $value[ $field ] ?? null ) !== ( $baseline[ $field ] ?? null ) ) { return array(); }
        }
        if ( ! isset( $value[0] ) || ! isset( $baseline[0] ) ) { return $baseline; }
        $positions = array();
        foreach ( array( $baseline, $value ) as $side => $nodes ) {
            foreach ( $nodes as $index => $node ) {
                if ( ! is_int( $index ) || ! is_array( $node ) || ! is_string( $node['id'] ?? null ) || '' === $node['id'] ) { continue; }
                $positions[ $node['id'] ][ $side ][] = $index;
            }
        }
        $aligned = $baseline;
        foreach ( $positions as $pair ) {
            foreach ( $pair[1] ?? array() as $index ) {
                unset( $aligned[ $index ] );
                if ( 1 === count( $pair[0] ?? array() ) && 1 === count( $pair[1] ) ) { $aligned[ $index ] = $baseline[ $pair[0][0] ]; }
            }
        }
        return $aligned;
    }

    private function safe_input( mixed $value, int $depth = 0, mixed $baseline = null, bool $defer_preservation = false, bool $post_content = false ): bool {
        if ( $depth > 64 ) { return false; }
        if ( is_array( $value ) ) {
            $baseline = self::aligned_baseline( $value, $baseline );
            foreach ( $value as $key => $item ) {
                // User/role/policy authority is denied by route and effect guards,
                // not by banning ordinary business-data field names like "policy".
                $prior = is_array( $baseline ) ? ( $baseline[ $key ] ?? null ) : null;
                // Preserve the established active-code boundary. A CSS-labelled
                // native schema field is not, by its name alone, a code executor:
                // providers may convert CSS input into validated typed properties.
                $code_field = is_string( $key ) && in_array( strtolower( $key ), array( 'custom_js', 'custom_javascript', 'custom_code' ), true );
                if ( is_string( $key ) && in_array( strtolower( $key ), array( '_wp_attached_file', '__proto__', 'constructor', 'prototype' ), true ) ) { return false; }
                if ( $code_field && $item !== $prior && '' !== $item && null !== $item ) { return false; }
                if ( is_string( $key ) && is_string( $item ) && in_array( strtolower( $key ), array( 'url', 'href', 'src', 'action', 'formaction', 'poster', 'xlink:href', 'link' ), true ) && wp_kses_bad_protocol( $item, self::content_protocols() ) !== $item ) { return false; }
                if ( 'xml_structure' === $key ) {
                    if ( ! is_string( $item ) || ! $this->safe_structure( $item ) ) { return false; }
                } elseif ( ! $this->safe_input( $item, $depth + 1, $prior, $defer_preservation, $post_content ) ) { return false; }
            }
        } elseif ( is_string( $value ) ) {
            // Native metadata may encode structured data whose leaf values contain HTML.
            // Validate the decoded values, not JSON escaping as if it were rendered markup.
            if ( strlen( $value ) > 1 && in_array( $value[0], array( '{', '[' ), true ) ) {
                $decoded = json_decode( $value, true );
                if ( is_array( $decoded ) ) { return $this->safe_input( $decoded, $depth + 1, is_string( $baseline ) ? json_decode( $baseline, true ) : $baseline, $defer_preservation, $post_content ); }
            }
            if ( str_contains( $value, '<' ) ) {
                $controls = new \WP_HTML_Tag_Processor( $value );
                while ( $controls->next_tag( 'INPUT' ) ) {
                    if ( ! in_array( strtolower( (string) $controls->get_attribute( 'type' ) ), array( 'radio', 'checkbox' ), true ) ) { return false; }
                }
                $tags = self::content_tags( wp_kses_allowed_html( 'post' ) );
                $analyzed = $this->preservation_markup( $value, is_string( $baseline ) ? $baseline : '', $defer_preservation );
                if ( false === $analyzed ) { return false; }
                $filtered = wp_kses( $analyzed, $tags, self::content_protocols() );
                if ( $filtered !== $analyzed ) {
                    // Core may normalize allowed HTML spelling without removing an effect.
                    if ( ! self::same_markup_effect( $analyzed, $filtered, $post_content && is_string( $baseline ) ? $baseline : null ) ) { return false; }
                }
            }
        }
        return true;
    }

    /** Compare native parsed effects, not attribute ordering or void-tag spelling. */
    private static function same_markup_effect( string $before, string $after, ?string $stored_content = null ): bool {
        if ( $before === $after ) { return true; }
        if ( ! method_exists( '\WP_HTML_Processor', 'normalize' ) ) { return false; }
        $effects = array();
        foreach ( array( $before, $after ) as $html ) {
            $normalized = \WP_HTML_Processor::normalize( $html );
            if ( null === $normalized ) { return false; }
            $parser = \WP_HTML_Processor::create_fragment( $normalized );
            if ( null === $parser ) { return false; }
            $tokens = array();
            while ( $parser->next_token() ) {
                $type = $parser->get_token_type();
                if ( '#tag' !== $type ) { $tokens[] = array( $type, $parser->get_modifiable_text() ); continue; }
                $attributes = self::sorted_attributes( $parser );
                $tokens[] = array( $type, $parser->get_namespace(), $parser->get_tag(), $parser->is_tag_closer(), $attributes );
            }
            if ( null !== $parser->get_last_error() ) { return false; }
            $effects[] = $tokens;
        }
        if ( $effects[0] === $effects[1] ) { return true; }
        if ( ! $stored_content || count( $effects[0] ) !== count( $effects[1] ) ) { return false; }

        // KSES can strip native responsive image markup or link formatting.
        // Match the complete parsed opening tag against the same field, once per occurrence.
        $remaining = array();
        $stored = new \WP_HTML_Tag_Processor( $stored_content );
        while ( $stored->next_tag() ) {
            $tag = $stored->get_tag();
            if ( ! in_array( $tag, array( 'IMG', 'A' ), true ) ) { continue; }
            $attrs = self::sorted_attributes( $stored );
            $key = serialize( array( $tag, $attrs ) );
            $remaining[ $key ] = ( $remaining[ $key ] ?? 0 ) + 1;
        }
        foreach ( $effects[0] as $i => $token ) {
            $clean = $effects[1][ $i ];
            if ( $token === $clean ) { continue; }
            if ( '#tag' !== $token[0] || 'html' !== $token[1] || $token[3]
                || array_slice( $token, 0, 4 ) !== array_slice( $clean, 0, 4 ) ) { return false; }
            $key = serialize( array( $token[2], $token[4] ) );
            if ( empty( $remaining[ $key ] ) || ! self::only_presentation_removed( $token[2], $token[4], $clean[4] ) ) { return false; }
            --$remaining[ $key ];
        }
        return true;
    }

    /** Keep exact stored tags in a mixed native render while filtering new effects normally. */
    private static function preserve_rendered_content( string $raw, string $filtered, string $baseline ): string {
        if ( self::same_markup_effect( $raw, $filtered, $baseline ) ) { return $raw; }
        if ( '' === $baseline ) { return $filtered; }
        $remaining = array_count_values( wp_html_split( $baseline ) );
        $parts = wp_html_split( $raw );
        foreach ( $parts as $index => $part ) {
            if ( ! str_starts_with( $part, '<' ) ) { continue; }
            if ( ! empty( $remaining[ $part ] ) ) {
                --$remaining[ $part ];
            } else {
                $parts[ $index ] = wp_kses_post( $part );
            }
        }
        // Recheck the whole document in context. Never override an unrelated save filter.
        $candidate = implode( '', $parts );
        return $candidate !== $raw && wp_kses_post( $candidate ) === $filtered
            && self::same_markup_effect( $candidate, $filtered, $baseline ) ? $candidate : $filtered;
    }

    private static function sorted_attributes( \WP_HTML_Tag_Processor $parser ): array {
        $attributes = array();
        foreach ( $parser->get_attribute_names_with_prefix( '' ) ?? array() as $name ) { $attributes[ $name ] = $parser->get_attribute( $name ); }
        ksort( $attributes );
        return $attributes;
    }

    private static function only_presentation_removed( string $tag, array $before, array $after ): bool {
        if ( 'IMG' === $tag ) {
            // Validate the entire lost responsive image effect on an exact stored tag.
            // No new URL, attribute or occurrence is admitted by this comparison.
            foreach ( array_diff_key( $before, $after ) as $name => $literal ) {
                if ( ! is_string( $literal ) ) { return false; }
                if ( 'srcset' === $name ) {
                    foreach ( explode( ',', $literal ) as $candidate ) {
                        if ( ! preg_match( '~\A(https?://[^\s,<>"]+|/(?!/)[^\s,<>"]+)(?:\s+(?:[1-9][0-9]*w|[0-9]+(?:\.[0-9]+)?x))?\z~i', trim( $candidate ), $match )
                            || wp_kses_bad_protocol( $match[1], array( 'http', 'https' ) ) !== $match[1] ) { return false; }
                    }
                } elseif ( 'sizes' === $name ) {
                    if ( ! preg_match( '/\A[a-zA-Z0-9.,:() %+\t\r\n-]+\z/', $literal ) || preg_match( '/(?:url|expression)\s*\(/i', $literal ) ) { return false; }
                } elseif ( 'decoding' !== $name || ! in_array( $literal, array( 'async', 'sync', 'auto' ), true ) ) { return false; }
                unset( $before[ $name ] );
            }
            return $before === $after;
        }
        if ( 'A' !== $tag || ! is_string( $before['style'] ?? null ) ) { return false; }
        $style = $before['style'];
        $filtered = $after['style'] ?? '';
        unset( $before['style'], $after['style'] );
        if ( $before !== $after || ! is_string( $filtered ) ) { return false; }
        // Only simple literal declarations. Never accept a removed URL, function or code.
        if ( ! preg_match( '/\A[a-zA-Z0-9#.:;% ,_!+\t\r\n-]+\z/', $style ) ) { return false; }
        $kept = array();
        $removed = false;
        foreach ( explode( ';', $style ) as $rule ) {
            $rule = trim( $rule );
            if ( preg_match( '/^text-underline-offset\s*:\s*[-+]?(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)(?:px|em|rem|%)$/iD', $rule ) ) {
                $removed = true;
            } elseif ( '' !== $rule ) { $kept[] = $rule; }
        }
        return $removed && implode( ';', $kept ) === $filtered;
    }

    /** Non-rendered native composition XML is not HTML. Validate without rewriting it. */
    private function safe_structure( string $xml ): bool {
        if ( ! class_exists( '\DOMDocument' ) || strlen( $xml ) > 2097152 ) { return false; }
        $document = new \DOMDocument();
        $document->resolveExternals = false;
        $document->substituteEntities = false;
        $previous = libxml_use_internal_errors( true );
        try {
            if ( ! $document->loadXML( '<miraqlum-root>' . $xml . '</miraqlum-root>', LIBXML_NONET ) || $document->doctype ) { return false; }
            foreach ( $document->getElementsByTagName( '*' ) as $node ) {
                if ( in_array( strtolower( $node->nodeName ), array( 'script', 'iframe', 'object', 'embed', 'svg', 'php' ), true ) ) { return false; }
                foreach ( $node->attributes as $attribute ) {
                    if ( preg_match( '/^on[a-z]+$/iD', $attribute->nodeName ) ) { return false; }
                    if ( ! $this->safe_input( array( $attribute->nodeName => $attribute->nodeValue ) ) ) { return false; }
                }
                foreach ( $node->childNodes as $child ) {
                    if ( in_array( $child->nodeType, array( XML_TEXT_NODE, XML_CDATA_SECTION_NODE ), true ) && ! $this->safe_input( $child->nodeValue ) ) { return false; }
                }
            }
            return true;
        } finally { libxml_clear_errors(); libxml_use_internal_errors( $previous ); }
    }

    public function filter_caps( array $caps, array $required, array $args, \WP_User $user ): array {
        if ( ! $this->executing ) { return $caps; }
        if ( get_current_user_id() !== (int) $this->admitted['actor_id'] && $user->ID === get_current_user_id() ) { return array_fill_keys( array_keys( $caps ), false ); }
        foreach ( array( 'unfiltered_html', 'unfiltered_upload', 'edit_users', 'create_users', 'delete_users', 'promote_users', 'remove_users', 'manage_network', 'manage_network_users', 'manage_network_options', 'manage_network_plugins', 'manage_network_themes', 'edit_plugins', 'edit_themes', 'edit_files', 'update_core', 'install_plugins', 'install_themes' ) as $cap ) { $caps[ $cap ] = false; }
        // Native inventory permission callbacks also require activate/update caps.
        // Their admitted route is read-only; effect guards still prohibit changes.
        if ( 'discovery' !== ( $this->admitted['family'] ?? '' ) ) {
            foreach ( array( 'activate_plugins', 'install_plugins', 'update_plugins', 'delete_plugins', 'install_themes', 'update_themes', 'delete_themes', 'switch_themes' ) as $cap ) { $caps[ $cap ] = false; }
        }
        return $caps;
    }

    public function filter_meta_caps( array $caps, string $cap, int $user_id, array $args ): array {
        if ( $this->executing && get_current_user_id() !== (int) $this->admitted['actor_id'] && $user_id === get_current_user_id() ) { return array( 'do_not_allow' ); }
        if ( $this->executing && in_array( $cap, array( 'unfiltered_html', 'unfiltered_upload', 'edit_users', 'create_users', 'delete_users', 'promote_users', 'remove_users', 'manage_network', 'manage_network_users', 'manage_network_options', 'manage_network_plugins', 'manage_network_themes', 'edit_plugins', 'edit_themes', 'edit_files', 'update_core', 'install_plugins', 'install_themes' ), true ) ) { return array( 'do_not_allow' ); }
        return $caps;
    }

    private static function content_tags( array $tags ): array {
        // A site's unrelated KSES extension is not authority to delegate active
        // content. Keep this ceiling independent of globally added tags/attrs.
        foreach ( array( 'script', 'iframe', 'object', 'embed', 'svg', 'math', 'base', 'link', 'meta' ) as $tag ) { unset( $tags[ $tag ] ); }
        foreach ( $tags as $tag => $attributes ) {
            if ( ! is_array( $attributes ) ) { continue; }
            // Native accessibility values are presentation metadata, never execution authority.
            foreach ( array( 'aria-valuemin', 'aria-valuemax', 'aria-valuenow', 'aria-valuetext' ) as $attribute ) { $tags[ $tag ][ $attribute ] = true; }
            foreach ( array_keys( $attributes ) as $attribute ) {
                if ( str_starts_with( strtolower( (string) $attribute ), 'on' ) || 'srcdoc' === strtolower( (string) $attribute ) ) { unset( $tags[ $tag ][ $attribute ] ); }
            }
        }
        // Native safe inline style attributes remain governed by Core safecss.
        // STYLE/SCRIPT elements are never a new remote insertion capability.
        unset( $tags['style'] );
        // Non-submitting native controls support CSS-only presentation, not form actions.
        $tags['input'] = array_fill_keys( array( 'type', 'class', 'id', 'name', 'value', 'checked', 'disabled', 'style', 'role', 'tabindex', 'aria-label', 'aria-labelledby', 'aria-describedby' ), true );
        return $tags;
    }
    private static function content_protocols(): array { return array( 'http', 'https', 'ftp', 'ftps', 'mailto', 'news', 'irc', 'ircs', 'gopher', 'nntp', 'feed', 'telnet', 'mms', 'rtsp', 'sms', 'svn', 'tel', 'fax', 'xmpp', 'webcal', 'urn' ); }
    /** Field-local analysis only: never registered on global KSES hooks. */
    private function preservation_markup( string $html, string $baseline, bool $defer = false, ?array &$fragments = null ): string|false {
        $fragments = array();
        $remaining = array_count_values( $this->style_fragments( $baseline ) );
        $marked = '';
        $tags = array();
        $this->style_fragments( $html, $marked, $tags );
        $html = $marked;
        foreach ( $tags as $tag => $fragment ) {
            if ( ! $defer && empty( $remaining[ $fragment ] ) ) { return false; }
            if ( ! $defer ) { --$remaining[ $fragment ]; }
            $marker = '<!--mqsa-preserved-' . wp_generate_uuid4() . '-->';
            $at = strpos( $html, $tag );
            if ( false === $at ) { return false; }
            $html = substr_replace( $html, $marker, $at, strlen( $tag ) );
            $fragments[ $marker ] = $fragment;
        }
        $masked = Portal_Integrity::placeholders( $html );
        if ( ! $defer ) {
            try { Portal_Integrity::restore( $masked, $baseline ); }
            catch ( \Throwable $error ) { return false; }
        }
        return $masked;
    }
    /** Complete STYLE elements, with parser-confirmed raw-text contents. */
    private function style_fragments( string $html, ?string &$marked = null, ?array &$tags = null ): array {
        $parser = new \WP_HTML_Tag_Processor( $html );
        $texts = array();
        while ( $parser->next_tag( 'STYLE' ) ) {
            if ( ! method_exists( $parser, 'set_modifiable_text' ) ) { throw $this->violation( 'authority_preservation_unavailable' ); }
            $nonce = 'mqsa-style-token-' . wp_generate_uuid4();
            $texts[ $nonce ] = $parser->get_modifiable_text();
            if ( ! $parser->set_modifiable_text( $nonce ) ) { throw $this->violation( 'authority_preservation_unavailable' ); }
        }
        $result = array();
        $marked = $parser->get_updated_html();
        $tags = array();
        foreach ( $texts as $nonce => $text ) {
            if ( ! preg_match( '~<style\b[^>]*>' . preg_quote( $nonce, '~' ) . '</style\s*>~i', $marked, $match ) ) { throw $this->violation( 'authority_preservation_unavailable' ); }
            $fragment = str_replace( $nonce, $text, $match[0] );
            $result[] = $fragment;
            $tags[ $match[0] ] = $fragment;
        }
        return $result;
    }

    /** Preserve only exact admitted non-HTML URL data through native deep KSES. */
    private function pin_plain_url_literals( mixed $value, int $depth = 0 ): void {
        if ( $depth > 64 ) { return; }
        if ( is_array( $value ) ) {
            foreach ( $value as $item ) { $this->pin_plain_url_literals( $item, $depth + 1 ); }
            return;
        }
        if ( is_string( $value ) && strlen( $value ) > 1 && in_array( $value[0], array( '{', '[' ), true ) ) {
            $decoded = json_decode( $value, true );
            if ( is_array( $decoded ) ) { $this->pin_plain_url_literals( $decoded, $depth + 1 ); return; }
        }
        if ( ! is_string( $value ) || preg_match( '/[\x00-\x20\x7f<>"\'`]/', $value ) || false === filter_var( $value, FILTER_VALIDATE_URL ) ) { return; }
        $scheme = strtolower( (string) wp_parse_url( $value, PHP_URL_SCHEME ) );
        if ( ! in_array( $scheme, self::content_protocols(), true ) || ! in_array( $scheme, wp_allowed_protocols(), true ) || esc_url_raw( $value, self::content_protocols() ) !== $value ) { return; }
        $normalized = wp_kses_normalize_entities( $value );
        if ( array_key_exists( $normalized, $this->plain_url_literals ) ) {
            // Two distinct admitted literals may share one HTML normalization.
            // Preserve neither when the original cannot be uniquely determined.
            if ( $this->plain_url_literals[ $normalized ] !== $value ) { $this->plain_url_literals[ $normalized ] = null; }
        } else { $this->plain_url_literals[ $normalized ] = $value; }
    }
    /** Observe only metadata actually read by an admitted, edit-authorized native mutation. */
    public function observe_url_metadata( mixed $value, int $object_id, string $meta_key, bool $single, string $meta_type ): mixed {
        if ( ! $this->executing || $this->observing_url_metadata || 'content' !== ( $this->admitted['family'] ?? '' ) || empty( $this->admitted['mutation'] ) || get_current_user_id() !== (int) ( $this->admitted['actor_id'] ?? 0 ) || 'post' !== $meta_type || $object_id < 1 ) { return $value; }
        $this->observing_url_metadata = true;
        try {
            if ( ! current_user_can( 'edit_post', $object_id ) ) { return $value; }
            if ( null !== $value ) { return $value; }
            else {
                $cache = wp_cache_get( $object_id, 'post_meta' );
                if ( false === $cache ) { $loaded = update_meta_cache( 'post', array( $object_id ) ); $cache = $loaded[ $object_id ] ?? array(); }
                $keys = '' === $meta_key ? array_keys( (array) $cache ) : array( $meta_key );
                foreach ( $keys as $observed_key ) {
                    $stored_values = $cache[ $observed_key ] ?? array();
                    // Multi-valued metadata is ambiguous. A missing value is a
                    // known absence, sufficient for an admitted plain URL leaf.
                    if ( count( $stored_values ) > 1 ) { continue; }
                    $stored = $stored_values[0] ?? null;
                    if ( is_string( $stored ) && is_serialized( $stored ) ) { $stored = @unserialize( trim( $stored ), array( 'allowed_classes' => false, 'max_depth' => 64 ) ); }
                    $this->metadata_preservation_baselines[ $object_id ][ $observed_key ] ??= $stored;
                    $subtype = get_post_type( $object_id );
                    $typed_hook = 'sanitize_post_meta_' . $observed_key . '_for_' . $subtype;
                    // Keep WordPress's existing generic/subtype selection unchanged.
                    $hook = has_filter( $typed_hook ) ? $typed_hook : 'sanitize_post_meta_' . $observed_key;
                    if ( ! in_array( $hook, $this->metadata_preservation_hooks, true ) ) {
                        add_filter( $hook, array( $this, 'preserve_observed_metadata' ), PHP_INT_MAX, 4 );
                        $this->metadata_preservation_hooks[] = $hook;
                    }
                }
            }
            // Prior metadata is restored only from its exact object/key/leaf.
            // Never mix its URLs into the separate admitted-input literal map.
        } finally { $this->observing_url_metadata = false; }
        // Never short-circuit or replace the native metadata read.
        return $value;
    }
    /** Restore only an unchanged, natively normalized leaf actually read for this target/key. */
    public function preserve_observed_metadata( mixed $value, string $key, string $type, string $subtype = '' ): mixed {
        if ( ! $this->executing || 'post' !== $type || get_current_user_id() !== (int) ( $this->admitted['actor_id'] ?? 0 ) ) { return $value; }
        $object_id = 0;
        foreach ( debug_backtrace( DEBUG_BACKTRACE_PROVIDE_OBJECT, 24 ) as $frame ) {
            $function = $frame['function'] ?? '';
            if ( ! in_array( $function, array( 'add_metadata', 'update_metadata' ), true ) || isset( $frame['class'] ) ) { continue; }
            // sanitize_meta() omits the object ID. Bind it to the actual Core metadata
            // write frame, not another same-key object or a direct sanitizer call.
            $source = ( new \ReflectionFunction( $function ) )->getFileName();
            $core = ABSPATH . WPINC . '/meta.php';
            if ( wp_normalize_path( realpath( $source ) ?: $source ) !== wp_normalize_path( realpath( $core ) ?: $core ) ) { return $value; }
            $args = $frame['args'] ?? array();
            if ( 'post' !== ( $args[0] ?? null ) || $key !== wp_unslash( $args[2] ?? '' ) ) { return $value; }
            $object_id = (int) ( $args[1] ?? 0 );
            break;
        }
        $baseline = null;
        if ( ! $this->observed_metadata_baseline( $object_id, $key, $baseline ) ) { return $value; }
        return $this->preserve_metadata_leaves( $value, $baseline );
    }
    private function observed_metadata_baseline( int $object_id, string $key, mixed &$baseline ): bool {
        $observed = array_key_exists( $key, $this->metadata_preservation_baselines[ $object_id ] ?? array() );
        if ( $observed && null !== $this->metadata_preservation_baselines[ $object_id ][ $key ] ) {
            $baseline = $this->metadata_preservation_baselines[ $object_id ][ $key ];
            return true;
        }
        // Core creates a revision of the same target during the native save.
        // Its new metadata may preserve only the already-observed parent's key.
        $revision = get_post( $object_id );
        if ( $revision && 'revision' === $revision->post_type && current_user_can( 'edit_post', (int) $revision->post_parent ) && ! metadata_exists( 'post', $object_id, $key ) && array_key_exists( $key, $this->metadata_preservation_baselines[ (int) $revision->post_parent ] ?? array() ) ) {
            $baseline = $this->metadata_preservation_baselines[ (int) $revision->post_parent ][ $key ];
            return true;
        }
        $baseline = null;
        return $observed;
    }
    private function preserve_metadata_leaves( mixed $value, mixed $baseline, int $depth = 0 ): mixed {
        if ( $depth > 64 ) { return $value; }
        if ( is_string( $value ) && isset( $this->plain_url_literals[ $value ] ) && $this->plain_url_literals[ $value ] !== null && wp_kses_post( $this->plain_url_literals[ $value ] ) === $value ) {
            // Only a unique validated plain URL actually supplied to this admitted
            // request; never markup, code, another object's prior content or a grant.
            return $this->plain_url_literals[ $value ];
        }
        if ( is_array( $value ) ) {
            $baseline = self::aligned_baseline( $value, $baseline );
            foreach ( $value as $key => $item ) {
                $prior = is_array( $baseline ) && array_key_exists( $key, $baseline ) ? $baseline[ $key ] : null;
                $value[ $key ] = $this->preserve_metadata_leaves( $item, $prior, $depth + 1 );
            }
            return $value;
        }
        if ( ! is_string( $value ) || $value === $baseline ) { return $value; }
        if ( strlen( $value ) > 1 && in_array( $value[0], array( '{', '[' ), true ) ) {
            $decoded = json_decode( $value, true ); $prior = is_string( $baseline ) ? json_decode( $baseline, true ) : $baseline;
            if ( is_array( $decoded ) ) {
                $restored = $this->preserve_metadata_leaves( $decoded, $prior, $depth + 1 );
                return $restored === $decoded ? $value : wp_json_encode( $restored );
            }
        }
        if ( ! is_string( $baseline ) ) { return $value; }
        $projection = wp_kses_post( $baseline );
        if ( $projection !== $value && ( $projection === $baseline || ! str_contains( $baseline, '<' )
            || ! self::same_markup_effect( $projection, $value ) ) ) { return $value; }
        if ( ! $this->safe_input( $baseline, 0, $baseline, false, true ) ) { return $value; }
        // This is now bound to one observed object/key/leaf, so a different
        // field's HTML-normalized URL cannot make this exact source ambiguous.
        $plain_url = false !== filter_var( $baseline, FILTER_VALIDATE_URL ) && ! preg_match( '/[\x00-\x20\x7f<>"\'`]/', $baseline ) && esc_url_raw( $baseline, self::content_protocols() ) === $baseline && wp_kses_bad_protocol( $baseline, wp_allowed_protocols() ) === $baseline;
        $existing_markup = $this->style_fragments( $baseline ) || Portal_Integrity::placeholders( $baseline ) !== $baseline;
        $existing_markup = $existing_markup || ( str_contains( $baseline, '<' ) && self::same_markup_effect( $baseline, $projection, $baseline ) );
        return $plain_url || $existing_markup ? $baseline : $value;
    }
    public function assert_bound_actor(): void {
        if ( $this->executing && get_current_user_id() !== (int) ( $this->admitted['actor_id'] ?? 0 ) ) { throw $this->violation( 'authority_actor_switch_forbidden' ); }
    }
    public function assert_bound_blog( int $new_blog_id, int $previous_blog_id, string $context ): void {
        if ( $this->executing && $new_blog_id !== (int) $this->admitted['blog_id'] ) { throw $this->violation( 'authority_blog_switch_forbidden' ); }
    }
    public function deny_network_write( mixed $value = null, mixed ...$args ): mixed {
        if ( $this->executing ) { throw $this->violation( 'authority_network_effect_forbidden' ); }
        return $value;
    }

    public function deny_user_write( mixed $value = null, mixed ...$args ): mixed {
        if ( $this->executing ) { throw $this->violation( 'authority_user_effect_forbidden' ); }
        return $value;
    }
    public function deny_user_meta( mixed $value, mixed ...$args ): mixed { return $this->deny_user_write( $value ); }

    /** Reuse native normalization without letting it change the approved goal. */
    public function assert_core_input( string $name, mixed $input ): void {
        $frame = $this->admitted['native_content_frame'] ?? null;
        if ( $this->executing && is_array( $frame ) && $name === $frame['ability_name'] ) {
            if ( $input !== $frame['input'] ) { throw $this->violation( 'authority_native_content_input_changed' ); }
        }
        if ( ! $this->executing || empty( $this->admitted['core_post_target'] ) || $name !== $this->admitted['core_ability'] ) { return; }
        $expected = $this->admitted['core_input'];
        if ( ! is_array( $input ) ) { throw $this->violation( 'authority_core_input_changed' ); }
        ksort( $input ); ksort( $expected );
        if ( $input !== $expected ) { throw $this->violation( 'authority_core_input_changed' ); }
    }

    private function assert_frame_write(): void {
        if ( $this->executing && 'read' === ( $this->admitted['native_content_frame']['operation'] ?? null ) ) { throw $this->violation( 'authority_native_content_read_only' ); }
    }

    private function assert_frame_target( int $object_id ): void {
        $frame = $this->admitted['native_content_frame'] ?? null;
        if ( ! $this->executing || ! is_array( $frame ) ) { return; }
        $this->assert_frame_write();
        $target = $frame['target_id'] ?? null;
        if ( $object_id === $target || in_array( $object_id, $this->native_content_ids, true ) ) { return; }
        $post = get_post( $object_id );
        if ( $post && 'revision' === $post->post_type && ( (int) $post->post_parent === $target || in_array( (int) $post->post_parent, $this->native_content_ids, true ) ) ) { return; }
        throw $this->violation( 'authority_native_content_target_changed' );
    }

    private function assert_frame_post( array $data, array $postarr, bool $update ): void {
        $frame = $this->admitted['native_content_frame'] ?? null;
        if ( ! $this->executing || ! is_array( $frame ) ) { return; }
        $this->assert_frame_write();
        $id = (int) ( $postarr['ID'] ?? 0 );
        if ( 'revision' === ( $data['post_type'] ?? '' ) ) {
            $this->assert_frame_target( (int) ( $data['post_parent'] ?? 0 ) );
            return;
        }
        if ( ( $data['post_type'] ?? '' ) !== $frame['post_type'] ) { throw $this->violation( 'authority_native_content_type_changed' ); }
        if ( $update ) {
            $this->assert_frame_target( $id );
            if ( 'trash' === $frame['operation'] && 'trash' !== ( $data['post_status'] ?? '' ) ) { throw $this->violation( 'authority_native_content_trash_required' ); }
        } elseif ( 'create' !== $frame['operation'] || ++$this->native_content_creates > 1 ) {
            throw $this->violation( 'authority_native_content_create_limit' );
        }
    }

    public function capture_frame_post( int $id, \WP_Post $post, bool $update ): void {
        if ( $this->executing && ! $update && 'create' === ( $this->admitted['native_content_frame']['operation'] ?? null ) && $post->post_type === $this->admitted['native_content_frame']['post_type'] ) { $this->native_content_ids[] = $id; }
    }

    public function protect_frame_meta_delete( mixed $check, int $object_id, string $key, mixed $value, bool $delete_all ): mixed {
        if ( $this->executing && is_array( $this->admitted['native_content_frame'] ?? null ) ) {
            if ( $delete_all ) { throw $this->violation( 'authority_native_content_target_changed' ); }
            $this->assert_frame_target( $object_id );
        }
        return $check;
    }

    public function protect_frame_delete( mixed $delete, \WP_Post $post, bool $force ): mixed {
        if ( $this->executing && is_array( $this->admitted['native_content_frame'] ?? null ) ) {
            if ( 'revision' === $post->post_type ) {
                $native = array();
                foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 48 ) as $frame ) {
                    $function = $frame['function'] ?? '';
                    if ( empty( $frame['class'] ) && in_array( $function, array( 'wp_save_post_revision', 'wp_delete_post_revision' ), true ) && wp_normalize_path( ( new \ReflectionFunction( $function ) )->getFileName() ) === wp_normalize_path( ABSPATH . WPINC . '/revision.php' ) ) { $native[ $function ] = true; }
                }
                if ( count( $native ) === 2 ) { $this->assert_frame_target( (int) $post->post_parent ); return $delete; }
            }
            throw $this->violation( 'authority_native_content_force_forbidden' );
        }
        return $delete;
    }

    public function protect_frame_trash( mixed $trash, \WP_Post $post, string $previous_status ): mixed {
        if ( $this->executing && is_array( $this->admitted['native_content_frame'] ?? null ) ) {
            if ( 'trash' !== $this->admitted['native_content_frame']['operation'] ) { throw $this->violation( 'authority_native_content_trash_required' ); }
            $this->assert_frame_target( $post->ID );
        }
        return $trash;
    }

    public function protect_frame_term_create( mixed $term, string $taxonomy, array $args ): mixed {
        if ( $this->executing && is_array( $this->admitted['native_content_frame'] ?? null ) ) { throw $this->violation( 'authority_native_content_term_create_forbidden' ); }
        return $term;
    }

    public function protect_frame_term_effect( mixed ...$args ): void {
        if ( $this->executing && is_array( $this->admitted['native_content_frame'] ?? null ) ) { throw $this->violation( 'authority_native_content_term_effect_forbidden' ); }
    }

    public function protect_frame_relationship( int $object_id, mixed $terms, string $taxonomy ): void {
        $this->assert_frame_target( $object_id );
    }


    /** Request-local pre-write baseline, keyed by the actual target and individual field. */
    private function portal_baseline( array $data, array $postarr, string $field, bool $update ): string {
        $id = 'revision' === ( $data['post_type'] ?? '' ) ? (int) ( $data['post_parent'] ?? 0 ) : ( $update ? (int) ( $postarr['ID'] ?? 0 ) : 0 );
        if ( $id <= 0 ) { return ''; }
        if ( ! isset( $this->portal_baselines[ $id ] ) ) {
            $post = get_post( $id );
            $this->portal_baselines[ $id ] = array(
                'post_content' => $post ? $post->post_content : '',
                'post_excerpt' => $post ? $post->post_excerpt : '',
            );
        }
        return $this->portal_baselines[ $id ][ $field ] ?? '';
    }

    /** Restore only unchanged, already stored stylesheet leaves after Core's native filtering. */
    private function preserve_global_style_leaves( array &$filtered, array $incoming, array $baseline ): bool {
        $changed = false;
        foreach ( $baseline as $key => $prior ) {
            if ( 'css' === $key ) {
                if ( is_string( $prior ) && '' !== $prior && isset( $incoming[ $key ] ) && $incoming[ $key ] === $prior && ! array_key_exists( $key, $filtered ) ) {
                    $filtered[ $key ] = $prior;
                    $changed = true;
                }
            } elseif ( is_array( $prior ) && isset( $incoming[ $key ] ) && is_array( $incoming[ $key ] ) ) {
                $branch = isset( $filtered[ $key ] ) && is_array( $filtered[ $key ] ) ? $filtered[ $key ] : array();
                if ( $this->preserve_global_style_leaves( $branch, $incoming[ $key ], $prior ) ) { $filtered[ $key ] = $branch; $changed = true; }
            }
        }
        return $changed;
    }

    private function preserve_global_styles( array &$data, array $postarr, array $unsanitized, bool $update ): bool {
        if ( 'wp_global_styles' !== ( $data['post_type'] ?? '' ) || ! $update ) { return false; }
        $raw = wp_unslash( $unsanitized['post_content'] ?? $data['post_content'] ?? '' );
        $incoming = json_decode( $raw, true );
        $filtered = json_decode( wp_unslash( $data['post_content'] ?? '' ), true );
        $baseline = json_decode( $this->portal_baseline( $data, $postarr, 'post_content', $update ), true );
        if ( ! is_array( $incoming ) || ! is_array( $filtered ) || ! is_array( $baseline ) || empty( $incoming['isGlobalStylesUserThemeJSON'] ) || ! is_array( $incoming['styles'] ?? null ) || ! is_array( $baseline['styles'] ?? null ) ) { return false; }
        $styles = is_array( $filtered['styles'] ?? null ) ? $filtered['styles'] : array();
        if ( ! $this->preserve_global_style_leaves( $styles, $incoming['styles'], $baseline['styles'] ) ) { return false; }
        // Do not undo a third-party save transform. Reuse Core's exact native projection,
        // without granting edit_css/unfiltered_html or installing global filter overrides.
        $expected = json_decode( wp_kses_post( wp_unslash( wp_filter_global_styles_post( wp_slash( $raw ) ) ) ), true );
        if ( $expected !== $filtered ) { throw $this->violation( 'authority_preservation_transform_conflict' ); }
        $filtered['styles'] = $styles;
        $data['post_content'] = wp_slash( wp_json_encode( $filtered, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP ) );
        return true;
    }

    public function protect_post( array $data, array $postarr, array $unsanitized, bool $update ): array {
        if ( ! $this->executing ) { return $data; }
        $this->assert_bound_actor();
        $this->assert_frame_post( $data, $postarr, $update );
        if ( ! empty( $this->admitted['core_post_target'] ) ) {
            $target = $this->admitted['core_post_target'];
            $revision = 'revision' === ( $data['post_type'] ?? '' ) && (int) ( $data['post_parent'] ?? 0 ) === $target;
            if ( ! $revision && (int) ( $postarr['ID'] ?? 0 ) !== $target ) { throw $this->violation( 'authority_core_target_changed' ); }
        }
        $type = get_post_type_object( $data['post_type'] ?? '' );
        $native = array( 'post', 'page', 'attachment', 'revision', 'nav_menu_item', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_global_styles' );
        if ( ! $type || ! in_array( $type->name, $native, true ) && ! $type->public ) { throw $this->violation( 'authority_post_type_forbidden' ); }
        if ( ! $this->safe_input( wp_unslash( $data['post_title'] ?? '' ) ) ) { throw $this->violation( 'authority_post_content_forbidden' ); }
        $preserved_global_styles = $this->preserve_global_styles( $data, $postarr, $unsanitized, $update );
        foreach ( array( 'post_content', 'post_excerpt' ) as $field ) {
            if ( 'post_content' === $field && $preserved_global_styles ) { continue; }
            if ( isset( $data[ $field ] ) ) {
                $baseline = $this->portal_baseline( $data, $postarr, $field, $update );
                $raw = wp_unslash( $unsanitized[ $field ] ?? $data[ $field ] );
                // Validate the actual Core-filtered effect; native producers may emit harmless HTML that Core normalizes.
                // Caller admission and exact prior-fragment checks remain independent and unchanged.
                $stored_content = 'post_content' === $field ? $baseline : null;
                if ( ! $this->safe_input( wp_unslash( $data[ $field ] ), 0, $baseline, false, null !== $stored_content ) ) { throw $this->violation( 'authority_post_content_forbidden' ); }
                $fragments = array();
                $masked = $this->preservation_markup( $raw, $baseline, false, $fragments );
                if ( false === $masked ) { throw $this->violation( 'authority_post_content_forbidden' ); }
                if ( $masked !== $raw ) {
                    // Preserve only prior exact fragments in this actual target/field.
                    // Never overwrite another plugin's save transform silently.
                    if ( wp_kses_post( $raw ) !== wp_unslash( $data[ $field ] ) ) { throw $this->violation( 'authority_preservation_transform_conflict' ); }
                    $clean = wp_kses( $masked, self::content_tags( wp_kses_allowed_html( 'post' ) ), self::content_protocols() );
                    // Keep exact editorial bytes only when native KSES changed spelling alone.
                    // A removed or changed effect still uses Core's filtered result.
                    if ( self::same_markup_effect( $masked, $clean, $stored_content ) ) { $clean = $masked; }
                    $clean = Portal_Integrity::restore( $clean, $baseline );
                    $data[ $field ] = wp_slash( strtr( $clean, $fragments ) );
                } elseif ( $raw !== wp_unslash( $data[ $field ] ) && wp_kses_post( $raw ) === wp_unslash( $data[ $field ] ) ) {
                    $data[ $field ] = wp_slash( self::preserve_rendered_content( $raw, wp_unslash( $data[ $field ] ), $stored_content ?? '' ) );
                }
            }
        }
        return $data;
    }

    /** Refuse a broken render-cache copy without aborting the actual revision. */
    private static function broken_render_cache_copy( int $id, string $key, mixed $value, mixed $prior ): bool {
        if ( ! str_ends_with( $key, '_cache' ) || ! is_string( $prior ) || ! is_string( $value )
            || $prior === $value || wp_unslash( $prior ) !== $value || null !== json_decode( $value, true ) ) { return false; }
        $parent = wp_is_post_revision( $id );
        if ( ! $parent || metadata_exists( 'post', $id, $key ) || ! current_user_can( 'edit_post', $parent )
            || in_array( $key, wp_post_revision_meta_keys( get_post_type( $parent ) ), true )
            || get_post_meta( $parent, $key ) !== array( $prior ) ) { return false; }
        // Only a transient render and its asset handles, never document data.
        $cache = json_decode( $prior, true );
        $render = $cache['value'] ?? null;
        return is_array( $cache ) && 2 === count( $cache ) && is_int( $cache['timeout'] ?? null )
            && is_array( $render ) && 3 === count( $render ) && is_string( $render['content'] ?? null )
            && is_array( $render['scripts'] ?? null ) && is_array( $render['styles'] ?? null );
    }

    public function protect_meta( mixed $check, int $object_id, string $key, mixed $value, mixed $extra ): mixed {
        if ( ! $this->executing ) { return $check; }
        $this->assert_bound_actor();
        $this->assert_frame_target( $object_id );
        if ( is_string( $value ) && is_serialized( $value ) ) { throw $this->violation( 'authority_serialized_meta_forbidden' ); }
        if ( '_wp_attached_file' === $key ) {
            if ( ! is_string( $value ) || str_contains( $value, '..' ) || str_starts_with( $value, '/' ) || str_contains( $value, ':' ) ) { throw $this->violation( 'authority_media_path_forbidden' ); }
            return $check;
        }
        $baseline = get_post_meta( $object_id, $key, true );
        if ( 'revision' === get_post_type( $object_id ) && ! metadata_exists( 'post', $object_id, $key ) ) { $this->observed_metadata_baseline( $object_id, $key, $baseline ); }
        // A false short-circuit denies the metadata write. No cache bytes are restored or executed.
        if ( self::broken_render_cache_copy( $object_id, $key, $value, $baseline ) ) { return false; }
        if ( ! $this->safe_input( array( $key => $value ), 0, array( $key => $baseline ), false, true ) ) { throw $this->violation( 'authority_meta_effect_forbidden' ); }
        return $check;
    }

    /** Identify the installed one-time dashboard notice API without inspecting the message text. */
    private function background_notice_level( string $option ): string {
        if ( ! $this->executing || ! class_exists( 'LiteSpeed\Admin_Display', false ) || ! defined( 'LiteSpeed\Admin_Display::DB_MSG' ) || $option !== \LiteSpeed\Admin_Display::name( \LiteSpeed\Admin_Display::DB_MSG ) ) { return ''; }
        if ( ! $this->active_content_mutation() || get_current_blog_id() !== (int) $this->admitted['blog_id'] ) { return ''; }
        $trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 24 );
        foreach ( $trace as $i => $frame ) {
            if ( ! empty( $frame['class'] ) || 'update_option' !== ( $frame['function'] ?? '' ) ) { continue; }
            $writer = $trace[ $i + 1 ] ?? array();
            $producer = $trace[ $i + 2 ] ?? array();
            if ( 'LiteSpeed\Root' !== ( $writer['class'] ?? '' ) || 'update_option' !== ( $writer['function'] ?? '' )
                || 'LiteSpeed\Admin_Display' !== ( $producer['class'] ?? '' ) || 'add_notice' !== ( $producer['function'] ?? '' )
                || realpath( WP_PLUGIN_DIR . '/litespeed-cache/src/root.cls.php' ) !== ( $frame['file'] ?? '' )
                || realpath( WP_PLUGIN_DIR . '/litespeed-cache/src/admin-display.cls.php' ) !== ( $writer['file'] ?? '' ) ) { return ''; }
            $caller = $trace[ $i + 3 ] ?? array();
            $levels = array( 'success' => 'success', 'info' => 'info', 'note' => 'warning', 'error' => 'error' );
            return 'LiteSpeed\Admin_Display' === ( $caller['class'] ?? '' ) ? ( $levels[ $caller['function'] ] ?? 'notice' ) : 'notice';
        }
        return '';
    }

    public function protect_option( mixed $value, string $option, mixed $old ): mixed {
        $this->assert_bound_actor();
        // Match Core update_option(): unchanged values return before any database write or update action.
        // This is not permission to change the option, including local policy or account/security state.
        if ( $this->executing && ( $value === $old || maybe_serialize( $value ) === maybe_serialize( $old ) ) ) { return $value; }
        $this->assert_frame_write();
        $notice = $this->background_notice_level( $option );
        if ( '' !== $notice ) {
            $this->background_notice_levels[ $notice ] = true;
            return $old; // Core short-circuits before creating or changing the dashboard queue.
        }
        if ( $this->executing && 'active_plugins' === $option ) { $this->assert_plugin_activation_changes( $value, $old ); }
        if ( $this->native_initial_identifier( $option, $value, $old ) ) { return $value; }
        if ( $this->executing && ! $this->option_allowed( $option, 'write', $value ) ) { throw $this->violation( 'authority_option_effect_forbidden', esc_html( hash( 'sha256', $option ) ) ); }
        return $value;
    }
    public function protect_option_add( string $option, mixed $value, string $operation = 'write' ): void {
        $this->assert_frame_write();
        if ( $this->executing && 'active_plugins' === $option ) { $this->assert_plugin_activation_changes( $value, get_option( $option, array() ) ); }
        if ( $this->native_initial_identifier( $option, $value, null, true ) ) { return; }
        $this->assert_bound_actor();
        if ( $this->executing && ! $this->option_allowed( $option, $operation, $value ) ) { throw $this->violation( 'authority_option_effect_forbidden', esc_html( hash( 'sha256', $option ) ) ); }
    }
    public function protect_option_delete( string $option ): void {
        $this->assert_bound_actor();
        $this->protect_option_add( $option, null, 'delete' );
    }
    private function native_initial_identifier( string $option, mixed $value, mixed $old, bool $load_old = false ): bool {
        if ( ! $this->executing || 'content' !== ( $this->admitted['family'] ?? '' ) || ! is_string( $value ) ) { return false; }
        foreach ( require __DIR__ . '/authority-transports.php' as $binding ) {
            $pattern = $binding['initialize_once_options'][ $option ] ?? null;
            if ( is_string( $pattern ) && preg_match( $pattern, $value ) ) {
                // Read prior state only for an exact locally declared, valid identifier.
                return empty( $load_old ? get_option( $option, false ) : $old );
            }
        }
        return false;
    }

    private function assert_plugin_activation_changes( mixed $value, mixed $old ): void {
        if ( $value !== $old ) { $this->deny_software_effect(); }
    }

    private function option_allowed( string $option, string $operation = 'write', mixed $value = null ): bool {
        global $wpdb;
        // Security state takes precedence over every content/cache prefix.
        if ( in_array( $option, array( 'active_plugins', 'recently_activated', 'uninstall_plugins', 'auto_updater.lock', 'stylesheet', 'template', 'current_theme', 'theme_switched', 'theme_switch_menu_locations' ), true ) ) { return false; }
        if ( in_array( $option, array( $wpdb->get_blog_prefix() . 'user_roles', OPTION_CONNECTION, self::option(), OPTION_CONNECTION . '_pairing_pending' ), true ) ) { return false; }
        if ( str_starts_with( $option, OPTION_REPLAY_PREFIX . 'trust_' ) ) { return false; }
        if ( str_starts_with( $option, OPTION_REPLAY_PREFIX ) ) { return true; }
        if ( str_starts_with( $option, '_transient_' ) || str_starts_with( $option, '_site_transient_' ) ) { return true; }
        if ( $this->native_lifecycle_option( $option, $value ) ) { return true; }
        if ( in_array( $option, array( OPTION_AUDIT, 'fresh_site', 'nav_menu_options' ), true ) ) { return true; }
        // Exact native content targets do not authorize site-wide settings side effects.
        if ( in_array( $option, array_merge( array_values( Native_Core_Contract::settings_fields() ), array( 'miraqlum_sitewide_layout_v1' ) ), true ) || str_starts_with( $option, 'theme_mods_' ) ) { return empty( $this->admitted['native_content_frame'] ); }
        $bindings = require __DIR__ . '/authority-transports.php';
        $effects = $bindings['_compatibility_option_effects'] ?? array();
        // Only invalidation of locally reviewed derived metadata, never setting
        // its value or granting a generic options writer.
        if ( 'delete' === $operation && 'content' === ( $this->admitted['family'] ?? '' ) && ! empty( $this->admitted['mutation'] ) && in_array( $option, $effects['delete_exact'] ?? array(), true ) ) { return true; }
        if ( in_array( $option, $effects['exact'] ?? array(), true ) ) { return true; }
        foreach ( $effects['prefixes'] ?? array() as $prefix ) {
            if ( is_string( $prefix ) && '' !== $prefix && str_starts_with( $option, $prefix ) ) { return true; }
        }
        return false;
    }

    /** Return a bounded logical source label, never a server filesystem path. */
    private static function native_source_file( string $source ): string {
        $source = wp_normalize_path( $source );
        if ( str_contains( $source, "\0" ) || array_intersect( array( '.', '..' ), explode( '/', $source ) ) ) { return ''; }
        $resolved = realpath( $source );
        if ( false === $resolved || wp_normalize_path( $resolved ) !== $source ) { return ''; }

        global $wp_theme_directories;
        $roots = array(
            array( WP_PLUGIN_DIR, 'wp-content/plugins' ),
            array( ABSPATH . 'wp-admin', 'wp-admin' ),
            array( ABSPATH . WPINC, 'wp-includes' ),
        );
        foreach ( array_unique( array_merge( array( get_theme_root() ), (array) $wp_theme_directories ) ) as $root ) {
            if ( is_string( $root ) && '' !== $root ) { $roots[] = array( $root, 'wp-content/themes' ); }
        }
        $matches = array();
        foreach ( $roots as list( $root, $label ) ) {
            $root = untrailingslashit( wp_normalize_path( $root ) );
            $resolved_root = realpath( $root );
            if ( false === $resolved_root || wp_normalize_path( $resolved_root ) !== $root ) { continue; }
            $prefix = $root . '/';
            if ( ! str_starts_with( $source, $prefix ) ) { continue; }
            $relative = $label . '/' . substr( $source, strlen( $prefix ) );
            if ( strlen( $relative ) <= 240 && preg_match( '#^(?:wp-admin|wp-includes|wp-content/(?:plugins|themes))/[A-Za-z0-9._/-]+\\.php$#D', $relative ) ) {
                $matches[ strlen( $root ) ][ $relative ] = true;
            }
        }
        if ( ! $matches ) { return ''; }
        // A registered nested root is more specific. Ambiguous roots are omitted.
        krsort( $matches, SORT_NUMERIC );
        $nearest = reset( $matches );
        return 1 === count( $nearest ) ? (string) array_key_first( $nearest ) : '';
    }
    private function violation( string $code, ?string $option_sha256 = null ): \RuntimeException {
        // Keep only fixed denial codes/digests in request-local memory. A provider
        // may catch/rewrite the exception; this evidence must survive that masking.
        $this->last_native_failure = array( 'revision' => 'site-authority-native-failure-v1', 'code' => $code );
        $message = $code;
        if ( null !== $option_sha256 ) {
            $digest = $option_sha256;
            $this->last_native_failure['option_sha256'] = $digest;
            $message .= ';option_sha256=' . $digest;
            foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 24 ) as $frame ) {
                if ( ! in_array( $frame['function'] ?? '', array( 'update_option', 'add_option', 'delete_option' ), true ) || ! is_string( $frame['file'] ?? null ) ) { continue; }
                $relative = self::native_source_file( $frame['file'] );
                if ( '' !== $relative ) { $this->last_native_failure['source_file'] = $relative; $this->last_native_failure['source_line'] = (int) ( $frame['line'] ?? 0 ); }
                break;
            }
        }
        return new \RuntimeException( esc_html( $message ) );
    }
    public static function runtime_info(): array {
        // Runtime feature revision and on-disk fingerprints are separate facts.
        // Neither is a new permission or a replacement for native verification.
        return array( 'revision' => 'site-authority-native-failure-v1', 'enforcer_sha256' => hash_file( 'sha256', __FILE__ ), 'bindings_sha256' => hash_file( 'sha256', __DIR__ . '/authority-transports.php' ), 'core_qualification_sha256' => hash_file( 'sha256', __DIR__ . '/class-native-core-contract.php' ), 'native_content_frame_version' => 1, 'native_content_frame_sha256' => hash_file( 'sha256', __DIR__ . '/class-native-content-frame.php' ) );
    }
    private static function native_failure( mixed $failure ): array {
        $message = $failure instanceof \Throwable ? $failure->getMessage() : ( is_array( $failure ) && is_string( $failure['message'] ?? null ) ? $failure['message'] : '' );
        $code = $failure instanceof \TypeError ? 'native_type_error' : ( $failure instanceof \Throwable ? 'native_exception' : 'native_provider_error' );
        $known = array( 'authority_actor_switch_forbidden', 'authority_blog_switch_forbidden', 'authority_network_effect_forbidden', 'authority_user_effect_forbidden', 'authority_post_type_forbidden', 'authority_post_content_forbidden', 'authority_serialized_meta_forbidden', 'authority_media_path_forbidden', 'authority_meta_effect_forbidden', 'authority_option_effect_forbidden', 'authority_plugin_activation_effect_forbidden' );
        if ( preg_match( '/\bauthority_[a-z_]{1,80}\b/', $message, $match ) && in_array( $match[0], $known, true ) ) { $code = $match[0]; }
        $result = array( 'revision' => 'site-authority-native-failure-v1', 'code' => $code );
        if ( 'authority_option_effect_forbidden' === $code && preg_match( '/\boption_sha256=([a-f0-9]{64})\b/', $message, $match ) ) { $result['option_sha256'] = $match[1]; }
        if ( is_array( $failure ) && is_string( $failure['code'] ?? null ) && preg_match( '/^[a-z][a-z0-9_]{0,79}$/D', $failure['code'] ) ) { $result['provider_code_sha256'] = hash( 'sha256', $failure['code'] ); if ( in_array( $failure['code'], array( 'plugin_missing_dependencies', 'plugin_wp_php_incompatible', 'plugin_php_incompatible', 'plugin_wp_incompatible', 'unexpected_output', 'invalid_plugin', 'plugin_not_found', 'download_failed', 'incompatible_archive' ), true ) ) { $result['provider_code'] = $failure['code']; } }
        if ( $failure instanceof \Throwable ) {
            $relative = self::native_source_file( $failure->getFile() );
            if ( '' !== $relative ) { $result['source_file'] = $relative; $result['source_line'] = $failure->getLine(); }
        }
        return $result;
    }
    private static function error( string $code, int $status, array $native_failure = array() ): \WP_Error {
        $data = array( 'status' => $status );
        if ( 'authority_active_input_forbidden' === $code ) {
            $message = __( 'The content safety check stopped this request before WordPress could run it. Check the submitted content, including existing formatting. No reconnection is needed.', 'miraqlum-operator' );
            $data['category'] = 'CONTENT_SAFETY';
            $data['reconnect_required'] = false;
        } elseif ( 'authority_local_consent_required' === $code ) {
            $message = __( 'Local permission for content operations is disabled. Ask the WordPress administrator to review the content permission in MiraQlum Operator.', 'miraqlum-operator' );
            $data['category'] = 'LOCAL_CONTENT_PERMISSION';
            $data['reconnect_required'] = false;
        } else {
            $message = __( 'The request is outside the current local WordPress permission or requires native readback.', 'miraqlum-operator' );
        }
        if ( $native_failure ) { $data['native_failure'] = $native_failure; }
        return new \WP_Error( 'mqwc_' . $code, $message, $data );
    }
}
