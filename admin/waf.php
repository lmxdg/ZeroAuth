<?php
// 管理员后台 - WAF 防护中心（内置 Web 应用防火墙）
// 规则开关 / 防护模式 / CC 阈值 / 自动封禁 / 白名单 / 命中日志 / 规则自测
declare(strict_types=1);

require dirname(__DIR__) . '/core/bootstrap.php';
require dirname(__DIR__) . '/core/layout_admin.php';
require_once ROOT_PATH . '/core/Waf.php';

$admin = admin_require_login();
$error = '';
$testResult = null;
$testInput = '';

if (is_post()) {
    csrf_check();
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'waf_save') {
        $mode = (string)($_POST['waf_mode'] ?? 'block');
        if (!in_array($mode, ['block', 'log'], true)) {
            $mode = 'block';
        }
        set_cfg('waf_enabled', isset($_POST['waf_enabled']) ? '1' : '0', '内置 WAF 总开关 1开启 0关闭');
        set_cfg('waf_mode', $mode, 'WAF 防护模式 block=命中即拦截 log=仅记录观察');
        set_cfg('waf_cc_limit', (string)max(0, min(100000, (int)($_POST['waf_cc_limit'] ?? 300))), 'CC 防护阈值（单 IP 每分钟请求上限，0=关闭）');
        set_cfg('waf_ban_threshold', (string)max(0, min(1000, (int)($_POST['waf_ban_threshold'] ?? 10))), 'WAF 自动封禁阈值（10 分钟内拦截次数，0=不封禁）');
        set_cfg('waf_ban_minutes', (string)max(0, min(43200, (int)($_POST['waf_ban_minutes'] ?? 60))), 'WAF 自动封禁时长（分钟，0=永久）');
        set_cfg('waf_ip_whitelist', mb_substr(trim((string)($_POST['waf_ip_whitelist'] ?? '')), 0, 2000), 'WAF IP 白名单（换行或逗号分隔，支持 192.168.1.* 通配）');
        set_cfg('waf_path_whitelist', mb_substr(trim((string)($_POST['waf_path_whitelist'] ?? '')), 0, 2000), 'WAF 路径白名单（每行一个前缀，如 /api/pay_callback）');
        foreach (array_keys(waf_groups()) as $group) {
            if ($group === 'cc') {
                continue;
            }
            set_cfg('waf_rule_' . $group, isset($_POST['rule_' . $group]) ? '1' : '0', 'WAF 规则分组开关：' . (waf_groups()[$group] ?? $group));
        }
        audit('security', 'waf_save', 1, (int)$admin['id'], 'WAF 配置更新（' . ($mode === 'block' ? '拦截模式' : '观察模式') . '）');
        flash_set('ok', 'WAF 配置已保存并立即生效。');
        redirect('waf.php');
    }

    if ($action === 'waf_clear') {
        $days = (int)($_POST['days'] ?? 0);
        try {
            if ($days > 0) {
                db()->prepare('DELETE FROM `waf_log` WHERE `created_at` < ?')->execute([time() - $days * 86400]);
                flash_set('ok', '已清理 ' . $days . ' 天前的 WAF 日志。');
            } else {
                db()->exec('TRUNCATE TABLE `waf_log`');
                flash_set('ok', 'WAF 日志已全部清空。');
            }
            audit('security', 'waf_clear', 1, (int)$admin['id'], '清理 WAF 日志（' . ($days > 0 ? $days . ' 天前' : '全部') . '）');
        } catch (Throwable $ex) {
            flash_set('err', '清理失败：' . $ex->getMessage());
        }
        redirect('waf.php');
    }

    if ($action === 'waf_test') {
        $testInput = trim((string)($_POST['test_input'] ?? ''));
        if ($testInput === '') {
            $error = '请输入需要检测的内容。';
        } else {
            $hitName = waf_test($testInput);
            $testResult = $hitName === '' ? '' : $hitName;
        }
    }
}

