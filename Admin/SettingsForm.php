<?php

namespace TypechoPlugin\CommentAudit\Admin;

use Typecho\Common;
use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Form\Element;
use Typecho\Widget\Helper\Form\Element\Checkbox;
use Typecho\Widget\Helper\Form\Element\Hidden;
use Typecho\Widget\Helper\Form\Element\Number;
use Typecho\Widget\Helper\Form\Element\Password;
use Typecho\Widget\Helper\Form\Element\Radio;
use Typecho\Widget\Helper\Form\Element\Select;
use Typecho\Widget\Helper\Form\Element\Text;
use Typecho\Widget\Helper\Form\Element\Textarea;
use Typecho\Widget\Helper\Layout;
use TypechoPlugin\CommentAudit\Plugin;
use TypechoPlugin\CommentAudit\Repository;
use Utils\Helper;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

final class SettingsForm
{
    private const RANGES = [
        'deepseekTimeout' => [1, null],
        'deepseekMaxTokens' => [1, null],
        'tokenQuota' => [0, null],
        'ipRateLimit' => [0, null],
        'ipRateWindow' => [60, null],
        'linkLimit' => [0, null],
        'englishRatioThreshold' => [1, 100, 'any'],
        'thresholdNew' => [0, 1, 'any'],
        'thresholdNormal' => [0, 1, 'any'],
        'thresholdTrusted' => [0, 1, 'any'],
        'logRetention' => [1, 90],
        'cacheTtl' => [1, null],
    ];

    public const PANELS = [
        'connection' => 'AI 服务', 'rules' => '本地拦截', 'policy' => '审核策略', 'system' => '用量与维护',
    ];

    public static function normalizePanel(string $panel): string
    {
        $aliases = ['service' => 'connection', 'model' => 'connection', 'quota' => 'system', 'local' => 'rules', 'updates' => 'system'];
        $panel = $aliases[$panel] ?? $panel;
        return isset(self::PANELS[$panel]) ? $panel : 'connection';
    }

    private const SCOPES = ['text', 'author', 'mail', 'url'];

