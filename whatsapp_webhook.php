<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

/* Meta webhook verification (GET). */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = (string)($_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '');
    $token = (string)($_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '');
    $challenge = (string)($_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? '');
    if ($mode === 'subscribe' && defined('WHATSAPP_WEBHOOK_VERIFY_TOKEN') && hash_equals(WHATSAPP_WEBHOOK_VERIFY_TOKEN, $token)) {
        header('Content-Type: text/plain; charset=utf-8'); echo $challenge; exit;
    }
    http_response_code(403); echo 'Webhook verification failed'; exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed'); }
$raw = file_get_contents('php://input') ?: '';
$appSecret = defined('WHATSAPP_APP_SECRET') ? WHATSAPP_APP_SECRET : '';
$signature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';
if ($appSecret === '' || !is_string($signature) || !preg_match('/^sha256=[a-f0-9]{64}$/', $signature)) {
    http_response_code(401); exit('Webhook signature verification is not configured');
}
$expected = 'sha256=' . hash_hmac('sha256', $raw, $appSecret);
if (!hash_equals($expected, $signature)) { http_response_code(401); exit('Invalid webhook signature'); }

http_response_code(200); header('Content-Type: application/json'); echo '{"received":true}';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
ignore_user_abort(true); set_time_limit(60);
if (!defined('WHATSAPP_AI_AUTOREPLY_ENABLED') || !WHATSAPP_AI_AUTOREPLY_ENABLED) exit;
if (!defined('OPENAI_API_KEY') || !OPENAI_API_KEY || !defined('WHATSAPP_ACCESS_TOKEN') || !WHATSAPP_ACCESS_TOKEN || !defined('WHATSAPP_PHONE_NUMBER_ID') || !WHATSAPP_PHONE_NUMBER_ID || !function_exists('curl_init')) exit;

function webhook_api_post(string $url, array $payload): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_HTTPHEADER=>['Authorization: Bearer '.WHATSAPP_ACCESS_TOKEN,'Content-Type: application/json'], CURLOPT_POSTFIELDS=>json_encode($payload, JSON_UNESCAPED_UNICODE), CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>25]);
    $body = curl_exec($ch); $error = curl_error($ch); $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    return ['ok'=>!$error && $status>=200 && $status<300 && is_array($data), 'data'=>is_array($data)?$data:[], 'error'=>$error ?: ($data['error']['message'] ?? 'HTTP '.$status), 'raw'=>(string)$body];
}
function autoreply_generate(string $business, string $category, string $incoming): string {
    $prompt = "You are the helpful WhatsApp customer-support assistant for the business below. Reply directly to the customer's latest message in a friendly, concise, natural way (1-3 short sentences). Use only the business facts provided. Do not invent prices, availability, policies, delivery times, guarantees, or services. If information is missing, say so politely and ask one useful clarifying question or say a team member can confirm. Do not mention AI. Do not send promotions or initiate marketing.\nBusiness: {$business}\nBusiness category: {$category}\nCustomer message: {$incoming}";
    if (!function_exists('curl_init')) return '';
    $ch=curl_init('https://api.openai.com/v1/chat/completions');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.OPENAI_API_KEY,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['model'=>OPENAI_MODEL,'temperature'=>0.4,'max_tokens'=>180,'messages'=>[['role'=>'system','content'=>'You write accurate, respectful customer-support replies for WhatsApp.'],['role'=>'user','content'=>$prompt]]],JSON_UNESCAPED_UNICODE),CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>25]);
    $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    $data=is_string($body)?json_decode($body,true):null;
    if ($status<200 || $status>=300 || !is_array($data)) return '';
    return trim((string)($data['choices'][0]['message']['content']??''));
}

$payload = json_decode($raw, true);
if (!is_array($payload)) exit;
foreach (($payload['entry'] ?? []) as $entry) {
    foreach (($entry['changes'] ?? []) as $change) {
        if (($change['field'] ?? '') !== 'messages') continue;
        foreach (($change['value']['messages'] ?? []) as $message) {
            $messageId = (string)($message['id'] ?? '');
            $from = preg_replace('/\D+/', '', (string)($message['from'] ?? ''));
            $text = trim((string)($message['text']['body'] ?? ''));
            $type = (string)($message['type'] ?? '');
            if ($messageId === '' || $from === '' || $type !== 'text' || $text === '') continue;
            try {
                $ins=db()->prepare("INSERT IGNORE INTO whatsapp_inbound_messages(provider_message_id,sender_phone,message_text,status) VALUES(?,?,?,'received')");
                $ins->execute([$messageId,$from,mb_substr($text,0,10000)]);
                if ($ins->rowCount() === 0) continue; // Meta retries must never cause duplicate replies.
                // Stop/opt-out requests are stored persistently and never answered by AI.
                if (preg_match('/^(stop|unsubscribe|cancel|end|quit|opt\s*out)$/i', $text)) {
                    db()->prepare('INSERT IGNORE INTO whatsapp_autoreply_optouts(phone) VALUES(?)')->execute([$from]);
                    db()->prepare("UPDATE whatsapp_inbound_messages SET status='opted_out' WHERE provider_message_id=?")->execute([$messageId]);
                    continue;
                }
                $opt=db()->prepare('SELECT 1 FROM whatsapp_autoreply_optouts WHERE phone=? LIMIT 1');
                $opt->execute([$from]);
                if ($opt->fetchColumn()) {
                    db()->prepare("UPDATE whatsapp_inbound_messages SET status='opted_out' WHERE provider_message_id=?")->execute([$messageId]);
                    continue;
                }
                // Normalize in PHP to support both MySQL and MariaDB versions.
                $lead=null;
                $leadRows=db()->query("SELECT id,name,category,phone FROM businesses WHERE phone IS NOT NULL AND phone<>''")->fetchAll();
                foreach ($leadRows as $candidate) {
                    if (preg_replace('/\D+/', '', (string)$candidate['phone']) === $from) { $lead=$candidate; break; }
                }
                if (!$lead) { db()->prepare("UPDATE whatsapp_inbound_messages SET status='unmatched' WHERE provider_message_id=?")->execute([$messageId]); continue; }
                $reply=autoreply_generate((string)$lead['name'],(string)$lead['category'],$text);
                if ($reply === '') { db()->prepare("UPDATE whatsapp_inbound_messages SET status='failed',error_text='AI reply generation failed' WHERE provider_message_id=?")->execute([$messageId]); continue; }
                $send=webhook_api_post('https://graph.facebook.com/'.WHATSAPP_API_VERSION.'/'.WHATSAPP_PHONE_NUMBER_ID.'/messages', ['messaging_product'=>'whatsapp','recipient_type'=>'individual','to'=>$from,'type'=>'text','text'=>['preview_url'=>false,'body'=>mb_substr($reply,0,4000)]]);
                $outId=(string)($send['data']['messages'][0]['id']??'');
                db()->prepare("UPDATE whatsapp_inbound_messages SET status=?,reply_text=?,reply_message_id=?,error_text=? WHERE provider_message_id=?")->execute([$send['ok']&&$outId?'replied':'failed',$reply,$outId,$send['ok']?'':mb_substr($send['error'],0,1000),$messageId]);
            } catch (Throwable $e) {
                try { db()->prepare("UPDATE whatsapp_inbound_messages SET status='failed',error_text=? WHERE provider_message_id=?")->execute([mb_substr($e->getMessage(),0,1000),$messageId]); } catch(Throwable $ignored) {}
            }
        }
    }
}
