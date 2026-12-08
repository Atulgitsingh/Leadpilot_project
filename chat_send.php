<?php
require_once __DIR__.'/includes/functions.php';
header('Content-Type: application/json; charset=utf-8');
$u=require_login();
function chat_reply(int $status, array $data): never { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE); exit; }
if ($_SERVER['REQUEST_METHOD']!=='POST') chat_reply(405,['ok'=>false,'message'=>'Method not allowed.']);
csrf_check();
$id=(int)($_POST['business_id']??0);
$message=trim((string)($_POST['message']??''));
if (!$id || $message==='' || mb_strlen($message)>4096) chat_reply(422,['ok'=>false,'message'=>'Choose a contact and enter a message up to 4,096 characters.']);
if (!defined('WHATSAPP_ACCESS_TOKEN') || !WHATSAPP_ACCESS_TOKEN || !WHATSAPP_PHONE_NUMBER_ID) chat_reply(503,['ok'=>false,'message'=>'WhatsApp is not connected yet. Add the Meta Cloud API access token and Phone Number ID in config/config.php.']);
if (!function_exists('curl_init')) chat_reply(503,['ok'=>false,'message'=>'PHP cURL is not enabled. Enable the cURL extension and restart Apache.']);
$st=db()->prepare("SELECT id,name,phone FROM businesses WHERE id=? AND whatsapp_opt_in=1 AND phone IS NOT NULL AND phone<>'' LIMIT 1");
$st->execute([$id]); $target=$st->fetch();
if (!$target) chat_reply(404,['ok'=>false,'message'=>'This contact is unavailable or has not opted in to WhatsApp messages.']);
$to=preg_replace('/\D+/', '', (string)$target['phone']);
if (strlen($to)<8 || strlen($to)>15) chat_reply(422,['ok'=>false,'message'=>'The contact phone number must include a valid international country code.']);
$payload=['messaging_product'=>'whatsapp','to'=>$to,'type'=>'text','text'=>['preview_url'=>false,'body'=>$message]];
$url='https://graph.facebook.com/'.WHATSAPP_API_VERSION.'/'.WHATSAPP_PHONE_NUMBER_ID.'/messages';
$ch=curl_init($url);
curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.WHATSAPP_ACCESS_TOKEN,'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE),CURLOPT_TIMEOUT=>30]);
$body=curl_exec($ch); $curlError=curl_error($ch); $httpCode=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
$decoded=is_string($body)?json_decode($body,true):null;
$ok=$httpCode>=200 && $httpCode<300 && !empty($decoded['messages'][0]['id']);
$providerId=$ok?$decoded['messages'][0]['id']:null;
$response=$curlError ?: (string)($body?:'No response from WhatsApp API');
$log=db()->prepare("INSERT INTO whatsapp_message_logs(business_id,user_id,template_name,recipient,status,provider_message_id,response_text) VALUES(?,?, 'AI chat text', ?,?,?,?)");
$log->execute([$target['id'],$u['id'],$to,$ok?'sent':'failed',$providerId,mb_substr($response,0,60000)]);
if (!$ok) {
  $detail=$decoded['error']['message']??'Meta rejected the message. Check API settings and the 24-hour messaging window.';
  chat_reply(502,['ok'=>false,'message'=>'WhatsApp could not send this message: '.$detail]);
}
log_activity('whatsapp_chat_message','Sent message to '.$target['name']);
chat_reply(200,['ok'=>true,'message'=>'Message sent to '.$target['name'].'.','recipient'=>$target['name']]);
