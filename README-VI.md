# SOVEREIGN SOLITUDE — Bản clone (PHP + JSON, chạy thật)

Bản dựng lại **y hệt giao diện + toàn bộ logic** của trang `solitude/v23.php`, nhưng backend là của bạn: tự tạo key, tự quản lý thiết bị/IP, tự cấu hình server/port cho từng mod.

Không cần MySQL, không cần SQLite — dữ liệu lưu trong `data/app.json` (khoá file bằng flock). Ném lên host PHP 7.4+ là chạy.

---

## 1. Cài đặt (2 phút)

1. Upload **toàn bộ thư mục** này lên host (ví dụ vào `/public_html/solitude/`).
2. Phân quyền ghi cho thư mục `data/`:
   ```
   chmod -R 775 data
   ```
   (nếu host dùng owner khác, `chown` thư mục `data` về user của PHP)
3. Mở `https://domain-cua-ban/solitude/index.php` → thấy đúng giao diện.
4. Mở `https://domain-cua-ban/solitude/admin.php` → đăng nhập:
   - user: `admin`
   - pass: `admin123`
   → **Đổi ngay** ở tab **Cài đặt**.

Không cần cron, không cần composer. Apache là chạy được luôn (file `.htaccess` đã chặn truy cập `data/`). Nginx thì thêm 1 dòng:
```
location ~* /(data|seeds)/ { deny all; }
```

---

## 2. Cấu trúc

| File | Chức năng |
|---|---|
| `index.php` | Trang chủ: render UI + nhận toàn bộ request API (`action=...`) |
| `api.php` | Xử lý 8 action: `get_aims`, `check_key`, `add_ip`, `remove_ip`, `check_status`, `reset_ip`, `find_key_by_ip`, `my_ip` |
| `db.php` | Lớp lưu trữ JSON + khoá file, sinh key, rate limit |
| `admin.php` | Trang quản trị: tạo key, khoá/mở, cộng hạn, xoá IP, quản lý mod, log, cài đặt |
| `key.php` | Trang "Lấy Key" (link liên hệ admin) |
| `mobileconfig.php` | Sinh file `.mobileconfig` (web clip) để cài icon ra màn hình chính iOS |
| `ui.html` | Toàn bộ giao diện gốc (giữ nguyên 100%) |
| `seeds/mods.json` | Danh sách mod mặc định (nạp lần đầu) |
| `assets/` | Logo + icon game |
| `data/app.json` | Database (tự tạo khi chạy lần đầu) |

---

## 3. Cách dùng hằng ngày

### Tạo key
`admin.php` → tab **Key** → nhập số lượng / số ngày / số IP → **Tạo key**.
Key sinh tự động dạng `SOVEREIGN-XXXX-XXXX-XXXX` (hoặc nhập key tuỳ chỉnh).

### Quản lý key
Mỗi dòng có 4 nút:
- **Khoá / Mở** — chặn key mà không xoá
- **+30d** — cộng 30 ngày
- **Xoá IP** — giải phóng IP đang gắn (dùng khi khách đổi mạng)
- **Xoá** — xoá hẳn key + log

### Thêm / sửa mod
`admin.php` → tab **Mod** → điền: file (vd `aim_dragon2.txt`), tên hiển thị, nhóm (Aim / Log SS / Chams / Skin / Súng), **server** + **port** (cái này chính là thông tin khách nhận được khi kích hoạt), badge, popup xác nhận.

---

## 4. Luồng chạy của khách (giống hệt bản gốc)

```
1. Xác thực   → nhập key  → check_key
2. Chọn game  → Free Fire VN
3. Chọn mod   → danh sách lấy từ get_aims
4. Kích hoạt  → add_ip  → server trả  { server, port, ip, expires_at }
                → trang hiện SERVER HOST + PORT + đếm ngược hạn
```

- Key hết hạn → trang tự ngắt mod, báo "Key đã hết hạn".
- Bấm **Xoá IP / Reset** → gỡ IP gắn với key (`reset_ip`).
- **Tìm Key (theo IP hiện tại)** → `find_key_by_ip`.

---

## 5. API (giữ nguyên contract của bản gốc)

Mọi request: `POST /index.php` (form-data), trả JSON.

| action | tham số | trả về |
|---|---|---|
| `get_aims` | `game_type` | `{status, aims:[{file,name,icon,desc,badge,server,port,category,image_url,notif_title,notif_content}]}` |
| `check_key` | `key_code`, `browser_uuid`, `client_ip` | `{status, message, key_code, plan, expires_at, activated, activation_data?}` |
| `add_ip` | `key_code`, `file_name`, `mod_type`, `browser_uuid`, `client_ip` | `{status, server, port, ip, expires_at}` |
| `remove_ip` | `key_code`, `file_name` | `{status}` |
| `check_status` | `key_code`, `file_name`, `browser_uuid` | `{status, active, data:{mod,file,server,port,ip,expires_at}}` |
| `reset_ip` | `key_code`, `client_ip` | `{status}` |
| `find_key_by_ip` | `client_ip` | `{status, key_code, activated, activation_data}` |
| `my_ip` | — | `{status, ip}` |

`expires_at` = **unix timestamp (giây)** — đúng như frontend đang đọc.

---

## 6. Những chỗ mình làm chắc hơn bản gốc

| Điểm | Bản gốc | Bản này |
|---|---|---|
| IP của khách | tin `client_ip` client gửi lên | lấy từ server (CF-Connecting-IP / X-Real-IP / REMOTE_ADDR), **không tin X-Forwarded-For** |
| Chống spam | không thấy | rate limit theo IP (mặc định 150 req/phút, đổi trong Cài đặt) |
| Dữ liệu | — | file JSON khoá bằng `flock`, chặn truy cập qua web |
| Quản trị | — | panel đầy đủ: key, hạn, IP, mod, log, cài đặt |

`find_key_by_ip` vẫn cho tra theo IP (giữ đúng hành vi trang gốc) — nếu bạn muốn tắt hẳn để người ngoài không dò được key của khách, nói mình một tiếng, mình thêm cờ bật/tắt trong Cài đặt.

---

## 7. Đổi thương hiệu / link

- Tên + version hiển thị: tab **Cài đặt**.
- Logo: thay `assets/hq.jpg` (avatar) và `assets/free.jpg` (icon game).
- Link Telegram / Discord trong popup chào mừng: sửa trực tiếp trong `ui.html` (tìm `t.me/`).
- Link nút "Lấy Key": sửa `key.php` hoặc ô **Link liên hệ** trong Cài đặt.

---

## 8. Lưu ý

- Đây là bản dựng lại để **bạn tự vận hành**, không phải bản sao dữ liệu của trang kia — key, mod, server/port đều do bạn nhập.
- Server/port trong danh sách mod là **thông tin bạn trả cho khách**; mod thật (file `.txt`, proxy) vẫn phải do bạn tự dựng.
- Sao lưu: copy file `data/app.json` là đủ (toàn bộ key + log nằm trong đó).
