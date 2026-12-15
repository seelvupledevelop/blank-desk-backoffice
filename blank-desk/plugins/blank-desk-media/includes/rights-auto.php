<?php
/** Media rights auto-check from EXIF and file name. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_media_rights_check(string $filename,array $exif=[]): array {
    $warnings=[];
    $lower=strtolower($filename);
    if(str_contains($lower,'getty')||str_contains($lower,'shutterstock')||str_contains($lower,'ap_')) $warnings[]='possible_agency_asset';
    if(str_contains($lower,'screenshot')||str_contains($lower,'screen shot')) $warnings[]='screenshot_may_need_permission';
    if(isset($exif['Copyright']) && trim((string)$exif['Copyright'])!=='') $warnings[]='copyright_embedded: '.trim((string)$exif['Copyright']);
    if(isset($exif['Artist']) && trim((string)$exif['Artist'])!=='') $warnings[]='artist: '.trim((string)$exif['Artist']);
    $rights=in_array('possible_agency_asset',$warnings,true)?'restricted':'unknown';
    return ['warnings'=>$warnings,'rights'=>$rights,'ok'=>empty($warnings)];
}