<?php
// 首页模板 V6（深色科技风）
declare(strict_types=1);

$siteName = cfg('site_name', 'ZeroAuth');

$cval = static function (string $key, string $default = '') use ($tplCode): string {
    $v = trim(plugin_cfg_get($tplCode, $key, ''));
    return $v !== '' ? $v : $default;
};

$heroTitle = $cval('hero_title', '为软件交付而生的授权基础设施');
$heroSub   = $cval('hero_sub', '卡密授权、域名绑定、设备指纹校验与代理分销一体化。HMAC-SHA256 接口签名、RSA 响应验签、内置 WAF 防护，从第一行代码起就按生产标准设计。');
$accent    = (string)plugin_cfg_get($tplCode, 'accent', 'cyan');
if (!in_array($accent, ['cyan', 'violet', 'lime'], true)) {
    $accent = 'cyan';
}
$showTerminal = plugin_cfg_get($tplCode, 'show_terminal', '1') === '1';
$showQuery    = plugin_cfg_get($tplCode, 'show_query', '1') === '1';
$footerText   = $cval('footer_text');

$modules = [
    ['tag' => 'LICENSE', 'title' => '卡密与授权', 'desc' => '限时 / 计次 / 永久三种授权类型，批量生成、导出、续期与封禁，全流程留痕。'],
    ['tag' => 'DOMAIN',  'title' => '域名绑定',   'desc' => '单域名、泛域名、IP 与纯密钥四种授权目标，公开查询接口即时返回状态。'],
    ['tag' => 'DEVICE',  'title' => '设备指纹',   'desc' => '一机一码绑定，数量上限可控，用户自助解绑与管理端强制下线。'],
    ['tag' => 'WAF',     'title' => '内置防护',   'desc' => 'SQL 注入 / XSS / 路径穿越 / 命令执行 / 扫描器识别，命中即记录并可自动封禁。'],
    ['tag' => 'SDK',     'title' => '多语言 SDK', 'desc' => 'PHP / Java / Python / Go / Node.js / C++ 六语言模板，导出即用。'],
    ['tag' => 'AGENT',   'title' => '代理分销',   'desc' => '多级代理、等级折扣、邀请返利与提现审核，分销体系清晰可控。'],
];

