<?php
/**
 * WP-CLI: status, check, reset-model and purge.
 * Example: wp bd-spam status --allow-root
 */
declare(strict_types=1);
defined('ABSPATH')||exit;
if(!defined('WP_CLI')||!WP_CLI) return;

if(!class_exists('BD_Spam_CLI_Command')){
    class BD_Spam_CLI_Command {
        /** Show protection status, counters, model size and quarantine counts. */
        public function status($args=[] ,$assoc_args=[]): void {
            $payload=bd_spam_rest_payload();
            $s=$payload['settings']; $stats=$payload['stats']; $model=$payload['model']; $log=$payload['log'];
            WP_CLI::line('Enabled: '.($s['enabled']?'yes':'no').' | Mode: '.$s['mode']);
            WP_CLI::line('Comments: '.($s['protect_comments']?'on':'off').' | Forms: '.($s['protect_forms']?'on':'off'));
            WP_CLI::line('Thresholds: spam '.$s['spam_threshold'].' | review '.$s['hold_threshold']);
            WP_CLI::line('Checked: '.$stats['checked'].' | Spam: '.$stats['spam'].' | Held: '.$stats['hold'].' | Ham: '.$stats['ham'].' | Blocked: '.$stats['blocked']);
            WP_CLI::line('Learned: spam '.$stats['learned_spam'].' | safe '.$stats['learned_ham']);
            WP_CLI::line('Model: '.$model['doc_spam'].' spam docs, '.$model['doc_ham'].' safe docs, '.$model['vocabulary'].' tokens');
            WP_CLI::line('Quarantine: '.$log['new'].' ready, '.$log['spam'].' spam, '.$log['ham'].' not spam, '.$log['all'].' total');
        }

        /**
         * Classify one sample without saving or training.
         *
         * ## OPTIONS
         * [<text>] : Message text. Or use --text.
         * [--text=<text>] : Message text.
         * [--subject=<subject>] : Subject line.
         * [--author=<name>] : Sender name.
         * [--email=<email>] : Sender email.
         * [--url=<url>] : Sender website.
         */
        public function check($args=[],$assoc_args=[]): void {
            $text=(string)($args[0]??($assoc_args['text']??''));
            $res=bd_spam_preview([
                'source'=>'preview','context'=>'form','skip_ua'=>true,
                'content'=>$text,
                'subject'=>(string)($assoc_args['subject']??''),
                'author'=>(string)($assoc_args['author']??''),
                'email'=>(string)($assoc_args['email']??''),
                'url'=>(string)($assoc_args['url']??''),
            ]);
            WP_CLI::line((string)wp_json_encode($res,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        }

        /**
         * Reload the built-in corpus and discard all learned examples.
         *
         * @subcommand reset-model
         */
        public function reset_model($args=[],$assoc_args=[]): void {
            if(bd_spam_model_reset()) WP_CLI::success('Model reset to the built-in corpus.');
            else WP_CLI::error('Model reset failed.');
        }

        /** Delete quarantine rows older than the retention setting. */
        public function purge($args=[],$assoc_args=[]): void {
            $n=bd_spam_purge_old();
            WP_CLI::success('Purged '.$n.' old log row(s).');
        }
    }
    WP_CLI::add_command('bd-spam','BD_Spam_CLI_Command');
}
