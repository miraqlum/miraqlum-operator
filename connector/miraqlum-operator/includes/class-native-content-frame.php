<?php
namespace MiraQlum\WPConnector;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A bounded effect of an installed native Ability, never a provider executor. */
final class Native_Content_Frame {
    public static function resources( mixed $ability ): array {
        if ( ! $ability instanceof \WP_Ability ) { return array(); }
        $schema = $ability->get_output_schema();
        $resources = array();
        foreach ( get_post_types( array( 'public' => true, 'show_in_rest' => true ), 'objects' ) as $type ) {
            $names = array_unique( array( $type->name, $type->name . 's', $type->rest_base ?: $type->name, ( $type->rest_base ?: $type->name ) . 's' ) );
            foreach ( $names as $name ) {
                $container = $schema['properties'][ $name ] ?? null;
                $item = 'array' === ( $container['type'] ?? null ) ? ( $container['items'] ?? null ) : $container;
                if ( is_array( $item ) && 'object' === ( $item['type'] ?? null ) && 'integer' === ( $item['properties']['id']['type'] ?? null ) ) {
                    $resources[ $type->name ] = array( 'post_type' => $type->name, 'output_container' => $name, 'collection' => 'array' === ( $container['type'] ?? null ), 'frame_version' => 1 );
                }
            }
        }
        return $resources;
    }

    public static function admit( mixed $ability, mixed $effect, mixed $input, int $actor_id ): array|\WP_Error {
        if ( ! $ability instanceof \WP_Ability || ! is_array( $effect ) || ! is_array( $input ) || array_diff( array_keys( $effect ), array( 'version', 'post_type', 'operation', 'target_input_field', 'target_id' ) ) || 1 !== ( $effect['version'] ?? null ) ) { return self::error(); }
        $operation = $effect['operation'] ?? null;
        $type_name = $effect['post_type'] ?? null;
        $type = is_string( $type_name ) ? get_post_type_object( $type_name ) : null;
        if ( ! in_array( $operation, array( 'read', 'create', 'update', 'trash' ), true ) || ! $type || ! $type->public || ! $type->show_in_rest ) { return self::error(); }
        $target = $effect['target_id'] ?? null;
        $field = $effect['target_input_field'] ?? null;
        $resources = self::resources( $ability );
        if ( in_array( $operation, array( 'create', 'read' ), true ) && ! isset( $resources[ $type_name ] ) ) { return self::error(); }
        if ( 'create' === $operation && ( ! empty( $resources[ $type_name ]['collection'] ) || null !== $target || null !== $field || ! user_can( $actor_id, $type->cap->create_posts ) ) ) { return self::error(); }
        if ( in_array( $operation, array( 'update', 'trash' ), true ) || null !== $target ) {
            if ( ! is_int( $target ) || $target < 1 || ! is_string( $field ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/D', $field ) || ( $input[ $field ] ?? null ) !== $target || get_post_type( $target ) !== $type_name || ! user_can( $actor_id, 'trash' === $operation ? 'delete_post' : 'edit_post', $target ) ) { return self::error(); }
            $schema = $ability->get_output_schema();
            if ( ! isset( $resources[ $type_name ] ) && 'integer' !== ( $schema['properties']['id']['type'] ?? null ) ) { return self::error(); }
        }
        if ( 'read' === $operation && null === $target && ! user_can( $actor_id, $type->cap->edit_posts ) ) { return self::error(); }
        if ( 'trash' === $operation && ( ! empty( $input['force'] ) || ( array_key_exists( 'force', $input ) && false !== $input['force'] ) || EMPTY_TRASH_DAYS <= 0 ) ) { return self::error(); }
        return array( 'family' => 'content', 'read_only' => 'read' === $operation, 'native_content_frame' => array( 'post_type' => $type_name, 'operation' => $operation, 'target_id' => $target, 'input' => $input, 'ability_name' => $ability->get_name(), 'output_container' => $resources[ $type_name ]['output_container'] ?? null ) );
    }

    public static function discovery( mixed $data ): mixed {
        if ( ! is_array( $data ) ) { return $data; }
        if ( isset( $data['name'] ) ) {
            unset( $data['meta']['miraqlum_content_resources'] );
            $resources = self::resources( function_exists( 'wp_get_ability' ) ? wp_get_ability( $data['name'] ) : null );
            if ( $resources ) { $data['meta']['miraqlum_content_resources'] = array_values( $resources ); }
            return $data;
        }
        return array_map( static fn( $item ) => self::discovery( $item ), $data );
    }

    private static function error(): \WP_Error { return new \WP_Error( 'mqwc_authority_native_content_frame_invalid', __( 'The native content effect is not locally qualified.', 'miraqlum-operator' ), array( 'status' => 403 ) ); }
}
