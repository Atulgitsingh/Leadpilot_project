<?php
require_once __DIR__.'/includes/functions.php';$u=require_login();
$total=(int)db()->query('SELECT COUNT(*) FROM businesses')->fetchColumn();
$new=(int)db()->query("SELECT COUNT(*) FROM businesses WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->fetchColumn();
$recent=db()->query('SELECT * FROM businesses ORDER BY id DESC LIMIT 6')->fetchAll();
$users=is_admin()?(int)db()->query('SELECT COUNT(*) FROM users WHERE is_active=1')->fetchColumn():1;
page_header('Overview','dashboard');
?>
<div class="page-heading"><div><div class="eyebrow">YOUR WORKSPACE</div><h1>Good to see you, <?=e($u['name'])?></h1><p>Here is a snapshot of your business leads.</p></div><a class="btn primary" href="search.php">＋ Find new leads</a></div>
<div class="stats"><div class="stat"><span>Total leads</span><b><?=number_format($total)?></b><small>Saved business records</small></div><div class="stat"><span>New this month</span><b><?=number_format($new)?></b><small>Created in last 30 days</small></div><div class="stat"><span>Active users</span><b><?=number_format($users)?></b><small>Workspace members</small></div><div class="stat"><span>Data storage</span><b>MySQL</b><small>Connected database</small></div></div>
<div class="panel"><div class="panel-head"><div><h2>Recently added leads</h2><p>Latest records in your database</p></div><a class="text-link" href="leads.php">View all →</a></div>
<?php if(!$recent):?><div class="empty">No leads yet. Start by adding a business or using Find businesses.</div><?php else:?><div class="table-wrap"><table><thead><tr><th>BUSINESS</th><th>CATEGORY</th><th>LOCATION</th><th>PHONE</th><th>STATUS</th></tr></thead><tbody><?php foreach($recent as $l):?><tr><td><b><?=e($l['name'])?></b></td><td><?=e($l['category'])?></td><td><?=e($l['location'])?></td><td><?=e($l['phone'])?></td><td><span class="status"><?=e($l['status'])?></span></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></div>
<div class="quick-grid"><a class="quick-card" href="leads.php"><b>◎ Manage leads</b><small>Search, edit and remove saved business records.</small></a><a class="quick-card" href="export.php"><b>⇩ Export Excel</b><small>Download your leads in a Microsoft Excel workbook.</small></a><a class="quick-card" href="whatsapp.php"><b>◉ WhatsApp campaigns</b><small>Prepare message drafts for review.</small></a></div>
<?php page_footer(); ?>
