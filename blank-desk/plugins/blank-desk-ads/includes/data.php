<?php
/**
 * Blank Desk Ads: shared data helpers. Desks, languages and settings come from
 * one place so the admin, the Hermes commands and the theme read the same data.
 */
declare(strict_types=1);
defined('ABSPATH')||exit;

/** All desks from Blank Desk core: code => label. */
function bd_ad_desks(): array {
    $out=[];
    if(!function_exists('bd_editions_opt')) return $out;
    foreach((array)bd_editions_opt() as $e){
        $code=(string)($e['code']??''); if($code==='') continue;
        $label=(string)($e['segment']??$code);
        if(($e['country']??'')!=='') $label.=' · '.$e['country'];
        $out[$code]=$label;
    }
    return $out;
}

/** Language codes for one desk, or every desk when $desk is empty or "all". */
function bd_ad_languages(string $desk='all'): array {
    $codes=[]; $names=[];
    if(function_exists('bd_editions_opt')){
        foreach((array)bd_editions_opt() as $e){
            $ec=(string)($e['code']??'');
            if($desk!==''&&$desk!=='all'&&$ec!==$desk) continue;
            foreach((array)($e['languages']??[]) as $key=>$l){
                if(!is_array($l)) continue;
                $c=(string)($l['code']??$key); if($c==='') continue;
                $codes[$c]=true;
                $names[$c]=(string)($l['segment']??$c);
            }
        }
    }
    if($desk===''||$desk==='all'){
        if(function_exists('ec_known_language_codes')) foreach((array)ec_known_language_codes() as $c){ if((string)$c!=='') $codes[(string)$c]=true; }
    }
    // Keep a stable, readable order: English first, then by label.
    $out=[]; foreach(array_keys($codes) as $c){ $c=(string)$c; $out[$c]=($names[$c]??'')!==''?$names[$c].' ('.$c.')':$c; }
    if(isset($out['en'])){ $en=$out['en']; unset($out['en']); $out=['en'=>$en]+$out; }
    return $out;
}

/** True when a language code is well formed (en, fr, zh-Hans, pt-BR). */
function bd_ad_language_ok(string $code): bool {
    if($code==='') return true;
    return (bool)preg_match('/^[A-Za-z]{2,8}(?:-[A-Za-z]{2,4})?$/',$code);
}

/** True when an edition code exists in the desk roster. Empty means any desk. */
function bd_ad_desk_ok(string $code): bool {
    if($code==='') return true;
    $desks=bd_ad_desks();
    return $desks===[] ? true : isset($desks[$code]);
}

/** Defaults for option bd_ad_settings. All advertise and investor text is editable here. */
function bd_ad_settings_defaults(): array {
    $email=(string)get_option('admin_email','');
    return [
        'contact_email'=>$email,
        'investor_email'=>$email,
        'currency'=>'eur',
        'prices'=>[],
        'billing_note'=>'We send an invoice or a payment link after we confirm the space and the dates. A booking is paid before the ad goes live.',
        'tax_note'=>'Prices exclude tax. Tax is added where the operator is registered. Give your tax ID on the order and it appears on the invoice.',
        'payment_instructions'=>'Pay the Stripe link in your order email, or ask us for an invoice with bank transfer details. Your ad starts after we see the payment and approve the creative.',
        'payment_link'=>'',
        'tax_rate'=>0,
        'invoice_prefix'=>'EE',
        'legal_company_name'=>'',
        'legal_address'=>'',
        'bank_details'=>"Account name: (your company account name)\nBank: (bank name)\nIBAN: (IBAN)\nBIC: (BIC)\nPayment reference: your order code",
        'policy_text'=>'We refuse fake, fraudulent, illegal, hateful, adult, medical-claim, misleading or policy-breaking ads. We also refuse ads that break platform rules, copy another brand, or hide who paid. An operator checks every creative before it goes live. We can reject any ad and take it down at any time.',
        'advertise_intro'=>'Reach readers in one city desk or across the network. Pick a desk and a language, choose a slot, and send us your creative. A person checks each ad before it goes live.',
        'advertise_steps'=>"1. Pick a desk and a language. Each desk has its own audience.\n2. Pick a slot and a size from the size list below.\n3. Fill in the request form with your dates and link. We confirm the space and send a price.\n4. Pay with the Stripe link or the invoice. The ad does not start until payment is seen.\n5. Upload or send your creative file in the exact size. We check the file type, pixel size and file size.\n6. A human approver checks the creative and the payment. When both pass, the ad goes live for the booked dates.",
        'investors_intro'=>'Eclectic Edition is a network of city desks built on one editorial standard. Investors can talk to us about taking a stake in the network or in one desk.',
        'investors_steps'=>"1. Read the welcome letter and the Business Plan below.\n2. Send a short note with the desks that interest you and the size of the stake you have in mind.\n3. We reply with a data pack and a call time.\n4. After the call we send the term sheet and the due diligence list.\n5. Both sides sign the agreement. The stake and the payment are recorded on paper before any money moves.",
        'investor_letter'=>"Dear Investor,\n\nThank you for your interest in Eclectic Edition. We built a network of city desks on one editorial standard, and the advertising desk is live with human approval and first-party counting.\n\nWe are opening a limited ownership conversation. You can talk to us about taking a stake in the network, or in one desk that fits your market and interests.\n\nNothing here is an offer to sell securities or investment advice. Any stake is agreed in a written contract signed by both sides.",
    ];
}

