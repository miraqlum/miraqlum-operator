<?php
namespace MiraQlum\WPConnector;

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
                'label' => __( 'MiraQlum Maintenance', 'miraqlum-operator' ),
                'description' => __( 'Permission-checked WordPress maintenance using native plugin and theme lifecycle APIs.', 'miraqlum-operator' ),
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
        wp_register_ability( 'miraqlum/update-plugin-state', array(
            'label' => __( 'Update exact plugin state', 'miraqlum-operator' ),
            'description' => __( 'Updates one installed plugin to the exact currently offered newer WordPress version, restores one exact older official WordPress.org release, and/or changes activation status with an exact precondition.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'plugin' => $plugin_key, 'expected_value' => $plugin_state, 'desired_value' => $plugin_state ),
                'required' => array( 'plugin', 'expected_value', 'desired_value' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $plugin_state_output,
            'execute_callback' => array( $this, 'update_plugin_state' ),
            'permission_callback' => array( $this, 'can_update_plugin_state' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
                'miraqlum_execution' => array(
                    'version' => '3',
                    'operation_family' => 'wordpress_plugin_maintenance',
                    'verifier_ability' => 'miraqlum/read-plugin-state',
                    'target_input_field' => 'plugin',
                    'verifier_target_input_field' => 'plugin',
                    'desired_input_field' => 'desired_value',
                    'expected_input_field' => 'expected_value',
                    'output_value_field' => 'value',
                    'output_target_field' => 'plugin',
                    'target_key_prefix' => 'wordpress_plugin:',
                ),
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
            'description' => __( 'Resolves one exact official WordPress.org slug and returns whether it is installed, its exact version, and activation state. Use this for installed-state inspection or approved deletion.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array( 'type' => 'object', 'properties' => array( 'slug' => $plugin_slug ), 'required' => array( 'slug' ), 'additionalProperties' => false ),
            'output_schema' => $lifecycle_output,
            'execute_callback' => array( $this, 'read_wordpress_org_plugin_lifecycle' ),
            'permission_callback' => fn() => current_user_can( 'activate_plugins' ) || current_user_can( 'delete_plugins' ),
            'meta' => array( 'show_in_rest' => true, 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ) ),
        ) );
        wp_register_ability( 'miraqlum/update-wordpress-org-plugin-lifecycle', array(
            'label' => __( 'Update WordPress.org plugin lifecycle', 'miraqlum-operator' ),
            'description' => __( 'Deletes one exact already-installed inactive WordPress.org plugin. Exact preconditions, native permissions, and authoritative readback are required.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'slug' => $plugin_slug, 'expected_value' => $lifecycle_state, 'desired_value' => $lifecycle_state ),
                'required' => array( 'slug', 'expected_value', 'desired_value' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $lifecycle_output,
            'execute_callback' => array( $this, 'update_wordpress_org_plugin_lifecycle' ),
            'permission_callback' => array( $this, 'can_update_wordpress_org_plugin_lifecycle' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
                'miraqlum_execution' => array(
                    'version' => '4',
                    'operation_family' => 'wordpress_plugin_maintenance',
                    'verifier_ability' => 'miraqlum/read-wordpress-org-plugin-lifecycle',
                    'target_input_field' => 'slug',
                    'verifier_target_input_field' => 'slug',
                    'desired_input_field' => 'desired_value',
                    'expected_input_field' => 'expected_value',
                    'output_value_field' => 'value',
                    'output_target_field' => 'slug',
                    'target_key_prefix' => 'wordpress_org_plugin:',
                ),
            ),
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
        wp_register_ability( 'miraqlum/update-wordpress-org-theme-lifecycle', array(
            'label' => __( 'Update WordPress.org theme lifecycle', 'miraqlum-operator' ),
            'description' => __( 'Updates or activates one exact already-installed WordPress.org theme with native permission, a trusted update offer and independent readback.', 'miraqlum-operator' ),
            'category' => 'miraqlum-maintenance',
            'input_schema' => array(
                'type' => 'object',
                'properties' => array( 'slug' => $theme_slug, 'expected_value' => $theme_lifecycle_state, 'desired_value' => $theme_lifecycle_state ),
                'required' => array( 'slug', 'expected_value', 'desired_value' ),
                'additionalProperties' => false,
            ),
            'output_schema' => $theme_lifecycle_output,
            'execute_callback' => array( $this, 'update_wordpress_org_theme_lifecycle' ),
            'permission_callback' => array( $this, 'can_update_wordpress_org_theme_lifecycle' ),
            'meta' => array(
                'show_in_rest' => true,
                'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
                'miraqlum_execution' => array(
                    'version' => '5',
                    'operation_family' => 'wordpress_theme_lifecycle',
                    'verifier_ability' => 'miraqlum/read-wordpress-org-theme-lifecycle',
                    'target_input_field' => 'slug',
                    'verifier_target_input_field' => 'slug',
                    'desired_input_field' => 'desired_value',
                    'expected_input_field' => 'expected_value',
                    'output_value_field' => 'value',
                    'output_target_field' => 'slug',
                    'target_key_prefix' => 'wordpress_org_theme:',
                ),
            ),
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

    public function can_update_plugin_state( mixed $input ): bool|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['plugin'], $input['expected_value'], $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'Exact plugin, expected state, and desired state are required.', 'miraqlum-operator' ), 400 );
        }
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        if ( ! is_array( $expected ) || ! is_array( $desired ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'Plugin states must be objects.', 'miraqlum-operator' ), 400 );
        }
        if ( (string) ( $expected['version'] ?? '' ) !== (string) ( $desired['version'] ?? '' ) && ! current_user_can( 'update_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_forbidden', __( 'This account cannot update plugins.', 'miraqlum-operator' ), 403 );
        }
        if ( (string) ( $expected['status'] ?? '' ) !== (string) ( $desired['status'] ?? '' ) && ! current_user_can( 'activate_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_status_forbidden', __( 'This account cannot change plugin activation.', 'miraqlum-operator' ), 403 );
        }
        return current_user_can( 'update_plugins' ) || current_user_can( 'activate_plugins' );
    }

    public function update_plugin_state( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['plugin'], $input['expected_value'], $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_input_invalid', __( 'Exact plugin, expected state, and desired state are required.', 'miraqlum-operator' ), 400 );
        }
        if ( is_multisite() ) {
            return $this->maintenance_error( 'miraqlum_plugin_multisite_unsupported', __( 'Plugin maintenance is not enabled for multisite installations.', 'miraqlum-operator' ), 409 );
        }
        $plugin = (string) $input['plugin'];
        if ( plugin_basename( PLUGIN_FILE ) === $plugin ) {
            return $this->maintenance_error( 'miraqlum_connector_self_update_blocked', __( 'The active MiraQlum Connector cannot maintain itself through its own request.', 'miraqlum-operator' ), 409 );
        }
        $current = $this->plugin_state( $plugin );
        if ( is_wp_error( $current ) ) { return $current; }
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        $expected_matches = is_array( $expected )
            && hash_equals( $current['value']['version'], (string) ( $expected['version'] ?? '' ) )
            && hash_equals( $current['value']['status'], (string) ( $expected['status'] ?? '' ) );
        if ( ! $expected_matches || ! is_array( $desired ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_precondition_mismatch', __( 'The plugin state changed after planning.', 'miraqlum-operator' ), 409 );
        }
        $desired_version = (string) ( $desired['version'] ?? '' );
        $desired_status = (string) ( $desired['status'] ?? '' );
        if ( '' === $desired_version || ! in_array( $desired_status, array( 'active', 'inactive' ), true ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_desired_state_invalid', __( 'The desired plugin version or status is invalid.', 'miraqlum-operator' ), 400 );
        }
        if ( $current['value']['version'] !== $desired_version ) {
            $updated = version_compare( $desired_version, $current['value']['version'], '<' )
                ? $this->restore_plugin_to_official_version( $plugin, $desired_version )
                : $this->update_plugin_to_offered_version( $plugin, $current['value']['version'], $desired_version );
            if ( is_wp_error( $updated ) ) { return $updated; }
        }
        $after_update = $this->plugin_state( $plugin );
        if ( is_wp_error( $after_update ) ) { return $after_update; }
        if ( $after_update['value']['status'] !== $desired_status ) {
            $changed = $this->change_plugin_status( $plugin, $desired_status, $current['value']['version'] !== $desired_version && 'active' === $current['value']['status'] && 'active' === $desired_status );
            if ( is_wp_error( $changed ) ) { return $changed; }
        }
        return $this->plugin_state( $plugin );
    }

    public function read_wordpress_org_plugin_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_slug_required', __( 'An exact WordPress.org plugin slug is required.', 'miraqlum-operator' ), 400 );
        }
        return $this->wordpress_org_plugin_lifecycle_state( (string) $input['slug'] );
    }

    public function can_update_wordpress_org_plugin_lifecycle( mixed $input ): bool|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'], $input['expected_value'], $input['desired_value'] ) || ! is_array( $input['expected_value'] ) || ! is_array( $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_lifecycle_input_invalid', __( 'Exact slug, expected state, and desired state are required.', 'miraqlum-operator' ), 400 );
        }
        $expected_installed = true === ( $input['expected_value']['installed'] ?? null );
        $desired_installed = true === ( $input['desired_value']['installed'] ?? null );
        if ( ! $expected_installed ) { return $this->maintenance_error( 'miraqlum_new_installation_not_supported', __( 'Install new software locally in WordPress.', 'miraqlum-operator' ), 403 ); }
        if ( $expected_installed && ! $desired_installed ) {
            return current_user_can( 'delete_plugins' ) ?: $this->maintenance_error( 'miraqlum_plugin_delete_forbidden', __( 'This account cannot delete plugins.', 'miraqlum-operator' ), 403 );
        }
        return $this->maintenance_error( 'miraqlum_plugin_lifecycle_transition_invalid', __( 'Use the exact plugin-state Ability for updates and activation changes.', 'miraqlum-operator' ), 409 );
    }

    public function update_wordpress_org_plugin_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'], $input['expected_value'], $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_lifecycle_input_invalid', __( 'Exact slug, expected state, and desired state are required.', 'miraqlum-operator' ), 400 );
        }
        if ( is_multisite() ) {
            return $this->maintenance_error( 'miraqlum_plugin_multisite_unsupported', __( 'Plugin lifecycle changes are not enabled for multisite installations.', 'miraqlum-operator' ), 409 );
        }
        $slug = (string) $input['slug'];
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        $current = $this->wordpress_org_plugin_lifecycle_state( $slug );
        if ( is_wp_error( $current ) ) { return $current; }
        if ( ! $this->lifecycle_states_match( $current['value'], $expected ) || ! is_array( $desired ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_precondition_mismatch', __( 'The plugin lifecycle state changed after planning.', 'miraqlum-operator' ), 409 );
        }
        if ( ! $this->valid_lifecycle_state( $desired ) || ! hash_equals( $current['value']['official_version'], (string) $desired['official_version'] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_desired_state_invalid', __( 'The desired plugin lifecycle state is invalid or stale.', 'miraqlum-operator' ), 400 );
        }
        $was_installed = true === $current['value']['installed'];
        $will_be_installed = true === $desired['installed'];
        if ( ! $was_installed ) { return $this->maintenance_error( 'miraqlum_new_installation_not_supported', __( 'Install new software locally in WordPress.', 'miraqlum-operator' ), 403 ); }
        if ( ! $will_be_installed ) {
            if ( 'inactive' !== $current['value']['status'] || 'absent' !== $desired['version'] || 'absent' !== $desired['status'] ) {
                return $this->maintenance_error( 'miraqlum_plugin_delete_precondition_invalid', __( 'Only an exact inactive plugin can be deleted. Deactivate it in a separately verified lifecycle step first.', 'miraqlum-operator' ), 409 );
            }
            $plugin = (string) $current['plugin'];
            if ( plugin_basename( PLUGIN_FILE ) === $plugin ) {
                return $this->maintenance_error( 'miraqlum_connector_self_maintenance_blocked', __( 'The active MiraQlum Connector cannot delete itself.', 'miraqlum-operator' ), 409 );
            }
            $deleted = $this->delete_inactive_plugin( $plugin );
            if ( is_wp_error( $deleted ) ) { return $deleted; }
        } else {
            return $this->maintenance_error( 'miraqlum_plugin_lifecycle_transition_invalid', __( 'Use the exact plugin-state Ability for updates and activation changes.', 'miraqlum-operator' ), 409 );
        }
        return $this->wordpress_org_plugin_lifecycle_state( $slug );
    }

    public function read_wordpress_org_theme_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'] ) ) {
            return $this->maintenance_error( 'miraqlum_theme_slug_required', __( 'An exact WordPress.org theme slug is required.', 'miraqlum-operator' ), 400 );
        }
        return $this->wordpress_org_theme_lifecycle_state( (string) $input['slug'] );
    }

    public function can_update_wordpress_org_theme_lifecycle( mixed $input ): bool|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'], $input['expected_value'], $input['desired_value'] )
            || ! is_array( $input['expected_value'] ) || ! is_array( $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_theme_lifecycle_input_invalid', __( 'Exact slug, expected state, and desired state are required.', 'miraqlum-operator' ), 400 );
        }
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        if ( true !== ( $expected['installed'] ?? null ) || true !== ( $desired['installed'] ?? null ) ) { return $this->maintenance_error( 'miraqlum_new_installation_not_supported', __( 'Install new software locally in WordPress.', 'miraqlum-operator' ), 403 ); }
        if ( ( $expected['version'] ?? '' ) !== ( $desired['version'] ?? '' ) && ! current_user_can( 'update_themes' ) ) { return $this->maintenance_error( 'miraqlum_theme_update_forbidden', __( 'Native theme update permission is required.', 'miraqlum-operator' ), 403 ); }
        if ( 'active' !== ( $expected['status'] ?? null ) && 'active' === ( $desired['status'] ?? null ) && ! current_user_can( 'switch_themes' ) ) {
            return $this->maintenance_error( 'miraqlum_theme_activation_forbidden', __( 'This account cannot activate themes.', 'miraqlum-operator' ), 403 );
        }
        return current_user_can( 'install_themes' ) || current_user_can( 'switch_themes' );
    }

    public function update_wordpress_org_theme_lifecycle( mixed $input ): array|\WP_Error {
        if ( ! is_array( $input ) || ! isset( $input['slug'], $input['expected_value'], $input['desired_value'] ) ) {
            return $this->maintenance_error( 'miraqlum_theme_lifecycle_input_invalid', __( 'Exact slug, expected state, and desired state are required.', 'miraqlum-operator' ), 400 );
        }
        if ( is_multisite() ) {
            return $this->maintenance_error( 'miraqlum_theme_multisite_unsupported', __( 'Theme lifecycle changes are not enabled for multisite installations.', 'miraqlum-operator' ), 409 );
        }
        $slug = (string) $input['slug'];
        $expected = $input['expected_value'];
        $desired = $input['desired_value'];
        $current = $this->wordpress_org_theme_lifecycle_state( $slug );
        if ( is_wp_error( $current ) ) { return $current; }
        if ( ! $this->lifecycle_states_match( $current['value'], $expected ) || ! $this->valid_lifecycle_state( $desired ) ) {
            return $this->maintenance_error( 'miraqlum_theme_precondition_mismatch', __( 'The theme lifecycle state changed after planning.', 'miraqlum-operator' ), 409 );
        }
        if ( true !== $desired['installed'] || ! hash_equals( $current['value']['official_version'], (string) $desired['official_version'] )
            || ! is_string( $desired['version'] ) || ! in_array( $desired['status'], array( 'active', 'inactive' ), true ) ) {
            return $this->maintenance_error( 'miraqlum_theme_desired_state_invalid', __( 'The desired theme lifecycle state is invalid or stale.', 'miraqlum-operator' ), 400 );
        }
        if ( true !== $current['value']['installed'] ) { return $this->maintenance_error( 'miraqlum_new_installation_not_supported', __( 'Install new software locally in WordPress.', 'miraqlum-operator' ), 403 ); }
        if ( ! hash_equals( $current['value']['version'], $desired['version'] ) ) {
            $updated = $this->upgrade_installed_wordpress_org_theme( $slug, $current['value']['version'], $desired['version'] );
            if ( is_wp_error( $updated ) ) { return $updated; }
        }
        $after_install = $this->wordpress_org_theme_lifecycle_state( $slug );
        if ( is_wp_error( $after_install ) ) { return $after_install; }
        if ( 'active' === $desired['status'] && 'active' !== $after_install['value']['status'] ) {
            if ( ! current_user_can( 'switch_themes' ) ) {
                return $this->maintenance_error( 'miraqlum_theme_activation_forbidden', __( 'This account cannot activate themes.', 'miraqlum-operator' ), 403 );
            }
            switch_theme( $slug );
        } elseif ( 'inactive' === $desired['status'] && 'active' === $after_install['value']['status'] ) {
            return $this->maintenance_error( 'miraqlum_theme_deactivation_requires_replacement', __( 'An active WordPress theme can only be replaced by activating another exact theme.', 'miraqlum-operator' ), 409 );
        }
        return $this->wordpress_org_theme_lifecycle_state( $slug );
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



    private function upgrade_installed_wordpress_org_theme( string $slug, string $expected, string $desired ): bool|\WP_Error {
        if ( ! current_user_can( 'update_themes' ) || ! wp_get_theme( $slug )->exists() || ! hash_equals( $expected, (string) wp_get_theme( $slug )->get( 'Version' ) ) ) { return $this->maintenance_error( 'miraqlum_theme_update_precondition_changed', __( 'The installed theme or native update permission changed.', 'miraqlum-operator' ), 409 ); }
        $official = $this->official_wordpress_org_theme_information( $slug );
        if ( is_wp_error( $official ) ) { return $official; }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        // Native upgrader classes are an admin library, not a WordPress bootstrap.
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        wp_update_themes();
        $updates = get_site_transient( 'update_themes' );
        $offer = is_object( $updates ) ? ( $updates->response[ $slug ] ?? null ) : null;
        if ( ! is_array( $offer ) || ( $offer['theme'] ?? '' ) !== $slug || ( $offer['new_version'] ?? '' ) !== $desired || $official['version'] !== $desired || ( $offer['package'] ?? '' ) !== $official['package'] || ! version_compare( $desired, $expected, '>' ) ) { return $this->maintenance_error( 'miraqlum_theme_update_offer_unverified', __( 'No exact trusted native update offer matches this installed theme and version.', 'miraqlum-operator' ), 409 ); }
        $result = ( new \Theme_Upgrader( new \Automatic_Upgrader_Skin() ) )->upgrade( $slug, array( 'clear_update_cache' => true ) );
        if ( is_wp_error( $result ) ) { return $result; }
        wp_clean_themes_cache();
        return true === $result && wp_get_theme( $slug )->exists() && hash_equals( $desired, (string) wp_get_theme( $slug )->get( 'Version' ) ) ? true : $this->maintenance_error( 'miraqlum_theme_update_requires_readback', __( 'The native theme update result requires independent readback.', 'miraqlum-operator' ), 409 );
    }

    private function valid_lifecycle_state( mixed $state ): bool {
        if ( ! is_array( $state ) ) { return false; }
        $keys = array_keys( $state );
        sort( $keys );
        if ( $keys !== array( 'installed', 'official_version', 'source', 'status', 'version' ) ) { return false; }
        if ( 'wordpress.org' !== $state['source'] || ! is_string( $state['official_version'] ) || '' === $state['official_version'] || ! is_bool( $state['installed'] ) ) { return false; }
        return $state['installed']
            ? is_string( $state['version'] ) && '' !== $state['version'] && in_array( $state['status'], array( 'active', 'inactive' ), true )
            : 'absent' === $state['version'] && 'absent' === $state['status'];
    }

    private function lifecycle_states_match( mixed $left, mixed $right ): bool {
        if ( ! $this->valid_lifecycle_state( $left ) || ! $this->valid_lifecycle_state( $right ) ) {
            return false;
        }

        return $left['installed'] === $right['installed']
            && hash_equals( $left['source'], $right['source'] )
            && hash_equals( $left['official_version'], $right['official_version'] )
            && hash_equals( $left['version'], $right['version'] )
            && hash_equals( $left['status'], $right['status'] );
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
        wp_update_plugins();
        $updates = get_site_transient( 'update_plugins' );
        $candidates = array();
        foreach ( get_plugins() as $plugin => $data ) {
            $entry = is_object( $updates ) && isset( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : ( is_object( $updates ) && isset( $updates->no_update[ $plugin ] ) ? $updates->no_update[ $plugin ] : null );
            $entry_slug = is_object( $entry ) && isset( $entry->slug ) ? (string) $entry->slug : '';
            $directory = dirname( $plugin );
            if ( hash_equals( $slug, $entry_slug ) && ( '.' === $directory || hash_equals( $slug, $directory ) ) ) { $candidates[] = $plugin; }
        }
        $candidates = array_values( array_unique( $candidates ) );
        if ( count( $candidates ) > 1 ) {
            return $this->maintenance_error( 'miraqlum_wordpress_org_identity_ambiguous', __( 'More than one installed plugin matches the WordPress.org slug.', 'miraqlum-operator' ), 409 );
        }
        return $candidates[0] ?? null;
    }



    private function delete_inactive_plugin( string $plugin ): bool|\WP_Error {
        if ( ! current_user_can( 'delete_plugins' ) ) { return $this->maintenance_error( 'miraqlum_plugin_delete_forbidden', __( 'This account cannot delete plugins.', 'miraqlum-operator' ), 403 ); }
        $this->load_plugin_api();
        if ( is_plugin_active( $plugin ) || is_plugin_active_for_network( $plugin ) ) { return $this->maintenance_error( 'miraqlum_plugin_delete_active', __( 'An active plugin cannot be deleted.', 'miraqlum-operator' ), 409 ); }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        $result = delete_plugins( array( $plugin ) );
        if ( is_wp_error( $result ) ) { return $result; }
        if ( true === $result ) { wp_clean_plugins_cache(); }
        return true === $result ? true : $this->maintenance_error( 'miraqlum_plugin_delete_failed', __( 'WordPress did not confirm plugin deletion.', 'miraqlum-operator' ), 500 );
    }

    private function update_plugin_to_offered_version( string $plugin, string $current_version, string $desired_version ): bool|\WP_Error {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_forbidden', __( 'This account cannot update plugins.', 'miraqlum-operator' ), 403 );
        }
        if ( ! version_compare( $desired_version, $current_version, '>' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_downgrade_unsupported', __( 'Only the exact currently offered newer plugin version can be installed.', 'miraqlum-operator' ), 409 );
        }
        $this->load_plugin_api();
        // Abilities execute in a REST request, where wp-admin/includes/file.php
        // is not loaded implicitly. The upgrader skin needs the Filesystem API
        // functions from that file before it can acquire native filesystem access.
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if ( ! function_exists( 'request_filesystem_credentials' ) || ! function_exists( 'WP_Filesystem' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_filesystem_api_unavailable', __( 'The WordPress Filesystem API is unavailable for this plugin update.', 'miraqlum-operator' ), 500 );
        }
        wp_update_plugins();
        $updates = get_site_transient( 'update_plugins' );
        $offer = is_object( $updates ) && isset( $updates->response[ $plugin ] ) ? $updates->response[ $plugin ] : null;
        if ( ! is_object( $offer ) || ! isset( $offer->new_version ) || ! hash_equals( (string) $offer->new_version, $desired_version ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_offer_changed', __( 'The authoritative WordPress update offer does not match the approved target version.', 'miraqlum-operator' ), 409 );
        }
        $skin = new \Automatic_Upgrader_Skin();
        $result = ( new \Plugin_Upgrader( $skin ) )->upgrade( $plugin, array( 'clear_update_cache' => true ) );
        if ( is_wp_error( $result ) ) { return $result; }
        if ( true !== $result ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_failed', __( 'WordPress did not confirm the plugin update.', 'miraqlum-operator' ), 500 );
        }
        return true;
    }

    private function restore_plugin_to_official_version( string $plugin, string $desired_version ): bool|\WP_Error {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_update_forbidden', __( 'This account cannot update plugins.', 'miraqlum-operator' ), 403 );
        }
        $history = $this->official_wordpress_org_plugin_history( $plugin );
        if ( is_wp_error( $history ) ) { return $history; }
        if ( ! isset( $history['versions'][ $desired_version ] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_version_unavailable', __( 'The approved older version is not available from the verified WordPress.org release history.', 'miraqlum-operator' ), 409 );
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if ( ! function_exists( 'request_filesystem_credentials' ) || ! function_exists( 'WP_Filesystem' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_filesystem_api_unavailable', __( 'The WordPress Filesystem API is unavailable for this plugin restore.', 'miraqlum-operator' ), 500 );
        }
        $skin = new \Automatic_Upgrader_Skin();
        $result = ( new \Plugin_Upgrader( $skin ) )->install(
            $history['versions'][ $desired_version ],
            array( 'clear_update_cache' => true, 'overwrite_package' => true )
        );
        if ( is_wp_error( $result ) ) { return $result; }
        if ( true !== $result ) {
            return $this->maintenance_error( 'miraqlum_plugin_restore_failed', __( 'WordPress did not confirm the plugin version restore.', 'miraqlum-operator' ), 500 );
        }
        $after = $this->plugin_state( $plugin );
        if ( is_wp_error( $after ) ) { return $after; }
        return hash_equals( $desired_version, $after['value']['version'] )
            ? true
            : $this->maintenance_error( 'miraqlum_plugin_restore_version_mismatch', __( 'The installed plugin version does not match the approved WordPress.org release.', 'miraqlum-operator' ), 500 );
    }

    private function official_wordpress_org_plugin_history( string $plugin ): array|\WP_Error {
        $this->load_plugin_api();
        require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
        $plugins = get_plugins();
        if ( ! isset( $plugins[ $plugin ] ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_not_installed', __( 'The exact plugin is not installed.', 'miraqlum-operator' ), 404 );
        }
        wp_update_plugins();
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

    private function change_plugin_status( string $plugin, string $desired_status, bool $update_reactivation = false ): bool|\WP_Error {
        if ( ! current_user_can( 'activate_plugins' ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_status_forbidden', __( 'This account cannot change plugin activation.', 'miraqlum-operator' ), 403 );
        }
        $this->load_plugin_api();
        if ( 'active' === $desired_status ) {
            // Re-read the new header: Core's dependency graph may still describe the old loaded version.
            wp_clean_plugins_cache( false );
            $headers = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
            $dependencies = preg_split( '/\s*,\s*/', (string) ( $headers['RequiresPlugins'] ?? '' ), -1, PREG_SPLIT_NO_EMPTY );
            foreach ( $dependencies as $dependency ) {
                $path = class_exists( '\WP_Plugin_Dependencies' ) ? \WP_Plugin_Dependencies::get_dependency_filepath( $dependency ) : false;
                // A new dependency header may not be in Core's already initialized graph.
                if ( ! is_string( $path ) ) {
                    foreach ( array_keys( get_plugins() ) as $installed_file ) {
                        $slug = str_contains( $installed_file, '/' ) ? dirname( $installed_file ) : basename( $installed_file, '.php' );
                        if ( $slug === $dependency ) { $path = $installed_file; break; }
                    }
                }
                if ( ! is_string( $path ) || ! is_plugin_active( $path ) ) { return $this->maintenance_error( 'plugin_missing_dependencies', __( 'A dependency declared by the installed plugin must be installed and active before activation.', 'miraqlum-operator' ), 409 ); }
            }
            // WordPress updates preserve activation silently; first activation hooks are not update hooks.
            $result = activate_plugin( $plugin, '', false, $update_reactivation );
            return is_wp_error( $result ) ? $result : true;
        }
        if ( class_exists( '\\WP_Plugin_Dependencies' ) && \WP_Plugin_Dependencies::has_active_dependents( $plugin ) ) {
            return $this->maintenance_error( 'miraqlum_plugin_has_active_dependents', __( 'The plugin has active dependents and cannot be deactivated safely.', 'miraqlum-operator' ), 409 );
        }
        deactivate_plugins( $plugin, false, false );
        return is_plugin_active( $plugin )
            ? $this->maintenance_error( 'miraqlum_plugin_deactivation_failed', __( 'WordPress did not confirm plugin deactivation.', 'miraqlum-operator' ), 500 )
            : true;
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

