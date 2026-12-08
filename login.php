<?php
require_once __DIR__.'/includes/functions.php';
if(current_user()) redirect('index.php');
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$email=filter_var(post_string('email',190),FILTER_VALIDATE_EMAIL);$password=(string)($_POST['password']??'');
 if($email){$s=db()->prepare('SELECT * FROM users WHERE email=? AND is_active=1 LIMIT 1');$s->execute([$email]);$u=$s->fetch();}
 if(!empty($u)&&password_verify($password,$u['password_hash'])&&(!$u['valid_until']||$u['valid_until']>=date('Y-m-d'))){session_regenerate_id(true);$_SESSION['user_id']=$u['id'];log_activity('login','Signed in');redirect('index.php');}
 $error='Invalid login details, inactive account or expired validity.';
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sign in · LeadPilot</title><link rel="stylesheet" href="assets/style.css"></head><body class="auth-body"><div class="auth-card"><a class="brand auth-brand" href="#"><span class="brand-mark">L</span><span><b>LeadPilot</b><small>BUSINESS GROWTH SUITE</small></span></a><h1>Welcome back</h1><p>Sign in to your workspace.</p><?php if($error):?><div class="alert error"><?=e($error)?></div><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><label>Email address</label><input type="email" name="email" required autocomplete="username"><label>Password</label><input type="password" name="password" required autocomplete="current-password"><button class="btn primary full">Sign in</button></form><div class="auth-foot">First time here? <a href="setup_admin.php">Create administrator</a></div></div></body></html>
