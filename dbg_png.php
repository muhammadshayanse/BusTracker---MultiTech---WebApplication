<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$W=128; $H=64;

// Build pixel array — each row must be independent
$px = [];
for ($y = 0; $y < $H; $y++) {
    $px[$y] = [];
    for ($x = 0; $x < $W; $x++) {
        $px[$y][$x] = [0, 0, 0, 0]; // transparent
    }
}

// Paint a red rectangle
for ($y = 10; $y < 54; $y++)
    for ($x = 10; $x < 118; $x++)
        $px[$y][$x] = [220, 50, 47, 255];

// Build raw scanlines
$raw = '';
for ($y = 0; $y < $H; $y++) {
    $raw .= chr(0); // filter None
    for ($x = 0; $x < $W; $x++) {
        $c = $px[$y][$x];
        $raw .= chr($c[0]) . chr($c[1]) . chr($c[2]) . chr($c[3]);
    }
}

$comp = gzcompress($raw, 9);

$result = 'raw=' . strlen($raw) . ' comp=' . strlen($comp);
file_put_contents(__DIR__ . '/dbg_result.txt', $result);
