<?php
// 内置 WAF 防护模块：常见攻击特征检测 → 记录 → 拦截 / 观察 → 自动封禁
// 设计原则：
//   1. 零依赖、零配置即可用：默认开启「拦截模式」，规则按分组可单独开关；
//   2. 只做「高置信度」特征匹配，宁可漏报不误报，密码 / 富文本 / 密钥类字段默认不参与匹配；
//   3. 命中后先落库（waf_log）再阻断，日志写入失败不影响拦截；
//   4. 支持 IP 白名单、路径白名单、同 IP 高频命中自动封禁。
declare(strict_types=1);

// 日志中保存的 payload 最大长度
const WAF_PAYLOAD_MAX = 480;

/**
 * 读取 WAF 配置（带进程内缓存，避免重复查库）
 */
function waf_cfg(string $key, string $default = ''): string
{
    static $cache = [];
    if (array_key_exists($key, $cache)) {
        return $cache[$key];
    }
    $val = $default;
    try {
        if (function_exists('cfg')) {
            $val = cfg($key, $default);
        }
    } catch (Throwable $ex) {
        $val = $default;
    }
    if ($val === '') {
        $val = $default;
    }
    return $cache[$key] = (string)$val;
}

function waf_enabled(): bool
{
    return waf_cfg('waf_enabled', '1') === '1';
}

/** 防护模式：block=命中即拦截，log=仅记录（观察模式） */
function waf_mode(): string
{
    $mode = waf_cfg('waf_mode', 'block');
    return $mode === 'log' ? 'log' : 'block';
}

/**
 * 规则表：group 分组用于后台单独开关，target 指定扫描对象
 *   param  = GET / POST / COOKIE 的字符串值
 *   uri    = 请求路径（不含域名）
 *   header = User-Agent / Referer
 *   file   = 上传文件名
 * pattern 使用 /.../i 形式，均要求「强特征」，避免正常文本误伤
 */
