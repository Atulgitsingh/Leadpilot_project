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
    if (post_string('action')==='run_ai_campaign') {
        $goal=post_string('goal',500);
        $service=post_string('service',190);
        $tone=post_string('tone',40) ?: 'Friendly';
        $template=post_string('template_name',190);
        $language=post_string('language',20) ?: 'en_US';
        $ids=array_values(array_unique(array_filter(array_map('intval',$_POST['business_ids']??[]))));
        if (!$waSchemaReady) {
            flash('WhatsApp database setup could not be completed. Check that the database user can ALTER/CREATE tables, then import database/schema.sql.','error');
            redirect('whatsapp.php#campaign');
        }
        if (!$goal || !$service || !$template || !$ids) {
            flash('Complete the campaign details and select at least one opted-in lead.','error');
            redirect('whatsapp.php#campaign');
        }
        if (!defined('OPENAI_API_KEY') || !OPENAI_API_KEY) {
            flash('AI is not configured. Add OPENAI_API_KEY in config/config.php. No messages were sent.','error');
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
        $st=db()->prepare("SELECT id,name,category,phone FROM businesses WHERE whatsapp_opt_in=1 AND phone IS NOT NULL AND phone<>'' AND id IN ($marks) ORDER BY name");
        $st->execute($ids); $targets=$st->fetchAll();
        $sent=0; $failed=0; $details=[];
        if (!$targets) {
            flash('None of the selected contacts are currently opted in with a valid saved phone number. No messages were sent.','error');
            redirect('whatsapp.php#campaign');
        }
        foreach ($targets as $lead) {
            $digits=preg_replace('/\D+/', '', (string)$lead['phone']);
            if (strlen($digits)<8 || strlen($digits)>15) {
                $failed++; $details[]=$lead['name'].': invalid international phone number.';
                continue;
            }
            $generated=wa_generate_ai_message($lead,$goal,$service,$tone);
            if (!$generated['ok']) {
                $failed++; $details[]=$lead['name'].': '.$generated['error'];
                continue;
            }
            if (wa_send_ai_template($lead,(int)$u['id'],$generated['message'],$template,$language)) {
                $sent++;
            } else {
                $failed++; $details[]=$lead['name'].': WhatsApp rejected the template/message. Check template approval and that it has one body placeholder.';
            }
            usleep(300000);
        }
        log_activity('whatsapp_ai_campaign',"AI campaign: {$sent} sent, {$failed} failed");
        $summary="AI campaign complete: {$sent} sent, {$failed} failed.";
        if ($details) $summary.=' Details: '.implode(' | ',array_slice($details,0,4));
        flash($summary,$failed?'error':'success');
        redirect('whatsapp.php#history');
    }
}

