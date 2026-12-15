<?php

namespace TypechoPlugin\CommentAudit\Admin;

use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) { exit; }

final class Navigation
{
    public static function render(string $tab): void
    {
        $groups = [
            'overview' => ['概览', ['overview']],
            'logs' => ['审核记录', ['logs', 'history']],
            'reputation' => ['访客信誉度', ['reputation']],
        ];
        $subgroups = [
            'logs' => ['logs' => '审核日志', 'history' => '历史扫描'],
        ];
        echo '<nav class="commentaudit-nav" aria-label="AI评论审核导航">';
        $active = '';
        foreach ($groups as $destination => [$label, $members]) {
            $selected = in_array($tab, $members, true);
            if ($selected) { $active = $destination; }
            self::link($destination, $label, $selected);
        }
        echo '</nav>';
        if (isset($subgroups[$active])) {
            echo '<nav class="commentaudit-subnav" aria-label="' . $groups[$active][0] . '分类">';
            foreach ($subgroups[$active] as $destination => $label) {
                self::link($destination, $label, $tab === $destination);
            }
            echo '</nav>';
        }
    }

    public static function settingsUrl(string $section = 'rules'): string
    {
        return Options::alloc()->adminUrl('options-plugin.php?config=CommentAudit&section=' . $section, true);
    }

    public static function renderSettings(): void
    {
        echo '<header class="commentaudit-hero"><div><p class="commentaudit-eyebrow">AI评论审核 <span class="commentaudit-version">插件设置</span></p>'
            . '<h2>插件设置</h2><p>配置审核服务、评论规则和插件维护选项。</p></div>'
            . '<a class="btn" href="' . htmlspecialchars(Options::alloc()->adminUrl('extending.php?panel=CommentAudit%2Fpanel.php', true), ENT_QUOTES, 'UTF-8')
            . '">返回审核工作台 →</a></header>';
    }

    private static function link(string $tab, string $label, bool $selected): void
    {
        $url = Options::alloc()->adminUrl('extending.php?panel=CommentAudit%2Fpanel.php&tab=' . $tab, true);
        echo '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"'
            . ($selected ? ' aria-current="page"' : '') . '>' . $label . '</a>';
    }
}
