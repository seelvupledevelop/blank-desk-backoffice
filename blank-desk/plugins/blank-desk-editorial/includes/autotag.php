<?php
/** Auto-tagging. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_autotag_min_confidence(): float { $v=(float)get_option('bd_autotag_min_confidence',0.6); return max(0,min(1,$v)); }
function bd_autotag_max_tags(): int { $v=(int)get_option('bd_autotag_max_tags',8); return $v<1?1:($v>30?30:$v); }
function bd_autotag_suggest(string $text): array {
    $words=preg_split('/\W+/u',strtolower($text));
    $freq=[];
    foreach($words as $w){ if(strlen($w)<4) continue; $freq[$w]=(int)($freq[$w]??0)+1; }
    arsort($freq);
    return array_slice(array_keys($freq),0,bd_autotag_max_tags());
}