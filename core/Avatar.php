<?php
// 用户自定义头像：开关、上传校验、落盘与清理
// 头像文件统一存放在 uploads/avatar/，数据库仅保存相对站点根的路径（如 uploads/avatar/user_1_ab12cd.jpg）
declare(strict_types=1);

if (defined('ZEROAUTH_AVATAR_LOADED')) {
    return;
}
define('ZEROAUTH_AVATAR_LOADED', 1);

const AVATAR_DIR_REL   = 'uploads/avatar';
const AVATAR_MAX_BYTES = 3145728;   // 单文件硬上限 3MB（后台可再调小）

/** 自定义头像总开关 */
function avatar_enabled(): bool
{
    try {
        return cfg('avatar_enabled', '1') === '1';
    } catch (Throwable $ex) {
        return false;
    }
}

/** 指定端是否允许上传（user=用户中心 agent=代理商中心） */
function avatar_scope_enabled(string $scope): bool
{
    if (!avatar_enabled()) {
        return false;
    }
    if ($scope === 'agent') {
        try {
            return cfg('avatar_agent_enabled', '1') === '1';
        } catch (Throwable $ex) {
            return false;
        }
    }
    return true;
}

/** 后台配置的允许体积（KB） */
function avatar_max_bytes(): int
{
    $kb = 2048;
    try {
        $kb = (int)cfg('avatar_max_kb', '2048');
    } catch (Throwable $ex) {
        $kb = 2048;
    }
    $kb = max(64, min(3072, $kb));
    return min(AVATAR_MAX_BYTES, $kb * 1024);
}

/** 数据库中的头像相对路径 → 可访问 URL（自动适配页面层级） */
function avatar_url(string $rel): string
{
    $rel = trim(str_replace('\\', '/', $rel));
    if ($rel === '') {
        return '';
    }
    // 兼容外部完整地址（历史数据 / 手工填写）
    if (preg_match('#^(?:https?:)?//#i', $rel) === 1) {
        return $rel;
    }
    $rel = ltrim($rel, '/');
    // 仅允许 uploads/ 下的相对路径，防止注入其他路径
    if (!str_starts_with($rel, 'uploads/') || str_contains($rel, '..')) {
        return '';
    }
    return asset_prefix() . $rel;
}

/** 账号头像地址：优先自定义头像，其次 QQ 头像 */
function account_avatar_urls(array $acc): array
{
    $urls = [];
    $custom = avatar_url((string)($acc['avatar'] ?? ''));
    if ($custom !== '') {
        $urls[] = $custom;
    }
    $qq = preg_replace('/\D/', '', (string)($acc['qq'] ?? ''));
    if ($qq === '') {
        $prefix = explode('@', (string)($acc['email'] ?? ''))[0];
        if (preg_match('/^\d{5,12}$/', $prefix) === 1) {
            $qq = $prefix;
        }
    }
    if ($qq !== '') {
        $urls[] = 'https://q1.qlogo.cn/g?b=qq&nk=' . $qq . '&s=100';
        $urls[] = 'https://q2.qlogo.cn/g?b=qq&nk=' . $qq . '&s=100';
    }
    return $urls;
}

/**
 * 保存上传的头像
 *
 * @param array  $file   $_FILES 中的单个条目
 * @param string $scope  user / agent
 * @param int    $ownerId 账号 ID
 * @return array{ok:bool,msg:string,path:string}
 */
function avatar_save_upload(array $file, string $scope, int $ownerId): array
{
    $fail = static fn (string $msg): array => ['ok' => false, 'msg' => $msg, 'path' => ''];

    if (!avatar_scope_enabled($scope)) {
        return $fail('自定义头像功能未开启。');
    }
    if ($ownerId <= 0) {
        return $fail('账号状态异常，请重新登录。');
    }
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE) {
        return $fail('请选择要上传的头像图片。');
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return $fail('图片体积超过服务器上传限制。');
    }
    if ($err !== UPLOAD_ERR_OK) {
        return $fail('图片上传失败（错误码 ' . $err . '），请重试。');
    }
    $tmp  = (string)($file['tmp_name'] ?? '');
    $size = (int)($file['size'] ?? 0);
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return $fail('上传来源校验失败，请重新选择图片。');
    }
    if ($size <= 0) {
        return $fail('图片内容为空。');
    }
    if ($size > avatar_max_bytes()) {
        return $fail('图片不能超过 ' . round(avatar_max_bytes() / 1024) . ' KB。');
    }
    $info = @getimagesize($tmp);
    if (!is_array($info)) {
        return $fail('无法识别该文件，请上传 JPG / PNG / GIF / WEBP 图片。');
    }
    $type = (int)($info[2] ?? 0);
    $extMap = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG  => 'png',
        IMAGETYPE_GIF  => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];
    if (!isset($extMap[$type])) {
        return $fail('仅支持 JPG / PNG / GIF / WEBP 格式的图片。');
    }
    if ((int)($info[0] ?? 0) < 32 || (int)($info[1] ?? 0) < 32) {
        return $fail('图片尺寸过小，建议不小于 64×64 像素。');
    }

    $dir = ROOT_PATH . '/' . AVATAR_DIR_REL;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        return $fail('头像目录创建失败，请检查 uploads/ 写权限。');
    }
    $ht = $dir . '/.htaccess';
    if (!is_file($ht)) {
        @file_put_contents($ht, "php_flag engine off\nOptions -ExecCGI\nAddType text/plain .php .phtml .phar\n");
    }
    $name = $scope . '_' . $ownerId . '_' . bin2hex(random_bytes(6)) . '.' . $extMap[$type];
    if (!@move_uploaded_file($tmp, $dir . '/' . $name)) {
        return $fail('保存头像文件失败，请检查目录写权限。');
    }
    @chmod($dir . '/' . $name, 0644);
    return ['ok' => true, 'msg' => '头像上传成功。', 'path' => AVATAR_DIR_REL . '/' . $name];
}

/** 删除旧头像文件（仅允许 uploads/avatar/ 下的文件） */
function avatar_remove_file(string $rel): void
{
    $rel = trim(str_replace('\\', '/', $rel));
    if ($rel === '' || !str_starts_with($rel, AVATAR_DIR_REL . '/') || str_contains($rel, '..')) {
        return;
    }
    $file = ROOT_PATH . '/' . $rel;
    if (is_file($file)) {
        @unlink($file);
    }
}

/** 读取账号当前头像路径（用于替换前清理旧文件） */
function avatar_current_path(string $table, int $id): string
{
    if (!in_array($table, ['user', 'agent'], true) || $id <= 0) {
        return '';
    }
    try {
        $stmt = db()->prepare('SELECT `avatar` FROM `' . $table . '` WHERE `id`=? LIMIT 1');
        $stmt->execute([$id]);
        return (string)$stmt->fetchColumn();
    } catch (Throwable $ex) {
        return '';
    }
}
