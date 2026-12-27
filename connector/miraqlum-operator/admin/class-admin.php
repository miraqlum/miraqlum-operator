<?php
namespace MiraQlum\Operator;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Admin {
    private const HELP_URL = 'https://operator.miraqlum.com/help/';
    private const REVIEW_URL = 'https://wordpress.org/support/plugin/miraqlum-operator/reviews/#new-post';
    private const REVIEW_AFTER_CHANGES = 5;
    private Connection $connection;
    private Health $health;
    private Gateway_Client $gateway;
    private Audit $audit;
    private string $page_hook = '';
    private string $legacy_page_hook = '';

    public function __construct( Connection $connection, Health $health, Gateway_Client $gateway, Audit $audit ) {
        $this->connection = $connection; $this->health = $health; $this->gateway = $gateway; $this->audit = $audit;
    }

    public function register_hooks(): void {
        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_menu_icon_style' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
        add_action( 'admin_post_mqwc_connect', array( $this, 'handle_connect' ) );
        add_action( 'admin_post_mqwc_disconnect', array( $this, 'handle_disconnect' ) );
        add_action( 'admin_post_mqwc_reconnect_access', array( $this, 'handle_reconnect_access' ) );
        add_action( 'admin_post_mqwc_test_draft', array( $this, 'handle_test_draft' ) );
        add_action( 'admin_post_mqwc_health', array( $this, 'handle_health' ) );
        add_action( 'admin_post_mqwc_link_account', array( $this, 'handle_link_account' ) );
        add_action( 'admin_post_mqwc_review', array( $this, 'handle_review' ) );
        add_action( 'admin_init', array( $this, 'open_after_activation' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'plugin_list_icon' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( $this, 'action_links' ) );
    }

    /** Open the Overview after an administrator activates this one plugin by hand. */
    public static function on_activation( bool $network_wide ): void {
        global $pagenow;
        if ( $network_wide || is_network_admin() || ! is_admin() || ! current_user_can( 'manage_options' ) ) { return; }
        $file = plugin_basename( PLUGIN_FILE );
        // The Activate links of the Plugins and Add Plugin screens both end here.
        if ( 'plugins.php' === $pagenow && ! wp_doing_ajax() ) {
            if ( ! isset( $_GET['_wpnonce'], $_GET['action'], $_GET['plugin'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'activate-plugin_' . $file )
                || 'activate' !== $_GET['action'] || sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) !== $file ) { return; }
            // Core sends this redirect only after a successful activation. Error redirects stay as they are.
            add_filter( 'wp_redirect', static function ( $location ) {
                $parts = explode( '?', (string) $location, 2 );
                if ( self_admin_url( 'plugins.php' ) !== $parts[0] ) { return $location; }
                wp_parse_str( $parts[1] ?? '', $query );
                return 'true' === ( $query['activate'] ?? '' ) ? self::overview_url() : $location;
            } );
            return;
        }
        // WordPress 6.5.0 to 6.5.3 activate from Add Plugin in the background and stay on that screen.
        if ( wp_doing_ajax() && isset( $_POST['action'], $_POST['plugin'] ) && check_ajax_referer( 'updates', false, false )
            && 'activate-plugin' === $_POST['action'] && sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) === $file ) {
            set_transient( self::opening_key(), 1, 5 * MINUTE_IN_SECONDS );
        }
    }

    /** Finish a background activation on the next ordinary screen the same administrator opens. */
    public function open_after_activation(): void {
        global $pagenow;
        if ( wp_doing_ajax() || wp_doing_cron() || is_network_admin() || defined( 'IFRAME_REQUEST' ) || ! current_user_can( 'manage_options' ) || ! get_transient( self::opening_key() ) ) { return; }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads which screen was requested.
        $other_action = isset( $_REQUEST['action'] ) || isset( $_REQUEST['activate'] );
        $on_overview  = 'admin.php' === $pagenow && isset( $_GET['page'] ) && ADMIN_SLUG === $_GET['page'];
        // phpcs:enable
        $ordinary = in_array( $pagenow, array( 'index.php', 'plugins.php', 'plugin-install.php' ), true );
        if ( ! $ordinary && ! $other_action && ! $on_overview ) { return; }
        delete_transient( self::opening_key() );
        // Never replace another action, such as activating a different plugin.
        if ( ! $ordinary || $other_action ) { return; }
        wp_safe_redirect( self::overview_url() );
        exit;
    }
    private static function opening_key(): string { return OPTION_CONNECTION . '_open_' . get_current_user_id(); }
    private static function overview_url(): string { return add_query_arg( 'page', ADMIN_SLUG, admin_url( 'admin.php' ) ); }

    public function plugin_list_icon( string $hook_suffix ): void {
        if ( 'plugins.php' !== $hook_suffix ) { return; }
        $selector = '.plugins tr[data-plugin=' . wp_json_encode( plugin_basename( PLUGIN_FILE ) ) . '] .plugin-title > strong::before';
        $url      = wp_json_encode( plugins_url( 'assets/miraqlum-symbol.png', PLUGIN_FILE ) );
        wp_add_inline_style( 'common', $selector . '{content:"";display:inline-block;width:28px;height:28px;vertical-align:middle;margin-inline-end:7px;background:center/contain no-repeat url(' . $url . ')}' );
    }

    public function action_links( array $links ): array {
        if ( current_user_can( 'manage_options' ) ) {
            array_unshift( $links, '<a href="' . esc_url( self::overview_url() ) . '">' . esc_html__( 'Settings', 'miraqlum-operator' ) . '</a>' );
        }
        return $links;
    }

    public function admin_menu(): void {
        $this->page_hook = (string) add_menu_page( DISPLAY_NAME, MENU_LABEL, 'manage_options', ADMIN_SLUG, array( $this, 'render_page' ), plugin_dir_url( PLUGIN_FILE ) . 'assets/miraqlum-menu-icon.png', 58 );
        $this->legacy_page_hook = (string) add_options_page( DISPLAY_NAME, MENU_LABEL, 'manage_options', ADMIN_SLUG, array( $this, 'render_page' ) );
        remove_submenu_page( 'options-general.php', ADMIN_SLUG );
    }

    public function enqueue_menu_icon_style(): void {
        $selector = '#toplevel_page_' . sanitize_html_class( ADMIN_SLUG ) . ' .wp-menu-image img';
        // The plugin-owned menu icon is visible beyond our own settings page.
        // Let WordPress print this small channel-specific rule on admin screens.
        wp_register_style( 'miraqlum-wp-connector-menu', false, array(), VERSION );
        wp_enqueue_style( 'miraqlum-wp-connector-menu' );
        wp_add_inline_style( 'miraqlum-wp-connector-menu', $selector . '{width:20px!important;height:20px!important;object-fit:contain;padding:7px 0 0!important;margin:0 auto;display:block}' );
    }

