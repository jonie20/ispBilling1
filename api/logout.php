<?php
require_once dirname(__DIR__) . '/config/config.php';

$auth = new Auth();
$auth->logout();

header('Location: ' . APP_URL . '/authentication/login.php');
exit;
