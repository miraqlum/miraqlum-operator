<?php
namespace MiraQlum\WPConnector;
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Bounded shared-layout writer built from WordPress-native primitives.
 * The theme owns rendering. No theme name, post type or setting identifier is
 * compiled into the Connector.
 */
class Sitewide_Layout {
    private const OPTION = 'miraqlum_sitewide_layout_v1';
    private const META_ROLE = '_miraqlum_sitewide_layout_role';
    private const CSS_START = '/* MiraQlum sitewide layout start */';
    private const CSS_END = '/* MiraQlum sitewide layout end */';
    private const MAX_CONTENT_BYTES = 120000;
    private const MAX_STYLES_BYTES = 120000;
    private string $diagnostic_stage = 'idle';
    private ?\WP_Customize_Manager $customize_manager = null;

    public function use_customizer_manager( \WP_Customize_Manager $manager ): void {
        $this->customize_manager = $manager;
    }

    public function diagnostic_stage(): string {
        $allowed = array( 'idle', 'support', 'recovery_snapshot', 'current_snapshot', 'header_write', 'footer_write', 'css_read', 'css_merge', 'css_native_write', 'css_native_result', 'activation', 'verify_snapshot', 'verify_compare', 'rollback', 'header_source', 'footer_source', 'enabled_state', 'custom_css', 'binding_contract' );
        return in_array( $this->diagnostic_stage, $allowed, true ) ? $this->diagnostic_stage : 'unknown';
    }

    public function support(): array {
        $this->diagnostic_stage = 'support';
        $bindings = $this->binding_contract();
        $sources = $this->bound_sources( $bindings );
        $header = $sources['header'] ?? null;
        $footer = $sources['footer'] ?? null;
        $available = $header instanceof \WP_Post && $footer instanceof \WP_Post && is_array( $bindings )
            && function_exists( 'wp_get_custom_css_post' ) && function_exists( 'wp_update_custom_css_post' );
        $post_type = $available && $header->post_type === $footer->post_type ? (string) $header->post_type : '';
        $supported_fields = $available ? array( 'header_content', 'footer_content', 'styles' ) : array();
        if ( $available && $this->toggle_contract_available() ) array_unshift( $supported_fields, 'enabled' );
        return array(
            'state' => $available ? 'available' : 'unsupported',
            'storage' => $available ? $post_type . '+wordpress_custom_css' : '',
            'render_binding' => $available ? 'registered_theme_mod_relations' : '',
            'automatic_inheritance' => $available,
            'connector_runtime_required' => false,
            'supported_fields' => $supported_fields,
        );
    }

    public function snapshot(): array {
        $this->diagnostic_stage = 'binding_contract';
        $bindings = $this->binding_contract();
        $sources = $this->bound_sources( $bindings );
        $this->diagnostic_stage = 'header_source';
        $header = $sources['header'] ?? null;
        $this->diagnostic_stage = 'footer_source';
        $footer = $sources['footer'] ?? null;
        $header_id = $header instanceof \WP_Post ? (int) $header->ID : 0;
        $footer_id = $footer instanceof \WP_Post ? (int) $footer->ID : 0;
        $this->diagnostic_stage = 'enabled_state';
        $enabled = is_array( $bindings ) && $this->bindings_reference_sources( $bindings['current'], $header_id, $footer_id );
        $this->diagnostic_stage = 'custom_css';
        $styles = $this->managed_css( $this->raw_custom_css() );
        $this->diagnostic_stage = 'idle';
        return array(
            'enabled' => $enabled,
            'header_block_id' => $header_id,
            'footer_block_id' => $footer_id,
            'header_content' => $header instanceof \WP_Post ? (string) $header->post_content : '',
            'footer_content' => $footer instanceof \WP_Post ? (string) $footer->post_content : '',
            'styles' => $styles,
            'render_binding' => 'registered_theme_mod_relations',
            'inheritance' => 'all_public_theme_requests',
            'connector_runtime_required' => false,
        );
    }

