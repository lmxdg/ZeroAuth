<?php
// 首页模板 V8 插件元数据（极简渐变风）
declare(strict_types=1);

return [
    'code' => 'tpl_v8',
    'name' => 'V8 极简渐变模板',
    'cat' => 'template',
    'description' => '极简渐变风首页：极光渐变背景、居中主视觉与三步接入指引，留白充足，适合追求干净的品牌落地页。',
    'version' => '1.0.0',
    'author' => '官方内置',
    'core' => 1,
    'installable' => 1,
    'status' => 2,
    'sort' => 16,
    'config' => [
        [
            'key'   => 'hero_title',
            'label' => '主标题',
            'type'  => 'text',
            'hint'  => '留空使用默认标题',
        ],
        [
            'key'   => 'hero_sub',
            'label' => '主标题副文案',
            'type'  => 'textarea',
            'hint'  => '留空使用默认描述',
        ],
        [
            'key'   => 'theme',
            'label' => '渐变配色',
            'type'  => 'select',
            'options' => ['aurora' => '极光（蓝紫）', 'sunset' => '日落（橙粉）', 'mint' => '薄荷（青绿）'],
            'hint'  => '影响页面主视觉渐变',
        ],
        [
            'key'   => 'show_query',
            'label' => '显示授权查询',
            'type'  => 'switch',
            'hint'  => '关闭后首页不展示域名查询卡片',
        ],
        [
            'key'   => 'footer_text',
            'label' => '页脚附加文字',
            'type'  => 'text',
            'hint'  => '显示在版权信息旁，如备案号',
        ],
    ],
];
