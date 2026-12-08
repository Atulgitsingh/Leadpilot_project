<?php
require_once __DIR__.'/includes/functions.php';
require_once __DIR__.'/includes/whatsapp.php';
$u=require_login();

$waSchemaReady = true;
try {
    wa_ensure_schema();
} catch (Throwable $e) {
    $waSchemaReady = false;
    error_log('WhatsApp schema setup error: '.$e->getMessage());
}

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
            flash('WhatsApp Cloud API is not configured. Add its access token and Phone Number ID in config/config.php. No messages were sent.','error');
            redirect('whatsapp.php#campaign');
        }
        if (!function_exists('curl_init')) {
            flash('PHP cURL is not enabled. Enable it in php.ini and restart Apache.','error');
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
      <div class="wa-template-note"><b>Template requirement</b><span>Your approved WhatsApp template must have exactly one body placeholder ({{1}}). The AI-generated personalized message is inserted into that placeholder. Meta template approval and messaging rules still apply.</span></div>
      <div class="wa-recipient-heading"><div><span class="wa-step">02 / AUDIENCE</span><h3>Choose your leads</h3><p>Only contacts with explicit WhatsApp opt-in are available.</p></div><button type="button" class="wa-select-all" id="waSelectAll">Select all</button></div>
      <?php if(!$leads):?><div class="wa-empty">No eligible leads yet. Add phone numbers and record WhatsApp consent in All Leads.</div><?php else:?>
      <div class="wa-lead-grid">
        <?php foreach($leads as $lead):?><label class="wa-lead"><input type="checkbox" name="business_ids[]" value="<?=$lead['id']?>" class="wa-lead-check"><span class="wa-lead-avatar"><?=e(strtoupper(substr($lead['name'],0,1)))?></span><span class="wa-lead-info"><b><?=e($lead['name'])?></b><small><?=e($lead['category'])?> · <?=e($lead['phone'])?></small></span><span class="wa-checkmark">✓</span></label><?php endforeach;?>
      </div><?php endif;?>
      <div class="wa-launch-row"><span><b id="waSelectedCount">0</b> leads selected <small> · AI writes each message separately</small></span><button class="wa-launch" type="submit" <?=(!$waSchemaReady||!$leads||!$aiReady||!$waReady)?'disabled':''?>><span>✦</span> Generate &amp; send with AI</button></div>
    </form>
  </section>
  <section class="wa-history" id="history">
    <div class="wa-history-head"><div><span class="wa-step">CAMPAIGN ACTIVITY</span><h2>Message history</h2><p>Recent AI campaign delivery attempts.</p></div><span class="wa-history-count"><?=count($history)?> recent</span></div>
    <?php if(!$history):?><div class="wa-empty">No messages sent yet. Your campaign results will appear here.</div><?php else:?><div class="table-wrap"><table><thead><tr><th>BUSINESS</th><th>PHONE</th><th>CAMPAIGN</th><th>STATUS</th><th>DATE</th><th>DETAIL</th></tr></thead><tbody>
    <?php foreach($history as $h):?><tr><td><b><?=e($h['business_name']??'Deleted business')?></b></td><td><?=e($h['recipient'])?></td><td><?=e($h['template_name'])?></td><td><span class="wa-log-status <?=e($h['status'])?>"><?=e(ucfirst($h['status']))?></span></td><td><?=e(!empty($h['created_at']) ? date('d M Y H:i',strtotime($h['created_at'])) : '—')?></td><td class="small-text"><?=e(mb_substr($h['response_text']??'',0,90))?></td></tr><?php endforeach;?>
    </tbody></table></div><?php endif;?>
  </section>
  <section class="wa-history" id="auto-reply-history">
    <div class="wa-history-head"><div><span class="wa-step">INCOMING CUSTOMER MESSAGES</span><h2>AI auto-reply activity</h2><p>Latest inbound messages and automated response status.</p></div><span class="wa-history-count"><?=count($autoReplies)?> recent</span></div>
    <?php if(!$autoReplies):?><div class="wa-empty">No incoming customer messages received yet. Configure the Meta webhook to start receiving messages.</div><?php else:?><div class="table-wrap"><table><thead><tr><th>PHONE</th><th>INCOMING MESSAGE</th><th>AI REPLY</th><th>STATUS</th><th>DATE</th></tr></thead><tbody>
    <?php foreach($autoReplies as $ar):?><tr><td><?=e($ar['sender_phone'])?></td><td><?=e(mb_substr($ar['message_text'],0,100))?></td><td><?=e(mb_substr($ar['reply_text']??$ar['error_text']??'',0,120))?></td><td><span class="wa-log-status <?=e($ar['status'])?>"><?=e(ucfirst($ar['status']))?></span></td><td><?=e(!empty($ar['created_at']) ? date('d M Y H:i',strtotime($ar['created_at'])) : '—')?></td></tr><?php endforeach;?>
    </tbody></table></div><?php endif;?>
  </section>
</div>

<!-- Floating WhatsApp quick-message assistant -->
<div class="ai-chat-widget" id="waQuickWidget">
  <section class="ai-chat-panel" id="waQuickPanel" hidden aria-label="WhatsApp quick message assistant">
    <div class="ai-chat-head">
      <div class="ai-chat-avatar">✦</div>
      <div><b>WhatsApp Quick Assistant</b><small><i></i> Ready to prepare a message</small></div>
      <button type="button" id="waQuickClose" aria-label="Close">×</button>
    </div>
    <div class="ai-chat-messages"><div class="ai-bubble bot">Hi! Choose a saved opted-in lead and a ready-made message. You can edit it before opening WhatsApp.</div></div>
    <div class="ai-chat-compose">
      <label for="waQuickLead">Choose contact</label>
      <select id="waQuickLead"><option value="">Select a WhatsApp opted-in lead</option>
        <?php foreach($leads as $lead): ?>
          <option value="<?=e(preg_replace('/\D+/', '', (string)$lead['phone']))?>" data-name="<?=e($lead['name'])?>"><?=e($lead['name'])?> · <?=e($lead['phone'])?></option>
        <?php endforeach; ?>
      </select>
      <label for="waQuickTemplate">Choose message</label>
      <select id="waQuickTemplate">
        <option value="intro">Introduction</option>
        <option value="services">Our services</option>
        <option value="followup">Follow-up</option>
        <option value="demo">Free consultation / demo</option>
        <option value="offer">Special offer</option>
        <option value="thanks">Thank you</option>
      </select>
      <label for="waQuickMessage">Message (editable)</label>
      <textarea id="waQuickMessage" rows="4">Hi {{name}}, hope you are doing well! I’m reaching out from {{company}}. We help businesses grow with digital solutions. Would you be open to a quick chat?</textarea>
      <div class="ai-chat-actions"><small>Opens WhatsApp in a new tab</small><button type="button" id="waQuickSend"> <span>➤</span> Continue to WhatsApp</button></div>
      <p class="ai-chat-note">Use the full international phone number (country code included). WhatsApp opens with your message ready; review and press Send there.</p>
    </div>
  </section>
  <button type="button" class="ai-chat-launcher" id="waQuickOpen" aria-label="Open WhatsApp quick assistant"><span>☏</span><i></i></button>
</div>
<script>
document.addEventListener('DOMContentLoaded',()=>{
 const checks=[...document.querySelectorAll('.wa-lead-check')], count=document.getElementById('waSelectedCount'), all=document.getElementById('waSelectAll');
 const update=()=>{const n=checks.filter(x=>x.checked).length;count.textContent=n;all.textContent=n===checks.length?'Clear selection':'Select all';};
 checks.forEach(x=>x.addEventListener('change',update));
 all?.addEventListener('click',()=>{const select=checks.some(x=>!x.checked);checks.forEach(x=>x.checked=select);update();});
 update();

 const panel=document.getElementById('waQuickPanel'), open=document.getElementById('waQuickOpen');
 const close=document.getElementById('waQuickClose'), lead=document.getElementById('waQuickLead');
 const template=document.getElementById('waQuickTemplate'), message=document.getElementById('waQuickMessage');
 const companyName=<?=json_encode($waCompany, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
 const drafts={
  intro:'Hi {{name}}, hope you are doing well! I’m reaching out from {{company}}. We help businesses grow with digital solutions. Would you be open to a quick chat?',
  services:'Hi {{name}}! At {{company}}, we help businesses improve their online presence with website development, lead generation and digital marketing. Would you like to know more?',
  followup:'Hi {{name}}, just following up on my previous message. I’d be happy to answer any questions and discuss how {{company}} may be able to help your business. Is this a good time to connect?',
  demo:'Hi {{name}}! I’d love to understand your business goals and show you how {{company}} can help. Would you be available for a short, no-obligation consultation or demo?',
  offer:'Hi {{name}}, we have a special opportunity for businesses looking to grow online. If you’re interested, I can share the details and see whether it’s a good fit for you. — {{company}}',
  thanks:'Hi {{name}}, thank you for your time and for connecting with {{company}}. We appreciate the opportunity and look forward to staying in touch!'
 };
 const selectedName=()=>lead.options[lead.selectedIndex]?.dataset.name||'there';
 const syncDraft=()=>{message.value=drafts[template.value].replaceAll('{{name}}',selectedName()).replaceAll('{{company}}',companyName);};
 template.addEventListener('change',syncDraft);
 lead.addEventListener('change',syncDraft);
 open.addEventListener('click',()=>{panel.hidden=false;open.classList.add('is-hidden');syncDraft();});
 close.addEventListener('click',()=>{panel.hidden=true;open.classList.remove('is-hidden');});
 document.getElementById('waQuickSend').addEventListener('click',()=>{
  const phone=(lead.value||'').replace(/\D/g,'');
  if(!phone){alert('Please choose a saved contact first.');return;}
  if(phone.length<8||phone.length>15){alert('This phone number does not look valid. Add the country code, for example 91 for India.');return;}
  const text=message.value.trim();
  if(!text){alert('Please enter a message first.');return;}
  window.open('https://wa.me/'+phone+'?text='+encodeURIComponent(text),'_blank','noopener');
 });
});
</script>
<?php page_footer();?>
 const checks=[...document.querySelectorAll('.wa-lead-check')], count=document.getElementById('waSelectedCount'), all=document.getElementById('waSelectAll');
 const update=()=>{const n=checks.filter(x=>x.checked).length;count.textContent=n;all.textContent=n===checks.length?'Clear selection':'Select all';};
 checks.forEach(x=>x.addEventListener('change',update));
 all?.addEventListener('click',()=>{const select=checks.some(x=>!x.checked);checks.forEach(x=>x.checked=select);update();});
 update();
});
</script>
<?php page_footer();?>
