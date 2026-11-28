<?php
namespace MiraQlum\WPConnector;
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Pins ONLY already-present first-party service script tags; never inserts a script. */
final class Portal_Integrity {
    private static function fragments(): array {
        $hashes = require __DIR__ . '/portal-integrity.php';
        $fragments = array();
        foreach ( $hashes as $name => $hash ) {
            if ( ! str_ends_with( $name, '.js' ) ) { continue; }
            $tag = trim( wp_get_script_tag( array( 'src' => GATEWAY_URL . '/web/assets/' . $name, 'integrity' => $hash, 'crossorigin' => 'anonymous', 'defer' => true ) ) );
            $fragments[ $tag ] = '<!--mqsa-pinned-' . hash( 'sha256', $tag ) . '-->';
        }
        return $fragments;
    }
    public static function placeholders( string $html ): string {
        $fragments = self::fragments();
        return str_replace( array_keys( $fragments ), array_values( $fragments ), $html );
    }
    public static function restore( string $html ): string {
        $fragments = self::fragments();
        $processor = new \WP_HTML_Tag_Processor( $html );
        if ( ! method_exists( $processor, 'set_modifiable_text' ) ) {
            if ( str_contains( $html, '<!--mqsa-pinned-' ) ) { throw new \RuntimeException( 'authority_portal_preservation_unavailable' ); }
            return $html;
        }
        $replacements = array();
        while ( $processor->next_token() ) {
            if ( '#comment' !== $processor->get_token_type() ) { continue; }
            foreach ( $fragments as $tag => $marker ) {
                if ( substr( $marker, 4, -3 ) !== $processor->get_modifiable_text() ) { continue; }
                // Replace only parser-confirmed comment nodes, never attribute text.
                $nonce = 'mqsa-approved-' . wp_generate_uuid4();
                $processor->set_modifiable_text( $nonce );
                $replacements[ '<!--' . $nonce . '-->' ] = $tag;
            }
        }
        return str_replace( array_keys( $replacements ), array_values( $replacements ), $processor->get_updated_html() );
    }

    public static function secure_existing(): array|\WP_Error {
        if ( ! current_user_can( 'manage_options' ) ) { return new \WP_Error( 'mqwc_local_admin_required', __( 'Local administrator permission is required.', 'miraqlum-operator' ) ); }
        $hashes = require __DIR__ . '/portal-integrity.php';
        global $wpdb;
        $posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content FROM {$wpdb->posts} WHERE post_content LIKE %s", '%' . $wpdb->esc_like( GATEWAY_URL . '/web/assets/' ) . '%' ) );
        if ( $posts && ! method_exists( '\WP_HTML_Tag_Processor', 'set_modifiable_text' ) ) { return new \WP_Error( 'mqwc_portal_preservation_requires_wp67', __( 'Preserving existing service-script embeds requires WordPress 6.7 or later. Other native content operations remain available without such embeds.', 'miraqlum-operator' ) ); }
        $changed = array();
        foreach ( $posts as $post ) {
            $html = new \WP_HTML_Tag_Processor( $post->post_content );
            while ( $html->next_tag( 'SCRIPT' ) ) {
                $src = $html->get_attribute( 'src' );
                foreach ( $hashes as $name => $hash ) {
                    if ( is_string( $src ) && GATEWAY_URL . '/web/assets/' . $name === $src ) {
                        $html->set_attribute( 'integrity', $hash );
                        $html->set_attribute( 'crossorigin', 'anonymous' );
                    }
                }
            }
            $after = $html->get_updated_html();
            // Normalize only fixed first-party script tags into the reviewed literal.
            // No generic SCRIPT permission is added to KSES.
            foreach ( self::fragments() as $tag => $marker ) {
                $src = array();
                preg_match( '/src="([^"]+)"/', $tag, $src );
                $after = preg_replace( '#<script\b[^>]*\bsrc=([\'"])' . preg_quote( $src[1], '#' ) . '\1[^>]*>\s*</script\s*>#i', $tag, $after );
            }
            if ( $after === $post->post_content ) { continue; }
            if ( ! current_user_can( 'edit_post', (int) $post->ID ) || ! current_user_can( 'unfiltered_html' ) ) { return new \WP_Error( 'mqwc_portal_pin_permission_required', __( 'The administrator who can maintain the existing service script must secure it before enabling remote access.', 'miraqlum-operator' ) ); }
            $result = wp_update_post( wp_slash( array( 'ID' => (int) $post->ID, 'post_content' => $after ) ), true );
            if ( is_wp_error( $result ) ) { return $result; }
            if ( get_post_field( 'post_content', (int) $post->ID, 'raw' ) !== $after ) { return new \WP_Error( 'mqwc_portal_pin_readback_mismatch', __( 'The service script security update could not be verified.', 'miraqlum-operator' ) ); }
            $changed[] = (int) $post->ID;
        }
        return $changed;
    }
}