$leads=[]; $history=[];
if ($waSchemaReady) {
    try {
        $leads=db()->query("SELECT id,name,category,phone FROM businesses WHERE whatsapp_opt_in=1 AND phone IS NOT NULL AND phone<>'' ORDER BY name")->fetchAll();
        $logs=db()->prepare('SELECT l.*,b.name AS business_name FROM whatsapp_message_logs l LEFT JOIN businesses b ON b.id=l.business_id WHERE l.user_id=? ORDER BY l.id DESC LIMIT 50');
        $logs->execute([$u['id']]); $history=$logs->fetchAll();
    } catch (Throwable $e) {
        error_log('WhatsApp page data error: '.$e->getMessage());
        flash('WhatsApp database tables are not ready. Import database/schema.sql or grant CREATE/ALTER permission.','error');
    }
}
// Load inbound WhatsApp history without causing a fatal error when the table
// or an optional column has not been created yet.
$autoReplies = [];
try {
    if (!$waSchemaReady) { throw new RuntimeException('WhatsApp schema is unavailable'); }
    $pdo = db();
    $tableCheck = $pdo->query("SHOW TABLES LIKE 'whatsapp_inbound_messages'");

    if ($tableCheck && $tableCheck->fetchColumn()) {
        $columnNames = $pdo->query("SHOW COLUMNS FROM whatsapp_inbound_messages")
            ->fetchAll(PDO::FETCH_COLUMN);

        if (in_array('sender_phone', $columnNames, true)) {
            // Use safe fallback expressions for columns missing from an older table.
            $messageExpr = in_array('message_text', $columnNames, true) ? '`message_text`' : "''";
            $statusExpr  = in_array('status', $columnNames, true) ? '`status`' : "'received'";
            $replyExpr   = in_array('reply_text', $columnNames, true) ? '`reply_text`' : 'NULL';
            $errorExpr   = in_array('error_text', $columnNames, true) ? '`error_text`' : 'NULL';
            $dateExpr    = in_array('created_at', $columnNames, true) ? '`created_at`' : 'NULL';
            $orderExpr   = in_array('id', $columnNames, true) ? 'ORDER BY `id` DESC' : '';

            $sql = "SELECT
                        `sender_phone`,
                        {$messageExpr} AS message_text,
                        {$statusExpr} AS status,
                        {$replyExpr} AS reply_text,
                        {$errorExpr} AS error_text,
                        {$dateExpr} AS created_at
                    FROM `whatsapp_inbound_messages`
                    {$orderExpr}
                    LIMIT 30";

            $autoReplies = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} catch (PDOException $e) {
    // Keep the WhatsApp page available; write the database issue to the PHP log.
    error_log('WhatsApp inbound history error: ' . $e->getMessage());
    $autoReplies = [];
}
$aiReady=defined('OPENAI_API_KEY') && OPENAI_API_KEY;
$waReady=defined('WHATSAPP_ACCESS_TOKEN') && WHATSAPP_ACCESS_TOKEN && WHATSAPP_PHONE_NUMBER_ID;
$waCompany=trim((string)($u['company_name'] ?? '')) ?: 'LeadPilot';
page_header('AI WhatsApp','whatsapp');
?>
<div class="wa-page">
  <div class="wa-hero">
    <div><div class="wa-eyebrow"><span class="wa-live-dot"></span> AI-POWERED OUTREACH</div><h1>WhatsApp Studio</h1><p>Let AI write a personal message for every opted-in lead, then deliver it through the official WhatsApp Business API.</p></div>
    <div class="wa-hero-art"><span>✦</span><b>AI</b><small>PERSONALIZED</small></div>
  </div>
  <?php if(!$waSchemaReady):?><div class="wa-setup-alert"><b>Database setup required</b><p>LeadPilot could not prepare the WhatsApp tables. Import <code>database/schema.sql</code> in phpMyAdmin, or give the MySQL user CREATE and ALTER permissions.</p></div><?php endif;?>
  <div class="wa-status-grid">
    <div class="wa-status-card"><span>Opted-in contacts</span><b><?=number_format(count($leads))?></b><small>Eligible leads with phone numbers</small></div>
    <div class="wa-status-card"><span>AI connection</span><b class="<?= $aiReady?'is-ready':'is-missing'?>"><?= $aiReady?'Connected':'Setup needed'?></b><small><?= $aiReady?'AI message generation is ready':'Add your OpenAI API key'?></small></div>
    <div class="wa-status-card"><span>WhatsApp connection</span><b class="<?= $waReady?'is-ready':'is-missing'?>"><?= $waReady?'Connected':'Setup needed'?></b><small><?= $waReady?'Meta Cloud API credentials found':'Add Meta Cloud API credentials'?></small></div>
  </div>
  <?php if(!$aiReady || !$waReady):?><div class="wa-setup-alert"><b>Complete your integrations</b><p>Set <code>OPENAI_API_KEY</code>, <code>WHATSAPP_ACCESS_TOKEN</code> and <code>WHATSAPP_PHONE_NUMBER_ID</code> in <code>config/config.php</code>. Messages will not be sent until both services are configured.</p></div><?php endif;?>
  <section class="wa-builder" id="auto-reply">
    <div class="wa-builder-head"><div><span class="wa-step">INCOMING MESSAGES / AI SUPPORT</span><h2>AI auto-reply</h2><p>When a customer messages your WhatsApp number, LeadPilot can generate and send a helpful reply automatically.</p></div><div class="wa-ai-chip">✦ AUTO-REPLY</div></div>
    <div class="wa-template-note"><b>Webhook callback URL</b><span><?=e(APP_URL ? rtrim((string)APP_URL,'/').'/whatsapp_webhook.php' : 'https://YOUR-DOMAIN/LeadPilot_CorePHP/whatsapp_webhook.php')?> — replace the example with your public HTTPS installation URL.</span></div>
    <div class="wa-form-grid" style="padding:18px 0 0">
      <div class="wa-field"><b>1. Configure Meta webhook</b><small>In Meta for Developers → WhatsApp → Configuration, subscribe to the <code>messages</code> webhook field and use the callback URL above.</small></div>
      <div class="wa-field"><b>2. Add webhook secrets</b><small>Set <code>WHATSAPP_WEBHOOK_VERIFY_TOKEN</code> and <code>WHATSAPP_APP_SECRET</code> in <code>config/config.php</code>. The app secret validates Meta's webhook signature.</small></div>
      <div class="wa-field"><b>3. Enable AI</b><small>Set <code>WHATSAPP_AI_AUTOREPLY_ENABLED</code> to <code>true</code>. OpenAI and WhatsApp Cloud API credentials must also be configured.</small></div>
      <div class="wa-field"><b>Reply safety</b><small>Replies are generated for text messages from phone numbers matching saved leads. Duplicate webhook deliveries are ignored; STOP/UNSUBSCRIBE messages are not auto-replied to.</small></div>
    </div>
  </section>
  <section class="wa-builder" id="campaign">
    <div class="wa-builder-head"><div><span class="wa-step">01 / CAMPAIGN BUILDER</span><h2>Launch an AI campaign</h2><p>Set the purpose once. AI will tailor the wording for each selected business.</p></div><div class="wa-ai-chip">✦ AI WRITER</div></div>
    <form method="post" class="wa-form" onsubmit="return confirm('Start the AI campaign? A personalized message will be generated and sent to each selected opted-in contact.')">
      <input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="run_ai_campaign">
      <div class="wa-form-grid">
        <label class="wa-field wa-wide">What is the goal of this campaign?<textarea name="goal" required rows="3" placeholder="Introduce our services and ask if the business is open to a short discussion..."></textarea><small>AI uses this instruction to create a relevant, natural message for each lead.</small></label>
        <label class="wa-field">Service or offer<input name="service" required placeholder="e.g. Website design and SEO"></label>
        <label class="wa-field">Message tone<select name="tone"><option>Friendly</option><option>Professional</option><option>Short</option><option>Formal</option></select></label>
        <label class="wa-field">Approved Meta template name<input name="template_name" required placeholder="e.g. leadpilot_ai_intro"></label>
        <label class="wa-field">Template language<input name="language" value="en_US" required placeholder="en_US"></label>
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
