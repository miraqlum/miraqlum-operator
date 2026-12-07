<?php
namespace MiraQlum\WPConnector;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Rest_API {
    private const CANARY_TARGET_META = '_miraqlum_phase3_canary_target';
    private const CANARY_VALUE_META  = '_miraqlum_phase3_canary_value';

    private Audit $audit;
    private Sitewide_Layout $sitewide_layout;
    private ?\WP_Customize_Manager $customize_manager_instance = null;
    private string $global_configuration_stage = 'snapshot';

    public function __construct( Audit $audit, Sitewide_Layout $sitewide_layout ) {
        $this->audit = $audit;
        $this->sitewide_layout = $sitewide_layout;
    }

    public function register_hooks(): void {
        add_action( 'init', array( $this, 'register_canary_meta' ) );
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Register only the externally usable canary value field.
     *
     * The target marker intentionally is NOT registered for REST access. It is
     * connector-internal evidence and can only be written by create_test_draft().
     */
    public function register_canary_meta(): void {
        register_post_meta(
            'post',
            self::CANARY_VALUE_META,
            array(
                'type'              => 'string',
                'single'            => true,
                'default'           => 'A',
                'sanitize_callback' => array( $this, 'sanitize_canary_value' ),
                'auth_callback'     => array( $this, 'authorize_canary_meta' ),
                'show_in_rest'      => array(
                    'schema' => array(
                        'type' => 'string',
                        'enum' => array( 'A', 'B' ),
                    ),
                ),
            )
        );
    }

    public function sanitize_canary_value( mixed $value ): string {
        $value = sanitize_text_field( (string) $value );
        return in_array( $value, array( 'A', 'B' ), true ) ? $value : '';
    }

    /**
     * Allow canary field access only on connector-created, still-draft targets.
     *
     * @param bool   $allowed   Existing authorization decision.
     * @param string $meta_key  Meta key being accessed.
     * @param int    $object_id Post ID.
     * @param int    $user_id   WordPress user ID.
     */
    public function authorize_canary_meta( bool $allowed, string $meta_key, int $object_id, int $user_id ): bool {
        unset( $allowed );

        if ( self::CANARY_VALUE_META !== $meta_key ) {
            return false;
        }

        if ( ! user_can( $user_id, 'manage_options' ) ) {
            return false;
        }

        if ( 'post' !== get_post_type( $object_id ) || 'draft' !== get_post_status( $object_id ) ) {
            return false;
        }

        return '1' === (string) get_post_meta( $object_id, self::CANARY_TARGET_META, true );
    }

    public function register_routes(): void {
        register_rest_route(
            'miraqlum/v1',
            '/site-info',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'site_info' ),
                'permission_callback' => array( $this, 'manage_permission' ),
            )
        );

