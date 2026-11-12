<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$base = __DIR__ . DIRECTORY_SEPARATOR;
$out  = '';

// Check bus-marker.png in detail
$d = file_get_contents($base . 'assets/icons/bus-marker.png');
$w = unpack('N', substr($d, 16, 4))[1];
$h = unpack('N', substr($d, 20, 4))[1];
$ct = ord($d[25]);
$out .= "bus-marker.png: {$w}x{$h} colourtype=$ct size=" . strlen($d) . "B\n";

// Decompress IDAT to sample some pixels
// Find IDAT chunk
$pos = 8;
$idatData = '';
while ($pos < strlen($d)) {
    $len  = unpack('N', substr($d, $pos, 4))[1];
    $type = substr($d, $pos+4, 4);
    $data = substr($d, $pos+8, $len);
    if ($type === 'IDAT') $idatData .= $data;
    $pos += 12 + $len;
}
$raw = @gzuncompress($idatData);
if ($raw === false) {
    $out .= "Could not decompress IDAT\n";
} else {
    $out .= "Decompressed raw bytes: " . strlen($raw) . "\n";
    $stride = $w * 4 + 1; // RGBA + filter byte per row
    // Sample centre pixel
    $cy = (int)($h/2); $cx = (int)($w/2);
    $off = $cy * $stride + 1 + $cx * 4;
    $r = ord($raw[$off]); $g = ord($raw[$off+1]);
    $b = ord($raw[$off+2]); $a = ord($raw[$off+3]);
    $out .= "Centre pixel ($cx,$cy): R=$r G=$g B=$b A=$a\n";
    // Sample corner pixel (should be transparent)
    $off2 = 0 * $stride + 1 + 0 * 4;
    $r2=ord($raw[$off2]);$g2=ord($raw[$off2+1]);$b2=ord($raw[$off2+2]);$a2=ord($raw[$off2+3]);
    $out .= "Corner pixel (0,0): R=$r2 G=$g2 B=$b2 A=$a2\n";
    // Sample a few pixels near centre to find dominant colour
    $reds = 0; $total = 0;
    for ($sy = (int)($h*0.3); $sy < (int)($h*0.7); $sy++) {
        for ($sx = (int)($w*0.3); $sx < (int)($w*0.7); $sx++) {
            $o = $sy*$stride+1+$sx*4;
            $pr=ord($raw[$o]);$pg=ord($raw[$o+1]);$pb=ord($raw[$o+2]);$pa=ord($raw[$o+3]);
            if ($pa > 128) { $total++;
                if ($pr > 150 && $pg < 100 && $pb < 100) $reds++;
            }
        }
    }
    $out .= "Centre region: $total opaque pixels, $reds red pixels\n";
}

file_put_contents($base . 'png_check.txt', $out);
