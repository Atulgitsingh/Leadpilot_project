<?php
declare(strict_types=1);

/** Ensure WhatsApp tables/columns exist for both fresh and older LeadPilot databases. */
function wa_ensure_schema(): void {
    $pdo = db();
    $businessColumns = $pdo->query("SHOW COLUMNS FROM `businesses`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('whatsapp_opt_in', $businessColumns, true)) {
        $pdo->exec("ALTER TABLE `businesses` ADD COLUMN `whatsapp_opt_in` TINYINT(1) NOT NULL DEFAULT 0 AFTER `phone`");
    }

    $pdo->exec("CREATE TABLE IF NOT EXISTS `whatsapp_message_logs` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `business_id` INT UNSIGNED NULL,
        `user_id` INT UNSIGNED NULL,
        `template_name` VARCHAR(190) NOT NULL,
        `recipient` VARCHAR(40) NOT NULL,
        `status` ENUM('sent','failed') NOT NULL,
        `provider_message_id` VARCHAR(190) NULL,
        `response_text` TEXT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (`business_id`), INDEX (`user_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `whatsapp_inbound_messages` (
        `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `provider_message_id` VARCHAR(190) NOT NULL UNIQUE,
        `sender_phone` VARCHAR(40) NOT NULL,
        `message_text` TEXT NOT NULL,
        `status` VARCHAR(30) NOT NULL DEFAULT 'received',
        `reply_text` TEXT NULL,
        `reply_message_id` VARCHAR(190) NULL,
        `error_text` TEXT NULL,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX (`sender_phone`), INDEX (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `whatsapp_autoreply_optouts` (
        `phone` VARCHAR(40) NOT NULL PRIMARY KEY,
        `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Repair partially-created inbound tables from earlier versions as well.
    $inboundColumns = $pdo->query("SHOW COLUMNS FROM `whatsapp_inbound_messages`")->fetchAll(PDO::FETCH_COLUMN);
    $inboundMigrations = [
        'provider_message_id' => "VARCHAR(190) NULL",
        'sender_phone' => "VARCHAR(40) NOT NULL DEFAULT ''",
        'message_text' => "TEXT NULL",
        'status' => "VARCHAR(30) NOT NULL DEFAULT 'received'",
        'reply_text' => "TEXT NULL",
        'reply_message_id' => "VARCHAR(190) NULL",
        'error_text' => "TEXT NULL",
        'created_at' => "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP",
    ];
    foreach ($inboundMigrations as $column => $definition) {
        if (!in_array($column, $inboundColumns, true)) {
            $pdo->exec("ALTER TABLE `whatsapp_inbound_messages` ADD COLUMN `$column` $definition");
        }
    }
}

function wa_http_post(string $url, array $payload, string $token): array {
    if (!function_exists('curl_init')) return ['ok'=>false, 'error'=>'PHP cURL extension is not enabled.', 'data'=>[], 'raw'=>''];
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) return ['ok'=>false, 'error'=>'Could not encode the API request.', 'data'=>[], 'raw'=>''];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true,
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS=>$json, CURLOPT_CONNECTTIMEOUT=>10, CURLOPT_TIMEOUT=>35,
    ]);
    $body = curl_exec($ch);
    $curlError = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    $ok = !$curlError && $status >= 200 && $status < 300 && is_array($data);
    $error = $curlError ?: (string)($data['error']['message'] ?? ('HTTP '.$status));
    return ['ok'=>$ok, 'error'=>$error, 'data'=>is_array($data)?$data:[], 'raw'=>(string)$body];
}

function wa_generate_ai_message(array $lead, string $goal, string $service, string $tone): array {
    if (!defined('OPENAI_API_KEY') || OPENAI_API_KEY === '') return ['ok'=>false, 'error'=>'OpenAI API key is not configured.'];
    $prompt = "Write one WhatsApp outreach message for this opted-in business lead. Keep it concise (2-4 sentences), natural and respectful. Do not claim facts not supplied. Do not add a subject, markdown, or quotation marks.\nBusiness: ".($lead['name'] ?? 'Business')."\nCategory: ".($lead['category'] ?? '')."\nOffer: {$service}\nCampaign goal: {$goal}\nTone: {$tone}";
    $result = wa_http_post('https://api.openai.com/v1/chat/completions', [
        'model'=>defined('OPENAI_MODEL') ? OPENAI_MODEL : 'gpt-4o-mini',
        'temperature'=>0.65, 'max_tokens'=>180,
        'messages'=>[
            ['role'=>'system','content'=>'You write concise, personalized, compliant business outreach messages.'],
            ['role'=>'user','content'=>$prompt],
        ],
    ], OPENAI_API_KEY);
    $message = trim((string)($result['data']['choices'][0]['message']['content'] ?? ''));
    if (!$result['ok'] || $message === '') return ['ok'=>false, 'error'=>$result['error'] ?: 'AI returned an empty message.'];
    return ['ok'=>true, 'message'=>mb_substr($message, 0, 950)];
}

function wa_send_ai_template(array $lead, int $userId, string $message, string $template, string $language): bool {
    if (!defined('WHATSAPP_ACCESS_TOKEN') || WHATSAPP_ACCESS_TOKEN === '' || !defined('WHATSAPP_PHONE_NUMBER_ID') || WHATSAPP_PHONE_NUMBER_ID === '') return false;
    $digits = preg_replace('/\D+/', '', (string)($lead['phone'] ?? ''));
    if (strlen($digits) < 8 || strlen($digits) > 15) return false;
    $payload = [
        'messaging_product'=>'whatsapp', 'recipient_type'=>'individual', 'to'=>$digits,
        'type'=>'template', 'template'=>[
            'name'=>$template, 'language'=>['code'=>$language],
            'components'=>[[ 'type'=>'body', 'parameters'=>[[ 'type'=>'text', 'text'=>$message ]] ]],
        ],
    ];
    $url = 'https://graph.facebook.com/'.(defined('WHATSAPP_API_VERSION')?WHATSAPP_API_VERSION:'v22.0').'/'.rawurlencode(WHATSAPP_PHONE_NUMBER_ID).'/messages';
    $result = wa_http_post($url, $payload, WHATSAPP_ACCESS_TOKEN);
    $providerId = (string)($result['data']['messages'][0]['id'] ?? '');
    $ok = $result['ok'] && $providerId !== '';
    try {
        $log = db()->prepare('INSERT INTO whatsapp_message_logs (business_id,user_id,template_name,recipient,status,provider_message_id,response_text) VALUES (?,?,?,?,?,?,?)');
        $log->execute([(int)$lead['id'], $userId, $template, $digits, $ok?'sent':'failed', $providerId ?: null, mb_substr($result['raw'] ?: $result['error'], 0, 60000)]);
    } catch (Throwable $e) {
        error_log('WhatsApp campaign log error: '.$e->getMessage());
    }
    return $ok;
}
