<?php
namespace MiraQlum\Operator;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Small standards-based Abilities surface used by the generic Gateway path.
 * WordPress owns schema validation and permission checks; the write callback
 * also enforces an exact expected-value precondition.
 */
class Abilities {
    public function register_hooks(): void {
        add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
        add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
    }

    public function register_category(): void {
        if ( function_exists( 'wp_register_ability_category' ) ) {
            wp_register_ability_category( 'miraqlum-site-settings', array(
                'label' => __( 'MiraQlum Site Settings', 'miraqlum-operator' ),
                'description' => __( 'Bounded, permission-checked site settings.', 'miraqlum-operator' ),
            ) );
            wp_register_ability_category( 'miraqlum-maintenance', array(
                'label' => __( 'MiraQlum Software Inventory', 'miraqlum-operator' ),
                'description' => __( 'Read-only WordPress software inventory, update offers, version history and diagnostics.', 'miraqlum-operator' ),
            ) );
            wp_register_ability_category( 'miraqlum-wordpress-doctor', array(
                'label' => __( 'MiraQlum WordPress Doctor', 'miraqlum-operator' ),
                'description' => __( 'Bounded WordPress-native environment, Site Health, and plugin requirement diagnosis.', 'miraqlum-operator' ),
            ) );
        }
    }

