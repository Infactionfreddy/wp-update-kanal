<?php
/**
 * Plugin Name: WP Update-Kanal
 * Description: Holt Updates für eigene Plugins und Themes aus GitHub-Releases (Einstellungen → Plugin-Updates).
 * Version:     1.2.0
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
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'download' ), 10, 2 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'ordner' ), 10, 4 );
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'sperre' ), 10, 2 );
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
		$r      = wp_remote_get( self::API . self::BESITZER . '/' . $repo . '/releases?per_page=30', array( 'timeout' => 10, 'headers' => self::kopf( 'application/vnd.github+json' ) ) );
		$code   = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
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
			if ( ! preg_match( '/^\d+(\.\d+)*$/', $v ) || ( $best && version_compare( $v, $best['version'], '<=' ) ) ) {
				continue;
			}
			foreach ( (array) ( $rel['assets'] ?? array() ) as $a ) {
				if ( ( $a['name'] ?? '' ) === $slug . '.zip' ) {
					$best = array( 'version' => $v, 'package' => $a['url'], 'url' => $rel['html_url'] ?? '' );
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

	/** Privater Anhang: mit Token über die API holen, der Weiterleitung zum Speicher ohne Token folgen (lehnt Token ab). */
	public static function download( $reply, $package ) {
		if ( false !== $reply || ! preg_match( '#^' . preg_quote( self::API . self::BESITZER, '#' ) . '/[A-Za-z0-9._-]+/releases/assets/\d+$#', (string) $package ) ) {
			return $reply;
		}
		$r  = wp_remote_get( $package, array( 'timeout' => 30, 'redirection' => 0, 'headers' => self::kopf( 'application/octet-stream' ) ) );
		$zu = is_wp_error( $r ) ? '' : wp_remote_retrieve_header( $r, 'location' );
		if ( ! $zu ) {
			$code = is_wp_error( $r ) ? $r->get_error_message() : wp_remote_retrieve_response_code( $r );
			return new WP_Error( 'royals_updater_download', sprintf( 'Download von GitHub fehlgeschlagen (%s). Token unter Einstellungen → Update-Kanal bzw. in wp-config.php prüfen.', $code ) );
		}
		return download_url( $zu, 300 );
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
