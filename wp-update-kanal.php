<?php
/**
 * Plugin Name: WP Update-Kanal
 * Description: Holt Updates für eigene Plugins und Themes aus GitHub-Releases (Einstellungen → Plugin-Updates).
 * Version:     1.3.2
 * Author:      infactionfreddy
 * Author URI:  https://github.com/Infactionfreddy
 * Plugin URI:  https://github.com/Infactionfreddy/wp-update-kanal
 * Requires at least: 6.4
 * License:     GPL-2.0-or-later
 * Requires PHP: 7.4
 * Text Domain: wp-update-kanal
 * Update URI:  https://github.com/Infactionfreddy/wp-update-kanal
 *
 * Hervorgegangen aus dem mu-Plugin „Royals Updater“ 1.0.0 (Vereinsseite). Interne Namen (Klasse, Konstanten, Transients) bleiben gleich.
 */

defined( 'ABSPATH' ) || exit;

// mu-Plugin „Royals Updater“ und dieses Plugin gleichzeitig (Übergangszeit): nur eins registriert die Filter.
// Klasse bedingt deklarieren: Auf oberster Ebene bindet OPcache sie schon beim Laden der Datei und ein altes
// mu-Plugin mit derselben Klasse bricht dann mit „Cannot redeclare class“ ab (Review 04.12., C1).
if ( ! class_exists( 'Royals_Updater', false ) ) :

define( 'WPUK_DATEI', __FILE__ );
require_once __DIR__ . '/includes/einstellungen.php';

final class Royals_Updater {

