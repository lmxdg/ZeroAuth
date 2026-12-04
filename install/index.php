<?php
// 安装向导（环境检测/建库/写入配置，含安装锁）
declare(strict_types=1);

date_default_timezone_set('Asia/Shanghai');

session_start();

define('ROOT_PATH', dirname(__DIR__));
define('LOCK_FILE', ROOT_PATH . '/install.lock');
define('CONFIG_FILE', ROOT_PATH . '/config.php');
define('SCHEMA_FILE', __DIR__ . '/schema.sql');
define('RUNTIME_PATH', ROOT_PATH . '/runtime');
define('PRODUCT_NAME', 'ZeroAuth');
define('PRODUCT_FULLNAME', 'ZeroAuth 云鉴权 软件授权 & 域名授权管理系统');
define('PRODUCT_VERSION', '2.2.8');
define('SYS_VERSION', '2.1.5');
define('PRODUCT_AUTHOR_ORIGINAL', 'APE开发项目组-玄猿工坊');
define('PRODUCT_AUTHOR_DEV', 'MEMZ-LMXDG');
define('PRODUCT_GITHUB', 'https://github.com/lmxdg/zeroauth');

require_once ROOT_PATH . '/core/SdkTemplates.php';

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function install_base_url(): string
{
    $https = (($_SERVER['HTTPS'] ?? '') === 'on')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/'));
    $scriptFile = str_replace('\\', '/', (string)($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $root = str_replace('\\', '/', ROOT_PATH);
    $basePath = '';
    if ($scriptFile !== '' && str_starts_with($scriptFile, $root)) {
        $rel = substr($scriptFile, strlen($root));
        if ($rel !== '' && str_ends_with($script, $rel)) {
            $basePath = substr($script, 0, -strlen($rel));
        }
    }
    if ($basePath === '') {
        $basePath = preg_replace('#/install/?.*$#i', '', $script) ?? '';
    }
    return ($https ? 'https' : 'http') . '://' . $host . rtrim($basePath, '/') . '/';
}

function install_url(string $path = ''): string
{
    return install_base_url() . ltrim($path, '/');
}

function currentStep(): int
{
    return max(1, min(6, (int)($_GET['step'] ?? 1)));
}

function csrfToken(): string
{
    if (empty($_SESSION['install_csrf'])) {
        $_SESSION['install_csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['install_csrf'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrfToken()) . '">';
}

function checkCsrf(): void
{
    if (!isset($_POST['csrf']) || !hash_equals(csrfToken(), (string)$_POST['csrf'])) {
        die('非法请求（CSRF 校验失败），请返回重试。');
    }
}

function randPick(string $pool, int $len): string
{
    $out = '';
    $max = strlen($pool) - 1;
    for ($i = 0; $i < $len; $i++) {
        $out .= $pool[random_int(0, $max)];
    }
    return $out;
}

function randAccount(): string
{
    return randPick('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', 1)
        . randPick('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', 7);
}

function randPassword(int $len = 12): string
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnpqrstuvwxyz';
    $digit = '23456789';
    $pool  = $upper . $lower . $digit;
    $chars = [randPick($upper, 1), randPick($lower, 1), randPick($digit, 1)];
    for ($i = 3; $i < $len; $i++) {
        $chars[] = randPick($pool, 1);
    }
    shuffle($chars);
    return implode('', $chars);
}

function randAdminDir(array $reserved): string
{
    do {
        $name = randPick('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', 1)
            . randPick('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', 9);
    } while (in_array(strtolower($name), $reserved, true) || is_dir(ROOT_PATH . '/' . $name));
    return $name;
}

$installed = is_file(LOCK_FILE);
$step = currentStep();
$justInstalled = false;
$showSuccess = $installed && $step === 6 && !empty($_SESSION['install_data']);

function checkEnv(): array
{
    $items = [];

    $ver = PHP_VERSION;
    $ok = version_compare($ver, '8.2.0', '>=') && version_compare($ver, '8.7.0', '<');
    $items[] = ['label' => 'PHP 版本（要求 8.2 ~ 8.6）', 'value' => $ver, 'ok' => $ok, 'required' => true];

    foreach (['pdo' => 'PDO 扩展', 'pdo_mysql' => 'PDO MySQL 驱动', 'json' => 'JSON 扩展', 'mbstring' => 'MBString 扩展'] as $ext => $label) {
        $items[] = ['label' => $label, 'value' => extension_loaded($ext) ? '已加载' : '未加载', 'ok' => extension_loaded($ext), 'required' => true];
    }

    foreach (['curl' => 'cURL（支付/邮件需要）', 'zip' => 'Zip（SDK打包下载）', 'openssl' => 'OpenSSL（安全签名）', 'gd' => 'GD（验证码）'] as $ext => $label) {
        $items[] = ['label' => $label, 'value' => extension_loaded($ext) ? '已加载' : '未加载', 'ok' => extension_loaded($ext), 'required' => false];
    }

    if (!is_dir(RUNTIME_PATH)) {
        @mkdir(RUNTIME_PATH, 0755, true);
    }
    $items[] = ['label' => 'runtime/ 目录可写（日志、缓存）', 'value' => is_writable(RUNTIME_PATH) ? '可写' : '不可写', 'ok' => is_writable(RUNTIME_PATH), 'required' => true];
    $items[] = ['label' => '根目录可写（生成 config.php / install.lock / 后台目录）', 'value' => is_writable(ROOT_PATH) ? '可写' : '不可写', 'ok' => is_writable(ROOT_PATH), 'required' => true];
    $items[] = ['label' => '建表 SQL 文件存在', 'value' => is_file(SCHEMA_FILE) ? '存在' : '缺失', 'ok' => is_file(SCHEMA_FILE), 'required' => true];

    return $items;
}

$envItems = checkEnv();
$envAllRequiredOk = !array_filter($envItems, fn($i) => $i['required'] && !$i['ok']);

$reservedDirs = ['install', 'api', 'assets', 'user', 'agent', 'plugin', 'runtime', 'core', 'email_tpl', 'static', 'public', 'upload', 'uploads', 'data', 'config', 'admin'];

$_SESSION['install_data'] = $_SESSION['install_data'] ?? [];

$error = $notice = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$installed) {
    checkCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'db') {
        $db = [
            'host'    => trim((string)($_POST['db_host'] ?? '127.0.0.1')),
            'port'    => (int)($_POST['db_port'] ?? 3306),
            'name'    => trim((string)($_POST['db_name'] ?? '')),
            'user'    => trim((string)($_POST['db_user'] ?? '')),
            'pass'    => (string)($_POST['db_pass'] ?? ''),
            'prefix'  => '',
        ];
        if ($db['host'] === '' || $db['name'] === '' || $db['user'] === '') {
            $error = '请完整填写数据库地址、数据库名与用户名。';
        } else {
            try {
                $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4";
                $pdo = new PDO($dsn, $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
                $serverVer = $pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
                if (version_compare($serverVer, '5.6.0', '<')) {
                    $error = "数据库版本 {$serverVer} 过低，要求 MySQL 5.6 ~ 5.7。";
                } else {
                    $_SESSION['install_data']['db'] = $db;
                    header('Location: ?step=3');
                    exit;
                }
            } catch (PDOException $ex) {
                $error = '数据库连接失败：' . $ex->getMessage();
            }
        }
        $step = 2;
    }

    if ($action === 'admin') {
        $username = trim((string)($_POST['admin_user'] ?? ''));
        $password = (string)($_POST['admin_pass'] ?? '');
        $repass   = (string)($_POST['admin_repass'] ?? '');
        $email    = trim((string)($_POST['admin_email'] ?? ''));
        $autoUser = $autoPass = '';
        if ($username === '') {
            $autoUser = $username = randAccount();
        }
        if ($password === '' && $repass === '') {
            $autoPass = $password = $repass = randPassword();
        } elseif ($password === '' || $repass === '') {
            $error = '请完整填写两次密码，或两项都留空由系统自动生成。';
        }
        if ($error === '' && !preg_match('/^[a-zA-Z][a-zA-Z0-9_]{3,19}$/', $username)) {
            $error = '管理员账号需以字母开头，4~20位字母、数字或下划线。';
        } elseif ($error === '' && strlen($password) < 8) {
            $error = '密码长度至少 8 位。';
        } elseif ($error === '' && $password !== $repass) {
            $error = '两次输入的密码不一致。';
        } elseif ($error === '' && $email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = '管理员邮箱格式不正确。';
        }
        if ($error === '') {
            $prevAuto = $_SESSION['install_data']['admin_auto'] ?? [];
            $_SESSION['install_data']['admin'] = compact('username', 'password', 'email');
            $_SESSION['install_data']['admin_auto'] = [
                'username' => $autoUser !== '' ? $autoUser : (($prevAuto['username'] ?? '') !== '' && $username === $prevAuto['username'] ? $prevAuto['username'] : ''),
                'password' => $autoPass !== '' ? $autoPass : (($prevAuto['password'] ?? '') !== '' && $password === $prevAuto['password'] ? $prevAuto['password'] : ''),
            ];
            if ($autoUser !== '' || $autoPass !== '') {
                $notice = '系统已自动生成' . ($autoUser !== '' ? '管理员账号' : '')
                    . ($autoUser !== '' && $autoPass !== '' ? '与' : '')
                    . ($autoPass !== '' ? '登录密码' : '') . '，请妥善保存后点击下一步。';
                $step = 3;
            } else {
                header('Location: ?step=4');
                exit;
            }
        } else {
            $_SESSION['install_data']['admin'] = compact('username', 'password', 'email');
            $step = 3;
        }
    }

    if ($action === 'admindir') {
        $dir  = trim((string)($_POST['admin_dir'] ?? ''));
        $auto = false;
        if ($dir === '') {
            $dir  = randAdminDir($reservedDirs);
            $auto = true;
        }
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{2,29}$/', $dir)) {
            $error = '后台目录名需以字母开头，3~30位字母、数字或下划线。';
        } elseif (in_array(strtolower($dir), $reservedDirs, true)) {
            $error = '该目录名为系统保留目录，请更换（保留：' . implode('、', $reservedDirs) . '）。';
        } elseif (is_dir(ROOT_PATH . '/' . $dir)) {
            $error = "根目录下已存在同名目录 {$dir}/，请更换。";
        } else {
            $_SESSION['install_data']['admin_dir'] = $dir;
            if ($auto) {
                $_SESSION['install_data']['admin_dir_auto'] = $dir;
                $notice = '系统已自动生成后台目录名：' . $dir . '，请确认后点击下一步。';
            } elseif (($_SESSION['install_data']['admin_dir_auto'] ?? '') !== '' && $dir !== $_SESSION['install_data']['admin_dir_auto']) {
                unset($_SESSION['install_data']['admin_dir_auto']);
            }
            if ($auto) {
                $step = 4;
            } else {
                header('Location: ?step=5');
                exit;
            }
        }
        if ($error !== '') {
            $step = 4;
        }
    }

    if ($action === 'install') {
        $data = $_SESSION['install_data'];
        $result = doInstall($data);
        if ($result === true) {
            // 当前请求直接渲染安装完成页；再次访问安装向导时才显示锁定提示
            $justInstalled = true;
            $step = 6;
        } else {
            $error = is_string($result) ? $result : '安装失败，请检查配置后重试。';
            $step = 5;
        }
    }
}

if ($step === 6 && !$justInstalled && !$showSuccess) {
    $step = 1;
}

function copyDir(string $src, string $dst): bool
{
    if (!is_dir($src)) {
        return false;
    }
    if (!is_dir($dst) && !@mkdir($dst, 0755, true)) {
        return false;
    }
    $items = scandir($src);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $s = $src . '/' . $item;
        $d = $dst . '/' . $item;
        if (is_dir($s)) {
            if (!copyDir($s, $d)) {
                return false;
            }
        } elseif (!@copy($s, $d)) {
            return false;
        }
    }
    return true;
}

