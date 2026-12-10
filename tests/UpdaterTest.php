<?php
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/wp-update-kanal.php';

final class UpdaterTest extends TestCase {

	private static function rel( $tag, $zip, $extra = array() ) {
		$repo = substr( $zip, 0, -4 );
		return $extra + array( 'tag_name' => $tag, 'html_url' => 'https://github.com/Infactionfreddy/' . $repo . '/releases/tag/' . $tag, 'assets' => array( array( 'name' => $zip, 'url' => 'https://api.github.com/repos/Infactionfreddy/' . $repo . '/releases/assets/' . abs( crc32( $tag ) ) ) ) );
	}

	public function test_neuestes_hoechste_version() {
		$GLOBALS['wpuk_releases'] = array(
			self::rel( 'wp-cve-check-2.2.1', 'wp-cve-check.zip' ),
			self::rel( 'wp-cve-check-2.10.0', 'wp-cve-check.zip' ),
			self::rel( 'wp-cve-check-2.3.0', 'wp-cve-check.zip' ),
		);
		$n = Royals_Updater::neuestes( 'wp-cve-check', 'wp-cve-check-', 'wp-cve-check' );
		$this->assertSame( '2.10.0', $n['version'] );
		$this->assertSame( '2.10.0', $n['new_version'] );
	}

	public function test_v_im_release_tag_wird_nicht_in_version_uebernommen() {
		$GLOBALS['wpuk_releases'] = array( self::rel( 'wp-cve-check-v2.3.1', 'wp-cve-check.zip' ) );
		$this->assertSame( '2.3.1', Royals_Updater::neuestes( 'wp-cve-check', 'wp-cve-check-', 'wp-cve-check' )['version'] );
	}

	public function test_ignoriert_entwurf_vorab_fremde() {
		$GLOBALS['wpuk_releases'] = array(
			self::rel( 'wp-cve-check-3.0.0', 'wp-cve-check.zip', array( 'draft' => true ) ),
			self::rel( 'wp-cve-check-2.11.0', 'wp-cve-check.zip', array( 'prerelease' => true ) ),
			self::rel( 'wp-medien-ordner-9.0.0', 'wp-medien-ordner.zip' ),
			self::rel( 'wp-cve-check-2.12.0', 'anderes.zip' ),
			self::rel( 'wp-cve-check-2.10.0', 'wp-cve-check.zip' ),
		);
		$n = Royals_Updater::neuestes( 'wp-cve-check', 'wp-cve-check-', 'wp-cve-check' );
		$this->assertSame( '2.10.0', $n['version'] );
	}

	public function test_doppelt_geladen() {
		// mu-Plugin (andere Datei, gleiche Klasse) + Plugin gleichzeitig: weder Absturz noch doppelte Filter
		$mu = sys_get_temp_dir() . '/royals-updater-mu.php';
		copy( dirname( __DIR__ ) . '/wp-update-kanal.php', $mu );
		include $mu;
		unlink( $mu );
		$this->assertSame( 1, has_filter( 'update_plugins_github.com' ) );
	}

	public function test_sha256_parser_und_vergleich() {
		$hash = str_repeat( 'a', 64 );
		$this->assertSame( $hash, Royals_Updater::parse_sha256( strtoupper( $hash ) . "  plugin.zip\n" ) );
		$this->assertSame( $hash, Royals_Updater::parse_sha256( strtoupper( $hash ) . "  foo.zip\n", 'foo' ) );
		$this->assertNull( Royals_Updater::parse_sha256( $hash . "  foo-bar.zip\n", 'foo' ) );
		$this->assertNull( Royals_Updater::parse_sha256( 'sha256: ' . $hash ) );
		$this->assertNull( Royals_Updater::parse_sha256( str_repeat( 'a', 63 ) ) );
		$file = tempnam( sys_get_temp_dir(), 'wpuk' );
		file_put_contents( $file, 'paket' );
		$this->assertTrue( Royals_Updater::verify( $file, hash_file( 'sha256', $file ) ) );
		$this->assertFalse( Royals_Updater::verify( $file, str_repeat( '0', 64 ) ) );
		unlink( $file );
	}

	public function test_backup_filter_verwechselt_foo_nicht_mit_foo_bar() {
		$dir = sys_get_temp_dir() . '/wpuk-backups-' . uniqid();
		mkdir( $dir );
		$foo = 'foo-1.2.3-20261210-123456-AbCd1234' . str_repeat( 'X', 16 ) . '.zip';
		$foobar = 'foo-bar-2.0.0-20261210-123457-AbCd1234' . str_repeat( 'Y', 16 ) . '.zip';
		$legacy = 'foo-1.2.2-20261209-123456-AbCd1234.zip';
		foreach ( array( $foo, $foobar, $legacy ) as $name ) file_put_contents( $dir . '/' . $name, 'zip' );
		$files = Royals_Updater::sicherungs_dateien( 'foo', $dir );
		$names = array_map( 'basename', $files );
		sort( $names );
		$expected = array( $foo, $legacy );
		sort( $expected );
		$this->assertSame( $expected, $names );
		foreach ( glob( $dir . '/*' ) as $path ) unlink( $path );
		rmdir( $dir );
	}