    public static function render(Form $form, array $settings): void
    {
        $hasApiKey = trim((string) $settings['deepseekApiKey']) !== '';
        $enabled = ['1' => _t('开启'), '0' => _t('关闭')];
        $thinkingOptions = ['0' => _t('保持默认'), '1' => _t('关闭思考')];
        $groups = [
            'connection' => [_t('DeepSeek 连接'), _t('配置审核服务的地址、模型与访问凭据。'), [
                'deepseekBaseUrl' => [Text::class, _t('服务地址'), _t('支持服务根地址、/v1 或完整接口地址。默认使用 DeepSeek 官方服务。')],
                'deepseekApiKey' => [Password::class, _t('API Key'), !$hasApiKey
                    ? _t('尚未配置。填写并保存后即可测试连接。')
                    : _t('已配置。可替换为新 Key，或清空后保存。')],
                'deepseekModel' => [Text::class, _t('模型'), _t('默认 deepseek-flash。不同服务商模型名不同，保存后可点击「获取模型列表」选择。')],
                'deepseekDisableThinking' => [Select::class, _t('思考模式'), _t('关闭思考通常可缩短等待；服务商不支持时保留默认。'), $thinkingOptions],
                'deepseekTimeout' => [Number::class, _t('请求超时（秒）'), _t('默认 8 秒。')],
                'deepseekMaxTokens' => [Number::class, _t('最大 token 数'), _t('默认 1200。中转站较慢时可尝试 800。')],
                'deepseekSslVerify' => [Select::class, _t('验证 SSL 证书'), _t('验证服务端证书，建议保持开启。'), $enabled],
                'deepseekDebug' => [Select::class, _t('DeepSeek 调试日志'), _t('仅在排查连接问题时开启。'), $enabled],
            ]],
            'quota' => [_t('API 额度'), _t('限制插件调用 AI 时最多消耗多少令牌。额度用完后新评论转待审，不再请求接口。'), [
                'tokenQuota' => [Number::class, _t('令牌额度'), _t('填 0 表示不限制。按服务商返回的令牌用量统计，额度用完后新评论转待审。')],
                'quotaPeriod' => [Select::class, _t('重置周期'), '', [
                    'daily' => _t('每日'),
                    'monthly' => _t('每月'),
                    'total' => _t('不重置'),
                ]],
            ]],
            'words' => [_t('词表与匹配范围'), _t('明确违禁词直接拒绝，疑似词交给 AI 判断。'), [
                'blockWords' => [Textarea::class, _t('明确违禁词'), _t('每行一个词。')],
                'suspectWords' => [Textarea::class, _t('疑似敏感词'), _t('每行一个词。')],
                'wordScopes' => [Checkbox::class, _t('检查哪些字段'), _t('可多选。'), array_combine(
                    self::SCOPES, [_t('评论内容'), _t('昵称'), _t('邮箱'), _t('网址')]
                )],
            ]],
            'blacklist' => [_t('黑名单'), _t('命中任一名单的评论会被直接拒绝。'), [
                'ipBlacklist' => [Textarea::class, _t('IP 黑名单'), _t('每行一个 IP 或 CIDR，例如 192.0.2.0/24。')],
                'emailBlacklist' => [Textarea::class, _t('邮箱黑名单'), _t('每行一个邮箱或域名，例如 *@example.com。')],
                'urlBlacklist' => [Textarea::class, _t('网址黑名单'), _t('每行一个域名、通配子域名或 URL 前缀。')],
            ]],
            'language' => [_t('非中文评论'), _t('仅检查评论正文。无中文且英文字母占比达到阈值时触发，不影响含中文评论。'), [
                'englishRuleAction' => [Select::class, _t('非中文评论处理'), _t('只针对不含汉字且英文占比达到阈值的正文。'), [
                    'off' => _t('关闭'), 'reject' => _t('直接拒绝'), 'ai' => _t('继续 AI 审核'),
                ]],
                'englishRatioThreshold' => [Number::class, _t('英文占比阈值（%）'), _t('英文字母占正文非空白字符的比例。范围 1–100，默认 80。')],
            ]],
            'precheck' => [_t('频率与链接'), _t('在提交给 AI 之前检查同一 IP 的发评频率和评论中的链接数。'), [
                'ipRateLimit' => [Number::class, _t('同一 IP 评论数上限'), _t('填 0 可关闭频率限制。')],
                'ipRateWindow' => [Number::class, _t('统计窗口（秒）'), _t('最短 60 秒，默认 600 秒。')],
                'linkLimit' => [Number::class, _t('链接数量上限'), _t('超过上限后会标记为疑似，交给 AI 判断。')],
            ]],
            'policy' => [_t('AI 审核阈值'), _t('AI 判定拦截且达到对应置信度时直接拒绝。AI 调用失败时转待审。'), [
                'identityProtection' => [Select::class, _t('自动检查身份信息'),
                    _t('结合 AI 与本地身份检查，风险 3–5 分待审、6 分起拒绝；AI 失败时转待审。'), $enabled],
                'thresholdNew' => [Number::class, _t('新用户'), _t('默认 0.7。')],
                'thresholdNormal' => [Number::class, _t('普通用户'), _t('默认 0.8。')],
                'thresholdTrusted' => [Number::class, _t('老访客'), _t('默认 0.9。')],
            ]],
        ];

        // Follow configuration dependencies: provider, model behavior, spending, diagnostics.
        $connectionFields = $groups['connection'][2];
        $groups['connection'] = [_t('服务连接'), _t('先填写服务商的接口地址和访问密钥。'),
            array_intersect_key($connectionFields, array_flip(['deepseekBaseUrl', 'deepseekApiKey']))];
        $groups['model'] = [_t('模型与请求'), _t('选择审核模型，再按响应速度调整请求参数。'),
            array_intersect_key($connectionFields, array_flip(['deepseekModel', 'deepseekDisableThinking', 'deepseekTimeout', 'deepseekMaxTokens']))];
        $groups['model'][2]['deepseekModel'][2] = _t('填写服务商支持的模型名，也可从列表选择。');
        $groups['quota'][0] = _t('用量与额度');
        $groups['quota'][1] = _t('按周期设置总调用额度。达到上限后，评论转待审。');
        $groups['security'] = [_t('安全与诊断'), _t('证书验证建议保持开启；仅在排查连接问题时开启调试日志。'),
            array_intersect_key($connectionFields, array_flip(['deepseekSslVerify', 'deepseekDebug']))];
        $groups['words'][0] = _t('关键词过滤');
        $groups['policy'][0] = _t('身份与信誉策略');
        $groups['policy'][1] = _t('结合身份风险和访客信誉决定是否放行。AI 拦截置信度达到对应阈值时拒绝。');
        $groups['policy'][2] = ['identityProtection' => $groups['policy'][2]['identityProtection']] + [
            'thresholdNew' => [Number::class, _t('新用户'), _t('尚无通过记录 · 默认 0.7')],
            'thresholdNormal' => [Number::class, _t('普通用户'), _t('通过 1–2 条 · 默认 0.8')],
            'thresholdTrusted' => [Number::class, _t('老访客'), _t('通过至少 3 条 · 默认 0.9')],
        ];
        $categories = [
            'connection' => ['connection', 'model', 'security'],
            'rules' => ['words', 'blacklist'], 'policy' => ['precheck', 'language', 'policy'],
            'system' => ['quota', 'maintenance', 'updates'],
        ];

        $form->setAttribute('class', 'commentaudit-scope commentaudit-config');
        $form->addItem(self::html(
            '<link rel="stylesheet" href="' . self::escape(Plugin::assetUrl('admin.css')) . '">'
            . '<script src="' . self::escape(Plugin::assetUrl('settings.js')) . '" defer></script>'
        ));

        $tabs = '';
        $navigationGroups = ['connection' => ['01', 'AI 服务'], 'rules' => ['02', '评论审核'], 'system' => ['03', '管理与维护']];
        $navigationHints = [
            'connection' => '连接、模型与安全诊断',
            'rules' => '关键词与各类黑名单', 'policy' => '频率、语言与访客信誉',
            'system' => '调用额度、数据与更新',
        ];
        foreach (self::PANELS as $id => $title) {
            if (isset($navigationGroups[$id])) {
                if ($tabs !== '') { $tabs .= '</div>'; }
                [$number, $groupTitle] = $navigationGroups[$id];
                $tabs .= '<div class="commentaudit-settings-nav-group" role="presentation">'
                    . '<span class="commentaudit-settings-nav-label"><span aria-hidden="true">' . $number . '</span>' . $groupTitle . '</span>';
            }
            $tabs .= '<button type="button" class="btn" role="tab" id="ca-tab-' . $id
                . '" aria-label="' . self::escape($title) . '" aria-controls="ca-category-' . $id . '"><span class="commentaudit-nav-item-title">'
                . self::escape($title) . '</span><span class="commentaudit-nav-item-hint">' . $navigationHints[$id] . '</span></button>';
        }
        $tabs .= '</div>';
        $layout = new Layout('div', ['class' => 'commentaudit-settings-layout']);
        $layout->addItem(self::html('<nav class="commentaudit-config-tabs" role="tablist" aria-orientation="vertical" aria-label="插件设置分类" hidden>' . $tabs . '</nav>'));
        $content = new Layout('div', ['class' => 'commentaudit-settings-content']);
        $form->addItem(self::html('<input type="hidden" name="settingsGroup" value="connection">'));
        $options = \Widget\Options::alloc();
        $plugin = $settings;
        $h = static fn($value) => self::escape((string) $value);
        $actionUrl = static fn($action) => Helper::security()->getIndex('/action/comment-audit?do=' . $action);
        $visible = [];
        foreach ($categories as $category => $members) {
            $categoryPanel = new Layout('div', ['id' => 'ca-category-' . $category, 'class' => 'commentaudit-config-panel commentaudit-settings-surface']);
            foreach ($members as $id) {
                if (in_array($id, ['maintenance', 'updates'], true)) {
                    ob_start();
                    require __DIR__ . '/' . ($id === 'maintenance' ? 'maintenance-panel.php' : 'update-panel.php');
                    $categoryPanel->addItem(self::html(ob_get_clean()));
                    continue;
                }
                [$title, $description, $fields] = $groups[$id];
                $section = new Layout('section', ['id' => 'ca-' . $id, 'class' => 'commentaudit-setting-section']);
                $section->addItem(self::html(
                    '<header class="commentaudit-section-heading"><h3>' . self::escape($title) . '</h3><p>' . self::escape($description) . '</p></header>'
                ));
                $body = new Layout('div', ['class' => 'commentaudit-section-body']);
                $grid = new Layout('div', ['class' => 'commentaudit-config-grid']);
                foreach ($fields as $name => $field) {
                    $input = self::input($name, $settings[$name], $field);
                    if ($name === 'deepseekModel') {
                        $input->input->setAttribute(
                            'data-commentaudit-models',
                            Helper::security()->getIndex('/action/comment-audit?do=models')
                        );
                    }
                    if ($name === 'deepseekApiKey') {
                        $input->description($hasApiKey ? _t('密钥已保存，可替换或清空。') : _t('填写服务商提供的 API Key。'));
                    }
                    self::arrangeField($input);
                    if ($name === 'deepseekModel') {
                        foreach ($input->getItems() as $container) {
                            foreach ($container->getItems() as $item) {
                                if ($item->getAttribute('class') !== 'commentaudit-field-control') { continue; }
                                $item->addItem(self::html(
                                    '<div class="commentaudit-model-action"><button type="button" class="btn" data-commentaudit-models-button'
                                    . (!$hasApiKey ? ' disabled' : '') . '>获取模型列表</button>'
                                    . '<span class="commentaudit-service-result" role="status" data-commentaudit-models-result></span></div>'
                                ));
                            }
                        }
                    }
                    $form->addInput($input);
                    $form->removeItem($input);
                    $grid->addItem($input);
                    $visible[$name] = true;
                }
                $body->addItem($grid);
                if ($id === 'quota') { $body->addItem(self::html(self::quotaSummary($settings))); }
                if ($id === 'security') {
                    $body->addItem(self::html(
                        '<div class="commentaudit-service-tools commentaudit-connection-test"><button type="button" class="btn" data-commentaudit-test="'
                        . self::escape(Helper::security()->getIndex('/action/comment-audit?do=test-connection'))
                        . '"' . (!$hasApiKey ? ' disabled' : '') . '>测试连接</button>'
                        . '<p class="commentaudit-service-help">' . ($hasApiKey ? '测试已保存的地址、密钥和模型是否可用。' : '填写并保存地址、密钥和模型后可测试。') . '</p>'
                        . '<p class="commentaudit-service-result" role="status" data-commentaudit-test-result></p>'
                        . '</div>'
                    ));
                }
                $section->addItem($body);
                $categoryPanel->addItem($section);
            }
            $content->addItem($categoryPanel);
        }
        $layout->addItem($content);
        $form->addItem($layout);

        $form->addItem(self::html(
            '<div class="commentaudit-config-footer">'
            . '<span role="status" data-commentaudit-save-status>所有分类统一保存，切换分类会保留当前输入。</span></div>'
        ));

        // Typecho calls getInput() for every stored key, including ones managed elsewhere.
        // Register those keys without emitting fields or copying stored values into the page.
        self::registerStoredInputs($form, array_diff_key($settings, $visible));
    }

