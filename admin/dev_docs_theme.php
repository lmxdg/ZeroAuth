<?php
// 管理员后台 - 开发者栏目：主题开发文档（渲染系统内置 Markdown 文档）
declare(strict_types=1);

require dirname(__DIR__) . '/core/bootstrap.php';
require dirname(__DIR__) . '/core/DevDocs.php';
require dirname(__DIR__) . '/core/MarkdownLite.php';
require dirname(__DIR__) . '/core/layout_admin.php';

$admin = admin_require_login();

$content = dev_doc('theme');
$updatedAt = dev_doc_updated_at('theme');

admin_header('主题开发文档', 'doc_theme', $admin);
echo md_lite_styles();
?>
<section class="card">
    <div class="page-actions">
        <div>
            <h2 class="card-title">主题开发文档</h2>
            <p class="card-desc" style="margin-bottom:0">如何为 <?php echo e(PRODUCT_NAME); ?> 开发首页主题：主题目录结构、Plugin.php 元数据、home.php 渲染上下文（授权查询变量）、静态资源与安全规范。文档内嵌于系统 <code>core/DevDocs.php</code>，随版本发布更新。</p>
        </div>
        <div class="spacer"></div>
        <a class="btn-mini-plain" href="dev_docs_plugin.php" style="text-decoration:none;line-height:30px">查看插件开发文档 →</a>
    </div>
    <?php if ($content !== ''): ?>
    <div class="md-doc"><?php echo md_lite_to_html($content); ?></div>
    <p class="card-desc" style="margin-top:14px">文档更新时间：<?php echo e($updatedAt); ?> · 更多资料请访问开源仓库 <a href="<?php echo e(PRODUCT_GITHUB); ?>" target="_blank" rel="noopener noreferrer"><?php echo e(PRODUCT_GITHUB); ?></a></p>
    <?php else: ?>
    <div class="alert alert-error">
        <img src="../assets/svg/warn-circle.svg" alt="">
        <span>内置文档加载失败（core/DevDocs.php 缺失 theme 段），请检查系统文件完整性。</span>
    </div>
    <?php endif; ?>
</section>
<?php admin_footer(); ?>
