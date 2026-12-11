<?php
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/wp-update-kanal.php';

final class EinstellungenTest extends TestCase {

	const TOKEN = 'github_pat_11ABCDEFG0123456789_abcdefghijklmnopqrstuvwxyz';

	public function test_kopf_einheitlich() {
		$kopf = file_get_contents( dirname( __DIR__ ) . '/wp-update-kanal.php' );
		$this->assertMatchesRegularExpression( '#^\s*\*\s+Author:\s+infactionfreddy\s*$#m', $kopf );
		$this->assertMatchesRegularExpression( '#^\s*\*\s+Author URI:\s+https://github.com/Infactionfreddy\s*$#m', $kopf );
		$this->assertMatchesRegularExpression( '#^\s*\*\s+License:\s+GPL-2.0-or-later\s*$#m', $kopf );
		$this->assertMatchesRegularExpression( '#^\s*\*\s+Update URI:\s+https://github.com/Infactionfreddy/wp-update-kanal\s*$#m', $kopf );
	}

	public function test_seite_einheitlich() {
		$q = file_get_contents( dirname( __DIR__ ) . '/includes/einstellungen.php' );
		$this->assertStringContainsString( '<div class="wrap wp-plg">', $q );
		$this->assertStringContainsString( 'self::fuss();', $q );
		$this->assertFileExists( dirname( __DIR__ ) . '/assets/wp-plg.css' );
	}

	protected function setUp(): void {
		$GLOBALS['wpuk_optionen'] = array();
		$GLOBALS['wpuk_salt']     = 'test-salt-1';
	}