    /** One consistent field structure keeps labels, descriptions and controls aligned. */
    private static function arrangeField(Element $input): void
    {
        $input->setAttribute('class', trim((string) $input->getAttribute('class') . ' commentaudit-setting-field'));
        foreach ($input->getItems() as $container) {
            if ($container->getTagName() !== 'li') { continue; }
            $meta = new Layout('div', ['class' => 'commentaudit-field-meta']);
            $controls = new Layout('div', ['class' => 'commentaudit-field-control']);
            $descriptions = [];
            foreach ($container->getItems() as $item) {
                $container->removeItem($item);
                if ($item->getAttribute('class') === 'description') { $descriptions[] = $item; }
                else { ($item->getTagName() === 'label' ? $meta : $controls)->addItem($item); }
            }
            foreach ($descriptions as $description) { $controls->addItem($description); }
            if ($input instanceof Number || $input instanceof Select) {
                $controls->setAttribute('class', 'commentaudit-field-control commentaudit-control-short');
            }
            $container->addItem($meta);
            $container->addItem($controls);
        }
    }

    public static function registerStoredInputs(Form $form, array $settings): void
    {
        foreach (array_keys($settings) as $name) {
            $input = new class ($name) extends Hidden {
                public function value($value): Element
                {
                    return $this;
                }
            };
            $form->addInput($input);
            $form->removeItem($input);
        }
    }

