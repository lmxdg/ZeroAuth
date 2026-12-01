<?php
// 首页模板 V7 插件元数据（杂志卡片风）
declare(strict_types=1);

return [
    'code' => 'tpl_v7',
    'name' => 'V7 杂志卡片模板',
    'cat' => 'template',
    'description' => '编辑杂志风首页：衬线大标题、便当式（Bento）卡片布局与暖色留白，适合品牌型官网与内容化呈现。',
    'version' => '1.0.0',
    'author' => '官方内置',
    'core' => 1,
    'installable' => 1,
    'status' => 2,
    'sort' => 15,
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
            'key'   => 'issue',
            'label' => '期号标签',
            'type'  => 'text',
            'hint'  => '显示在主视觉左上角，如：ISSUE 2026 / 01',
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
