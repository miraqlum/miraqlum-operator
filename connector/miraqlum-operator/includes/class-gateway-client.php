<?php
namespace MiraQlum\WPConnector;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Gateway_Client {
    private string $base_url;

    public function __construct( string $base_url ) {
        $this->base_url = untrailingslashit( esc_url_raw( $base_url ) );
    }

    public function health(): array|\WP_Error {
        return $this->request( 'GET', '/health' );
    }

    public function pair( array $payload ): array|\WP_Error {
        return $this->request( 'POST', '/api/sites/pair', $payload );
    }

    public function replace_authority( string $site_id, string $control_token, array $payload ): array|\WP_Error {
        return $this->request( 'POST', '/api/sites/' . rawurlencode( $site_id ) . '/authority/replace', $payload, $control_token );
    }

    public function site_info( string $site_id, string $control_token ): array|\WP_Error {
        return $this->request( 'GET', '/api/sites/' . rawurlencode( $site_id ) . '/site-info', null, $control_token );
    }

    public function create_test_draft( string $site_id, string $control_token ): array|\WP_Error {
        return $this->request( 'POST', '/api/sites/' . rawurlencode( $site_id ) . '/draft-test', array(), $control_token );
    }

    public function gateway_audit( string $site_id, string $control_token ): array|\WP_Error {
        return $this->request( 'GET', '/api/sites/' . rawurlencode( $site_id ) . '/audit', null, $control_token );
    }

    public function revoke( string $site_id, string $control_token, string $generation, string $previous_generation = '' ): array|\WP_Error {
        $payload = array( 'expected_generation' => $generation );
        if ( '' !== $previous_generation && $previous_generation !== $generation ) { $payload['previous_generation'] = $previous_generation; }
        return $this->request( 'POST', '/api/sites/' . rawurlencode( $site_id ) . '/revoke', $payload, $control_token );
    }

    public function reconnect_credential( string $site_id, string $control_token, array $payload ): array|\WP_Error {
        return $this->request( 'POST', '/api/sites/' . rawurlencode( $site_id ) . '/credential/reconnect', $payload, $control_token );
    }

    public function reconnect_credential_status( string $site_id, string $control_token, string $request_id ): array|\WP_Error {
        return $this->request(
            'POST',
            '/api/sites/' . rawurlencode( $site_id ) . '/credential/reconnect/status',
            array( 'request_id' => $request_id ),
            $control_token
        );
    }

    public function start_account_link( string $site_id, string $control_token, string $return_url ): array|\WP_Error {
        return $this->request(
            'POST',
            '/api/sites/' . rawurlencode( $site_id ) . '/claim/start',
            array( 'return_url' => esc_url_raw( $return_url ) ),
            $control_token
        );
    }

    protected function request( string $method, string $path, ?array $body = null, string $control_token = '' ): array|\WP_Error {
        $headers = array(
            'Accept'     => 'application/json',
            'User-Agent' => 'MiraQlum-AI-Operator-WP/' . VERSION,
        );
        if ( '' !== $control_token ) {
            $headers['Authorization'] = 'Bearer ' . $control_token;
        }

        $args = array(
            'method'      => $method,
            'timeout'     => 20,
            'redirection' => 0,
            'headers'     => $headers,
        );

        if ( null !== $body ) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body']                    = wp_json_encode( $body );
        }

        $response = wp_remote_request( $this->base_url . $path, $args );
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $raw  = (string) wp_remote_retrieve_body( $response );
        $data = json_decode( $raw, true );

        if ( ! is_array( $data ) ) {
            return new \WP_Error( 'mqwc_invalid_gateway_response', __( 'The MiraQlum gateway returned an invalid response.', 'miraqlum-operator' ) );
        }

        if ( $code < 200 || $code >= 300 ) {
            $error_code = isset( $data['error'] ) ? sanitize_key( (string) $data['error'] ) : 'mqwc_gateway_error';
            $message    = isset( $data['message'] ) ? sanitize_text_field( (string) $data['message'] ) : __( 'The MiraQlum gateway rejected the request.', 'miraqlum-operator' );
            return new \WP_Error( $error_code, $message, array( 'status' => $code ) );
        }

        return $data;
    }
}
