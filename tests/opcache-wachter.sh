#!/bin/sh
# Regression C1 (Review 04.12.): mu-Plugin „Royals Updater“ und Plugin gleichzeitig unter OPcache → kein „Cannot redeclare class“.
set -eu
cd "$(dirname "$0")/opcache"
php -d zend_extension=opcache -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.validate_timestamps=0 -S 127.0.0.1:8765 router.php >/tmp/opc-server.log 2>&1 &
pid=$!; trap 'kill $pid 2>/dev/null' EXIT; sleep 1
a=$(php -r 'echo file_get_contents("http://127.0.0.1:8765/?alt=0");')
b=$(php -r 'echo file_get_contents("http://127.0.0.1:8765/?alt=1");')
echo "Aufruf 1 (nur Plugin): $a"; echo "Aufruf 2 (altes mu-Plugin zuerst): $b"
case "$a$b" in *Fatal*|*rror*) echo "FEHLER"; exit 1 ;; esac
[ "$a" = "ok:neu" ] && [ "$b" = "ok:alt" ] || { echo "FEHLER: erwartet ok:neu / ok:alt"; exit 1; }
echo "OK"
