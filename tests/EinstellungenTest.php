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
		$this->assertFileEquals( dirname( __DIR__ ) . '/assets/wp-plg.css', dirname( __DIR__ ) . '/assets/wp-plg.css' );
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

	public function test_ende_fuer_anzeige() {
		WP_Update_Kanal_Einstellungen::speichern( array( 'an' => '1', 'token' => self::TOKEN ) );
		$this->assertSame( 'wxyz', WP_Update_Kanal_Einstellungen::ende() );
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
