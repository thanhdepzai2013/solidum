<?php
/**
 * Loi / Front controller
 *  GET  -> render UI (giong het trang goc)
 *  POST -> JSON API (action=...)
 */
declare(strict_types=1);

require_once __DIR__ . '/api.php';

$action = isset($_POST['action']) ? trim((string) $_POST['action']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action !== '') {
    handle_action($action);
    exit;
}

// ===== render UI =====
$ui = __DIR__ . '/ui.html';
if (!is_file($ui)) {
    http_response_code(500);
    echo 'ui.html missing';
    exit;
}

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$html = (string) file_get_contents($ui);

// thay version bang setting trong admin
$ver  = htmlspecialchars(setting('version', 'v24.2'), ENT_QUOTES, 'UTF-8');
$html = str_replace('v24.2', $ver, $html);

echo $html;
