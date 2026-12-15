<?php
namespace Typecho\Plugin { interface PluginInterface {} }
namespace TypechoPlugin\CommentAudit {
    class Repository {
        public static function reputation($comment) { return ['computed_level' => 'new']; }
        public static function recentIpCount(...$args) { return 0; }
        public static function duplicateCount(...$args) { return 0; }
    }
}
namespace TypechoPlugin\CommentAudit\Ai {
    class DeepSeekClient {
        public static $calls = 0;
        public static $fail = false;
        public static $result = null;
        public static $lastFeatures = [];
        public static function audit(...$args) {
            ++self::$calls;
            self::$lastFeatures = $args[2] ?? [];
            return self::$fail ? ['error' => true, 'reason' => 'ai_missing_key']
                : (self::$result ?? ['decision' => 'pass', 'category' => 'normal', 'confidence' => 0.95]);
        }
    }
}
namespace {
    define('__TYPECHO_ROOT_DIR__', __DIR__);
    define('COMMENTAUDIT_UPDATE_DIR', sys_get_temp_dir() . '/ca-language-' . getmypid());
    function _t($text) { return $text; }
    spl_autoload_register(static function ($class) {
        $prefix = 'TypechoPlugin\\CommentAudit\\';
        if (strpos($class, $prefix) === 0) { require dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; }
    });
    use TypechoPlugin\CommentAudit\Plugin;
    use TypechoPlugin\CommentAudit\Engine;
    use TypechoPlugin\CommentAudit\Rule\LocalPrecheck;
    use TypechoPlugin\CommentAudit\Admin\SettingsForm;
    use TypechoPlugin\CommentAudit\Ai\DeepSeekClient;

    $count = 0;
    function check($condition, $message) {
        global $count;
        if (!$condition) { throw new RuntimeException($message); }
        ++$count;
    }
    $settings = Plugin::defaultSettings();
    $settings['identityProtection'] = 0;
    check(!LocalPrecheck::englishRule('Hello', $settings)['matched'], 'Disabled by default');
    $settings['englishRuleAction'] = 'reject';
    foreach ([['Hello world!', true], ['AAAA1', true], ['AAA11', false], ['中文 Hello world', false],
        ['&#20013;Hello', false], ['<p>Hello&nbsp;world</p>', true], ['123456', false], ['😀😀', false],
        ['', false], ['  \t ', false], ['éééé', false], ["A\u{1F600}", false], ['𠀀Hello', false],
        ["\xFFABC", false]] as [$text, $matched]) {
        check(LocalPrecheck::englishRule($text, $settings)['matched'] === $matched, 'Language case: ' . bin2hex($text));
    }
    $settings['englishRatioThreshold'] = 100;
    check(LocalPrecheck::englishRule('Hello world', $settings)['matched'], '100% alphabetic');
    check(!LocalPrecheck::englishRule('Hello!', $settings)['matched'], 'Punctuation counts');
    $settings['englishRatioThreshold'] = 80;
    $result = Engine::decide(['text' => 'AAAA1'], [], $settings);
    check($result['decision'] === 'rejected' && $result['reason_code'] === 'local_english_ratio', 'Hard reject');
    check(DeepSeekClient::$calls === 0, 'Hard reject never calls AI');
    $settings['englishRuleAction'] = 'ai';
    $result = Engine::decide(['text' => 'Hello world!'], [], $settings);
    check($result['decision'] === 'approved' && in_array('english_ratio', $result['flags']), 'AI continuation');
    check(DeepSeekClient::$calls === 1, 'AI called once');
    DeepSeekClient::$fail = true;
    check(Engine::decide(['text' => 'Hello world!'], [], $settings)['decision'] === 'waiting', 'AI failure remains waiting');
    DeepSeekClient::$fail = false;
    DeepSeekClient::$result = [
        'decision' => 'review', 'category' => 'ad', 'confidence' => 0.72,
        'on_topic' => false, 'faithful' => true,
    ];
    $linkedAd = '产房视角挺重要，<a href="https://stadium-view.example/" target="_blank">stadium view</a> 上找找感觉。';
    check(LocalPrecheck::hasLinkMarkup($linkedAd), 'HTML anchor survives link signal detection');
    check(LocalPrecheck::linkCount($linkedAd) === 1, 'HTML href counts before tag stripping');
    check(LocalPrecheck::linkCount('<a href="/guide">文章内链接</a>') === 0, 'Relative internal links are not counted as advertising links');
    $result = Engine::decide(['text' => $linkedAd], ['title' => '分娩体验'], $settings);
    check($result['decision'] === 'rejected' && $result['reason_code'] === 'ai_linked_offtopic_ad', 'Off-topic linked ad is rejected at trust threshold');
    check(!empty(DeepSeekClient::$lastFeatures['has_link_markup']), 'AI receives original-link signal');

    DeepSeekClient::$result['confidence'] = 0.69;
    check(Engine::decide(['text' => $linkedAd], ['title' => '分娩体验'], $settings)['decision'] === 'waiting', 'Low-confidence linked ad remains review');
    DeepSeekClient::$result['confidence'] = 0.72;
    check(Engine::decide(['text' => '产房视角挺重要，stadium view 上找找感觉。'], ['title' => '分娩体验'], $settings)['decision'] === 'waiting', 'Unlinked off-topic brand is not auto-rejected');
    DeepSeekClient::$result['on_topic'] = true;
    check(Engine::decide(['text' => $linkedAd], ['title' => 'stadium view 观赛指南'], $settings)['decision'] === 'waiting', 'On-topic link is not auto-rejected');
    DeepSeekClient::$result = null;
    $settings['blockWords'] = 'Hello';
    check(Engine::decide(['text' => 'Hello world!'], [], $settings)['reason_code'] === 'local_block_word', 'Blacklist precedence');
    $settings['blockWords'] = '';
    check(Engine::preview(['text' => 'Hello world!'], [], $settings, false)['reason_code'] === 'history_english_ai', 'Local scan requires AI');
    $settings['englishRuleAction'] = 'reject';
    check(Engine::preview(['text' => 'Hello world!'], [], $settings, false)['decision'] === 'rejected', 'Historical hard rule');
    $merged = SettingsForm::merge($settings, ['englishRuleAction' => 'invalid', 'englishRatioThreshold' => 0]);
    check($merged['englishRuleAction'] === 'reject' && $merged['englishRatioThreshold'] === 80, 'Invalid settings ignored');
    $merged = SettingsForm::merge($settings, ['englishRuleAction' => 'ai', 'englishRatioThreshold' => '82.5']);
    check($merged['englishRuleAction'] === 'ai' && $merged['englishRatioThreshold'] === 82.5, 'Settings merge');
    check($merged['deepseekApiKey'] === $settings['deepseekApiKey'], 'Unrelated settings preserved');
    echo "Language: {$count} checks passed\n";
}