function waf_rules(): array
{
    static $rules = null;
    if ($rules !== null) {
        return $rules;
    }
    $rules = [
        // ---------- SQL 注入 ----------
        ['group' => 'sqli', 'id' => 'sqli_union',      'name' => 'SQL 注入（UNION 联合查询）', 'target' => 'param', 'pattern' => '/\bunion\b[\s\/*+(]+(?:all\b[\s\/*+(]+)?\bselect\b/i'],
        ['group' => 'sqli', 'id' => 'sqli_bool',       'name' => 'SQL 注入（布尔盲注）',       'target' => 'param', 'pattern' => '/(?:\'|"|\))\s*(?:or|and)\s+(?:\'|"|\d)[^\s]{0,6}=[^\s]{0,6}/i'],
        ['group' => 'sqli', 'id' => 'sqli_tautology',  'name' => 'SQL 注入（恒真条件）',       'target' => 'param', 'pattern' => '/\b(?:or|and)\b\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+/i'],
        ['group' => 'sqli', 'id' => 'sqli_time',       'name' => 'SQL 注入（时间盲注）',       'target' => 'param', 'pattern' => '/\b(?:sleep|benchmark|pg_sleep|waitfor\s+delay)\s*\(/i'],
        ['group' => 'sqli', 'id' => 'sqli_meta',       'name' => 'SQL 注入（元数据探测）',     'target' => 'param', 'pattern' => '/\b(?:information_schema|mysql\.user|sys\.sysobjects|xp_cmdshell|sp_executesql)\b/i'],
        ['group' => 'sqli', 'id' => 'sqli_file',       'name' => 'SQL 注入（文件读写）',       'target' => 'param', 'pattern' => '/\b(?:into\s+outfile|into\s+dumpfile|load_file\s*\()/i'],
        ['group' => 'sqli', 'id' => 'sqli_stack',      'name' => 'SQL 注入（堆叠语句）',       'target' => 'param', 'pattern' => '/;\s*(?:drop|truncate|delete\s+from|update\s+\w+\s+set|insert\s+into)\b/i'],
        ['group' => 'sqli', 'id' => 'sqli_comment',    'name' => 'SQL 注入（内联注释绕过）',   'target' => 'param', 'pattern' => '/\/\*!\d{3,5}/'],

        // ---------- XSS ----------
        ['group' => 'xss', 'id' => 'xss_script',   'name' => 'XSS（script 标签）',        'target' => 'param', 'pattern' => '/<\s*\/?\s*script\b/i'],
        ['group' => 'xss', 'id' => 'xss_frame',    'name' => 'XSS（iframe / frame）',     'target' => 'param', 'pattern' => '/<\s*\/?\s*(?:iframe|frameset|object|embed)\b/i'],
        ['group' => 'xss', 'id' => 'xss_handler',  'name' => 'XSS（事件属性注入）',       'target' => 'param', 'pattern' => '/\bon(?:error|load|click|mouse\w+|focus|blur|submit|toggle|animationstart)\s*=/i'],
        ['group' => 'xss', 'id' => 'xss_js',       'name' => 'XSS（伪协议 / JS 执行）',   'target' => 'param', 'pattern' => '/(?:javascript|vbscript)\s*:|document\s*\.\s*(?:cookie|domain|location)|window\s*\.\s*location/i'],
        ['group' => 'xss', 'id' => 'xss_svg',      'name' => 'XSS（SVG / MathML 载荷）',  'target' => 'param', 'pattern' => '/<\s*(?:svg|math)\b[^>]{0,200}on\w+\s*=/i'],
        ['group' => 'xss', 'id' => 'xss_escape',   'name' => 'XSS（编码绕过）',           'target' => 'param', 'pattern' => '/(?:&#x?0*6[0-9a-f]|&#x?0*3[0-9a-f]|u003c(?:script|img|svg|iframe)|%3c(?:script|img|svg))/i'],

        // ---------- 路径穿越 / 文件包含 ----------
        ['group' => 'lfi', 'id' => 'lfi_traversal', 'name' => '目录穿越（../）',           'target' => 'param', 'pattern' => '/(?:\.\.[\/\\\\]){2,}|%2e%2e(?:%2f|%5c)|%252e%252e/i'],
        ['group' => 'lfi', 'id' => 'lfi_system',    'name' => '敏感系统文件读取',          'target' => 'param', 'pattern' => '/(?:^|[\s\'"=])\/(?:etc\/(?:passwd|shadow|group|hosts)|proc\/self\/environ|var\/log\/)/i'],
        ['group' => 'lfi', 'id' => 'lfi_wrapper',   'name' => '危险协议封装器',            'target' => 'param', 'pattern' => '/\b(?:php|phar|data|file|expect|zip|glob|compress\.zlib):\/\//i'],

        // ---------- 命令执行 ----------
        ['group' => 'rce', 'id' => 'rce_func',   'name' => '命令执行函数调用', 'target' => 'param', 'pattern' => '/\b(?:system|exec|shell_exec|passthru|popen|proc_open|pcntl_exec|assert)\s*\(\s*[^)\s]{1,80}\)/i'],
        ['group' => 'rce', 'id' => 'rce_shell',  'name' => 'Shell 命令注入',   'target' => 'param', 'pattern' => '/(?:\|\||&&|;)\s*(?:wget|curl|nc|bash|sh|powershell|cmd)\b|\/bin\/(?:ba|z)?sh\b/i'],
        ['group' => 'rce', 'id' => 'rce_jndi',   'name' => 'JNDI / 表达式注入', 'target' => 'param', 'pattern' => '/\$\{(?:jndi|java|sys|env|lower|upper):/i'],

        // ---------- 扫描器 / 恶意 UA ----------
        ['group' => 'scanner', 'id' => 'scan_ua', 'name' => '自动化扫描器', 'target' => 'header', 'pattern' => '/(?:sqlmap|nikto|nmap|masscan|acunetix|netsparker|appscan|w3af|dirbuster|gobuster|wpscan|whatweb|zgrab|nuclei|xray|sqlninja|havij|fimap|commix|joomscan|morfeus)/i'],

        // ---------- 敏感路径探测 ----------
        ['group' => 'probe', 'id' => 'probe_vcs',   'name' => '版本库 / 备份文件探测', 'target' => 'uri', 'pattern' => '#/(?:\.git|\.svn|\.hg|\.bzr)(?:/|$)|\.(?:bak|sql|old|swp|swo|tar\.gz)$|\.php~$#i'],
        ['group' => 'probe', 'id' => 'probe_env',   'name' => '配置文件探测',         'target' => 'uri', 'pattern' => '#/(?:\.env|\.htpasswd|web\.config|composer\.(?:json|lock)|package\.json|\.DS_Store)(?:\.|$)#i'],
        ['group' => 'probe', 'id' => 'probe_admin', 'name' => '常见后台路径扫描',     'target' => 'uri', 'pattern' => '#/(?:wp-login\.php|wp-admin|phpmyadmin|pma|myadmin|administrator|manager/html|console)(?:/|$)#i'],

        // ---------- 上传风险 ----------
        ['group' => 'upload', 'id' => 'up_script', 'name' => '上传可执行脚本', 'target' => 'file', 'pattern' => '/\.(?:php\d?|phtml|phar|pht|jsp|jspx|asp|aspx|exe|sh)$/i'],
    ];
    return $rules;
}

