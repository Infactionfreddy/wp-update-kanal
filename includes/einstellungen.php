<?php
/**
 * Einstellungen → Update-Kanal (Multisite: Netzwerkverwaltung → Einstellungen → Update-Kanal).
 *
 * Einschalten und GitHub-Token ohne wp-config.php. Konstanten in wp-config.php haben Vorrang und sperren das Feld.
 * Der Token liegt verschlüsselt in der Datenbank (Sodium, Schlüssel aus den Salts dieser Installation), wird nie
 * wieder ausgegeben und ist nach einem Salt-Wechsel einfach leer (neu eintragen).
 */

defined( 'ABSPATH' ) || exit;

final class WP_Update_Kanal_Einstellungen {

	const OPT   = 'royals_updater_einstellungen'; // array( 'an' => bool, 'token' => base64( Nonce . Geheimtext ) )
	const SEITE = 'wp-update-kanal';

	public static function init() {
		add_action( is_multisite() ? 'network_admin_menu' : 'admin_menu', array( __CLASS__, 'menue' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'stil' ) );
		add_action( 'admin_post_wpuk_speichern', array( __CLASS__, 'speichern_formular' ) );
		add_action( 'admin_post_wpuk_pruefsumme', array( __CLASS__, 'pruefsumme_formular' ) );
		add_action( 'admin_post_wpuk_jetzt_pruefen', array( __CLASS__, 'jetzt_pruefen' ) );
		add_action( 'admin_post_wpuk_token_pruefen', array( __CLASS__, 'token_pruefen' ) );
		add_action( 'admin_post_wpuk_rollback', array( __CLASS__, 'rollback' ) );
		add_action( 'admin_post_wpuk_update', array( __CLASS__, 'update_formular' ) );
		add_action( 'admin_notices', array( __CLASS__, 'ablauf_hinweis' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'ablauf_hinweis' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WPUK_DATEI ), array( __CLASS__, 'link' ) );
		add_filter( 'network_admin_plugin_action_links_' . plugin_basename( WPUK_DATEI ), array( __CLASS__, 'link' ) );
	}

	private static function recht() {
		return is_multisite() ? 'manage_network_options' : 'manage_options';
	}

	private static function url() {
		return is_multisite() ? network_admin_url( 'settings.php?page=' . self::SEITE ) : admin_url( 'options-general.php?page=' . self::SEITE );
	}

	private static function opt() {
		$o = get_site_option( self::OPT, array() );
		return is_array( $o ) ? $o : array();
	}

	/* ------------------------------------------------------------------ Werte */

	public static function aktiv() {
		return ! empty( self::opt()['an'] );
	}

	public static function pruefsumme_erforderlich() {
		if ( defined( 'WPUK_PRUEFSUMME_PFLICHT' ) && WPUK_PRUEFSUMME_PFLICHT ) return true;
		return ! array_key_exists( 'pruefsumme', self::opt() ) || ! empty( self::opt()['pruefsumme'] );
	}

	public static function pruefsumme_wert( $angefordert ) {
		return ( defined( 'WPUK_PRUEFSUMME_PFLICHT' ) && WPUK_PRUEFSUMME_PFLICHT ) || (bool) $angefordert;
	}

	/** Ablaufdatum nur anhand einer erfolgreichen GitHub-Antwort aktualisieren. */
	public static function token_ablauf_speichern( $code, $ablauf ) {
		if ( 200 !== (int) $code ) return false;
		if ( $ablauf ) update_site_option( 'wpuk_token_ablauf', sanitize_text_field( $ablauf ) );
		else delete_site_option( 'wpuk_token_ablauf' );
		return true;
	}

	public static function status_ungeprueft( $wert ) {
		update_site_option( 'wpuk_ungeprueft', (bool) $wert );
	}

