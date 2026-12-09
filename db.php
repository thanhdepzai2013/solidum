<?php
/**
 * Loi / Storage layer — JSON file + flock (khong can MySQL / SQLite, chay duoc tren moi host PHP 7.4+)
 */
declare(strict_types=1);

final class Store
{
    private static ?Store $inst = null;

    /** @var array<string,mixed> */
    public array $d;

    private string $file;
    private $fp = null;
    private bool $dirty = false;

    private function __construct(string $file)
    {
        $this->file = $file;
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        if (!is_file($file)) {
            @file_put_contents($file, '', LOCK_EX);
            @chmod($file, 0664);
        }
        $this->load();
    }

    public static function get(): Store
    {
        if (self::$inst === null) {
            self::$inst = new Store(__DIR__ . '/data/app.json');
        }
        return self::$inst;
    }

    private function load(): void
    {
        $this->fp = @fopen($this->file, 'c+');
        if ($this->fp === false) {
            // khong mo duoc -> chay memory, khong crash
            $this->d = $this->blank();
            return;
        }
        @flock($this->fp, LOCK_EX);
        $raw = stream_get_contents($this->fp);
        $data = $raw !== '' ? json_decode((string) $raw, true) : null;
        $this->d = is_array($data) ? $data + $this->blank() : $this->blank();
        foreach ($this->blank() as $k => $v) {
            if (!isset($this->d[$k]) || !is_array($this->d[$k])) {
                $this->d[$k] = $v;
            }
        }
        $this->seed();
    }

    private function blank(): array
    {
        return [
            'keys' => [],
            'mods' => [],
            'bindings' => [],
            'activations' => [],
            'settings' => [],
            'rl' => [],
            'seq' => ['mods' => 1, 'bindings' => 1, 'activations' => 1],
        ];
    }

    private function seed(): void
    {
        if (empty($this->d['settings'])) {
            $this->d['settings'] = [
                'brand' => 'SOVEREIGN SOLITUDE',
                'version' => 'v24.2',
                'admin_user' => 'admin',
                'admin_pass' => 'admin123',
                'rate_limit' => '150',
                'auto_bind' => '1',
                'default_days' => '30',
                'contact' => 'https://t.me/your_admin',
            ];
            $this->dirty = true;
        }
        if (empty($this->d['mods'])) {
            $seed = __DIR__ . '/seeds/mods.json';
            if (is_file($seed)) {
                $rows = json_decode((string) file_get_contents($seed), true) ?: [];
                $id = 1;
                foreach ($rows as $r) {
                    $this->d['mods'][(string) $id] = [
                        'id' => $id,
                        'file' => (string) ($r['file'] ?? ''),
                        'name' => (string) ($r['name'] ?? 'Mod'),
                        'icon' => (string) ($r['icon'] ?? 'fa-crosshairs'),
                        'descr' => (string) ($r['desc'] ?? ($r['descr'] ?? '')),
                        'badge' => (string) ($r['badge'] ?? 'SAFE'),
                        'category' => (string) ($r['category'] ?? 'aim'),
                        'image_url' => (string) ($r['image_url'] ?? ''),
                        'server' => (string) ($r['server'] ?? '127.0.0.1'),
                        'port' => (int) ($r['port'] ?? 5560),
                        'notif_title' => (string) ($r['notif_title'] ?? 'XÁC NHẬN KÍCH HOẠT'),
                        'notif_content' => (string) ($r['notif_content'] ?? ''),
                        'sort' => $id,
                        'active' => 1,
                    ];
                    $id++;
                }
                $this->d['seq']['mods'] = $id;
                $this->dirty = true;
            }
        }
    }

    public function nextId(string $table): int
    {
        $n = (int) ($this->d['seq'][$table] ?? 1);
        $this->d['seq'][$table] = $n + 1;
        $this->dirty = true;
        return $n;
    }

    public function touch(): void
    {
        $this->dirty = true;
    }

