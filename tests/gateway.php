<?php

// Nachgestelltes Mediola-Gateway: schreibt jeden Befehl mit Zeitstempel ins Log
$dir = getenv('ROTO_TEST_DIR');
file_put_contents($dir . '/log', microtime(true) . ' ' . $_SERVER['REQUEST_URI'] . "\n", FILE_APPEND);
if (is_file($dir . '/fail')) {
    echo '{XC_ERR}{"code":"010000"}';
} elseif (($_GET['XC_FNC'] ?? '') === 'getstates') {
    // V5 und neuer antworten mit JSON, ältere mit {XC_SUC} vor der Liste. "sid" ist nur die laufende Nummer im Gateway.
    $list = '[{"type":"BK","sid":"03","adr":"123456","config":"","state":""},{"type":"WR","sid":"02","adr":"AAAAAA"}]';
    echo is_file($dir . '/old') ? '{XC_SUC}' . $list : '{"XC_SUC":' . $list . '}';
} else {
    echo '{XC_SUC}';
}
