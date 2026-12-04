<?php
// Minimale WordPress-Stubs: kein WordPress, kein Netz. Releases kommen aus $GLOBALS['wpuk_releases'] über get_transient().
define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['wpuk_filter'] = array();
function add_filter( $hook, $cb ) { $GLOBALS['wpuk_filter'][ $hook ][] = $cb; return true; }
function add_action( $hook, $cb ) { return add_filter( $hook, $cb ); }
function has_filter( $hook ) { return count( $GLOBALS['wpuk_filter'][ $hook ] ?? array() ); }
function get_transient( $k ) { return 0 === strpos( $k, 'royals_updater_' ) && 'royals_updater_fehler' !== $k ? ( $GLOBALS['wpuk_releases'] ?? array() ) : false; }
function set_transient() { return true; }
function delete_transient() { return true; }

// Einstellungen (Netzwerk-/Seiten-Option) und Salt für die Token-Verschlüsselung
$GLOBALS['wpuk_optionen'] = array();
$GLOBALS['wpuk_salt']     = 'test-salt-1';
function get_site_option( $k, $standard = false ) { return array_key_exists( $k, $GLOBALS['wpuk_optionen'] ) ? $GLOBALS['wpuk_optionen'][ $k ] : $standard; }
function update_site_option( $k, $v ) { $GLOBALS['wpuk_optionen'][ $k ] = $v; return true; }
function delete_site_option( $k ) { unset( $GLOBALS['wpuk_optionen'][ $k ] ); return true; }
function wp_salt( $schema = 'auth' ) { return $GLOBALS['wpuk_salt'] . '|' . $schema; }
function is_multisite() { return false; }
function plugin_basename( $f ) { return basename( dirname( $f ) ) . '/' . basename( $f ); }