/** Current settings merged over defaults. */
function bd_ad_settings(): array {
    $raw=get_option('bd_ad_settings',[]);
    $out=array_merge(bd_ad_settings_defaults(),is_array($raw)?$raw:[]);
    if(!is_array($out['prices'])) $out['prices']=[];
    return $out;
}

/** Price in cents for one slot. Zero means "ask us for a quote". */
function bd_ad_price_cents(string $slot): int {
    $s=bd_ad_settings();
    $major=(int)($s['prices'][$slot]??0);
    return max(0,$major*100);
}

/** Save settings. Only site administrators. */
function bd_ad_settings_save(int $uid,array $in): array {
    if(!user_can($uid,'manage_options')) return ['error'=>'denied'];
    $cur=bd_ad_settings();
    $s=$cur;
    $str=function(string $key,string $field,int $max=5000) use (&$s,$in): void {
        if(!array_key_exists($field,$in)) return;
        $v=trim(wp_strip_all_tags((string)$in[$field]));
        if(strlen($v)>$max) $v=substr($v,0,$max);
        $s[$key]=$v;
    };
    $str('contact_email','contact_email',190); if(!is_email((string)$s['contact_email'])) $s['contact_email']=(string)$cur['contact_email'];
    $str('investor_email','investor_email',190); if(!is_email((string)$s['investor_email'])) $s['investor_email']=(string)$cur['investor_email'];
    $str('currency','currency',8); $s['currency']=strtolower(preg_replace('/[^a-z]/i','',(string)$s['currency'])??'eur'); if(strlen((string)$s['currency'])!==3) $s['currency']=(string)$cur['currency'];
    foreach(['billing_note'=>3000,'tax_note'=>3000,'payment_instructions'=>3000,'policy_text'=>5000,'advertise_intro'=>3000,'advertise_steps'=>6000,'investors_intro'=>3000,'investors_steps'=>6000,'legal_company_name'=>190,'legal_address'=>500,'bank_details'=>3000,'investor_letter'=>8000] as $key=>$max) $str($key,$key,$max);
    if(array_key_exists('tax_rate',$in)) $s['tax_rate']=max(0,min(100,(float)$in['tax_rate']));
    $str('invoice_prefix','invoice_prefix',12); $s['invoice_prefix']=strtoupper(preg_replace('/[^A-Za-z0-9-]/','',(string)$s['invoice_prefix'])??''); if($s['invoice_prefix']==='') $s['invoice_prefix']='EE';
    if(array_key_exists('payment_link',$in)){ $u=esc_url_raw(trim((string)$in['payment_link'])); $s['payment_link']=$u!==''&&preg_match('#^https?://#i',$u)?$u:''; }
    if(array_key_exists('prices',$in)&&is_array($in['prices'])){
        $prices=[];
        foreach(array_keys(bd_ad_slot_registry()) as $slot){
            if(!array_key_exists($slot,$in['prices'])) continue;
            $v=(int)$in['prices'][$slot]; if($v>0) $prices[$slot]=$v;
        }
        $s['prices']=$prices;
    }
    if(array_key_exists('float_seconds',$in)) $s['float_seconds']=max(3,min(60,(int)$in['float_seconds']));
    update_option('bd_ad_settings',$s,false);
    if(function_exists('bd_audit')) bd_audit($uid,'ads:settings','save','ok');
    return ['ok'=>true,'settings'=>$s];
}

