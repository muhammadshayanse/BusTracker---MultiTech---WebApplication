<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

/**
 * Generates assets/images/bus-top.png
 * 256 x 128 RGBA — realistic top-view red city bus, transparent background.
 * Front of bus faces RIGHT (+X). Displayed at 128x64 in Leaflet (2x retina).
 * Pure PHP, no GD/Imagick.
 */

// ── PNG writer ─────────────────────────────────────────────────────
function chunk(string $t, string $d): string {
    $c = crc32($t.$d); if ($c<0) $c+=4294967296;
    return pack('N',strlen($d)).$t.$d.pack('N',$c);
}
function writePNG(int $W, int $H, array &$px): string {
    $hdr = pack('N',$W).pack('N',$H).chr(8).chr(6).chr(0).chr(0).chr(0);
    $raw = '';
    for ($y=0;$y<$H;$y++) {
        $raw .= "\x00";
        for ($x=0;$x<$W;$x++) {
            $p=$px[$y][$x];
            $raw .= chr($p[0]).chr($p[1]).chr($p[2]).chr($p[3]);
        }
    }
    return "\x89PNG\r\n\x1a\n".chunk('IHDR',$hdr).chunk('IDAT',gzcompress($raw,9)).chunk('IEND','');
}

// ── Canvas ─────────────────────────────────────────────────────────
$W=256; $H=128;
$px=[];
for($y=0;$y<$H;$y++){$px[$y]=[];for($x=0;$x<$W;$x++)$px[$y][$x]=[0,0,0,0];}

// ── Pixel ops ──────────────────────────────────────────────────────
// Set pixel (hard)
function S(array &$px,int $x,int $y,array $c):void{
    global $W,$H; if($x<0||$x>=$W||$y<0||$y>=$H)return; $px[$y][$x]=$c;
}
// Blend pixel (alpha composite over existing)
function B(array &$px,int $x,int $y,array $c):void{
    global $W,$H; if($x<0||$x>=$W||$y<0||$y>=$H)return;
    $a=$c[3]/255.0;$ia=1-$a;$b=$px[$y][$x];$ba=$b[3]/255.0;
    $oa=$a+$ba*$ia; if($oa<.001){$px[$y][$x]=[0,0,0,0];return;}
    $px[$y][$x]=[(int)(($c[0]*$a+$b[0]*$ba*$ia)/$oa),(int)(($c[1]*$a+$b[1]*$ba*$ia)/$oa),(int)(($c[2]*$a+$b[2]*$ba*$ia)/$oa),(int)($oa*255)];
}
// Fill rectangle
function R(array &$px,int $x,int $y,int $w,int $h,array $c):void{
    for($dy=0;$dy<$h;$dy++)for($dx=0;$dx<$w;$dx++)S($px,$x+$dx,$y+$dy,$c);
}
// Blend rectangle
function BR(array &$px,int $x,int $y,int $w,int $h,array $c):void{
    for($dy=0;$dy<$h;$dy++)for($dx=0;$dx<$w;$dx++)B($px,$x+$dx,$y+$dy,$c);
}
// Rounded rectangle (corner radius r)
function RR(array &$px,int $x,int $y,int $w,int $h,int $r,array $c):void{
    for($dy=0;$dy<$h;$dy++){
        for($dx=0;$dx<$w;$dx++){
            $px2=$x+$dx;$py=$y+$dy;
            // corner check
            $inCorner=false;
            if($dx<$r&&$dy<$r){$nx=$r-$dx-.5;$ny=$r-$dy-.5;if($nx*$nx+$ny*$ny>($r-.5)*($r-.5))$inCorner=true;}
            if($dx>=$w-$r&&$dy<$r){$nx=$dx-($w-$r)+.5;$ny=$r-$dy-.5;if($nx*$nx+$ny*$ny>($r-.5)*($r-.5))$inCorner=true;}
            if($dx<$r&&$dy>=$h-$r){$nx=$r-$dx-.5;$ny=$dy-($h-$r)+.5;if($nx*$nx+$ny*$ny>($r-.5)*($r-.5))$inCorner=true;}
            if($dx>=$w-$r&&$dy>=$h-$r){$nx=$dx-($w-$r)+.5;$ny=$dy-($h-$r)+.5;if($nx*$nx+$ny*$ny>($r-.5)*($r-.5))$inCorner=true;}
            if(!$inCorner)S($px,$px2,$py,$c);
        }
    }
}
// Ellipse fill
function E(array &$px,float $cx,float $cy,float $rx,float $ry,array $c,bool $soft=false):void{
    global $W,$H;
    for($y=(int)($cy-$ry-1);$y<=(int)($cy+$ry+1);$y++){
        for($x=(int)($cx-$rx-1);$x<=(int)($cx+$rx+1);$x++){
            if($y<0||$y>=$H||$x<0||$x>=$W)continue;
            $nx=($x-$cx)/$rx;$ny=($y-$cy)/$ry;$d=$nx*$nx+$ny*$ny;
            if($d>1.0)continue;
            if($soft){$al=(int)($c[3]*max(0,1-$d));B($px,$x,$y,[$c[0],$c[1],$c[2],$al]);}
            else S($px,$x,$y,$c);
        }
    }
}
// Vertical gradient fill in rectangle
function GR(array &$px,int $x,int $y,int $w,int $h,array $top,array $bot):void{
    for($dy=0;$dy<$h;$dy++){
        $t=$h>1?$dy/($h-1):0;
        $c=[(int)($top[0]+(($bot[0]-$top[0])*$t)),(int)($top[1]+(($bot[1]-$top[1])*$t)),(int)($top[2]+(($bot[2]-$top[2])*$t)),$top[3]];
        for($dx=0;$dx<$w;$dx++)S($px,$x+$dx,$y+$dy,$c);
    }
}

