<?php
/** Accessibility (WCAG) helpers and checklist. */
declare(strict_types=1);
defined('ABSPATH')||exit;

function bd_a11y_checklist(): array {
    return [
        ['id'=>'alt-text','label'=>'Images have alt text','wcag'=>'1.1.1'],
        ['id'=>'contrast','label'=>'Text contrast >= 4.5:1','wcag'=>'1.4.3'],
        ['id'=>'keyboard','label'=>'Keyboard navigable','wcag'=>'2.1.1'],
        ['id'=>'focus','label'=>'Visible focus indicator','wcag'=>'2.4.7'],
        ['id'=>'headings','label'=>'Heading hierarchy','wcag'=>'1.3.1'],
        ['id'=>'lang','label'=>'Page language declared','wcag'=>'3.1.1'],
    ];
}
function bd_a11y_audit_page(string $html): array {
    $issues=[];
    if(!str_contains($html,'lang=')) $issues[]=['id'=>'lang','detail'=>'missing lang attribute'];
    if(preg_match_all('/<img\b(?![^>]*\balt=)/i',$html)) $issues[]=['id'=>'alt-text','detail'=>'img without alt'];
    return ['issues'=>$issues,'count'=>count($issues)];
}