/** Site URL of the Advertise page owned by the theme (or a filter override). */
function bd_ad_business_url(): string {
    $url=apply_filters('bd_ad_business_url',home_url('/advertise/'));
    return is_string($url)&&$url!==''?$url:home_url('/advertise/');
}

/** Site URL of the Investors page owned by the theme (or a filter override). */
function bd_ad_investors_url(): string {
    $url=apply_filters('bd_ad_investors_url',home_url('/investors/'));
    return is_string($url)&&$url!==''?$url:home_url('/investors/');
}

/** Public list of every bookable offer, including the floating starter window. */
function bd_ad_public_slots(): array {
    $out=[];
    foreach(bd_ad_slot_registry() as $key=>$info){
        $out[$key]=['key'=>$key,'label'=>(string)$info['label'],'sizes'=>(array)$info['sizes'],'position'=>(string)$info['position'],'kind'=>'slot'];
    }
    $out['float_window']=[
        'key'=>'float_window','label'=>'Floating starter window (add-on)','sizes'=>[],'kind'=>'addon',
        'position'=>'a small card in the page corner, once per reader session, with a countdown of 3 to 60 seconds (default '.((int)(bd_ad_settings()['float_seconds']??10)).' seconds)',
    ];
    return $out;
}

/**
 * Copy-paste email templates for advertisers. Each one names what to write
 * and which values to fill. $order is optional; values come from the order
 * when present.
 */
