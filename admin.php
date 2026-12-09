<?php
/**
 * Loi / Admin panel — quan ly key, mod, log kich hoat
 */
declare(strict_types=1);

$sessionDir = __DIR__ . '/data/sessions';
if (!is_dir($sessionDir)) {
    @mkdir($sessionDir, 0775, true);
}
if (is_dir($sessionDir) && is_writable($sessionDir)) {
    @session_save_path($sessionDir);
}
session_start();
require_once __DIR__ . '/db.php';

function h($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function back(string $msg = '', string $tab = 'keys'): void
{
    store()->save();
    $q = 'admin.php?tab=' . urlencode($tab);
    if ($msg !== '') {
        $q .= '&msg=' . urlencode($msg);
    }
    header('Location: ' . $q);
    exit;
}

$adminUser = setting('admin_user', 'admin');
$adminPass = setting('admin_pass', 'admin123');

if (isset($_GET['logout'])) {
    store()->save();
    $_SESSION = [];
    session_destroy();
    header('Location: admin.php');
    exit;
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['do'] ?? '') === 'login') {
    $u = trim((string) ($_POST['u'] ?? ''));
    $p = (string) ($_POST['p'] ?? '');
    if (hash_equals($adminUser, $u) && hash_equals($adminPass, $p)) {
        $_SESSION['admin'] = true;
        back('Đăng nhập thành công.');
    }
    $loginError = 'Sai tài khoản hoặc mật khẩu.';
}