$metrics = [
    ['v' => '3', 'u' => '类', 'l' => '授权模式'],
    ['v' => '6', 'u' => '种', 'l' => '官方 SDK'],
    ['v' => '<100', 'u' => 'ms', 'l' => '校验响应'],
    ['v' => '24', 'u' => '/7', 'l' => '风控在线'],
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
<body class="v6-body accent-<?php echo e($accent); ?>">

<div class="v6-glow" aria-hidden="true"><i></i><i></i></div>

<header class="v6-nav">
    <div class="v6-wrap v6-nav-inner">
        <a class="v6-logo" href="./">
            <img src="<?php echo e(site_logo_url('')); ?>" alt="">
            <span><?php echo e($siteName); ?></span>
        </a>
        <nav class="v6-links">
            <a href="#modules">能力模块</a>
            <a href="#stack">技术栈</a>
            <?php if ($showQuery): ?><a href="#query">授权查询</a><?php endif; ?>
            <a href="agent/">代理商</a>
        </nav>
        <div class="v6-nav-ops">
            <a class="v6-btn v6-btn-line" href="user/">登录</a>
            <a class="v6-btn v6-btn-solid" href="user/register.php">免费注册</a>
        </div>
    </div>
</header>

<main>

<section class="v6-hero">
    <div class="v6-wrap v6-hero-grid">
        <div class="v6-hero-copy">
            <span class="v6-kicker"><i></i>LICENSING INFRASTRUCTURE</span>
            <h1><?php echo nl2br(e($heroTitle)); ?></h1>
            <p><?php echo e($heroSub); ?></p>
            <div class="v6-hero-ops">
                <a class="v6-btn v6-btn-solid v6-btn-lg" href="user/">进入用户中心</a>
                <?php if ($showQuery): ?><a class="v6-btn v6-btn-line v6-btn-lg" href="#query">查询授权状态</a><?php endif; ?>
            </div>
            <div class="v6-metrics">
                <?php foreach ($metrics as $m): ?>
                <div class="v6-metric"><b><?php echo e($m['v']); ?><em><?php echo e($m['u']); ?></em></b><span><?php echo e($m['l']); ?></span></div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($showTerminal): ?>
        <div class="v6-terminal" aria-hidden="true">
            <div class="v6-terminal-bar"><i></i><i></i><i></i><span>license-verify.php</span></div>
            <pre class="v6-terminal-body"><span class="c"># 客户端校验授权</span>
<span class="k">$</span> curl -X POST <?php echo e(base_url()); ?>api/license/verify/ \
    -d <span class="s">"app_id=demo&amp;license=XXXX-XXXX"</span>

<span class="c"># 服务端响应（已签名）</span>
{
  <span class="p">"code"</span>: <span class="n">0</span>,
  <span class="p">"msg"</span>: <span class="s">"授权有效"</span>,
  <span class="p">"data"</span>: {
    <span class="p">"type"</span>: <span class="s">"time"</span>,
    <span class="p">"expire"</span>: <span class="s">"2027-12-31"</span>,
    <span class="p">"sign"</span>: <span class="s">"RSA-2048 ✔"</span>
  }
}</pre>
            <div class="v6-terminal-foot"><span class="dot"></span>WAF 已启用 · 请求已通过特征检测</div>
        </div>
        <?php endif; ?>
    </div>
</section>

<?php if ($showQuery): ?>
<section class="v6-query" id="query">
    <div class="v6-wrap">
        <div class="v6-query-card">
            <div class="v6-query-head">
                <h2>授权状态查询</h2>
                <p>输入域名即时核验授权概况，结果仅展示状态概要，不涉及任何隐私数据。</p>
            </div>
            <form class="v6-query-form" method="get" action="./#query">
                <input class="v6-input" type="text" name="q" value="<?php echo e($query_domain); ?>" placeholder="example.com" maxlength="255">
                <button class="v6-btn v6-btn-solid" type="submit">查询</button>
            </form>
            <?php if ($result !== null): ?>
            <div class="v6-result is-<?php echo e($result['level']); ?>">
                <img src="assets/svg/<?php echo $result['level'] === 'ok' ? 'check-circle' : ($result['level'] === 'warn' ? 'warn-circle' : 'close-circle'); ?>.svg" alt="">
                <div><b><?php echo e($result['main']); ?></b><span><?php echo e($result['sub']); ?></span></div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="v6-modules" id="modules">
    <div class="v6-wrap">
        <div class="v6-sec-head">
            <span class="v6-kicker">MODULES</span>
            <h2>六个核心模块，覆盖授权全生命周期</h2>
            <p>从生成、分发、校验到风控与结算，全部内置，无需额外集成第三方服务。</p>
        </div>
        <div class="v6-module-grid">
            <?php foreach ($modules as $m): ?>
            <article class="v6-module">
                <span class="v6-module-tag"><?php echo e($m['tag']); ?></span>
                <h3><?php echo e($m['title']); ?></h3>
                <p><?php echo e($m['desc']); ?></p>
            </article>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="v6-stack" id="stack">
    <div class="v6-wrap v6-stack-inner">
        <div class="v6-stack-copy">
            <span class="v6-kicker">TECH STACK</span>
            <h2>原生 PHP · 零框架依赖</h2>
            <p>不引入 Composer，不依赖任何框架，上传即可运行。兼容 PHP 8.2 ~ 8.6，适配虚拟主机、宝塔面板与主流 Linux 服务器，资源占用极低。</p>
            <ul class="v6-stack-list">
                <li>AES-256-GCM 敏感数据加密落库</li>
                <li>HMAC-SHA256 请求签名 + nonce 防重放</li>
                <li>RSA-2048 响应验签，SDK 可离线校验</li>
                <li>内置 WAF：常见攻击实时拦截与自动封禁</li>
                <li>三端响应式界面，深浅色主题自适应</li>
            </ul>
        </div>
        <div class="v6-stack-tags">
            <?php foreach (['PHP 8.2+', 'MySQL 5.6+', 'PDO', 'AES-256-GCM', 'HMAC-SHA256', 'RSA-2048', 'WAF', 'TOTP', 'Turnstile', '极验 4.0'] as $tag): ?>
            <span><?php echo e($tag); ?></span>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="v6-cta">
    <div class="v6-wrap v6-cta-inner">
        <div>
            <h2>现在就开始规范化授权管理</h2>
            <p>注册账号即可创建应用、生成卡密，5 分钟完成接入。</p>
        </div>
        <div class="v6-cta-ops">
            <a class="v6-btn v6-btn-solid v6-btn-lg" href="user/register.php">免费注册</a>
            <a class="v6-btn v6-btn-line v6-btn-lg" href="agent/">代理商入驻</a>
        </div>
    </div>
</section>

</main>

<footer class="v6-footer">
    <div class="v6-wrap v6-footer-grid">
        <div class="v6-footer-brand">
            <a class="v6-logo" href="./">
                <img src="<?php echo e(site_logo_url('')); ?>" alt="">
                <span><?php echo e($siteName); ?></span>
            </a>
            <p>软件授权 · 域名授权 · 设备校验一体化管理平台。</p>
        </div>
        <div class="v6-footer-col">
            <h4>产品</h4>
            <a href="user/">用户中心</a>
            <a href="agent/">代理商中心</a>
            <a href="#modules">能力模块</a>
            <?php if ($showQuery): ?><a href="#query">授权查询</a><?php endif; ?>
        </div>
        <div class="v6-footer-col">
            <h4>联系我们</h4>
            <?php $contacts = site_contacts_html(); ?>
            <?php echo $contacts !== '' ? $contacts : '<span class="v6-footer-line">详见后台站点信息配置</span>'; ?>
        </div>
        <div class="v6-footer-col">
            <h4>关于</h4>
            <span class="v6-footer-line">V<?php echo e(PRODUCT_VERSION); ?>（内核 V<?php echo e(SYS_VERSION); ?>）</span>
            <a class="v6-footer-line" href="<?php echo e(PRODUCT_GITHUB); ?>" target="_blank" rel="noopener noreferrer">GitHub 开源地址</a>
            <span class="v6-footer-line">© <?php echo date('Y'); ?> <?php echo e($siteName); ?></span>
        </div>
    </div>
    <div class="v6-footer-bar">
        <div class="v6-wrap v6-footer-bar-inner">
            <span>原作者：<?php echo e(PRODUCT_AUTHOR_ORIGINAL); ?> · 二次开发：<?php echo e(PRODUCT_AUTHOR_DEV); ?><?php echo $footerText !== '' ? ' · ' . e($footerText) : ''; ?></span>
            <?php echo site_icp_html(); ?>
        </div>
    </div>
</footer>

</body>
</html>