    public function validate_changes( mixed $value ): array|\WP_Error {
        if ( ! is_array( $value ) || ! $value || array_diff( array_keys( $value ), array( 'enabled', 'header_content', 'footer_content', 'styles' ) ) ) return $this->error( 'mqwc_sitewide_layout_invalid', __( 'The sitewide layout change set is invalid.', 'miraqlum-operator' ) );
        $out = array();
        if ( array_key_exists( 'enabled', $value ) ) {
            if ( ! is_bool( $value['enabled'] ) ) return $this->error( 'mqwc_sitewide_layout_invalid', __( 'The sitewide layout enabled value is invalid.', 'miraqlum-operator' ) );
            if ( ! $this->toggle_contract_available() ) return $this->error( 'mqwc_sitewide_layout_activation_contract_missing', __( 'The native layout can be edited, but this site does not expose a verified activation baseline.', 'miraqlum-operator' ), 409 );
            $out['enabled'] = $value['enabled'];
        }
        foreach ( array( 'header_content', 'footer_content' ) as $key ) {
            if ( ! array_key_exists( $key, $value ) ) continue;
            if ( ! is_string( $value[ $key ] ) || '' === trim( $value[ $key ] ) || strlen( $value[ $key ] ) > self::MAX_CONTENT_BYTES ) return $this->error( 'mqwc_sitewide_layout_invalid', __( 'A sitewide layout block is invalid.', 'miraqlum-operator' ) );
            $validity = $this->validate_block_markup( $value[ $key ] );
            if ( is_wp_error( $validity ) ) return $validity;
            $out[ $key ] = $value[ $key ];
        }
        if ( array_key_exists( 'styles', $value ) ) {
            if ( ! is_string( $value['styles'] ) || strlen( $value['styles'] ) > self::MAX_STYLES_BYTES ) return $this->error( 'mqwc_sitewide_layout_invalid', __( 'The sitewide layout stylesheet is invalid.', 'miraqlum-operator' ) );
            $validity = $this->validate_css_with_wordpress( $value['styles'] );
            if ( is_wp_error( $validity ) || $this->contains_legacy_executable_css( $value['styles'] ) ) return $this->error( 'mqwc_sitewide_layout_invalid', __( 'The sitewide layout stylesheet is invalid.', 'miraqlum-operator' ) );
            $out['styles'] = trim( $value['styles'] );
        }
        return $out;
    }