    public static function merge(array $settings, array $submitted): array
    {
        $key = $submitted['deepseekApiKey'] ?? null;
        // A field containing masking characters must never replace the stored key.
        if (is_string($key) && strpos($key, '•') === false) {
            $settings['deepseekApiKey'] = trim($key);
        }

        foreach (['blockWords', 'suspectWords', 'ipBlacklist', 'emailBlacklist', 'urlBlacklist'] as $name) {
            if (is_string($submitted[$name] ?? null)) {
                $lines = preg_split('/\r\n|\r|\n/', $submitted[$name]);
                $lines = array_filter(array_map('trim', $lines), static fn ($line) => $line !== '');
                $settings[$name] = implode("\n", array_unique($lines));
            }
        }

        foreach (['deepseekModel', 'deepseekBaseUrl'] as $name) {
            if (is_string($submitted[$name] ?? null) && trim($submitted[$name]) !== '') {
                $settings[$name] = trim($submitted[$name]);
            }
        }

        foreach (['deepseekSslVerify', 'deepseekDisableThinking', 'deepseekDebug', 'identityProtection', 'advancedCommentList', 'keepConfigOnDeactivate'] as $name) {
            $value = $submitted[$name] ?? null;
            if (in_array($value, ['0', '1', 0, 1], true)) {
                $settings[$name] = (int) $value;
            }
        }

        if (is_array($submitted['wordScopes'] ?? null)) {
            $scopes = array_filter($submitted['wordScopes'], 'is_string');
            $settings['wordScopes'] = array_values(array_intersect(self::SCOPES, $scopes));
        }

        $languageAction = $submitted['englishRuleAction'] ?? null;
        if (in_array($languageAction, ['off', 'reject', 'ai'], true)) {
            $settings['englishRuleAction'] = $languageAction;
        }

        $quotaPeriod = $submitted['quotaPeriod'] ?? null;
        if (in_array($quotaPeriod, ['daily', 'monthly', 'total'], true)) {
            $settings['quotaPeriod'] = $quotaPeriod;
        }

        foreach (self::RANGES as $name => $range) {
            [$min, $max] = $range;
            if ($name === 'cacheTtl') { $max = intdiv(PHP_INT_MAX - time(), 86400); }
            $value = $submitted[$name] ?? null;
            if (is_numeric($value) && $value >= $min && ($max === null || $value <= $max)) {
                $settings[$name] = isset($range[2]) ? (float) $value : (int) $value;
            }
        }
        return $settings;
    }