/** 分组中文名（后台展示） */
function waf_groups(): array
{
    return [
        'sqli'    => 'SQL 注入',
        'xss'     => 'XSS 跨站脚本',
        'lfi'     => '路径穿越 / 文件包含',
        'rce'     => '命令执行',
        'scanner' => '扫描器识别',
        'probe'   => '敏感路径探测',
        'upload'  => '危险文件上传',
        'cc'      => 'CC 高频访问',
    ];
}

/** 分组是否启用（默认全部开启） */
function waf_group_enabled(string $group): bool
{
    return waf_cfg('waf_rule_' . $group, '1') === '1';
}

/** 不参与特征匹配的字段名（密码 / 密钥 / 富文本 / 模板源码等，避免误伤正常业务） */
function waf_ignore_field(string $name): bool
{
    static $skip = [
        'csrf', 'password', 'pass', 'pwd', 'repass', 'new_password', 'old_password', 'new_password2',
        'smtp_pass', 'smsbao_pass', 'submail_appkey', 'secret', 'appkey', 'app_key', 'api_key',
        'content', 'body', 'tpl', 'template', 'html', 'code', 'sql', 'remark', 'desc', 'description',
        'note', 'subject', 'sign', 'signature', 'payload', 'text', 'message', 'prompt',
    ];
    $name = strtolower($name);
    if (in_array($name, $skip, true)) {
        return true;
    }
    // 形如 xxx_pass / xxx_key / xxx_secret 的字段同样跳过
    return (bool)preg_match('/(?:^|_)(?:pass|pwd|password|secret|key|token|credential)$/', $name);
}

/**
 * 对单个字符串做特征匹配，命中返回规则信息，未命中返回 null
 */
function waf_match(string $value, string $target = 'param'): ?array
{
    if ($value === '' || strlen($value) > 65535) {
        return null;
    }
    foreach (waf_rules() as $rule) {
        if ($rule['target'] !== $target) {
            continue;
        }
        if (!waf_group_enabled($rule['group'])) {
            continue;
        }
        if (preg_match($rule['pattern'], $value) === 1) {
            return [
                'group'   => $rule['group'],
                'id'      => $rule['id'],
                'name'    => $rule['name'],
                'target'  => $target,
                'value'   => $value,
            ];
        }
    }
    return null;
}

/** 递归扫描数组（只取标量值），命中即返回 */
function waf_scan_array(array $data, string $target = 'param', int $depth = 0): ?array
{
    if ($depth > 6) {
        return null;
    }
    foreach ($data as $key => $val) {
        if (is_array($val)) {
            $hit = waf_scan_array($val, $target, $depth + 1);
            if ($hit !== null) {
                return $hit;
            }
            continue;
        }
        if (!is_string($val) || $val === '') {
            continue;
        }
        if (waf_ignore_field((string)$key)) {
            continue;
        }
        $hit = waf_match($val, $target);
        if ($hit !== null) {
            $hit['field'] = (string)$key;
            return $hit;
        }
    }
    return null;
}

/** 当前请求是否在 WAF 白名单内 */
function waf_whitelisted(): bool
{
    $ip = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $list = waf_cfg('waf_ip_whitelist', '');
    if ($list !== '' && $ip !== '') {
        foreach (preg_split('/[\s,，;；]+/', $list) ?: [] as $item) {
            $item = trim($item);
            if ($item === '') {
                continue;
            }
            if ($item === $ip) {
                return true;
            }
            // 支持简单通配：192.168.1.*
            if (str_contains($item, '*') && preg_match('/^' . str_replace('\*', '.*', preg_quote($item, '/')) . '$/', $ip) === 1) {
                return true;
            }
        }
    }
    // 路径白名单：安装程序、静态资源不做拦截（避免误伤安装与静态资源加载）
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    $path = (string)(parse_url($uri, PHP_URL_PATH) ?? '');
    $path = '/' . ltrim(str_replace('\\', '/', $path), '/');
    if (preg_match('#^/(?:install|assets|plugin|uploads)/#i', $path) === 1) {
        return true;
    }
    if (preg_match('#\.(?:css|js|png|jpe?g|gif|webp|svg|ico|woff2?|ttf|map)$#i', $path) === 1) {
        return true;
    }
    $extra = waf_cfg('waf_path_whitelist', '');
    if ($extra !== '') {
        foreach (preg_split('/[\r\n,]+/', $extra) ?: [] as $item) {
            $item = trim($item);
            if ($item !== '' && stripos($path, $item) === 0) {
                return true;
            }
        }
    }
    return false;
}