    public function enqueue_assets( string $hook_suffix ): void {
        if ( $hook_suffix !== $this->page_hook && $hook_suffix !== $this->legacy_page_hook ) { return; }
        wp_enqueue_style( 'miraqlum-wp-connector-admin', plugin_dir_url( PLUGIN_FILE ) . 'assets/admin.css', array(), VERSION );
        wp_enqueue_script( 'miraqlum-wp-connector-admin', plugin_dir_url( PLUGIN_FILE ) . 'assets/admin.js', array(), VERSION, true );
        wp_localize_script( 'miraqlum-wp-connector-admin', 'mqwcClipboard', array(
            'copied'    => __( 'Copied', 'miraqlum-operator' ),
            'select'    => __( 'Select text and copy', 'miraqlum-operator' ),
            'copyValue' => __( 'Copy value', 'miraqlum-operator' ),
        ) );
    }

    private function require_admin(): void {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'You are not allowed to manage the MiraQlum connection.', 'miraqlum-operator' ) ); }
    }

    public function handle_connect(): void {
        $this->require_admin(); check_admin_referer( 'mqwc_connect' ); $result = $this->connection->connect(); $this->clear_health_cache();
        if ( is_wp_error( $result ) ) { $this->redirect_result( $result, 'connected', 'connection' ); }
        $this->start_account_link_or_return( $result );
    }
    public function handle_disconnect(): void { $this->require_admin(); check_admin_referer( 'mqwc_disconnect' ); $result = $this->connection->disconnect(); $this->clear_health_cache(); $this->redirect_result( $result, 'disconnected', 'connection' ); }
    public function handle_reconnect_access(): void { $this->require_admin(); check_admin_referer( 'mqwc_reconnect_access' ); $result = $this->connection->reconnect_wordpress_access(); $this->clear_health_cache(); $this->redirect_result( $result, 'access_reconnected', 'connection' ); }
    public function handle_link_account(): void {
        $this->require_admin(); check_admin_referer( 'mqwc_link_account' ); $connection = $this->connection->get();
        if ( empty( $connection['site_id'] ) || empty( $connection['control_token'] ) ) { $this->redirect_error( 'mqwc_not_connected', __( 'The site is not connected.', 'miraqlum-operator' ), 'connection' ); }
        $this->start_account_link_or_return( $connection );
    }
    public function handle_test_draft(): void {
        $this->require_admin(); check_admin_referer( 'mqwc_test_draft' ); $connection = $this->connection->get();
        if ( empty( $connection['site_id'] ) || empty( $connection['control_token'] ) ) { $this->redirect_error( 'mqwc_not_connected', __( 'The site is not connected.', 'miraqlum-operator' ), 'diagnostics' ); }
        $this->redirect_result( $this->gateway->create_test_draft( (string) $connection['site_id'], (string) $connection['control_token'] ), 'draft_created', 'diagnostics' );
    }
    public function handle_health(): void {
        $this->require_admin(); check_admin_referer( 'mqwc_health' ); $local = $this->health->local_checks(); $connection = $this->connection->get(); $gateway = $this->health->gateway_check(); $remote = null;
        if ( ! is_wp_error( $gateway ) && ! empty( $connection['site_id'] ) && ! empty( $connection['control_token'] ) ) { $remote = $this->gateway->site_info( (string) $connection['site_id'], (string) $connection['control_token'] ); }
        set_transient( 'mqwc_health_' . get_current_user_id(), array( 'local' => $local, 'gateway' => $gateway, 'remote' => $remote, 'time' => gmdate( 'c' ) ), 5 * MINUTE_IN_SECONDS );
        wp_safe_redirect( $this->page_url( array( 'mqwc_notice' => 'health_checked' ), 'diagnostics' ) ); exit;
    }

    /** Either button closes the request for this user for good. The answer itself is not stored. */
    public function handle_review(): void {
        $this->require_admin(); check_admin_referer( 'mqwc_review' );
        update_user_meta( get_current_user_id(), $this->review_key(), 1 );
        if ( isset( $_POST['write'] ) ) {
            add_filter( 'allowed_redirect_hosts', static fn( array $hosts ): array => array_merge( $hosts, array( 'wordpress.org' ) ) );
            wp_safe_redirect( self::REVIEW_URL ); exit;
        }
        wp_safe_redirect( self::overview_url() ); exit;
    }
    private function review_key(): string { return OPTION_CONNECTION . '_review_closed'; }

    private function start_account_link_or_return( array $connection ): void {
        $site_id = (string) ( $connection['site_id'] ?? '' ); $control_token = (string) ( $connection['control_token'] ?? '' );
        if ( '' === $site_id || '' === $control_token ) { $this->redirect_error( 'mqwc_not_connected', __( 'The site is not connected.', 'miraqlum-operator' ), 'connection' ); }
        $claim = $this->gateway->start_account_link( $site_id, $control_token, $this->page_url( array( 'mqwc_notice' => 'account_linked' ), 'connection' ) );
        if ( is_wp_error( $claim ) ) { $this->audit->add( 'account_link_start', 'failed', wp_generate_uuid4(), (string) $claim->get_error_code() ); wp_safe_redirect( $this->page_url( array( 'mqwc_notice' => 'connected_account_pending', 'mqwc_info' => sanitize_key( (string) $claim->get_error_code() ) ), 'connection' ) ); exit; }
        $claim_url = isset( $claim['claim_url'] ) ? esc_url_raw( (string) $claim['claim_url'] ) : '';
        if ( '' === $claim_url || ! $this->is_gateway_url( $claim_url ) ) { $this->audit->add( 'account_link_start', 'failed', wp_generate_uuid4(), 'mqwc_invalid_claim_url' ); $this->redirect_error( 'mqwc_invalid_claim_url', Messages::explain( 'mqwc_invalid_claim_url' ), 'connection' ); }
        $this->audit->add( 'account_link_start', 'success', wp_generate_uuid4() ); wp_redirect( $claim_url, 302, DISPLAY_NAME ); exit;
    }
    private function clear_health_cache(): void { delete_transient( 'mqwc_health_' . get_current_user_id() ); }
    private function is_gateway_url( string $url ): bool { return 'https' === strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) && hash_equals( strtolower( (string) wp_parse_url( GATEWAY_URL, PHP_URL_HOST ) ), strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) ); }
    private function redirect_result( array|\WP_Error $result, string $success, string $tab ): void { if ( is_wp_error( $result ) ) { $this->redirect_error( (string) $result->get_error_code(), Messages::for_error( $result ), $tab ); } wp_safe_redirect( $this->page_url( array( 'mqwc_notice' => $success ), $tab ) ); exit; }
    private function redirect_error( string $code, string $message, string $tab ): void { wp_safe_redirect( $this->page_url( array( 'mqwc_error' => sanitize_key( $code ), 'mqwc_message' => rawurlencode( $message ) ), $tab ) ); exit; }
    private function page_url( array $args = array(), string $tab = 'overview' ): string { return add_query_arg( array_merge( array( 'page' => ADMIN_SLUG, 'tab' => $tab ), $args ), admin_url( 'admin.php' ) ); }
    private function current_tab(): string { $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; return in_array( $tab, array( 'overview', 'setup', 'connection', 'diagnostics' ), true ) ? $tab : 'overview'; }

    private function connection_state( array $connection ): array {
        if ( ! $this->connection->is_connected() ) {
            return array( 'status' => 'disconnected', 'label' => __( 'Not connected', 'miraqlum-operator' ), 'description' => __( 'WordPress access has not been connected to the MiraQlum Gateway.', 'miraqlum-operator' ), 'class' => 'is-disconnected' );
        }

        $site_id = (string) ( $connection['site_id'] ?? '' );
        $remote  = $this->gateway->site_info( $site_id, (string) ( $connection['control_token'] ?? '' ) );
        if ( ! $this->connection->is_connected() || $this->connection->get() !== $connection ) {
            return array( 'status' => 'disconnected', 'label' => __( 'Not connected', 'miraqlum-operator' ), 'description' => __( 'Local WordPress access changed while the connection was being checked. Review the current Connection state.', 'miraqlum-operator' ), 'class' => 'is-disconnected' );
        }
        if ( is_wp_error( $remote ) ) {
            $code = (string) $remote->get_error_code();
            if ( 'site_not_connected' === $code ) {
                return array( 'status' => 'revoked', 'label' => __( 'Connection unavailable', 'miraqlum-operator' ), 'description' => __( 'MiraQlum no longer accepts this site’s connection. Open Connection, disconnect the site, save your permissions again and connect. Your content stays in WordPress.', 'miraqlum-operator' ), 'class' => 'is-error' );
            }
            return array( 'status' => 'unknown', 'label' => __( 'Verification needed', 'miraqlum-operator' ), 'description' => __( 'MiraQlum could not check this connection just now. Nothing was changed. Reload this page in a few minutes.', 'miraqlum-operator' ), 'class' => 'is-unknown' );
        }

        $evidence        = is_array( $remote['miraqlum_connection'] ?? null ) ? $remote['miraqlum_connection'] : array();
        $exact_site      = isset( $evidence['site_id'] ) && hash_equals( $site_id, (string) $evidence['site_id'] );
        $access_verified = 'connected' === ( $evidence['gateway_status'] ?? '' ) && 'verified' === ( $evidence['wordpress_access'] ?? '' );
        if ( $exact_site && $access_verified && 'linked' === ( $evidence['account_link_status'] ?? '' ) ) {
            return array( 'status' => 'connected', 'label' => __( 'Connected', 'miraqlum-operator' ), 'description' => __( 'WordPress access is verified and this site is linked to a MiraQlum account.', 'miraqlum-operator' ), 'class' => 'is-connected' );
        }
        if ( $exact_site && $access_verified && 'pending' === ( $evidence['account_link_status'] ?? '' ) ) {
            return array( 'status' => 'gateway_connected', 'label' => __( 'WordPress connected — account link required', 'miraqlum-operator' ), 'description' => __( 'Secure WordPress access is ready. Complete the browser sign-in to link this site to the correct MiraQlum account.', 'miraqlum-operator' ), 'class' => 'is-pending' );
        }
        return array( 'status' => 'unknown', 'label' => __( 'Verification needed', 'miraqlum-operator' ), 'description' => __( 'MiraQlum could not confirm the full connection. Open Connection and continue with account sign-in. If this does not help, run a Health Check under Diagnostics & Audit.', 'miraqlum-operator' ), 'class' => 'is-unknown' );
    }

    public function render_page(): void {
        $this->require_admin(); $connection = $this->connection->get(); $health = get_transient( 'mqwc_health_' . get_current_user_id() ); $tab = $this->current_tab(); $connection_state = $this->connection_state( $connection );
        $error = isset( $_GET['mqwc_error'] ) ? sanitize_key( wp_unslash( $_GET['mqwc_error'] ) ) : ''; $message = isset( $_GET['mqwc_message'] ) ? sanitize_text_field( wp_unslash( $_GET['mqwc_message'] ) ) : ''; $notice = isset( $_GET['mqwc_notice'] ) ? sanitize_key( wp_unslash( $_GET['mqwc_notice'] ) ) : ''; $info = isset( $_GET['mqwc_info'] ) ? sanitize_key( wp_unslash( $_GET['mqwc_info'] ) ) : '';
        if ( 'account_linked' === $notice ) { $this->clear_health_cache(); }
        ?>
        <div class="wrap mqwc-admin">
            <header class="mqwc-header"><div class="mqwc-brand"><img src="<?php echo esc_url( plugin_dir_url( PLUGIN_FILE ) . 'assets/miraqlum-menu-icon.png' ); ?>" width="40" height="40" alt=""><div><h1><?php echo esc_html( DISPLAY_NAME ); ?></h1><p><?php echo esc_html__( 'AI-powered WordPress management through MCP', 'miraqlum-operator' ); ?></p></div></div><div class="mqwc-header-side"><a class="mqwc-help" href="<?php echo esc_url( self::HELP_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Help', 'miraqlum-operator' ); ?></a><span class="mqwc-version"><?php
                /* translators: %s: plugin version number. */
                echo esc_html( sprintf( __( 'Plugin version v%s', 'miraqlum-operator' ), VERSION ) . ( 'dev' === CHANNEL ? ' · DEV' : '' ) );
            ?></span></div></header>
            <hr class="wp-header-end">
            <nav class="mqwc-tabs" aria-label="<?php echo esc_attr__( 'MiraQlum sections', 'miraqlum-operator' ); ?>"><?php foreach ( array( 'overview' => __( 'Overview', 'miraqlum-operator' ), 'setup' => __( 'Setup Guide', 'miraqlum-operator' ), 'connection' => __( 'Connection', 'miraqlum-operator' ), 'diagnostics' => __( 'Diagnostics & Audit', 'miraqlum-operator' ) ) as $key => $label ) : ?><a href="<?php echo esc_url( $this->page_url( array(), $key ) ); ?>" <?php echo $tab === $key ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a><?php endforeach; ?></nav>
            <?php $this->render_notices( $error, $message, $notice, $info, $connection_state ); ?>
            <main><?php if ( 'setup' === $tab ) { $this->render_setup(); } elseif ( 'connection' === $tab ) { $this->render_connection( $connection, $connection_state ); } elseif ( 'diagnostics' === $tab ) { $this->render_diagnostics( is_array( $health ) ? $health : array() ); } else { $this->render_overview( $connection, $connection_state ); } ?></main>
        </div><?php
    }

    private function render_notices( string $error, string $message, string $notice, string $info, array $connection_state ): void {
        if ( $error ) { $known = Messages::explain( $error ); echo '<div class="notice notice-error"><p>' . esc_html( '' !== $known ? $known : $message ) . '</p>'; $this->code_line( $error ); echo '</div>'; }
        $messages = array( 'access_reconnected' => __( 'WordPress access reconnected for the existing MiraQlum Site ID.', 'miraqlum-operator' ), 'draft_created' => __( 'The unpublished test draft was created.', 'miraqlum-operator' ), 'health_checked' => __( 'The connection checks finished.', 'miraqlum-operator' ), 'disconnected' => __( 'Local access and server-side revocation were confirmed.', 'miraqlum-operator' ) );
        if ( isset( $messages[ $notice ] ) ) { echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $messages[ $notice ] ) . '</p></div>'; }
        if ( 'account_linked' === $notice && 'connected' === ( $connection_state['status'] ?? '' ) ) { echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'MiraQlum account linked and verified successfully.', 'miraqlum-operator' ) . '</p></div>'; }
        if ( 'account_linked' === $notice && 'connected' !== ( $connection_state['status'] ?? '' ) ) { echo '<div class="notice notice-warning"><p>' . esc_html__( 'You signed in, but MiraQlum could not confirm the account link yet. Reload this page. If the status stays the same, use Continue with account sign-in below.', 'miraqlum-operator' ) . '</p></div>'; }
        if ( 'connected_account_pending' === $notice ) { echo '<div class="notice notice-warning"><p>' . esc_html__( 'WordPress is connected, but your MiraQlum account is not linked yet. Use Continue with account sign-in below to try again.', 'miraqlum-operator' ) . '</p>'; if ( $info ) { $known = Messages::explain( $info ); if ( '' !== $known ) { echo '<p>' . esc_html( $known ) . '</p>'; } $this->code_line( $info ); } echo '</div>'; }
    }

    private function code_line( string $code ): void { echo '<p class="mqwc-code">' . esc_html__( 'Technical code:', 'miraqlum-operator' ) . ' <code>' . esc_html( $code ) . '</code></p>'; }

    private function render_overview( array $connection, array $connection_state ): void {
        $connected = 'connected' === ( $connection_state['status'] ?? '' ); $local_connected = $this->connection->is_connected(); $site_id = (string) ( $connection['site_id'] ?? '' ); ?>
        <section class="mqwc-hero"><div class="mqwc-hero-copy"><span class="mqwc-eyebrow"><?php echo esc_html__( 'WordPress, connected responsibly', 'miraqlum-operator' ); ?></span><h2><?php echo esc_html__( 'Your AI can work on your WordPress site.', 'miraqlum-operator' ); ?></h2><p class="mqwc-lead"><?php echo esc_html__( 'One MiraQlum connection. Supported WordPress work, verified results.', 'miraqlum-operator' ); ?></p><p><?php echo esc_html__( 'Ask once. MiraQlum handles the authorized task and verifies the result.', 'miraqlum-operator' ); ?></p><a class="button button-primary" href="<?php echo esc_url( $this->page_url( array(), $connected ? 'setup' : 'connection' ) ); ?>"><?php echo esc_html( $connected ? __( 'Open setup guide', 'miraqlum-operator' ) : __( 'Connect this site', 'miraqlum-operator' ) ); ?></a></div>
        <div class="mqwc-journey" aria-label="<?php echo esc_attr__( 'WordPress connects to ChatGPT and Claude AI through MiraQlum', 'miraqlum-operator' ); ?>"><div class="mqwc-node"><span class="dashicons dashicons-wordpress"></span><strong><?php echo esc_html__( 'WordPress site', 'miraqlum-operator' ); ?></strong><small><?php echo esc_html__( 'Secure site connection', 'miraqlum-operator' ); ?></small></div><span class="mqwc-arrow">→</span><div class="mqwc-node mqwc-node-hub"><img src="<?php echo esc_url( plugin_dir_url( PLUGIN_FILE ) . 'assets/miraqlum-symbol.png' ); ?>" alt=""><strong>MiraQlum</strong><small><?php echo esc_html__( 'Controlled MCP hub', 'miraqlum-operator' ); ?></small></div><span class="mqwc-arrow mqwc-arrow-back">←</span><div class="mqwc-ai-stack"><div><strong>ChatGPT</strong></div><div><strong><?php echo esc_html__( 'Claude AI', 'miraqlum-operator' ); ?></strong></div><small><?php echo esc_html__( 'Connect with Google', 'miraqlum-operator' ); ?></small></div><p class="mqwc-trust"><span class="dashicons dashicons-shield"></span><?php echo esc_html__( 'Secure OAuth 2.0 sign-in', 'miraqlum-operator' ); ?></p></div></section>
        <section class="mqwc-card-grid"><article class="mqwc-card"><span class="mqwc-kicker"><?php echo esc_html__( 'Connection', 'miraqlum-operator' ); ?></span><div class="mqwc-status <?php echo esc_attr( (string) ( $connection_state['class'] ?? 'is-unknown' ) ); ?>"><span></span><?php echo esc_html( (string) ( $connection_state['label'] ?? '' ) ); ?></div><p><?php echo esc_html( (string) ( $connection_state['description'] ?? '' ) ); ?></p><?php if ( $local_connected && $site_id ) : ?><div class="mqwc-compact-id"><code><?php echo esc_html( $site_id ); ?></code><?php $this->copy_button( $site_id ); ?></div><?php endif; ?></article><article class="mqwc-card"><span class="mqwc-kicker"><?php echo esc_html__( 'Next step', 'miraqlum-operator' ); ?></span><h3><?php echo esc_html( $connected ? __( 'Connect your AI assistant', 'miraqlum-operator' ) : __( 'Finish the MiraQlum connection', 'miraqlum-operator' ) ); ?></h3><p><?php echo esc_html( $connected ? __( 'Use the guided ChatGPT or Claude AI instructions, then start with a read-only WordPress request.', 'miraqlum-operator' ) : __( 'Open Connection to complete or verify WordPress access and MiraQlum account linking.', 'miraqlum-operator' ) ); ?></p><a href="<?php echo esc_url( $this->page_url( array(), $connected ? 'setup' : 'connection' ) ); ?>"><?php echo esc_html( $connected ? __( 'View setup guide', 'miraqlum-operator' ) : __( 'Open connection', 'miraqlum-operator' ) ); ?> →</a></article></section><?php
        $this->render_extra_card( $connected );
        if ( $connected && ! get_user_meta( get_current_user_id(), $this->review_key(), true ) && Site_Authority::has_completed_changes( self::REVIEW_AFTER_CHANGES ) ) { $this->render_review_card(); }
    }

    private function render_review_card(): void {
        ?>
        <section class="mqwc-card mqwc-review">
            <p><?php echo esc_html__( 'Is MiraQlum useful to you? We would appreciate an honest review on WordPress.org.', 'miraqlum-operator' ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <input type="hidden" name="action" value="mqwc_review">
                <?php wp_nonce_field( 'mqwc_review' ); ?>
                <button type="submit" class="button" name="write" value="1" formtarget="_blank" data-mqwc-review><?php echo esc_html__( 'Write a review', 'miraqlum-operator' ); ?></button>
                <button type="submit" class="button-link"><?php echo esc_html__( 'Don\'t show again', 'miraqlum-operator' ); ?></button>
            </form>
        </section>
        <?php
    }

    private function render_extra_card( bool $connected ): void {
        $plugin = 'miraqlum-operator-extra/miraqlum-operator-extra.php';
        $active = is_plugin_active( $plugin ) || defined( 'MiraQlum\\OperatorExtra\\PLUGIN_FILE' );
        $installed = $active || array_key_exists( $plugin, get_plugins() );
        $status = $active && is_callable( array( '\\MiraQlum\\OperatorExtra\\Authority', 'status' ) ) ? \MiraQlum\OperatorExtra\Authority::status() : array();
        $ready = $connected && ! empty( $status['active'] ) && ! empty( $status['scopes'] ) && 'ready' === ( $status['sync_state'] ?? '' );
        $url = '';
        if ( $active ) {
            $url = menu_page_url( 'miraqlum-operator-extra', false );
            $button = __( 'Open Extra settings', 'miraqlum-operator' );
            if ( $ready ) {
                $description = __( 'Ready to use. Ask for a task in your existing AI conversation.', 'miraqlum-operator' );
            } elseif ( $connected && 'saved' === ( $status['sync_state'] ?? '' ) ) {
                $description = __( 'Your permissions are saved. Continue in your existing AI conversation and review your first task there.', 'miraqlum-operator' );
            } else {
                $description = __( 'Extra is active. Open its settings to review this site’s connection and the tasks your AI can perform.', 'miraqlum-operator' );
            }
        } elseif ( $installed ) {
            $description = __( 'Extra is installed. Activate it on the WordPress Plugins screen, then choose the tasks you want to allow.', 'miraqlum-operator' );
            if ( current_user_can( 'activate_plugins' ) ) {
                $url = add_query_arg( 's', 'MiraQlum Operator Extra', self_admin_url( 'plugins.php' ) );
            }
            $button = __( 'View installed plugins', 'miraqlum-operator' );
        } else {
            $url = 'https://github.com/miraqlum/miraqlum-operator-extra/releases/latest/download/miraqlum-operator-extra.zip';
            $button = __( 'Download Extra ZIP', 'miraqlum-operator' );
            $description = __( 'Use your existing AI connection to install and update supported plugins and themes, or restore a supported plugin version. With a compatible plugin, you can also add tracking codes, pixels, chat widgets and site verification tags.', 'miraqlum-operator' );
        }
        ?>
        <section class="mqwc-card mqwc-extra" aria-labelledby="mqwc-extra-title">
            <img class="mqwc-extra-icon" src="<?php echo esc_url( plugins_url( 'assets/miraqlum-operator-extra-icon.png', PLUGIN_FILE ) ); ?>" width="48" height="48" alt="">
            <div class="mqwc-extra-copy">
                <h2 id="mqwc-extra-title"><?php echo esc_html__( 'MiraQlum Operator Extra', 'miraqlum-operator' ); ?></h2>
                <?php if ( ! $installed ) : ?><p class="mqwc-extra-intro"><?php echo esc_html__( 'Free, optional add-on', 'miraqlum-operator' ); ?></p><?php endif; ?>
                <p><?php echo esc_html( $description ); ?></p>
                <?php if ( ! $installed ) : ?><p class="description"><?php echo esc_html__( 'In WordPress: Plugins → Add New → Upload Plugin → Choose ZIP → Install Now → Activate → Choose permissions in Extra. Operator also works on its own.', 'miraqlum-operator' ); ?></p><?php endif; ?>
            </div>
            <?php if ( $url ) : ?><a class="button" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $button ); ?></a><?php endif; ?>
        </section>
        <?php
    }

    private function render_setup(): void {
        $mcp_url = untrailingslashit( GATEWAY_URL ) . '/mcp'; ?>
        <section class="mqwc-section-heading"><span class="mqwc-eyebrow"><?php echo esc_html__( 'Three clear stages', 'miraqlum-operator' ); ?></span><h2><?php echo esc_html__( 'Set up MiraQlum', 'miraqlum-operator' ); ?></h2><p><?php echo esc_html__( 'One MiraQlum connection. Supported WordPress work, verified results.', 'miraqlum-operator' ); ?></p></section>
        <section class="mqwc-card mqwc-stage"><span class="mqwc-step">1</span><div><h3><?php echo esc_html__( 'Connect your WordPress site', 'miraqlum-operator' ); ?></h3><p><?php echo esc_html__( 'Connect WordPress access, then use Google sign-in to link your MiraQlum Operator account.', 'miraqlum-operator' ); ?></p><p><?php echo esc_html__( 'Connecting uses a site-local, revocable Connector credential after you choose the local permissions. It does not create a new WordPress Application Password. Selected task data may be shared with the service and your AI client. Review the service terms and privacy notice before connecting.', 'miraqlum-operator' ); ?></p><a class="button" href="<?php echo esc_url( $this->page_url( array(), 'connection' ) ); ?>"><?php echo esc_html__( 'Open connection settings', 'miraqlum-operator' ); ?></a></div></section>
        <section class="mqwc-card mqwc-stage"><span class="mqwc-step">2</span><div class="mqwc-stage-body"><h3><?php echo esc_html__( 'Connect your AI assistant', 'miraqlum-operator' ); ?></h3><div class="mqwc-copy-grid"><div><?php $this->copy_field( 'connection-name', __( 'Connection name', 'miraqlum-operator' ), DISPLAY_NAME ); ?></div><div><?php $this->copy_field( 'mcp-url', __( 'MCP Server URL', 'miraqlum-operator' ), $mcp_url ); ?></div></div>
        <p><?php echo esc_html__( 'Use your AI client’s supported custom MCP connection workflow. Enter the server URL, complete its OAuth consent and Google sign-in, then select MiraQlum for the WordPress request. Availability depends on your client, plan and workspace policy.', 'miraqlum-operator' ); ?></p>
        <p><a href="https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Official ChatGPT setup guide', 'miraqlum-operator' ); ?></a> · <a href="https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'Official Claude setup guide', 'miraqlum-operator' ); ?></a></p><p class="description"><?php echo esc_html__( 'Do not paste a WordPress password, API key or client secret into a chat. Your AI client manages its own connection permissions.', 'miraqlum-operator' ); ?></p></div></section>
        <section class="mqwc-card mqwc-stage"><span class="mqwc-step">3</span><div class="mqwc-stage-body"><h3><?php echo esc_html__( 'Try MiraQlum', 'miraqlum-operator' ); ?></h3>
        <?php $this->prompt_card( 'first-prompt', __( 'Try your first WordPress task', 'miraqlum-operator' ), __( 'Read-only. No changes.', 'miraqlum-operator' ), __( 'Use only my MiraQlum Operator connection to list the pages on my connected WordPress website. Do not change anything. If MiraQlum Operator is unavailable, tell me instead of using another WordPress tool.', 'miraqlum-operator' ) ); ?>
        <?php $this->prompt_card( 'usage-prompt', __( 'View your MiraQlum usage', 'miraqlum-operator' ), __( 'Daily allowance, reset, bonuses, connected sites.', 'miraqlum-operator' ), __( 'Using only my MiraQlum Operator connection, show my daily usage, remaining allowance, next reset time, available and activated bonuses, and usage broken down by connected WordPress website. Present the results as a clear visual dashboard. Do not activate any bonuses.', 'miraqlum-operator' ) ); ?>
        <p class="description"><?php echo esc_html__( 'Your AI client controls visual presentation. If charts are unsupported, a clear table is sufficient. The usage prompt does not activate a bonus.', 'miraqlum-operator' ); ?></p>
        <p class="mqwc-callout"><strong><?php echo esc_html__( 'Ask once. MiraQlum handles the authorized task and verifies the result.', 'miraqlum-operator' ); ?></strong></p><p><?php echo esc_html__( 'Your AI client’s connection permissions and new higher-risk or out-of-scope actions may require separate confirmation. MiraQlum still validates account, site and WordPress authority and exact results; it does not request an additional approval for every internal step of the same bounded task.', 'miraqlum-operator' ); ?></p></div></section>
        <section class="mqwc-card"><h3><?php echo esc_html__( 'Optional — Enable Elementor editing', 'miraqlum-operator' ); ?></h3><p><?php echo esc_html__( 'If you use Elementor, go to WordPress Admin → Elementor → Elementor MCP, then turn on Enable MCP access. That is it for MiraQlum Operator. You do not need to generate an Elementor connection prompt or create a separate Elementor MCP connection in ChatGPT or Claude. Your existing MiraQlum connection discovers supported native Elementor capabilities.', 'miraqlum-operator' ); ?></p><p class="description"><?php echo esc_html__( 'Availability depends on the Elementor version, native MCP support, WordPress permissions and qualified abilities. This optional step is not needed for Core/Gutenberg editing.', 'miraqlum-operator' ); ?></p></section>
        <p class="mqwc-service-links"><a href="https://operator.miraqlum.com/terms-of-service/"><?php echo esc_html__( 'Terms', 'miraqlum-operator' ); ?></a> · <a href="https://operator.miraqlum.com/privacy-notice/"><?php echo esc_html__( 'Privacy', 'miraqlum-operator' ); ?></a> · <a href="https://operator.miraqlum.com/data-processing-agreement/"><?php echo esc_html__( 'DPA', 'miraqlum-operator' ); ?></a> · <a href="https://operator.miraqlum.com/plans/"><?php echo esc_html__( 'Plans', 'miraqlum-operator' ); ?></a> · <a href="mailto:support@operator.miraqlum.com"><?php echo esc_html__( 'Support', 'miraqlum-operator' ); ?></a></p>
        <?php
    }

    private function prompt_card( string $id, string $title, string $description, string $prompt ): void {
        /* translators: %s: the title of the prompt to copy. */
        $copy_label = sprintf( __( 'Copy: %s', 'miraqlum-operator' ), $title ); ?>
        <div class="mqwc-prompt-card"><h4><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $title ); ?></label></h4><p id="<?php echo esc_attr( $id . '-description' ); ?>"><?php echo esc_html( $description ); ?></p><textarea id="<?php echo esc_attr( $id ); ?>" rows="5" readonly aria-describedby="<?php echo esc_attr( $id . '-description' ); ?>"><?php echo esc_textarea( $prompt ); ?></textarea><button type="button" class="button" data-mqwc-copy="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $copy_label ); ?>"><?php echo esc_html__( 'Copy', 'miraqlum-operator' ); ?></button><span class="mqwc-copy-status" role="status" aria-live="polite"></span></div>
        <?php
    }


    private function render_connection( array $connection, array $connection_state ): void { require __DIR__ . '/authority-ui.php'; $local_connected = $this->connection->is_connected(); $revocation_pending = $this->connection->revocation_pending(); $fully_connected = 'connected' === ( $connection_state['status'] ?? '' ); $site_id = (string) ( $connection['site_id'] ?? '' ); ?>
        <?php if ( $revocation_pending ) : ?><div class="notice notice-warning"><p><?php echo esc_html__( 'Local WordPress access is revoked. Server-side cleanup is pending and retries automatically. Keep this plugin installed until confirmation. You can retry now.', 'miraqlum-operator' ); ?></p></div><?php endif; ?>
        <section class="mqwc-section-heading"><span class="mqwc-eyebrow"><?php echo esc_html__( 'Site access', 'miraqlum-operator' ); ?></span><h2><?php echo esc_html__( 'Connection', 'miraqlum-operator' ); ?></h2><p><?php echo esc_html__( 'Manage this WordPress site’s MiraQlum connection and account link.', 'miraqlum-operator' ); ?></p></section>
        <section class="mqwc-card mqwc-status-card"><div><span class="mqwc-status <?php echo esc_attr( (string) ( $connection_state['class'] ?? 'is-unknown' ) ); ?>"><span></span><?php echo esc_html( (string) ( $connection_state['label'] ?? '' ) ); ?></span><h3><?php echo esc_html__( 'MiraQlum WordPress connection', 'miraqlum-operator' ); ?></h3><p><?php echo esc_html( (string) ( $connection_state['description'] ?? '' ) ); ?></p></div><dl><div><dt><?php echo esc_html__( 'Plugin version', 'miraqlum-operator' ); ?></dt><dd><code>v<?php echo esc_html( VERSION ); ?></code></dd></div><?php if ( $local_connected && $site_id ) : ?><div><dt><?php echo esc_html__( 'Site ID', 'miraqlum-operator' ); ?></dt><dd class="mqwc-inline-copy"><code><?php echo esc_html( $site_id ); ?></code><?php $this->copy_button( $site_id ); ?></dd></div><?php endif; ?></dl></section>
        <section class="mqwc-card mqwc-connection-steps"><h3><?php echo esc_html__( 'Complete the connection', 'miraqlum-operator' ); ?></h3><ol><li class="<?php echo $local_connected ? 'is-complete' : 'is-current'; ?>"><strong><?php echo esc_html__( 'Connect WordPress access', 'miraqlum-operator' ); ?></strong><span><?php echo esc_html( $local_connected ? __( 'Gateway access is configured.', 'miraqlum-operator' ) : __( 'Creates dedicated, revocable WordPress access.', 'miraqlum-operator' ) ); ?></span></li><li class="<?php echo $fully_connected ? 'is-complete' : ( $local_connected ? 'is-current' : '' ); ?>"><strong><?php echo esc_html__( 'Link the MiraQlum account', 'miraqlum-operator' ); ?></strong><span><?php echo esc_html( $fully_connected ? __( 'Account ownership is verified.', 'miraqlum-operator' ) : __( 'Requires browser sign-in and consent for the correct account.', 'miraqlum-operator' ) ); ?></span></li></ol><?php if ( ! $local_connected ) : ?><?php $this->action_form( 'mqwc_connect', __( 'Connect WordPress and continue', 'miraqlum-operator' ), 'button button-primary' ); ?><?php elseif ( ! $fully_connected ) : ?><?php $this->action_form( 'mqwc_link_account', __( 'Continue with account sign-in', 'miraqlum-operator' ), 'button button-primary' ); ?><?php else : ?><p class="mqwc-callout mqwc-callout-success"><?php echo esc_html__( 'The WordPress site and MiraQlum account link are both verified. AI client sessions are managed separately in ChatGPT or Claude AI.', 'miraqlum-operator' ); ?></p><?php endif; ?><details class="mqwc-details"><summary><?php echo esc_html__( 'Advanced / Recovery', 'miraqlum-operator' ); ?></summary><?php if ( $local_connected ) : ?><p><?php echo esc_html__( 'Repair the existing WordPress access if the credential needs recovery. Your Site ID stays the same.', 'miraqlum-operator' ); ?></p><?php $this->action_form( 'mqwc_reconnect_access', __( 'Reconnect WordPress access', 'miraqlum-operator' ) ); ?><?php else : ?><p><?php echo esc_html__( 'Recovery actions become available after WordPress access has been created.', 'miraqlum-operator' ); ?></p><?php endif; ?></details></section>
        <section class="mqwc-card"><h3><?php echo esc_html__( 'Updating or removing MiraQlum Operator', 'miraqlum-operator' ); ?></h3><p><?php echo esc_html__( 'Update MiraQlum Operator on the WordPress Plugins screen, like any other plugin.', 'miraqlum-operator' ); ?></p><p><?php echo esc_html__( 'Do not Disconnect, save permissions again or Reconnect: your existing Site ID and connection are preserved. Plugin and theme administration stays in your local WordPress dashboard. To stop site access or remove the plugin, use Disconnect first, wait for confirmed server-side revocation, then deactivate/remove it. Deactivation closes the local Connector entry and invalidates its grant. Native website content is preserved. Disconnect does not necessarily cancel a subscription or erase historical account, security or task records.', 'miraqlum-operator' ); ?></p></section>
        <?php if ( $local_connected || $revocation_pending || ( $site_id && ! empty( $connection['control_token'] ) ) ) : ?><section class="mqwc-card mqwc-danger"><h3><?php echo esc_html__( 'Disconnect site', 'miraqlum-operator' ); ?></h3><p><?php echo esc_html__( 'Disconnect the site and revoke its dedicated WordPress access. Existing content stays in WordPress.', 'miraqlum-operator' ); ?></p><?php $this->action_form( 'mqwc_disconnect', $revocation_pending ? __( 'Retry server-side revocation', 'miraqlum-operator' ) : __( 'Disconnect', 'miraqlum-operator' ), 'button mqwc-button-danger' ); ?></section><?php endif;
    }

    private function render_diagnostics( array $health ): void {
        $statuses = array(
            'success' => __( 'Success', 'miraqlum-operator' ),
            'failed'  => __( 'Failed', 'miraqlum-operator' ),
            'pending' => __( 'Pending', 'miraqlum-operator' ),
        );
        ?>
        <section class="mqwc-section-heading"><span class="mqwc-eyebrow"><?php echo esc_html__( 'Technical checks', 'miraqlum-operator' ); ?></span><h2><?php echo esc_html__( 'Diagnostics & Audit', 'miraqlum-operator' ); ?></h2><p><?php echo esc_html__( 'Check the connection and review recent local connector activity.', 'miraqlum-operator' ); ?></p></section>
        <div class="mqwc-card-grid"><section class="mqwc-card"><h3><?php echo esc_html__( 'Connection health', 'miraqlum-operator' ); ?></h3><p><?php echo esc_html__( 'Check the connection and supported WordPress access.', 'miraqlum-operator' ); ?></p><?php $this->action_form( 'mqwc_health', __( 'Run Health Check', 'miraqlum-operator' ) ); ?></section><?php if ( $this->connection->is_connected() ) : ?><section class="mqwc-card"><h3><?php echo esc_html__( 'Write-access test', 'miraqlum-operator' ); ?></h3><p><?php echo esc_html__( 'Create one unpublished test post to verify write access. The draft stays in WordPress until you remove it.', 'miraqlum-operator' ); ?></p><?php $this->action_form( 'mqwc_test_draft', __( 'Create Test Draft', 'miraqlum-operator' ) ); ?></section><?php endif; ?></div>
        <section class="mqwc-card"><h3><?php echo esc_html__( 'Health Check results', 'miraqlum-operator' ); ?></h3><?php $this->render_health( $health ); ?></section><section class="mqwc-card"><h3><?php echo esc_html__( 'Recent local audit', 'miraqlum-operator' ); ?></h3><div class="mqwc-table-wrap"><table class="widefat striped mqwc-log"><thead><tr><th><?php echo esc_html__( 'Time', 'miraqlum-operator' ); ?></th><th><?php echo esc_html__( 'Action', 'miraqlum-operator' ); ?></th><th><?php echo esc_html__( 'Status', 'miraqlum-operator' ); ?></th><th><?php echo esc_html__( 'Info', 'miraqlum-operator' ); ?></th></tr></thead><tbody><?php foreach ( array_slice( $this->audit->all(), 0, 10 ) as $entry ) :
            $state = (string) ( $entry['status'] ?? '' );
            $code  = (string) ( $entry['error_code'] ?? '' );
            $about = Messages::explain( $code );
            ?><tr><td title="<?php echo esc_attr( (string) ( $entry['time'] ?? '' ) ); ?>"><?php echo esc_html( Messages::local_time( (string) ( $entry['time'] ?? '' ) ) ); ?></td><td title="<?php echo esc_attr( (string) ( $entry['action'] ?? '' ) ); ?>"><?php echo esc_html( Messages::action( (string) ( $entry['action'] ?? '' ) ) ); ?></td><td title="<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $statuses[ $state ] ?? $state ); ?></td><td><?php echo esc_html( $about ); ?><?php if ( '' !== $code ) : ?> <code class="mqwc-code"><?php echo esc_html( $code ); ?></code><?php endif; ?></td></tr><?php endforeach; ?></tbody></table></div></section><?php
    }

    private function action_form( string $action, string $label, string $class = 'button' ): void { ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="mqwc-action-form"><input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>"><?php wp_nonce_field( $action ); ?><button type="submit" class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></button></form><?php }
    private function copy_field( string $id, string $label, string $value ): void { ?><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label><div class="mqwc-copy"><input id="<?php echo esc_attr( $id ); ?>" type="text" readonly value="<?php echo esc_attr( $value ); ?>"><button type="button" class="button" data-mqwc-copy="<?php echo esc_attr( $id ); ?>" aria-live="polite"><?php echo esc_html__( 'Copy', 'miraqlum-operator' ); ?></button></div><?php }
    private function copy_button( string $value ): void { ?><button type="button" class="mqwc-icon-copy" data-mqwc-value="<?php echo esc_attr( $value ); ?>" aria-label="<?php echo esc_attr__( 'Copy Site ID', 'miraqlum-operator' ); ?>" aria-live="polite"><span class="dashicons dashicons-admin-page"></span></button><?php }

    private function render_health( array $health ): void {
        if ( empty( $health ) ) { echo '<p class="mqwc-muted">' . esc_html__( 'Health Check has not been run yet.', 'miraqlum-operator' ) . '</p>'; return; }
        $local = is_array( $health['local'] ?? null ) ? $health['local'] : array(); $gateway = $health['gateway'] ?? null; $remote = $health['remote'] ?? null;
        $observed = static fn( string $key ): ?bool => is_bool( $local[ $key ] ?? null ) ? $local[ $key ] : null;
        $checks = array(
            __( 'Home URL uses HTTPS', 'miraqlum-operator' ) => $observed( 'home_url_https' ),
            __( 'WordPress detects SSL', 'miraqlum-operator' ) => $observed( 'wordpress_detects_ssl' ),
            __( 'WordPress REST', 'miraqlum-operator' ) => $observed( 'rest' ),
            __( 'Local WordPress administrator access', 'miraqlum-operator' ) => $observed( 'write_permission' ),
            __( 'Local Site Authority permission is active', 'miraqlum-operator' ) => $observed( 'local_authority_active' ),
            __( 'Delegated WordPress user is eligible', 'miraqlum-operator' ) => $observed( 'local_authority_actor_eligible' ),
            __( 'Site and channel binding is valid', 'miraqlum-operator' ) => $observed( 'local_authority_binding_valid' ),
            __( 'Connector-only credential is present', 'miraqlum-operator' ) => $observed( 'local_authority_credential_present' ),
            __( 'Gateway', 'miraqlum-operator' ) => is_wp_error( $gateway ) ? false : ( is_array( $gateway ) && is_bool( $gateway['ok'] ?? null ) ? $gateway['ok'] : null ),
        );
        if ( $this->connection->is_connected() ) { $checks[ __( 'Authenticated Connector request', 'miraqlum-operator' ) ] = is_wp_error( $remote ) ? false : ( is_array( $remote ) && is_bool( $remote['ok'] ?? null ) ? $remote['ok'] : null ); }
        echo '<div class="mqwc-table-wrap"><table class="widefat striped"><tbody>';
        foreach ( $checks as $label => $pass ) {
            $status = null === $pass ? __( 'NOT CHECKED', 'miraqlum-operator' ) : ( $pass ? __( 'PASS', 'miraqlum-operator' ) : __( 'FAIL', 'miraqlum-operator' ) );
            echo '<tr><td>' . esc_html( $label ) . '</td><td><span class="mqwc-result ' . esc_attr( null === $pass ? '' : ( $pass ? 'is-pass' : 'is-fail' ) ) . '">' . esc_html( $status ) . '</span></td></tr>';
        }
        $abilities = $observed( 'native_abilities_available' );
        $availability = null === $abilities ? __( 'NOT CHECKED', 'miraqlum-operator' ) : ( $abilities ? __( 'AVAILABLE', 'miraqlum-operator' ) : __( 'NOT AVAILABLE', 'miraqlum-operator' ) );
        echo '<tr><td>' . esc_html__( 'Native WordPress Abilities (optional)', 'miraqlum-operator' ) . '</td><td>' . esc_html( $availability ) . '</td></tr>';
        $unknown = __( 'unknown', 'miraqlum-operator' );
        echo '<tr><td>' . esc_html__( 'WordPress version', 'miraqlum-operator' ) . '</td><td><code>' . esc_html( (string) ( $local['wp_version'] ?? $unknown ) ) . '</code></td></tr><tr><td>' . esc_html__( 'Environment type', 'miraqlum-operator' ) . '</td><td><code>' . esc_html( (string) ( $local['environment_type'] ?? $unknown ) ) . '</code></td></tr></tbody></table></div>';
        $diagnosis = is_array( $local['diagnosis'] ?? null ) ? $local['diagnosis'] : array(); if ( ! empty( $diagnosis['code'] ) ) { echo '<p><strong>' . esc_html__( 'Diagnosis:', 'miraqlum-operator' ) . '</strong> ' . esc_html( (string) ( $diagnosis['message'] ?? '' ) ) . '</p>'; $this->code_line( (string) $diagnosis['code'] ); }
        foreach ( array( $gateway, $remote ) as $problem ) { if ( is_wp_error( $problem ) ) { echo '<p>' . esc_html( Messages::for_error( $problem ) ) . '</p>'; $this->code_line( (string) $problem->get_error_code() ); } }
    }
}
