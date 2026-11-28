<?php
/** Local admission contracts for the Connector's own reviewed native APIs.
 * Finite compatibility fallback for already-reviewed APIs. Prefer the common
 * registered Core controller/effect path; discovery is never permission.
 * Unknown provider effects require actual local qualification, not a name match
 * or a Gateway claim. This table is not a universal plugin-support strategy.
 * This file does not execute a provider or change a provider's native permissions.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$miraqlum_contracts = array();
$miraqlum_contracts['miraqlum/read-core-post'] = array( 'family' => 'content', 'read_only' => true );
foreach ( array( 'get-site-info', 'get-user-info', 'get-environment-info' ) as $miraqlum_name ) { $miraqlum_contracts[ 'core/' . $miraqlum_name ] = array( 'family' => 'discovery', 'read_only' => true ); }
foreach ( array( 'read-site-tagline', 'update-site-tagline' ) as $miraqlum_name ) {
    $miraqlum_contracts[ 'miraqlum/' . $miraqlum_name ] = array( 'family' => 'content', 'read_only' => 'read-site-tagline' === $miraqlum_name );
}
foreach ( array( 'read-plugin-state', 'read-plugin-maintenance', 'read-plugin-versions', 'read-wordpress-org-plugin-lifecycle', 'read-wordpress-org-theme-lifecycle', 'read-wordpress-doctor' ) as $miraqlum_name ) {
    $miraqlum_contracts[ 'miraqlum/' . $miraqlum_name ] = array( 'family' => 'discovery', 'read_only' => true );
}
foreach ( array( 'update-plugin-state', 'update-wordpress-org-plugin-lifecycle', 'update-wordpress-org-theme-lifecycle' ) as $miraqlum_name ) {
    $miraqlum_contracts[ 'miraqlum/' . $miraqlum_name ] = array( 'family' => 'maintenance', 'read_only' => false, 'target_field' => 'update-plugin-state' === $miraqlum_name ? 'plugin' : 'slug', 'package_kind' => 'update-wordpress-org-theme-lifecycle' === $miraqlum_name ? 'theme' : 'plugin' );
}
// Admission data only. Execution always stays in the installed provider's native
// API, under its own schema, permission callback, and the common local effect guard.
foreach ( array( 'read-resource', 'get-default-styles', 'style-best-practices', 'list-resources', 'list-dynamic-tags', 'get-page-structure', 'list-site-parts', 'wordpress-best-practices', 'list-posts', 'global-classes-resource', 'manage-global-variable-guide', 'interactions-schema-resource', 'global-variables-resource', 'list-assets', 'list-widget-schemas', 'get-widget-schema', 'get-widget-schemas', 'list-components' ) as $miraqlum_name ) {
    $miraqlum_contracts[ 'elementor/' . $miraqlum_name ] = array( 'family' => 'content', 'read_only' => true );
}
foreach ( array( 'manage-site-parts', 'manage-component', 'create-preview-link', 'create-page', 'manage-elements', 'build-composition', 'publish-document', 'manage-global-variable', 'update-page-settings', 'manage-classes', 'manage-default-styles', 'reorder-classes' ) as $miraqlum_name ) {
    $miraqlum_contracts[ 'elementor/' . $miraqlum_name ] = array( 'family' => 'content', 'read_only' => false );
}
foreach ( array( 'get-post-seo-data', 'get-readability-scores', 'get-seo-scores' ) as $miraqlum_name ) {
    $miraqlum_contracts[ 'yoast-seo/' . $miraqlum_name ] = array( 'family' => 'content', 'read_only' => true );
}
foreach ( array( 'update-site-representation', 'update-post-seo-data', 'set-schema-aggregation-endpoint-status', 'set-llms-txt-status', 'set-schema-framework-status', 'set-xml-sitemap-status', 'set-open-graph-status', 'set-x-card-status' ) as $miraqlum_name ) {
    $miraqlum_contracts[ 'yoast-seo/' . $miraqlum_name ] = array( 'family' => 'content', 'read_only' => false );
}
return $miraqlum_contracts;