// ===== 统计数据 =====
$todayStart = strtotime('today');
$stat = ['today_block' => 0, 'today_log' => 0, 'total' => 0, 'ip_today' => 0];
try {
    $stmt = db()->prepare("SELECT COUNT(*) FROM `waf_log` WHERE `created_at`>=? AND `action`='block'");
    $stmt->execute([$todayStart]);
    $stat['today_block'] = (int)$stmt->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(*) FROM `waf_log` WHERE `created_at`>=?');
    $stmt->execute([$todayStart]);
    $stat['today_log'] = (int)$stmt->fetchColumn();

    $stat['total'] = (int)db()->query('SELECT COUNT(*) FROM `waf_log`')->fetchColumn();

    $stmt = db()->prepare('SELECT COUNT(DISTINCT `ip`) FROM `waf_log` WHERE `created_at`>=?');
    $stmt->execute([$todayStart]);
    $stat['ip_today'] = (int)$stmt->fetchColumn();
} catch (Throwable $ex) {
    $error = $error !== '' ? $error : 'WAF 日志表尚未创建完成，请刷新页面重试。';
}

// 近 7 天趋势
$trend = [];
try {
    $stmt = db()->prepare('SELECT FROM_UNIXTIME(`created_at`,"%Y-%m-%d") AS d, COUNT(*) AS c FROM `waf_log` WHERE `created_at`>=? GROUP BY d');
    $stmt->execute([$todayStart - 6 * 86400]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(string)$row['d']] = (int)$row['c'];
    }
    for ($i = 6; $i >= 0; $i--) {
        $d = date('Y-m-d', $todayStart - $i * 86400);
        $trend[] = ['day' => date('m-d', $todayStart - $i * 86400), 'count' => $map[$d] ?? 0];
    }
} catch (Throwable $ex) {
    $trend = [];
}
$trendMax = 0;
foreach ($trend as $t) {
    $trendMax = max($trendMax, (int)$t['count']);
}

// Top 规则 / Top IP
$topRules = [];
$topIps = [];
try {
    $topRules = db()->query('SELECT `rule_name`,`rule_group`,COUNT(*) AS c FROM `waf_log` WHERE `created_at`>=' . ($todayStart - 6 * 86400) . ' GROUP BY `rule_name`,`rule_group` ORDER BY c DESC LIMIT 5')->fetchAll();
    $topIps = db()->query('SELECT `ip`,COUNT(*) AS c FROM `waf_log` WHERE `created_at`>=' . ($todayStart - 6 * 86400) . ' GROUP BY `ip` ORDER BY c DESC LIMIT 5')->fetchAll();
} catch (Throwable $ex) {
    $topRules = [];
    $topIps = [];
}

// ===== 日志列表 =====
$perPage = 20;
$page    = max(1, (int)($_GET['page'] ?? 1));
$filterGroup = (string)($_GET['group'] ?? '');
$filterAction = (string)($_GET['act'] ?? '');
$filterIp = trim((string)($_GET['ip'] ?? ''));

$where = [];
$params = [];
if ($filterGroup !== '' && isset(waf_groups()[$filterGroup])) {
    $where[] = '`rule_group`=?';
    $params[] = $filterGroup;
}
if (in_array($filterAction, ['block', 'log'], true)) {
    $where[] = '`action`=?';
    $params[] = $filterAction;
}
if ($filterIp !== '') {
    $where[] = '`ip` LIKE ?';
    $params[] = '%' . $filterIp . '%';
}
$whereSql = $where === [] ? '' : (' WHERE ' . implode(' AND ', $where));

$rows = [];
$total = 0;
try {
    $stmt = db()->prepare('SELECT COUNT(*) FROM `waf_log`' . $whereSql);
    $stmt->execute($params);
    $total = (int)$stmt->fetchColumn();
    $offset = ($page - 1) * $perPage;
    $stmt = db()->prepare('SELECT * FROM `waf_log`' . $whereSql . ' ORDER BY `id` DESC LIMIT ' . $perPage . ' OFFSET ' . $offset);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
} catch (Throwable $ex) {
    $rows = [];
}

