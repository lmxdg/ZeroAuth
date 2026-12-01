<?php
// 首页模板 V6 插件元数据（深色科技风）
declare(strict_types=1);

return [
    'code' => 'tpl_v6',
    'name' => 'V6 深色科技模板',
    'cat' => 'template',
    'description' => '暗色科技风首页：霓虹渐变主视觉、终端式能力面板与数据指标条，适合开发者工具与技术型产品。',
    'version' => '1.0.0',
    'author' => '官方内置',
    'core' => 1,
    'installable' => 1,
    'status' => 2,
    'sort' => 14,
    'config' => [
        [
            'key'  => 'hero_title',
            'label' => '主标题',
            'type' => 'text',
            'hint' => '留空使用默认标题',
        ],
        [
            'key'  => 'hero_sub',
            'label' => '主标题副文案',
            'type' => 'textarea',
            'hint' => '留空使用默认描述',
        ],
        [
            'key'  => 'accent',
            'label' => '主色调',
            'type' => 'select',
            'options' => ['cyan' => '电光青', 'violet' => '霓虹紫', 'lime' => '荧光绿'],
            'hint' => '影响主视觉渐变与高亮色',
        ],
        [
            'key'  => 'show_terminal',
            'label' => '显示终端演示区',
            'type' => 'switch',
            'hint' => '关闭后隐藏右侧终端面板',
        ],
        [
            'key'  => 'show_query',
            'label' => '显示授权查询',
            'type' => 'switch',
            'hint' => '关闭后首页不展示域名查询卡片',
        ],
        [
            'key'  => 'footer_text',
            'label' => '页脚附加文字',
            'type' => 'text',
            'hint' => '显示在版权信息旁，如备案号',
        ],
    ],
];
