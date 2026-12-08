<?php
require_once __DIR__.'/includes/functions.php';
require_login();

if (($_GET['download']??'')==='excel') {
    $rows=db()->query('SELECT name,category,location,address,phone,website,status,created_at FROM businesses ORDER BY id DESC')->fetchAll();
    $columns=['Business','Category','Location','Address','Phone','Website','Status','Created'];
    $xmlEscape=static fn($v)=>htmlspecialchars((string)($v??''),ENT_XML1|ENT_COMPAT,'UTF-8');
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="leadpilot-leads.xls"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo '<?xml version="1.0" encoding="UTF-8"?>';
    ?>
    <Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"
      xmlns:o="urn:schemas-microsoft-com:office:office"
      xmlns:x="urn:schemas-microsoft-com:office:excel"
      xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">
      <Worksheet ss:Name="LeadPilot Leads"><Table>
        <Row><?php foreach($columns as $col):?><Cell><Data ss:Type="String"><?=$xmlEscape($col)?></Data></Cell><?php endforeach;?></Row>
        <?php foreach($rows as $row):?><Row><?php foreach($row as $value):?><Cell><Data ss:Type="String"><?=$xmlEscape($value)?></Data></Cell><?php endforeach;?></Row><?php endforeach;?>
      </Table></Worksheet>
    </Workbook>
    <?php
    exit;
}
page_header('Export leads','exports');
?>
<div class="page-heading"><div><div class="eyebrow">YOUR DATA</div><h1>Export leads</h1><p>Download your saved business records as an Excel workbook.</p></div></div>
<div class="panel export-box"><div class="export-icon">⇩</div><h2>Business leads Excel file</h2><p>Includes business name, category, location, address, phone, website, status and created date. Opens in Microsoft Excel and compatible spreadsheet apps.</p><a class="btn primary" href="export.php?download=excel">⇩ Download Excel (.xls)</a></div>
<?php page_footer();?>
