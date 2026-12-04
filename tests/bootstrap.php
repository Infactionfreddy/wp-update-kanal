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