    /**
     * 额度填写建议与当前周期用量。
     *
     * @param array $settings
     * @return string
     */
    private static function quotaSummary(array $settings): string
    {
        $quota = max(0, (int) ($settings['tokenQuota'] ?? 0));
        try {
            $usage = Repository::getTokenUsage((string) ($settings['quotaPeriod'] ?? 'monthly'));
        } catch (\Throwable $e) {
            $usage = ['tokens' => null];
        }
        $usageAvailable = $usage['tokens'] !== null;
        $used = max(0, (int) ($usage['tokens'] ?? 0));
        $percent = $quota > 0 ? min(100, (int) round($used / max(1, $quota) * 100)) : 0;
        $remaining = $quota > 0 ? max(0, $quota - $used) : null;
        $reached = $quota > 0 && $used >= $quota;

        $period = ['daily' => '今日已用', 'monthly' => '本月已用', 'total' => '累计已用'][$settings['quotaPeriod'] ?? 'monthly'] ?? '本期已用';
        $html = '<section class="commentaudit-budget-summary" aria-label="额度使用情况">'
            . '<dl class="commentaudit-budget-metrics"><div><dt>' . self::escape($period) . '</dt><dd>'
            . ($usageAvailable ? self::escape(number_format($used)) . '<small>tokens</small>' : '暂不可用')
            . '</dd></div><div><dt>额度上限</dt><dd>'
            . ($quota > 0 ? self::escape(number_format($quota)) . '<small>tokens</small>' : '不限制')
            . '</dd></div></dl>';
        if ($quota > 0 && $usageAvailable) {
            $html .= '<div class="commentaudit-quota-meter' . ($reached ? ' is-reached' : '') . '" role="progressbar" aria-label="额度使用比例" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' . $percent . '">'
                . '<span style="width:' . $percent . '%"></span></div>'
                . '<p class="commentaudit-budget-note">' . ($reached ? '额度已用完，新评论将转待审。' : '已用 ' . $percent . '% · 剩余 ' . self::escape(number_format((int) $remaining)) . ' tokens') . '</p>';
        } elseif (!$usageAvailable) {
            $html .= '<p class="commentaudit-budget-note">暂时无法读取用量，请稍后刷新。</p>';
        }
        $html .= '<details class="commentaudit-budget-help"><summary>额度说明</summary>'
            . '<div><p>用量按已保存的额度与重置周期统计。</p><p>额度填 0 表示不限制；达到上限后，评论转待审。每日或每月自动重置，累计用量不自动重置。</p>'
            . '<p>每月额度可按评论数 × 5,000 × 1.2 估算。例如 300 条评论约 1,800,000 tokens；实际消耗以服务商返回为准。</p></div></details></section>';
        return $html;
    }