    public function apply( array $changes ): bool|\WP_Error {
        $before = null;
        try {
            if ( 'available' !== $this->support()['state'] ) return $this->error( 'mqwc_sitewide_layout_unsupported', __( 'The active WordPress theme does not expose a supported native shared-layout binding.', 'miraqlum-operator' ) );
            $this->diagnostic_stage = 'recovery_snapshot';
            $before = $this->recovery_snapshot();
            $this->diagnostic_stage = 'current_snapshot';
            $current = $this->snapshot();
            foreach ( array( 'header' => 'header_content', 'footer' => 'footer_content' ) as $role => $key ) {
                if ( ! array_key_exists( $key, $changes ) ) continue;
                $this->diagnostic_stage = $role . '_write';
                $sources = $this->bound_sources( $this->binding_contract() );
                $post = $sources[ $role ] ?? null;
                if ( ! $post || ! current_user_can( 'edit_post', $post->ID ) ) return $this->error( 'mqwc_sitewide_layout_identity_invalid', __( 'The shared-layout source identity or authority is invalid.', 'miraqlum-operator' ) );
                $saved = wp_update_post( array( 'ID' => $post->ID, 'post_content' => $changes[ $key ] ), true );
                if ( is_wp_error( $saved ) ) { $this->restore( $before ); return $this->error( 'mqwc_sitewide_layout_' . $role . '_save_failed', __( 'WordPress could not save a shared-layout source.', 'miraqlum-operator' ), 500 ); }
            }
            if ( array_key_exists( 'styles', $changes ) ) {
                $this->diagnostic_stage = 'css_read';
                $existing_css = $this->raw_custom_css();
                $this->diagnostic_stage = 'css_merge';
                $updated_css = $this->replace_managed_css( $existing_css, $changes['styles'] );
                $this->diagnostic_stage = 'css_native_write';
                $saved_css = wp_update_custom_css_post( $updated_css );
                $this->diagnostic_stage = 'css_native_result';
                if ( is_wp_error( $saved_css ) ) { $this->restore( $before ); return $this->error( 'mqwc_sitewide_layout_css_save_failed', __( 'WordPress could not save the shared-layout stylesheet.', 'miraqlum-operator' ), 500 ); }
            }
            $enabled = array_key_exists( 'enabled', $changes ) ? $changes['enabled'] : $current['enabled'];
            $this->diagnostic_stage = 'activation';
            if ( $enabled !== $current['enabled'] ) {
                $binding = $this->binding_contract();
                if ( ! is_array( $binding ) ) { $this->restore( $before ); return $this->error( 'mqwc_sitewide_layout_binding_unavailable', __( 'The registered theme binding is unavailable.', 'miraqlum-operator' ), 409 ); }
                if ( $enabled ) {
                    $active = $this->saved_binding_set( 'active_theme_mods' );
                    if ( ! is_array( $active ) || ! $this->bindings_reference_sources( $active, (int) $current['header_block_id'], (int) $current['footer_block_id'] ) ) { $this->restore( $before ); return $this->error( 'mqwc_sitewide_layout_activation_contract_missing', __( 'A previously verified native activation contract is unavailable.', 'miraqlum-operator' ), 409 ); }
                    $this->apply_theme_mod_snapshot( $active );
                } else {
                    $this->save_binding_set( 'active_theme_mods', $binding['current'] );
                    $baseline = $this->saved_binding_set( 'baseline_theme_mods' );
                    if ( ! is_array( $baseline ) ) { $this->restore( $before ); return $this->error( 'mqwc_sitewide_layout_baseline_missing', __( 'The native theme baseline is unavailable.', 'miraqlum-operator' ), 409 ); }
                    $this->apply_theme_mod_snapshot( $baseline );
                }
            }
            $this->diagnostic_stage = 'verify_snapshot';
            $after = $this->snapshot();
            $this->diagnostic_stage = 'verify_compare';
            foreach ( $changes as $key => $value ) if ( ! array_key_exists( $key, $after ) || $after[ $key ] !== $value ) { $this->restore( $before ); return $this->error( 'mqwc_sitewide_layout_' . $key . '_verify_failed', __( 'The saved shared layout did not match the requested value.', 'miraqlum-operator' ), 500 ); }
            $this->diagnostic_stage = 'idle';
            return true;
        } catch ( \Throwable $error ) {
            $stage = $this->diagnostic_stage();
            if ( is_array( $before ) ) { try { $this->diagnostic_stage = 'rollback'; $this->restore( $before ); } catch ( \Throwable $ignored ) {} }
            $category = $error instanceof \ArgumentCountError ? 'argument_count_error' : ( $error instanceof \TypeError ? 'type_error' : ( $error instanceof \Error ? 'engine_error' : 'runtime_exception' ) );
            return $this->error( 'mqwc_sitewide_layout_' . $stage . '_' . $category, __( 'WordPress could not complete the bounded shared-layout update.', 'miraqlum-operator' ), 500 );
        }
    }

    public function restore_snapshot( array $before ): void {
        $theme_mods = ! empty( $before['enabled'] )
            ? $this->saved_binding_set( 'active_theme_mods' )
            : $this->saved_binding_set( 'baseline_theme_mods' );
        $this->restore( array(
            'content' => $before,
            'custom_css' => $this->replace_managed_css( $this->raw_custom_css(), (string) ( $before['styles'] ?? '' ) ),
            'theme_mods' => is_array( $theme_mods ) ? $theme_mods : $this->current_binding_snapshot(),
        ) );
    }

