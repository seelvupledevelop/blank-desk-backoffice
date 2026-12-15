<?php
/** Plagiarism / duplicate detection. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_plagiarism_threshold(): float { $v=(float)get_option('bd_plagiarism_threshold',0.85); return max(0,min(1,$v)); }
function bd_content_hash(string $text): string { return hash('sha256',preg_replace('/\s+/',' ',trim($text))); }
function bd_image_hash(string $path): string {
    if(!file_exists($path)) return '';
    $img=imagecreatefromstring((string)file_get_contents($path));
    if(!$img) return '';
    imagefilter($img,IMG_FILTER_GRAYSCALE);
    $w=8;$h=8; $small=imagescale($img,$w,$h);
    $bits='';
    for($y=0;$y<$h;$y++) for($x=0;$x<$w;$x++){
        $c=imagecolorat($small,$x,$y); $bits.=($c&0xFF)>127?'1':'0';
    }
    imagedestroy($img); imagedestroy($small);
    return base_convert($bits,2,16);
}