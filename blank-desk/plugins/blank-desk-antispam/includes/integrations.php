<?php
/**
 * Hooks into WordPress comments and the major form plugins.
 * Every integration is optional: the plugin loads and works when none of them are active.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** Hidden field and timestamp HTML for one form. */
function bd_spam_form_fields(): string {
    static $instance=0;
    $instance++;
    $tsId='bdsp_ts_'.$instance;
    $hpId='bdsp_hp_'.$instance;
    $html='<div class="bdsp-fields" style="position:absolute;left:-9999px;top:auto;width:1px;height:1px;overflow:hidden;" aria-hidden="true">';
    $html.='<label for="'.esc_attr($hpId).'">Leave this field empty</label>';
    $html.='<textarea id="'.esc_attr($hpId).'" name="bdsp_hp_field" tabindex="-1" autocomplete="off" cols="1" rows="1"></textarea>';
    $html.='<input type="hidden" id="'.esc_attr($tsId).'" name="bdsp_ts" value="">';
    $html.='</div>';
    $html.='<script>(function(){var e=document.getElementById('.wp_json_encode($tsId).');if(e){e.value=String(Date.now());}})();</script>';
    return $html;
}

function bd_spam_echo_fields(): void {
    echo bd_spam_form_fields(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup is built and escaped in bd_spam_form_fields().
}

function bd_spam_inject_form_fields($html) {
    if(!is_string($html)||$html===''||stripos($html,'</form>')===false) return $html;
    $out=preg_replace_callback('~</form>~i',static fn(): string=>bd_spam_form_fields().'</form>',$html);
    return is_string($out)?$out:$html;
}

/** Honeypot and timing values from the current POST. Read-only, no nonce needed. */
function bd_spam_request_signals(): array {
    $post=is_array($_POST)?$_POST:[];
    $honeypot='';
    foreach(['bdsp_hp_field','bdsp_hp'] as $key){
        if(isset($post[$key])){
            $value=wp_unslash($post[$key]);
            if(is_scalar($value)&&trim((string)$value)!==''){ $honeypot=(string)$value; break; }
        }
    }
    $ts=0;
    if(isset($post['bdsp_ts'])&&is_scalar($post['bdsp_ts'])) $ts=(int)$post['bdsp_ts'];
    return ['honeypot'=>$honeypot,'timestamp'=>$ts];
}

/** Flatten form plugin field arrays into one payload for the engine. */
function bd_spam_extract_fields(array $fields): array {
    $flat=[];
    foreach($fields as $key=>$f){
        if(is_array($f)&&array_key_exists('value',$f)){
            $val=$f['value'];
            $name=(string)($f['name']??$f['title']??$f['label']??$key);
            $type=(string)($f['type']??'');
        } elseif(is_scalar($f)){
            $val=$f; $name=(string)$key; $type='';
        } else continue;
        if(is_array($val)){
            $bits=[]; array_walk_recursive($val,static function($x) use (&$bits): void { if(is_scalar($x)&&trim((string)$x)!=='') $bits[]=(string)$x; });
            $val=implode(' ',$bits);
        }
        if(!is_scalar($val)) continue;
        $val=trim((string)$val);
        if($val==='') continue;
        $flat[(string)$key]=['value'=>$val,'name'=>$name,'type'=>$type];
    }
    $email=''; $author=''; $subject=''; $parts=[];
    foreach($flat as $key=>$f){
        $val=$f['value'];
        $nameLower=strtolower($f['name'].' '.$key);
        $type=strtolower($f['type']);
        $isEmailField=($type==='email')||str_contains($nameLower,'e-mail')||str_contains($nameLower,'email')||is_email($val);
        if($isEmailField){
            if($email==='') $email=$val;
            continue;
        }
        if($subject===''&&str_contains($nameLower,'subject')){
            $subject=$val; $parts[]=$val; continue;
        }
        if($author===''&&(str_contains($nameLower,'name')||$type==='name')&&(function_exists('mb_strlen')?mb_strlen($val,'UTF-8'):strlen($val))<=120){
            $author=$val; $parts[]=$val; continue;
        }
        $parts[]=$val;
    }
    return ['content'=>trim(implode("\n",$parts)),'author'=>$author,'email'=>$email,'subject'=>$subject,'values'=>$flat];
}

/** Public helper for custom forms. */
function bd_spam_check_form(array $payload): array {
    $payload['context']=$payload['context']??'form';
    $payload['source']=$payload['source']??'generic';
    $payload['source_ref']=0;
    return bd_spam_check($payload);
}

function bd_spam_block_message(): string {
    return (string)apply_filters('bd_spam_block_message','Your message could not be sent. Please try again later.');
}

// ---------------------------------------------------------------------------
// Comments
// ---------------------------------------------------------------------------

/** Check a comment before WordPress stores it. */
function bd_spam_filter_comment($commentdata) {
    if(!is_array($commentdata)) return $commentdata;
    $settings=bd_spam_settings();
    if(empty($settings['enabled'])||empty($settings['protect_comments'])) return $commentdata;
    if(function_exists('current_user_can')&&current_user_can('moderate_comments')&&apply_filters('bd_spam_skip_privileged',true,$commentdata)) return $commentdata;
    $postId=(int)($commentdata['comment_post_ID']??0);
    $signals=bd_spam_request_signals();
    $res=bd_spam_check([
        'source'=>'comment','context'=>'comment','source_ref'=>0,
        'content'=>(string)($commentdata['comment_content']??''),
        'author'=>(string)($commentdata['comment_author']??''),
        'email'=>(string)($commentdata['comment_author_email']??''),
        'url'=>(string)($commentdata['comment_author_url']??''),
        'subject'=>$postId>0?(string)get_the_title($postId):'',
        'form_id'=>(string)$postId,
        'ip'=>(string)($commentdata['comment_author_IP']??''),
        'user_agent'=>(string)($commentdata['comment_agent']??''),
        'honeypot'=>$signals['honeypot'],'timestamp'=>$signals['timestamp'],
    ]);
    $commentdata['bd_spam_verdict']=(string)$res['verdict'];
    $commentdata['bd_spam_score']=(float)$res['score'];
    $commentdata['bd_spam_log_id']=(int)$res['log_id'];
    $commentdata['bd_spam_enforced']=!empty($res['enforced']);
    return $commentdata;
}

/** Apply the effective verdict to the comment approval status. */
function bd_spam_comment_approved($approved,$commentdata) {
    if(is_wp_error($approved)) return $approved;
    if(!is_array($commentdata)||empty($commentdata['bd_spam_enforced'])) return $approved;
    if($approved==='trash'||$approved==='spam') return $approved;
    $verdict=(string)($commentdata['bd_spam_verdict']??'');
    if($verdict==='spam') return 'spam';
    if($verdict==='hold') return '0';
    return $approved;
}

function bd_spam_comment_posted($commentId,$approved,$commentdata): void {
    bd_spam_link_comment((int)$commentId,(int)$approved,is_array($commentdata)?$commentdata:[]);
}

/** Learn from moderation changes in WP Admin, the comments screen or our review screen. */
function bd_spam_comment_transition($newStatus,$oldStatus,$comment): void {
    if($newStatus===$oldStatus) return;
    $commentId=is_object($comment)?(int)($comment->comment_ID??0):(int)$comment;
    if($commentId<1) return;
    $label='';
    if($newStatus==='spam'&&$oldStatus!=='spam') $label='spam';
    elseif($newStatus==='approved'&&in_array($oldStatus,['spam','unapproved','hold'],true)) $label='ham';
    if($label==='') return;
    global $wpdb;
    $table=bd_spam_table_log();
    $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE source=%s AND source_ref=%d ORDER BY id DESC LIMIT 1",'comment',$commentId),ARRAY_A);
    if(is_array($row)) bd_spam_feedback((int)$row['id'],$label);
    else bd_spam_train_comment($comment,$label);
}

// ---------------------------------------------------------------------------
// Contact Form 7
// ---------------------------------------------------------------------------

function bd_spam_cf7_form_fields($html) {
    if(!is_string($html)) return $html;
    return $html.bd_spam_form_fields();
}

function bd_spam_cf7_spam($spam,$submission=null) {
    if($spam) return $spam;
    $settings=bd_spam_settings();
    if(empty($settings['enabled'])||empty($settings['protect_forms'])) return $spam;
    if(!is_object($submission)||!method_exists($submission,'get_posted_data')) return $spam;
    $posted=$submission->get_posted_data();
    if(!is_array($posted)) $posted=[];
    $fields=[];
    foreach($posted as $key=>$value){
        $key=(string)$key;
        if(str_starts_with($key,'_')||str_starts_with($key,'bdsp_')||str_starts_with($key,'ak_')) continue;
        $fields[$key]=['value'=>$value,'name'=>$key,'type'=>''];
    }
    $extracted=bd_spam_extract_fields($fields);
    $formId='';
    if(method_exists($submission,'get_contact_form')){
        $form=$submission->get_contact_form();
        if(is_object($form)&&method_exists($form,'id')) $formId=(string)$form->id();
    }
    $ip='';
    if(method_exists($submission,'get_meta')){
        $metaIp=$submission->get_meta('remote_ip');
        if(is_scalar($metaIp)) $ip=(string)$metaIp;
    }
    $signals=bd_spam_request_signals();
    $res=bd_spam_check([
        'source'=>'contact-form-7','context'=>'form','content'=>$extracted['content'],'author'=>$extracted['author'],
        'email'=>$extracted['email'],'subject'=>$extracted['subject'],'fields'=>$fields,'form_id'=>$formId,
        'ip'=>$ip,'honeypot'=>$signals['honeypot'],'timestamp'=>$signals['timestamp'],
    ]);
    if($res['apply']==='block'){
        if(method_exists($submission,'add_spam_log')){
            $submission->add_spam_log(['agent'=>'blank-desk-antispam','reason'=>$res['verdict']==='spam'?'Flagged as spam by Blank Desk Anti-Spam':'Held for review by Blank Desk Anti-Spam']);
        }
        return true;
    }
    return $spam;
}

// ---------------------------------------------------------------------------
// WPForms
// ---------------------------------------------------------------------------

function bd_spam_wpforms_process($fields,$entry,$form_data): void {
    if(!is_array($fields)||!is_array($form_data)) return;
    $settings=bd_spam_settings();
    if(empty($settings['enabled'])||empty($settings['protect_forms'])) return;
    $extracted=bd_spam_extract_fields($fields);
    $formId=(string)($form_data['id']??'');
    $ip=function_exists('wpforms_get_ip')?(string)wpforms_get_ip():(string)($_SERVER['REMOTE_ADDR']??'');
    $signals=bd_spam_request_signals();
    $res=bd_spam_check([
        'source'=>'wpforms','context'=>'form','content'=>$extracted['content'],'author'=>$extracted['author'],
        'email'=>$extracted['email'],'subject'=>$extracted['subject'],'fields'=>$fields,'form_id'=>$formId,
        'ip'=>$ip,'honeypot'=>$signals['honeypot'],'timestamp'=>$signals['timestamp'],
    ]);
    if($res['apply']!=='block') return;
    $message=bd_spam_block_message();
    $setError=false;
    if(function_exists('wpforms')){
        $wpforms=wpforms();
        $process=null;
        if(is_object($wpforms)){
            if(isset($wpforms->process)) $process=$wpforms->process;
            elseif(method_exists($wpforms,'get')) $process=$wpforms->get('process');
        }
        if(is_object($process)&&isset($process->errors)&&is_array($process->errors)){
            $process->errors[$formId]['header']=$message;
            $setError=true;
        }
    }
    if(!$setError&&isset($GLOBALS['wpforms']->process)&&is_array($GLOBALS['wpforms']->process->errors)){
        $GLOBALS['wpforms']->process->errors[$formId]['header']=$message;
    }
    add_filter('wpforms_disable_all_emails','__return_true');
}

// ---------------------------------------------------------------------------
// Elementor Pro Forms
// ---------------------------------------------------------------------------

function bd_spam_elementor_validation($record,$ajax_handler): void {
    if(!is_object($record)||!method_exists($record,'get')) return;
    $settings=bd_spam_settings();
    if(empty($settings['enabled'])||empty($settings['protect_forms'])) return;
    $raw=$record->get('fields');
    if(!is_array($raw)) return;
    $fields=[];
    foreach($raw as $id=>$field){
        if(!is_array($field)) continue;
        $fields[(string)$id]=[
            'value'=>$field['value']??'',
            'name'=>(string)($field['title']??$field['name']??$id),
            'type'=>(string)($field['type']??''),
        ];
    }
    $extracted=bd_spam_extract_fields($fields);
    $formId='';
    if(method_exists($record,'get_form_settings')){
        $formSettings=$record->get_form_settings();
        if(is_array($formSettings)) $formId=(string)($formSettings['id']??$formSettings['form_name']??'');
    }
    $signals=bd_spam_request_signals();
    $res=bd_spam_check([
        'source'=>'elementor','context'=>'form','content'=>$extracted['content'],'author'=>$extracted['author'],
        'email'=>$extracted['email'],'subject'=>$extracted['subject'],'fields'=>$fields,'form_id'=>$formId,
        'ip'=>(string)($_SERVER['REMOTE_ADDR']??''),'honeypot'=>$signals['honeypot'],'timestamp'=>$signals['timestamp'],
    ]);
    if($res['apply']!=='block'||!is_object($ajax_handler)) return;
    $message=bd_spam_block_message();
    if(method_exists($ajax_handler,'add_error_message')) $ajax_handler->add_error_message($message);
    if(method_exists($ajax_handler,'add_error')){
        $fieldId='general';
        foreach($fields as $id=>$f){ if((string)$id!==''){ $fieldId=(string)$id; break; } }
        $ajax_handler->add_error($fieldId,$message);
    }
}

// ---------------------------------------------------------------------------
// Jetpack Contact Form
// ---------------------------------------------------------------------------

function bd_spam_jetpack_is_spam($isSpam,$form=[]): bool {
    if($isSpam) return (bool)$isSpam;
    $settings=bd_spam_settings();
    if(empty($settings['enabled'])||empty($settings['protect_forms'])) return (bool)$isSpam;
    if(!is_array($form)) return (bool)$isSpam;
    $content=(string)($form['comment_content']??'');
    if($content===''){
        $bits=[];
        foreach($form as $k=>$v){
            if(in_array((string)$k,['comment_author_email','comment_author_url','user_ip','user_agent','contact_form_subject'],true)) continue;
            if(is_scalar($v)&&trim((string)$v)!=='') $bits[]=(string)$v;
        }
        $content=implode("\n",$bits);
    }
    $signals=bd_spam_request_signals();
    $res=bd_spam_check([
        'source'=>'jetpack','context'=>'form','content'=>$content,
        'author'=>(string)($form['comment_author']??''),'email'=>(string)($form['comment_author_email']??''),
        'url'=>(string)($form['comment_author_url']??''),'subject'=>(string)($form['contact_form_subject']??''),
        'form_id'=>'','ip'=>(string)($form['user_ip']??($_SERVER['REMOTE_ADDR']??'')),
        'honeypot'=>$signals['honeypot'],'timestamp'=>$signals['timestamp'],
    ]);
    return $res['apply']==='block'?true:(bool)$isSpam;
}

// ---------------------------------------------------------------------------
// Registration
// ---------------------------------------------------------------------------

function bd_spam_register_integrations(): void {
    static $registered=false;
    if($registered) return;
    $registered=true;

    // Comment form fields and comment checks.
    add_action('comment_form_after_fields','bd_spam_echo_fields');
    add_action('comment_form_logged_in_after','bd_spam_echo_fields');
    add_filter('preprocess_comment','bd_spam_filter_comment',20);
    add_filter('pre_comment_approved','bd_spam_comment_approved',20,2);
    add_action('comment_post','bd_spam_comment_posted',20,3);
    add_action('transition_comment_status','bd_spam_comment_transition',20,3);

    // Contact Form 7.
    add_filter('wpcf7_form_elements','bd_spam_cf7_form_fields',20);
    add_filter('wpcf7_spam','bd_spam_cf7_spam',20,2);

    // WPForms.
    add_action('wpforms_process','bd_spam_wpforms_process',20,3);

    // Elementor Pro Forms.
    add_action('elementor_pro/forms/validation','bd_spam_elementor_validation',20,2);

    // Jetpack Contact Form.
    add_filter('jetpack_contact_form_html','bd_spam_inject_form_fields',20);
    add_filter('jetpack_contact_form_is_spam','bd_spam_jetpack_is_spam',20,2);

    // Generic shortcode for custom themes and forms.
    if(function_exists('add_shortcode')) add_shortcode('bd_spam_fields',static fn(): string=>bd_spam_form_fields());
}

/** List detected form plugins for the admin dashboard. */
function bd_spam_integrations(): array {
    return [
        'comments'=>['label'=>'WordPress comments','active'=>true,'detail'=>'preprocess_comment, pre_comment_approved'],
        'contact-form-7'=>['label'=>'Contact Form 7','active'=>defined('WPCF7_VERSION')||class_exists('WPCF7'),'detail'=>'wpcf7_spam'],
        'wpforms'=>['label'=>'WPForms','active'=>function_exists('wpforms')||defined('WPFORMS_VERSION'),'detail'=>'wpforms_process'],
        'elementor'=>['label'=>'Elementor Pro Forms','active'=>defined('ELEMENTOR_PRO_VERSION'),'detail'=>'elementor_pro/forms/validation'],
        'jetpack'=>['label'=>'Jetpack Contact Form','active'=>defined('JETPACK__VERSION')||class_exists('Automattic\\Jetpack\\Forms\\ContactForm\\Contact_Form'),'detail'=>'jetpack_contact_form_is_spam'],
    ];
}
