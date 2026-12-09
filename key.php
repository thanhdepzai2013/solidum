<?php
/**
 * Trang "Lay Key" — hien thi thong tin lien he / huong dan mua key
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$brand = setting('brand', 'SOVEREIGN SOLITUDE');
$contact = setting('contact', 'https://t.me/your_admin');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Lấy Key — <?= htmlspecialchars($brand) ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;min-height:100vh;font-family:system-ui,-apple-system,'Segoe UI',sans-serif;
background:radial-gradient(circle at 20% 10%,#0b1e35,#02050c 65%);color:#e6f3ff;
display:flex;align-items:center;justify-content:center;padding:24px}
.card{width:520px;max-width:100%;background:rgba(9,17,34,.9);border:1px solid rgba(56,189,248,.22);
border-radius:20px;padding:28px}
h1{font-size:19px;margin:0 0 6px;color:#7dd3fc;letter-spacing:.5px}
p{color:#94a3b8;font-size:14px;line-height:1.6}
ul{color:#cbd5e1;font-size:14px;line-height:1.9;padding-left:18px}
a.btn{display:inline-block;margin-top:18px;padding:12px 20px;border-radius:12px;
background:linear-gradient(90deg,#0284c7,#06b6d4);color:#fff;text-decoration:none;font-weight:700;font-size:14px}
a.back{display:inline-block;margin-left:14px;color:#7dd3fc;font-size:13px;text-decoration:none}
</style>
</head>
<body>
<div class="card">
  <h1>LẤY LICENSE KEY</h1>
  <p>Key dùng để kích hoạt mod trên <?= htmlspecialchars($brand) ?>. Mỗi key gắn với IP khi kích hoạt — đổi mạng thì bấm “Xoá IP” trên trang chủ trước.</p>
  <ul>
    <li>1 key = 1 IP (có thể tăng trong phần quản trị)</li>
    <li>Hết hạn thì tự ngắt, không cần thao tác</li>
    <li>Cần key mới: liên hệ admin bên dưới</li>
  </ul>
  <a class="btn" href="<?= htmlspecialchars($contact) ?>" target="_blank" rel="noopener">Liên hệ lấy key</a>
  <a class="back" href="index.php">← Về trang chủ</a>
</div>
</body>
</html>
