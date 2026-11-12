<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$d = file_get_contents(__DIR__.'/assets/images/bus-top.png');
$w = unpack('N',substr($d,16,4))[1];
$h = unpack('N',substr($d,20,4))[1];
$pos=8; $idat='';
while($pos<strlen($d)){
    $len=unpack('N',substr($d,$pos,4))[1];
    $type=substr($d,$pos+4,4);
    if($type==='IDAT')$idat.=substr($d,$pos+8,$len);
    $pos+=12+$len;
}
$raw=gzuncompress($idat);
$stride=$w*4+1;
$opaque=$red=0;
for($y=0;$y<$h;$y++) for($x=0;$x<$w;$x++){
    $o=$y*$stride+1+$x*4;
    $r=ord($raw[$o]);$g=ord($raw[$o+1]);$b=ord($raw[$o+2]);$a=ord($raw[$o+3]);
    if($a>128){$opaque++;if($r>150&&$g<100&&$b<100)$red++;}
}
$cx=(int)($w/2);$cy=(int)($h/2);
$o2=$cy*$stride+1+$cx*4;
$cr=ord($raw[$o2]);$cg=ord($raw[$o2+1]);$cb=ord($raw[$o2+2]);$ca=ord($raw[$o2+3]);
file_put_contents(__DIR__.'/png_check.txt',
    "bus-top.png {$w}x{$h} ".strlen($d)."B\n".
    "opaque=$opaque red=$red\n".
    "centre($cx,$cy): R=$cr G=$cg B=$cb A=$ca\n"
);