function seedSdkTemplate(PDO $pdo): void
{
    $count = (int)$pdo->query('SELECT COUNT(*) FROM `sdk_template`')->fetchColumn();
    if ($count > 0) {
        return;
    }
    $stmt = $pdo->prepare('INSERT INTO `sdk_template` (`name`,`language`,`content`,`status`,`created_at`,`update_time`) VALUES (?,?,?,1,?,?)');
    $now = time();
    foreach (sdk_builtin_templates() as $item) {
        $stmt->execute([$item['name'], $item['language'], $item['content'], $now, $now]);
    }
}
function doInstall(array $data): bool|string
{
    if (empty($data['db']) || empty($data['admin']) || empty($data['admin_dir'])) {
        return '安装数据不完整，请按步骤重新填写。';
    }
    $db = $data['db'];

    try {
        $dsn = "mysql:host={$db['host']};port={$db['port']};dbname={$db['name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $ex) {
        return '数据库连接失败：' . $ex->getMessage();
    }

    $sql = file_get_contents(SCHEMA_FILE);
    if ($sql === false || trim($sql) === '') {
        return '读取建表 SQL 文件失败。';
    }
    $sql = preg_replace('/^\s*--.*$/m', '', $sql);
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    try {
        foreach ($statements as $st) {
            if ($st !== '') {
                $pdo->exec($st);
            }
        }
    } catch (PDOException $ex) {
        return '建表失败：' . $ex->getMessage();
    }

    $admin = $data['admin'];
    try {
        $stmt = $pdo->prepare('INSERT INTO `admin` (`username`,`password`,`email`,`status`,`created_at`) VALUES (?,?,?,?,?)');
        $stmt->execute([$admin['username'], password_hash($admin['password'], PASSWORD_BCRYPT), $admin['email'], 1, time()]);
    } catch (PDOException $ex) {
        return '写入管理员账号失败：' . $ex->getMessage();
    }

    $now = time();
    $defaults = [
        ['secret_api_enabled',   '1',    '密钥下发接口全局开关 1开启 0关闭'],
        ['secret_session_ttl',   '1800', '密钥会话有效时长（秒），默认30分钟'],
        ['sdk_cache_ttl',        '1800', 'SDK 客户端内存缓存 TTL（秒），默认30分钟'],
        ['secret_alert_threshold','60',  '密钥接口单IP高频告警阈值（次/分钟）'],
        ['sign_time_window',     '300',  '签名时间窗口（秒）'],
        ['max_login_fail',       '5',    '后台登录最大失败次数（超过锁定）'],
        ['realname_required',    '0',    '购买产品是否强制实名 0否 1是'],
        ['smtp_host',            '',     'SMTP 服务器'],
        ['smtp_port',            '465',  'SMTP 端口'],
        ['smtp_user',            '',     'SMTP 账号'],
        ['smtp_pass',            '',     'SMTP 密码'],
        ['smtp_from_name',       'ZeroAuth', '发件人名称'],
        ['site_name',            'ZeroAuth', '站点名称'],
        ['site_logo',            'https://esaimg.cdn1.vip/i/6ae2d0c99eb46_1793249481.png', '站点Logo'],
        ['contact_qq_group',     '1131254879', '官方QQ群'],
        ['register_captcha',     '1',   '注册验证码开关 1开启 0关闭'],
        ['trust_proxy_ip',       '1',   '真实IP获取 1开启 0关闭'],
        ['waf_enabled',          '1',   '内置WAF总开关 1开启 0关闭'],
        ['waf_mode',             'block', 'WAF防护模式 block=拦截 log=仅记录'],
        ['waf_cc_limit',         '300', 'CC防护阈值（单IP每分钟请求上限，0=关闭）'],
        ['waf_ban_threshold',    '10',  'WAF自动封禁阈值（10分钟内拦截次数，0=不封禁）'],
        ['waf_ban_minutes',      '60',  'WAF自动封禁时长（分钟，0=永久）'],
        ['avatar_enabled',       '1',   '用户自定义头像开关 1开启 0关闭'],
        ['avatar_agent_enabled', '1',   '代理商自定义头像开关 1开启 0关闭'],
        ['avatar_max_kb',        '2048', '自定义头像单文件体积上限（KB）'],
        ['update_mirror',        'github', '在线更新默认下载源 github/ghfast/ghproxy'],
    ];
    try {
        $stmt = $pdo->prepare('INSERT IGNORE INTO `sys_config` (`cfg_key`,`cfg_value`,`remark`,`update_time`) VALUES (?,?,?,?)');
        foreach ($defaults as $row) {
            $stmt->execute([$row[0], $row[1], $row[2], $now]);
        }
    } catch (PDOException $ex) {
        return '写入默认配置失败：' . $ex->getMessage();
    }

    $adminDir = ROOT_PATH . '/' . $data['admin_dir'];
    if (is_dir($adminDir)) {
        return "根目录下已存在同名目录 {$data['admin_dir']}/，请返回更换目录名。";
    }
    if (!copyDir(ROOT_PATH . '/admin', $adminDir)) {
        return "创建后台目录 {$data['admin_dir']}/ 并复制后台页面失败，请检查根目录写权限。";
    }

    try {
        seedSdkTemplate($pdo);
    } catch (PDOException $ex) {
        return '预置 SDK 模板失败：' . $ex->getMessage();
    }

    $configPhp = "<?php\n"
        . "// 自动生成于安装程序 " . date('Y-m-d H:i:s') . "\n"
        . "// ZeroAuth 云鉴权 软件授权 & 域名授权管理系统\n"
        . "// 原作者：APE开发项目组-玄猿工坊 · 二次开发：MEMZ-LMXDG · 二开请保留版权\n"
        . "return [\n"
        . "    'version'   => '" . PRODUCT_VERSION . "',\n"
        . "    'db'        => [\n"
        . "        'host' => '" . addslashes($db['host']) . "',\n"
        . "        'port' => " . (int)$db['port'] . ",\n"
        . "        'name' => '" . addslashes($db['name']) . "',\n"
        . "        'user' => '" . addslashes($db['user']) . "',\n"
        . "        'pass' => '" . addslashes($db['pass']) . "',\n"
        . "        'charset' => 'utf8mb4',\n"
        . "    ],\n"
        . "    'admin_dir' => '" . addslashes($data['admin_dir']) . "',\n"
        . "];\n";
    if (@file_put_contents(CONFIG_FILE, $configPhp) === false) {
        return '生成配置文件 config.php 失败，请检查根目录写权限。';
    }
    @chmod(CONFIG_FILE, 0644);

    $lockContent = 'product: ' . PRODUCT_FULLNAME . "\ninstalled_at: " . date('Y-m-d H:i:s') . "\nadmin_dir: " . $data['admin_dir'] . "\n"
        . 'author: 原作者 APE开发项目组-玄猿工坊 · 二次开发 MEMZ-LMXDG' . "\n";
    if (@file_put_contents(LOCK_FILE, $lockContent) === false) {
        return '写入安装锁 install.lock 失败，请检查根目录写权限。';
    }

    @file_put_contents(RUNTIME_PATH . '/index.html', '');

    return true;
}

