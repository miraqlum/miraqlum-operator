<?php
namespace MiraQlum\WPConnector;
if ( ! defined( 'ABSPATH' ) ) { exit; }
class Health {
    private Gateway_Client $gateway;
    public function __construct( Gateway_Client $gateway ) { $this->gateway = $gateway; }
    public function local_checks(): array {
        $https = 'https' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) );
        $grant = Site_Authority::state();
        $actor = get_userdata( (int) ( $grant['actor_id'] ?? 0 ) );
        $actor_eligible = $actor && user_can( $actor, 'manage_options' );
        $binding_valid = (int) ( $grant['blog_id'] ?? 0 ) === get_current_blog_id() && ( $grant['site_url'] ?? '' ) === home_url( '/' ) && ( $grant['channel'] ?? '' ) === CHANNEL && ! empty( $grant['site_key'] ) && ! empty( $grant['generation'] );
        $credential_present = is_string( $grant['secret'] ?? null ) && '' !== $grant['secret'];
        return array(
            'home_url_https' => $https,
            'wordpress_detects_ssl' => is_ssl(),
            'rest' => function_exists( 'rest_url' ),
            'write_permission' => current_user_can( 'manage_options' ),
            'native_abilities_available' => function_exists( 'wp_get_abilities' ),
            'local_authority_active' => ! empty( $grant['active'] ),
            'local_authority_actor_eligible' => (bool) $actor_eligible,
            'local_authority_binding_valid' => $binding_valid,
            'local_authority_credential_present' => $credential_present,
            'environment_type' => wp_get_environment_type(),
            'wp_version' => get_bloginfo( 'version' ),
            'diagnosis' => array( 'code' => $https ? 'MQ-OK' : 'MQ-HTTPS-001', 'message' => $https ? __( 'HTTPS site detected. Remote access is controlled by the local Connector grant, not an Application Password.', 'miraqlum-operator' ) : __( 'A public HTTPS WordPress site is required.', 'miraqlum-operator' ) ),
        );
    }
    public function gateway_check(): array|\WP_Error { return $this->gateway->health(); }
}
