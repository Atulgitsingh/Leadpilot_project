<?php
require_once __DIR__.'/includes/functions.php';
$count=(int)db()->query("SELECT COUNT(*) FROM users")->fetchColumn();
$message='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();
 if($count>0){$message='An account already exists. Please sign in.';}
 else{
  $name=post_string('name',120);$email=filter_var(post_string('email',190),FILTER_VALIDATE_EMAIL);$pass=(string)($_POST['password']??'');
  if(!$name||!$email||strlen($pass)<10){$message='Enter a name, valid email and password of at least 10 characters.';}
  else{$s=db()->prepare("INSERT INTO users(name,email,password_hash,role) VALUES(?,?,?,'admin')");$s->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT)]);$message='Admin account created. You can now sign in.';$count=1;}
 }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setup LeadPilot</title><link rel="stylesheet" href="assets/style.css"></head><body class="auth-body"><div class="auth-card"><a class="brand auth-brand" href="login.php"><span class="brand-mark">L</span><span><b>LeadPilot</b><small>INITIAL SETUP</small></span></a><h1>Create administrator</h1><p>One-time setup for your local LeadPilot installation.</p><?php if($message):?><div class="alert"><?=htmlspecialchars($message)?></div><?php endif;?><?php if($count===0):?><form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars(csrf_token())?>"><label>Full name</label><input name="name" required maxlength="120"><label>Email</label><input name="email" type="email" required><label>Password (minimum 10 characters)</label><input name="password" type="password" minlength="10" required><button class="btn primary full">Create admin account</button></form><?php else:?><a class="btn primary full" href="login.php">Go to login</a><?php endif;?></div></body></html>
