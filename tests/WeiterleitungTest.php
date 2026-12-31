<?php
use PHPUnit\Framework\TestCase;

// „Update auf …“ leitet auf update.php weiter: Die Adresse darf nicht HTML-maskiert sein (&amp; → „Link abgelaufen“).
final class WeiterleitungTest extends TestCase {
	public function test_update_leitet_mit_unmaskierter_adresse_weiter() {
		$_POST = array( 'plugin' => 'wp-x/wp-x.php', 'backup_bestaetigt' => '1' );
		$GLOBALS['wpuk_plugins'] = array( 'wp-x/wp-x.php' => array( 'UpdateURI' => 'https://github.com/Infactionfreddy/wp-x' ) );
		try {
			WP_Update_Kanal_Einstellungen::update_formular();
			$this->fail( 'keine Weiterleitung' );
		} catch ( RuntimeException $e ) {
			parse_str( (string) parse_url( $e->getMessage(), PHP_URL_QUERY ), $q );
			$this->assertSame( array( 'action' => 'upgrade-plugin', 'plugin' => 'wp-x/wp-x.php', '_wpnonce' => 'n-upgrade-plugin_wp-x/wp-x.php' ), $q );
		}
	}
}
