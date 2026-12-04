<?php
/**
 * Beim Löschen des Plugins: Einstellungen samt verschlüsseltem Token entfernen.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_site_option( 'royals_updater_einstellungen' );