$queryBase = 'waf.php?group=' . rawurlencode($filterGroup) . '&act=' . rawurlencode($filterAction) . '&ip=' . rawurlencode($filterIp) . '&';

admin_header('WAF 防护', 'waf', $admin);
$flash = flash_take();
if ($flash): ?>
<div class="alert alert-<?php echo $flash['type'] === 'ok' ? 'ok' : 'error'; ?>">
    <img src="../assets/svg/<?php echo $flash['type'] === 'ok' ? 'check-circle' : 'warn-circle'; ?>.svg" alt="">
    <span><?php echo e($flash['msg']); ?></span>
</div>
<?php endif;
if ($error !== ''): ?>
<div class="alert alert-error">
    <img src="../assets/svg/warn-circle.svg" alt="">
    <span><?php echo e($error); ?></span>
</div>
<?php endif; ?>

<div class="settings-head">
    <div>
        <h1 class="settings-title">WAF 防护中心</h1>
        <p class="settings-sub">内置 Web 应用防火墙：SQL 注入 / XSS / 路径穿越 / 命令执行 / 扫描器 / 敏感路径 / 危险上传 / CC 攻击实时拦截，命中即记录并可自动封禁 IP</p>
    </div>
</div>

<div class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">今日拦截</div>
        <div class="stat-value"><?php echo $stat['today_block']; ?><span class="unit">次</span></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">今日命中记录</div>
        <div class="stat-value"><?php echo $stat['today_log']; ?><span class="unit">条</span></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">今日攻击 IP</div>
        <div class="stat-value"><?php echo $stat['ip_today']; ?><span class="unit">个</span></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">累计记录</div>
        <div class="stat-value"><?php echo $stat['total']; ?><span class="unit">条</span></div>
    </div>
</div>

<section class="card">
    <div class="page-actions">
        <div>
            <h2 class="card-title">防护状态</h2>
            <p class="card-desc" style="margin-bottom:0">
                当前：<?php echo waf_enabled() ? '<b style="color:#00A870">已开启</b>' : '<b style="color:#D93026">已关闭</b>'; ?>
                · 模式：<b><?php echo waf_mode() === 'block' ? '拦截模式' : '观察模式（仅记录）'; ?></b>
                · 规则数：<b><?php echo count(waf_rules()); ?></b> 条
            </p>
        </div>
    </div>
    <?php if ($trend): ?>
    <div class="waf-trend">
        <?php foreach ($trend as $t): $h = $trendMax > 0 ? max(4, (int)round($t['count'] / $trendMax * 100)) : 4; ?>
        <div class="waf-trend-col" title="<?php echo e($t['day']); ?>：<?php echo (int)$t['count']; ?> 条">
            <span class="waf-trend-bar" style="height:<?php echo $h; ?>%"></span>
            <span class="waf-trend-num"><?php echo (int)$t['count']; ?></span>
            <span class="waf-trend-day"><?php echo e($t['day']); ?></span>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <div class="waf-mini-grid">
        <div class="waf-mini">
            <h3>高频规则（近 7 天）</h3>
            <?php if (!$topRules): ?>
            <p class="waf-mini-empty">暂无命中记录</p>
            <?php else: foreach ($topRules as $r): ?>
            <div class="waf-mini-row">
                <span><?php echo e((string)$r['rule_name']); ?></span>
                <b><?php echo (int)$r['c']; ?></b>
            </div>
            <?php endforeach; endif; ?>
        </div>
        <div class="waf-mini">
            <h3>高风险 IP（近 7 天）</h3>
            <?php if (!$topIps): ?>
            <p class="waf-mini-empty">暂无命中记录</p>
            <?php else: foreach ($topIps as $r): ?>
            <div class="waf-mini-row">
                <span class="cell-code"><?php echo e((string)$r['ip']); ?></span>
                <b><?php echo (int)$r['c']; ?></b>
            </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</section>