$steps = [1 => '环境检测', 2 => '数据库配置', 3 => '管理员账号', 4 => '后台目录', 5 => '执行安装', 6 => '安装完成'];
$data  = $_SESSION['install_data'];
?>

<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>系统安装 · ZeroAuth 云鉴权 V<?php echo PRODUCT_VERSION; ?></title>
<link rel="icon" href="../favicon.ico">
<link rel="stylesheet" href="../assets/install.css?v=<?php echo PRODUCT_VERSION; ?>">
</head>
<body class="install-standalone">
<div class="inst-bg" aria-hidden="true"><i class="bg-a"></i><i class="bg-b"></i><i class="bg-grid"></i></div>

<?php if ($installed && !$showSuccess): ?>
<div class="inst-locked">
    <div class="inst-locked-card">
        <div class="inst-locked-icon"><img src="../assets/svg/warn-circle.svg" alt=""></div>
        <h1>系统已安装，安装向导已锁定</h1>
        <p>检测到根目录下存在 <code>install.lock</code> 锁文件，为保障系统安全已禁止重复安装。</p>
        <p class="inst-locked-tip">如需重新安装，请通过 FTP 或文件管理器删除根目录下的 <code>install.lock</code> 文件后再访问本页面。</p>
        <div class="inst-locked-foot">ZeroAuth 云鉴权 V<?php echo PRODUCT_VERSION; ?> · 内核 V<?php echo SYS_VERSION; ?></div>
    </div>
