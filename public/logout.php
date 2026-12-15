<?php
require __DIR__ . '/../config/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
}

logout_user();
header('Location: login.php?status=logout', true, 303);
exit;