/** IP 是否已被封禁（读取 ip_ban） */
function waf_ip_banned(string $ip): bool
{
    static $cache = [];
    if ($ip === '') {
        return false;
    }
    if (array_key_exists($ip, $cache)) {
        return $cache[$ip];
    }
    try {
        $stmt = db()->prepare('SELECT `expire_time` FROM `ip_ban` WHERE `ip`=? LIMIT 1');
        $stmt->execute([$ip]);
        $exp = $stmt->fetchColumn();
        if ($exp === false) {
            return $cache[$ip] = false;
        }
        $exp = (int)$exp;
        return $cache[$ip] = ($exp === 0 || $exp > time());
    } catch (Throwable $ex) {
        return $cache[$ip] = false;
    }
}

/** 简单的按分钟计数（CC 防护），返回本分钟累计次数 */
function waf_cc_hit(string $ip, int $limit): int
{
    if ($ip === '') {
        return 0;
    }
    $dir = RUNTIME_PATH . '/waf';
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return 0;
    }
    $minute = (int)floor(time() / 60);
    $file = $dir . '/cc_' . md5($ip) . '.txt';
    $count = 0;
    $fp = @fopen($file, 'c+');
    if ($fp === false) {
        return 0;
    }
    if (@flock($fp, LOCK_EX)) {
        $raw = (string)stream_get_contents($fp);
        $parts = explode('|', $raw);
        if ((int)($parts[0] ?? 0) === $minute) {
            $count = (int)($parts[1] ?? 0);
        }
        $count++;
        @ftruncate($fp, 0);
        @rewind($fp);
        @fwrite($fp, $minute . '|' . $count);
        @fflush($fp);
        @flock($fp, LOCK_UN);
    }
    @fclose($fp);
    if ($count > $limit) {
        return $count;
    }
    // 低概率清理过期计数文件，避免 runtime 膨胀
    if (random_int(1, 500) === 1) {
        foreach (glob($dir . '/cc_*.txt') ?: [] as $f) {
            if (time() - (int)@filemtime($f) > 600) {
                @unlink($f);
            }
        }
    }
    return $count;
}

/** 写入 WAF 日志（失败静默，不影响拦截） */
function waf_log_write(array $hit, string $action, string $ip): void
{
    $payload = '';
    if (isset($hit['value']) && is_string($hit['value'])) {
        $payload = mb_substr(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $hit['value']) ?? '', 0, WAF_PAYLOAD_MAX);
    }
    $uri = mb_substr((string)($_SERVER['REQUEST_URI'] ?? ''), 0, 480);
    $ua  = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
    try {
        $stmt = db()->prepare(
            'INSERT INTO `waf_log` (`ip`,`method`,`uri`,`rule_id`,`rule_name`,`rule_group`,`target`,`field`,`payload`,`user_agent`,`action`,`created_at`) '
            . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            $ip,
            mb_substr((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'), 0, 10),
            $uri,
            (string)($hit['id'] ?? ''),
            (string)($hit['name'] ?? ''),
            (string)($hit['group'] ?? ''),
            (string)($hit['target'] ?? ''),
            mb_substr((string)($hit['field'] ?? ''), 0, 64),
            $payload,
            $ua,
            $action,
            time(),
        ]);
    } catch (Throwable $ex) {
        @file_put_contents(RUNTIME_PATH . '/waf_error.log', date('Y-m-d H:i:s') . ' ' . $ex->getMessage() . PHP_EOL, FILE_APPEND);
    }
    // 同步落一份文本日志，便于排查（仅保留最近 2MB）
    $file = RUNTIME_PATH . '/waf.log';
    if (is_file($file) && (int)@filesize($file) > 2097152) {
        @unlink($file);
    }
    @file_put_contents(
        $file,
        date('Y-m-d H:i:s') . "\t" . $action . "\t" . $ip . "\t" . (string)($hit['id'] ?? '') . "\t" . $uri . PHP_EOL,
        FILE_APPEND
    );
}

