<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$f = file_get_contents(__DIR__ . '/assets/images/bus-red-topview.png');
$out = 'size=' . strlen($f) . "\n";
$out .= 'sig=' . bin2hex(substr($f, 0, 8)) . "\n";
$w = unpack('N', substr($f, 16, 4))[1];
$h = unpack('N', substr($f, 20, 4))[1];
$out .= "w=$w h=$h\n";
$out .= 'colourtype=' . ord($f[25]) . "\n";
file_put_contents(__DIR__ . '/dbg_result.txt', $out);