    private static function input(string $name, $value, array $field): Element
    {
        [$type, $label, $description] = $field;
        if ($type === Password::class) {
            // Typecho reapplies stored values before rendering. A saved credential must stay server-side.
            $input = new class ($name, null, $value, $label, $description) extends Password {
                public function value($value): Element
                {
                    return parent::value(str_repeat('•', Common::strLen(trim((string) $value))));
                }
            };
            $input->input->setAttribute('autocomplete', 'new-password');
        } else {
            $input = new $type($name, $field[3] ?? null, $value, $label, $description);
        }

        if ($input instanceof Checkbox) {
            $input->multiMode();
            $input->setAttribute('class', 'typecho-option commentaudit-choice commentaudit-span');
            $input->setAttribute('role', 'group')->setAttribute('aria-label', self::escape($label));
        } elseif ($input instanceof Radio) {
            $input->setAttribute('class', 'typecho-option commentaudit-choice');
            $input->setAttribute('role', 'group')->setAttribute('aria-label', self::escape($label));
        } elseif ($input instanceof Textarea) {
            $input->input->setAttribute('rows', '4');
        } elseif (isset(self::RANGES[$name])) {
            $range = self::RANGES[$name];
            $input->input->setAttribute('min', (string) $range[0]);
            if ($range[1] !== null) {
                $input->input->setAttribute('max', (string) $range[1]);
            }
            if (isset($range[2])) {
                $input->input->setAttribute('step', $range[2]);
            }
        }
        return $input;
    }

    private static function html(string $html): Layout
    {
        $layout = new Layout();
        return $layout->html($html);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
