<?php
/**
 * Loi / API backend — giu nguyen contract cua trang goc (v23.php)
 * action: get_aims | check_key | add_ip | remove_ip | check_status | reset_ip | find_key_by_ip | ping
 */
declare(strict_types=1);

require_once __DIR__ . '/db.php';

function api_out(array $data): void
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
    }
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function client_ip(): string
{
    $candidates = [];
    // Cloudflare / reverse proxy headers (uu tien), KHONG tin X-Forwarded-For (de bi gia mao)
    foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP', 'HTTP_TRUE_CLIENT_IP'] as $h) {
        if (!empty($_SERVER[$h])) {
            foreach (explode(',', (string) $_SERVER[$h]) as $part) {
                $candidates[] = trim($part);
            }
        }
    }
    $candidates[] = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

    foreach ($candidates as $ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return $ip;
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function post(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    if (is_array($v)) {
        return '';
    }
    return trim((string) $v);
}

function key_expired(array $row): bool
{
    $exp = (int) ($row['expires_at'] ?? 0);
    return $exp > 0 && $exp <= now_ts();
}

function key_state(array $row): array
{
    if (($row['status'] ?? 'active') !== 'active') {
        return [false, 'KEY đã bị khoá.'];
    }
    if (key_expired($row)) {
        return [false, 'KEY đã hết hạn.'];
    }
    return [true, ''];
}

function activation_payload(array $act): array
{
    return [
        'mod' => (string) $act['mod_type'],
        'aim' => (string) $act['mod_type'],
        'file' => (string) $act['file_name'],
        'server' => (string) $act['server'],
        'port' => (int) $act['port'],
        'ip' => (string) $act['ip'],
    ];
}

function handle_action(string $action): void
{
    $ip = client_ip();
    $device = post('browser_uuid');

    if (!rl_hit($ip)) {
        http_response_code(429);
        api_out(['status' => 'error', 'message' => 'Quá nhiều yêu cầu, thử lại sau 1 phút.']);
    }

    switch ($action) {

        case 'get_aims': {
            $aims = [];
            foreach (mods_all(true) as $m) {
                $aims[] = [
                    'file' => $m['file'],
                    'name' => $m['name'],
                    'icon' => $m['icon'] ?: 'fa-crosshairs',
                    'desc' => $m['descr'],
                    'badge' => $m['badge'],
                    'server' => $m['server'],
                    'port' => (int) $m['port'],
                    'category' => $m['category'],
                    'image_url' => $m['image_url'],
                    'notif_title' => $m['notif_title'],
                    'notif_content' => $m['notif_content'],
                ];
            }
            api_out(['status' => 'success', 'aims' => $aims, 'count' => count($aims)]);
        }

        case 'check_key': {
            $code = strtoupper(post('key_code'));
            if ($code === '') {
                api_out(['status' => 'error', 'message' => 'Vui lòng nhập Key.']);
            }
            $row = key_row($code);
            if (!$row) {
                api_out(['status' => 'error', 'message' => 'Key không tồn tại trên hệ thống.']);
            }
            [$ok, $msg] = key_state($row);
            if (!$ok) {
                api_out(['status' => 'error', 'expired' => key_expired($row), 'message' => $msg]);
            }
            $act = activation_active($code, $ip);
            $resp = [
                'status' => 'success',
                'message' => 'Xác thực thành công.',
                'key_code' => $code,
                'plan' => (string) ($row['plan'] ?? 'free'),
                'expires_at' => (int) ($row['expires_at'] ?? 0),
                'activated' => $act ? true : false,
            ];
            if ($act) {
                $resp['activation_data'] = activation_payload($act);
            }
            api_out($resp);
        }

        case 'add_ip': {
            $code = strtoupper(post('key_code'));
            $file = post('file_name');
            $modName = post('mod_type');

            $row = key_row($code);
            if (!$row) {
                api_out(['status' => 'error', 'message' => 'Key không tồn tại.']);
            }
            [$ok, $msg] = key_state($row);
            if (!$ok) {
                api_out(['status' => 'error', 'expired' => key_expired($row), 'message' => $msg]);
            }
            if ($ip === '') {
                api_out(['status' => 'error', 'message' => 'Không xác định được IP của bạn.']);
            }

            $mod = mod_by_file($file);
            if (!$mod || (int) ($mod['active'] ?? 0) !== 1) {
                api_out(['status' => 'error', 'message' => 'Mod không tồn tại hoặc đã tắt.']);
            }

            if (setting('auto_bind', '1') === '1') {
                if (!binding_has($code, $ip)) {
                    $maxIp = max(1, (int) ($row['max_ip'] ?? 1));
                    if (count(binding_ips_for_key($code)) >= $maxIp) {
                        api_out(['status' => 'error', 'message' => 'KEY này đã gắn với IP khác. Bấm "Xoá IP" để giải phóng trước.']);
                    }
                    binding_add($code, $ip, $device);
                }
            }

            $existing = null;
            foreach (activations_all() as $a) {
                if (($a['key_code'] ?? '') === $code && ($a['ip'] ?? '') === $ip
                    && ($a['file_name'] ?? '') === $file && (int) ($a['active'] ?? 0) === 1) {
                    $existing = $a;
                    break;
                }
            }
            if ($existing) {
                api_out([
                    'status' => 'success',
                    'message' => 'Mod này đang chạy trên IP của bạn.',
                    'server' => (string) $existing['server'],
                    'port' => (int) $existing['port'],
                    'ip' => $ip,
                    'expires_at' => (int) ($row['expires_at'] ?? 0),
                ]);
            }

            activation_add(
                $code,
                $ip,
                $device,
                $file,
                $modName !== '' ? $modName : (string) $mod['name'],
                (string) $mod['server'],
                (int) $mod['port']
            );

            api_out([
                'status' => 'success',
                'message' => 'Kích hoạt thành công.',
                'server' => (string) $mod['server'],
                'port' => (int) $mod['port'],
                'ip' => $ip,
                'expires_at' => (int) ($row['expires_at'] ?? 0),
            ]);
        }

        case 'remove_ip': {
            $code = strtoupper(post('key_code'));
            $file = post('file_name');
            if ($code === '') {
                api_out(['status' => 'error', 'message' => 'Thiếu key.']);
            }
            if ($file === '') {
                activations_deactivate($code, '', $ip);
            } else {
                activations_deactivate($code, $file);
            }
            api_out(['status' => 'success', 'message' => 'Đã ngắt kích hoạt.']);
        }

        case 'check_status': {
            $code = strtoupper(post('key_code'));
            $row = key_row($code);
            if (!$row) {
                api_out(['status' => 'error', 'message' => 'Key không tồn tại.']);
            }
            if (key_expired($row)) {
                api_out(['status' => 'error', 'expired' => true, 'message' => 'KEY đã hết hạn.']);
            }
            if (($row['status'] ?? 'active') !== 'active') {
                api_out(['status' => 'error', 'message' => 'KEY đã bị khoá.']);
            }
            $act = activation_active($code, $ip);
            if (!$act) {
                api_out(['status' => 'success', 'active' => false, 'expires_at' => (int) ($row['expires_at'] ?? 0)]);
            }
            $payload = activation_payload($act);
            $payload['expires_at'] = (int) ($row['expires_at'] ?? 0);
            api_out([
                'status' => 'success',
                'active' => true,
                'expires_at' => (int) ($row['expires_at'] ?? 0),
                'data' => $payload,
            ]);
        }

        case 'reset_ip': {
            $code = strtoupper(post('key_code'));
            if ($code === '') {
                api_out(['status' => 'error', 'message' => 'Thiếu key.']);
            }
            $row = key_row($code);
            if (!$row) {
                api_out(['status' => 'error', 'message' => 'Key không tồn tại.']);
            }
            activations_deactivate($code);
            binding_clear($code, $ip);
            api_out(['status' => 'success', 'message' => 'Đã xoá IP gắn với key.']);
        }

        case 'find_key_by_ip': {
            $target = post('client_ip');
            if ($target === '') {
                $target = $ip;
            }
            if (!filter_var($target, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                api_out(['status' => 'error', 'message' => 'IP không hợp lệ.']);
            }
            $bind = binding_find_by_ip($target);
            if (!$bind) {
                api_out(['status' => 'error', 'message' => 'Không Tìm Thấy KEY CHO IP Này.']);
            }
            $code = (string) $bind['key_code'];
            $row = key_row($code);
            if (!$row) {
                api_out(['status' => 'error', 'message' => 'Không Tìm Thấy KEY CHO IP Này.']);
            }
            [$ok] = key_state($row);
            $act = activation_active($code, $target);
            $resp = [
                'status' => 'success',
                'key_code' => $code,
                'expires_at' => (int) ($row['expires_at'] ?? 0),
                'activated' => $act ? true : false,
                'valid' => $ok,
            ];
            if ($act) {
                $resp['activation_data'] = activation_payload($act);
            }
            api_out($resp);
        }

        case 'my_ip':
            api_out(['status' => 'success', 'ip' => $ip]);

        case 'ping':
            api_out(['status' => 'success', 'time' => now_ts(), 'server_ip' => $ip]);

        default:
            api_out(['status' => 'error', 'message' => 'Action không hợp lệ.']);
    }
}
