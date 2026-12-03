<?php
// 授权心跳接口（v3 机器码协议）：定时上报活性，刷新设备 last_verify_time / bind_ip
// 特性：不绑定新设备、不消耗次数型授权验证次数、不写入验证日志
declare(strict_types=1);

require dirname(__DIR__, 3) . '/core/bootstrap.php';
require dirname(__DIR__, 3) . '/core/Security.php';
require dirname(__DIR__, 3) . '/core/LicenseApi.php';

$ip = client_ip();

if (sec_rate_hit('license_heartbeat', $ip, 240) > 240) {
    license_api_out(429, '请求过于频繁，请稍后再试');
}
if (sec_ip_banned($ip)) {
    license_api_out(403, 'IP 已被封禁');
}

$b = license_api_body();
$appKey = trim((string)($b['appKey'] ?? ''));
if ($appKey === '') {
    license_api_out(400, '缺少参数：appKey', ['result' => 'fail', 'reason' => 'missing_app_key']);
}

$stmt = db()->prepare('SELECT * FROM `app` WHERE `app_key`=? LIMIT 1');
$stmt->execute([$appKey]);
$app = $stmt->fetch();
if (!$app) {
    license_api_out(403, '应用不存在', ['result' => 'fail', 'reason' => 'app_not_found']);
}

$licenseKey = trim((string)($b['licenseKey'] ?? ''));
$domain     = sec_normalize_domain((string)($b['domain'] ?? ''));
$serverIp   = filter_var(trim((string)($b['serverIp'] ?? '')), FILTER_VALIDATE_IP) ? trim((string)($b['serverIp'] ?? '')) : '';
$machineCode = trim((string)($b['deviceCode'] ?? ''));
if (mb_strlen($machineCode) > 128) {
    $machineCode = '';
}
$timestamp  = (int)($b['timestamp'] ?? 0);
$signVer    = strtolower(trim((string)($b['signVersion'] ?? '')));
$sign       = strtolower(trim((string)($b['sign'] ?? '')));

if ($licenseKey === '') {
    license_api_out(400, '缺少参数：licenseKey', ['result' => 'fail', 'reason' => 'missing_license_key']);
}
if ($timestamp <= 0) {
    license_api_out(400, '缺少参数：timestamp', ['result' => 'fail', 'reason' => 'missing_timestamp']);
}
if (!sec_check_timestamp($timestamp, 600)) {
    license_api_out(401, '签名时间戳超出允许窗口（±10 分钟）', ['result' => 'fail', 'reason' => 'timestamp_out_of_window']);
}

if ($signVer === 'v3') {
    if ($machineCode === '') {
        license_api_out(400, '缺少参数：deviceCode（v3 签名必须携带机器码）', ['result' => 'fail', 'reason' => 'missing_device_code']);
    }
    if (!license_api_verify_sign([$appKey, $licenseKey, $domain, $serverIp, $machineCode, (string)$timestamp], (string)$app['app_secret'], $sign, 'v3')) {
        license_api_out(401, '签名校验失败', ['result' => 'fail', 'reason' => 'sign_error']);
    }
} elseif ($signVer === 'v2') {
    if (!license_api_verify_sign([$appKey, $licenseKey, $domain, $serverIp, (string)$timestamp], (string)$app['app_secret'], $sign, 'v2')) {
        license_api_out(401, '签名校验失败', ['result' => 'fail', 'reason' => 'sign_error']);
    }
} else {
    license_api_out(400, '不支持的 signVersion，心跳请使用 v3（机器码绑定）或 v2', ['result' => 'fail', 'reason' => 'sign_version_invalid']);
}

$r = license_api_heartbeat($appKey, $licenseKey, $domain, $serverIp, $machineCode, $ip);

if (!empty($r['ok'])) {
    license_api_out(200, 'heartbeat ok', [
        'result'     => 'pass',
        'appName'    => (string)($r['app']['name'] ?? ''),
        'licenseKey' => $licenseKey,
        'expireAt'   => (string)($r['expireAt'] ?? ''),
        'expireTime' => (int)($r['expireTime'] ?? 0),
        'serverTime' => (int)($r['serverTime'] ?? time()),
        'interval'   => 300,
    ]);
}
license_api_out((int)($r['code'] ?? 403), (string)($r['msg'] ?? '心跳校验失败'), [
    'result' => 'fail',
    'reason' => (string)($r['reason'] ?? 'heartbeat_failed'),
]);
