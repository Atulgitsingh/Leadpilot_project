<?php
require_once __DIR__.'/includes/functions.php';
$u=require_login();

if ($_SERVER['REQUEST_METHOD']==='POST') {
    csrf_check();
    $action=post_string('action');
    if ($action==='save_draft') {
        $title=post_string('title',190);
        $audience=post_string('audience',190);
        $message=trim((string)($_POST['message']??''));
        if ($title && $audience && $message) {
            $st=db()->prepare('INSERT INTO whatsapp_drafts(title,audience,message,created_by) VALUES(?,?,?,?)');
            $st->execute([$title,$audience,$message,$u['id']]);
            flash('WhatsApp draft saved. Drafts are not sent automatically.');
        } else flash('Please complete all draft fields.','error');
        redirect('whatsapp.php#drafts');
    }
    if ($action==='send_campaign') {
        $templateNoWebsite=post_string('template_no_website',190);
        $templateHasWebsite=post_string('template_has_website',190);
        $language=post_string('language',20) ?: 'en_US';
        $ids=array_values(array_unique(array_filter(array_map('intval',$_POST['business_ids']??[]))));
        if (!$templateNoWebsite || !$templateHasWebsite || !$ids) {
            flash('Enter both approved template names and select at least one opted-in business.','error');
            redirect('whatsapp.php#campaign');
        }
        if (strcasecmp($templateNoWebsite,$templateHasWebsite)===0) {
            flash('Use different approved templates for businesses with and without a website.','error');
            redirect('whatsapp.php#campaign');
        }
        if (!defined('WHATSAPP_ACCESS_TOKEN') || !WHATSAPP_ACCESS_TOKEN || !WHATSAPP_PHONE_NUMBER_ID) {
            flash('WhatsApp API is not configured. Add your Meta Cloud API access token and Phone Number ID in config/config.php. No messages were sent.','error');
            redirect('whatsapp.php#campaign');
        }
        if (!function_exists('curl_init')) {
            flash('PHP cURL is not enabled in XAMPP. Enable the curl extension in php.ini and restart Apache.','error');
            redirect('whatsapp.php#campaign');
        }
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $st=db()->prepare("SELECT id,name,phone,website FROM businesses WHERE whatsapp_opt_in=1 AND phone IS NOT NULL AND phone<>'' AND id IN ($marks)");
        $st->execute($ids);
        $targets=$st->fetchAll();
        $sentCount=0; $failedCount=0;
        foreach ($targets as $target) {
            $to=preg_replace('/\D+/', '', (string)$target['phone']);
            $hasWebsite=trim((string)($target['website']??''))!=='';
            $template=$hasWebsite?$templateHasWebsite:$templateNoWebsite;
            $payload=[
                'messaging_product'=>'whatsapp',
                'to'=>$to,
                'type'=>'template',
                'template'=>[
                    'name'=>$template,
                    'language'=>['code'=>$language]
                ]
            ];
            $url='https://graph.facebook.com/'.WHATSAPP_API_VERSION.'/'.WHATSAPP_PHONE_NUMBER_ID.'/messages';
            $ch=curl_init($url);
            curl_setopt_array($ch,[
                CURLOPT_POST=>true,
                CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_HTTPHEADER=>[
                    'Authorization: Bearer '.WHATSAPP_ACCESS_TOKEN,
                    'Content-Type: application/json'
                ],
                CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE),
                CURLOPT_TIMEOUT=>30
            ]);
            $body=curl_exec($ch);
            $curlError=curl_error($ch);
            $httpCode=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
            curl_close($ch);
            $decoded=is_string($body)?json_decode($body,true):null;
            $ok=$httpCode>=200 && $httpCode<300 && !empty($decoded['messages'][0]['id']);
            $providerId=$ok?$decoded['messages'][0]['id']:null;
            $response=$curlError ?: (string)($body?:'No response from WhatsApp API');
            $log=db()->prepare('INSERT INTO whatsapp_message_logs(business_id,user_id,template_name,recipient,status,provider_message_id,response_text) VALUES(?,?,?,?,?,?,?)');
            $log->execute([$target['id'],$u['id'],$template,$to,$ok?'sent':'failed',$providerId,mb_substr($response,0,60000)]);
            if ($ok) $sentCount++; else $failedCount++;
            usleep(250000);
        }
        log_activity('whatsapp_campaign', "Website-based templates: {$sentCount} sent, {$failedCount} failed");
        flash("Campaign finished: {$sentCount} sent, {$failedCount} failed. Check send history for details.",$failedCount?'error':'success');
        redirect('whatsapp.php#history');
    }
}