    public function save(): void
    {
        if (!$this->dirty || $this->fp === false) {
            return;
        }
        $json = json_encode($this->d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return;
        }
        @ftruncate($this->fp, 0);
        @rewind($this->fp);
        @fwrite($this->fp, $json);
        @fflush($this->fp);
        $this->dirty = false;
    }

    public function __destruct()
    {
        $this->save();
        if ($this->fp !== false && is_resource($this->fp)) {
            @flock($this->fp, LOCK_UN);
            @fclose($this->fp);
        }
    }
}

function store(): Store
{
    return Store::get();
}

function now_ts(): int
{
    return time();
}

// ---------- settings ----------
function setting(string $key, string $default = ''): string
{
    $s = store();
    $v = $s->d['settings'][$key] ?? null;
    return $v === null ? $default : (string) $v;
}

function setting_set(string $key, string $value): void
{
    $s = store();
    $s->d['settings'][$key] = $value;
    $s->touch();
}

// ---------- keys ----------
function keys_all(): array
{
    $s = store();
    $rows = array_values($s->d['keys']);
    usort($rows, static fn($a, $b) => ($b['created_at'] ?? 0) <=> ($a['created_at'] ?? 0));
    return $rows;
}

function key_row(string $code): ?array
{
    $s = store();
    return $s->d['keys'][$code] ?? null;
}

function key_put(array $row): void
{
    $s = store();
    $s->d['keys'][$row['key_code']] = $row;
    $s->touch();
}

function key_delete(string $code): void
{
    $s = store();
    unset($s->d['keys'][$code]);
    $s->touch();
}

// ---------- mods ----------
function mods_all(bool $onlyActive = false): array
{
    $s = store();
    $rows = array_values($s->d['mods']);
    if ($onlyActive) {
        $rows = array_values(array_filter($rows, static fn($m) => (int) ($m['active'] ?? 0) === 1));
    }
    usort($rows, static fn($a, $b) => ((int) ($a['sort'] ?? 0)) <=> ((int) ($b['sort'] ?? 0)));
    return $rows;
}

function mod_by_file(string $file): ?array
{
    foreach (store()->d['mods'] as $m) {
        if (($m['file'] ?? '') === $file) {
            return $m;
        }
    }
    return null;
}

function mod_get(int $id): ?array
{
    $s = store();
    return $s->d['mods'][(string) $id] ?? null;
}

function mod_save(array $row): int
{
    $s = store();
    if (empty($row['id'])) {
        $row['id'] = $s->nextId('mods');
        $row['sort'] = 999;
        $row['active'] = 1;
    }
    $s->d['mods'][(string) $row['id']] = $row;
    $s->touch();
    return (int) $row['id'];
}

function mod_delete(int $id): void
{
    $s = store();
    unset($s->d['mods'][(string) $id]);
    $s->touch();
}

// ---------- bindings ----------
function binding_ips_for_key(string $code): array
{
    $s = store();
    $ips = [];
    foreach ($s->d['bindings'] as $b) {
        if (($b['key_code'] ?? '') === $code) {
            $ips[$b['ip']] = true;
        }
    }
    return array_keys($ips);
}

function binding_has(string $code, string $ip): bool
{
    return in_array($ip, binding_ips_for_key($code), true);
}

function binding_add(string $code, string $ip, string $device): void
{
    $s = store();
    $id = $s->nextId('bindings');
    $s->d['bindings'][(string) $id] = [
        'id' => $id,
        'key_code' => $code,
        'ip' => $ip,
        'device' => $device,
        'created_at' => now_ts(),
    ];
    $s->touch();
}

function binding_find_by_ip(string $ip): ?array
{
    $s = store();
    $found = null;
    foreach ($s->d['bindings'] as $b) {
        if (($b['ip'] ?? '') === $ip) {
            $found = $b; // lay cai moi nhat
        }
    }
    return $found;
}