	const BESITZER = 'Infactionfreddy';
	const API      = 'https://api.github.com/repos/';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'plugin' ), 10, 3 );
		add_filter( 'update_themes_github.com', array( __CLASS__, 'theme' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'ordner' ), 10, 4 );
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'sperre' ), 10, 2 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'pruefsumme_download' ), 9, 4 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'quelle_pruefen' ), 9, 4 );
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'sicherung_vor_install' ), 11, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'protokoll_update' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'hinweis' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'hinweis' ) );
	}

	/** Eingeschaltet über wp-config.php (ROYALS_UPDATER, hat Vorrang) oder Einstellungen → Update-Kanal. */
	private static function an() {
		return WP_Update_Kanal_Einstellungen::aktiv_wirksam();
	}

	private static function kopf( $accept ) {
		$h     = array( 'Accept' => $accept, 'X-GitHub-Api-Version' => '2022-11-28' );
		$token = WP_Update_Kanal_Einstellungen::token_wirksam();
		if ( '' !== $token ) {
			$h['Authorization'] = 'Bearer ' . $token;
		}
		return $h;
	}

	/** Repo-Name aus „https://github.com/Infactionfreddy/<repo>“, sonst null (fremde Besitzer bedienen wir nicht). */
	private static function repo( $uri ) {
		return preg_match( '#^https://github\.com/' . self::BESITZER . '/([A-Za-z0-9._-]+)/?$#', (string) $uri, $m ) ? $m[1] : null;
	}

	/** Releases eines Repos, 12 Stunden im Transient; bei Fehler 1 Stunde leer, 401/403/404 zusätzlich als Hinweis. */
	private static function releases( $repo ) {
		$k = 'royals_updater_' . $repo;
		$c = get_transient( $k );
		if ( is_array( $c ) ) {
			return $c;
		}
		$r      = wp_remote_get( self::API . self::BESITZER . '/' . $repo . '/releases?per_page=30', array( 'timeout' => 10, 'redirection' => 0, 'headers' => self::kopf( 'application/vnd.github+json' ) ) );
		$code   = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		if ( 200 === $code ) {
			$antwort = WP_Update_Kanal_Einstellungen::token_antwort( $code, array( 'github-authentication-token-expiration' => wp_remote_retrieve_header( $r, 'github-authentication-token-expiration' ) ) );
			WP_Update_Kanal_Einstellungen::token_ablauf_speichern( $code, $antwort['ablauf'] );
		}
		update_site_option( 'wpuk_letzte_pruefung', gmdate( 'Y-m-d H:i:s' ) . ' UTC' );
		$fehler = get_transient( 'royals_updater_fehler' );
		$fehler = is_array( $fehler ) ? $fehler : array();
		unset( $fehler[ $repo ] );
		$liste = 200 === $code ? json_decode( wp_remote_retrieve_body( $r ), true ) : null;
		if ( in_array( $code, array( 401, 403, 404 ), true ) ) {
			$fehler[ $repo ] = $code;
		}
		$fehler ? set_transient( 'royals_updater_fehler', $fehler, DAY_IN_SECONDS ) : delete_transient( 'royals_updater_fehler' );
		$liste = is_array( $liste ) ? $liste : array();
		set_transient( $k, $liste, 200 === $code ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $liste;
	}

	/** Neuestes veröffentlichtes Release mit Tag „<präfix><version>“ und Zip „<slug>.zip“. */
	public static function neuestes( $repo, $praefix, $slug ) {
		$best = null;
		foreach ( self::releases( $repo ) as $rel ) {
			if ( ! empty( $rel['draft'] ) || ! empty( $rel['prerelease'] ) || 0 !== strpos( (string) ( $rel['tag_name'] ?? '' ), $praefix ) ) {
				continue;
			}
			$v = substr( $rel['tag_name'], strlen( $praefix ) );
			$v = 0 === strpos( $v, 'v' ) ? substr( $v, 1 ) : $v;
			if ( ! preg_match( '/^\d+(\.\d+)*$/', $v ) || ( $best && version_compare( $v, $best['version'], '<=' ) ) ) {
				continue;
			}
			foreach ( (array) ( $rel['assets'] ?? array() ) as $a ) {
				if ( ( $a['name'] ?? '' ) === $slug . '.zip' && preg_match( '#^https://api\.github\.com/repos/' . preg_quote( self::BESITZER . '/' . $repo, '#' ) . '/releases/assets/\d+$#', (string) ( $a['url'] ?? '' ) ) ) {
					$sha = null;
					foreach ( (array) ( $rel['assets'] ?? array() ) as $asset ) {
						if ( ( $asset['name'] ?? '' ) === $slug . '.zip.sha256' ) {
							$sha = $asset['url'] ?? null;
						}
					}
					$best = array( 'version' => $v, 'new_version' => $v, 'package' => $a['url'], 'url' => $rel['html_url'] ?? '', 'wpuk_checksum' => $sha, 'wpuk_version' => $v, 'wpuk_repo' => $repo );
				}
			}
		}
		return $best;
	}

	public static function plugin( $update, $data, $file ) {
		$repo = self::repo( $data['UpdateURI'] ?? '' );
		$slug = dirname( $file );
		if ( ! self::an() || ! $repo || '.' === $slug ) {
			return $update;
		}
		$n = self::neuestes( $repo, $slug . '-', $slug );
		return $n ? $n + array( 'slug' => $slug, 'requires' => $data['RequiresWP'] ?? '', 'requires_php' => $data['RequiresPHP'] ?? '' ) : $update;
	}

	public static function theme( $update, $data, $stylesheet ) {
		$repo = self::repo( $data['UpdateURI'] ?? '' );
		if ( ! self::an() || ! $repo ) {
			return $update;
		}
		$n = self::neuestes( $repo, 'theme-', $stylesheet );
		return $n ? $n + array( 'theme' => $stylesheet ) : $update;
	}

	/** Reine Prüfsummen-Helfer. */
	public static function parse_sha256( $text, $slug = null ) {
		if ( ! preg_match( '/^([a-f0-9]{64})(?:\s+([^\r\n]+))?\s*$/i', trim( (string) $text ), $m ) ) return null;
		if ( isset( $m[2] ) && null !== $slug && trim( $m[2] ) !== $slug . '.zip' ) return null;
		return strtolower( $m[1] );
	}

	public static function verify( $datei, $hex ) {
		return is_file( $datei ) && preg_match( '/^[a-f0-9]{64}$/i', (string) $hex ) && hash_equals( strtolower( $hex ), strtolower( (string) hash_file( 'sha256', $datei ) ) );
	}

	public static function safe_entry_name( $name ) {
		$name = str_replace( '\\', '/', (string) $name );
		return '' !== $name && false === strpos( $name, "\0" ) && ! preg_match( '/[\x00-\x1F:]/', $name ) && 0 !== strpos( $name, '/' ) && ! preg_match( '#(^|/)\.\.?(/|$)#', $name );
	}

	/** Download und SHA-Prüfung nur für eigene GitHub-API-Asset-URLs. */
	public static function pruefsumme_download( $reply, $package, $upgrader = null, $extra = array() ) {
		if ( false !== $reply || ! preg_match( '#^https://api\.github\.com/repos/' . self::BESITZER . '/([A-Za-z0-9._-]+)/releases/assets/(\d+)$#', (string) $package, $m ) ) {
			return $reply;
		}
		$repo = $m[1];
		if ( ! self::angebot_des_kanals( $package, $repo ) ) return $reply;
		$meta = self::release_meta( $repo, $package );
		if ( ! WP_Update_Kanal_Einstellungen::pruefsumme_erforderlich() ) {
			WP_Update_Kanal_Einstellungen::status_ungeprueft( true );
			return self::downloaded_zip( $package, $extra );
		}
		if ( ! $meta || empty( $meta['wpuk_checksum'] ) ) {
			return self::pruefsummen_fehler( 'Prüfsumme fehlt', $extra, $meta['wpuk_version'] ?? '' );
		}
		$zip = self::downloaded_zip( $package, $extra );
		if ( is_wp_error( $zip ) ) {
			if ( 'wpuk_zip' === $zip->get_error_code() ) return $zip;
			return new WP_Error( 'wpuk_checksum', 'Prüfsumme stimmt nicht – Update abgebrochen' );
		}
		$sha_url = $meta['wpuk_checksum'];
		$r = wp_safe_remote_get( $sha_url, array( 'timeout' => 10, 'redirection' => 0, 'headers' => self::kopf( 'application/octet-stream' ) ) );
		if ( ! is_wp_error( $r ) && wp_remote_retrieve_header( $r, 'location' ) ) {
			$r = wp_safe_remote_get( wp_remote_retrieve_header( $r, 'location' ), array( 'timeout' => 10, 'redirection' => 0 ) );
		}
		$text = is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ? '' : wp_remote_retrieve_body( $r );
		$hex = self::parse_sha256( $text, self::slug_aus_extra( $extra ) );
		if ( '' === self::slug_aus_extra( $extra ) && ! empty( $extra['theme'] ) ) $hex = self::parse_sha256( $text, sanitize_file_name( $extra['theme'] ) );
		if ( ! $hex || ! self::verify( $zip, $hex ) ) {
			@unlink( $zip );
			self::protokoll( array( 'slug' => self::slug_aus_extra( $extra ), 'new' => $meta['wpuk_version'], 'result' => 'Fehler', 'reason' => 'Prüfsumme stimmt nicht', 'action' => 'update' ) );
			return new WP_Error( 'wpuk_checksum', 'Prüfsumme stimmt nicht – Update abgebrochen' );
		}
		WP_Update_Kanal_Einstellungen::status_ungeprueft( false );
		return $zip;
	}

	private static function download_asset( $url ) {
		$r = wp_safe_remote_get( $url, array( 'timeout' => 30, 'redirection' => 0, 'headers' => self::kopf( 'application/octet-stream' ) ) );
		$location = is_wp_error( $r ) ? '' : wp_remote_retrieve_header( $r, 'location' );
		if ( ! $location ) return new WP_Error( 'wpuk_download', 'Download fehlgeschlagen.' );
		return download_url( $location, 300 );
	}

	private static function downloaded_zip( $package, $extra ) {
		$zip = self::download_asset( $package );
		$slug = self::slug_aus_extra( $extra );
		if ( '' === $slug && ! empty( $extra['theme'] ) ) $slug = sanitize_file_name( $extra['theme'] );
		if ( is_wp_error( $zip ) || ! $slug || ! self::zip_sicher( $zip, $slug ) ) {
			if ( ! is_wp_error( $zip ) ) @unlink( $zip );
			self::protokoll( array( 'slug' => $slug, 'result' => 'Fehler', 'reason' => 'ZIP-Inhalt ungültig', 'action' => 'update' ) );
			return new WP_Error( 'wpuk_zip', 'Update abgebrochen: ZIP-Inhalt ungültig.' );
		}
		return $zip;
	}

	private static function pruefsummen_fehler( $grund, $extra = array(), $version = '' ) {
		self::protokoll( array( 'slug' => self::slug_aus_extra( $extra ), 'new' => $version, 'result' => 'Fehler', 'reason' => $grund, 'action' => 'update' ) );
		return new WP_Error( 'wpuk_checksum', 'Prüfsumme stimmt nicht – Update abgebrochen' );
	}

	private static function release_meta( $repo, $package ) {
		$id = basename( (string) $package );
		foreach ( self::releases( $repo ) as $rel ) {
			foreach ( (array) ( $rel['assets'] ?? array() ) as $asset ) {
				if ( (string) ( $asset['id'] ?? '' ) === $id || (string) ( $asset['url'] ?? '' ) === $package ) {
					$zip_name = (string) ( $asset['name'] ?? '' );
					$slug = substr( $zip_name, 0, -4 );
					$tag = (string) ( $rel['tag_name'] ?? '' );
					$version = 0 === strpos( $tag, $slug . '-' ) ? substr( $tag, strlen( $slug ) + 1 ) : '';
					$version = 0 === strpos( $version, 'v' ) ? substr( $version, 1 ) : $version;
					foreach ( (array) ( $rel['assets'] ?? array() ) as $sha ) {
						if ( ( $sha['name'] ?? '' ) === $zip_name . '.sha256' && preg_match( '#^https://api\.github\.com/repos/' . preg_quote( self::BESITZER . '/' . $repo, '#' ) . '/releases/assets/\d+$#', (string) ( $sha['url'] ?? '' ) ) ) {
							return array( 'wpuk_checksum' => $sha['url'] ?? '', 'wpuk_version' => $version );
						}
					}
				}
			}
		}
		return null;
	}

	private static function angebot_des_kanals( $package, $repo ) {
		$updates = get_site_transient( 'update_plugins' );
		if ( is_object( $updates ) && ! empty( $updates->response ) ) {
			foreach ( $updates->response as $file => $update ) {
				$installed = WP_PLUGIN_DIR . '/' . $file;
				$uri = is_file( $installed ) ? ( get_file_data( $installed, array( 'u' => 'Update URI' ) )['u'] ?? '' ) : '';
				if ( self::feld( $update, 'package' ) === $package && self::feld( $update, 'wpuk_repo' ) === $repo && self::repo( $uri ) === $repo ) return true;
			}
		}
		$themes = get_site_transient( 'update_themes' );
		if ( is_object( $themes ) && ! empty( $themes->response ) ) {
			foreach ( $themes->response as $slug => $update ) {
				$uri = wp_get_theme( $slug )->get( 'UpdateURI' );
				if ( self::feld( $update, 'package' ) === $package && self::feld( $update, 'wpuk_repo' ) === $repo && self::repo( $uri ) === $repo ) return true;
			}
		}
		return false;
	}

	private static function feld( $data, $key ) {
		return is_array( $data ) ? ( $data[ $key ] ?? null ) : ( is_object( $data ) && isset( $data->$key ) ? $data->$key : null );
	}

	private static function slug_aus_extra( $extra ) {
		return ! empty( $extra['plugin'] ) ? dirname( $extra['plugin'] ) : '';
	}

	/** Quellpaket des Kanals: Hauptdatei und Version müssen zur angebotenen Version passen. */
	public static function quelle_pruefen( $source, $remote, $upgrader, $extra ) {
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		if ( ! empty( $extra['plugin'] ) ) {
			$slug = dirname( $extra['plugin'] );
			$file = $source . '/' . basename( $extra['plugin'] );
			$uri = is_file( WP_PLUGIN_DIR . '/' . $extra['plugin'] ) ? ( get_file_data( WP_PLUGIN_DIR . '/' . $extra['plugin'], array( 'u' => 'Update URI' ) )['u'] ?? '' ) : '';
			$version = self::version_fuer_plugin( $extra['plugin'] );
			$kopf = is_file( $file ) ? get_file_data( $file, array( 'name' => 'Plugin Name', 'version' => 'Version' ) ) : array();
			$valid = ! empty( $kopf['name'] ) && $version && ltrim( (string) $kopf['version'], 'vV' ) === $version;
		} elseif ( ! empty( $extra['theme'] ) ) {
			$slug = $extra['theme'];
			$uri = wp_get_theme( $slug )->get( 'UpdateURI' );
			$style = $source . '/style.css';
			$version = self::version_fuer_theme( $slug );
			$kopf = is_file( $style ) ? get_file_data( $style, array( 'name' => 'Theme Name', 'version' => 'Version' ) ) : array();
			$valid = ! empty( $kopf['name'] ) && $version && ltrim( (string) $kopf['version'], 'vV' ) === $version;
		} else {
			return $source;
		}
		if ( ! self::repo( $uri ) ) return $source;
		if ( ! is_dir( $source ) || ! self::tree_safe( $source ) || ! $valid ) {
			self::protokoll( array( 'slug' => $slug, 'new' => $version, 'result' => 'Fehler', 'reason' => 'ZIP-Inhalt oder Version ungültig', 'action' => 'update' ) );
			return new WP_Error( 'wpuk_zip', 'Update abgebrochen: ZIP-Inhalt oder Version ungültig.' );
		}
		return $source;
	}

	private static function version_fuer_plugin( $plugin ) {
		$upd = get_site_transient( 'update_plugins' );
		return is_object( $upd ) && isset( $upd->response[ $plugin ] ) ? (string) self::feld( $upd->response[ $plugin ], 'wpuk_version' ) : '';
	}

	private static function version_fuer_theme( $slug ) {
		$upd = get_site_transient( 'update_themes' );
		return is_object( $upd ) && isset( $upd->response[ $slug ] ) ? (string) self::feld( $upd->response[ $slug ], 'wpuk_version' ) : '';
	}

	private static function tree_safe( $root ) {
		$root = realpath( $root );
		if ( ! $root ) return false;
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( is_link( $file->getPathname() ) || false === strpos( realpath( $file->getPathname() ), $root . DIRECTORY_SEPARATOR ) ) return false;
		}
		return true;
	}

	public static function tree_safe_public( $root ) { return self::tree_safe( $root ); }

	/** Backup-Dateien für einen Slug zentral und mit vollständigem Namensschema auswählen. */
	public static function sicherungs_dateien( $slug, $dir ) {
		$slug = sanitize_file_name( $slug );
		if ( ! $slug || is_link( $dir ) || ! is_dir( $dir ) ) return array();
		$pattern = '/^' . preg_quote( $slug, '/' ) . '-[0-9][^\/]*-\d{8}-\d{6}-[A-Za-z0-9]{8}(?:[A-Za-z0-9]{16})?\.zip$/';
		$files = glob( trailingslashit( $dir ) . $slug . '-*.zip' );
		$files = is_array( $files ) ? array_values( array_filter( $files, function ( $file ) use ( $pattern ) { return is_file( $file ) && ! is_link( $file ) && preg_match( $pattern, basename( $file ) ); } ) ) : array();
		usort( $files, function ( $a, $b ) { return filemtime( $b ) <=> filemtime( $a ); } );
		return $files;
	}

	public static function sicherung_hash_gueltig( $zip, $slug ) {
		$hashes = get_site_option( 'wpuk_sicherung_hashes', array() );
		$name = basename( $zip );
		return is_array( $hashes ) && isset( $hashes[ $name ] ) && is_file( $zip ) && hash_equals( (string) $hashes[ $name ], (string) hash_file( 'sha256', $zip ) ) && preg_match( '/^' . preg_quote( sanitize_file_name( $slug ), '/' ) . '-[0-9][^\/]*-\d{8}-\d{6}-[A-Za-z0-9]{8}(?:[A-Za-z0-9]{16})?\.zip$/', $name );
	}

	public static function sicherung_htaccess() {
		return "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
	}

	/** Behält die zwei neuesten passenden ZIPs und entfernt ihre Hash-Einträge mit den Dateien. */
	public static function sicherungen_aufraeumen( $slug, $dir, $limit = 2 ) {
		$hashes = get_site_option( 'wpuk_sicherung_hashes', array() );
		$hashes = is_array( $hashes ) ? $hashes : array();
		$files = self::sicherungs_dateien( $slug, $dir );
		foreach ( array_slice( $files, max( 0, (int) $limit ) ) as $old ) {
			if ( @unlink( $old ) ) unset( $hashes[ basename( $old ) ] );
		}
		update_site_option( 'wpuk_sicherung_hashes', $hashes );
	}

	/** Erstellt eine private Kopie des installierten Plugins vor der Installation. */
	public static function sicherung_vor_install( $ret, $extra ) {
		if ( is_wp_error( $ret ) || empty( $extra['plugin'] ) ) return $ret;
		$plugin = sanitize_text_field( $extra['plugin'] );
		$slug = dirname( $plugin );
		if ( '.' === $slug ) return new WP_Error( 'wpuk_backup', 'Update abgebrochen: Plugin-Ordner ungültig.' );
		$main = WP_PLUGIN_DIR . '/' . $plugin;
		$uri = is_file( $main ) ? get_file_data( $main, array( 'u' => 'Update URI', 'v' => 'Version' ) ) : array();
		if ( ! self::repo( $uri['u'] ?? '' ) ) return $ret;
		if ( ! class_exists( 'ZipArchive' ) || ! is_dir( dirname( $main ) ) ) return new WP_Error( 'wpuk_backup', 'Update abgebrochen: Sicherung konnte nicht erstellt werden.' );
		$uploads = wp_upload_dir();
		if ( empty( $uploads['basedir'] ) || ! empty( $uploads['error'] ) ) return new WP_Error( 'wpuk_backup', 'Update abgebrochen: Sicherungsordner ist nicht verfügbar.' );
		$dir = trailingslashit( $uploads['basedir'] ) . 'wp-update-kanal-sicherung';
		if ( ! is_link( $dir ) ) wp_mkdir_p( $dir );
		clearstatcache( true, $dir ); // nach dem Anlegen erneut auf Verknüpfung prüfen
		if ( is_link( $dir ) || ! is_dir( $dir ) ) return new WP_Error( 'wpuk_backup', 'Update abgebrochen: Sicherung konnte nicht erstellt werden.' );
		if ( is_link( $dir . '/index.php' ) || is_link( $dir . '/.htaccess' ) || false === file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ) || false === file_put_contents( $dir . '/.htaccess', self::sicherung_htaccess() ) ) return new WP_Error( 'wpuk_backup', 'Update abgebrochen: Sicherung konnte nicht erstellt werden.' );
		$name = sanitize_file_name( $slug . '-' . ( $uri['v'] ?? '0.0.0' ) . '-' . gmdate( 'Ymd-His' ) . '-' . wp_generate_password( 24, false, false ) . '.zip' );
		$path = $dir . '/' . $name;
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) return new WP_Error( 'wpuk_backup', 'Update abgebrochen: Sicherung konnte nicht erstellt werden.' );
		$root = dirname( $main );
		if ( ! $zip->addEmptyDir( $slug . '/' ) ) { $zip->close(); @unlink( $path ); return new WP_Error( 'wpuk_backup', 'Update abgebrochen: Sicherung konnte nicht erstellt werden.' ); }
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		$ok = true;
		foreach ( $it as $file ) {
			$full = $file->getPathname();
			$relative = substr( $full, strlen( $root ) + 1 );
			if ( is_link( $full ) || ! self::safe_entry_name( $relative ) ) { $ok = false; break; }
			$entry = $slug . '/' . str_replace( DIRECTORY_SEPARATOR, '/', $relative );
			if ( $file->isDir() ) $ok = $zip->addEmptyDir( $entry ) && $ok;
			else $ok = $zip->addFile( $full, $entry ) && $ok;
		}
		$zip->close();
		if ( ! $ok || ! is_file( $path ) || filesize( $path ) < 1 || ! self::zip_sicher( $path, $slug ) ) { @unlink( $path ); return new WP_Error( 'wpuk_backup', 'Update abgebrochen: Sicherung konnte nicht erstellt werden.' ); }
		$hashes = get_site_option( 'wpuk_sicherung_hashes', array() );
		$hashes = is_array( $hashes ) ? $hashes : array();
		$hashes[ $name ] = hash_file( 'sha256', $path );
		update_site_option( 'wpuk_sicherung_hashes', $hashes );
		self::sicherungen_aufraeumen( $slug, $dir, 2 );
		$GLOBALS['wpuk_update_alt'][ $plugin ] = (string) ( $uri['v'] ?? '' );
		return $ret;
	}

	/** Prüft alle Einträge vor dem Entpacken, inklusive Traversal und Unix-Symlinks. */
	public static function zip_sicher( $path, $slug ) {
		if ( ! class_exists( 'ZipArchive' ) || ! is_file( $path ) || is_link( $path ) ) return false;
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) return false;
		$ok = true;
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$name = $zip->getNameIndex( $i );
			$opsys = 0;
			$attr = 0;
			$stat = $zip->getExternalAttributesIndex( $i, $opsys, $attr );
			$type = ( $attr >> 16 ) & 0170000;
			$n = rtrim( $name, '/' );
			if ( ! $stat || ! self::safe_entry_name( $name ) || 0120000 === $type || ( $n !== $slug && 0 !== strpos( $n, $slug . '/' ) ) ) { $ok = false; break; }
		}
		$zip->close();
		return $ok;
	}

	public static function protokoll( $eintrag ) {
		$log = get_site_option( 'wpuk_protokoll', array() );
		$log = is_array( $log ) ? $log : array();
		$log[] = array(
			'time' => gmdate( 'Y-m-d H:i:s' ), 'slug' => sanitize_text_field( $eintrag['slug'] ?? '' ),
			'old' => sanitize_text_field( $eintrag['old'] ?? '' ), 'new' => sanitize_text_field( $eintrag['new'] ?? '' ),
			'result' => 'ok' === ( $eintrag['result'] ?? '' ) ? 'ok' : 'Fehler',
			'reason' => sanitize_text_field( $eintrag['reason'] ?? '' ), 'action' => 'rollback' === ( $eintrag['action'] ?? '' ) ? 'rollback' : 'update',
			'user' => get_current_user_id(),
		);
		update_site_option( 'wpuk_protokoll', array_slice( $log, -20 ) );
	}

	public static function protokoll_update( $upgrader, $extra ) {
		if ( empty( $extra['type'] ) || 'plugin' !== $extra['type'] || empty( $extra['plugins'] ) ) return;
		foreach ( (array) $extra['plugins'] as $plugin ) {
			$main = WP_PLUGIN_DIR . '/' . $plugin;
			$uri = is_file( $main ) ? ( get_file_data( $main, array( 'u' => 'Update URI' ) )['u'] ?? '' ) : '';
			if ( ! self::repo( $uri ) ) continue;
			$version = self::version_fuer_plugin( $plugin );
			self::protokoll( array( 'slug' => dirname( $plugin ), 'old' => $GLOBALS['wpuk_update_alt'][ $plugin ] ?? '', 'new' => $version, 'result' => 'ok', 'action' => 'update' ) );
		}
	}

	/** Eigenes Paket: Ordnername nach dem Entpacken auf den Slug setzen (falls ein Zip anders gebaut wurde). */
	public static function ordner( $source, $remote, $upgrader, $extra ) {
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		if ( ! empty( $extra['plugin'] ) ) {
			$slug = dirname( $extra['plugin'] );
			$f    = WP_PLUGIN_DIR . '/' . $extra['plugin'];
			$uri  = is_file( $f ) ? ( get_file_data( $f, array( 'u' => 'Update URI' ) )['u'] ?? '' ) : '';
		} elseif ( ! empty( $extra['theme'] ) ) {
			$slug = $extra['theme'];
			$uri  = wp_get_theme( $slug )->get( 'UpdateURI' );
		} else {
			return $source;
		}
		$ziel = trailingslashit( trailingslashit( $remote ) . $slug );
		if ( ! self::repo( $uri ) || trailingslashit( $source ) === $ziel ) {
			return $source;
		}
		global $wp_filesystem;
		return $wp_filesystem && $wp_filesystem->move( $source, $ziel, true ) ? $ziel : new WP_Error( 'royals_updater_ordner', 'Ordner konnte nicht umbenannt werden.' );
	}

	/** Nie in eine Git-Arbeitskopie installieren (Instanz light: Theme und Plugins sind Repos, ein Update löschte .git). */
	public static function sperre( $ret, $extra ) {
		if ( ! self::an() || is_wp_error( $ret ) ) {
			return $ret;
		}
		if ( ! empty( $extra['plugin'] ) ) {
			$d = WP_PLUGIN_DIR . '/' . dirname( $extra['plugin'] );
		} elseif ( ! empty( $extra['theme'] ) ) {
			$d = get_theme_root( $extra['theme'] ) . '/' . $extra['theme'];
		} else {
			return $ret;
		}
		$grenze = dirname( WP_CONTENT_DIR );
		for ( ; strlen( $d ) > strlen( $grenze ); $d = dirname( $d ) ) {
			if ( file_exists( $d . '/.git' ) ) {
				return new WP_Error( 'royals_updater_git', sprintf( 'Update gesperrt: %s ist eine Git-Arbeitskopie. Hier über Git aktualisieren.', $d ) );
			}
		}
		return $ret;
	}

	public static function hinweis() {
		$f = get_transient( 'royals_updater_fehler' );
		if ( ! self::an() || ! is_array( $f ) || ! $f || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		// Nur dort zeigen, wo es um Updates geht (nicht auf jeder Admin-Seite).
		$schirm = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $schirm || ! in_array( $schirm->id, array( 'plugins', 'update-core', 'settings_page_wp-update-kanal' ), true ) ) {
			return;
		}
		$teile = array();
		foreach ( $f as $repo => $code ) {
			$teile[] = $repo . ' (' . $code . ')';
		}
		echo '<div class="notice notice-warning"><p><strong>WP Update-Kanal:</strong> '
			. esc_html( 'GitHub verweigert die Abfrage für ' . implode( ', ', $teile ) . '. 403 heißt oft: zu viele Abfragen von diesem Server (Limit ohne Token 60 pro Stunde) – es wird später erneut versucht. Bei privaten Repos den Token unter Einstellungen → Update-Kanal bzw. in wp-config.php prüfen (Leserecht auf die Repos).' )
			. '</p></div>';
	}
}

Royals_Updater::init();
WP_Update_Kanal_Einstellungen::init();

endif;