/** 同 IP 命中次数达到阈值后自动封禁 */
function waf_auto_ban(string $ip): void
{
    if ($ip === '') {
        return;
    }
    $threshold = (int)waf_cfg('waf_ban_threshold', '10');
    if ($threshold <= 0) {
        return;
    }
    $minutes = (int)waf_cfg('waf_ban_minutes', '60');
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM `waf_log` WHERE `ip`=? AND `action`='block' AND `created_at`>=?");
        $stmt->execute([$ip, time() - 600]);
        if ((int)$stmt->fetchColumn() < $threshold) {
            return;
        }
        $expire = $minutes > 0 ? time() + $minutes * 60 : 0;
        $stmt = db()->prepare(
            'INSERT INTO `ip_ban` (`ip`,`reason`,`ban_time`,`expire_time`) VALUES (?,?,?,?) '
            . 'ON DUPLICATE KEY UPDATE `reason`=VALUES(`reason`),`ban_time`=VALUES(`ban_time`),`expire_time`=VALUES(`expire_time`)'
        );
        $stmt->execute([$ip, 'WAF 自动封禁：10 分钟内命中 ' . $threshold . ' 次攻击特征', time(), $expire]);
        if (function_exists('audit')) {
            audit('security', 'waf_auto_ban', 1, 0, 'WAF 自动封禁 IP ' . $ip . '（' . $minutes . ' 分钟）');
        }
    } catch (Throwable $ex) {
        @file_put_contents(RUNTIME_PATH . '/waf_error.log', date('Y-m-d H:i:s') . ' auto_ban ' . $ex->getMessage() . PHP_EOL, FILE_APPEND);
    }
}

