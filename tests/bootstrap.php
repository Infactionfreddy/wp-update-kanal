<?php
// Minimale WordPress-Stubs: kein WordPress, kein Netz. Releases kommen aus $GLOBALS['wpuk_releases'] über get_transient().
define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['wpuk_filter'] = array();
function add_filter( $hook, $cb ) { $GLOBALS['wpuk_filter'][ $hook ][] = $cb; return true; }
function add_action( $hook, $cb ) { return add_filter( $hook, $cb ); }
function has_filter( $hook ) { return count( $GLOBALS['wpuk_filter'][ $hook ] ?? array() ); }
function get_transient( $k ) {
	if ( isset( $GLOBALS['wpuk_transients'] ) && array_key_exists( $k, $GLOBALS['wpuk_transients'] ) ) return $GLOBALS['wpuk_transients'][ $k ];
	return 0 === strpos( $k, 'royals_updater_' ) && 'royals_updater_fehler' !== $k ? ( $GLOBALS['wpuk_releases'] ?? array() ) : false;
}
function set_transient() { return true; }
function delete_transient() { return true; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_file_name( $value ) { return preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $value ); }
function trailingslashit( $value ) { return rtrim( (string) $value, '/\\' ) . '/'; }
function wp_remote_get( $url, $args = array() ) { return $GLOBALS['wpuk_remote_response'] ?? array( 'response' => array( 'code' => 500 ), 'headers' => array(), 'body' => '' ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_remote_retrieve_response_code( $response ) { return $response['response']['code'] ?? 0; }
function wp_remote_retrieve_header( $response, $header ) { return $response['headers'][ strtolower( $header ) ] ?? ''; }
function wp_remote_retrieve_body( $response ) { return $response['body'] ?? ''; }

// Einstellungen (Netzwerk-/Seiten-Option) und Salt für die Token-Verschlüsselung
$GLOBALS['wpuk_optionen'] = array();
$GLOBALS['wpuk_salt']     = 'test-salt-1';
function get_site_option( $k, $standard = false ) { return array_key_exists( $k, $GLOBALS['wpuk_optionen'] ) ? $GLOBALS['wpuk_optionen'][ $k ] : $standard; }
function update_site_option( $k, $v ) { $GLOBALS['wpuk_optionen'][ $k ] = $v; return true; }
function delete_site_option( $k ) { unset( $GLOBALS['wpuk_optionen'][ $k ] ); return true; }
function wp_salt( $schema = 'auth' ) { return $GLOBALS['wpuk_salt'] . '|' . $schema; }
function is_multisite() { return false; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }

// Weiterleitung nach „Update auf …“ (WeiterleitungTest). wp_nonce_url maskiert wie WordPress für HTML.
function current_user_can() { return true; }
function wp_unslash( $v ) { return $v; }
function check_admin_referer() { return 1; }
function get_plugins() { return $GLOBALS['wpuk_plugins'] ?? array(); }
function self_admin_url( $pfad ) { return 'https://example.test/wp-admin/' . $pfad; }
function wp_create_nonce( $aktion ) { return 'n-' . $aktion; }
function wp_nonce_url( $url, $aktion ) { return htmlspecialchars( $url . '&_wpnonce=' . rawurlencode( wp_create_nonce( $aktion ) ) ); }
function wp_safe_redirect( $url ) { throw new RuntimeException( $url ); }
function add_query_arg( $args, $url ) { $p = array(); foreach ( $args as $k => $v ) { $p[] = "$k=$v"; } return $url . '?' . implode( '&', $p ); }
