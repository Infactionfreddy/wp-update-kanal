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

	/** Letzte 4 Zeichen zur Wiedererkennung, nie mehr. */
	public static function ende() {
		$t = self::token();
		return strlen( $t ) >= 20 ? substr( $t, -4 ) : '';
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
		} elseif ( '' !== $neu ) {
			$o['token'] = self::zu( $neu );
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
			if ( ! preg_match( '#^https://github\.com/[^/]+/([A-Za-z0-9._-]+)/?$#', (string) ( $d['UpdateURI'] ?? '' ), $m ) ) {
				continue;
			}
			$neu = ( is_object( $upd ) && isset( $upd->response[ $datei ] ) ) ? $upd->response[ $datei ] : null;
			if ( $neu ) {
				$st = array( 'warn', 'Update ' . $neu->new_version );
			} elseif ( isset( $fehler[ $m[1] ] ) ) {
				$st = array( 'rot', 404 === (int) $fehler[ $m[1] ] ? 'Repo nicht gefunden (404)' : 'GitHub verweigert (' . (int) $fehler[ $m[1] ] . ')' );
			} else {
				$st = array( 'ok', 'aktuell' );
			}
			$zeilen[] = array( $d['Name'], $d['Version'], $m[1], $st );
		}
		return $zeilen;
	}

	public static function seite() {
		if ( ! current_user_can( self::recht() ) ) {
			return;
		}
		$an_fest    = defined( 'ROYALS_UPDATER' );
		$token_fest = defined( 'ROYALS_UPDATER_TOKEN' ) && ROYALS_UPDATER_TOKEN;
		$meldung    = isset( $_GET['wpuk'] ) ? sanitize_key( wp_unslash( $_GET['wpuk'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nur Anzeige
		$fehler     = get_transient( 'wpuk_fehler_' . get_current_user_id() );
		$ende       = self::ende();
		$upd        = get_site_transient( 'update_plugins' );
		$liste      = self::plugin_liste();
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
					<thead><tr><th>Plugin</th><th>Installiert</th><th>GitHub-Repo</th><th>Status</th></tr></thead>
					<tbody>
					<?php foreach ( $liste as $z ) : ?>
						<tr><td><?php echo esc_html( $z[0] ); ?></td><td><?php echo esc_html( $z[1] ); ?></td><td><?php echo esc_html( $z[2] ); ?></td><td><span class="wpuk-tag <?php echo esc_attr( $z[3][0] ); ?>"><?php echo esc_html( $z[3][1] ); ?></span></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php endif; ?>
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
								<input type="password" id="wpuk-token" name="token" value="" class="regular-text" autocomplete="new-password" spellcheck="false" placeholder="<?php echo $ende ? esc_attr( 'leer lassen = behalten' ) : esc_attr( 'github_pat_…' ); ?>">
								<p class="description">
									<?php if ( $ende ) : ?>
										Gespeichert (endet auf <code>…<?php echo esc_html( $ende ); ?></code>).
									<?php else : ?>
										Kein Token gespeichert – öffentliche Repos brauchen keinen.
									<?php endif; ?>
									Nur für private Repos: fein granulierter Token mit „Contents: read“ auf genau diese Repos, mit Ablaufdatum. Wird verschlüsselt gespeichert und nie wieder angezeigt.
								</p>
								<?php if ( $ende ) : ?>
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
}
