<?php
// 检测更新：拉取 GitHub 最新 Releases 与本地版本比较，发现新版则提示
declare(strict_types=1);

const UPDATE_CHECK_TTL = 21600;      // 正常缓存 6 小时
const UPDATE_CHECK_TTL_FAIL = 1800;  // 拉取失败缓存 30 分钟，避免频繁请求 GitHub API

// 拉取最新版本信息（带本地缓存；$force=true 强制重新拉取）
function update_check_fetch(bool $force = false): array
{
    static $cache = null;
    if ($cache !== null && !$force) {
        return $cache;
    }
    $cacheFile = RUNTIME_PATH . '/update_check.json';
    if (!$force && is_file($cacheFile)) {
        $j = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($j)) {
            $checkedAt = (int)($j['checked_at'] ?? 0);
            $ttl = !empty($j['ok']) ? UPDATE_CHECK_TTL : UPDATE_CHECK_TTL_FAIL;
            if ($checkedAt > 0 && (time() - $checkedAt) < $ttl) {
                return $cache = $j;
            }
        }
    }

    $result = ['ok' => false, 'checked_at' => time(), 'version' => '', 'tag' => '', 'url' => '', 'name' => '', 'published_at' => '', 'summary' => '', 'zip_url' => '', 'zip_name' => '', 'zip_size' => 0];
    $api = '';
    if (defined('PRODUCT_GITHUB') && PRODUCT_GITHUB !== '') {
        $repo = trim(parse_url(PRODUCT_GITHUB, PHP_URL_PATH) ?? '', '/');
        $api = 'https://api.github.com/repos/' . $repo . '/releases/latest';
    }
    if ($api !== '' && function_exists('http_get')) {
        // 直连失败时按镜像顺序重试（部分加速节点同样支持 api.github.com 转发）
        $candidates = [$api];
        foreach (update_mirror_list() as $m) {
            if (($m['prefix'] ?? '') !== '') {
                $candidates[] = $m['prefix'] . $api;
            }
        }
        $raw = false;
        foreach ($candidates as $tryUrl) {
            $raw = http_get($tryUrl, 8, ['User-Agent: ZeroAuth-UpdateCheck', 'Accept: application/vnd.github+json']);
            if (is_string($raw) && $raw !== '' && str_contains($raw, 'tag_name')) {
                break;
            }
            $raw = false;
        }
        if (is_string($raw) && $raw !== '') {
            $j = json_decode($raw, true);
            if (is_array($j) && isset($j['tag_name'])) {
                $tag = trim((string)$j['tag_name']);
                $result['ok'] = true;
                $result['tag'] = $tag;
                $result['version'] = ltrim($tag, "vV \t\n\r");
                $result['url'] = (string)($j['html_url'] ?? PRODUCT_GITHUB . '/releases');
                $result['name'] = mb_substr(trim((string)($j['name'] ?? '')), 0, 100);
                $result['published_at'] = trim((string)($j['published_at'] ?? ''));
                $body = trim((string)($j['body'] ?? ''));
                $result['summary'] = mb_substr(preg_replace('/\r\n|\r/', "\n", $body) ?? '', 0, 400);
                // 捕获 Release 附件中的 zip 安装包（一键更新用），优先体积最大的 zip 资产
                $zip = ['url' => '', 'name' => '', 'size' => 0];
                foreach ((array)($j['assets'] ?? []) as $asset) {
                    if (!is_array($asset)) {
                        continue;
                    }
                    $aUrl = trim((string)($asset['browser_download_url'] ?? ''));
                    $aName = trim((string)($asset['name'] ?? ''));
                    if ($aUrl === '' || strtolower(pathinfo($aName, PATHINFO_EXTENSION)) !== 'zip') {
                        continue;
                    }
                    if ((int)($asset['size'] ?? 0) >= $zip['size']) {
                        $zip = ['url' => $aUrl, 'name' => $aName, 'size' => (int)($asset['size'] ?? 0)];
                    }
                }
                $result['zip_url'] = $zip['url'];
                $result['zip_name'] = $zip['name'];
                $result['zip_size'] = $zip['size'];
            }
        }
    }
    @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $cache = $result;
}