// ── Palette ────────────────────────────────────────────────────────
// Body reds
$R1=[210,30, 30,255]; // dark red (sides/shadow)
$R2=[230,50, 45,255]; // mid red (main body)
$R3=[245,75, 68,255]; // light red (roof centre)
$R4=[255,105,95,255]; // highlight (roof peak)
$R5=[195,20, 20,255]; // very dark (rear/underside)
// Glass
$G1=[130,195,245,200]; // glass blue
$G2=[200,230,255,160]; // glass highlight
$G3=[ 80,150,210,220]; // glass shadow
// Tyre / wheel
$T1=[ 22, 22, 22,255]; // tyre rubber
$T2=[ 65, 65, 65,255]; // rim outer
$T3=[110,110,110,255]; // rim mid
$T4=[155,155,155,255]; // rim highlight
$T5=[ 40, 40, 40,255]; // hub
// Misc
$AC1=[ 45, 45, 45,255]; // AC unit dark
$AC2=[ 90, 90, 90,255]; // AC unit mid
$AC3=[130,130,130,255]; // AC vent
$HL1=[255,252,170,255]; // headlight warm
$HL2=[255,255,210,255]; // headlight bright
$DB1=[ 12, 12, 12,255]; // dest board bg
$DB2=[255,210, 35,255]; // dest board amber
$PL =[170, 15, 15,160]; // panel line
$DR =[120,  8,  8,180]; // door line
$WH =[255,255,255, 30]; // subtle white edge
$SH =[  0,  0,  0,  0]; // transparent (shadow drawn separately)

// ══════════════════════════════════════════════════════════════════
//  DRAW — back to front
// ══════════════════════════════════════════════════════════════════

// ── 1. Drop shadow (soft ellipse, offset +6 down, +4 right) ───────
E($px, 134, 76, 106, 20, [0,0,0,110], true);

// ── 2. Tyres (before body so body overlaps inner edge) ────────────
// Each tyre: rubber outer → rim → hub highlight → centre dot
// Positions: front = right side of canvas, rear = left side
// Top of canvas = left side of bus, bottom = right side

// Front-left tyre  (top-right)
R($px, 192,  6, 44, 26, $T1);
R($px, 197,  9, 34, 20, $T2);
R($px, 200, 11, 28, 16, $T3);
E($px, 214, 19, 10, 8, $T4);
E($px, 214, 19,  5, 4, $T5);
E($px, 214, 19,  2, 2, $T3);

// Front-right tyre (bottom-right)
R($px, 192, 96, 44, 26, $T1);
R($px, 197, 99, 34, 20, $T2);
R($px, 200,101, 28, 16, $T3);
E($px, 214,109, 10, 8, $T4);
E($px, 214,109,  5, 4, $T5);
E($px, 214,109,  2, 2, $T3);

// Rear-left tyre   (top-left)
R($px,  20,  6, 44, 26, $T1);
R($px,  25,  9, 34, 20, $T2);
R($px,  28, 11, 28, 16, $T3);
E($px,  42, 19, 10, 8, $T4);
E($px,  42, 19,  5, 4, $T5);
E($px,  42, 19,  2, 2, $T3);

// Rear-right tyre  (bottom-left)
R($px,  20, 96, 44, 26, $T1);
R($px,  25, 99, 34, 20, $T2);
R($px,  28,101, 28, 16, $T3);
E($px,  42,109, 10, 8, $T4);
E($px,  42,109,  5, 4, $T5);
E($px,  42,109,  2, 2, $T3);

// ── 3. Main body ──────────────────────────────────────────────────
// Base dark layer (gives depth at edges)
RR($px, 18, 20, 220, 88, 8, $R1);
// Mid layer
RR($px, 20, 21, 216, 86, 7, $R2);
// Inner (slightly lighter)
RR($px, 22, 22, 212, 84, 6, $R2);

// ── 4. Roof gradient (top-lit) ────────────────────────────────────
// Upper half of body gets lighter (roof highlight)
GR($px, 24, 22, 208, 30, $R4, $R3);
// Lower half stays mid
GR($px, 24, 52, 208, 54, $R2, $R1);

// ── 5. Roof centre shine strip ────────────────────────────────────
BR($px, 30, 24, 196, 18, [255,255,255,22]);
BR($px, 40, 26, 176, 10, [255,255,255,18]);

// ── 6. Longitudinal body panel lines ─────────────────────────────
R($px, 18, 46, 220, 3, $PL);
R($px, 18, 79, 220, 3, $PL);