if (empty($_SESSION['admin'])) {
    ?>
<!DOCTYPE html><html lang="vi"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin — <?= h(setting('brand', 'SOVEREIGN')) ?></title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;
font-family:system-ui,-apple-system,'Segoe UI',sans-serif;background:radial-gradient(circle at 20% 10%,#0b1e35,#02050c 60%);color:#e6f3ff}
.box{width:340px;max-width:92vw;background:rgba(9,17,34,.9);border:1px solid rgba(56,189,248,.25);border-radius:18px;padding:28px}
h1{font-size:17px;margin:0 0 20px;letter-spacing:.5px;color:#7dd3fc}
label{display:block;font-size:12px;color:#94a3b8;margin:14px 0 6px}
input{width:100%;padding:11px 13px;border-radius:10px;border:1px solid rgba(125,211,252,.2);background:#040b16;color:#e6f3ff;font-size:14px}
button{width:100%;margin-top:20px;padding:12px;border:0;border-radius:10px;background:linear-gradient(90deg,#0284c7,#06b6d4);color:#fff;font-size:14px;font-weight:700;cursor:pointer}
.err{margin-top:12px;color:#f43f5e;font-size:13px}
.tip{margin-top:16px;font-size:11px;color:#475569;line-height:1.5}
</style></head><body>
<form class="box" method="post">
  <h1>ADMIN CONSOLE</h1>
  <input type="hidden" name="do" value="login">
  <label>Tài khoản</label><input name="u" autocomplete="username" required>
  <label>Mật khẩu</label><input name="p" type="password" autocomplete="current-password" required>
  <button>Đăng nhập</button>
  <?php if ($loginError): ?><div class="err"><?= h($loginError) ?></div><?php endif; ?>
  <div class="tip">Mặc định: admin / admin123 — đổi ngay trong tab Cài đặt.</div>
</form>
</body></html>
    <?php
    exit;
}

$do = (string) ($_POST['do'] ?? '');
if ($do !== '' && $do !== 'login') {
    switch ($do) {

        case 'create_keys': {
            $count = max(1, min(500, (int) ($_POST['count'] ?? 1)));
            $days = (int) ($_POST['days'] ?? 30);
            $plan = ($_POST['plan'] ?? 'free') === 'vip' ? 'vip' : 'free';
            $maxIp = max(1, min(20, (int) ($_POST['max_ip'] ?? 1)));
            $note = trim((string) ($_POST['note'] ?? ''));
            $custom = strtoupper(trim((string) ($_POST['custom_code'] ?? '')));
            $exp = $days > 0 ? now_ts() + $days * 86400 : 0;

            $made = [];
            for ($i = 0; $i < $count; $i++) {
                $code = ($i === 0 && $custom !== '') ? $custom : gen_key();
                if (key_row($code)) {
                    continue;
                }
                key_put([
                    'key_code' => $code,
                    'plan' => $plan,
                    'status' => 'active',
                    'max_ip' => $maxIp,
                    'expires_at' => $exp,
                    'note' => $note,
                    'created_at' => now_ts(),
                ]);
                $made[] = $code;
            }
            $_SESSION['last_keys'] = $made;
            back('Đã tạo ' . count($made) . ' key.');
        }

        case 'key_action': {
            $code = strtoupper(trim((string) ($_POST['code'] ?? '')));
            $act = (string) ($_POST['act'] ?? '');
            $row = $code !== '' ? key_row($code) : null;
            if (!$row) {
                back('Không tìm thấy key.');
            }
            if ($act === 'lock') {
                $row['status'] = 'locked';
                key_put($row);
                back('Đã khoá ' . $code);
            }
            if ($act === 'unlock') {
                $row['status'] = 'active';
                key_put($row);
                back('Đã mở khoá ' . $code);
            }
            if ($act === 'resetip') {
                binding_clear($code);
                activations_deactivate($code);
                back('Đã xoá IP của ' . $code);
            }
            if ($act === 'delete') {
                key_delete($code);
                binding_clear($code);
                activation_delete_by_key($code);
                back('Đã xoá ' . $code);
            }
            if ($act === 'extend') {
                $d = (int) ($_POST['days'] ?? 30);
                $cur = (int) ($row['expires_at'] ?? 0);
                $base = max(now_ts(), $cur);
                $row['expires_at'] = $base + $d * 86400;
                key_put($row);
                back('Đã cộng ' . $d . ' ngày cho ' . $code);
            }
            back('Hành động không hợp lệ.');
        }

        case 'mod_save': {
            $id = (int) ($_POST['id'] ?? 0);
            $row = [
                'id' => $id,
                'file' => trim((string) ($_POST['file'] ?? '')),
                'name' => trim((string) ($_POST['name'] ?? '')),
                'icon' => trim((string) ($_POST['icon'] ?? 'fa-crosshairs')),
                'descr' => trim((string) ($_POST['descr'] ?? '')),
                'badge' => trim((string) ($_POST['badge'] ?? 'SAFE')),
                'category' => trim((string) ($_POST['category'] ?? 'aim')),
                'image_url' => trim((string) ($_POST['image_url'] ?? '')),
                'server' => trim((string) ($_POST['server'] ?? '127.0.0.1')),
                'port' => (int) ($_POST['port'] ?? 5560),
                'notif_title' => trim((string) ($_POST['notif_title'] ?? '')),
                'notif_content' => trim((string) ($_POST['notif_content'] ?? '')),
            ];
            if ($row['file'] === '' || $row['name'] === '') {
                back('File và tên mod không được trống.', 'mods');
            }
            if ($id > 0) {
                $old = mod_get($id);
                if ($old) {
                    $row['sort'] = $old['sort'];
                    $row['active'] = $old['active'];
                }
            }
            mod_save($row);
            back($id > 0 ? 'Đã cập nhật mod.' : 'Đã thêm mod.', 'mods');
        }

        case 'mod_toggle': {
            $id = (int) ($_POST['id'] ?? 0);
            $m = mod_get($id);
            if ($m) {
                $m['active'] = ((int) $m['active'] === 1) ? 0 : 1;
                mod_save($m);
            }
            back('Đã đổi trạng thái mod.', 'mods');
        }

        case 'mod_delete': {
            mod_delete((int) ($_POST['id'] ?? 0));
            back('Đã xoá mod.', 'mods');
        }

        case 'settings': {
            $newUser = trim((string) ($_POST['admin_user'] ?? 'admin'));
            $newPass = (string) ($_POST['admin_pass'] ?? '');
            setting_set('brand', trim((string) ($_POST['brand'] ?? 'SOVEREIGN SOLITUDE')));
            setting_set('version', trim((string) ($_POST['version'] ?? 'v24.2')));
            setting_set('rate_limit', (string) max(10, (int) ($_POST['rate_limit'] ?? 150)));
            setting_set('auto_bind', ($_POST['auto_bind'] ?? '1') === '1' ? '1' : '0');
            setting_set('default_days', (string) max(0, (int) ($_POST['default_days'] ?? 30)));
            setting_set('contact', trim((string) ($_POST['contact'] ?? '')));
            if ($newUser !== '') {
                setting_set('admin_user', $newUser);
            }
            if ($newPass !== '') {
                setting_set('admin_pass', $newPass);
            }
            back('Đã lưu cài đặt.', 'settings');
        }
    }
}

// ===== data for view =====
$tab = (string) ($_GET['tab'] ?? 'keys');
$msg = (string) ($_GET['msg'] ?? '');

$allKeys = keys_all();
$activeKeys = 0;
foreach ($allKeys as $k) {
    if (($k['status'] ?? 'active') === 'active' && !( (int) ($k['expires_at'] ?? 0) > 0 && (int) $k['expires_at'] <= now_ts() )) {
        $activeKeys++;
    }
}
$stats = [
    'keys' => count($allKeys),
    'active' => $activeKeys,
    'running' => activation_running_count(),
    'mods' => count(mods_all(true)),
];

$search = trim((string) ($_GET['q'] ?? ''));
if ($tab === 'keys') {
    $keys = $allKeys;
    if ($search !== '') {
        $needle = strtoupper($search);
        $keys = array_values(array_filter($keys, static fn($k) => strpos($k['key_code'], $needle) !== false));
    }
    $keys = array_slice($keys, 0, 300);
    $bind = [];
    foreach ($keys as $k) {
        $bind[$k['key_code']] = binding_ips_for_key($k['key_code']);
    }
}

if ($tab === 'mods') {
    $mods = mods_all();
}

if ($tab === 'acts') {
    $acts = array_slice(activations_all(), 0, 200);
}

$editMod = null;
if ($tab === 'mods' && isset($_GET['edit'])) {
    $editMod = mod_get((int) $_GET['edit']);
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin — <?= h(setting('brand', 'SOVEREIGN')) ?></title>
<style>
*{box-sizing:border-box}
body{margin:0;font-family:system-ui,-apple-system,'Segoe UI',sans-serif;background:#02050c;color:#dbeafe}
a{color:#7dd3fc;text-decoration:none}
.top{display:flex;align-items:center;gap:14px;padding:14px 20px;border-bottom:1px solid rgba(56,189,248,.15);background:#040b16;flex-wrap:wrap}
.top h1{font-size:15px;margin:0;letter-spacing:1px;color:#7dd3fc}
.top .sp{flex:1}
.wrap{max-width:1200px;margin:0 auto;padding:20px}
.tabs{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:18px}
.tabs a{padding:9px 16px;border-radius:10px;background:#081020;border:1px solid rgba(56,189,248,.15);font-size:13px}
.tabs a.on{background:linear-gradient(90deg,#0284c7,#0891b2);border-color:transparent;color:#fff;font-weight:700}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:20px}
.card{background:#081020;border:1px solid rgba(56,189,248,.13);border-radius:14px;padding:16px}
.card b{display:block;font-size:24px;color:#38bdf8}
.card span{font-size:12px;color:#64748b}
.panel{background:#081020;border:1px solid rgba(56,189,248,.13);border-radius:14px;padding:18px;margin-bottom:18px}
.panel h2{font-size:14px;margin:0 0 14px;color:#7dd3fc;letter-spacing:.6px}
label{display:block;font-size:12px;color:#94a3b8;margin:10px 0 5px}
input,select,textarea{width:100%;padding:9px 11px;border-radius:9px;border:1px solid rgba(125,211,252,.18);background:#040b16;color:#e6f3ff;font-size:13px;font-family:inherit}
.row{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
button{padding:10px 18px;border:0;border-radius:9px;background:linear-gradient(90deg,#0284c7,#06b6d4);color:#fff;font-weight:700;font-size:13px;cursor:pointer}
button.gray{background:#1e293b}
button.red{background:#9f1239}
button.mini{padding:5px 9px;font-size:11px;font-weight:600}
table{width:100%;border-collapse:collapse;font-size:12.5px}
th,td{text-align:left;padding:9px 8px;border-bottom:1px solid rgba(148,163,184,.1);vertical-align:middle}
th{color:#64748b;font-weight:600;font-size:11px;text-transform:uppercase;letter-spacing:.5px}
code{font-family:ui-monospace,Menlo,monospace;color:#7dd3fc;font-size:12px}
.ok{padding:10px 14px;border-radius:10px;background:rgba(34,197,94,.12);border:1px solid rgba(34,197,94,.3);color:#4ade80;font-size:13px;margin-bottom:16px}
.bad{color:#f43f5e}.warn{color:#fbbf24}.dim{color:#64748b}
.scroll{overflow-x:auto}
@media(max-width:640px){.wrap{padding:14px}}
</style>
</head>
<body>
<div class="top">
  <h1>ADMIN CONSOLE · <?= h(setting('brand', 'SOVEREIGN')) ?></h1>
  <div class="sp"></div>
  <a href="index.php" target="_blank">Xem trang chủ ↗</a>
  <a href="admin.php?logout=1">Đăng xuất</a>
</div>
<div class="wrap">

<?php if ($msg !== ''): ?><div class="ok"><?= h($msg) ?></div><?php endif; ?>

<div class="grid">
  <div class="card"><b><?= $stats['keys'] ?></b><span>Tổng key</span></div>
  <div class="card"><b><?= $stats['active'] ?></b><span>Key còn hiệu lực</span></div>
  <div class="card"><b><?= $stats['running'] ?></b><span>Mod đang chạy</span></div>
  <div class="card"><b><?= $stats['mods'] ?></b><span>Mod bật</span></div>
</div>

<div class="tabs">
  <a class="<?= $tab === 'keys' ? 'on' : '' ?>" href="admin.php?tab=keys">Key</a>
  <a class="<?= $tab === 'mods' ? 'on' : '' ?>" href="admin.php?tab=mods">Mod</a>
  <a class="<?= $tab === 'acts' ? 'on' : '' ?>" href="admin.php?tab=acts">Log kích hoạt</a>
  <a class="<?= $tab === 'settings' ? 'on' : '' ?>" href="admin.php?tab=settings">Cài đặt</a>
</div>

<?php if ($tab === 'keys'): ?>

  <?php if (!empty($_SESSION['last_keys'])): ?>
    <div class="panel">
      <h2>KEY VỪA TẠO</h2>
      <div class="scroll"><table>
      <?php foreach ($_SESSION['last_keys'] as $k): ?>
        <tr><td><code><?= h($k) ?></code></td></tr>
      <?php endforeach; ?>
      </table></div>
    </div>
    <?php unset($_SESSION['last_keys']); endif; ?>

  <div class="panel">
    <h2>TẠO KEY</h2>
    <form method="post">
      <input type="hidden" name="do" value="create_keys">
      <div class="row">
        <div><label>Số lượng</label><input name="count" type="number" value="1" min="1" max="500"></div>
        <div><label>Số ngày (0 = vĩnh viễn)</label><input name="days" type="number" value="<?= h(setting('default_days', '30')) ?>" min="0"></div>
        <div><label>Gói</label><select name="plan"><option value="free">Free</option><option value="vip">VIP</option></select></div>
        <div><label>Số IP / key</label><input name="max_ip" type="number" value="1" min="1" max="20"></div>
        <div><label>Key tuỳ chỉnh (trống = tự sinh)</label><input name="custom_code" placeholder="SOVEREIGN-XXXX-XXXX-XXXX"></div>
        <div><label>Ghi chú</label><input name="note" placeholder="khách A..."></div>
      </div>
      <div style="margin-top:14px"><button>Tạo key</button></div>
    </form>
  </div>

  <div class="panel">
    <h2>DANH SÁCH KEY</h2>
    <form method="get" style="display:flex;gap:10px;margin-bottom:12px">
      <input type="hidden" name="tab" value="keys">
      <input name="q" value="<?= h($search) ?>" placeholder="Tìm key...">
      <button class="gray" style="white-space:nowrap">Tìm</button>
    </form>
    <div class="scroll"><table>
      <tr><th>Key</th><th>Gói</th><th>Hết hạn</th><th>IP đã gắn</th><th>Trạng thái</th><th>Ghi chú</th><th></th></tr>
      <?php foreach ($keys as $k):
          $exp = (int) ($k['expires_at'] ?? 0);
          $expired = $exp > 0 && $exp <= now_ts();
          $ips = $bind[$k['key_code']] ?? [];
      ?>
      <tr>
        <td><code><?= h($k['key_code']) ?></code></td>
        <td><?= h($k['plan'] ?? 'free') ?></td>
        <td class="<?= $expired ? 'bad' : 'dim' ?>"><?= $exp > 0 ? h(date('d/m/Y H:i', $exp)) : '∞' ?></td>
        <td class="dim"><?= $ips ? h(implode(', ', $ips)) : '—' ?></td>
        <td>
          <?php if (($k['status'] ?? 'active') !== 'active'): ?><span class="bad">Đã khoá</span>
          <?php elseif ($expired): ?><span class="bad">Hết hạn</span>
          <?php else: ?><span style="color:#4ade80">Hoạt động</span><?php endif; ?>
        </td>
        <td class="dim"><?= h($k['note'] ?? '') ?></td>
        <td style="white-space:nowrap">
          <form method="post" style="display:inline">
            <input type="hidden" name="do" value="key_action">
            <input type="hidden" name="code" value="<?= h($k['key_code']) ?>">
            <input type="hidden" name="act" value="<?= ($k['status'] ?? 'active') === 'active' ? 'lock' : 'unlock' ?>">
            <button class="mini gray"><?= ($k['status'] ?? 'active') === 'active' ? 'Khoá' : 'Mở' ?></button>
          </form>
          <form method="post" style="display:inline">
            <input type="hidden" name="do" value="key_action">
            <input type="hidden" name="code" value="<?= h($k['key_code']) ?>">
            <input type="hidden" name="act" value="extend">
            <input type="hidden" name="days" value="30">
            <button class="mini gray">+30d</button>
          </form>
          <form method="post" style="display:inline">
            <input type="hidden" name="do" value="key_action">
            <input type="hidden" name="code" value="<?= h($k['key_code']) ?>">
            <input type="hidden" name="act" value="resetip">
            <button class="mini gray">Xoá IP</button>
          </form>
          <form method="post" style="display:inline" onsubmit="return confirm('Xoá key này?')">
            <input type="hidden" name="do" value="key_action">
            <input type="hidden" name="code" value="<?= h($k['key_code']) ?>">
            <input type="hidden" name="act" value="delete">
            <button class="mini red">Xoá</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$keys): ?><tr><td colspan="7" class="dim">Chưa có key nào.</td></tr><?php endif; ?>
    </table></div>
  </div>

<?php elseif ($tab === 'mods'): ?>

  <div class="panel">
    <h2><?= $editMod ? 'SỬA MOD #' . (int) $editMod['id'] : 'THÊM MOD' ?></h2>
    <form method="post">
      <input type="hidden" name="do" value="mod_save">
      <input type="hidden" name="id" value="<?= $editMod ? (int) $editMod['id'] : 0 ?>">
      <div class="row">
        <div><label>File</label><input name="file" value="<?= h($editMod['file'] ?? '') ?>" placeholder="aim_dragon2.txt"></div>
        <div><label>Tên hiển thị</label><input name="name" value="<?= h($editMod['name'] ?? '') ?>" placeholder="Aim Drag On 2.0"></div>
        <div><label>Nhóm</label>
          <select name="category">
            <?php foreach (['aim' => 'Aim', 'aim_log_ss' => 'Log SS', 'chams' => 'Chams', 'mod_skin' => 'Skin', 'mod_sung' => 'Súng'] as $cv => $cl): ?>
              <option value="<?= $cv ?>" <?= (($editMod['category'] ?? 'aim') === $cv) ? 'selected' : '' ?>><?= $cl ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label>Badge</label><input name="badge" value="<?= h($editMod['badge'] ?? 'SAFE') ?>"></div>
        <div><label>Icon (fontawesome)</label><input name="icon" value="<?= h($editMod['icon'] ?? 'fa-crosshairs') ?>"></div>
        <div><label>Ảnh (URL, có thể trống)</label><input name="image_url" value="<?= h($editMod['image_url'] ?? '') ?>"></div>
        <div><label>Server</label><input name="server" value="<?= h($editMod['server'] ?? '127.0.0.1') ?>"></div>
        <div><label>Port</label><input name="port" type="number" value="<?= h($editMod['port'] ?? 5560) ?>"></div>
      </div>
      <label>Mô tả</label><input name="descr" value="<?= h($editMod['descr'] ?? '') ?>">
      <div class="row">
        <div><label>Tiêu đề popup</label><input name="notif_title" value="<?= h($editMod['notif_title'] ?? 'XÁC NHẬN KÍCH HOẠT') ?>"></div>
        <div><label>Nội dung popup</label><input name="notif_content" value="<?= h($editMod['notif_content'] ?? '') ?>"></div>
      </div>
      <div style="margin-top:14px"><button><?= $editMod ? 'Lưu' : 'Thêm mod' ?></button>
      <?php if ($editMod): ?><a href="admin.php?tab=mods" style="margin-left:12px;font-size:13px">Huỷ</a><?php endif; ?></div>
    </form>
  </div>

  <div class="panel">
    <h2>DANH SÁCH MOD</h2>
    <div class="scroll"><table>
      <tr><th>ID</th><th>File</th><th>Tên</th><th>Nhóm</th><th>Server</th><th>Port</th><th>Bật</th><th></th></tr>
      <?php foreach ($mods as $m): ?>
      <tr>
        <td class="dim"><?= (int) $m['id'] ?></td>
        <td><code><?= h($m['file']) ?></code></td>
        <td><?= h($m['name']) ?></td>
        <td class="dim"><?= h($m['category']) ?></td>
        <td class="dim"><?= h($m['server']) ?></td>
        <td class="dim"><?= (int) $m['port'] ?></td>
        <td><?= (int) $m['active'] === 1 ? '<span style="color:#4ade80">ON</span>' : '<span class="bad">OFF</span>' ?></td>
        <td style="white-space:nowrap">
          <a href="admin.php?tab=mods&edit=<?= (int) $m['id'] ?>" style="padding:5px 9px;background:#1e293b;border-radius:9px;color:#cbd5e1;font-size:11px">Sửa</a>
          <form method="post" style="display:inline">
            <input type="hidden" name="do" value="mod_toggle"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
            <button class="mini gray">Bật/Tắt</button>
          </form>
          <form method="post" style="display:inline" onsubmit="return confirm('Xoá mod này?')">
            <input type="hidden" name="do" value="mod_delete"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
            <button class="mini red">Xoá</button>
          </form>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$mods): ?><tr><td colspan="8" class="dim">Chưa có mod nào.</td></tr><?php endif; ?>
    </table></div>
  </div>

<?php elseif ($tab === 'acts'): ?>

  <div class="panel">
    <h2>LOG KÍCH HOẠT (200 gần nhất)</h2>
    <div class="scroll"><table>
      <tr><th>#</th><th>Key</th><th>IP</th><th>Mod</th><th>Server</th><th>Port</th><th>Trạng thái</th><th>Thời gian</th></tr>
      <?php foreach ($acts as $a): ?>
      <tr>
        <td class="dim"><?= (int) $a['id'] ?></td>
        <td><code><?= h($a['key_code']) ?></code></td>
        <td class="dim"><?= h($a['ip']) ?></td>
        <td><?= h($a['mod_type']) ?></td>
        <td class="dim"><?= h($a['server']) ?></td>
        <td class="dim"><?= (int) $a['port'] ?></td>
        <td><?= (int) $a['active'] === 1 ? '<span style="color:#4ade80">Đang chạy</span>' : '<span class="dim">Đã ngắt</span>' ?></td>
        <td class="dim"><?= h(date('d/m/Y H:i:s', (int) $a['created_at'])) ?></td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$acts): ?><tr><td colspan="8" class="dim">Chưa có log.</td></tr><?php endif; ?>
    </table></div>
  </div>

<?php else: ?>

  <div class="panel">
    <h2>CÀI ĐẶT</h2>
    <form method="post">
      <input type="hidden" name="do" value="settings">
      <div class="row">
        <div><label>Tên hiển thị</label><input name="brand" value="<?= h(setting('brand', 'SOVEREIGN SOLITUDE')) ?>"></div>
        <div><label>Version hiển thị</label><input name="version" value="<?= h(setting('version', 'v24.2')) ?>"></div>
        <div><label>Rate limit (request/phút/IP)</label><input name="rate_limit" type="number" value="<?= h(setting('rate_limit', '150')) ?>"></div>
        <div><label>Gắn IP tự động</label>
          <select name="auto_bind">
            <option value="1" <?= setting('auto_bind', '1') === '1' ? 'selected' : '' ?>>Bật (1 key = 1 IP)</option>
            <option value="0" <?= setting('auto_bind', '1') === '0' ? 'selected' : '' ?>>Tắt (không giới hạn IP)</option>
          </select>
        </div>
        <div><label>Số ngày mặc định khi tạo key</label><input name="default_days" type="number" value="<?= h(setting('default_days', '30')) ?>"></div>
        <div><label>Link liên hệ (trang Lấy Key)</label><input name="contact" value="<?= h(setting('contact', '')) ?>"></div>
        <div><label>Tài khoản admin</label><input name="admin_user" value="<?= h(setting('admin_user', 'admin')) ?>"></div>
        <div><label>Mật khẩu mới (trống = giữ nguyên)</label><input name="admin_pass" type="password" placeholder="••••••"></div>
      </div>
      <div style="margin-top:14px"><button>Lưu cài đặt</button></div>
    </form>
  </div>

<?php endif; ?>

</div>
</body>
</html>