    private function bound_sources( ?array $binding ): array {
        if ( ! is_array( $binding ) ) return array();
        $snapshots = array( $binding['current'] ?? array() );
        $active = $this->saved_binding_set( 'active_theme_mods' );
        if ( is_array( $active ) ) $snapshots[] = $active;
        $candidates = array();
        foreach ( $snapshots as $snapshot ) foreach ( $snapshot as $item ) {
            if ( ! is_array( $item ) || empty( $item['exists'] ) ) continue;
            $value = $item['value'] ?? null;
            if ( ! ( is_int( $value ) || is_string( $value ) ) || ! ctype_digit( (string) $value ) || (int) $value < 1 ) continue;
            $id = (int) $value;
            $role = isset( $item['role'] ) && is_string( $item['role'] ) ? $item['role'] : '';
            if ( isset( $candidates[ $id ] ) && $candidates[ $id ] && $role && $candidates[ $id ] !== $role ) return array();
            $candidates[ $id ] = $candidates[ $id ] ?? $role;
        }
        $sources = array();
        foreach ( $candidates as $id => $declared_role ) {
            $post = get_post( $id );
            if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status ) continue;
            $type = get_post_type_object( $post->post_type );
            if ( ! $type || empty( $type->show_in_rest ) ) continue;
            $stored_role = get_post_meta( $id, self::META_ROLE, true );
            if ( $declared_role && $stored_role && $declared_role !== $stored_role ) return array();
            $role = $declared_role ?: $stored_role;
            if ( ! in_array( $role, array( 'header', 'footer' ), true ) || isset( $sources[ $role ] ) ) return array();
            $sources[ $role ] = $post;
        }
        return count( $sources ) === 2 ? $sources : array();
    }

    private function binding_contract(): ?array {
        $baseline = $this->saved_binding_set( 'baseline_theme_mods' );
        if ( ! current_user_can( 'edit_theme_options' ) ) return null;
        if ( ! is_array( $baseline ) || ! $baseline ) return $this->discover_native_binding();
        $current = array();
        $mods = get_theme_mods();
        $mods = is_array( $mods ) ? $mods : array();
        foreach ( $baseline as $key => $item ) {
            if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_-]{1,110}(?:\[[A-Za-z0-9_-]{1,40}\])?$/', $key ) || ! is_array( $item ) || ! array_key_exists( 'exists', $item ) ) return null;
            $current[ $key ] = array( 'exists' => array_key_exists( $key, $mods ), 'value' => $mods[ $key ] ?? null );
        }
        return array( 'baseline' => $baseline, 'current' => $current );
    }

    /**
     * Cold-start discovery uses only the active theme's registered Customizer
     * controls and their current exact values. It does not write or cache.
     * Ambiguous or non-editable sites simply leave this capability unsupported.
     */
    private function discover_native_binding(): ?array {
        if ( ! $this->customize_manager instanceof \WP_Customize_Manager ) return null;
        $current = array();
        $roles = array();
        foreach ( $this->customize_manager->controls() as $control ) {
            $setting_refs = is_array( $control->settings ) ? array_values( $control->settings ) : array( $control->settings );
            foreach ( $setting_refs as $setting_ref ) {
                $setting = $setting_ref instanceof \WP_Customize_Setting ? $setting_ref : $this->customize_manager->get_setting( (string) $setting_ref );
                if ( ! $setting instanceof \WP_Customize_Setting || 'theme_mod' !== $setting->type || ! $setting->check_capabilities() ) continue;
                $setting_id = (string) $setting->id;
                if ( ! preg_match( '/^[A-Za-z0-9_-]{1,110}(?:\[[A-Za-z0-9_-]{1,40}\])?$/', $setting_id ) ) continue;
                $role = $this->semantic_binding_role( $setting_id, (string) ( $control->id ?? '' ), (string) ( $control->section ?? '' ) );
                if ( '' === $role ) continue;
                $value = $setting->value();
                if ( ! ( is_int( $value ) || is_string( $value ) ) || ! ctype_digit( (string) $value ) || (int) $value < 1 ) continue;
                $post = get_post( (int) $value );
                $type = $post instanceof \WP_Post ? get_post_type_object( $post->post_type ) : null;
                if ( ! $post instanceof \WP_Post || 'publish' !== $post->post_status || ! $type || empty( $type->show_in_rest )
                    || ! current_user_can( 'edit_post', $post->ID ) || ! has_blocks( $post->post_content ) ) continue;
                if ( isset( $roles[ $role ] ) && $roles[ $role ] !== $setting_id ) return null;
                $roles[ $role ] = $setting_id;
                $current[ $setting_id ] = array( 'exists' => true, 'value' => (int) $value, 'role' => $role );
            }
        }
        if ( count( $roles ) !== 2 || ! isset( $roles['header'], $roles['footer'] ) ) return null;
        return array( 'baseline' => $current, 'current' => $current, 'provenance' => 'registered_customizer_controls' );
    }

    private function semantic_binding_role( string ...$parts ): string {
        $identity = strtolower( implode( ' ', $parts ) );
        $header = 1 === preg_match( '/(?:^|[^a-z0-9])header(?:[^a-z0-9]|$)/', $identity );
        $footer = 1 === preg_match( '/(?:^|[^a-z0-9])footer(?:[^a-z0-9]|$)/', $identity );
        return $header === $footer ? '' : ( $header ? 'header' : 'footer' );
    }

    private function toggle_contract_available(): bool {
        return is_array( $this->saved_binding_set( 'baseline_theme_mods' ) ) && is_array( $this->saved_binding_set( 'active_theme_mods' ) );
    }

    private function current_binding_snapshot(): array { $binding = $this->binding_contract(); return is_array( $binding ) ? $binding['current'] : array(); }

    private function bindings_reference_sources( array $snapshot, int $header_id, int $footer_id ): bool {
        if ( ! $header_id || ! $footer_id ) return false;
        $values = array_map( static fn( $item ) => is_array( $item ) && ! empty( $item['exists'] ) ? $item['value'] : null, $snapshot );
        $header = in_array( $header_id, $values, true ) || in_array( (string) $header_id, $values, true );
        $footer = in_array( $footer_id, $values, true ) || in_array( (string) $footer_id, $values, true );
        return $header && $footer;
    }

    private function saved_binding_set( string $key ): ?array {
        $value = get_option( self::OPTION, array() );
        return is_array( $value ) && isset( $value[ $key ] ) && is_array( $value[ $key ] ) ? $value[ $key ] : null;
    }
    private function save_binding_set( string $key, array $snapshot ): void {
        $value = get_option( self::OPTION, array() );
        $value = is_array( $value ) ? $value : array();
        $value[ $key ] = $snapshot;
        update_option( self::OPTION, $value, false );
    }
    private function apply_theme_mod_snapshot( array $snapshot ): void {
        foreach ( $snapshot as $key => $item ) {
            if ( ! is_string( $key ) || ! is_array( $item ) ) continue;
            ! empty( $item['exists'] ) ? set_theme_mod( $key, $item['value'] ?? null ) : remove_theme_mod( $key );
        }
    }

    private function recovery_snapshot(): array { return array( 'content' => $this->snapshot(), 'custom_css' => $this->raw_custom_css(), 'theme_mods' => $this->current_binding_snapshot() ); }
    private function restore( array $before ): void {
        $snapshot = isset( $before['content'] ) && is_array( $before['content'] ) ? $before['content'] : $before;
        foreach ( array( 'header' => 'header_content', 'footer' => 'footer_content' ) as $role => $key ) {
            $sources = $this->bound_sources( $this->binding_contract() );
            $post = $sources[ $role ] ?? null;
            if ( $post && isset( $snapshot[ $key ] ) ) wp_update_post( array( 'ID' => $post->ID, 'post_content' => (string) $snapshot[ $key ] ) );
        }
        if ( isset( $before['custom_css'] ) ) wp_update_custom_css_post( (string) $before['custom_css'] );
        if ( isset( $before['theme_mods'] ) && is_array( $before['theme_mods'] ) ) $this->apply_theme_mod_snapshot( $before['theme_mods'] );
    }

    private function managed_css( string $css ): string { $start = strpos( $css, self::CSS_START ); $end = false === $start ? false : strpos( $css, self::CSS_END, $start ); return false === $start || false === $end ? '' : trim( substr( $css, $start + strlen( self::CSS_START ), $end - $start - strlen( self::CSS_START ) ) ); }
    private function raw_custom_css(): string { $post = wp_get_custom_css_post(); return $post instanceof \WP_Post ? (string) $post->post_content : ''; }
    private function replace_managed_css( string $css, string $managed ): string { $pattern = '/' . preg_quote( self::CSS_START, '/' ) . '[\s\S]*?' . preg_quote( self::CSS_END, '/' ) . '\s*/'; $base = rtrim( (string) preg_replace( $pattern, '', $css ) ); return '' === trim( $managed ) ? $base : $base . "\n\n" . self::CSS_START . "\n" . trim( $managed ) . "\n" . self::CSS_END . "\n"; }

    private function validate_css_with_wordpress( string $css ): bool|\WP_Error {
        try {
            if ( ! class_exists( '\\WP_Customize_Manager' ) ) require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
            if ( ! class_exists( '\\WP_Customize_Setting' ) ) require_once ABSPATH . WPINC . '/class-wp-customize-setting.php';
            if ( ! class_exists( '\\WP_Customize_Custom_CSS_Setting' ) ) require_once ABSPATH . WPINC . '/customize/class-wp-customize-custom-css-setting.php';
            $manager = ( new \ReflectionClass( '\\WP_Customize_Manager' ) )->newInstanceWithoutConstructor();
            $setting = new \WP_Customize_Custom_CSS_Setting( $manager, 'custom_css[' . get_stylesheet() . ']' );
            $validity = $setting->validate( $css );
            return is_wp_error( $validity ) ? $validity : true;
        } catch ( \Throwable $error ) { return $this->error( 'mqwc_sitewide_layout_css_validation_unavailable', __( 'WordPress could not validate the shared-layout stylesheet.', 'miraqlum-operator' ), 500 ); }
    }
    private function contains_legacy_executable_css( string $css ): bool {
        $without_comments = (string) preg_replace( '!/\*[\s\S]*?\*/!', '', $css );
        return 1 === preg_match( '/expression\s*\(/i', $without_comments )
            || 1 === preg_match( '/(?:^|[;{])\s*(?:behavior|-moz-binding)\s*:/i', $without_comments )
            || 1 === preg_match( '/url\s*\(\s*[\'\"]?\s*javascript\s*:/i', $without_comments );
    }
    private function validate_block_markup( string $markup ): bool|\WP_Error {
        $sanitized = wp_kses_post( $markup );
        if ( '' === trim( $sanitized ) ) return $this->error( 'mqwc_sitewide_layout_invalid', __( 'A shared-layout block contains unsupported markup.', 'miraqlum-operator' ) );
        if ( $sanitized !== $markup && ! current_user_can( 'unfiltered_html' ) ) return $this->error( 'mqwc_sitewide_layout_invalid', __( 'A shared-layout block contains markup unavailable to the current WordPress user.', 'miraqlum-operator' ) );
        $without_comments = (string) preg_replace( '~<!--[\s\S]*?-->~', '', $markup );
        if ( 1 === preg_match( '/<\s*(?:script|style|iframe|object|embed|applet|meta|base|link|form)\b/i', $without_comments )
            || 1 === preg_match( '/\son[a-z0-9_-]+\s*=/i', $without_comments )
            || 1 === preg_match( '/\s(?:href|src)\s*=\s*([\'\"]?)\s*(?:javascript|data\s*:\s*text\/html)\s*:/i', $without_comments ) ) return $this->error( 'mqwc_sitewide_layout_invalid', __( 'A shared-layout block contains active markup.', 'miraqlum-operator' ) );
        return true;
    }
    private function error( string $code, string $message, int $status = 400 ): \WP_Error { return new \WP_Error( $code, $message, array( 'status' => $status ) ); }
}