// ── 7. Left-side windows (top of canvas = left side of bus) ───────
// Win L1
RR($px, 68, 24, 36, 22, 3, $G1);
BR($px, 70, 25, 14,  6, $G2);
BR($px, 70, 25, 14,  6, [255,255,255,60]);
// Win L2
RR($px,112, 24, 36, 22, 3, $G1);
BR($px,114, 25, 14,  6, $G2);
// Win L3
RR($px,156, 24, 30, 22, 3, $G1);
BR($px,158, 25, 12,  6, $G2);
// Win L4 (small, near front)
RR($px,194, 24, 18, 22, 3, $G3);
BR($px,195, 25,  8,  6, $G2);

// ── 8. Right-side windows (bottom of canvas = right side) ─────────
// Win R1
RR($px, 68, 82, 36, 22, 3, $G1);
BR($px, 70, 83, 14,  6, $G2);
// Win R2
RR($px,112, 82, 36, 22, 3, $G1);
BR($px,114, 83, 14,  6, $G2);
// Win R3
RR($px,156, 82, 30, 22, 3, $G1);
BR($px,158, 83, 12,  6, $G2);
// Win R4
RR($px,194, 82, 18, 22, 3, $G3);
BR($px,195, 83,  8,  6, $G2);

// ── 9. Front windshield (right = front of bus) ────────────────────
RR($px, 210, 24, 24, 80, 4, $G1);
BR($px, 212, 26, 10, 28, $G2);
BR($px, 212, 60, 10, 20, [255,255,255,40]);
// Windshield frame
BR($px, 210, 24, 24,  3, [0,0,0,80]);
BR($px, 210,101, 24,  3, [0,0,0,80]);

// ── 10. Rear panel (left = rear of bus) ───────────────────────────
R($px, 18, 24, 16, 80, $R5);
BR($px, 20, 26, 10, 76, [0,0,0,40]);
// Rear lights (small red rectangles)
R($px, 18, 26,  8, 14, [255,60,60,255]);
R($px, 18, 88,  8, 14, [255,60,60,255]);
BR($px, 19, 27,  6, 12, [255,120,120,200]);

// ── 11. Headlights (front corners) ────────────────────────────────
RR($px, 228, 22, 10, 16, 2, $HL1);
BR($px, 229, 23,  7, 10, $HL2);
RR($px, 228, 90, 10, 16, 2, $HL1);
BR($px, 229, 91,  7, 10, $HL2);
// Headlight glow
BR($px, 226, 20, 14, 20, [255,252,170,30]);
BR($px, 226, 88, 14, 20, [255,252,170,30]);

// ── 12. Roof AC unit (centre) ─────────────────────────────────────
RR($px, 80, 20, 96, 12, 3, $AC1);
R($px, 84, 21, 88,  8, $AC2);
// AC vents
for ($i=0;$i<8;$i++) {
    R($px, 86+$i*11, 22, 8, 6, $AC1);
    R($px, 87+$i*11, 23, 6, 4, $AC3);
}

// ── 13. Destination board (front top) ─────────────────────────────
R($px, 210, 20, 28, 14, $DB1);
R($px, 212, 21, 24, 10, $DB2);
BR($px, 213, 22, 22,  6, [255,255,255,40]);

// ── 14. Door lines (right side, rear third) ───────────────────────
R($px, 52, 82,  3, 22, $DR);
R($px, 66, 82,  3, 22, $DR);
// Door handle
R($px, 56, 90,  8,  4, [80,8,8,200]);

// ── 15. Body edge darkening (realistic side shadow) ───────────────
for ($y=20;$y<108;$y++) {
    B($px, 18,$y,[0,0,0,90]); B($px,19,$y,[0,0,0,55]); B($px,20,$y,[0,0,0,25]);
    B($px,235,$y,[0,0,0,90]); B($px,234,$y,[0,0,0,55]); B($px,233,$y,[0,0,0,25]);
}
// Top/bottom edge darkening
for ($x=20;$x<236;$x++) {
    B($px,$x,20,[0,0,0,70]); B($px,$x,21,[0,0,0,35]);
    B($px,$x,107,[0,0,0,70]); B($px,$x,106,[0,0,0,35]);
}

// ── 16. Roof top-edge highlight ───────────────────────────────────
for ($x=24;$x<232;$x++) B($px,$x,22,[255,255,255,35]);
for ($x=26;$x<230;$x++) B($px,$x,23,[255,255,255,18]);

// ── 17. Subtle body sheen (diagonal highlight) ────────────────────
for ($y=24;$y<50;$y++) {
    $alpha=(int)(20*(1-($y-24)/26.0));
    for ($x=24;$x<232;$x++) B($px,$x,$y,[255,255,255,$alpha]);
}

// ── Write ──────────────────────────────────────────────────────────
$out  = __DIR__ . '/assets/images/bus-top.png';
$png  = writePNG($W, $H, $px);
file_put_contents($out, $png);
file_put_contents(__DIR__.'/png_check.txt', 'OK bytes='.strlen($png).' path='.$out);
