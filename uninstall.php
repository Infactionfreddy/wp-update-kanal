<?php
/**
 * Beim Löschen des Plugins: Einstellungen samt verschlüsseltem Token entfernen.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_site_option( 'royals_updater_einstellungen' );
delete_site_option( 'wpuk_protokoll' );
delete_site_option( 'wpuk_token_ablauf' );
delete_site_option( 'wpuk_token_status' );
delete_site_option( 'wpuk_letzte_pruefung' );
delete_site_option( 'wpuk_ungeprueft' );
delete_site_option( 'wpuk_sicherung_hashes' );

// Die Sicherungen liegen ausschließlich im vom Plugin angelegten Upload-Unterordner.
$uploads = wp_upload_dir();
$dir     = trailingslashit( $uploads['basedir'] ) . 'wp-update-kanal-sicherung';
if ( is_dir( $dir ) && ! is_link( $dir ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	if ( WP_Filesystem() ) {
		global $wp_filesystem;
		$wp_filesystem->delete( $dir, true );
	}
	if ( is_dir( $dir ) && ! is_link( $dir ) ) {
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $iterator as $item ) {
			is_link( $item->getPathname() ) || $item->isFile() ? @unlink( $item->getPathname() ) : @rmdir( $item->getPathname() );
		}
		@rmdir( $dir );
	}
}