$leads=db()->query("SELECT id,name,phone,location,website FROM businesses WHERE whatsapp_opt_in=1 AND phone IS NOT NULL AND phone<>'' ORDER BY name")->fetchAll();
$drafts=db()->prepare('SELECT * FROM whatsapp_drafts WHERE created_by=? ORDER BY id DESC');
$drafts->execute([$u['id']]); $draftRows=$drafts->fetchAll();
$logs=db()->prepare('SELECT l.*,b.name AS business_name FROM whatsapp_message_logs l LEFT JOIN businesses b ON b.id=l.business_id WHERE l.user_id=? ORDER BY l.id DESC LIMIT 50');
$logs->execute([$u['id']]); $history=$logs->fetchAll();
$apiReady=defined('WHATSAPP_ACCESS_TOKEN') && WHATSAPP_ACCESS_TOKEN && WHATSAPP_PHONE_NUMBER_ID;
page_header('WhatsApp campaigns','whatsapp');
?>
<div class="page-heading"><div><div class="eyebrow">CUSTOMER OUTREACH</div><h1>WhatsApp campaigns</h1><p>Send approved WhatsApp templates to business contacts who have opted in.</p></div></div>
<div class="notice">Automatic sending uses the official Meta WhatsApp Cloud API. It is not WhatsApp Web automation. Only message contacts who explicitly agreed to receive WhatsApp messages. Outside the customer-service window, Meta requires approved templates.</div>
<section class="panel" id="campaign">
  <div class="panel-head"><div><h2>Automatic message campaign</h2><p>Choose opted-in businesses and send an approved template.</p></div><span class="status"><?=count($leads)?> opted-in contacts</span></div>
  <?php if(!$apiReady):?><div class="alert error">API not connected. Add WHATSAPP_ACCESS_TOKEN and WHATSAPP_PHONE_NUMBER_ID in config/config.php to enable sending.</div><?php else:?><div class="alert">WhatsApp Cloud API credentials are present. Test with a small opted-in group first.</div><?php endif;?>
  <form method="post" class="stack-form" onsubmit="return confirm('Send the appropriate approved WhatsApp template to the selected opted-in contacts?')">
    <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="send_campaign">
    <label>Approved template for businesses without a website<input name="template_no_website" required placeholder="e.g. website_creation_offer"></label>
    <label>Approved template for businesses with a website<input name="template_has_website" required placeholder="e.g. website_promotion"></label>
    <label>Template language code<input name="language" value="en_US" required placeholder="en_US"></label>
    <p class="muted small-text">The sender chooses a template based on whether the lead's Website field is blank. Enter the exact names of two approved templates with no placeholders; their approved text is managed in Meta. The API request sends no parameters.</p>
    <div class="panel-head"><h2>Select recipients</h2><button type="button" class="btn small" onclick="document.querySelectorAll('.wa-recipient').forEach(x=>x.checked=true)">Select all</button></div>
    <?php if(!$leads):?><div class="empty">No contacts are marked as opted in. Edit a lead and tick the WhatsApp consent checkbox first.</div><?php else:?>
      <div class="recipient-list">
      <?php foreach($leads as $lead):?><label class="recipient"><input class="wa-recipient" type="checkbox" name="business_ids[]" value="<?=$lead['id']?>"><span><b><?=e($lead['name'])?></b><small><?=e($lead['phone'])?> · <?=e($lead['location'])?> · <?=!empty($lead['website'])?'Has website':'No website'?></small></span></label><?php endforeach;?>
      </div>
    <?php endif;?>
    <button class="btn primary" type="submit" <?=(!$apiReady||!$leads)?'disabled':''?>>Send WhatsApp campaign</button>
  </form>
</section>
<section class="panel" id="drafts">
  <h2>Save a manual draft</h2>
  <form method="post" class="stack-form">
    <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="save_draft">
    <label>Campaign name<input name="title" required placeholder="Website services introduction"></label>
    <label>Audience<input name="audience" required placeholder="Noida opted-in leads"></label>
    <label>Message<textarea name="message" required rows="4" placeholder="Hello {{business_name}} team..."></textarea></label>
    <button class="btn" type="submit">Save draft</button>
  </form>
  <div class="draft-list"><?php if(!$draftRows):?><div class="empty">No saved drafts yet.</div><?php else:foreach($draftRows as $d):?><article><b><?=e($d['title'])?></b><small><?=e($d['audience'])?> · <?=e(date('d M Y',strtotime($d['created_at'])))?></small><p><?=nl2br(e($d['message']))?></p></article><?php endforeach;endif;?></div>
</section>
<section class="panel" id="history">
  <h2>WhatsApp send history</h2>
  <?php if(!$history):?><div class="empty">No automated messages have been sent yet.</div><?php else:?><div class="table-wrap"><table><thead><tr><th>BUSINESS</th><th>PHONE</th><th>TEMPLATE</th><th>STATUS</th><th>DATE</th><th>DETAIL</th></tr></thead><tbody>
  <?php foreach($history as $h):?><tr><td><?=e($h['business_name']??'Deleted business')?></td><td><?=e($h['recipient'])?></td><td><?=e($h['template_name'])?></td><td><span class="status"><?=e(ucfirst($h['status']))?></span></td><td><?=e(date('d M Y H:i',strtotime($h['created_at'])))?></td><td class="small-text"><?=e(mb_substr($h['response_text']??'',0,100))?></td></tr><?php endforeach;?>
  </tbody></table></div><?php endif;?>
</section>
<?php page_footer();?>