<section class="card">
    <h2 class="card-title">防护配置</h2>
    <p class="card-desc">规则命中后先写入日志再阻断；观察模式只记录不拦截，适合上线初期评估误报情况。</p>
    <form method="post" class="form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="waf_save">
        <div class="form-row">
            <div class="form-item">
                <label class="form-label">WAF 总开关</label>
                <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer">
                    <input type="checkbox" name="waf_enabled" value="1" <?php echo waf_enabled() ? 'checked' : ''; ?>>
                    <span>开启内置 WAF 防护</span>
                </label>
                <p class="form-hint">关闭后不再做任何特征检测（日志保留）。</p>
            </div>
            <div class="form-item">
                <label class="form-label">防护模式</label>
                <select class="form-input" name="waf_mode" style="max-width:260px">
                    <option value="block" <?php echo waf_mode() === 'block' ? 'selected' : ''; ?>>拦截模式（命中即 403）</option>
                    <option value="log" <?php echo waf_mode() === 'log' ? 'selected' : ''; ?>>观察模式（仅记录）</option>
                </select>
                <p class="form-hint">新站点建议先运行 1~2 天观察模式，确认无误报后切换为拦截模式。</p>
            </div>
        </div>

        <div class="form-group-title">规则分组</div>
        <div class="waf-rule-grid">
            <?php foreach (waf_groups() as $gk => $gname): ?>
            <?php $isCc = $gk === 'cc'; $on = $isCc ? ((int)waf_cfg('waf_cc_limit', '300') > 0) : waf_group_enabled($gk); ?>
            <label class="waf-rule-item<?php echo $on ? ' on' : ''; ?>">
                <?php if ($isCc): ?>
                <input type="checkbox" <?php echo $on ? 'checked' : ''; ?> disabled>
                <?php else: ?>
                <input type="checkbox" name="rule_<?php echo e($gk); ?>" value="1" <?php echo $on ? 'checked' : ''; ?>>
                <?php endif; ?>
                <span>
                    <b><?php echo e($gname); ?></b>
                    <i>
                        <?php
                        $count = 0;
                        foreach (waf_rules() as $r) {
                            if ($r['group'] === $gk) {
                                $count++;
                            }
                        }
                        echo $isCc ? '按阈值限速' : ($count . ' 条规则');
                        ?>
                    </i>
                </span>
            </label>
            <?php endforeach; ?>
        </div>

        <div class="form-group-title">频率与封禁</div>
        <div class="form-row">
            <div class="form-item">
                <label class="form-label">CC 防护阈值</label>
                <div class="input-unit" style="max-width:220px">
                    <input class="form-input" type="number" name="waf_cc_limit" min="0" max="100000" value="<?php echo e(waf_cfg('waf_cc_limit', '300')); ?>">
                    <span class="unit">次/分钟</span>
                </div>
                <p class="form-hint">单 IP 每分钟请求上限，0 表示关闭 CC 防护。</p>
            </div>
            <div class="form-item">
                <label class="form-label">自动封禁阈值</label>
                <div class="input-unit" style="max-width:220px">
                    <input class="form-input" type="number" name="waf_ban_threshold" min="0" max="1000" value="<?php echo e(waf_cfg('waf_ban_threshold', '10')); ?>">
                    <span class="unit">次/10 分钟</span>
                </div>
                <p class="form-hint">同一 IP 在 10 分钟内被拦截达到该次数后自动加入 IP 封禁，0 表示不自动封禁。</p>
            </div>
            <div class="form-item">
                <label class="form-label">自动封禁时长</label>
                <div class="input-unit" style="max-width:220px">
                    <input class="form-input" type="number" name="waf_ban_minutes" min="0" max="43200" value="<?php echo e(waf_cfg('waf_ban_minutes', '60')); ?>">
                    <span class="unit">分钟</span>
                </div>
                <p class="form-hint">0 表示永久封禁，可在「IP 封禁」中手动解封。</p>
            </div>
        </div>

        <div class="form-group-title">白名单</div>
        <div class="form-row">
            <div class="form-item">
                <label class="form-label">IP 白名单</label>
                <textarea class="form-input" name="waf_ip_whitelist" rows="3" placeholder="每行一个，如：&#10;127.0.0.1&#10;192.168.1.*"><?php echo e(waf_cfg('waf_ip_whitelist', '')); ?></textarea>
                <p class="form-hint">白名单 IP 完全跳过 WAF 检测，请仅添加可信的运维出口 IP。</p>
            </div>
            <div class="form-item">
                <label class="form-label">路径白名单</label>
                <textarea class="form-input" name="waf_path_whitelist" rows="3" placeholder="每行一个路径前缀，如：&#10;/api/pay_callback.php"><?php echo e(waf_cfg('waf_path_whitelist', '')); ?></textarea>
                <p class="form-hint">命中前缀的请求跳过检测，用于支付回调等包含特殊字符的接口。</p>
            </div>
        </div>

        <button class="btn-primary" type="submit">保存 WAF 配置</button>
    </form>