	public static function days_left( $datum, $jetzt = null ) {
		$datum = (string) $datum;
		$ablauf = strtotime( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $datum ) ? $datum . ' 00:00:00 UTC' : $datum );
		$jetzt = null === $jetzt ? time() : ( is_numeric( $jetzt ) ? (int) $jetzt : strtotime( (string) $jetzt ) );
		return false === $ablauf || false === $jetzt ? null : (int) floor( ( $ablauf - $jetzt ) / DAY_IN_SECONDS );
	}

	public static function ablauf_status( $datum, $jetzt = null ) {
		$tage = self::days_left( $datum, $jetzt );
		return null === $tage ? 'unbekannt' : ( $tage < 0 ? 'abgelaufen' : ( $tage <= 14 ? 'bald' : 'ok' ) );
	}

	/** Für Tests und Anzeige: sichere, tokenfreie Bewertung einer GitHub-Antwort. */
	public static function token_antwort( $code, $headers = array() ) {
		$code = (int) $code;
		$kopf = array_change_key_case( $headers, CASE_LOWER );
		$rest = isset( $kopf['x-ratelimit-remaining'] ) && ctype_digit( (string) $kopf['x-ratelimit-remaining'] ) ? (string) $kopf['x-ratelimit-remaining'] : '';
		$limit = isset( $kopf['x-ratelimit-limit'] ) && ctype_digit( (string) $kopf['x-ratelimit-limit'] ) ? (string) $kopf['x-ratelimit-limit'] : '';
		$text = 200 === $code ? 'Token gültig' . ( '' !== $rest && '' !== $limit ? ' – ' . $rest . ' von ' . $limit . ' Abfragen übrig' : '' ) : ( 404 === $code ? 'Kein Zugriff' : 'Prüfung fehlgeschlagen' );
		$ablauf = 200 === $code && isset( $kopf['github-authentication-token-expiration'] ) ? strtotime( sanitize_text_field( $kopf['github-authentication-token-expiration'] ) ) : false;
		return array( 'status' => 200 === $code ? 'ok' : ( 404 === $code ? 'kein_zugriff' : 'fehler' ), 'text' => $text, 'ablauf' => false === $ablauf ? '' : gmdate( 'Y-m-d', $ablauf ) );
	}

	private static function github_headers( $response ) {
		$keys = array( 'github-authentication-token-expiration', 'x-ratelimit-remaining', 'x-ratelimit-limit' );
		$headers = array();
		foreach ( $keys as $key ) $headers[ $key ] = wp_remote_retrieve_header( $response, $key );
		return $headers;
	}

	/** Gilt: ROYALS_UPDATER aus wp-config.php, sonst die Einstellung. */
	public static function aktiv_wirksam() {
		return defined( 'ROYALS_UPDATER' ) ? (bool) ROYALS_UPDATER : self::aktiv();
	}

	/** Gespeicherter Token im Klartext ('' = keiner oder nicht entschlüsselbar). */
	public static function token() {
		return self::auf( self::opt()['token'] ?? '' );
	}

	/** Gilt: ROYALS_UPDATER_TOKEN aus wp-config.php, sonst der gespeicherte Token. */
	public static function token_wirksam() {
		return defined( 'ROYALS_UPDATER_TOKEN' ) && ROYALS_UPDATER_TOKEN ? (string) ROYALS_UPDATER_TOKEN : self::token();
	}

	/**
	 * @param array $in an ('1'), token (leer = behalten), token_weg ('1' = entfernen).
	 * @return true|string true oder Fehlermeldung (dann bleibt alles wie es war).
	 */
	public static function speichern( array $in ) {
		$neu = trim( (string) ( $in['token'] ?? '' ) );
		if ( '' !== $neu && ! preg_match( '/^[A-Za-z0-9_]{20,255}$/', $neu ) ) {
			return 'Der Token sieht nicht wie ein GitHub-Token aus (erlaubt: Buchstaben, Ziffern, Unterstrich). Nichts gespeichert.';
		}
		$o       = self::opt();
		$o['an'] = ! empty( $in['an'] );
		if ( ! empty( $in['token_weg'] ) ) {
			unset( $o['token'] );
			delete_site_option( 'wpuk_token_ablauf' );
			delete_site_option( 'wpuk_token_status' );
		} elseif ( '' !== $neu ) {
			$o['token'] = self::zu( $neu );
			delete_site_option( 'wpuk_token_ablauf' );
			delete_site_option( 'wpuk_token_status' );
		}
		update_site_option( self::OPT, $o );
		return true;
	}

	/* ------------------------------------------------------------------ Verschlüsselung */

	private static function schluessel() {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . '|wp-update-kanal', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	private static function zu( $klartext ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $klartext, $nonce, self::schluessel() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	private static function auf( $gespeichert ) {
		$b = base64_decode( (string) $gespeichert, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $b || strlen( $b ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$t = sodium_crypto_secretbox_open( substr( $b, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $b, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::schluessel() );
		return false === $t ? '' : $t;
	}

	/* ------------------------------------------------------------------ Admin */

	public static function link( $links ) {
		if ( current_user_can( self::recht() ) ) {
			array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Einstellungen</a>' );
		}
		return $links;
	}

	public static function menue() {
		add_submenu_page( is_multisite() ? 'settings.php' : 'options-general.php', 'Plugin-Updates', 'Plugin-Updates', self::recht(), self::SEITE, array( __CLASS__, 'seite' ) );
	}

	public static function stil( $hook ) {
		if ( false !== strpos( (string) $hook, '_page_' . self::SEITE ) ) {
			wp_enqueue_style( 'wp-plg', plugins_url( 'assets/wp-plg.css', WPUK_DATEI ), array(), (string) filemtime( plugin_dir_path( WPUK_DATEI ) . 'assets/wp-plg.css' ) );
			wp_enqueue_style( 'wpuk-optik', plugins_url( 'assets/optik.css', WPUK_DATEI ), array( 'wp-plg' ), (string) filemtime( plugin_dir_path( WPUK_DATEI ) . 'assets/optik.css' ) );
		}
	}

	/** Einheitlicher Fuß (Name, Version, Update-URI aus dem Plugin-Kopf). */
	public static function fuss() {
		$k = get_file_data( WPUK_DATEI, array( 'n' => 'Plugin Name', 'v' => 'Version', 'u' => 'Update URI' ) );
		printf( '<p class="wp-plg-fuss">%s %s · infactionfreddy · <a href="%s" target="_blank" rel="noopener">GitHub</a></p>', esc_html( $k['n'] ), esc_html( $k['v'] ), esc_url( $k['u'] ) );
	}

	/** Überwachte Plugins (Update URI zeigt auf ein GitHub-Repo des Besitzers) mit Stand: aktuell, Update oder Fehler. */
	private static function plugin_liste() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$upd    = get_site_transient( 'update_plugins' );
		$fehler = get_transient( 'royals_updater_fehler' );
		$fehler = is_array( $fehler ) ? $fehler : array();
		$zeilen = array();
		foreach ( get_plugins() as $datei => $d ) {
			if ( ! preg_match( '#^https://github\.com/Infactionfreddy/([A-Za-z0-9._-]+)/?$#', (string) ( $d['UpdateURI'] ?? '' ), $m ) ) {
				continue;
			}
			$neu = ( is_object( $upd ) && isset( $upd->response[ $datei ] ) ) ? $upd->response[ $datei ] : null;
			if ( $neu ) {
				$st = array( 'warn', 'Update ' . self::update_wert( $neu, 'new_version' ) );
			} elseif ( isset( $fehler[ $m[1] ] ) ) {
				$st = array( 'rot', 404 === (int) $fehler[ $m[1] ] ? 'Repo nicht gefunden (404)' : 'GitHub verweigert (' . (int) $fehler[ $m[1] ] . ')' );
			} else {
				$st = array( 'ok', 'aktuell' );
			}
			$zeilen[] = array( $d['Name'], $d['Version'], $m[1], $st, $datei, $neu ? (string) self::update_wert( $neu, 'new_version' ) : '' );
		}
		return $zeilen;
	}

	private static function update_wert( $update, $feld ) {
		return is_array( $update ) ? ( $update[ $feld ] ?? '' ) : ( is_object( $update ) && isset( $update->$feld ) ? $update->$feld : '' );
	}

	private static function sicherungen( $slug ) {
		$uploads = wp_upload_dir();
		$dir = trailingslashit( $uploads['basedir'] ) . 'wp-update-kanal-sicherung';
		return array_values( array_filter( Royals_Updater::sicherungs_dateien( $slug, $dir ), function ( $file ) use ( $slug ) { return Royals_Updater::sicherung_hash_gueltig( $file, $slug ); } ) );
	}

	public static function seite() {
		if ( ! current_user_can( self::recht() ) ) {
			return;
		}
		$an_fest    = defined( 'ROYALS_UPDATER' );
		$token_fest = defined( 'ROYALS_UPDATER_TOKEN' ) && ROYALS_UPDATER_TOKEN;
		$meldung    = isset( $_GET['wpuk'] ) ? sanitize_key( wp_unslash( $_GET['wpuk'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige
		$fehler     = get_transient( 'wpuk_fehler_' . get_current_user_id() );
		$upd        = get_site_transient( 'update_plugins' );
		$liste      = self::plugin_liste();
		$ablauf     = (string) get_site_option( 'wpuk_token_ablauf', '' );
		$tage       = '' !== $ablauf ? self::days_left( $ablauf ) : null;
		$pruefzeit  = (string) get_site_option( 'wpuk_letzte_pruefung', '' );
		$log        = get_site_option( 'wpuk_protokoll', array() );
		$log        = is_array( $log ) ? array_reverse( $log ) : array();
		$token_status = get_site_option( 'wpuk_token_status', array() );
		$n_upd      = count( array_filter( $liste, function ( $z ) { return 'warn' === $z[3][0]; } ) ); // nur Plugins dieses Kanals, nicht jedes Update der Seite
		?>
		<div class="wrap wp-plg">
			<h1>Plugin-Updates <?php if ( $n_upd ) : ?><span class="wp-plg-status is-warn"><?php echo esc_html( $n_upd . ( 1 === $n_upd ? ' Update' : ' Updates' ) ); ?></span><?php else : ?><span class="wp-plg-status is-ok">Aktuell</span><?php endif; ?></h1>
			<?php if ( 'ok' === $meldung ) : ?>
				<div class="notice notice-success is-dismissible"><p>Gespeichert. Updates werden beim nächsten Abruf neu geprüft.</p></div>
			<?php elseif ( 'fehler' === $meldung && $fehler ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( (string) $fehler ); ?></p></div>
			<?php endif; ?>
			<p>Holt Updates für eigene Plugins und Themes aus GitHub-Releases (Kopfzeile „Update URI“ im Plugin).</p>
			<?php
			$n_fehl  = count( array_filter( $liste, function ( $z ) { return 'rot' === $z[3][0]; } ) );
			$kachel  = array(
				array( self::aktiv_wirksam() ? 'ok' : 'warn', self::aktiv_wirksam() ? 'an' : 'aus', $an_fest ? 'Update-Kanal (festgelegt in wp-config.php)' : 'Update-Kanal' ),
				array( $n_upd ? 'warn' : 'ok', (string) $n_upd, $n_upd ? 'Update verfügbar' : 'Updates verfügbar' ),
				array( '', (string) count( $liste ), 'überwachte Plugins' ),
				array( $n_fehl ? 'warn' : 'ok', (string) $n_fehl, 'Repo nicht erreichbar' ),
			);
			echo '<div class="wpuk-kacheln">';
			foreach ( $kachel as $k ) {
				printf( '<div class="wpuk-kachel %s"><b>%s</b><span>%s</span></div>', esc_attr( $k[0] ), esc_html( $k[1] ), esc_html( $k[2] ) );
			}
			echo '</div>';
			if ( $liste ) :
				?>
			<div class="wpuk-karte">
				<h2>Überwachte Plugins</h2>
				<table class="widefat striped">
					<thead><tr><th>Plugin</th><th>Installiert</th><th>GitHub-Repo</th><th>Status</th><th>Aktionen</th></tr></thead>
					<tbody>
					<?php foreach ( $liste as $z ) : ?>
						<tr><td><?php echo esc_html( $z[0] ); ?></td><td><?php echo esc_html( $z[1] ); ?></td><td><?php echo esc_html( $z[2] ); ?></td><td><span class="wpuk-tag <?php echo esc_attr( $z[3][0] ); ?>"><?php echo esc_html( $z[3][1] ); ?></span></td><td>
							<?php if ( $z[5] && current_user_can( 'update_plugins' ) ) : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Update jetzt einspielen?');"><input type="hidden" name="action" value="wpuk_update"><input type="hidden" name="plugin" value="<?php echo esc_attr( $z[4] ); ?>"><?php wp_nonce_field( 'wpuk_update_' . $z[4] ); ?><p><strong>Update einspielen</strong></p><label><input type="checkbox" name="backup_bestaetigt" value="1" required onchange="this.form.querySelector('button').disabled=!this.checked"> Ich habe ein Backup (Dateien + Datenbank)</label><br><button class="button button-primary" disabled>Update auf <?php echo esc_html( $z[5] ); ?></button></form><?php endif; ?>
							<?php if ( self::sicherungen( dirname( $z[4] ) ) && current_user_can( 'update_plugins' ) ) : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Auf die gesicherte Vorversion zurückrollen?');"><input type="hidden" name="action" value="wpuk_rollback"><input type="hidden" name="plugin" value="<?php echo esc_attr( $z[4] ); ?>"><?php wp_nonce_field( 'wpuk_rollback_' . $z[4] ); ?><button class="button">Auf Vorversion zurück</button></form><?php endif; ?>
						</td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php endif; ?>
			<div class="wpuk-karte"><h2>Prüfung und Zugriff</h2>
				<p>Letzte Prüfung: <?php echo $pruefzeit ? esc_html( $pruefzeit ) : 'noch nicht erfolgt'; ?></p>
				<?php if ( ! self::pruefsumme_erforderlich() || get_site_option( 'wpuk_ungeprueft', false ) ) : ?><p><span class="wpuk-tag warn">ungeprüft</span> Die Prüfsumme ist ausgeschaltet oder das letzte Paket wurde nicht geprüft.</p><?php endif; ?>
				<?php if ( $ablauf ) : ?><p><span class="wpuk-tag <?php echo esc_attr( null === $tage ? 'warn' : ( $tage < 0 ? 'rot' : ( $tage <= 14 ? 'warn' : 'ok' ) ) ); ?>">Token</span> Token läuft ab am <?php echo esc_html( $ablauf ); ?><?php if ( null !== $tage ) echo esc_html( ' (in ' . $tage . ' Tagen)' ); ?>.</p><?php else : ?><p>Ablaufdatum unbekannt (klassischer Token oder GitHub liefert es nicht).</p><?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block"><input type="hidden" name="action" value="wpuk_token_pruefen"><?php wp_nonce_field( 'wpuk_token_pruefen' ); ?><button class="button">Token prüfen</button></form>
				<?php if ( ! empty( $token_status['repos'] ) ) : ?><table class="widefat striped"><thead><tr><th>Repo</th><th>Zugriff</th></tr></thead><tbody><?php foreach ( $token_status['repos'] as $repo => $status ) : ?><tr><td><?php echo esc_html( $repo ); ?></td><td><span class="wpuk-tag <?php echo 'ok' === ( $status['status'] ?? '' ) ? 'ok' : 'rot'; ?>"><?php echo esc_html( $status['text'] ?? 'Prüfung fehlgeschlagen' ); ?></span></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
				<?php if ( isset( $token_status['rate'] ) ) : ?><p>GitHub API: <span class="wpuk-tag <?php echo 'ok' === ( $token_status['rate_status'] ?? '' ) ? 'ok' : 'rot'; ?>"><?php echo esc_html( $token_status['rate'] ); ?></span></p><?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block"><input type="hidden" name="action" value="wpuk_jetzt_pruefen"><?php wp_nonce_field( 'wpuk_jetzt_pruefen' ); ?><button class="button">Jetzt prüfen</button></form>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block"><input type="hidden" name="action" value="wpuk_pruefsumme"><?php wp_nonce_field( 'wpuk_pruefsumme' ); ?><label><input type="checkbox" name="pruefsumme" value="1" <?php checked( self::pruefsumme_erforderlich() ); ?> <?php disabled( defined( 'WPUK_PRUEFSUMME_PFLICHT' ) && WPUK_PRUEFSUMME_PFLICHT ); ?>> Prüfsumme verlangen</label> <button class="button" <?php disabled( defined( 'WPUK_PRUEFSUMME_PFLICHT' ) && WPUK_PRUEFSUMME_PFLICHT ); ?>>Speichern</button></form>
				<?php if ( defined( 'WPUK_PRUEFSUMME_PFLICHT' ) && WPUK_PRUEFSUMME_PFLICHT ) : ?><p>Die Prüfsumme ist durch <code>WPUK_PRUEFSUMME_PFLICHT</code> in wp-config.php verbindlich eingeschaltet.</p><?php endif; ?>
			</div>
			<div class="wpuk-karte"><h2>Letzte Aktionen</h2><?php if ( $log ) : ?><table class="widefat striped"><thead><tr><th>Zeit (UTC)</th><th>Plugin</th><th>Version</th><th>Aktion</th><th>Ergebnis</th></tr></thead><tbody><?php foreach ( array_slice( $log, 0, 20 ) as $eintrag ) : ?><tr><td><?php echo esc_html( $eintrag['time'] ?? '' ); ?></td><td><?php echo esc_html( $eintrag['slug'] ?? '' ); ?></td><td><?php echo esc_html( ( $eintrag['old'] ?? '' ) . ' → ' . ( $eintrag['new'] ?? '' ) ); ?></td><td><?php echo esc_html( $eintrag['action'] ?? '' ); ?></td><td><span class="wpuk-tag <?php echo 'ok' === ( $eintrag['result'] ?? '' ) ? 'ok' : 'rot'; ?>"><?php echo esc_html( ( $eintrag['result'] ?? '' ) . ( ! empty( $eintrag['reason'] ) ? ': ' . $eintrag['reason'] : '' ) ); ?></span></td></tr><?php endforeach; ?></tbody></table><?php else : ?><p>Noch keine Aktionen protokolliert.</p><?php endif; ?></div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wpuk_speichern">
				<?php wp_nonce_field( 'wpuk_speichern' ); ?>
				<div class="wpuk-karte">
				<h2>Einstellungen</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">Update-Kanal</th>
						<td>
							<label><input type="checkbox" name="an" value="1" <?php checked( self::aktiv_wirksam() ); ?> <?php disabled( $an_fest ); ?>> eingeschaltet</label>
							<?php if ( $an_fest ) : ?>
								<p class="description">In wp-config.php festgelegt (<code>ROYALS_UPDATER</code>) – dort ändern.</p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="wpuk-token">GitHub-Token</label></th>
						<td>
							<?php if ( $token_fest ) : ?>
								<p>In wp-config.php festgelegt (<code>ROYALS_UPDATER_TOKEN</code>) – dort ändern.</p>
							<?php else : ?>
				<input type="password" id="wpuk-token" name="token" value="" class="regular-text" autocomplete="new-password" spellcheck="false" placeholder="<?php echo self::token() ? esc_attr( 'leer lassen = behalten' ) : esc_attr( 'github_pat_…' ); ?>">
								<p class="description">
					<?php if ( self::token() ) : ?>
						Token gespeichert. Er wird nie angezeigt.
									<?php else : ?>
						Kein Token gespeichert – öffentliche Repos brauchen keinen.
									<?php endif; ?>
									Nur für private Repos: fein granulierter Token mit „Contents: read“ auf genau diese Repos, mit Ablaufdatum. Wird verschlüsselt gespeichert und nie wieder angezeigt.
								</p>
				<?php if ( self::token() ) : ?>
									<p><label><input type="checkbox" name="token_weg" value="1"> Token entfernen</label></p>
								<?php endif; ?>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button( 'Speichern' ); ?>
				</div>
			</form>
			<?php self::fuss(); ?>
		</div>
		<?php
	}

	public static function speichern_formular() {
		if ( ! current_user_can( self::recht() ) ) {
			wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wpuk_speichern' );
		$in = array(
			'an'        => ! empty( $_POST['an'] ),
			'token'     => isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '',
			'token_weg' => ! empty( $_POST['token_weg'] ),
		);
		if ( defined( 'ROYALS_UPDATER' ) ) {
			$in['an'] = self::aktiv(); // gesperrtes Feld: gespeicherten Wert nicht überschreiben
		}
		if ( defined( 'ROYALS_UPDATER_TOKEN' ) && ROYALS_UPDATER_TOKEN ) {
			$in['token']     = '';
			$in['token_weg'] = false;
		}
		$r = self::speichern( $in );
		if ( true === $r ) {
			global $wpdb;
			// Zwischengespeicherte Release-Listen und Fehler verwerfen, damit der neue Stand sofort gilt.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_royals_updater_' ) . '%', $wpdb->esc_like( '_transient_timeout_royals_updater_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			delete_site_transient( 'update_plugins' );
			delete_site_transient( 'update_themes' );
			delete_transient( 'wpuk_fehler_' . get_current_user_id() );
		} else {
			set_transient( 'wpuk_fehler_' . get_current_user_id(), $r, MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( add_query_arg( 'wpuk', true === $r ? 'ok' : 'fehler', self::url() ) );
		exit;
	}

	private static function aktionsrecht( $cap = 'manage_options' ) {
		if ( ! current_user_can( $cap ) ) wp_die( 'Keine Berechtigung.', '', array( 'response' => 403 ) );
	}

	public static function pruefsumme_formular() {
		self::aktionsrecht( self::recht() );
		check_admin_referer( 'wpuk_pruefsumme' );
		$o = self::opt();
		$o['pruefsumme'] = self::pruefsumme_wert( ! empty( $_POST['pruefsumme'] ) );
		update_site_option( self::OPT, $o );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function update_formular() {
		self::aktionsrecht( 'update_plugins' );
		$plugin = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : '';
		check_admin_referer( 'wpuk_update_' . $plugin );
		if ( ! $plugin || empty( $_POST['backup_bestaetigt'] ) || ! preg_match( '#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+\.php$#', $plugin ) ) {
			wp_die( 'Update abgebrochen: Bitte das Backup bestätigen.', '', array( 'response' => 400 ) );
		}
		if ( ! function_exists( 'get_plugins' ) ) require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$plugins = get_plugins();
		if ( empty( $plugins[ $plugin ]['UpdateURI'] ) || ! preg_match( '#^https://github\.com/Infactionfreddy/[A-Za-z0-9._-]+/?$#', $plugins[ $plugin ]['UpdateURI'] ) ) wp_die( 'Update abgebrochen: Plugin gehört nicht zu diesem Update-Kanal.', '', array( 'response' => 403 ) );
		$url = wp_nonce_url( self_admin_url( 'update.php?action=upgrade-plugin&plugin=' . rawurlencode( $plugin ) ), 'upgrade-plugin_' . $plugin );
		wp_safe_redirect( $url );
		exit;
	}

	public static function jetzt_pruefen() {
		self::aktionsrecht( self::recht() );
		check_admin_referer( 'wpuk_jetzt_pruefen' );
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_royals_updater_' ) . '%', $wpdb->esc_like( '_transient_timeout_royals_updater_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		delete_site_transient( 'update_plugins' );
		delete_site_transient( 'update_themes' );
		update_site_option( 'wpuk_letzte_pruefung', gmdate( 'Y-m-d H:i:s' ) . ' UTC' );
		if ( function_exists( 'wp_update_plugins' ) ) wp_update_plugins();
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function token_pruefen() {
		self::aktionsrecht( self::recht() );
		check_admin_referer( 'wpuk_token_pruefen' );
		$headers = array( 'Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28' );
		$token = WP_Update_Kanal_Einstellungen::token_wirksam();
		if ( '' !== $token ) $headers['Authorization'] = 'Bearer ' . $token;
		$r = wp_safe_remote_get( 'https://api.github.com/rate_limit', array( 'timeout' => 10, 'redirection' => 0, 'headers' => $headers ) );
		$code = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		$exp = self::token_antwort( $code, is_wp_error( $r ) ? array() : self::github_headers( $r ) );
		if ( '' === $token && 200 === $code ) $exp['text'] = 'API erreichbar (ohne Token)';
		$repos = array();
		foreach ( self::plugin_liste() as $row ) $repos[ $row[2] ] = true;
		$statuses = array();
		foreach ( array_keys( $repos ) as $repo ) {
			$rr = wp_safe_remote_get( 'https://api.github.com/repos/Infactionfreddy/' . rawurlencode( $repo ), array( 'timeout' => 10, 'redirection' => 0, 'headers' => $headers ) );
			$rc = is_wp_error( $rr ) ? 0 : (int) wp_remote_retrieve_response_code( $rr );
			$rh = is_wp_error( $rr ) ? array() : self::github_headers( $rr );
			$repo_status = self::token_antwort( $rc, $rh );
			$statuses[ $repo ] = $repo_status;
		}
		update_site_option( 'wpuk_token_status', array( 'rate' => $exp['text'], 'rate_status' => $exp['status'], 'repos' => $statuses ) );
		self::token_ablauf_speichern( $code, $exp['ablauf'] );
		update_site_option( 'wpuk_letzte_pruefung', gmdate( 'Y-m-d H:i:s' ) . ' UTC' );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function rollback() {
		self::aktionsrecht( 'update_plugins' );
		$plugin = isset( $_POST['plugin'] ) ? sanitize_text_field( wp_unslash( $_POST['plugin'] ) ) : '';
		check_admin_referer( 'wpuk_rollback_' . $plugin );
		if ( ! preg_match( '#^[A-Za-z0-9._-]+/[A-Za-z0-9._-]+\.php$#', $plugin ) ) wp_die( 'Ungültiges Plugin.', '', array( 'response' => 400 ) );
		if ( ! function_exists( 'get_plugins' ) ) require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$installed = get_plugins();
		if ( empty( $installed[ $plugin ]['UpdateURI'] ) || ! preg_match( '#^https://github\.com/Infactionfreddy/[A-Za-z0-9._-]+/?$#', $installed[ $plugin ]['UpdateURI'] ) ) wp_die( 'Zurückrollen ist nur für Plugins dieses Update-Kanals verfügbar.', '', array( 'response' => 403 ) );
		$slug = dirname( $plugin );
		$alte_version = (string) ( $installed[ $plugin ]['Version'] ?? '' );
		$files = self::sicherungen( $slug );
		$zip = $files[0] ?? '';
		$uploads = wp_upload_dir();
		$dir = trailingslashit( $uploads['basedir'] ) . 'wp-update-kanal-sicherung';
		if ( ! function_exists( 'unzip_file' ) ) require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( ! $zip || is_link( $dir ) || ! Royals_Updater::sicherung_hash_gueltig( $zip, $slug ) || ! Royals_Updater::zip_sicher( $zip, $slug ) || ! function_exists( 'unzip_file' ) || ! WP_Filesystem() ) {
			Royals_Updater::protokoll( array( 'slug' => $slug, 'result' => 'Fehler', 'reason' => 'Sicherung ungültig oder nicht verfügbar', 'action' => 'rollback' ) );
			wp_die( 'Zurückrollen abgebrochen: Sicherung ungültig oder nicht verfügbar.', '', array( 'response' => 400 ) );
		}
		global $wp_filesystem;
		$stage = WP_PLUGIN_DIR . '/.wpuk-restore-' . wp_generate_password( 12, false, false );
		if ( ! wp_mkdir_p( $stage ) || is_wp_error( unzip_file( $zip, $stage ) ) || ! is_dir( $stage . '/' . $slug ) || ! Royals_Updater::tree_safe_public( $stage . '/' . $slug ) ) {
			$wp_filesystem->delete( $stage, true );
			Royals_Updater::protokoll( array( 'slug' => $slug, 'result' => 'Fehler', 'reason' => 'Entpacken fehlgeschlagen', 'action' => 'rollback' ) );
			wp_die( 'Zurückrollen abgebrochen: Sicherung konnte nicht sicher entpackt werden.', '', array( 'response' => 500 ) );
		}
		$restored_main = $stage . '/' . $plugin;
		$header = is_file( $restored_main ) ? get_file_data( $restored_main, array( 'name' => 'Plugin Name', 'version' => 'Version' ) ) : array();
		$neue_version = (string) ( $header['version'] ?? '' );
		if ( empty( $header['name'] ) || '' === $neue_version ) {
			$wp_filesystem->delete( $stage, true );
			Royals_Updater::protokoll( array( 'slug' => $slug, 'result' => 'Fehler', 'reason' => 'Sicherung enthält kein gültiges Plugin', 'action' => 'rollback' ) );
			wp_die( 'Zurückrollen abgebrochen: Sicherung enthält kein gültiges Plugin.', '', array( 'response' => 400 ) );
		}
		$target = WP_PLUGIN_DIR . '/' . $slug;
		$old = WP_PLUGIN_DIR . '/.wpuk-old-' . wp_generate_password( 12, false, false );
		if ( is_link( $target ) || ! is_dir( $target ) || 0 !== strpos( realpath( $target ), realpath( WP_PLUGIN_DIR ) . DIRECTORY_SEPARATOR ) ) {
			$wp_filesystem->delete( $stage, true );
			Royals_Updater::protokoll( array( 'slug' => $slug, 'result' => 'Fehler', 'reason' => 'Plugin-Pfad ungültig', 'action' => 'rollback' ) );
			wp_die( 'Zurückrollen abgebrochen: Plugin-Pfad ungültig.', '', array( 'response' => 400 ) );
		}
		if ( ! $wp_filesystem->move( $target, $old, true ) || ! $wp_filesystem->move( $stage . '/' . $slug, $target, true ) ) {
			if ( is_dir( $old ) ) {
				if ( file_exists( $target ) ) $wp_filesystem->delete( $target, true );
				$wp_filesystem->move( $old, $target, true );
			}
			$wp_filesystem->delete( $stage, true );
			Royals_Updater::protokoll( array( 'slug' => $slug, 'result' => 'Fehler', 'reason' => 'Dateien konnten nicht ersetzt werden', 'action' => 'rollback' ) );
			wp_die( 'Zurückrollen fehlgeschlagen. Die bisherige Plugin-Version wurde wiederhergestellt, soweit möglich.', '', array( 'response' => 500 ) );
		}
		$wp_filesystem->delete( $old, true );
		$wp_filesystem->delete( $stage, true );
		wp_clean_plugins_cache( true );
		Royals_Updater::protokoll( array( 'slug' => $slug, 'old' => $alte_version, 'new' => $neue_version, 'result' => 'ok', 'action' => 'rollback' ) );
		wp_safe_redirect( self::url() );
		exit;
	}

	public static function ablauf_hinweis() {
		if ( ! current_user_can( 'manage_options' ) ) return;
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'index', 'settings_page_' . self::SEITE, 'plugins', 'update-core' ), true ) ) return;
		$datum = (string) get_site_option( 'wpuk_token_ablauf', '' );
		$tage = '' !== $datum ? self::days_left( $datum ) : null;
		if ( null === $tage || $tage > 14 ) return;
		echo '<div class="notice notice-' . ( $tage < 0 ? 'error' : 'warning' ) . '"><p><strong>WP Update-Kanal:</strong> ' . esc_html( 'GitHub-Token ' . ( $tage < 0 ? 'abgelaufen am ' : 'läuft bald ab am ' ) . $datum . ' (' . $tage . ' Tagen).' ) . '</p></div>';
	}
}