</div>
</body>
</html>
<?php exit; endif; ?>

<div class="inst-shell">

    <aside class="inst-rail">
        <a class="inst-brand" href="../">
            <img class="inst-brand-logo" src="../assets/img/logo.png" alt="ZeroAuth">
            <span class="inst-brand-text">
                <b>ZeroAuth 云鉴权</b>
                <i>软件授权 &amp; 域名授权管理系统</i>
            </span>
        </a>

        <ol class="inst-steps">
            <?php foreach ($steps as $i => $name): ?>
            <li class="inst-step <?php echo $i < $step ? 'is-done' : ($i === $step ? 'is-active' : ''); ?>">
                <span class="inst-step-no">
                    <?php if ($i < $step): ?>
                        <svg viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8.4l3.2 3.2L13 4.8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <?php else: ?>
                        <?php echo str_pad((string)$i, 2, '0', STR_PAD_LEFT); ?>
                    <?php endif; ?>
                </span>
                <span class="inst-step-body">
                    <b><?php echo e($name); ?></b>
                    <i><?php
                        echo [
                            1 => '检查 PHP 扩展与目录权限',
                            2 => '填写 MySQL 连接信息',
                            3 => '创建超级管理员',
                            4 => '设置后台入口目录',
                            5 => '建表并写入配置',
                            6 => '开始使用系统',
                        ][$i] ?? '';
                    ?></i>
                </span>
            </li>
            <?php endforeach; ?>
        </ol>

        <div class="inst-rail-foot">
            <div class="inst-rail-badges">
                <span>V<?php echo PRODUCT_VERSION; ?></span>
                <span>内核 <?php echo SYS_VERSION; ?></span>
            </div>
            <p>PHP 8.2 ~ 8.6 · MySQL 5.6+</p>
            <p class="inst-rail-link"><a href="<?php echo e(PRODUCT_GITHUB); ?>" target="_blank" rel="noopener noreferrer">GitHub 开源地址</a></p>
        </div>
    </aside>

    <main class="inst-main">

        <header class="inst-topbar">
            <div class="inst-topbar-main">
                <span class="inst-topbar-kicker">STEP <?php echo str_pad((string)$step, 2, '0', STR_PAD_LEFT); ?> / 06</span>
                <h1 class="inst-topbar-title"><?php echo e($steps[$step] ?? '安装向导'); ?></h1>
            </div>
            <div class="inst-topbar-side">
                <div class="inst-progress"><i style="width:<?php echo (int)round($step / 6 * 100); ?>%"></i></div>
                <span class="inst-progress-txt"><?php echo (int)round($step / 6 * 100); ?>%</span>
            </div>
        </header>

        <div class="inst-content">

        <?php if ($error !== ''): ?>
        <div class="inst-alert is-err">
            <img src="../assets/svg/warn-circle.svg" alt="">
            <span><?php echo e($error); ?></span>
        </div>
        <?php endif; ?>

        <?php if ($notice !== ''): ?>
        <div class="inst-alert is-ok">
            <img src="../assets/svg/check-circle.svg" alt="">
            <span><?php echo e($notice); ?></span>
        </div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
        <section class="inst-card">
            <div class="inst-card-head">
                <h2>环境检测</h2>
                <p>安装程序将检测服务器环境是否满足运行要求，<b>标记为必需的项目</b>全部通过后才能继续。</p>
            </div>
            <div class="inst-env">
                <?php foreach ($envItems as $item): ?>
                <div class="inst-env-row <?php echo $item['ok'] ? 'is-ok' : ($item['required'] ? 'is-err' : 'is-warn'); ?>">
                    <span class="inst-env-dot"></span>
                    <span class="inst-env-label"><?php echo e($item['label']); ?><?php if (!$item['required']): ?><em>选填</em><?php endif; ?></span>
                    <span class="inst-env-value"><?php echo e($item['value']); ?></span>
                    <span class="inst-env-state">
                        <?php if ($item['ok']): ?>通过<?php elseif ($item['required']): ?>未通过<?php else: ?>建议开启<?php endif; ?>
                    </span>
                </div>
                <?php endforeach; ?>
            </div>
            <div class="inst-actions">
                <?php if ($envAllRequiredOk): ?>
                <a class="inst-btn is-primary" href="?step=2">下一步：数据库配置</a>
                <span class="inst-actions-tip">环境检测已通过，可以开始安装。</span>
                <?php else: ?>
                <span class="inst-btn is-disabled">存在未通过的必需项</span>
                <span class="inst-actions-tip is-err">请先解决上方标记为「未通过」的项目，再刷新本页重试。</span>
                <?php endif; ?>
            </div>
        </section>

        <?php elseif ($step === 2):
            $db = $data['db'] ?? []; ?>
        <section class="inst-card">
            <div class="inst-card-head">
                <h2>数据库配置</h2>
                <p>填写 MySQL 5.6 及以上版本的连接信息，安装程序会自动创建全部 32 张数据表（含内置 WAF 日志表）。</p>
            </div>
            <form method="post" action="?step=2" class="inst-form" autocomplete="off">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="db">
                <div class="inst-grid-2">
                    <label class="inst-field">
                        <span class="inst-label">数据库地址</span>
                        <input class="inst-input" type="text" name="db_host" value="<?php echo e($db['host'] ?? '127.0.0.1'); ?>" placeholder="127.0.0.1" required>
                    </label>
                    <label class="inst-field">
                        <span class="inst-label">端口</span>
                        <input class="inst-input" type="number" name="db_port" value="<?php echo e((string)($db['port'] ?? 3306)); ?>" placeholder="3306" required>
                    </label>
                </div>
                <label class="inst-field">
                    <span class="inst-label">数据库名</span>
                    <input class="inst-input" type="text" name="db_name" value="<?php echo e($db['name'] ?? ''); ?>" placeholder="请先创建空数据库，例如 zeroauth" required>
                </label>
                <div class="inst-grid-2">
                    <label class="inst-field">
                        <span class="inst-label">数据库用户名</span>
                        <input class="inst-input" type="text" name="db_user" value="<?php echo e($db['user'] ?? ''); ?>" placeholder="数据库账号" required>
                    </label>
                    <label class="inst-field">
                        <span class="inst-label">数据库密码</span>
                        <input class="inst-input" type="password" name="db_pass" value="<?php echo e($db['pass'] ?? ''); ?>" placeholder="数据库密码">
                    </label>
                </div>
                <div class="inst-hint-box">
                    <b>提示</b>
                    <span>数据库需提前创建并授予该账号读写权限；表结构使用 utf8mb4，支持 Emoji 与多语言内容。</span>
                </div>
                <div class="inst-actions">
                    <a class="inst-btn is-ghost" href="?step=1">上一步</a>
                    <button class="inst-btn is-primary" type="submit">测试连接并继续</button>
                </div>
            </form>
        </section>

        <?php elseif ($step === 3):
            $admin = $data['admin'] ?? []; ?>
        <section class="inst-card">
            <div class="inst-card-head">
                <h2>设置管理员账号</h2>
                <p>超级管理员拥有全部权限。密码使用 bcrypt 加盐哈希存储，账号与密码可留空由系统自动生成。</p>
            </div>
            <form method="post" action="?step=3" class="inst-form" autocomplete="off">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="admin">
                <label class="inst-field">
                    <span class="inst-label">管理员账号 <em>留空自动生成</em></span>
                    <input class="inst-input" type="text" name="admin_user" value="<?php echo e($admin['username'] ?? ''); ?>" placeholder="字母开头，4~20 位字母 / 数字 / 下划线">
                </label>
                <div class="inst-grid-2">
                    <label class="inst-field">
                        <span class="inst-label">登录密码 <em>留空自动生成</em></span>
                        <input class="inst-input" type="password" name="admin_pass" value="<?php echo e($admin['password'] ?? ''); ?>" placeholder="至少 8 位，建议大小写字母 + 数字">
                    </label>
                    <label class="inst-field">
                        <span class="inst-label">确认密码</span>
                        <input class="inst-input" type="password" name="admin_repass" value="<?php echo e($admin['password'] ?? ''); ?>" placeholder="再次输入密码">
                    </label>
                </div>
                <?php if (!empty($data['admin_auto']['username']) || !empty($data['admin_auto']['password'])): ?>
                <div class="inst-gen">
                    <div class="inst-gen-head"><b>系统自动生成凭据</b><span>请立即记录，安装完成后仅在此处展示一次</span></div>
                    <div class="inst-gen-body">
                        <?php if (!empty($data['admin_auto']['username'])): ?>
                        <div class="inst-gen-item">
                            <span>账号</span>
                            <code id="genUser"><?php echo e($data['admin_auto']['username']); ?></code>
                            <button type="button" class="inst-copy" data-copy="#genUser">复制</button>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($data['admin_auto']['password'])): ?>
                        <div class="inst-gen-item">
                            <span>密码</span>
                            <code id="genPass"><?php echo e($data['admin_auto']['password']); ?></code>
                            <button type="button" class="inst-copy" data-copy="#genPass">复制</button>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
                <label class="inst-field">
                    <span class="inst-label">管理员邮箱 <em>选填</em></span>
                    <input class="inst-input" type="text" name="admin_email" value="<?php echo e($admin['email'] ?? ''); ?>" placeholder="用于接收系统告警与通知邮件">
                </label>
                <div class="inst-actions">
                    <a class="inst-btn is-ghost" href="?step=2">上一步</a>
                    <button class="inst-btn is-primary" type="submit">下一步：后台目录</button>
                </div>
            </form>
        </section>

        <?php elseif ($step === 4): ?>
        <section class="inst-card">
            <div class="inst-card-head">
                <h2>自定义后台目录</h2>
                <p>自定义后台文件夹名称，避免固定路径被批量扫描。安装完成后也可在后台「系统配置 → 后台目录」随时修改。</p>
            </div>
            <form method="post" action="?step=4" class="inst-form" autocomplete="off">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="admindir">
                <label class="inst-field">
                    <span class="inst-label">后台目录名称 <em>留空自动生成 10 位随机目录</em></span>
                    <span class="inst-input-group">
                        <input class="inst-input" type="text" name="admin_dir" value="<?php echo e($data['admin_dir'] ?? ''); ?>" placeholder="字母开头，3~30 位字母 / 数字 / 下划线">
                        <span class="inst-input-suffix">/</span>
                    </span>
                </label>
                <div class="inst-hint-box">
                    <b>命名规则</b>
                    <span>· 需以字母开头，3~30 位字母、数字或下划线<br>· 不可使用系统保留目录：<?php echo e(implode('、', $reservedDirs)); ?><br>· 安装后后台入口为：<code><?php echo e(install_url(($data['admin_dir'] ?? '目录名') . '/')); ?></code></span>
                </div>
                <div class="inst-actions">
                    <a class="inst-btn is-ghost" href="?step=3">上一步</a>
                    <button class="inst-btn is-primary" type="submit">下一步：执行安装</button>
                </div>
            </form>
        </section>

        <?php elseif ($step === 5):
            $db = $data['db'] ?? [];
            $admin = $data['admin'] ?? []; ?>
        <section class="inst-card">
            <div class="inst-card-head">
                <h2>确认安装信息</h2>
                <p>请核对以下配置，确认无误后开始安装。安装过程将自动建表、写入管理员账号并生成安装锁。</p>
            </div>
            <div class="inst-kv">
                <div class="inst-kv-row"><span>数据库地址</span><b><?php echo e(($db['host'] ?? '') . ':' . ($db['port'] ?? '')); ?></b></div>
                <div class="inst-kv-row"><span>数据库名</span><b><?php echo e($db['name'] ?? ''); ?></b></div>
                <div class="inst-kv-row"><span>管理员账号</span><b><?php echo e($admin['username'] ?? ''); ?><?php if (!empty($data['admin_auto']['username'])): ?> <i class="inst-tag is-ok">自动生成</i><?php endif; ?></b></div>
                <div class="inst-kv-row"><span>管理员密码</span><b><?php if (!empty($data['admin_auto']['password'])): ?><code><?php echo e($data['admin_auto']['password']); ?></code> <i class="inst-tag is-ok">自动生成</i><?php else: ?>安装时设置的密码<?php endif; ?></b></div>
                <div class="inst-kv-row"><span>后台目录</span><b><code><?php echo e(($data['admin_dir'] ?? '') . '/'); ?></code><?php if (!empty($data['admin_dir_auto'])): ?> <i class="inst-tag is-ok">自动生成</i><?php endif; ?></b></div>
                <div class="inst-kv-row"><span>安装内容</span><b>32 张数据表 · 默认系统配置 · 自定义后台目录 · config.php · install.lock</b></div>
            </div>
            <form method="post" action="?step=5" class="inst-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="action" value="install">
                <div class="inst-actions">
                    <a class="inst-btn is-ghost" href="?step=4">上一步</a>
                    <button class="inst-btn is-primary" type="submit">开始安装</button>
                </div>
            </form>
        </section>

        <?php else:
            $admin = $data['admin'] ?? []; ?>
        <section class="inst-card is-done">
            <div class="inst-done-head">
                <span class="inst-done-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12.5l5 5L20 6.5" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <div>
                    <h2>安装完成</h2>
                    <p>系统已成功安装，<code>install.lock</code> 锁文件已生成，安装页面已自动锁定。</p>
                </div>
            </div>
            <div class="inst-kv">
                <div class="inst-kv-row"><span>后台入口</span><b><code><?php echo e(install_url(($data['admin_dir'] ?? '') . '/')); ?></code><?php if (!empty($data['admin_dir_auto'])): ?> <i class="inst-tag is-ok">自动生成</i><?php endif; ?></b></div>
                <div class="inst-kv-row"><span>登录账号</span><b><code><?php echo e($admin['username'] ?? ''); ?></code><?php if (!empty($data['admin_auto']['username'])): ?> <i class="inst-tag is-ok">自动生成</i><?php endif; ?></b></div>
                <div class="inst-kv-row"><span>登录密码</span><b><?php if (!empty($data['admin_auto']['password'])): ?><code><?php echo e($data['admin_auto']['password']); ?></code> <i class="inst-tag is-ok">自动生成</i><?php else: ?>安装时设置的密码<?php endif; ?></b></div>
                <div class="inst-kv-row"><span>数据表</span><b>32 张核心表已创建完成</b></div>
                <div class="inst-kv-row"><span>内置防护</span><b>WAF 已开启（拦截模式）· 登录限流 · 审计日志</b></div>
                <div class="inst-kv-row"><span>安全提醒</span><b>建议删除 install 目录，或通过服务器规则禁止外部访问</b></div>
                <div class="inst-kv-row"><span>备份提醒</span><b>请压缩备份后台目录与 config.php，重新部署时需要恢复</b></div>
                <div class="inst-kv-row"><span>版权信息</span><b>原作者：<?php echo e(PRODUCT_AUTHOR_ORIGINAL); ?> · 二开作者：<?php echo e(PRODUCT_AUTHOR_DEV); ?> · 二开请保留版权</b></div>
                <div class="inst-kv-row"><span>开源地址</span><b><a class="inst-link" href="<?php echo e(PRODUCT_GITHUB); ?>" target="_blank" rel="noopener noreferrer"><?php echo e(PRODUCT_GITHUB); ?></a></b></div>
            </div>
            <div class="inst-actions">
                <a class="inst-btn is-primary" href="<?php echo e(install_url(($data['admin_dir'] ?? '') . '/')); ?>">进入后台</a>
                <a class="inst-btn is-ghost" href="../">返回首页</a>
            </div>
        </section>
        <?php unset($_SESSION['install_data']); ?>
        <?php endif; ?>

        </div>

        <footer class="inst-footer">
            <span>ZeroAuth 云鉴权 V<?php echo PRODUCT_VERSION; ?>（内核 V<?php echo SYS_VERSION; ?>） · PHP <?php echo e(PHP_VERSION); ?> · MySQL 5.6+</span>
            <span>原作者：<?php echo e(PRODUCT_AUTHOR_ORIGINAL); ?> · 二次开发：<?php echo e(PRODUCT_AUTHOR_DEV); ?> · 二开请保留版权</span>
        </footer>

    </main>
</div>

<script>
(function () {
    document.querySelectorAll('.inst-copy').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var el = document.querySelector(btn.dataset.copy || '');
            if (!el) { return; }
            var text = el.textContent || '';
            var done = function () {
                var old = btn.textContent;
                btn.textContent = '已复制';
                setTimeout(function () { btn.textContent = old; }, 1400);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done, done);
            } else {
                var ta = document.createElement('textarea');
                ta.value = text;
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (e) {}
                document.body.removeChild(ta);
                done();
            }
        });
    });
})();
</script>
</body>
</html>