</section>

<section class="card">
    <h2 class="card-title">规则自测</h2>
    <p class="card-desc">粘贴一段请求内容，检测会命中哪条规则（仅做匹配，不会记录日志，也不影响站点）。</p>
    <form method="post" class="form">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="action" value="waf_test">
        <div class="form-item">
            <label class="form-label">检测内容</label>
            <textarea class="form-input" name="test_input" rows="3" placeholder="例如：1 union select username,password from admin"><?php echo e($testInput); ?></textarea>
        </div>
        <button class="btn-plain" type="submit">开始检测</button>
        <?php if ($testResult !== null): ?>
        <div class="alert <?php echo $testResult === '' ? 'alert-ok' : 'alert-warn'; ?>" style="margin-top:14px">
            <img src="../assets/svg/<?php echo $testResult === '' ? 'check-circle' : 'warn-circle'; ?>.svg" alt="">
            <span><?php echo $testResult === '' ? '未命中任何规则，该内容不会被拦截。' : '命中规则：<b>' . e($testResult) . '</b>（拦截模式下该请求会被 403 拒绝）'; ?></span>
        </div>
        <?php endif; ?>
    </form>
</section>

<section class="card">
    <div class="page-actions">
        <h2 class="card-title" style="margin-bottom:0">命中日志（共 <?php echo $total; ?> 条）</h2>
        <div class="spacer"></div>
        <form method="get" class="waf-filter">
            <select class="form-input" name="group">
                <option value="">全部分组</option>
                <?php foreach (waf_groups() as $gk => $gname): ?>
                <option value="<?php echo e($gk); ?>" <?php echo $filterGroup === $gk ? 'selected' : ''; ?>><?php echo e($gname); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-input" name="act">
                <option value="">全部动作</option>
                <option value="block" <?php echo $filterAction === 'block' ? 'selected' : ''; ?>>拦截</option>
                <option value="log" <?php echo $filterAction === 'log' ? 'selected' : ''; ?>>仅记录</option>
            </select>
            <input class="form-input" type="text" name="ip" value="<?php echo e($filterIp); ?>" placeholder="按 IP 筛选">
            <button class="btn-mini" type="submit">筛选</button>
        </form>
        <form method="post" style="display:inline-block">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="waf_clear">
            <input type="hidden" name="days" value="30">
            <button class="btn-mini-plain" type="submit" data-confirm="确认清理 30 天前的 WAF 日志？">清理旧日志</button>
        </form>
    </div>

    <?php if (!$rows): ?>
    <div class="empty-state">
        <img src="../assets/svg/menu-lock.svg" alt="">
        <p>暂无命中记录，站点当前未检测到攻击行为。</p>
    </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="tb">
            <thead><tr><th>时间</th><th>IP</th><th>规则</th><th>分组</th><th>位置</th><th>请求</th><th>内容片段</th><th>动作</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="cell-sub"><?php echo date('m-d H:i:s', (int)$row['created_at']); ?></td>
                <td class="cell-code"><?php echo e((string)$row['ip']); ?></td>
                <td><?php echo e((string)$row['rule_name']); ?></td>
                <td><span class="tag tag-warn"><?php echo e(waf_groups()[(string)$row['rule_group']] ?? (string)$row['rule_group']); ?></span></td>
                <td class="cell-sub"><?php echo e((string)$row['target']); ?><?php echo (string)$row['field'] !== '' ? ' · ' . e((string)$row['field']) : ''; ?></td>
                <td class="cell-sub"><span class="cell-code"><?php echo e((string)$row['method']); ?></span> <?php echo e(mb_substr((string)$row['uri'], 0, 60)); ?></td>
                <td class="cell-code" style="max-width:260px;word-break:break-all"><?php echo $row['payload'] !== '' ? e(mb_substr((string)$row['payload'], 0, 80)) : '-'; ?></td>
                <td>
                    <?php if ((string)$row['action'] === 'block'): ?>
                    <span class="tag tag-err">已拦截</span>
                    <?php else: ?>
                    <span class="tag tag-off">仅记录</span>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php render_pagination($total, $page, $perPage, $queryBase); ?>
    <?php endif; ?>