    public function register_abilities(): void {
        if ( ! function_exists( 'wp_register_ability' ) ) { return; }
        Native_Core_Contract::register_reader();
        $output = array(
            'type' => 'object',
            'properties' => array( 'value' => array( 'type' => 'string', 'maxLength' => 500 ) ),
            'required' => array( 'value' ),
            'additionalProperties' => false,
        );
        wp_register_ability( 'miraqlum/read-site-tagline', array(
            'label' => __( 'Read site tagline', 'miraqlum-operator' ),
            'description' => __( 'Returns the current WordPress site tagline.', 'miraqlum-operator' ),
            'category' => 'miraqlum-site-settings',
            'output_schema' => $output,
            'execute_callback' => fn() => array( 'value' => (string) get_option( 'blogdescription', '' ) ),
            'permission_callback' => fn() => current_user_can( 'manage_options' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
            ),
        ) );
        $value = array( 'type' => 'string', 'maxLength' => 500 );
        wp_register_ability( 'miraqlum/update-site-tagline', array(
            'label' => __( 'Update site tagline', 'miraqlum-operator' ),
            'description' => __( 'Updates the WordPress site tagline only when its current value matches the supplied expected value.', 'miraqlum-operator' ),
            'category' => 'miraqlum-site-settings',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'expected_value' => $value, 'desired_value' => $value ),
                'required' => array( 'expected_value', 'desired_value' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $output,
            'execute_callback' => array( $this, 'update_tagline' ),
            'permission_callback' => fn() => current_user_can( 'manage_options' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
                'miraqlum_execution' => array(
                    'version' => '1',
                    'verifier_ability' => 'miraqlum/read-site-tagline',
                    'desired_input_field' => 'desired_value',
                    'expected_input_field' => 'expected_value',
                    'output_value_field' => 'value',
                    'target_key' => 'wordpress_option:blogdescription',
                ),
            ),
        ) );

        $plugin_key = array(
            'type' => 'string',
            'minLength' => 1,
            'maxLength' => 200,
            'pattern' => '^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)?\\.php$',
        );
        $plugin_state = array(
            'type' => 'object',
            'properties' => array(
                'version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ) ),
            ),
            'required' => array( 'version', 'status' ),
            'additionalProperties' => false,
        );
        $plugin_state_output = array(
            'type' => 'object',
            'properties' => array( 'plugin' => $plugin_key, 'value' => $plugin_state ),
            'required' => array( 'plugin', 'value' ),
            'additionalProperties' => false,
        );
        wp_register_ability( 'miraqlum/read-plugin-state', array(
            'label' => __( 'Read exact plugin state', 'miraqlum-operator' ),
            'description' => __( 'Returns the installed version and activation status for one exact plugin basename.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'plugin' => $plugin_key ),
                'required' => array( 'plugin' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $plugin_state_output,
            'execute_callback' => array( $this, 'read_plugin_state' ),
            'permission_callback' => fn() => current_user_can( 'activate_plugins' ) || current_user_can( 'update_plugins' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
            ),
        ) );
        wp_register_ability( 'miraqlum/read-plugin-maintenance', array(
            'label' => __( 'Read plugin maintenance inventory', 'miraqlum-operator' ),
            'description' => __( 'Lists exact installed plugin basenames, versions, activation state, cached native update offers, and declared dependencies.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array(
                    'scope' => array( 'type' => 'string', 'enum' => array( 'installed' ) ),
                ),
                'required' => array( 'scope' ),
                'additionalProperties' => false,
            ),
            'output_schema' => array(
                'type' => 'object',
                'properties' => array(
                    'items' => array(
                        'type' => 'array',
                        'maxItems' => 500,
                        'items' => array(
                            'type' => 'object',
                            'properties' => array(
                                'plugin' => $plugin_key,
                                'name' => array( 'type' => 'string', 'maxLength' => 300 ),
                                'version' => array( 'type' => 'string', 'maxLength' => 80 ),
                                'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive', 'network-active' ) ),
                                'update_version' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 80 ),
                                'requires_plugins' => array( 'type' => 'array', 'maxItems' => 50, 'items' => array( 'type' => 'string', 'maxLength' => 100 ) ),
                            ),
                            'required' => array( 'plugin', 'name', 'version', 'status', 'update_version', 'requires_plugins' ),
                            'additionalProperties' => false,
                        ),
                    ),
                ),
                'required' => array( 'items' ),
                'additionalProperties' => false,
            ),
            'execute_callback' => array( $this, 'read_plugin_maintenance' ),
            'permission_callback' => fn() => current_user_can( 'activate_plugins' ) || current_user_can( 'update_plugins' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
            ),
        ) );
        wp_register_ability( 'miraqlum/read-plugin-versions', array(
            'label' => __( 'Read official WordPress.org plugin versions', 'miraqlum-operator' ),
            'description' => __( 'Returns bounded, strictly older official WordPress.org releases for one exact installed plugin. Package URLs are accepted only from the canonical WordPress.org download origin.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array(
                    'plugin' => $plugin_key,
                    'max_versions' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50 ),
                ),
                'required' => array( 'plugin' ),
                'additionalProperties' => false,
            ),
            'output_schema' => array(
                'type' => 'object',
                'properties' => array(
                    'plugin' => $plugin_key,
                    'slug' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 100 ),
                    'current_version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                    'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive' ) ),
                    'source' => array( 'type' => 'string', 'enum' => array( 'wordpress.org' ) ),
                    'versions' => array(
                        'type' => 'array',
                        'maxItems' => 50,
                        'items' => array(
                            'type' => 'object',
                            'properties' => array(
                                'version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                                'package_url' => array( 'type' => 'string', 'format' => 'uri', 'maxLength' => 500 ),
                            ),
                            'required' => array( 'version', 'package_url' ),
                            'additionalProperties' => false,
                        ),
                    ),
                ),
                'required' => array( 'plugin', 'slug', 'current_version', 'status', 'source', 'versions' ),
                'additionalProperties' => false,
            ),
            'execute_callback' => array( $this, 'read_plugin_versions' ),
            'permission_callback' => fn() => current_user_can( 'update_plugins' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
            ),
        ) );
        $plugin_slug = array(
            'type' => 'string',
            'minLength' => 1,
            'maxLength' => 100,
            'pattern' => '^[a-z0-9]+(?:-[a-z0-9]+)*$',
        );
        $lifecycle_state = array(
            'type' => 'object',
            'properties' => array(
                'source' => array( 'type' => 'string', 'enum' => array( 'wordpress.org' ) ),
                'official_version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'installed' => array( 'type' => 'boolean' ),
                'version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive', 'absent' ) ),
            ),
            'required' => array( 'source', 'official_version', 'installed', 'version', 'status' ),
            'additionalProperties' => false,
        );
        $lifecycle_output = array(
            'type' => 'object',
            'properties' => array(
                'slug' => $plugin_slug,
                'plugin' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 200 ),
                'value' => $lifecycle_state,
            ),
            'required' => array( 'slug', 'plugin', 'value' ),
            'additionalProperties' => false,
        );
        wp_register_ability( 'miraqlum/read-wordpress-org-plugin-lifecycle', array(
            'label' => __( 'Read WordPress.org plugin lifecycle state', 'miraqlum-operator' ),
            'description' => __( 'Resolves one exact official WordPress.org slug and returns whether it is installed, its exact version, and activation state. Use this for read-only installed-state inspection.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array( 'type' => 'object', 'properties' => array( 'slug' => $plugin_slug ), 'required' => array( 'slug' ), 'additionalProperties' => false ),
            'output_schema' => $lifecycle_output,
            'execute_callback' => array( $this, 'read_wordpress_org_plugin_lifecycle' ),
            'permission_callback' => fn() => current_user_can( 'activate_plugins' ) || current_user_can( 'delete_plugins' ),
            'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
        ) );
        $theme_slug = array(
            'type' => 'string',
            'minLength' => 1,
            'maxLength' => 100,
            'pattern' => '^[a-z0-9]+(?:-[a-z0-9]+)*$',
        );
        $theme_lifecycle_state = array(
            'type' => 'object',
            'properties' => array(
                'source' => array( 'type' => 'string', 'enum' => array( 'wordpress.org' ) ),
                'official_version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'installed' => array( 'type' => 'boolean' ),
                'version' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 80 ),
                'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive', 'absent' ) ),
            ),
            'required' => array( 'source', 'official_version', 'installed', 'version', 'status' ),
            'additionalProperties' => false,
        );
        $theme_lifecycle_output = array(
            'type' => 'object',
            'properties' => array( 'slug' => $theme_slug, 'value' => $theme_lifecycle_state ),
            'required' => array( 'slug', 'value' ),
            'additionalProperties' => false,
        );
        wp_register_ability( 'miraqlum/read-wordpress-org-theme-lifecycle', array(
            'label' => __( 'Read WordPress.org theme lifecycle state', 'miraqlum-operator' ),
            'description' => __( 'Resolves one exact official WordPress.org theme slug and returns its authoritative installed version and activation state.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array( 'type' => 'object', 'properties' => array( 'slug' => $theme_slug ), 'required' => array( 'slug' ), 'additionalProperties' => false ),
            'output_schema' => $theme_lifecycle_output,
            'execute_callback' => array( $this, 'read_wordpress_org_theme_lifecycle' ),
            'permission_callback' => fn() => current_user_can( 'update_themes' ) || current_user_can( 'switch_themes' ),
            'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
        ) );
        $health_check = array(
            'type' => 'string',
            'enum' => array( 'php_version', 'scheduled_events', 'rest_availability', 'https_status', 'loopback_requests', 'page_cache', 'front_page_reachability', 'admin_reachability' ),
        );
        wp_register_ability( 'miraqlum/read-wordpress-doctor', array(
            'label' => __( 'Read WordPress Doctor evidence', 'miraqlum-operator' ),
            'description' => __( 'Returns fresh, sanitized WordPress runtime evidence and selected native Site Health results. Omit plugin for general site health. For plugin compatibility, supply an installed WordPress plugin basename or an unambiguous basename without the .php suffix; the site resolves it to its authoritative installed identity. This read does not repair, activate, update, or reconfigure the site.', 'miraqlum-operator' ),
            'category' => 'miraqlum-wordpress-doctor',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array(
                    'plugin' => array( 'type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'pattern' => '^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)?(?:\\.php)?$' ),
                    'checks' => array( 'type' => 'array', 'minItems' => 1, 'maxItems' => 8, 'uniqueItems' => true, 'items' => $health_check ),
                ),
                'required' => array( 'checks' ),
                'additionalProperties' => false,
            ),
            'output_schema' => array(
                'type' => 'object',
                'properties' => array(
                    'observed_at' => array( 'type' => 'string', 'format' => 'date-time' ),
                    'provenance' => array( 'type' => 'string', 'enum' => array( 'wordpress_runtime_direct' ) ),
                    'wordpress_version' => array( 'type' => 'string', 'maxLength' => 80 ),
                    'php_version' => array( 'type' => 'string', 'maxLength' => 80 ),
                    'is_multisite' => array( 'type' => 'boolean' ),
                    'checks' => array( 'type' => 'array', 'maxItems' => 8, 'items' => array(
                        'type' => 'object',
                        'properties' => array(
                            'test' => array( 'type' => 'string', 'maxLength' => 80 ),
                            'state' => array( 'type' => 'string', 'enum' => array( 'available', 'unknown' ) ),
                            'status' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 40 ),
                            'label' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 300 ),
                            'error_code' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 100 ),
                            'evidence_source' => array( 'type' => 'string', 'enum' => array( 'wordpress_native_site_health', 'same_site_unauthenticated_http' ) ),
                            'http_status' => array( 'type' => array( 'integer', 'null' ), 'minimum' => 100, 'maximum' => 599 ),
                            'redirect_path' => array( 'type' => array( 'string', 'null' ), 'maxLength' => 300 ),
                        ),
                        'required' => array( 'test', 'state', 'status', 'label', 'error_code', 'evidence_source', 'http_status', 'redirect_path' ),
                        'additionalProperties' => false,
                    ) ),
                    'plugin' => array( 'type' => array( 'object', 'null' ), 'properties' => array(
                        'plugin' => array( 'type' => 'string', 'maxLength' => 200 ),
                        'name' => array( 'type' => 'string', 'maxLength' => 300 ),
                        'version' => array( 'type' => 'string', 'maxLength' => 80 ),
                        'status' => array( 'type' => 'string', 'enum' => array( 'active', 'inactive', 'network-active' ) ),
                        'requires_php' => array( 'type' => 'string', 'maxLength' => 80 ),
                        'requires_wp' => array( 'type' => 'string', 'maxLength' => 80 ),
                        'requires_plugins' => array( 'type' => 'array', 'maxItems' => 50, 'items' => array( 'type' => 'string', 'maxLength' => 100 ) ),
                        'installed_requirements_met' => array( 'type' => 'boolean' ),
                        'installed_requirement_error_codes' => array( 'type' => 'array', 'maxItems' => 10, 'items' => array( 'type' => 'string', 'maxLength' => 100 ) ),
                        'update_offer' => array( 'type' => array( 'object', 'null' ), 'properties' => array(
                            'version' => array( 'type' => 'string', 'maxLength' => 80 ),
                            'requires_php' => array( 'type' => 'string', 'maxLength' => 80 ),
                            'requires_wp' => array( 'type' => 'string', 'maxLength' => 80 ),
                            'php_compatible' => array( 'type' => 'boolean' ),
                            'wp_compatible' => array( 'type' => 'boolean' ),
                        ), 'required' => array( 'version', 'requires_php', 'requires_wp', 'php_compatible', 'wp_compatible' ), 'additionalProperties' => false ),
                    ), 'required' => array( 'plugin', 'name', 'version', 'status', 'requires_php', 'requires_wp', 'requires_plugins', 'installed_requirements_met', 'installed_requirement_error_codes', 'update_offer' ), 'additionalProperties' => false ),
                ),
                'required' => array( 'observed_at', 'provenance', 'wordpress_version', 'php_version', 'is_multisite', 'checks', 'plugin' ),
                'additionalProperties' => false,
            ),
            'execute_callback' => array( $this, 'read_wordpress_doctor' ),
            'permission_callback' => fn() => current_user_can( 'manage_options' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
            ),
        ) );
    }

    public function read_wordpress_doctor( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['checks'] ) || ! is_array( $input['checks'] ) ) {
            return $this->maintenance_error( 'miraqlum_doctor_input_invalid', __( 'A bounded check list is required.', 'miraqlum-operator' ), 400 );
        }
        $allowed = array( 'php_version', 'scheduled_events', 'rest_availability', 'https_status', 'loopback_requests', 'page_cache', 'front_page_reachability', 'admin_reachability' );
        $checks = array_values( array_unique( array_map( 'sanitize_key', $input['checks'] ) ) );
        if ( ! $checks || count( $checks ) > count( $allowed ) || array_diff( $checks, $allowed ) ) {
            return $this->maintenance_error( 'miraqlum_doctor_checks_invalid', __( 'One or more requested WordPress Site Health checks are not supported by this bounded diagnostic.', 'miraqlum-operator' ), 400 );
        }

        $plugin = null;
        if ( isset( $input['plugin'] ) ) {
            $plugin = $this->doctor_plugin_evidence( (string) $input['plugin'] );
            if ( is_wp_error( $plugin ) ) { return $plugin; }
        }
        return array(
            'observed_at' => gmdate( 'c' ),
            'provenance' => 'wordpress_runtime_direct',
            'wordpress_version' => (string) get_bloginfo( 'version' ),
            'php_version' => PHP_VERSION,
            'is_multisite' => is_multisite(),
            'checks' => $this->doctor_site_health_checks( $checks ),
            'plugin' => $plugin,
        );
    }

    private function doctor_plugin_evidence( string $plugin ): array|\WP_Error {
        $this->load_plugin_api();
        if ( ! preg_match( '#^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)?(?:\\.php)?$#', $plugin ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_basename_invalid', __( 'The plugin basename is invalid.', 'miraqlum-operator' ), 400 );
        }
        $plugins = get_plugins();
        $plugin = $this->resolve_installed_plugin_basename( $plugin, $plugins );
        if ( is_wp_error( $plugin ) ) { return $plugin; }
        if ( ! function_exists( 'validate_plugin_requirements' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
        $validation = validate_plugin_requirements( $plugin );
        $codes = is_wp_error( $validation ) ? array_values( array_map( 'sanitize_key', $validation->get_error_codes() ) ) : array();
        $updates = get_site_transient( 'update_plugins' );
        $offer = is_object( $updates ) && isset( $updates->response[ $plugin ] ) && is_object( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : null;
        $offer_php = $offer && isset( $offer->requires_php ) ? (string) $offer->requires_php : '';
        $offer_wp = $offer && isset( $offer->requires ) ? (string) $offer->requires : '';
        $data = $plugins[ $plugin ];
        $requires_plugins = isset( $data['RequiresPlugins'] ) && is_string( $data['RequiresPlugins'] )
            ? array_values( array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', $data['RequiresPlugins'] ) ) ) ) ) : array();
        return array(
            'plugin' => $plugin,
            'name' => isset( $data['Name'] ) ? wp_strip_all_tags( (string) $data['Name'] ) : $plugin,
            'version' => isset( $data['Version'] ) ? (string) $data['Version'] : '',
            'status' => $this->plugin_status( $plugin ),
            'requires_php' => isset( $data['RequiresPHP'] ) ? (string) $data['RequiresPHP'] : '',
            'requires_wp' => isset( $data['RequiresWP'] ) ? (string) $data['RequiresWP'] : '',
            'requires_plugins' => $requires_plugins,
            'installed_requirements_met' => true === $validation,
            'installed_requirement_error_codes' => $codes,
            'update_offer' => $offer ? array(
                'version' => isset( $offer->new_version ) ? (string) $offer->new_version : '',
                'requires_php' => $offer_php,
                'requires_wp' => $offer_wp,
                'php_compatible' => '' === $offer_php || version_compare( PHP_VERSION, $offer_php, '>=' ),
                'wp_compatible' => '' === $offer_wp || version_compare( (string) get_bloginfo( 'version' ), $offer_wp, '>=' ),
            ) : null,
        );
    }

    /**
     * Resolve only against the current site's authoritative installed-plugin inventory.
     * Exact native basenames win. Suffix-free directory/file forms must identify one
     * installed plugin, otherwise the request fails closed.
     *
     * @param array<string,array<string,mixed>> $plugins
     */
    private function resolve_installed_plugin_basename( string $requested, array $plugins ): string|\WP_Error {
        if ( isset( $plugins[ $requested ] ) ) { return $requested; }
        $matches = array();
        foreach ( array_keys( $plugins ) as $basename ) {
            if ( ! is_string( $basename ) || ! preg_match( '#^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)?\\.php$#', $basename ) ) { continue; }
            $without_suffix = substr( $basename, 0, -4 );
            $directory = dirname( $basename );
            $file_stem = pathinfo( $basename, PATHINFO_FILENAME );
            if ( $requested === $without_suffix || ( '.' !== $directory && $requested === $directory ) || $requested === $file_stem ) {
                $matches[] = $basename;
            }
        }
        $matches = array_values( array_unique( $matches ) );
        if ( 1 === count( $matches ) ) { return $matches[0]; }
        if ( count( $matches ) > 1 ) {
            return $this->maintenance_error( 'miraqlum_plugin_identity_ambiguous', __( 'The plugin identifier matches more than one installed plugin. Use the exact native plugin basename.', 'miraqlum-operator' ), 409 );
        }
        return $this->maintenance_error( 'miraqlum_plugin_not_installed', __( 'The requested plugin is not installed on this site.', 'miraqlum-operator' ), 404 );
    }

    private function doctor_site_health_checks( array $checks ): array {
        require_once ABSPATH . 'wp-admin/includes/class-wp-site-health.php';
        $health = new \WP_Site_Health();
        $methods = array(
            'php_version' => 'get_test_php_version',
            'scheduled_events' => 'get_test_scheduled_events',
            'rest_availability' => 'get_test_rest_availability',
            'https_status' => 'get_test_https_status',
            'loopback_requests' => 'get_test_loopback_requests',
            'page_cache' => 'get_test_page_cache',
        );
        $out = array();
        foreach ( $checks as $check ) {
            if ( 'front_page_reachability' === $check || 'admin_reachability' === $check ) {
                $out[] = $this->doctor_same_site_reachability( $check );
                continue;
            }
            try {
                $method = $methods[ $check ];
                $result = is_callable( array( $health, $method ) ) ? $health->{$method}() : null;
                $out[] = array(
                    'test' => $check,
                    'state' => is_array( $result ) ? 'available' : 'unknown',
                    'status' => is_array( $result ) && isset( $result['status'] ) ? sanitize_key( (string) $result['status'] ) : null,
                    'label' => is_array( $result ) && isset( $result['label'] ) ? substr( wp_strip_all_tags( (string) $result['label'] ), 0, 300 ) : null,
                    'error_code' => is_array( $result ) ? null : 'native_test_unavailable',
                    'evidence_source' => 'wordpress_native_site_health',
                    'http_status' => null,
                    'redirect_path' => null,
                );
            } catch ( \Throwable $error ) {
                $out[] = array( 'test' => $check, 'state' => 'unknown', 'status' => null, 'label' => null, 'error_code' => 'native_test_failed', 'evidence_source' => 'wordpress_native_site_health', 'http_status' => null, 'redirect_path' => null );
            }
        }
        return $out;
    }

    /**
     * Read a bounded, unauthenticated same-site HTTP observation. This is not an
     * authenticated admin-session test and never retains a response body.
     */
    private function doctor_same_site_reachability( string $check ): array {
        $target = 'admin_reachability' === $check ? admin_url( '/' ) : home_url( '/' );
        $home = wp_parse_url( home_url( '/' ) );
        $parsed = wp_parse_url( $target );
        $base = array(
            'test' => $check,
            'state' => 'unknown',
            'status' => null,
            'label' => null,
            'error_code' => null,
            'evidence_source' => 'same_site_unauthenticated_http',
            'http_status' => null,
            'redirect_path' => null,
        );
        if ( ! is_array( $home ) || ! is_array( $parsed ) || ! isset( $home['scheme'], $home['host'], $parsed['scheme'], $parsed['host'] )
            || ! in_array( strtolower( (string) $parsed['scheme'] ), array( 'http', 'https' ), true )
            || strtolower( (string) $home['scheme'] ) !== strtolower( (string) $parsed['scheme'] )
            || strtolower( (string) $home['host'] ) !== strtolower( (string) $parsed['host'] )
            || (int) ( $home['port'] ?? 0 ) !== (int) ( $parsed['port'] ?? 0 ) ) {
            $base['error_code'] = 'same_site_target_invalid';
            return $base;
        }
        $response = wp_safe_remote_get( $target, array(
            'timeout' => 5,
            'redirection' => 0,
            'reject_unsafe_urls' => true,
            'limit_response_size' => 1024,
            'headers' => array( 'Accept' => 'text/html', 'Cache-Control' => 'no-cache' ),
            'user-agent' => 'MiraQlum-WordPress-Doctor/' . VERSION,
        ) );
        if ( is_wp_error( $response ) ) {
            $base['error_code'] = sanitize_key( (string) $response->get_error_code() ) ?: 'same_site_http_failed';
            return $base;
        }
        $code = (int) wp_remote_retrieve_response_code( $response );
        if ( $code < 100 || $code > 599 ) {
            $base['error_code'] = 'same_site_http_status_invalid';
            return $base;
        }
        $base['state'] = 'available';
        $base['http_status'] = $code;
        $base['status'] = $code >= 500 ? 'server_error' : ( $code >= 400 ? 'client_error' : ( $code >= 300 ? 'redirect' : 'reachable' ) );
        $base['label'] = 'admin_reachability' === $check ? __( 'Unauthenticated WordPress admin endpoint observation', 'miraqlum-operator' ) : __( 'Unauthenticated front page observation', 'miraqlum-operator' );
        $location = wp_remote_retrieve_header( $response, 'location' );
        if ( is_string( $location ) && '' !== $location ) {
            $redirect = wp_parse_url( $location );
            if ( is_array( $redirect ) && ( ! isset( $redirect['host'] ) || strtolower( (string) $redirect['host'] ) === strtolower( (string) $home['host'] ) ) ) {
                $path = isset( $redirect['path'] ) ? (string) $redirect['path'] : '/';
                $base['redirect_path'] = substr( '/' . ltrim( $path, '/' ), 0, 300 );
            } else {
                $base['error_code'] = 'external_redirect_not_followed';
            }
        }
        return $base;
    }

    public function update_tagline( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['expected_value'], $input['desired_value'] ) ) {
            return new \WP_Error( 'miraqlum_tagline_input_invalid', __( 'Both expected and desired values are required.', 'miraqlum-operator' ) );
        }
        $current = (string) get_option( 'blogdescription', '' );
        if ( ! hash_equals( $current, (string) $input['expected_value'] ) ) {
            return new \WP_Error( 'miraqlum_tagline_precondition_mismatch', __( 'The site tagline changed after planning.', 'miraqlum-operator' ), array( 'status' => 409 ) );
        }
        $desired = sanitize_text_field( (string) $input['desired_value'] );
        if ( strlen( $desired ) > 500 ) {
            return new \WP_Error( 'miraqlum_tagline_value_invalid', __( 'The site tagline is too long.', 'miraqlum-operator' ), array( 'status' => 400 ) );
        }
        if ( $current !== $desired ) { update_option( 'blogdescription', $desired ); }
        return array( 'value' => (string) get_option( 'blogdescription', '' ) );
    }

    public function read_plugin_state( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['plugin'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'An exact plugin basename is required.', 'miraqlum-operator' ), 400 );
        }
        return $this->plugin_state( (string) $input['plugin'] );
    }

    public function read_plugin_maintenance( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || 'installed' !== ( $input['scope'] ?? null ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_inventory_scope_invalid', __( 'The installed plugin inventory scope is required.', 'miraqlum-operator' ), 400 );
        }
        $this->load_plugin_api();
        $updates = get_site_transient( 'update_plugins' );
        $offers = is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) ? $updates->response : array();
        $items = array();
        foreach ( get_plugins() as $plugin => $data ) {
            $requires = isset( $data['RequiresPlugins'] ) && is_string( $data['RequiresPlugins'] )
                ? array_values( array_filter( array_map( 'sanitize_key', array_map( 'trim', explode( ',', $data['RequiresPlugins'] ) ) ) ) )
                : array();
            $items[] = array(
                'plugin' => $plugin,
                'name' => isset( $data['Name'] ) ? wp_strip_all_tags( (string) $data['Name'] ) : $plugin,
                'version' => isset( $data['Version'] ) ? (string) $data['Version'] : '',
                'status' => $this->plugin_status( $plugin ),
                'update_version' => isset( $offers[ $plugin ]->new_version ) ? (string) $offers[ $plugin ]->new_version : null,
                'requires_plugins' => $requires,
            );
        }
        usort( $items, fn( array $left, array $right ): int => strcmp( $left['plugin'], $right['plugin'] ) );
        return array( 'items' => $items );
    }

    public function read_plugin_versions( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['plugin'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'An exact plugin basename is required.', 'miraqlum-operator' ), 400 );
        }
        $plugin = (string) $input['plugin'];
        $state = $this->plugin_state( $plugin );
        if ( is_wp_error( $state ) ) { return $state; }
        $limit = isset( $input['max_versions'] ) ? (int) $input['max_versions'] : 20;
        if ( $limit < 1 || $limit > 50 ) {
            return $this->maintenance_error( 'miraqlum_plugin_version_limit_invalid', __( 'The requested version list limit is outside the supported range.', 'miraqlum-operator' ), 400 );
        }
        $history = $this->official_wordpress_org_plugin_history( $plugin );
        if ( is_wp_error( $history ) ) { return $history; }
        $versions = array();
        foreach ( $history['versions'] as $version => $package_url ) {
            if ( version_compare( $version, $state['value']['version'], '<' ) ) {
                $versions[] = array( 'version' => $version, 'package_url' => $package_url );
            }
        }
        usort( $versions, fn( array $left, array $right ): int => version_compare( $right['version'], $left['version'] ) );
        return array(
            'plugin' => $plugin,
            'slug' => $history['slug'],
            'current_version' => $state['value']['version'],
            'status' => $state['value']['status'],
            'source' => 'wordpress.org',
            'versions' => array_slice( $versions, 0, $limit ),
        );
    }

    public function read_wordpress_org_plugin_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_slug_required', __( 'An exact WordPress.org plugin slug is required.', 'miraqlum-operator' ), 400 );
        }
        return $this->wordpress_org_plugin_lifecycle_state( (string) $input['slug'] );
    }

    public function read_wordpress_org_theme_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'] ) ) {
            return $this->maintenance_error( 'miraqlum_theme_slug_required', __( 'An exact WordPress.org theme slug is required.', 'miraqlum-operator' ), 400 );
        }
        return $this->wordpress_org_theme_lifecycle_state( (string) $input['slug'] );
    }

    private function wordpress_org_theme_lifecycle_state( string $slug ): array|\WP_Error {
        $official = $this->official_wordpress_org_theme_information( $slug );
        if ( is_wp_error( $official ) ) { return $official; }
        $theme = wp_get_theme( $slug );
        if ( ! $theme->exists() ) {
            return array( 'slug' => $slug, 'value' => array( 'source' => 'wordpress.org', 'official_version' => $official['version'], 'installed' => false, 'version' => 'absent', 'status' => 'absent' ) );
        }
        return array( 'slug' => $slug, 'value' => array(
            'source' => 'wordpress.org',
            'official_version' => $official['version'],
            'installed' => true,
            'version' => (string) $theme->get( 'Version' ),
            'status' => hash_equals( (string) get_stylesheet(), $slug ) ? 'active' : 'inactive',
        ) );
    }

    private function official_wordpress_org_theme_information( string $slug ): array|\WP_Error {
        if ( sanitize_key( $slug ) !== $slug || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
            return $this->maintenance_error( 'miraqlum_theme_slug_invalid', __( 'The WordPress.org theme slug is invalid.', 'miraqlum-operator' ), 400 );
        }
        // REST does not load the admin library that defines themes_api().
        // No installer-page renderer is needed for this read-only native API call.
        require_once ABSPATH . 'wp-admin/includes/theme.php';
        $api = themes_api( 'theme_information', array( 'slug' => $slug, 'fields' => array( 'description' => false, 'sections' => false, 'rating' => false, 'ratings' => false, 'reviews_url' => false ) ) );
        if ( is_wp_error( $api ) ) { return $api; }
        if ( ! is_object( $api ) || ! isset( $api->slug, $api->version, $api->download_link ) || ! hash_equals( $slug, (string) $api->slug ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_theme_identity_unverified', __( 'WordPress.org did not return an exact theme identity.', 'miraqlum-operator' ), 409 );
        }
        $version = (string) $api->version;
        $package = (string) $api->download_link;
        $parsed = wp_parse_url( $package );
        $expected_suffix = '/theme/' . $slug . '.' . $version . '.zip';
        if ( ! is_array( $parsed ) || 'https' !== strtolower( (string) ( $parsed['scheme'] ?? '' ) )
            || 'downloads.wordpress.org' !== strtolower( (string) ( $parsed['host'] ?? '' ) )
            || $expected_suffix !== (string) ( $parsed['path'] ?? '' ) || ! empty( $parsed['user'] ) || ! empty( $parsed['pass'] ) || ! empty( $parsed['port'] ) || ! empty( $parsed['query'] ) || ! empty( $parsed['fragment'] ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_theme_package_unverified', __( 'The WordPress.org theme package URL is not canonical.', 'miraqlum-operator' ), 409 );
        }
        return array( 'slug' => $slug, 'version' => $version, 'package' => $package );
    }



    private function wordpress_org_plugin_lifecycle_state( string $slug ): array|\WP_Error {
        $official = $this->official_wordpress_org_plugin_information( $slug );
        if ( is_wp_error( $official ) ) { return $official; }
        $plugin = $this->installed_plugin_for_wordpress_org_slug( $slug );
        if ( is_wp_error( $plugin ) ) { return $plugin; }
        if ( null === $plugin ) {
            return array( 'slug' => $slug, 'plugin' => null, 'value' => array( 'source' => 'wordpress.org', 'official_version' => $official['version'], 'installed' => false, 'version' => 'absent', 'status' => 'absent' ) );
        }
        $state = $this->plugin_state( $plugin );
        if ( is_wp_error( $state ) ) { return $state; }
        return array( 'slug' => $slug, 'plugin' => $plugin, 'value' => array( 'source' => 'wordpress.org', 'official_version' => $official['version'], 'installed' => true, 'version' => $state['value']['version'], 'status' => $state['value']['status'] ) );
    }

    private function official_wordpress_org_plugin_information( string $slug ): array|\WP_Error {
        if ( sanitize_key( $slug ) !== $slug || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_slug_invalid', __( 'The WordPress.org plugin slug is invalid.', 'miraqlum-operator' ), 400 );
        }
        $this->load_plugin_api();
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        $api = plugins_api( 'plugin_information', array( 'slug' => $slug, 'fields' => array( 'short_description' => false, 'description' => false, 'sections' => false, 'versions' => false ) ) );
        if ( is_wp_error( $api ) ) { return $api; }
        if ( ! is_object( $api ) || ! isset( $api->slug, $api->version, $api->download_link ) || ! hash_equals( $slug, (string) $api->slug ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'WordPress.org did not return an exact plugin identity.', 'miraqlum-operator' ), 409 );
        }
        $version = (string) $api->version;
        $package = (string) $api->download_link;
        if ( ! $this->is_canonical_wordpress_org_package( $package, $slug, $version ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_package_unverified', __( 'The WordPress.org package URL is not canonical.', 'miraqlum-operator' ), 409 );
        }
        return array( 'slug' => $slug, 'version' => $version, 'package' => $package );
    }

    private function installed_plugin_for_wordpress_org_slug( string $slug ): string|\WP_Error|null {
        $this->load_plugin_api();
        $updates = get_site_transient( 'update_plugins' );
        $candidates = array();
        $unverified = false;
        foreach ( get_plugins() as $plugin => $data ) {
            $directory = dirname( $plugin );
            if ( '.' !== $directory && $slug !== $directory ) { continue; }
            $entry = is_object( $updates ) && isset( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : ( is_object( $updates ) && isset( $updates->no_update[ $plugin ] ) ? $updates->no_update[ $plugin ] : null );
            $entry_slug = is_object( $entry ) && isset( $entry->slug ) ? (string) $entry->slug : '';
            if ( $slug === $entry_slug ) { $candidates[] = $plugin; }
            elseif ( $slug === $directory ) { $unverified = true; }
            // A single file in the plugins folder matters only when its own name points to this plugin.
            elseif ( '' === $entry_slug && in_array( $slug, array( basename( $plugin, '.php' ), sanitize_title( $data['Name'] ), $data['TextDomain'] ), true ) ) { $unverified = true; }
        }
        $candidates = array_values( array_unique( $candidates ) );
        if ( count( $candidates ) > 1 ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_ambiguous', __( 'More than one installed plugin matches the WordPress.org slug.', 'miraqlum-operator' ), 409 );
        }
        if ( $unverified ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'The installed plugin cannot be bound unambiguously to a WordPress.org slug.', 'miraqlum-operator' ), 409 );
        }
        return $candidates[0] ?? null;
    }

    private function official_wordpress_org_plugin_history( string $plugin ): array|\WP_Error {
        $this->load_plugin_api();
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        $plugins = get_plugins();
        if ( ! isset( $plugins[ $plugin ] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_not_installed', __( 'The exact plugin is not installed.', 'miraqlum-operator' ), 404 );
        }
        $updates = get_site_transient( 'update_plugins' );
        $offer = is_object( $updates ) && isset( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : null;
        if ( ! is_object( $offer ) && is_object( $updates ) && isset( $updates->no_update[ $plugin ] ) ) {
            $offer = $updates->no_update[ $plugin ];
        }
        $slug = is_object( $offer ) && isset( $offer->slug ) ? (string) $offer->slug : '';
        $directory = dirname( $plugin );
        if ( '' === $slug || sanitize_key( $slug ) !== $slug || ( '.' !== $directory && ( false !== strpos( $directory, '/' ) || ! hash_equals( $directory, $slug ) ) ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'The installed plugin cannot be bound unambiguously to a WordPress.org slug.', 'miraqlum-operator' ), 409 );
        }
        $update_uri = isset( $plugins[ $plugin ]['UpdateURI'] ) ? trim( (string) $plugins[ $plugin ]['UpdateURI'] ) : '';
        if ( '' !== $update_uri ) {
            $uri = wp_parse_url( $update_uri );
            $expected_path = '/plugins/' . $slug . '/';
            if ( ! is_array( $uri ) || 'https' !== ( $uri['scheme'] ?? '' ) || 'wordpress.org' !== strtolower( (string) ( $uri['host'] ?? '' ) ) || $expected_path !== trailingslashit( (string) ( $uri['path'] ?? '' ) ) ) {
                return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'The installed plugin declares a non-WordPress.org update identity.', 'miraqlum-operator' ), 409 );
            }
        }
        $api = plugins_api( 'plugin_information', array(
            'slug' => $slug,
            'fields' => array(
                'short_description' => false,
                'description' => false,
                'sections' => false,
                'versions' => true,
            ),
        ) );
        if ( is_wp_error( $api ) ) { return $api; }
        if ( ! is_object( $api ) || ! isset( $api->slug, $api->versions ) || ! hash_equals( $slug, (string) $api->slug ) || ! is_array( $api->versions ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_unverified', __( 'WordPress.org did not return an exact release history for the installed plugin.', 'miraqlum-operator' ), 409 );
        }
        $versions = array();
        foreach ( $api->versions as $version => $package_url ) {
            $version = (string) $version;
            $package_url = (string) $package_url;
            if ( ! preg_match( '/^[0-9][0-9A-Za-z._+-]{0,79}$/', $version ) || ! $this->is_canonical_wordpress_org_package( $package_url, $slug, $version ) ) { continue; }
            $versions[ $version ] = $package_url;
        }
        if ( ! isset( $versions[ (string) $plugins[ $plugin ]['Version'] ] ) ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_current_version_unverified', __( 'The installed version is not present in the verified WordPress.org release history.', 'miraqlum-operator' ), 409 );
        }
        return array( 'slug' => $slug, 'versions' => $versions );
    }

    private function is_canonical_wordpress_org_package( string $url, string $slug, string $version ): bool {
        $parts = wp_parse_url( $url );
        return is_array( $parts )
            && 'https' === ( $parts['scheme'] ?? '' )
            && 'downloads.wordpress.org' === strtolower( (string) ( $parts['host'] ?? '' ) )
            && ! array_intersect( array( 'port', 'user', 'pass', 'query', 'fragment' ), array_keys( $parts ) )
            && '/plugin/' . $slug . '.' . $version . '.zip' === ( $parts['path'] ?? '' );
    }

    private function plugin_state( string $plugin ): array|\WP_Error {
        $this->load_plugin_api();
        if ( ! preg_match( '#^[A-Za-z0-9._-]+(?:/[A-Za-z0-9._-]+)?\\.php$#', $plugin ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_basename_invalid', __( 'The plugin basename is invalid.', 'miraqlum-operator' ), 400 );
        }
        $plugins = get_plugins();
        if ( ! isset( $plugins[ $plugin ] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_not_installed', __( 'The exact plugin is not installed.', 'miraqlum-operator' ), 404 );
        }
        $status = $this->plugin_status( $plugin );
        if ( 'network-active' === $status ) {
            return $this->maintenance_error( 'miraqlum_plugin_network_scope_unsupported', __( 'Network-active plugin maintenance requires an explicit network-scoped contract.', 'miraqlum-operator' ), 409 );
        }
        return array( 'plugin' => $plugin, 'value' => array( 'version' => (string) $plugins[ $plugin ]['Version'], 'status' => $status ) );
    }

    private function plugin_status( string $plugin ): string {
        if ( is_multisite() && is_plugin_active_for_network( $plugin ) ) { return 'network-active'; }
        return is_plugin_active( $plugin ) ? 'active' : 'inactive';
    }

    private function load_plugin_api(): void {
        if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
            // These native functions are not loaded by ordinary REST bootstrap.
            // Callers immediately use them for exact installed-target inspection.
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
    }

    private function maintenance_error( string $code, string $message, int $status ): \WP_Error {
        return new \WP_Error( $code, $message, array( 'status' => $status ) );
    }
}