function bd_ad_letter_templates(?array $order=null): array {
    $s=bd_ad_settings();
    $contact=(string)($s['contact_email']??get_option('admin_email'));
    $desk=is_array($order)?(string)($order['edition']??''):'';
    $lang=is_array($order)?(string)($order['language']??''):'';
    $slot=is_array($order)?(string)($order['slot']??''):'';
    $size=is_array($order)?(string)($order['size']??''):'';
    $start=is_array($order)?(string)($order['start_at']??''):'';
    $end=is_array($order)?(string)($order['end_at']??''):'';
    $token=is_array($order)?(string)($order['token']??''):'';
    $company=is_array($order)?(string)($order['company']??''):'';
    $country=is_array($order)?(string)($order['country']??''):'';
    $taxId=is_array($order)?(string)($order['tax_id']??''):'';
    $amount=is_array($order)?number_format_i18n(((int)($order['amount']??0))/100,2).' '.strtoupper((string)($order['currency']??'eur')):'(price)';
    $bank=(string)($s['bank_details']??'');
    $companyName=(string)($s['legal_company_name']??'');
    $address=(string)($s['legal_address']??'');
    $fill=function(string $v,string $fallback): string { return $v!==''?$v:$fallback; };
    $out=[];
    $out['request']=[
        'title'=>'1. Booking request email',
        'when'=>'Send this to the ad desk before we confirm the space.',
        'subject'=>'Ad booking — '.$fill($desk,'[desk]').' — '.$fill($slot,'[slot]').' — '.$fill($start,'[start date]').' to '.$fill($end,'[end date]'),
        'body'=>"Hello Eclectic Edition,\n\nI want to book an ad placement.\n\nEdition location and language: ".$fill($desk,'[desk / city]').' / '.$fill($lang,'[language]')."\nSlot: ".$fill($slot,'[slot code]')."\nSize: ".$fill($size,'[size in pixels]')."\nStart date: ".$fill($start,'[YYYY-MM-DD HH:MM]')."\nEnd date: ".$fill($end,'[YYYY-MM-DD HH:MM]')."\nDestination link: ".(is_array($order)?$fill((string)($order['link']??''),'[https://...]'):'[https://...]')."\n\nAdvertiser name: ".(is_array($order)?$fill((string)($order['advertiser']??''),'[name]'):'[name]')."\nCompany / legal name: ".$fill($company,'[company legal name]')."\nCountry: ".$fill($country,'[country]')."\nTax / VAT ID: ".$fill($taxId,'[tax ID or write none]')."\nBilling email: ".(is_array($order)?$fill((string)($order['email']??''),'[email]'):'[email]')."\n\nPlease confirm the price and the payment link.\nI agree to the ad policy on the Advertise page.\n\nThank you,\n".(is_array($order)?$fill((string)($order['advertiser']??''),'[name]'):'[name]'),
    ];
    $out['payment']=[
        'title'=>'2. Payment email (Stripe or T/T bank transfer)',
        'when'=>'Send this after you pay, or ask us to confirm the payment link. Hermes reads your order and sends back the payment check.',
        'subject'=>'Ad payment — order '.$fill($token,'[order code]').' — '.$fill($company,'[company]'),
        'body'=>"Hello Eclectic Edition,\n\nI am writing about order ".$fill($token,'[order code]')." for ".$fill($company,'[company]')." (".$fill($country,'[country]').", tax ID ".$fill($taxId,'[tax ID or none]').").\n\nAmount: ".$amount."\nI chose: [Stripe payment link / T/T bank transfer]\nStripe session or bank reference: [paste reference]\nPayment date: [YYYY-MM-DD]\n\n".($bank!==''?"Bank transfer details:\n".$bank."\n\n":'')
            ."Please verify the payment, send the invoice with tax for our accounting, and confirm when the ad is scheduled on and off.\nAttached: payment proof (optional).\n\nThank you,\n".$fill($company,'[company]'),
    ];
    $out['creative']=[
        'title'=>'3. Creative file email',
        'when'=>'Send this after you upload or attach the creative file for your order.',
        'subject'=>'Ad creative — order '.$fill($token,'[order code]').' — '.$fill($slot,'[slot]').' '.$fill($size,'[size]'),
        'body'=>"Hello Eclectic Edition,\n\nHere is the creative file for order ".$fill($token,'[order code]').".\n\nEdition: ".$fill($desk,'[desk]')."\nLanguage: ".$fill($lang,'[language]')."\nSlot: ".$fill($slot,'[slot]')." / ".$fill($size,'[size]')."\nFormat: [PNG / JPG / GIF / WebP / MP4 / WebM / WebGL gradient card]\nFile attached: [file name]\nDestination link: [https://...]\n\nPlease check the file type, pixel size and file size.\n\nThank you,\n".$fill($company,'[company]'),
    ];
    $out['verification']=[
        'title'=>'4. What Hermes sends back after payment',
        'when'=>'Hermes or the ad desk sends this to you. You do not write this letter; it is the reply you get.',
        'subject'=>'Payment verified — order '.$fill($token,'[order code]').' — ad scheduled',
        'body'=>"Hello,\n\nWe checked order ".$fill($token,'[order code]')." for ".$fill($company,'[company]').".\n\nPayment: [verified with Stripe / confirmed T/T bank transfer]\nAmount: ".$amount."\n".(isset($s['tax_rate'])?'Tax rate used for the invoice: '.(string)$s['tax_rate'].'%':'')."\nInvoice / billing record: [number]\n\nThe ad is scheduled for ".$fill($start,'[start]').' to '.$fill($end,'[end]').'.\nWe will turn it on at the start time and off at the end time. A human approver must approve the creative before it goes live.\n\nAccounting details: '.$fill($companyName,'[legal company name]').($address!==''?', '.$address:'')."\nContact: ".$contact."\n\nThank you,\nEclectic Edition",
    ];
    return $out;
}

/** Send one plain email through the suite mailer when present, else wp_mail. */
function bd_ad_send_mail(string $to,string $subject,string $text): array {
    if(!is_email($to)) return ['ok'=>false,'error'=>'bad_email'];
    if(function_exists('bd_mail_send')) return bd_mail_send($to,$subject,$text);
    $ok=wp_mail($to,$subject,$text,['Content-Type: text/plain; charset=UTF-8']);
    return is_wp_error($ok)?['ok'=>false,'error'=>$ok->get_error_message()]:['ok'=>$ok,'error'=>$ok?'':'mail_failed'];
}
