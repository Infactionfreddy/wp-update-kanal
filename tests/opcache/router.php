<?php
// Zwei Aufrufe gegen denselben PHP-Server mit OPcache: 1) nur das Plugin, 2) altes mu-Plugin zuerst, dann das Plugin.
// Erwartung: beide Aufrufe ohne Fatal (OPcache darf die Klasse des Plugins nicht vor dem Wächter binden).
require dirname( __DIR__ ) . '/bootstrap.php';
if ( ! empty( $_GET['alt'] ) ) {
	require __DIR__ . '/alt-mu.php';
}
require dirname( __DIR__, 2 ) . '/wp-update-kanal.php';
echo 'ok:' . ( ( new ReflectionClass( 'Royals_Updater' ) )->getFileName() === realpath( __DIR__ . '/alt-mu.php' ) ? 'alt' : 'neu' );