/** 输出拦截响应并终止请求 */
function waf_block_response(array $hit, string $ip): never
{
    $api = false;
    if (function_exists('is_api_request')) {
        $api = is_api_request();
    } else {
        $api = preg_match('#/api/#i', (string)($_SERVER['REQUEST_URI'] ?? '')) === 1;
    }
    $rid = substr(hash('sha256', $ip . microtime(true) . random_int(1, 999999)), 0, 12);
    if (!headers_sent()) {
        http_response_code(403);
        header('X-Content-Type-Options: nosniff');
        header('X-WAF-Block: ' . (string)($hit['id'] ?? 'block'));
        header('X-WAF-Request-Id: ' . $rid);
        header('Cache-Control: no-store');
        header($api ? 'Content-Type: application/json; charset=utf-8' : 'Content-Type: text/html; charset=utf-8');
    }
    if ($api) {
        echo json_encode([
            'code' => 403,
            'msg'  => '请求被安全防护拦截',
            'data' => ['rule' => (string)($hit['id'] ?? ''), 'request_id' => $rid],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    $name = htmlspecialchars((string)($hit['name'] ?? '安全策略拦截'), ENT_QUOTES, 'UTF-8');
    echo <<<HTML
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex,nofollow">
<title>403 请求被拦截</title>
<style>
*{margin:0;padding:0;box-sizing:border-box}
body{min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;background:radial-gradient(1200px 600px at 20% 0%,#EAF1FF 0%,#F6F8FC 45%,#FFFFFF 100%);color:#1D2129}
.waf-card{width:100%;max-width:560px;background:#FFF;border:1px solid #E5E9F2;border-radius:16px;box-shadow:0 18px 50px rgba(16,32,64,.10);padding:34px 32px;text-align:center}
.waf-badge{display:inline-flex;align-items:center;gap:8px;height:28px;padding:0 12px;border-radius:999px;background:#FFF1F0;color:#D93026;font-size:12.5px;font-weight:600;letter-spacing:.2px}
.waf-code{font-size:58px;font-weight:800;letter-spacing:-2px;line-height:1;margin:18px 0 6px;background:linear-gradient(135deg,#D93026,#FF7A45);-webkit-background-clip:text;background-clip:text;color:transparent}
.waf-title{font-size:18px;font-weight:700;margin-bottom:10px}
.waf-desc{font-size:13.5px;line-height:23px;color:#5A6474}
.waf-meta{margin-top:20px;padding:12px 14px;border-radius:10px;background:#F7F9FC;border:1px dashed #DDE3EE;font-size:12.5px;line-height:20px;color:#6B7484;text-align:left;word-break:break-all}
.waf-meta b{color:#1D2129;font-weight:600}
.waf-foot{margin-top:22px;font-size:12px;color:#98A2B3}
</style>
</head>
<body>
<div class="waf-card">
    <span class="waf-badge">● 安全防护已拦截</span>
    <div class="waf-code">403</div>
    <div class="waf-title">请求包含疑似攻击特征</div>
    <p class="waf-desc">本次访问被系统内置 WAF 拦截，请求未被执行。若这是正常业务访问，请联系站点管理员将该 IP 或路径加入白名单。</p>
    <div class="waf-meta">
        <div><b>命中规则：</b>{$name}</div>
        <div><b>请求编号：</b>{$rid}</div>
    </div>
    <div class="waf-foot">ZeroAuth 内置 WAF · 请勿尝试绕过安全策略</div>
</div>
</body>
</html>
HTML;
    exit;
}

/**
 * WAF 主入口：在每个请求的最早阶段调用（bootstrap 末尾）
 */
function waf_boot(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    if (PHP_SAPI === 'cli') {
        return;
    }
    if (!waf_enabled()) {
        return;
    }
    if (waf_whitelisted()) {
        return;
    }

    $ip = function_exists('client_ip') ? client_ip() : (string)($_SERVER['REMOTE_ADDR'] ?? '');

    // 已被封禁的 IP 直接拒绝，减少后续开销
    if (waf_ip_banned($ip)) {
        waf_block_response(['id' => 'ip_banned', 'name' => 'IP 已被封禁', 'group' => 'cc', 'target' => 'ip'], $ip);
    }

    $hit = null;

    // 1. 请求路径
    $uri  = (string)($_SERVER['REQUEST_URI'] ?? '');
    $path = (string)(parse_url($uri, PHP_URL_PATH) ?? '');
    if (waf_group_enabled('probe')) {
        $hit = waf_match(rawurldecode($path), 'uri');
        if ($hit === null && $path !== rawurldecode($path)) {
            $hit = waf_match($path, 'uri');
        }
    }

    // 2. GET / POST / COOKIE
    if ($hit === null) {
        $hit = waf_scan_array($_GET, 'param');
    }
    if ($hit === null && !empty($_POST)) {
        $hit = waf_scan_array($_POST, 'param');
    }
    if ($hit === null && !empty($_COOKIE)) {
        $hit = waf_scan_array($_COOKIE, 'param');
    }

    // 3. 上传文件名
    if ($hit === null && !empty($_FILES) && waf_group_enabled('upload')) {
        foreach ($_FILES as $field => $file) {
            $name = (string)($file['name'] ?? '');
            if (is_array($name)) {
                continue;
            }
            $m = waf_match($name, 'file');
            if ($m !== null) {
                $m['field'] = (string)$field;
                $hit = $m;
                break;
            }
        }
    }

    // 4. 可疑 UA / Referer
    if ($hit === null && waf_group_enabled('scanner')) {
        $hit = waf_match((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 'header');
        if ($hit === null) {
            $hit = waf_match((string)($_SERVER['HTTP_REFERER'] ?? ''), 'header');
        }
    }

    // 5. CC 高频访问
    if ($hit === null && waf_group_enabled('cc')) {
        $limit = (int)waf_cfg('waf_cc_limit', '300');
        if ($limit > 0 && waf_cc_hit($ip, $limit) > $limit) {
            $hit = [
                'group'  => 'cc',
                'id'     => 'cc_rate',
                'name'   => 'CC 高频访问（超过 ' . $limit . ' 次/分钟）',
                'target' => 'ip',
                'value'  => '',
            ];
        }
    }

    if ($hit === null) {
        return;
    }

    $action = waf_mode() === 'log' ? 'log' : 'block';
    waf_log_write($hit, $action, $ip);

    if ($action === 'block') {
        waf_auto_ban($ip);
        waf_block_response($hit, $ip);
    }
}

/** 后台规则自测：返回命中的规则名，未命中返回空字符串 */
function waf_test(string $input): string
{
    $hit = waf_match($input, 'param');
    return $hit === null ? '' : (string)$hit['name'];
}