function binding_clear(string $code, string $ip = ''): void
{
    $s = store();
    foreach ($s->d['bindings'] as $id => $b) {
        if (($b['key_code'] ?? '') !== $code) {
            continue;
        }
        if ($ip !== '' && ($b['ip'] ?? '') !== $ip) {
            continue;
        }
        unset($s->d['bindings'][$id]);
    }
    $s->touch();
}

// ---------- activations ----------
function activation_active(string $code, string $ip = ''): ?array
{
    $s = store();
    $out = null;
    foreach ($s->d['activations'] as $a) {
        if (($a['key_code'] ?? '') !== $code || (int) ($a['active'] ?? 0) !== 1) {
            continue;
        }
        if ($ip !== '' && ($a['ip'] ?? '') !== $ip) {
            continue;
        }
        $out = $a;
    }
    return $out;
}

function activation_add(string $code, string $ip, string $device, string $file, string $mod, string $server, int $port): void
{
    $s = store();
    $id = $s->nextId('activations');
    $s->d['activations'][(string) $id] = [
        'id' => $id,
        'key_code' => $code,
        'ip' => $ip,
        'device' => $device,
        'file_name' => $file,
        'mod_type' => $mod,
        'server' => $server,
        'port' => $port,
        'active' => 1,
        'created_at' => now_ts(),
        'removed_at' => 0,
    ];
    $s->touch();
}

function activations_deactivate(string $code, string $file = '', string $ip = ''): void
{
    $s = store();
    foreach ($s->d['activations'] as $id => $a) {
        if (($a['key_code'] ?? '') !== $code || (int) ($a['active'] ?? 0) !== 1) {
            continue;
        }
        if ($file !== '' && ($a['file_name'] ?? '') !== $file) {
            continue;
        }
        if ($ip !== '' && ($a['ip'] ?? '') !== $ip) {
            continue;
        }
        $s->d['activations'][$id]['active'] = 0;
        $s->d['activations'][$id]['removed_at'] = now_ts();
    }
    $s->touch();
}

function activations_all(): array
{
    $s = store();
    $rows = array_values($s->d['activations']);
    usort($rows, static fn($a, $b) => ($b['created_at'] ?? 0) <=> ($a['created_at'] ?? 0));
    return $rows;
}

function activation_delete_by_key(string $code): void
{
    $s = store();
    foreach ($s->d['activations'] as $id => $a) {
        if (($a['key_code'] ?? '') === $code) {
            unset($s->d['activations'][$id]);
        }
    }
    $s->touch();
}

function activation_running_count(): int
{
    $s = store();
    $n = 0;
    foreach ($s->d['activations'] as $a) {
        if ((int) ($a['active'] ?? 0) === 1) {
            $n++;
        }
    }
    return $n;
}

// ---------- rate limit ----------
function rl_hit(string $ip): bool
{
    $s = store();
    $now = now_ts();
    $limit = max(10, (int) setting('rate_limit', '150'));

    $bucket = $s->d['rl'][$ip] ?? [];
    if (!is_array($bucket)) {
        $bucket = [];
    }
    $bucket = array_values(array_filter($bucket, static fn($t) => (int) $t > $now - 60));
    if (count($bucket) >= $limit) {
        $s->d['rl'][$ip] = $bucket;
        return false;
    }
    $bucket[] = $now;
    $s->d['rl'][$ip] = $bucket;

    if (random_int(1, 200) === 1) {
        foreach ($s->d['rl'] as $k => $v) {
            if (!is_array($v) || empty($v) || max(array_map('intval', $v)) < $now - 120) {
                unset($s->d['rl'][$k]);
            }
        }
    }
    $s->touch();
    return true;
}

// ---------- key helpers ----------
function gen_key(string $prefix = 'SOVEREIGN'): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $part = static function (int $n) use ($chars): string {
        $s = '';
        for ($i = 0; $i < $n; $i++) {
            $s .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $s;
    };
    return $prefix . '-' . $part(4) . '-' . $part(4) . '-' . $part(4);
}