        register_rest_route(
            'miraqlum/v1',
            '/create-test-draft',
            array(
                'methods'             => \WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'create_test_draft' ),
                'permission_callback' => array( $this, 'create_test_draft_permission' ),
                'args'                => array(
                    'request_id' => array(
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                        'validate_callback' => static function ( $value ): bool {
                            return is_string( $value ) && strlen( $value ) >= 8 && strlen( $value ) <= 128;
                        },
                    ),
                ),
            )
        );

        register_rest_route(
            'miraqlum/v1',
            '/audit',
            array(
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => array( $this, 'audit' ),
                'permission_callback' => array( $this, 'manage_permission' ),
            )
        );

        register_rest_route(
            'miraqlum/v1',
            '/global-configuration',
            array(
                array(
                    'methods'             => \WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'global_configuration' ),
                    'permission_callback' => array( $this, 'manage_permission' ),
                ),
                array(
                    'methods'             => \WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_global_configuration' ),
                    'permission_callback' => array( $this, 'manage_permission' ),
                ),
            )
        );
    }

    public function manage_permission(): bool|\WP_Error {
        if ( ! current_user_can( 'manage_options' ) ) {
            return new \WP_Error( 'mqwc_forbidden', __( 'You are not allowed to manage the MiraQlum connection.', 'miraqlum-operator' ), array( 'status' => 403 ) );
        }
        return true;
    }

    /** Preserve connection management authority and require Core's native post-creation capability. */
    public function create_test_draft_permission(): bool|\WP_Error {
        $permission = $this->manage_permission();
        if ( is_wp_error( $permission ) ) { return $permission; }
        $post_type = get_post_type_object( 'post' );
        if ( ! $post_type || ! current_user_can( $post_type->cap->create_posts ) ) {
            return new \WP_Error( 'mqwc_cannot_create_test_draft', __( 'You are not allowed to create posts on this site.', 'miraqlum-operator' ), array( 'status' => 403 ) );
        }
        return true;
    }

    public function site_info(): \WP_REST_Response {
        $user = wp_get_current_user();
        return new \WP_REST_Response(
            array(
                'ok'             => true,
                'authority'      => array_merge( array_intersect_key( Site_Authority::state(), array_flip( array( 'site_key', 'generation', 'channel', 'content', 'maintenance' ) ) ), array( 'maintenance' => false, 'runtime' => method_exists( Site_Authority::class, 'runtime_info' ) ? Site_Authority::runtime_info() : array( 'revision' => 'unavailable' ) ) ),
                'site_name'      => get_bloginfo( 'name' ),
                'site_url'       => home_url( '/' ),
                'wp_version'     => get_bloginfo( 'version' ),
                'user_login'     => (string) $user->user_login,
                'display_name'   => (string) $user->display_name,
                'can_write_test' => true === $this->create_test_draft_permission() && ! empty( Site_Authority::state()['active'] ) && ! empty( Site_Authority::state()['content'] ) && 'connected' === ( get_option( OPTION_CONNECTION, array() )['status'] ?? '' ),
            ),
            200
        );
    }

    public function create_test_draft( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $permission = $this->create_test_draft_permission();
        if ( is_wp_error( $permission ) ) { return $permission; }

        $request_id = sanitize_text_field( (string) $request->get_param( 'request_id' ) );

        $post_id = wp_insert_post(
            array(
                'post_title'   => 'MiraQlum LIVE-01 connection test',
                'post_content' => 'This draft was created by the MiraQlum WordPress Connector LIVE-01 validation. Request ID: ' . $request_id,
                'post_status'  => 'draft',
                'post_type'    => 'post',
            ),
            true
        );

        if ( is_wp_error( $post_id ) ) {
            $this->audit->add( 'create_test_draft', 'failed', $request_id, (string) $post_id->get_error_code() );
            return $post_id;
        }

        // The target marker is deliberately connector-internal and never REST-registered.
        $marker_added = add_post_meta( (int) $post_id, self::CANARY_TARGET_META, '1', true );
        $value_added  = add_post_meta( (int) $post_id, self::CANARY_VALUE_META, 'A', true );

        if ( false === $marker_added || false === $value_added ) {
            wp_delete_post( (int) $post_id, true );
            $this->audit->add( 'create_test_draft', 'failed', $request_id, 'mqwc_canary_meta_init_failed' );
            return new \WP_Error(
                'mqwc_canary_meta_init_failed',
                __( 'The MiraQlum canary test draft could not be initialized safely.', 'miraqlum-operator' ),
                array( 'status' => 500 )
            );
        }

        $this->audit->add( 'create_test_draft', 'success', $request_id );

        return new \WP_REST_Response(
            array(
                'ok'                   => true,
                'post_id'              => (int) $post_id,
                'post_status'          => 'draft',
                'request_id'           => $request_id,
                'phase3_canary_state'  => 'A',
            ),
            201
        );
    }

    public function audit(): \WP_REST_Response {
        return new \WP_REST_Response( array( 'entries' => $this->audit->all() ), 200 );
    }

    /**
     * Return a bounded, active-theme-neutral global configuration contract.
     * Only scalar Customizer theme_mod settings with registered controls and
     * their normal WordPress capability/sanitize callbacks are exposed.
     */
    public function global_configuration(): \WP_REST_Response|\WP_Error {
        try {
            $snapshot = $this->global_configuration_snapshot();
            return new \WP_REST_Response( $snapshot, 200 );
        } catch ( \Throwable $error ) {
            $allowed_stages = array( 'manager_include', 'manager_construct', 'core_controls', 'theme_controls', 'contract_projection' );
            $stage = in_array( $this->global_configuration_stage, $allowed_stages, true ) ? $this->global_configuration_stage : 'snapshot';
            $sitewide_stage = $this->sitewide_layout->diagnostic_stage();
            if ( 'contract_projection' === $stage && 'idle' !== $sitewide_stage ) {
                $stage = 'sitewide_' . $sitewide_stage;
            }
            return $this->configuration_error(
                'mqwc_global_configuration_' . $stage . '_failed',
                __( 'WordPress could not build the bounded global configuration contract.', 'miraqlum-operator' ),
                500
            );
        }
    }

    public function update_global_configuration( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $payload = $request->get_json_params();
        if ( ! is_array( $payload ) || array_diff( array_keys( $payload ), array( 'expected_state_fingerprint', 'core', 'theme', 'global_styles', 'sitewide_layout' ) ) ) {
            return $this->configuration_error( 'mqwc_global_configuration_invalid', __( 'The global configuration change set is invalid.', 'miraqlum-operator' ), 400 );
        }
        $before = $this->global_configuration_snapshot();
        $expected = isset( $payload['expected_state_fingerprint'] ) ? sanitize_text_field( (string) $payload['expected_state_fingerprint'] ) : '';
        if ( '' === $expected || ! hash_equals( (string) $before['state_fingerprint'], $expected ) ) {
            return $this->configuration_error( 'mqwc_global_configuration_stale', __( 'The global configuration changed. Read it again before saving.', 'miraqlum-operator' ), 409 );
        }
        $core_changes  = isset( $payload['core'] ) && is_array( $payload['core'] ) ? $payload['core'] : array();
        $theme_changes = isset( $payload['theme'] ) && is_array( $payload['theme'] ) ? $payload['theme'] : array();
        $global_style_changes = isset( $payload['global_styles'] ) && is_array( $payload['global_styles'] ) ? $payload['global_styles'] : array();
        $sitewide_layout_changes = isset( $payload['sitewide_layout'] ) ? $this->sitewide_layout->validate_changes( $payload['sitewide_layout'] ) : array();
        if ( is_wp_error( $sitewide_layout_changes ) ) {
            return $sitewide_layout_changes;
        }
        if ( ! $core_changes && ! $theme_changes && ! $global_style_changes && ! $sitewide_layout_changes ) {
            return $this->configuration_error( 'mqwc_global_configuration_empty', __( 'At least one global setting is required.', 'miraqlum-operator' ), 400 );
        }
        if ( array_diff( array_keys( $core_changes ), array( 'title', 'description', 'site_icon', 'site_logo' ) ) || count( $theme_changes ) > 40 ) {
            return $this->configuration_error( 'mqwc_global_configuration_invalid', __( 'The global configuration change set is not supported.', 'miraqlum-operator' ), 400 );
        }

        $manager = $this->customize_manager();
        $allowed = $this->theme_setting_contract( $manager );
        $validated_theme = array();
        foreach ( $theme_changes as $setting_id => $value ) {
            if ( ! is_string( $setting_id ) || ! isset( $allowed[ $setting_id ] ) ) {
                return $this->configuration_error( 'mqwc_global_configuration_setting_unavailable', __( 'A requested theme setting is not currently available.', 'miraqlum-operator' ), 400 );
            }
            $validated = $this->validate_theme_setting_value( $allowed[ $setting_id ], $value );
            if ( is_wp_error( $validated ) ) {
                return $validated;
            }
            $validated_theme[ $setting_id ] = $validated;
        }
        $validated_core = $this->validate_core_configuration( $core_changes );
        if ( is_wp_error( $validated_core ) ) {
            return $validated_core;
        }
        $validated_global_styles = $this->validate_global_styles( $global_style_changes );
        if ( is_wp_error( $validated_global_styles ) ) {
            return $validated_global_styles;
        }

        $core_before  = $before['current']['core'];
        $theme_before = $before['current']['theme'];
        $sitewide_layout_before = $before['current']['sitewide_layout'];
        $changed      = array();
        foreach ( $validated_core as $key => $value ) {
            if ( $core_before[ $key ] === $value ) {
                continue;
            }
            $option = array( 'title' => 'blogname', 'description' => 'blogdescription', 'site_icon' => 'site_icon', 'site_logo' => 'site_logo' )[ $key ];
            if ( ! update_option( $option, $value ) ) {
                $this->rollback_configuration( $core_before, $theme_before, $changed, $before['current']['global_styles'], $sitewide_layout_before );
                return $this->configuration_error( 'mqwc_global_configuration_save_failed', __( 'WordPress could not save the requested global setting.', 'miraqlum-operator' ), 500 );
            }
            $changed[] = 'core.' . $key;
        }
        foreach ( $validated_theme as $setting_id => $value ) {
            if ( $theme_before[ $setting_id ] === $value ) {
                continue;
            }
            $setting = $manager->get_setting( $setting_id );
            $manager->set_post_value( $setting_id, $value );
            if ( false === $setting->save() ) {
                $this->rollback_configuration( $core_before, $theme_before, $changed, $before['current']['global_styles'], $sitewide_layout_before );
                return $this->configuration_error( 'mqwc_global_configuration_save_failed', __( 'WordPress could not save the requested theme setting.', 'miraqlum-operator' ), 500 );
            }
            $changed[] = 'theme.' . $setting_id;
        }
        if ( $validated_global_styles ) {
            $changed[] = 'global_styles';
            $saved = $this->save_global_styles( $this->merge_recursive_distinct( $before['current']['global_styles'], $validated_global_styles ) );
            if ( is_wp_error( $saved ) ) {
                $this->rollback_configuration( $core_before, $theme_before, $changed, $before['current']['global_styles'], $sitewide_layout_before );
                return $saved;
            }
        }
        if ( $sitewide_layout_changes ) {
            $changed[] = 'sitewide_layout';
            $saved = $this->sitewide_layout->apply( $sitewide_layout_changes );
            if ( is_wp_error( $saved ) ) {
                $this->rollback_configuration( $core_before, $theme_before, $changed, $before['current']['global_styles'], $sitewide_layout_before );
                return $saved;
            }
        }
        $after = $this->global_configuration_snapshot();
        foreach ( $validated_core as $key => $value ) {
            if ( $after['current']['core'][ $key ] !== $value ) {
                $this->rollback_configuration( $core_before, $theme_before, $changed, $before['current']['global_styles'], $sitewide_layout_before );
                return $this->configuration_error( 'mqwc_global_configuration_verify_failed', __( 'The saved Core setting did not match the requested value.', 'miraqlum-operator' ), 500 );
            }
        }
        foreach ( $validated_theme as $setting_id => $value ) {
            if ( ! array_key_exists( $setting_id, $after['current']['theme'] ) || $after['current']['theme'][ $setting_id ] !== $value ) {
                $this->rollback_configuration( $core_before, $theme_before, $changed, $before['current']['global_styles'], $sitewide_layout_before );
                return $this->configuration_error( 'mqwc_global_configuration_verify_failed', __( 'The saved theme setting did not match the requested value.', 'miraqlum-operator' ), 500 );
            }
        }
        if ( $validated_global_styles && $this->project_global_styles( $this->merge_recursive_distinct( $before['current']['global_styles'], $validated_global_styles ) ) !== $after['current']['global_styles'] ) {
            $this->save_global_styles( $before['current']['global_styles'] );
            $this->rollback_configuration( $core_before, $theme_before, $changed, $before['current']['global_styles'], $sitewide_layout_before );
            return $this->configuration_error( 'mqwc_global_configuration_verify_failed', __( 'The saved Global Styles did not match the requested value.', 'miraqlum-operator' ), 500 );
        }
        foreach ( $sitewide_layout_changes as $key => $value ) {
            if ( ! array_key_exists( $key, $after['current']['sitewide_layout'] ) || $after['current']['sitewide_layout'][ $key ] !== $value ) {
                $this->sitewide_layout->restore_snapshot( $sitewide_layout_before );
                $this->rollback_configuration( $core_before, $theme_before, $changed, $before['current']['global_styles'], $sitewide_layout_before );
                return $this->configuration_error( 'mqwc_global_configuration_sitewide_' . $key . '_verify_failed', __( 'The saved sitewide layout did not match the requested value.', 'miraqlum-operator' ), 500 );
            }
        }
        $this->audit->add( 'global_configuration_update', 'success', wp_generate_uuid4() );
        return new \WP_REST_Response( array( 'saved' => true, 'changed_keys' => $changed, 'current' => $after['current'], 'state_fingerprint' => $after['state_fingerprint'] ), 200 );
    }

    private function global_configuration_snapshot(): array {
        $manager  = $this->customize_manager();
        $this->sitewide_layout->use_customizer_manager( $manager );
        $this->global_configuration_stage = 'contract_projection';
        $contract = $this->theme_setting_contract( $manager );
        $theme    = array();
        $schema   = array();
        foreach ( $contract as $setting_id => $item ) {
            $theme[ $setting_id ] = $item['value'];
            $schema[ $setting_id ] = array_diff_key( $item, array( 'value' => true, 'setting' => true ) );
        }
        ksort( $theme );
        ksort( $schema );
        $global_styles = $this->global_styles_contract();
        $current = array(
            'core'  => array(
                'title'       => (string) get_option( 'blogname', '' ),
                'description' => (string) get_option( 'blogdescription', '' ),
                'site_icon'   => (int) get_option( 'site_icon', 0 ),
                'site_logo'   => (int) get_option( 'site_logo', 0 ),
            ),
            'theme' => $theme,
            'global_styles' => $global_styles['user'],
            'sitewide_layout' => $this->sitewide_layout->snapshot(),
        );
        return array(
            'contract_version'  => 'miraqlum-global-configuration-v5',
            'theme'             => array( 'stylesheet' => get_stylesheet(), 'template' => get_template(), 'name' => wp_get_theme()->get( 'Name' ), 'version' => wp_get_theme()->get( 'Version' ) ),
            'current'           => $current,
            'theme_schema'      => $schema,
            'state_fingerprint' => 'sha256:' . hash( 'sha256', wp_json_encode( $current, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ),
            'preview_url'       => home_url( '/' ),
            'global_styles'     => array_diff_key( $global_styles, array( 'user' => true ) ),
            'sitewide_layout'   => $this->sitewide_layout->support(),
        );
    }

    private function customize_manager(): \WP_Customize_Manager {
        if ( $this->customize_manager_instance instanceof \WP_Customize_Manager ) {
            return $this->customize_manager_instance;
        }
        $this->global_configuration_stage = 'manager_include';
        if ( ! class_exists( '\\WP_Customize_Manager' ) ) {
            // Native library dependency inside the authenticated WordPress REST lifecycle,
            // not a WordPress bootstrap. Instantiate it immediately to obtain the
            // current theme's registered controls and their native sanitizers.
            require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
        }
        $this->global_configuration_stage = 'manager_construct';
        $manager = new \WP_Customize_Manager( array( 'settings_previewed' => false ) );

        /*
         * A REST request constructs the manager after themes/plugins have added
         * their customize_register callbacks. Register Core settings first so
         * those callbacks can safely move or extend standard controls, matching
         * the ordering of a normal Customizer bootstrap.
         */
        $this->global_configuration_stage = 'core_controls';
        $manager->register_controls();
        remove_action( 'customize_register', array( $manager, 'register_controls' ) );
        $GLOBALS['wp_customize'] = $manager;
        $this->global_configuration_stage = 'theme_controls';
        do_action( 'customize_register', $manager );
        $this->customize_manager_instance = $manager;
        return $this->customize_manager_instance;
    }

    private function theme_setting_contract( \WP_Customize_Manager $manager ): array {
        $out = array();
        foreach ( $manager->controls() as $control ) {
            $setting_refs = is_array( $control->settings ) ? array_values( $control->settings ) : array( $control->settings );
            $choices = array();
            foreach ( is_array( $control->choices ) ? $control->choices : array() as $key => $label ) {
                if ( count( $choices ) >= 100 ) { break; }
                $choice_label = is_scalar( $label ) ? (string) $label : ( is_array( $label ) && isset( $label['label'] ) && is_scalar( $label['label'] ) ? (string) $label['label'] : '' );
                $choices[ (string) $key ] = wp_strip_all_tags( $choice_label );
            }
            foreach ( $setting_refs as $setting_ref ) {
                $setting = $setting_ref instanceof \WP_Customize_Setting ? $setting_ref : $manager->get_setting( (string) $setting_ref );
                $setting_id = $setting instanceof \WP_Customize_Setting ? (string) $setting->id : '';
                if ( ! $setting || 'theme_mod' !== $setting->type || ! $setting->check_capabilities() || ! preg_match( '/^[A-Za-z0-9_-]{1,110}(?:\[[A-Za-z0-9_-]{1,40}\])?$/', $setting_id ) ) {
                    continue;
                }
                $control_type = (string) $control->type;
                $control_context = $control_type . ' ' . $setting_id . ' ' . (string) $control->label . ' ' . (string) $control->section;
                $color_control = (bool) preg_match( '/(?:color|background|(?:^|[_ -])bg(?:$|[_ -]))/i', $control_context );
                if ( preg_match( '/(?:css|code|script|html|url|image|logo|icon)/i', $setting_id ) || ( ! $color_control && preg_match( '/background/i', $setting_id ) ) ) {
                    continue;
                }
                $typography_semantic = $this->bounded_typography_semantic( $setting_id );
                $color_semantic      = $this->bounded_color_semantic( $setting_id, $color_control );
                $has_theme_sanitizer = false !== has_filter( 'customize_sanitize_' . $setting_id );
                if ( ! $has_theme_sanitizer && '' === $typography_semantic && '' === $color_semantic ) {
                    continue;
                }
                if ( preg_match( '/(?:code|editor|rich|upload|image|media|url|hidden)/i', $control_type ) || ( ! $color_control && preg_match( '/background/i', $control_type ) ) ) {
                    continue;
                }
                $value = $setting->value();
                if ( ! is_scalar( $value ) && null !== $value ) {
                    continue;
                }
                $value_type = ( '' !== $typography_semantic || '' !== $color_semantic ) ? 'string' : ( is_bool( $value ) ? 'boolean' : ( is_int( $value ) || is_float( $value ) ? 'number' : 'string' ) );
                $out[ $setting_id ] = array(
                    'setting_id'   => $setting_id,
                    'setting'      => $setting,
                    'value'        => $this->scalar_value( $value, $value_type ),
                    'type'         => $value_type,
                    'control_type' => sanitize_key( $control_type ),
                    'label'        => wp_strip_all_tags( (string) $control->label ),
                    'description'  => wp_strip_all_tags( (string) $control->description ),
                    'section'      => sanitize_key( (string) $control->section ),
                    'choices'      => $choices,
                    'validation_profile' => '' !== $typography_semantic ? 'bounded_typography_v1' : ( '' !== $color_semantic ? 'bounded_color_v1' : 'theme_sanitizer' ),
                    'semantic'     => '' !== $typography_semantic ? $typography_semantic : $color_semantic,
                );
            }
        }
        ksort( $out );
        /*
         * Keep the pre-existing sanitized theme surface while reserving a
         * bounded share for typography. A single large control family must
         * not crowd colors and other safe global settings out of discovery.
         */
        $theme_sanitized = array_filter( $out, static fn( $item ) => in_array( $item['validation_profile'], array( 'theme_sanitizer', 'bounded_color_v1' ), true ) );
        $typography      = array_filter( $out, static fn( $item ) => 'bounded_typography_v1' === $item['validation_profile'] );
        uasort( $theme_sanitized, static function ( $left, $right ) {
            $global_color_pattern = '/(?:^(?:body|headings)_typography\[color\]$|(?:^|_)(?:primary_color|hover_primary_color|theme_button_(?:bg|hover_bg|color|hover_color|border_color|border_hover_color)|background_color)$)/i';
            $left_context   = (string) $left['setting_id'] . ' ' . (string) $left['label'] . ' ' . (string) $left['section'];
            $right_context  = (string) $right['setting_id'] . ' ' . (string) $right['label'] . ' ' . (string) $right['section'];
            $left_priority  = preg_match( $global_color_pattern, (string) $left['setting_id'] ) ? 0 : ( preg_match( '/color/i', $left_context ) ? 1 : ( preg_match( '/(?:background|(?:^|[_ -])bg(?:$|[_ -]))/i', $left_context ) ? 2 : 3 ) );
            $right_priority = preg_match( $global_color_pattern, (string) $right['setting_id'] ) ? 0 : ( preg_match( '/color/i', $right_context ) ? 1 : ( preg_match( '/(?:background|(?:^|[_ -])bg(?:$|[_ -]))/i', $right_context ) ? 2 : 3 ) );
            return $left_priority <=> $right_priority;
        } );
        uasort( $typography, static function ( $left, $right ) {
            $left_id        = (string) $left['setting_id'];
            $right_id       = (string) $right['setting_id'];
            $root_pattern   = '/^(?:body|headings|button)(?:_|\[)/i';
            $content_pattern = '/^(?:heading[_-]?h[1-6]|blog[_-](?:entry|post)[_-]title)(?:_|\[)/i';
            $site_pattern   = '/(?:^|[_ -])(?:navigation|main[_ -]?menu|menu|site[_ -]?title|page[_ -]?(?:title|header))(?:$|[_ \[-])/i';
            $left_context   = $left_id . ' ' . (string) $left['label'] . ' ' . (string) $left['section'];
            $right_context  = $right_id . ' ' . (string) $right['label'] . ' ' . (string) $right['section'];
            $left_priority  = preg_match( $root_pattern, $left_id ) ? 0 : ( preg_match( $content_pattern, $left_id ) ? 1 : ( preg_match( $site_pattern, $left_context ) ? 2 : 3 ) );
            $right_priority = preg_match( $root_pattern, $right_id ) ? 0 : ( preg_match( $content_pattern, $right_id ) ? 1 : ( preg_match( $site_pattern, $right_context ) ? 2 : 3 ) );
            return $left_priority <=> $right_priority;
        } );
        $selected        = array_slice( $theme_sanitized, 0, 300, true ) + array_slice( $typography, 0, 200, true );
        ksort( $selected );
        return $selected;
    }

    private function validate_core_configuration( array $changes ): array|\WP_Error {
        $out = array();
        foreach ( $changes as $key => $value ) {
            if ( in_array( $key, array( 'title', 'description' ), true ) ) {
                if ( ! is_string( $value ) || strlen( $value ) > ( 'title' === $key ? 200 : 500 ) ) {
                    return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A Core setting value is invalid.', 'miraqlum-operator' ), 400 );
                }
                $out[ $key ] = sanitize_text_field( $value );
            } else {
                $id = absint( $value );
                if ( $id && ! wp_attachment_is_image( $id ) ) {
                    return $this->configuration_error( 'mqwc_global_configuration_media_invalid', __( 'The selected site image is not an image attachment.', 'miraqlum-operator' ), 400 );
                }
                $out[ $key ] = $id;
            }
        }
        return $out;
    }

    /**
     * Expose the WordPress-owned theme.json user layer without creating it on
     * read. The resolved projection is evidence for editor/front-end
     * inheritance; only the user projection participates in writes.
     */
    private function global_styles_contract(): array {
        $theme_json = function_exists( 'wp_theme_has_theme_json' ) && wp_theme_has_theme_json();
        if ( ! $theme_json || ! class_exists( '\WP_Theme_JSON_Resolver' ) ) {
            return array( 'state' => 'unsupported', 'theme_json' => false, 'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(), 'supported_paths' => array(), 'user' => array(), 'resolved' => array() );
        }
        $user_cpt = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), false );
        $user = array();
        if ( isset( $user_cpt['post_content'] ) ) {
            $decoded = json_decode( (string) $user_cpt['post_content'], true );
            if ( is_array( $decoded ) && ! empty( $decoded['isGlobalStylesUserThemeJSON'] ) && isset( $decoded['styles'] ) && is_array( $decoded['styles'] ) ) {
                $user = $this->project_global_styles( $decoded['styles'] );
            }
        }
        $merged = \WP_Theme_JSON_Resolver::get_merged_data( 'custom' )->get_raw_data();
        return array(
            'state' => 'available',
            'theme_json' => true,
            'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
            'supported_paths' => $this->global_style_paths(),
            'user' => $user,
            'resolved' => $this->project_global_styles( isset( $merged['styles'] ) && is_array( $merged['styles'] ) ? $merged['styles'] : array() ),
        );
    }

    private function global_style_paths(): array {
        return array(
            'color.text', 'color.background', 'typography.fontFamily', 'typography.fontSize', 'typography.fontStyle', 'typography.fontWeight', 'typography.letterSpacing', 'typography.lineHeight', 'typography.textDecoration', 'typography.textTransform', 'spacing.blockGap',
            'elements.h1.color.text', 'elements.h1.typography', 'elements.h2.color.text', 'elements.h2.typography', 'elements.h3.color.text', 'elements.h3.typography',
            'elements.button.color.text', 'elements.button.color.background', 'elements.button.typography', 'elements.button.spacing.padding',
        );
    }

    private function project_global_styles( array $styles ): array {
        $out = array();
        foreach ( array( 'color', 'typography' ) as $group ) {
            if ( isset( $styles[ $group ] ) && is_array( $styles[ $group ] ) ) {
                $allowed = 'color' === $group ? array( 'text', 'background' ) : array( 'fontFamily', 'fontSize', 'fontStyle', 'fontWeight', 'letterSpacing', 'lineHeight', 'textDecoration', 'textTransform' );
                foreach ( $allowed as $key ) if ( array_key_exists( $key, $styles[ $group ] ) && ( is_string( $styles[ $group ][ $key ] ) || null === $styles[ $group ][ $key ] ) ) $out[ $group ][ $key ] = $styles[ $group ][ $key ];
            }
        }
        if ( isset( $styles['spacing'] ) && is_array( $styles['spacing'] ) && array_key_exists( 'blockGap', $styles['spacing'] ) && ( is_string( $styles['spacing']['blockGap'] ) || null === $styles['spacing']['blockGap'] ) ) $out['spacing']['blockGap'] = $styles['spacing']['blockGap'];
        foreach ( array( 'h1', 'h2', 'h3', 'button' ) as $element ) {
            if ( isset( $styles['elements'][ $element ] ) && is_array( $styles['elements'][ $element ] ) ) {
                $projected = $this->project_global_styles( $styles['elements'][ $element ] );
                unset( $projected['elements'] );
                if ( 'button' !== $element ) unset( $projected['spacing'] );
                if ( 'button' === $element && isset( $styles['elements'][ $element ]['spacing']['padding'] ) && is_array( $styles['elements'][ $element ]['spacing']['padding'] ) ) {
                    foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) if ( array_key_exists( $side, $styles['elements'][ $element ]['spacing']['padding'] ) && ( is_string( $styles['elements'][ $element ]['spacing']['padding'][ $side ] ) || null === $styles['elements'][ $element ]['spacing']['padding'][ $side ] ) ) $projected['spacing']['padding'][ $side ] = $styles['elements'][ $element ]['spacing']['padding'][ $side ];
                }
                if ( $projected ) $out['elements'][ $element ] = $projected;
            }
        }
        return $out;
    }

    private function validate_global_styles( array $styles ): array|\WP_Error {
        if ( ! $styles ) return array();
        if ( ! function_exists( 'wp_theme_has_theme_json' ) || ! wp_theme_has_theme_json() ) return $this->configuration_error( 'mqwc_global_styles_unsupported', __( 'The active theme does not expose WordPress Global Styles.', 'miraqlum-operator' ), 400 );
        if ( $this->canonicalize_global_styles( $this->project_global_styles( $styles ) ) !== $this->canonicalize_global_styles( $styles ) ) return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A Global Styles value is invalid.', 'miraqlum-operator' ), 400 );
        $walk = function ( array $value, string $path = '' ) use ( &$walk ) {
            foreach ( $value as $key => $item ) {
                $next = '' === $path ? (string) $key : $path . '.' . $key;
                if ( is_array( $item ) ) { $error = $walk( $item, $next ); if ( is_wp_error( $error ) ) return $error; continue; }
                if ( null === $item ) continue;
                if ( ! is_string( $item ) || strlen( $item ) > 160 || ! $this->valid_global_style_scalar( $next, $item ) ) return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A Global Styles value is invalid.', 'miraqlum-operator' ), 400 );
            }
            return true;
        };
        $valid = $walk( $styles );
        return is_wp_error( $valid ) ? $valid : $styles;
    }

    private function valid_global_style_scalar( string $path, string $value ): bool {
        if ( str_ends_with( $path, '.text' ) || str_ends_with( $path, '.background' ) ) return (bool) preg_match( '/^#[0-9a-fA-F]{6}$/', $value );
        if ( str_ends_with( $path, '.fontFamily' ) ) return (bool) preg_match( '/^[\p{L}\p{N} .,_\-"\']{1,120}$/u', $value );
        if ( str_ends_with( $path, '.fontWeight' ) ) return (bool) preg_match( '/^(?:normal|bold|lighter|bolder|[1-9]00)$/', $value );
        if ( str_ends_with( $path, '.fontStyle' ) ) return in_array( $value, array( 'normal', 'italic', 'oblique' ), true );
        if ( str_ends_with( $path, '.textTransform' ) ) return in_array( $value, array( 'none', 'capitalize', 'uppercase', 'lowercase' ), true );
        if ( str_ends_with( $path, '.textDecoration' ) ) return in_array( $value, array( 'none', 'underline', 'overline', 'line-through' ), true );
        if ( str_ends_with( $path, '.lineHeight' ) ) return (bool) preg_match( '/^(?:[0-9]+(?:\.[0-9]+)?|[0-9]+(?:\.[0-9]+)?(?:px|em|rem|%))$/', $value );
        return (bool) preg_match( '/^(?:0|[0-9]+(?:\.[0-9]+)?(?:px|em|rem|%|vw|vh))$/', $value );
    }

    private function merge_recursive_distinct( array $base, array $patch ): array {
        foreach ( $patch as $key => $value ) {
            if ( null === $value ) { unset( $base[ $key ] ); continue; }
            $base[ $key ] = is_array( $value ) ? $this->merge_recursive_distinct( isset( $base[ $key ] ) && is_array( $base[ $key ] ) ? $base[ $key ] : array(), $value ) : $value;
        }
        return $base;
    }

    private function canonicalize_global_styles( array $styles ): array {
        ksort( $styles );
        foreach ( $styles as $key => $value ) {
            if ( is_array( $value ) ) $styles[ $key ] = $this->canonicalize_global_styles( $value );
        }
        return $styles;
    }

    private function save_global_styles( array $styles ): bool|\WP_Error {
        $user_cpt = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), false );
        $full = array();
        if ( isset( $user_cpt['post_content'] ) ) {
            $decoded = json_decode( (string) $user_cpt['post_content'], true );
            if ( is_array( $decoded ) && ! empty( $decoded['isGlobalStylesUserThemeJSON'] ) && isset( $decoded['styles'] ) && is_array( $decoded['styles'] ) ) $full = $decoded['styles'];
        }
        $full = $this->strip_bounded_global_styles( $full );
        $full = $this->merge_recursive_distinct( $full, $styles );
        $id = \WP_Theme_JSON_Resolver::get_user_global_styles_post_id();
        if ( ! $id ) return $this->configuration_error( 'mqwc_global_configuration_save_failed', __( 'WordPress could not create the Global Styles record.', 'miraqlum-operator' ), 500 );
        $request = new \WP_REST_Request( 'POST', '/wp/v2/global-styles/' . $id );
        $request->set_param( 'id', $id );
        $request->set_param( 'styles', $full );
        $controller = new \WP_REST_Global_Styles_Controller();
        $permission = $controller->update_item_permissions_check( $request );
        if ( is_wp_error( $permission ) ) return $permission;
        $response = $controller->update_item( $request );
        if ( is_wp_error( $response ) ) return $response;
        \WP_Theme_JSON_Resolver::clean_cached_data();
        return true;
    }

    private function strip_bounded_global_styles( array $styles ): array {
        foreach ( array( 'text', 'background' ) as $key ) unset( $styles['color'][ $key ] );
        foreach ( array( 'fontFamily', 'fontSize', 'fontStyle', 'fontWeight', 'letterSpacing', 'lineHeight', 'textDecoration', 'textTransform' ) as $key ) unset( $styles['typography'][ $key ] );
        unset( $styles['spacing']['blockGap'] );
        foreach ( array( 'h1', 'h2', 'h3', 'button' ) as $element ) {
            foreach ( array( 'text', 'background' ) as $key ) unset( $styles['elements'][ $element ]['color'][ $key ] );
            foreach ( array( 'fontFamily', 'fontSize', 'fontStyle', 'fontWeight', 'letterSpacing', 'lineHeight', 'textDecoration', 'textTransform' ) as $key ) unset( $styles['elements'][ $element ]['typography'][ $key ] );
            if ( 'button' === $element ) foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) unset( $styles['elements'][ $element ]['spacing']['padding'][ $side ] );
        }
        return $this->remove_empty_arrays( $styles );
    }

    private function remove_empty_arrays( array $value ): array {
        foreach ( $value as $key => $item ) if ( is_array( $item ) ) { $item = $this->remove_empty_arrays( $item ); if ( $item ) $value[ $key ] = $item; else unset( $value[ $key ] ); }
        return $value;
    }

    private function validate_theme_setting_value( array $descriptor, mixed $value ): mixed {
        if ( 'bounded_typography_v1' === ( $descriptor['validation_profile'] ?? '' ) ) {
            return $this->validate_bounded_typography_value( (string) ( $descriptor['semantic'] ?? '' ), $value );
        }
        if ( 'bounded_color_v1' === ( $descriptor['validation_profile'] ?? '' ) ) {
            return $this->validate_bounded_color_value( $value );
        }
        $type = $descriptor['type'];
        if ( 'boolean' === $type ) {
            if ( ! is_bool( $value ) ) { return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A theme setting value is invalid.', 'miraqlum-operator' ), 400 ); }
        } elseif ( 'number' === $type ) {
            if ( ! is_int( $value ) && ! is_float( $value ) ) { return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A theme setting value is invalid.', 'miraqlum-operator' ), 400 ); }
        } elseif ( ! is_string( $value ) || strlen( $value ) > 500 ) {
            return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A theme setting value is invalid.', 'miraqlum-operator' ), 400 );
        }
        if ( $descriptor['choices'] && ! array_key_exists( (string) $value, $descriptor['choices'] ) ) {
            return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A theme setting choice is invalid.', 'miraqlum-operator' ), 400 );
        }
        $setting = $descriptor['setting'];
        $validity = $setting->validate( $value );
        if ( is_wp_error( $validity ) ) { return $validity; }
        $sanitized = $setting->sanitize( $value );
        if ( is_wp_error( $sanitized ) || null === $sanitized ) {
            return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A theme setting value is invalid.', 'miraqlum-operator' ), 400 );
        }
        return $sanitized;
    }

    /**
     * Return a semantic only for a registered one-level typography setting.
     * The active theme and WordPress still own registration and capability;
     * this profile only replaces a missing theme sanitizer with bounded input.
     */
    private function bounded_typography_semantic( string $setting_id ): string {
        if ( ! preg_match( '/^[A-Za-z0-9_-]{1,110}\[(font-family|font-weight|font-subset|font-size|font-size-unit|letter-spacing|letter-spacing-unit|line-height|line-height-unit|text-transform|text-decoration|font-style)\]$/', $setting_id, $match ) ) {
            return '';
        }
        return $match[1];
    }

    /**
     * Recognize only registered theme_mod settings whose native control and
     * identifier both describe a color. Some themes register grouped color
     * controls without propagating the parent sanitizer to every child
     * setting; this provider-neutral profile keeps those settings bounded.
     */
    private function bounded_color_semantic( string $setting_id, bool $color_control ): string {
        if ( ! $color_control || ! preg_match( '/(?:\[color\]|_color$|_(?:background|bg)(?:_color)?$)/i', $setting_id ) ) {
            return '';
        }
        return 'color';
    }

    /**
     * Accept CSS color scalars only. No functions, variables, URLs or other
     * executable CSS syntax can pass this bounded fallback.
     */
    private function validate_bounded_color_value( mixed $value ): string|\WP_Error {
        if ( ! is_string( $value ) ) {
            return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A color setting value is invalid.', 'miraqlum-operator' ), 400 );
        }
        $candidate = trim( $value );
        $valid = 1 === preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $candidate )
            || 'transparent' === strtolower( $candidate );
        if ( ! $valid ) {
            return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A color setting value is invalid.', 'miraqlum-operator' ), 400 );
        }
        return $candidate;
    }

    /**
     * Validate the small, provider-neutral typography vocabulary. Values are
     * stored as strings because Customizer themes commonly persist CSS scalar
     * values that way even when their initial default is false.
     */
    private function validate_bounded_typography_value( string $semantic, mixed $value ): string|\WP_Error {
        if ( ! is_string( $value ) && ! is_int( $value ) && ! is_float( $value ) ) {
            return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A typography setting value is invalid.', 'miraqlum-operator' ), 400 );
        }
        $candidate = trim( (string) $value );
        $valid = false;
        if ( 'font-family' === $semantic ) {
            $valid = 1 === preg_match( '/^[\p{L}\p{N} .,_-]{1,100}$/u', $candidate );
        } elseif ( 'font-weight' === $semantic ) {
            $valid = 1 === preg_match( '/^(?:normal|bold|lighter|bolder|[1-9]00)$/', $candidate );
        } elseif ( 'font-subset' === $semantic ) {
            $valid = in_array( $candidate, array( 'latin', 'latin-ext', 'cyrillic', 'cyrillic-ext', 'greek', 'greek-ext', 'vietnamese' ), true );
        } elseif ( in_array( $semantic, array( 'font-size-unit', 'letter-spacing-unit', 'line-height-unit' ), true ) ) {
            $valid = in_array( $candidate, array( 'px', 'em', 'rem', '%', 'vw', 'vh' ), true );
        } elseif ( 'text-transform' === $semantic ) {
            $valid = in_array( $candidate, array( 'none', 'capitalize', 'uppercase', 'lowercase', 'initial', 'inherit' ), true );
        } elseif ( 'text-decoration' === $semantic ) {
            $valid = in_array( $candidate, array( 'none', 'underline', 'overline', 'line-through', 'initial', 'inherit' ), true );
        } elseif ( 'font-style' === $semantic ) {
            $valid = in_array( $candidate, array( 'normal', 'italic', 'oblique', 'initial', 'inherit' ), true );
        } elseif ( in_array( $semantic, array( 'font-size', 'letter-spacing', 'line-height' ), true ) && is_numeric( $candidate ) ) {
            $number = (float) $candidate;
            $bounds = array( 'font-size' => array( 0, 300 ), 'letter-spacing' => array( -20, 100 ), 'line-height' => array( 0, 10 ) );
            $valid = is_finite( $number ) && $number >= $bounds[ $semantic ][0] && $number <= $bounds[ $semantic ][1] && 1 === preg_match( '/^-?(?:\d+|\d*\.\d+)$/', $candidate );
        }
        if ( ! $valid ) {
            return $this->configuration_error( 'mqwc_global_configuration_value_invalid', __( 'A typography setting value is invalid.', 'miraqlum-operator' ), 400 );
        }
        return $candidate;
    }

    private function rollback_configuration( array $core, array $theme, array $changed, array $styles = array(), array $layout = array() ): void {
        // Restore presentation components too when a later component fails.
        if ( in_array( 'sitewide_layout', $changed, true ) ) { $this->sitewide_layout->restore_snapshot( $layout ); }
        if ( in_array( 'global_styles', $changed, true ) ) { $this->save_global_styles( $styles ); }
        foreach ( $changed as $key ) {
            if ( str_starts_with( $key, 'core.' ) ) {
                $name = substr( $key, 5 );
                $option = array( 'title' => 'blogname', 'description' => 'blogdescription', 'site_icon' => 'site_icon', 'site_logo' => 'site_logo' )[ $name ];
                update_option( $option, $core[ $name ] );
            } elseif ( str_starts_with( $key, 'theme.' ) ) {
                $name = substr( $key, 6 );
                set_theme_mod( $name, $theme[ $name ] );
            }
        }
    }

    private function scalar_value( mixed $value, string $type ): string|int|float|bool|null {
        if ( 'boolean' === $type ) { return (bool) $value; }
        if ( 'number' === $type ) { return is_numeric( $value ) ? (float) $value : 0; }
        return null === $value ? null : (string) $value;
    }

    private function configuration_error( string $code, string $message, int $status ): \WP_Error {
        return new \WP_Error( $code, $message, array( 'status' => $status ) );
    }
}
