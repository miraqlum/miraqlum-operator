<?php
/**
 * Plugin Name: MiraQlum Operator – MCP for ChatGPT & Claude
 * Plugin URI: https://operator.miraqlum.com/
 * Description: Edit WordPress and Elementor with ChatGPT or Claude. Your AI does the work. MiraQlum verifies the result.
 * Version: 1.3.43
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: Márkus Péter / MiraQlum
 * Author URI: https://miraqlum.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: miraqlum-operator
 */

namespace MiraQlum\Operator;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$miraqlum_operator_profile = require __DIR__ . '/channel-profile.php';
if ( defined( 'MIRAQLUM_WP_CONNECTOR_ACTIVE_CHANNEL' ) ) {
    add_action( 'admin_notices', static function (): void {
        echo '<div class="notice notice-error"><p>' . esc_html__( 'Only one MiraQlum Operator channel can be active on a site.', 'miraqlum-operator' ) . '</p></div>';
    } );
    return;
}
define( 'MIRAQLUM_WP_CONNECTOR_ACTIVE_CHANNEL', (string) $miraqlum_operator_profile['channel'] );
define( __NAMESPACE__ . '\\VERSION', (string) $miraqlum_operator_profile['version'] );
define( __NAMESPACE__ . '\\CHANNEL', (string) $miraqlum_operator_profile['channel'] );
define( __NAMESPACE__ . '\\DISPLAY_NAME', (string) $miraqlum_operator_profile['display_name'] );
define( __NAMESPACE__ . '\\MENU_LABEL', (string) $miraqlum_operator_profile['menu_label'] );
define( __NAMESPACE__ . '\\ADMIN_SLUG', (string) $miraqlum_operator_profile['admin_slug'] );
define( __NAMESPACE__ . '\\PLUGIN_FILE', __FILE__ );
define( __NAMESPACE__ . '\\OPTION_CONNECTION', (string) $miraqlum_operator_profile['option_connection'] );
define( __NAMESPACE__ . '\\OPTION_REPLAY_PREFIX', (string) $miraqlum_operator_profile['option_replay_prefix'] );

define( __NAMESPACE__ . '\\OPTION_AUDIT', (string) $miraqlum_operator_profile['option_audit'] );
define( __NAMESPACE__ . '\\GATEWAY_URL', (string) $miraqlum_operator_profile['gateway_url'] );
unset( $miraqlum_operator_profile );

require_once __DIR__ . '/includes/class-messages.php';
require_once __DIR__ . '/includes/class-audit.php';
require_once __DIR__ . '/includes/class-gateway-client.php';
require_once __DIR__ . '/includes/class-portal-integrity.php';
require_once __DIR__ . '/includes/class-native-core-contract.php';
require_once __DIR__ . '/includes/class-site-authority.php';
require_once __DIR__ . '/includes/class-connection.php';
require_once __DIR__ . '/includes/class-rest.php';
require_once __DIR__ . '/includes/class-sitewide-layout.php';
require_once __DIR__ . '/includes/class-health.php';
require_once __DIR__ . '/includes/class-abilities.php';
require_once __DIR__ . '/admin/class-admin.php';

add_action( 'plugins_loaded', static function (): void {
    ( new Site_Authority() )->register_hooks();
    $audit      = new Audit();
    $gateway    = new Gateway_Client( GATEWAY_URL );
    $connection = new Connection( $gateway, $audit );
    $health     = new Health( $gateway );

    $sitewide_layout = new Sitewide_Layout();
    ( new Rest_API( $audit, $sitewide_layout ) )->register_hooks();
    ( new Abilities() )->register_hooks();
    ( new Admin( $connection, $health, $gateway, $audit ) )->register_hooks();
} );

register_activation_hook( __FILE__, array( Admin::class, 'on_activation' ) );

register_deactivation_hook( __FILE__, static function (): void {
    $result = Site_Authority::revoke();
    if ( is_wp_error( $result ) ) { wp_die( esc_html( Messages::for_error( $result ) ), '', array( 'back_link' => true ) ); }
} );
