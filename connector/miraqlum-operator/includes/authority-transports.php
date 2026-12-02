<?php
// Local admission bindings for already-supported native provider transports.
// This is data, never a provider executor or a caller-supplied route definition.
if ( ! defined( 'ABSPATH' ) ) { exit; }
return array(
    // Finite source-reviewed compatibility effects, not an executable adapter.
    // No request, discovery result or Gateway recipe can add to this ceiling.
    '_compatibility_option_effects' => array(
        // Installed native stylesheet-file invalidation; not an option-value setter.
        'delete_exact' => array( '_elementor_design_system_sync_css_meta', '_elementor_assets_data' ),
        'exact' => array( '_elementor_element_cache_unique_id', 'elementor_m_exists', 'wpseo', 'wpseo_titles', 'wpseo_social', 'wpseo_taxonomy_meta', 'wpseo_llmstxt', 'wpseo_notifications' ),
        'prefixes' => array( 'elementor_atomic_styles_fonts-', 'elementor_atomic_cache_validity__' ),
    ),
    '/elementor/v1/mcp-proxy' => array(
        'ability_prefix' => 'elementor/',
        'operation_selector' => 'tool',
        'argument_key' => 'input',
        'resource_selector' => 'uri',
        'resource_meta_path' => array( 'mcp', 'uri' ),
        // Native lazy site identifier, not an admin/API credential. Once set,
        // the remote content path cannot replace or remove it.
        'initialize_once_options' => array( 'elementor_connect_site_key' => '/^[a-f0-9]{32}$/D' ),
    ),
);
