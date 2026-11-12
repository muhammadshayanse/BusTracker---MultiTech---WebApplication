<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$size = 512;
$img  = imagecreatetruecolor($size, $size);
imagesavealpha($img, true);
imagealphablending($img, false);
$transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
imagefill($img, 0, 0, $transparent);
imagealphablending($img, true);

$red   = imagecolorallocate($img, 229, 57,  53);
$white = imagecolorallocate($img, 255, 255, 255);

function rr($img, $x0, $y0, $x1, $y1, $r, $col) {
    imagefilledrectangle($img, $x0+$r, $y0,    $x1-$r, $y1,    $col);
    imagefilledrectangle($img, $x0,    $y0+$r, $x1,    $y1-$r, $col);
    imagefilledellipse($img, $x0+$r, $y0+$r, $r*2, $r*2, $col);
    imagefilledellipse($img, $x1-$r, $y0+$r, $r*2, $r*2, $col);
    imagefilledellipse($img, $x0+$r, $y1-$r, $r*2, $r*2, $col);
    imagefilledellipse($img, $x1-$r, $y1-$r, $r*2, $r*2, $col);
}

// Solid red circle (full bleed)
imagefilledellipse($img, 256, 256, 512, 512, $red);

// Bus body
rr($img, 148, 168, 364, 364, 24, $white);

// Roof bump
rr($img, 172, 144, 340, 184, 16, $white);

// Window strip (red cutout)
rr($img, 168, 188, 344, 252, 10, $red);

// Center window divider (white post)
imagefilledrectangle($img, 248, 188, 264, 252, $white);

// Door cutout (right side, red)
rr($img, 282, 272, 344, 364, 8, $red);

// Wheels
imagefilledellipse($img, 196, 388, 68, 68, $white);
imagefilledellipse($img, 316, 388, 68, 68, $white);

// Wheel holes (red)
imagefilledellipse($img, 196, 388, 32, 32, $red);
imagefilledellipse($img, 316, 388, 32, 32, $red);

$out = __DIR__ . '/assets/icons/bus-marker.png';
imagepng($img, $out, 9);
imagedestroy($img);
echo "Saved: $out\n";
