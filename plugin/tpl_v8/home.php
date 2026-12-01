<?php
// 首页模板 V8（极简渐变风）
declare(strict_types=1);

$siteName = cfg('site_name', 'ZeroAuth');

$cval = static function (string $key, string $default = '') use ($tplCode): string {
    $v = trim(plugin_cfg_get($tplCode, $key, ''));
    return $v !== '' ? $v : $default;
};

$heroTitle  = $cval('hero_title', '轻量、安全、开箱即用的授权系统');
$heroSub    = $cval('hero_sub', '原生 PHP 编写，零框架依赖。卡密授权、域名绑定、设备校验、代理分销与内置 WAF 防护，一套系统全部搞定。');
$theme      = (string)plugin_cfg_get($tplCode, 'theme', 'aurora');
if (!in_array($theme, ['aurora', 'sunset', 'mint'], true)) {
    $theme = 'aurora';
}
$showQuery  = plugin_cfg_get($tplCode, 'show_query', '1') === '1';
$footerText = $cval('footer_text');

$steps = [
    ['no' => '1', 'title' => '创建应用', 'desc' => '在后台新建应用，获取 AppID 与 AppSecret。'],
    ['no' => '2', 'title' => '生成卡密', 'desc' => '选择限时 / 计次 / 永久类型，批量生成并导出。'],
    ['no' => '3', 'title' => '接入 SDK', 'desc' => '导出对应语言 SDK，填入密钥即可完成校验。'],
];

$points = [
    ['t' => '三种授权模式', 'd' => '限时到期、计次扣减、永久有效，按业务自由选择。'],
    ['t' => '多目标绑定',   'd' => '单域名、泛域名、IP 与纯密钥四种授权目标。'],
    ['t' => '接口级安全',   'd' => 'payload 加密、HMAC 签名、RSA 响应验签与防重放。'],
    ['t' => '内置 WAF',     'd' => '常见攻击特征实时拦截，命中记录并支持自动封禁。'],
];
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo e($siteName); ?> · 软件授权与域名授权管理</title>
<?php echo site_meta_tags(''); ?>
<link rel="stylesheet" href="plugin/<?php echo e($tplDir); ?>/home.css">
</head>
<body class="v8-body theme-<?php echo e($theme); ?>">

<div class="v8-aurora" aria-hidden="true"><i></i><i></i><i></i></div>

<header class="v8-header">
    <div class="v8-wrap v8-header-inner">
        <a class="v8-brand" href="./">
            <img src="<?php echo e(site_logo_url('')); ?>" alt="">
            <span><?php echo e($siteName); ?></span>
        </a>
        <nav class="v8-nav">
            <a href="#points">特性</a>
            <a href="#steps">接入</a>
            <?php if ($showQuery): ?><a href="#query">查询</a><?php endif; ?>
        </nav>
        <div class="v8-ops">
            <a class="v8-btn v8-btn-ghost" href="user/">登录</a>
            <a class="v8-btn v8-btn-fill" href="user/register.php">免费注册</a>
        </div>
    </div>
</header>

<main>

<section class="v8-hero">
    <div class="v8-wrap v8-hero-inner">
        <span class="v8-pill">V<?php echo e(PRODUCT_VERSION); ?> · 内置 WAF 与在线更新</span>
        <h1><?php echo nl2br(e($heroTitle)); ?></h1>
        <p><?php echo e($heroSub); ?></p>
        <div class="v8-hero-ops">
            <a class="v8-btn v8-btn-fill v8-btn-lg" href="user/">进入用户中心</a>
            <a class="v8-btn v8-btn-ghost v8-btn-lg" href="agent/">代理商中心</a>
        </div>
        <div class="v8-hero-meta">
            <span>PHP 8.2 ~ 8.6</span><span>MySQL 5.6+</span><span>零 Composer 依赖</span><span>六语言 SDK</span>
        </div>
    </div>
</section>

<section class="v8-points" id="points">
    <div class="v8-wrap">
        <div class="v8-grid">
            <?php foreach ($points as $p): ?>
            <div class="v8-point">
                <h3><?php echo e($p['t']); ?></h3>
                <p><?php echo e($p['d']); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="v8-steps" id="steps">
    <div class="v8-wrap">
        <h2 class="v8-sec-title">三步完成接入</h2>
        <div class="v8-step-list">
            <?php foreach ($steps as $s): ?>
            <div class="v8-step">
                <span class="v8-step-no"><?php echo e($s['no']); ?></span>
                <h3><?php echo e($s['title']); ?></h3>
                <p><?php echo e($s['desc']); ?></p>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php if ($showQuery): ?>
<section class="v8-query" id="query">
    <div class="v8-wrap">
        <div class="v8-query-card">
            <h2>授权状态查询</h2>
            <p>输入域名即时核验，仅展示授权状态与有效期。</p>
            <form class="v8-query-form" method="get" action="./#query">
                <input class="v8-input" type="text" name="q" value="<?php echo e($query_domain); ?>" placeholder="example.com" maxlength="255">
                <button class="v8-btn v8-btn-fill" type="submit">查询</button>
            </form>
            <?php if ($result !== null): ?>
            <div class="v8-result is-<?php echo e($result['level']); ?>">
                <img src="assets/svg/<?php echo $result['level'] === 'ok' ? 'check-circle' : ($result['level'] === 'warn' ? 'warn-circle' : 'close-circle'); ?>.svg" alt="">
                <div><b><?php echo e($result['main']); ?></b><span><?php echo e($result['sub']); ?></span></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="v8-cta">
    <div class="v8-wrap">
        <div class="v8-cta-card">
            <h2>现在就创建你的第一个应用</h2>
            <p>注册即可使用全部授权能力，无需信用卡。</p>
            <div class="v8-hero-ops">
                <a class="v8-btn v8-btn-invert" href="user/register.php">免费注册</a>
                <a class="v8-btn v8-btn-outline" href="user/">登录账号</a>
            </div>
        </div>
    </div>
</section>

</main>

<footer class="v8-footer">
    <div class="v8-wrap v8-footer-inner">
        <div class="v8-footer-brand">
            <a class="v8-brand" href="./">
                <img src="<?php echo e(site_logo_url('')); ?>" alt="">
                <span><?php echo e($siteName); ?></span>
            </a>
            <p>软件授权 · 域名授权 · 设备校验</p>
        </div>
        <div class="v8-footer-links">
            <a href="user/">用户中心</a>
            <a href="agent/">代理商中心</a>
            <a href="#points">特性</a>
            <?php if ($showQuery): ?><a href="#query">查询</a><?php endif; ?>
        </div>
        <div class="v8-footer-contact">
            <?php $contacts = site_contacts_html(); ?>
            <?php echo $contacts !== '' ? $contacts : '<span>详见后台站点信息配置</span>'; ?>
        </div>
    </div>
    <div class="v8-wrap v8-footer-bar">
        <span>V<?php echo e(PRODUCT_VERSION); ?>（内核 V<?php echo e(SYS_VERSION); ?>） · © <?php echo date('Y'); ?> <?php echo e($siteName); ?><?php echo $footerText !== '' ? ' · ' . e($footerText) : ''; ?></span>
        <span class="v8-footer-right">
            <a href="<?php echo e(PRODUCT_GITHUB); ?>" target="_blank" rel="noopener noreferrer">GitHub</a>
            <?php echo site_icp_html(); ?>
        </span>
    </div>
</footer>

</body>
</html>
