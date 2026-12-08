<?php
require_once __DIR__.'/includes/functions.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect(current_user() ? 'index.php' : 'login.php');
csrf_check();
if (current_user()) log_activity('logout', 'Signed out');
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time()-42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
redirect('login.php');
