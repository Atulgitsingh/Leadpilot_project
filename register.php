<?php
require_once __DIR__.'/includes/functions.php';
if (current_user()) redirect('index.php');
$error = ''; $name = ''; $companyName = ''; $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = post_string('name', 120);
    $companyName = post_string('company_name', 190);
    $email = filter_var(post_string('email', 190), FILTER_VALIDATE_EMAIL);
    $password = (string)($_POST['password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');
    if ($name === '' || $companyName === '' || !$email) $error = 'Please enter your name, company name and a valid email address.';
    elseif (strlen($password) < 10) $error = 'Password must be at least 10 characters long.';
    elseif ($password !== $confirm) $error = 'The passwords do not match.';
    else {
        try {
            // Public self-registration can only create a regular member account.
            $stmt = db()->prepare("INSERT INTO users (name,company_name,email,password_hash,role,valid_until,is_active) VALUES (?,?,?,?,'member',NULL,1)");
            $stmt->execute([$name, $companyName, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int)db()->lastInsertId();
            session_regenerate_id(true); $_SESSION['user_id'] = $userId;
            log_activity('self_registration', $email);
            redirect('index.php');
        } catch (PDOException $e) {
            $error = $e->getCode() === '23000' ? 'This email is already registered. Please sign in instead.' : 'Account could not be created right now. Please try again.';
        }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Create account · LeadPilot</title><link rel="stylesheet" href="assets/style.css"></head>
<body class="auth-body"><main class="auth-shell">
<section class="auth-showcase"><a class="brand auth-brand" href="login.php"><span class="brand-mark">L</span><span><b>LeadPilot</b><small>BUSINESS GROWTH SUITE</small></span></a><div class="auth-copy"><span class="auth-pill"><i></i> START GROWING TODAY</span><h1>Your next chapter<br>starts <em>with a lead.</em></h1><p>Create your own sign-in and get started with LeadPilot.</p><div class="auth-feature-list"><div><span>✦</span><b>Quick account setup</b><small>Register with your email in a few steps.</small></div><div><span>◉</span><b>Your own sign-in</b><small>Use your password to return anytime.</small></div><div><span>⌁</span><b>Ready to get organised</b><small>Start managing your lead workflow.</small></div></div></div><div class="auth-showcase-foot">LEADPILOT <span>·</span> GROW WITH CLARITY</div><div class="auth-orb orb-one"></div><div class="auth-orb orb-two"></div></section>
<section class="auth-form-side"><div class="auth-card"><div class="auth-mobile-brand"><span class="brand-mark">L</span><b>LeadPilot</b></div><span class="auth-welcome">CREATE YOUR ACCOUNT</span><h2>Join LeadPilot</h2><p class="auth-subtitle">Enter your details to create a member account.</p>
<?php if ($error): ?><div class="alert error"><?=e($error)?></div><?php endif; ?>
<form method="post" autocomplete="on"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><label for="name">Full name</label><input id="name" name="name" maxlength="120" value="<?=e($name)?>" placeholder="Your name" required autocomplete="name"><label for="company_name">Company name</label><input id="company_name" name="company_name" maxlength="190" value="<?=e($companyName)?>" placeholder="Your company name" required autocomplete="organization"><label for="email">Email address</label><input id="email" type="email" name="email" maxlength="190" value="<?=e((string)$email)?>" placeholder="you@company.com" required autocomplete="email"><label for="password">Password (minimum 10 characters)</label><input id="password" type="password" name="password" minlength="10" placeholder="Create a strong password" required autocomplete="new-password"><label for="confirm_password">Confirm password</label><input id="confirm_password" type="password" name="confirm_password" minlength="10" placeholder="Enter password again" required autocomplete="new-password"><button class="btn primary full" type="submit">Create account <span>→</span></button></form>
<div class="auth-foot">Already have an account? <a href="login.php">Sign in</a></div><div class="auth-secure">🔒 &nbsp; Passwords are securely hashed before storage.</div></div><div class="auth-copyright">© <?=date('Y')?> LeadPilot. All rights reserved.</div></section></main></body></html>
