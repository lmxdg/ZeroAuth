<?php
// 首页模板 V7（杂志卡片风）
declare(strict_types=1);

$siteName = cfg('site_name', 'ZeroAuth');

$cval = static function (string $key, string $default = '') use ($tplCode): string {
    $v = trim(plugin_cfg_get($tplCode, $key, ''));
    return $v !== '' ? $v : $default;
};

$heroTitle = $cval('hero_title', '把授权做成一件体面的事');
$heroSub   = $cval('hero_sub', '从卡密生成、域名绑定到设备校验与代理分销，ZeroAuth 用一套克制的系统覆盖软件交付的每个环节，让授权管理不再是一堆脚本和表格。');
$issue     = $cval('issue', 'ISSUE ' . date('Y') . ' / 01');
$showQuery = plugin_cfg_get($tplCode, 'show_query', '1') === '1';
$footerText = $cval('footer_text');

$feature = [
    'no'    => '01',
    'title' => '卡密即授权',
    'desc'  => '批量生成限时 / 计次 / 永久三类卡密，绑定域名、IP 或设备指纹，支持续期、封禁与解绑，每一次变更都有审计留痕。',
    'meta'  => ['批量生成', '三种类型', '全量审计'],
];
$sideCards = [
    ['no' => '02', 'title' => '校验足够快', 'desc' => 'PDO 预处理 + 内存级校验链路，单次授权验证通常低于 100ms。', 'meta' => '低延迟'],
    ['no' => '03', 'title' => '防护默认开启', 'desc' => '内置 WAF 拦截 SQL 注入、XSS、路径穿越与扫描器探测，命中即记录并可自动封禁。', 'meta' => 'WAF'],
];
$rows = [
    ['k' => '授权模式', 'v' => '限时 · 计次 · 永久'],
    ['k' => '授权目标', 'v' => '域名 · 泛域名 · IP · 纯密钥'],
    ['k' => '接口安全', 'v' => 'HMAC-SHA256 · RSA-2048 · nonce'],
    ['k' => '多语言 SDK', 'v' => 'PHP / Java / Python / Go / Node.js / C++'],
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
<body class="v7-body">

<header class="v7-header">
    <div class="v7-wrap v7-header-inner">
        <a class="v7-brand" href="./">
            <img src="<?php echo e(site_logo_url('')); ?>" alt="">
            <span><?php echo e($siteName); ?></span>
        </a>
        <nav class="v7-nav">
            <a href="#story">产品</a>
            <a href="#specs">规格</a>
            <?php if ($showQuery): ?><a href="#query">查询</a><?php endif; ?>
            <a href="agent/">代理</a>
        </nav>
        <div class="v7-ops">
            <a class="v7-link" href="user/">登录</a>
            <a class="v7-btn" href="user/register.php">注册账号</a>
        </div>
    </div>
</header>

<main class="v7-wrap">

    <section class="v7-hero">
        <div class="v7-hero-top">
            <span class="v7-issue"><?php echo e($issue); ?></span>
            <span class="v7-rule"></span>
            <span class="v7-issue-sub">SOFTWARE LICENSING · 授权管理专刊</span>
        </div>
        <h1 class="v7-title"><?php echo nl2br(e($heroTitle)); ?></h1>
        <div class="v7-hero-bottom">
            <p class="v7-lead"><?php echo e($heroSub); ?></p>
            <div class="v7-hero-ops">
                <a class="v7-btn v7-btn-lg" href="user/">进入用户中心</a>
                <?php if ($showQuery): ?><a class="v7-btn-plain" href="#query">查询授权状态</a><?php endif; ?>
            </div>
        </div>
    </section>

    <section class="v7-bento" id="story">
        <article class="v7-card v7-card-lead">
            <span class="v7-card-no"><?php echo e($feature['no']); ?></span>
            <h2><?php echo e($feature['title']); ?></h2>
            <p><?php echo e($feature['desc']); ?></p>
            <div class="v7-card-meta">
                <?php foreach ($feature['meta'] as $m): ?><span><?php echo e($m); ?></span><?php endforeach; ?>
            </div>
        </article>
        <?php foreach ($sideCards as $c): ?>
        <article class="v7-card">
            <span class="v7-card-no"><?php echo e($c['no']); ?></span>
            <h3><?php echo e($c['title']); ?></h3>
            <p><?php echo e($c['desc']); ?></p>
            <span class="v7-chip"><?php echo e($c['meta']); ?></span>
        </article>
        <?php endforeach; ?>
    </section>

    <section class="v7-specs" id="specs">
        <div class="v7-specs-head">
            <h2>规格说明</h2>
            <p>所有能力开箱即用，不依赖任何框架与第三方服务。</p>
        </div>
        <div class="v7-specs-list">
            <?php foreach ($rows as $r): ?>
            <div class="v7-specs-row">
                <span class="v7-specs-k"><?php echo e($r['k']); ?></span>
                <span class="v7-specs-v"><?php echo e($r['v']); ?></span>
            </div>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($showQuery): ?>
    <section class="v7-query" id="query">
        <div class="v7-query-inner">
            <div class="v7-query-copy">
                <span class="v7-issue">QUERY</span>
                <h2>授权状态查询</h2>
                <p>输入域名即可核验授权概况。仅展示状态与有效期，不涉及任何隐私信息。</p>
            </div>
            <div class="v7-query-form-wrap">
                <form class="v7-query-form" method="get" action="./#query">
                    <input class="v7-input" type="text" name="q" value="<?php echo e($query_domain); ?>" placeholder="example.com" maxlength="255">
                    <button class="v7-btn" type="submit">查询</button>
                </form>
                <?php if ($result !== null): ?>
                <div class="v7-result is-<?php echo e($result['level']); ?>">
                    <img src="assets/svg/<?php echo $result['level'] === 'ok' ? 'check-circle' : ($result['level'] === 'warn' ? 'warn-circle' : 'close-circle'); ?>.svg" alt="">
                    <div><b><?php echo e($result['main']); ?></b><span><?php echo e($result['sub']); ?></span></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <section class="v7-cta">
        <div>
            <h2>开始你的第一张卡密</h2>
            <p>注册后创建应用，即可生成授权并接入 SDK，全程无需额外部署。</p>
        </div>
        <div class="v7-cta-ops">
            <a class="v7-btn v7-btn-lg" href="user/register.php">免费注册</a>
            <a class="v7-btn-plain" href="agent/">代理商入驻</a>
        </div>
    </section>

</main>

<footer class="v7-footer">
    <div class="v7-wrap v7-footer-inner">
        <div class="v7-footer-brand">
            <a class="v7-brand" href="./">
                <img src="<?php echo e(site_logo_url('')); ?>" alt="">
                <span><?php echo e($siteName); ?></span>
            </a>
            <p>软件授权 · 域名授权 · 设备校验一体化管理平台</p>
        </div>
        <div class="v7-footer-links">
            <a href="user/">用户中心</a>
            <a href="agent/">代理商中心</a>
            <a href="#story">产品</a>
            <?php if ($showQuery): ?><a href="#query">查询</a><?php endif; ?>
        </div>
        <div class="v7-footer-contact">
            <?php $contacts = site_contacts_html(); ?>
            <?php echo $contacts !== '' ? $contacts : '<span>详见后台站点信息配置</span>'; ?>
        </div>
    </div>
    <div class="v7-wrap v7-footer-bar">
        <span>V<?php echo e(PRODUCT_VERSION); ?>（内核 V<?php echo e(SYS_VERSION); ?>） · 原作者 <?php echo e(PRODUCT_AUTHOR_ORIGINAL); ?> · 二次开发 <?php echo e(PRODUCT_AUTHOR_DEV); ?><?php echo $footerText !== '' ? ' · ' . e($footerText) : ''; ?></span>
        <span class="v7-footer-right">
            <a href="<?php echo e(PRODUCT_GITHUB); ?>" target="_blank" rel="noopener noreferrer">GitHub</a>
            <?php echo site_icp_html(); ?>
        </span>
    </div>
</footer>

</body>
</html>