	public function test_token_verschluesselt_gespeichert() {
		$this->assertTrue( WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => self::TOKEN ) ) );
		$roh = wp_json_encode_test( $GLOBALS['wpuk_optionen'] );
		$this->assertStringNotContainsString( self::TOKEN, $roh, 'Token darf nicht im Klartext in der Datenbank stehen' );
		$this->assertStringNotContainsString( 'abcdefghijklmnopqrstuvwxyz', $roh );
		$this->assertSame( self::TOKEN, WP_Update_Kanal_Einstellungen::token() );
		$this->assertTrue( WP_Update_Kanal_Einstellungen::aktiv() );
	}

	public function test_leeres_feld_behaelt_token() {
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => self::TOKEN ) );
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => '' ) );
		$this->assertSame( self::TOKEN, WP_Update_Kanal_Einstellungen::token() );
	}

	public function test_token_entfernen() {
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => self::TOKEN ) );
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => '', 'token_weg' => '1' ) );
		$this->assertSame( '', WP_Update_Kanal_Einstellungen::token() );
	}

	public function test_ausschalten() {
		WP_Update_Kanal_Einstellungen::speichern( array( 'token' => '' ) );
		$this->assertFalse( WP_Update_Kanal_Einstellungen::aktiv() );
	}

	public function test_ungueltige_zeichen_abgelehnt() {
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => self::TOKEN ) );
		$r = WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => "abc'\"<script>" ) );
		$this->assertIsString( $r, 'Fehlermeldung erwartet' );
		$this->assertSame( self::TOKEN, WP_Update_Kanal_Einstellungen::token(), 'alter Token bleibt bei ungültiger Eingabe' );
	}

	public function test_andere_salts_kein_token() {
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => self::TOKEN ) );
		$GLOBALS['wpuk_salt'] = 'neue-salts';
		$this->assertSame( '', WP_Update_Kanal_Einstellungen::token(), 'nach Salt-Wechsel nicht entschlüsselbar – leer statt Müll' );
	}

	public function test_token_ablauf_status_und_antwortauswertung() {
		$jetzt = strtotime( '2027-01-01 00:00:00 UTC' );
		$this->assertSame( 10, WP_Update_Kanal_Einstellungen::days_left( '2027-01-11 00:00:00 UTC', $jetzt ) );
		$this->assertSame( 'bald', WP_Update_Kanal_Einstellungen::ablauf_status( '2027-01-11 00:00:00 UTC', $jetzt ) );
		$this->assertSame( 'ok', WP_Update_Kanal_Einstellungen::ablauf_status( '2027-02-01 00:00:00 UTC', $jetzt ) );
		$this->assertSame( 'abgelaufen', WP_Update_Kanal_Einstellungen::ablauf_status( '2026-12-31 00:00:00 UTC', $jetzt ) );
		$this->assertSame( 'unbekannt', WP_Update_Kanal_Einstellungen::ablauf_status( 'kaputt', $jetzt ) );
		$this->assertSame( 'kein_zugriff', WP_Update_Kanal_Einstellungen::token_antwort( 404 )['status'] );
		$this->assertSame( 'Token gültig – 4999 von 5000 Abfragen übrig', WP_Update_Kanal_Einstellungen::token_antwort( 200, array( 'X-RateLimit-Remaining' => '4999', 'X-RateLimit-Limit' => '5000' ) )['text'] );
		$this->assertSame( 'ok', WP_Update_Kanal_Einstellungen::token_antwort( 200, array( 'github-authentication-token-expiration' => '2027-03-01 10:00:00 UTC' ) )['status'] );
		$this->assertSame( '2027-03-01', WP_Update_Kanal_Einstellungen::token_antwort( 200, array( 'github-authentication-token-expiration' => '2027-03-01 10:00:00 UTC' ) )['ablauf'] );
		$this->assertSame( '', WP_Update_Kanal_Einstellungen::token_antwort( 503, array( 'github-authentication-token-expiration' => '2027-03-01 10:00:00 UTC' ) )['ablauf'] );
	}

	public function test_token_ablauf_wird_nur_bei_http_200_geaendert() {
		update_site_option( 'wpuk_token_ablauf', '2029-01-01' );
		$this->assertFalse( WP_Update_Kanal_Einstellungen::token_ablauf_speichern( 503, '2030-01-01' ) );
		$this->assertSame( '2029-01-01', get_site_option( 'wpuk_token_ablauf' ) );
		$this->assertTrue( WP_Update_Kanal_Einstellungen::token_ablauf_speichern( 200, '' ) );
		$this->assertFalse( get_site_option( 'wpuk_token_ablauf', false ) );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_pruefsumme_pflicht_kann_nicht_abgeschaltet_werden() {
		define( 'WPUK_PRUEFSUMME_PFLICHT', true );
		update_site_option( WP_Update_Kanal_Einstellungen::OPT, array( 'pruefsumme' => false ) );
		$this->assertTrue( WP_Update_Kanal_Einstellungen::pruefsumme_erforderlich() );
		$this->assertTrue( WP_Update_Kanal_Einstellungen::pruefsumme_wert( false ) );
		$source = file_get_contents( dirname( __DIR__ ) . '/includes/einstellungen.php' );
		$this->assertStringContainsString( 'Durch <code>WPUK_PRUEFSUMME_PFLICHT</code> in wp-config.php verbindlich eingeschaltet.', $source );
		$this->assertStringContainsString( 'disabled( defined( \'WPUK_PRUEFSUMME_PFLICHT\' ) && WPUK_PRUEFSUMME_PFLICHT )', $source );
		$this->assertStringContainsString( "\$o['pruefsumme'] = self::pruefsumme_wert( \$in['pruefsumme'] );", $source );
	}

	public function test_ohne_konstanten_gilt_gespeichert() {
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => self::TOKEN ) );
		$this->assertSame( self::TOKEN, WP_Update_Kanal_Einstellungen::token_wirksam() );
		$this->assertTrue( WP_Update_Kanal_Einstellungen::aktiv_wirksam() );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_wp_config_hat_vorrang() {
		define( 'ROYALS_UPDATER', false );
		define( 'ROYALS_UPDATER_TOKEN', 'aus_wp_config' );
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => self::TOKEN ) );
		$this->assertSame( 'aus_wp_config', WP_Update_Kanal_Einstellungen::token_wirksam() );
		$this->assertFalse( WP_Update_Kanal_Einstellungen::aktiv_wirksam() );
	}
}

function wp_json_encode_test( $d ) {
	return json_encode( $d );
}