	public function test_sicherung_hash_ist_erforderlich_und_wird_geprueft() {
		$dir = sys_get_temp_dir() . '/wpuk-backup-hash-' . uniqid();
		mkdir( $dir );
		$name = 'foo-1.2.3-20261210-123456-AbCd1234' . str_repeat( 'X', 16 ) . '.zip';
		$file = $dir . '/' . $name;
		file_put_contents( $file, 'archiv' );
		$this->assertFalse( Royals_Updater::sicherung_hash_gueltig( $file, 'foo' ) );
		update_site_option( 'wpuk_sicherung_hashes', array( $name => hash_file( 'sha256', $file ) ) );
		$this->assertTrue( Royals_Updater::sicherung_hash_gueltig( $file, 'foo' ) );
		file_put_contents( $file, 'manipuliert' );
		$this->assertFalse( Royals_Updater::sicherung_hash_gueltig( $file, 'foo' ) );
		unlink( $file );
		rmdir( $dir );
	}

	public function test_sicherungs_aufraeumen_entfernt_datei_und_hash_option() {
		$dir = sys_get_temp_dir() . '/wpuk-backup-clean-' . uniqid();
		mkdir( $dir );
		$names = array(
			'foo-1.0.0-20261208-123456-AbCd1234.zip',
			'foo-1.1.0-20261209-123456-AbCd1234.zip',
			'foo-1.2.0-20261210-123456-AbCd1234.zip',
		);
		$hashes = array();
		foreach ( $names as $i => $name ) {
			$file = $dir . '/' . $name;
			file_put_contents( $file, 'archive-' . $i );
			touch( $file, 100 + $i );
			$hashes[ $name ] = hash_file( 'sha256', $file );
		}
		update_site_option( 'wpuk_sicherung_hashes', $hashes );
		Royals_Updater::sicherungen_aufraeumen( 'foo', $dir, 2 );
		$this->assertFileDoesNotExist( $dir . '/' . $names[0] );
		$this->assertSame( array( $names[1], $names[2] ), array_keys( get_site_option( 'wpuk_sicherung_hashes' ) ) );
		foreach ( glob( $dir . '/*' ) as $path ) unlink( $path );
		rmdir( $dir );
	}

	public function test_sicherungsordner_hat_apache_2_und_1_schutzregeln() {
		$this->assertSame( "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n", Royals_Updater::sicherung_htaccess() );
	}

	public function test_zip_sicher_erlaubt_slug_ordnereintrag_mit_und_ohne_slash() {
		if ( ! class_exists( 'ZipArchive' ) ) $this->markTestSkipped( 'ZipArchive ist nicht installiert.' );
		foreach ( array( false, true ) as $with_entry ) {
			$file = tempnam( sys_get_temp_dir(), 'wpuk-zip' );
			$zip = new ZipArchive();
			$zip->open( $file, ZipArchive::CREATE | ZipArchive::OVERWRITE );
			if ( $with_entry ) $zip->addEmptyDir( 'foo' );
			$zip->addEmptyDir( 'foo/includes' );
			$zip->addFromString( 'foo/main.php', '<?php' );
			$zip->close();
			$this->assertTrue( Royals_Updater::zip_sicher( $file, 'foo' ) );
			unlink( $file );
		}
	}

	public function test_releases_aendert_token_ablauf_nicht_bei_nicht_200() {
		$GLOBALS['wpuk_transients'] = array( 'royals_updater_foo' => false );
		$GLOBALS['wpuk_remote_response'] = array( 'response' => array( 'code' => 503 ), 'headers' => array( 'github-authentication-token-expiration' => '2030-01-01' ), 'body' => '' );
		update_site_option( 'wpuk_token_ablauf', '2029-01-01' );
		Royals_Updater::neuestes( 'foo', 'foo-', 'foo' );
		$this->assertSame( '2029-01-01', get_site_option( 'wpuk_token_ablauf' ) );
		unset( $GLOBALS['wpuk_transients'], $GLOBALS['wpuk_remote_response'] );
	}

	public function test_pruefsumme_hook_bleibt_ohne_toten_download_hook() {
		$callbacks = $GLOBALS['wpuk_filter']['upgrader_pre_download'] ?? array();
		$this->assertCount( 1, $callbacks );
		$this->assertSame( 'pruefsumme_download', $callbacks[0][1] );
		$this->assertFalse( method_exists( 'Royals_Updater', 'download' ) );
	}

	public function test_zip_eintragsnamen_sind_eingeschraenkt() {
		$this->assertTrue( Royals_Updater::safe_entry_name( 'plugin/includes/file.php' ) );
		$this->assertFalse( Royals_Updater::safe_entry_name( '../outside.php' ) );
		$this->assertFalse( Royals_Updater::safe_entry_name( 'plugin/../../outside.php' ) );
		$this->assertFalse( Royals_Updater::safe_entry_name( '/absolute/file.php' ) );
		$this->assertFalse( Royals_Updater::safe_entry_name( 'C:\\outside.php' ) );
		$this->assertFalse( Royals_Updater::safe_entry_name( "plugin/evil\0.php" ) );
	}
}