</section>

<style>
.waf-trend{display:flex;align-items:flex-end;gap:10px;height:132px;padding:10px 4px 0;margin-bottom:6px}
.waf-trend-col{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;height:100%;gap:4px}
.waf-trend-bar{display:block;width:100%;max-width:44px;border-radius:6px 6px 2px 2px;background:linear-gradient(180deg,#4C9BFF,#006EFF);min-height:4px}
.waf-trend-num{font-size:11.5px;color:var(--text-third,#86909C);font-variant-numeric:tabular-nums}
.waf-trend-day{font-size:11.5px;color:var(--text-third,#86909C)}
.waf-mini-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;margin-top:8px}
.waf-mini{border:1px solid var(--border,#E5E6EB);border-radius:10px;padding:12px 14px}
.waf-mini h3{font-size:13px;font-weight:600;margin:0 0 8px;color:var(--text-main,#1D2129)}
.waf-mini-row{display:flex;align-items:center;justify-content:space-between;gap:10px;font-size:12.5px;line-height:26px;color:var(--text-2,#4E5969);border-top:1px dashed var(--border,#EDF1F7)}
.waf-mini-row:first-of-type{border-top:0}
.waf-mini-empty{font-size:12.5px;color:var(--text-third,#86909C);margin:0}
.waf-rule-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin:4px 0 6px}
.waf-rule-item{display:flex;align-items:flex-start;gap:9px;padding:10px 12px;border:1px solid var(--border,#E5E6EB);border-radius:9px;cursor:pointer;transition:border-color .15s,background .15s}
.waf-rule-item.on{border-color:var(--primary,#006EFF);background:rgba(0,110,255,.04)}
.waf-rule-item input{margin-top:2px;accent-color:var(--primary,#006EFF)}
.waf-rule-item b{display:block;font-size:13px;font-weight:600;color:var(--text-main,#1D2129);line-height:19px}
.waf-rule-item i{display:block;font-style:normal;font-size:11.5px;color:var(--text-third,#86909C);line-height:17px}
.waf-filter{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.waf-filter .form-input{height:32px;min-width:120px;max-width:160px}
</style>
<script>
(function () {
    document.querySelectorAll('.waf-rule-item').forEach(function (item) {
        item.addEventListener('click', function () {
            var input = item.querySelector('input');
            if (!input || input.disabled) { return; }
            setTimeout(function () { item.classList.toggle('on', input.checked); }, 0);
        });
    });
})();
</script>
<?php admin_footer(); ?>
