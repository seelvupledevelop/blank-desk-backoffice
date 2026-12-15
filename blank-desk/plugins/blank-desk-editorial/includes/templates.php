<?php
/** Story templates. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_templates_list(): array {
    $v=get_option('bd_story_templates',[]);
    return is_array($v)?$v:[];
}
function bd_template_save(string $name,array $blocks): void {
    $list=bd_templates_list();
    $list[$name]=$blocks;
    update_option('bd_story_templates',$list);
}
function bd_template_get(string $name): array {
    $list=bd_templates_list();
    return isset($list[$name]) && is_array($list[$name]) ? $list[$name] : [];
}