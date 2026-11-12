<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$base = __DIR__ . DIRECTORY_SEPARATOR;
$files = [
    'assets/images/bus-red-topview.png',
    'assets/images/bus body.png',
    'assets/icons/bus-marker.png',
];
$out = '';
foreach ($files as $f) {
    $path = $base . $f;
    if (!file_exists($path)) { $out .= "$f MISSING\n"; continue; }
    $d    = file_get_contents($path);
    $sig  = bin2hex(substr($d, 0, 4));
    $ok   = ($sig === '89504e47') ? 'VALID_PNG' : "BAD_SIG:$sig";
    $w = $h = $ct = '?';
    if ($ok === 'VALID_PNG') {
        $w  = unpack('N', substr($d, 16, 4))[1];
        $h  = unpack('N', substr($d, 20, 4))[1];
        $ct = ord($d[25]);   // colour type: 2=RGB 6=RGBA
    }
    $out .= "$f  $ok  {$w}x{$h}  ct=$ct  " . strlen($d) . "B\n";
}
file_put_contents($base . 'png_check.txt', $out);