// 是否发现新版本（远程版本号高于本地 PRODUCT_VERSION）
function update_has_new(): bool
{
    $r = update_check_fetch();
    if (empty($r['ok']) || ($r['version'] ?? '') === '') {
        return false;
    }
    return version_compare((string)$r['version'], (string)PRODUCT_VERSION, '>');
}

// 一键更新安装包来源：优先 Release zip 资产，缺失时回退仓库源码 zip（codeload）
// $mirror 为下载源标识（github / ghfast / ghproxy），非直连时自动加镜像前缀
function update_zip_source(array $info, string $mirror = ''): array
{
    $url  = '';
    $name = '';
    $size = 0;
    $from = '';
    if (($info['zip_url'] ?? '') !== '') {
        $url  = (string)$info['zip_url'];
        $name = (string)$info['zip_name'];
        $size = (int)$info['zip_size'];
        $from = 'release';
    } elseif (defined('PRODUCT_GITHUB') && PRODUCT_GITHUB !== '' && ($info['tag'] ?? '') !== '') {
        $repo = trim(parse_url(PRODUCT_GITHUB, PHP_URL_PATH) ?? '', '/');
        $url  = 'https://codeload.github.com/' . $repo . '/zip/refs/tags/' . rawurlencode((string)$info['tag']);
        $name = $repo . '-' . (string)$info['tag'] . '.zip';
        $size = 0;
        $from = 'source';
    }
    $raw = $url;
    if ($url !== '' && $mirror !== '') {
        $url = update_mirror_apply($url, $mirror);
    }
    return ['url' => $url, 'raw' => $raw, 'name' => $name, 'size' => $size, 'from' => $from, 'mirror' => $mirror];
}

/**
 * 可用下载源清单
 * 直连 GitHub 与两个公共加速镜像，命中率由高到低排列，供更新时由用户自行选择
 */
function update_mirror_list(): array
{
    return [
        'github' => [
            'name'   => 'GitHub 直连',
            'prefix' => '',
            'desc'   => '官方源，海外服务器 / 可直连环境首选',
            'host'   => 'github.com',
        ],
        'ghfast' => [
            'name'   => 'ghfast.top 加速',
            'prefix' => 'https://ghfast.top/',
            'desc'   => '国内加速节点，下载 Release 附件速度较快',
            'host'   => 'ghfast.top',
        ],
        'ghproxy' => [
            'name'   => 'gh-proxy.com 加速',
            'prefix' => 'https://gh-proxy.com/',
            'desc'   => '国内备用加速线路，直连与主镜像均失败时使用',
            'host'   => 'gh-proxy.com',
        ],
    ];
}

/** 校验下载源标识，非法值回退为直连 */
function update_mirror_normalize(string $mirror): string
{
    $list = update_mirror_list();
    return isset($list[$mirror]) ? $mirror : 'github';
}

/** 按下载源拼接最终下载地址（仅 GitHub 域名加前缀，其他地址原样返回） */
function update_mirror_apply(string $url, string $mirror): string
{
    $mirror = update_mirror_normalize($mirror);
    $list = update_mirror_list();
    $prefix = (string)($list[$mirror]['prefix'] ?? '');
    if ($prefix === '' || $url === '') {
        return $url;
    }
    if (!preg_match('#^https?://#i', $url)) {
        return $url;
    }
    // 已带前缀（重复调用）时不再叠加
    if (str_starts_with($url, $prefix)) {
        return $url;
    }
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    if (!in_array($host, ['github.com', 'codeload.github.com', 'objects.githubusercontent.com', 'api.github.com'], true)) {
        return $url;
    }
    return $prefix . $url;
}

