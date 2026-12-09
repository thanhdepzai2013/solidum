<?php
/**
 * Sinh file .mobileconfig (web clip) de cai icon ra man hinh chinh iOS
 * Truy cap: mobileconfig.php
 */
declare(strict_types=1);
require_once __DIR__ . '/db.php';

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$base = $scheme . '://' . $host;

$brand = setting('brand', 'SOVEREIGN SOLITUDE');
$uuid1 = strtoupper(bin2hex(random_bytes(16)));
$uuid2 = strtoupper(bin2hex(random_bytes(16)));

$plist = '<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0">
<dict>
    <key>PayloadContent</key>
    <array>
        <dict>
            <key>PayloadType</key>
            <string>com.apple.webClip.managed</string>
            <key>PayloadVersion</key>
            <integer>1</integer>
            <key>PayloadIdentifier</key>
            <string>com.webclip.' . $uuid1 . '</string>
            <key>PayloadUUID</key>
            <string>' . $uuid1 . '</string>
            <key>PayloadDisplayName</key>
            <string>' . htmlspecialchars($brand, ENT_XML1) . '</string>
            <key>URL</key>
            <string>' . htmlspecialchars($base . '/index.php', ENT_XML1) . '</string>
            <key>IsRemovable</key>
            <true/>
            <key>FullScreen</key>
            <true/>
        </dict>
    </array>
    <key>PayloadType</key>
    <string>Configuration</string>
    <key>PayloadVersion</key>
    <integer>1</integer>
    <key>PayloadIdentifier</key>
    <string>com.webclip.profile.' . $uuid2 . '</string>
    <key>PayloadUUID</key>
    <string>' . $uuid2 . '</string>
    <key>PayloadDisplayName</key>
    <string>' . htmlspecialchars($brand, ENT_XML1) . '</string>
    <key>PayloadOrganization</key>
    <string>' . htmlspecialchars($brand, ENT_XML1) . '</string>
    <key>PayloadDescription</key>
    <string>Cai dat icon web app ra man hinh chinh.</string>
</dict>
</plist>';

header('Content-Type: application/x-apple-aspen-config; charset=utf-8');
header('Content-Disposition: attachment; filename="webclip.mobileconfig"');
header('Content-Length: ' . strlen($plist));
echo $plist;
