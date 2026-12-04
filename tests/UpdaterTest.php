<?php
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/wp-update-kanal.php';

final class UpdaterTest extends TestCase {

	private static function rel( $tag, $zip, $extra = array() ) {
		return $extra + array( 'tag_name' => $tag, 'html_url' => 'https://github.com/x/' . $tag, 'assets' => array( array( 'name' => $zip, 'url' => 'https://api.github.com/repos/Infactionfreddy/r/releases/assets/' . crc32( $tag ) ) ) );
	}

	public function test_neuestes_hoechste_version() {
		$GLOBALS['wpuk_releases'] = array(
			self::rel( 'wp-cve-check-2.2.1', 'wp-cve-check.zip' ),
			self::rel( 'wp-cve-check-2.10.0', 'wp-cve-check.zip' ),
			self::rel( 'wp-cve-check-2.3.0', 'wp-cve-check.zip' ),
		);
		$n = Royals_Updater::neuestes( 'wp-cve-check', 'wp-cve-check-', 'wp-cve-check' );
		$this->assertSame( '2.10.0', $n['version'] );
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
}
