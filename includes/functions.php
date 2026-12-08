<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/database.php';
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS'])]);
    session_start();
}
function e(?string $value): string { return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8'); }
function redirect(string $to): never { header('Location: ' . $to); exit; }
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_check(): void {
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf'] ?? '', $token)) {
        http_response_code(419); exit('Invalid request token. Please go back and retry.');
    }
}
function flash(string $message, string $type='success'): void { $_SESSION['flash'] = ['message'=>$message,'type'=>$type]; }
function get_flash(): ?array { $f=$_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }
function current_user(): ?array {
    if (empty($_SESSION['user_id'])) return null;
    $stmt=db()->prepare('SELECT id,name,company_name,email,role,valid_until FROM users WHERE id=? AND is_active=1 LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]); $u=$stmt->fetch();
    if (!$u) { unset($_SESSION['user_id']); return null; }
    if ($u['valid_until'] && strtotime($u['valid_until'].' 23:59:59') < time()) return null;
    return $u;
}
function require_login(): array {
    $u=current_user();
    if (!$u) { session_destroy(); redirect('login.php'); }
    return $u;
}
function require_admin(): array {
    $u=require_login();
    if ($u['role'] !== 'admin') { http_response_code(403); exit('You do not have permission to access this page.'); }
    return $u;
}
function is_admin(): bool { return (current_user()['role'] ?? '') === 'admin'; }
function log_activity(string $action, string $details=''): void {
    try { $s=db()->prepare('INSERT INTO activity_logs(user_id,action,details) VALUES(?,?,?)'); $s->execute([$_SESSION['user_id']??null,$action,$details]); } catch(Throwable $e) {}
}
function page_header(string $title, string $active=''): void {
    $u=require_login(); $flash=get_flash();
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?=e($title)?> · LeadPilot</title><link rel="stylesheet" href="assets/style.css"></head><body>
    <div class="layout"><aside class="sidebar"><a class="brand" href="index.php"><span class="brand-mark">L</span><span><b>LeadPilot</b><small>BUSINESS GROWTH SUITE</small></span></a>
    <div class="workspace"><span class="workspace-icon"><?=e(strtoupper(substr((string)($u['company_name'] ?: 'W'),0,1)))?></span><span><b><?=e($u['company_name'] ?: 'Nova Agency')?></b><small>Workspace</small></span></div>
    <nav><small class="nav-label">WORKSPACE</small>
    <a class="<?= $active==='dashboard'?'active':''?>" href="index.php">▦ &nbsp; Overview</a>
    <a class="<?= $active==='leads'?'active':''?>" href="leads.php">◎ &nbsp; All leads</a>
    <a class="<?= $active==='search'?'active':''?>" href="search.php">⌕ &nbsp; Find businesses</a>
    <a class="<?= $active==='map'?'active':''?>" href="map.php">⌖ &nbsp; Map view</a>
    <small class="nav-label">OUTREACH</small>
    <details class="nav-group" <?= $active==='whatsapp' ? 'open' : '' ?>>
      <summary class="<?= $active==='whatsapp'?'active':''?>">◉ &nbsp; WhatsApp <span class="nav-chevron">⌄</span></summary>
      <a href="whatsapp.php#campaign">Automatic campaigns</a>
      <a href="whatsapp.php#drafts">Saved drafts</a>
      <a href="whatsapp.php#history">Send history</a>
    </details>
    <small class="nav-label">MANAGEMENT</small>
    <?php if($u['role']==='admin'): ?><a class="<?= $active==='users'?'active':''?>" href="users.php">♙ &nbsp; Users & access</a><?php endif; ?>
    <a class="<?= $active==='exports'?'active':''?>" href="export.php">⇩ &nbsp; Export leads</a>
    <a class="<?= $active==='settings'?'active':''?>" href="settings.php">⚙ &nbsp; Settings</a>
    </nav><div class="sidebar-bottom"><div class="help"><b>Need a hand?</b><p>See README.md for setup and API notes.</p></div><div class="profile"><span class="avatar"><?=e(strtoupper(substr($u['name'],0,1)))?></span><span><b><?=e($u['name'])?></b><small><?=e(ucfirst($u['role']))?></small></span><span class="logout" title="Use the Logout button in the top bar">↪</span></div></div></aside>
    <main class="main"><header class="topbar"><div class="crumb">Workspace <span>/</span> <?=e($title)?></div><div class="top-user"><?=e($u['email'])?> <span class="avatar mini"><?=e(strtoupper(substr($u['name'],0,1)))?></span><form method="post" action="logout.php" class="top-logout"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><button type="submit">Logout ↗</button></form></div></header><div class="content">
    <?php if($flash): ?><div class="alert <?=e($flash['type'])?>"><?=e($flash['message'])?></div><?php endif; ?>
    <?php
}
function page_footer(): void {
    $u=current_user();
    $chatLeads=[];
    try { $chatLeads=db()->query("SELECT id,name,phone FROM businesses WHERE whatsapp_opt_in=1 AND phone IS NOT NULL AND phone<>'' ORDER BY name LIMIT 1000")->fetchAll(); } catch(Throwable $e) {}
    ?>
    </div><footer>© <?=date('Y')?> LeadPilot <span>Core PHP + MySQL</span></footer></main></div>
    <div class="ai-chat-widget" id="aiChatWidget">
      <button class="ai-chat-launcher" id="aiChatLauncher" type="button" aria-label="Open AI message assistant"><span>🤖</span><i></i></button>
      <section class="ai-chat-panel" id="aiChatPanel" aria-label="AI message assistant" hidden>
        <header class="ai-chat-head"><span class="ai-chat-avatar">🤖</span><div><b>AI Message Assistant</b><small><i></i> WhatsApp quick sender</small></div><button type="button" id="aiChatClose" aria-label="Close assistant">×</button></header>
        <div class="ai-chat-messages" id="aiChatMessages"><div class="ai-bubble bot">Hi <?=e(explode(' ', $u['name'])[0])?>! 👋 Select an opted-in contact, type your message and send it through WhatsApp.</div></div>
        <div class="ai-chat-compose"><label for="aiChatRecipient">Send to</label><select id="aiChatRecipient"><option value="">Choose opted-in contact</option><?php foreach($chatLeads as $lead):?><option value="<?=$lead['id']?>"><?=e($lead['name'])?> · <?=e($lead['phone'])?></option><?php endforeach;?></select><label for="aiChatText">Your message</label><textarea id="aiChatText" rows="3" maxlength="4096" placeholder="Type your WhatsApp message..."></textarea><div class="ai-chat-actions"><small>Max 4,096 characters</small><button type="button" id="aiChatSend">Send ↗</button></div><p class="ai-chat-note">Only opted-in contacts are listed. Free-form messages are subject to Meta's 24-hour customer-service window.</p></div>
      </section>
    </div>
    <script src="assets/app.js"></script></body></html><?php
}
function post_string(string $key, int $max=255): string {
    $v=trim((string)($_POST[$key]??'')); return mb_substr($v,0,$max);
}
