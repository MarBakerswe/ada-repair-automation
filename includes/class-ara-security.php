<?php
/**
 * Security helper — nonces, capability checks, encrypted API key storage.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class ARA_Security {

    /**
     * Block access unless current user can manage_options.
     */
    public static function check_admin() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'ada-repair' ) );
        }
    }

    /**
     * Verify AJAX requests (nonce + capability).
     */
    public static function verify_ajax() {
        check_ajax_referer( 'ara_nonce', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permission denied.', 'ada-repair' ) ) );
        }
    }

    /* ── API Key (encrypted) ──────────────────────────────────── */

    private static function get_encryption_key() {
        if ( defined( 'AUTH_KEY' ) && AUTH_KEY ) {
            return AUTH_KEY;
        }
        return 'ara-fallback-key-' . md5( ABSPATH );
    }

    /**
     * Save API key (encrypted with openssl if available).
     */
    public static function save_api_key( $plain_key ) {
        $plain_key = sanitize_text_field( $plain_key );

        if ( empty( $plain_key ) ) {
            delete_option( 'ara_api_key' );
            return true;
        }

        if ( function_exists( 'openssl_encrypt' ) ) {
            $method = 'aes-256-cbc';
            $key    = hash( 'sha256', self::get_encryption_key(), true );
            $iv     = openssl_random_pseudo_bytes( openssl_cipher_iv_length( $method ) );
            $enc    = openssl_encrypt( $plain_key, $method, $key, 0, $iv );
            $stored = base64_encode( $iv . '::' . $enc ); // phpcs:ignore
        } else {
            // Fallback: base64 only.
            $stored = base64_encode( $plain_key ); // phpcs:ignore
        }

        update_option( 'ara_api_key', $stored );
        return true;
    }

    /**
     * Retrieve decrypted API key.
     */
    public static function get_api_key() {
        $stored = get_option( 'ara_api_key', '' );
        if ( empty( $stored ) ) {
            return '';
        }

        if ( function_exists( 'openssl_encrypt' ) ) {
            $data = base64_decode( $stored ); // phpcs:ignore
            $parts = explode( '::', $data, 2 );
            if ( count( $parts ) !== 2 ) {
                // Probably stored without encryption (legacy/fallback).
                return base64_decode( $stored ); // phpcs:ignore
            }
            list( $iv, $enc ) = $parts;
            $method = 'aes-256-cbc';
            $key    = hash( 'sha256', self::get_encryption_key(), true );
            $dec    = openssl_decrypt( $enc, $method, $key, 0, $iv );
            return ( false !== $dec ) ? $dec : '';
        }

        return base64_decode( $stored ); // phpcs:ignore
    }

    /**
     * Check whether an API key is configured.
     */
    public static function has_api_key() {
        return '' !== self::get_api_key();
    }

    /* ── Settings helpers ─────────────────────────────────────── */

    /**
     * Save settings from POST.
     */
    public static function save_settings( $post ) {
        if ( isset( $post['ara_api_key'] ) ) {
            self::save_api_key( wp_unslash( $post['ara_api_key'] ) );
        }

        if ( isset( $post['ara_ai_model'] ) ) {
            update_option( 'ara_ai_model', sanitize_text_field( wp_unslash( $post['ara_ai_model'] ) ) );
        }

        if ( isset( $post['ara_api_endpoint'] ) ) {
            $endpoint = esc_url_raw( wp_unslash( $post['ara_api_endpoint'] ) );
            // SSRF prevention: only allow HTTPS endpoints to external hosts.
            if ( ! empty( $endpoint ) ) {
                $parsed = wp_parse_url( $endpoint );
                if ( empty( $parsed['scheme'] ) || 'https' !== $parsed['scheme'] ) {
                    // Only allow HTTPS for API endpoints.
                    $endpoint = '';
                }
                // Block internal/private IPs.
                if ( ! empty( $parsed['host'] ) ) {
                    $host = strtolower( $parsed['host'] );
                    $blocked = array( 'localhost', '127.0.0.1', '0.0.0.0', '::1', '169.254.' );
                    foreach ( $blocked as $b ) {
                        if ( strpos( $host, $b ) === 0 ) {
                            $endpoint = '';
                            break;
                        }
                    }
                    // Block private IP ranges.
                    $ip = gethostbyname( $host );
                    if ( $ip && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) === false ) {
                        $endpoint = '';
                    }
                }
            }
            if ( ! empty( $endpoint ) ) {
                update_option( 'ara_api_endpoint', $endpoint );
            }
        }

        $safe = isset( $post['ara_safe_mode'] ) ? '1' : '0';
        update_option( 'ara_safe_mode', $safe );

        if ( isset( $post['ara_confidence_threshold'] ) ) {
            $threshold = floatval( $post['ara_confidence_threshold'] );
            $threshold = max( 0.5, min( 1.0, $threshold ) );
            update_option( 'ara_confidence_threshold', $threshold );
        }

        if ( isset( $post['ara_apply_mode'] ) ) {
            $mode = sanitize_text_field( wp_unslash( $post['ara_apply_mode'] ) );
            if ( in_array( $mode, array( 'preview', 'auto' ), true ) ) {
                update_option( 'ara_apply_mode', $mode );
            }
        }
    }
}
