<?php
namespace MiraQlum\Operator;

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

    /** Trust actual Core ability code and native permissions, not provider labels. */
    public static function settings_fields(): array {
        return array( 'title' => 'blogname', 'description' => 'blogdescription', 'site_icon' => 'site_icon', 'site_logo' => 'site_logo', 'show_on_front' => 'show_on_front', 'page_on_front' => 'page_on_front', 'page_for_posts' => 'page_for_posts', 'default_comment_status' => 'default_comment_status' );
    }

    /** Actual native callback scope; no provider callback or permission is executed. */
    private static function read_context( mixed $ability ): ?array {
        if ( ! is_object( $ability ) || 'WP_Ability' !== get_class( $ability ) ) { return null; }
        $annotations = $ability->get_meta_item( 'annotations' );
        if ( true !== ( $annotations['readonly'] ?? null ) || false !== ( $annotations['destructive'] ?? null ) ) { return null; }
        foreach ( array( $ability->get_input_schema(), $ability->get_output_schema() ) as $schema ) {
            if ( ! is_array( $schema ) || ! $schema ) { return null; }
        }
        $core = realpath( ABSPATH . WPINC );
        if ( false === $core ) { return null; }
        $core = str_replace( '\\', '/', $core );
        $owner = null;
        $category = null;
        foreach ( array( 'execute_callback', 'permission_callback' ) as $property ) {
            $reflection = new \ReflectionProperty( 'WP_Ability', $property );
            if ( PHP_VERSION_ID < 80100 ) { $reflection->setAccessible( true ); }
            $callback = $reflection->getValue( $ability );
            if ( null === $callback && 'permission_callback' === $property && method_exists( $ability, 'get_required_capabilities' ) ) {
                $capabilities = $ability->get_required_capabilities();
                if ( ! is_array( $capabilities ) || ! $capabilities ) { return null; }
                foreach ( $capabilities as $capability ) { if ( ! is_string( $capability ) || '' === $capability ) { return null; } }
                continue;
            }
            if ( ! is_callable( $callback ) ) { return null; }
            try {
                $source = is_array( $callback ) ? new \ReflectionMethod( $callback[0], $callback[1] ) : new \ReflectionFunction( $callback );
                $file = $source->getFileName();
                $file = $file ? realpath( $file ) : false;
            } catch ( \ReflectionException | \TypeError $error ) { return null; }
            if ( false === $file ) { return null; }
            $file = str_replace( '\\', '/', $file );
            if ( $file !== $core . '/abilities.php' && ! str_starts_with( $file, $core . '/abilities/' ) ) { return null; }
            $bound = $source instanceof \ReflectionFunction ? $source->getClosureThis() : ( is_object( $callback[0] ?? null ) ? $callback[0] : null );
            if ( ! is_object( $bound ) ) { return null; }
            $scope = $source instanceof \ReflectionFunction ? $source->getClosureScopeClass() : $source->getDeclaringClass();
            if ( ! $scope || $scope->getName() !== get_class( $bound ) || realpath( $scope->getFileName() ) !== realpath( $file ) ) { return null; }
            $class = new \ReflectionObject( $bound );
            $constant = $class->getReflectionConstant( 'CATEGORY' );
            $class_file = $class->getFileName();
            $constant_file = $constant ? $constant->getDeclaringClass()->getFileName() : false;
            foreach ( array( $class_file, $constant_file ) as $origin ) {
                $origin = $origin ? realpath( $origin ) : false;
                if ( false === $origin || ! str_starts_with( str_replace( '\\', '/', $origin ), $core . '/abilities/' ) ) { return null; }
            }
            if ( $owner && $owner !== $bound ) { return null; }
            $owner = $bound;
            $category = $constant->getValue();
        }
        return array( 'category' => $category, 'owner' => $owner );
    }

    /** Derived from the same native data scope used by final read admission; never reads values. */
    public static function read_scope( mixed $ability ): ?array {
        $context = self::read_context( $ability );
        if ( ! $context ) { return null; }
        if ( 'content' === $context['category'] ) {
            return array( 'kind' => 'native_core_content_read', 'type_path' => array( 'where', 'type' ), 'allowed_post_types' => array_values( get_post_types( array( 'public' => true, 'show_in_rest' => true ) ) ) );
        }
        $owner = $context['owner'];
        if ( 'site' !== $context['category'] || ! $owner || ! property_exists( $owner, 'exposed_settings' ) ) { return null; }
        $property = new \ReflectionProperty( $owner, 'exposed_settings' );
        if ( PHP_VERSION_ID < 80100 ) { $property->setAccessible( true ); }
        $exposed = $property->getValue( $owner );
        $allowed = array_values( self::settings_fields() );
        $fields = array();
        foreach ( is_array( $exposed ) ? $exposed : array() as $field => $setting ) {
            if ( is_string( $field ) && is_string( $setting['option'] ?? null ) && in_array( $setting['option'], $allowed, true ) ) { $fields[] = $field; }
        }
        return array( 'kind' => 'native_core_settings_read', 'requires_fields' => true, 'allowed_fields' => $fields );
    }

    public static function qualify_read( mixed $ability, mixed $input = null ): ?array {
        $scope = self::read_scope( $ability );
        if ( ! $scope || ! is_array( $input ) ) { return null; }
        if ( 'native_core_content_read' === $scope['kind'] ) {
            if ( ! is_string( $input['where']['type'] ?? null ) || ! in_array( $input['where']['type'], $scope['allowed_post_types'], true ) ) { return null; }
        } else {
            $fields = $input['fields'] ?? null;
            if ( ! is_array( $fields ) || ! $fields ) { return null; }
            foreach ( $fields as $field ) { if ( ! is_string( $field ) || ! in_array( $field, $scope['allowed_fields'], true ) ) { return null; } }
        }
        // Core REST still prepares input, checks capabilities/callbacks and
        // validates output. This is not a sandbox for arbitrary plugin code.
        return array( 'family' => 'content', 'read_only' => true );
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

    /** Structural local contract facts only; final input/consent/native checks remain authoritative. */
    private static function local_contract( mixed $ability, string $registered_name ): array {
        $fact = array( 'version' => 1, 'source' => 'connector_local_contract', 'state' => 'NOT_QUALIFIED' );
        if ( ! $ability instanceof \WP_Ability ) { return $fact; }
        $contracts = require __DIR__ . '/authority-contracts.php';
        $contract = $contracts[ $registered_name ] ?? null;
        if ( is_array( $contract ) ) {
            return array_merge( $fact, array( 'state' => 'EXISTING_CONTRACT', 'family' => $contract['family'], 'read_only' => $contract['read_only'] ) );
        }
        $core = self::qualify( $ability );
        if ( $core ) { return array_merge( $fact, array( 'state' => 'INPUT_DEPENDENT', 'family' => $core['family'], 'read_only' => $core['read_only'], 'input_scope' => array( 'kind' => 'native_core_post_write', 'target_input_field' => 'ID' ) ) ); }
        $scope = self::read_scope( $ability );
        if ( $scope ) { return array_merge( $fact, array( 'state' => 'INPUT_DEPENDENT', 'family' => 'content', 'read_only' => true, 'input_scope' => $scope ) ); }
        if ( Native_Content_Frame::resources( $ability ) ) { return array_merge( $fact, array( 'state' => 'CONTENT_FRAME_REQUIRED', 'family' => 'content' ) ); }
        return $fact;
    }

    /** Scoped wire projection; the provider's registered schema/callback is never rewritten. */
    public static function descriptor( array $item ): array {
        $ability = function_exists( 'wp_get_ability' ) && is_string( $item['name'] ?? null ) ? wp_get_ability( $item['name'] ) : null;
        if ( ! is_array( $item['meta'] ?? null ) ) { $item['meta'] = array(); }
        // Provider-supplied labels cannot attest to the Connector's local admission.
        unset( $item['meta']['miraqlum_local_contract'] );
        $item['meta']['miraqlum_local_contract'] = self::local_contract( $ability, is_string( $item['name'] ?? null ) ? $item['name'] : '' );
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
