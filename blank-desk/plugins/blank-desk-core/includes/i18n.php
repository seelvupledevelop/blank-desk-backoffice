<?php
/** Translated UI labels for the 36-language set (FU-018). */
declare(strict_types=1);
defined('ABSPATH') || exit;

function bd_ui_labels(): array {
    $v=get_option('bd_ui_labels',[]);
    return is_array($v)?$v:[];
}
function bd_ui_label(string $key,string $lang='en'): string {
    $labels=bd_ui_labels();
    $lang=sanitize_key($lang);
    if(isset($labels[$key][$lang]) && (string)$labels[$key][$lang]!=='') return (string)$labels[$key][$lang];
    if(isset($labels[$key]['en']) && (string)$labels[$key]['en']!=='') return (string)$labels[$key]['en'];
    return $key;
}
function bd_ui_label_set(string $key,string $lang,string $value): void {
    $labels=bd_ui_labels();
    $labels[$key][sanitize_key($lang)]=sanitize_text_field($value);
    update_option('bd_ui_labels',$labels,false);
}