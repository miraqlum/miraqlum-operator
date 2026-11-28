<?php
namespace MiraQlum\WPConnector;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Qualify actual Core callbacks, never provider names or self-declared effects. */
final class Native_Core_Contract {
    public static function fields(): array {
        return array( 'ID' => array( 'type' => 'integer' ), 'post_title' => array( 'type' => 'string' ), 'post_content' => array( 'type' => 'string' ), 'post_excerpt' => array( 'type' => 'string' ), 'post_name' => array( 'type' => 'string' ), 'post_status' => array( 'type' => 'string' ), 'menu_order' => array( 'type' => 'integer' ) );
    }

    public static function qualify( mixed $ability ): ?array {
        // Subclasses can override execute/check_permissions. Inspect the actual
        // registered Core object's callbacks, not a filtered discovery claim.
        if ( ! is_object( $ability ) || 'WP_Ability' !== get_class( $ability ) ) { return null; }
        foreach ( array( 'execute_callback' => 'wp_update_post', 'permission_callback' => '__return_true' ) as $property => $function ) {
            $reflection = new \ReflectionProperty( 'WP_Ability', $property );
            if ( PHP_VERSION_ID < 80100 ) { $reflection->setAccessible( true ); }
            $callback = $reflection->getValue( $ability );
            if ( ! is_string( $callback ) && ! $callback instanceof \Closure ) { return null; }
            $source = new \ReflectionFunction( $callback );
            if ( strtolower( ltrim( $source->getName(), '\\' ) ) !== $function ) { return null; }
            $expected = ABSPATH . WPINC . ( 'wp_update_post' === $function ? '/post.php' : '/functions.php' );
            if ( realpath( $source->getFileName() ) !== realpath( $expected ) ) { return null; }
        }
        $input = $ability->get_input_schema();
        $fields = self::fields();
        $properties = is_array( $input['properties'] ?? null ) ? array_intersect_key( $input['properties'], $fields ) : array();
        if ( 'object' !== ( $input['type'] ?? '' ) || ! is_array( $properties ) || count( $properties ) < 2 || array( 'ID' ) !== ( $input['required'] ?? null ) || 'integer' !== ( $ability->get_output_schema()['type'] ?? '' ) ) { return null; }
        foreach ( $properties as $field => $schema ) {
            if ( ! is_array( $schema ) || $fields[ $field ]['type'] !== ( $schema['type'] ?? '' ) ) { return null; }
        }
        $annotations = $ability->get_meta_item( 'annotations' );
        if ( false !== ( $annotations['readonly'] ?? null ) || false !== ( $annotations['destructive'] ?? null ) ) { return null; }
        return array( 'family' => 'content', 'read_only' => false, 'core_primitive' => 'wp_update_post' );
    }

    /** Independent actor/object checks: wp_update_post itself is not an authorization API. */
    public static function target_allowed( mixed $input, int $actor ): bool {
        if ( ! is_array( $input ) || ! is_int( $input['ID'] ?? null ) || $input['ID'] < 1 || array_diff( array_keys( $input ), array_keys( self::fields() ) ) ) { return false; }
        foreach ( $input as $field => $value ) {
            if ( 'integer' === self::fields()[ $field ]['type'] ? ! is_int( $value ) : ! is_string( $value ) ) { return false; }
        }
        $post = get_post( $input['ID'] );
        $type = $post ? get_post_type_object( $post->post_type ) : null;
        if ( ! $type || ! $type->show_in_rest || ! $type->public || ! user_can( $actor, 'edit_post', $post->ID ) ) { return false; }
        if ( isset( $input['post_status'] ) && ( ! in_array( $input['post_status'], array( 'draft', 'pending', 'private', 'publish', 'future' ), true ) || in_array( $input['post_status'], array( 'publish', 'future', 'private' ), true ) && ! user_can( $actor, $type->cap->publish_posts ) ) ) { return false; }
        return true;
    }

    public static function read_post( array $input ): array|\WP_Error {
        if ( ! self::target_allowed( $input, get_current_user_id() ) ) { return new \WP_Error( 'mqwc_core_post_not_delegated', __( 'The current local WordPress permission does not cover this post.', 'miraqlum-operator' ), array( 'status' => 403 ) ); }
        $post = get_post( $input['ID'] );
        $result = array();
        foreach ( self::fields() as $field => $schema ) { $result[ $field ] = 'integer' === $schema['type'] ? (int) $post->$field : (string) $post->$field; }
        return $result;
    }

    public static function register_reader(): void {
        if ( ! function_exists( 'wp_register_ability' ) ) { return; }
        wp_register_ability( 'miraqlum/read-core-post', array(
            'label' => __( 'Read exact native post fields', 'miraqlum-operator' ),
            'description' => __( 'Independently reads a permitted native post for exact result verification.', 'miraqlum-operator' ),
            'category' => 'miraqlum-site-settings',
            'input_schema' => array( 'type' => 'object', 'properties' => array( 'ID' => array( 'type' => 'integer', 'minimum' => 1 ) ), 'required' => array( 'ID' ), 'additionalProperties' => false ),
            'output_schema' => array( 'type' => 'object', 'properties' => self::fields(), 'required' => array_keys( self::fields() ), 'additionalProperties' => false ),
            'execute_callback' => array( self::class, 'read_post' ),
            'permission_callback' => static fn( $input ) => self::target_allowed( $input, get_current_user_id() ),
            'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
        ) );
    }

    /** Scoped wire projection; the provider's registered schema/callback is never rewritten. */
    public static function descriptor( array $item ): array {
        $ability = function_exists( 'wp_get_ability' ) && is_string( $item['name'] ?? null ) ? wp_get_ability( $item['name'] ) : null;
        if ( ! self::qualify( $ability ) ) { return $item; }
        $native_input = $ability->get_input_schema();
        $item['input_schema'] = $native_input;
        $item['input_schema']['properties'] = array_intersect_key( $native_input['properties'], self::fields() );
        $item['input_schema']['additionalProperties'] = false;
        unset( $item['input_schema']['default'] );
        foreach ( $item['input_schema']['properties'] as &$field ) { unset( $field['default'] ); }
        unset( $field );
        $item['output_schema'] = array( 'type' => 'object', 'properties' => self::fields(), 'required' => array_keys( self::fields() ), 'additionalProperties' => false );
        $item['meta']['miraqlum_execution'] = array( 'version' => '6', 'verifier_ability' => 'miraqlum/read-core-post', 'target_input_field' => 'ID', 'verifier_target_input_field' => 'ID', 'output_target_field' => 'ID', 'local_core_primitive' => 'wp_update_post' );
        $item['meta']['miraqlum_native_projection'] = array( 'revision' => 'core-post-ack-readback-v1', 'native_output_schema' => $ability->get_output_schema(), 'native_input_schema_sha256' => hash( 'sha256', wp_json_encode( $native_input ) ), 'omitted_optional_input_fields' => array_values( array_diff( array_keys( $native_input['properties'] ), array_keys( $item['input_schema']['properties'] ) ) ) );
        return $item;
    }

    public static function discovery( mixed $data ): mixed {
        if ( ! is_array( $data ) ) { return $data; }
        if ( isset( $data['name'] ) ) { return self::descriptor( $data ); }
        return array_map( static fn( $item ) => is_array( $item ) ? self::descriptor( $item ) : $item, $data );
    }
}
