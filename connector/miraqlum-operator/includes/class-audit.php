<?php
namespace MiraQlum\WPConnector;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Audit {
    private const MAX_ENTRIES = 50;

    public function add( string $action, string $status, string $request_id = '', string $error_code = '' ): void {
        $entries = get_option( OPTION_AUDIT, array() );
        if ( ! is_array( $entries ) ) {
            $entries = array();
        }

        array_unshift(
            $entries,
            array(
                'time'       => gmdate( 'c' ),
                'action'     => sanitize_key( $action ),
                'status'     => sanitize_key( $status ),
                'request_id' => sanitize_text_field( $request_id ),
                'error_code' => sanitize_key( $error_code ),
            )
        );

        $entries = array_slice( $entries, 0, self::MAX_ENTRIES );
        $this->save( $entries );
    }

    public function all(): array {
        $entries = get_option( OPTION_AUDIT, array() );
        return is_array( $entries ) ? $entries : array();
    }

    private function save( array $entries ): void {
        if ( false === get_option( OPTION_AUDIT, false ) ) {
            add_option( OPTION_AUDIT, $entries, '', false );
            return;
        }
        update_option( OPTION_AUDIT, $entries, false );
    }
}
