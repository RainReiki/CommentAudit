<?php
namespace Typecho\Plugin { interface PluginInterface {} }
namespace Widget {
    final class Options {
        public array $panelTable = [];
        public static function alloc(): self { static $options; return $options ?? ($options = new self()); }
    }
}
namespace Utils {
    final class Helper {
        public static int $writes = 0;
        public static function removePanel(int $index, string $file): void {
            ++self::$writes;
            $table = &\Widget\Options::alloc()->panelTable;
            $route = 'extending.php?panel=' . urlencode($file);
            $table['child'][$index] = array_values(array_filter($table['child'][$index] ?? [], static fn($panel) => $panel[2] !== $route));
        }
        public static function addMenu(string $name): int {
            $table = &\Widget\Options::alloc()->panelTable;
            $table['parent'][] = $name;
            return array_key_last($table['parent']) + 10;
        }
        public static function removeMenu(string $name): void {
            $table = &\Widget\Options::alloc()->panelTable;
            $key = array_search($name, $table['parent'] ?? [], true);
            if ($key !== false) { unset($table['parent'][$key]); }
        }
        public static function addPanel(int $index, string $file, string $title, string $subtitle, string $access): void {
            ++self::$writes;
            \Widget\Options::alloc()->panelTable['child'][$index][] = [$title, $subtitle, 'extending.php?panel=' . urlencode($file), $access];
        }
        public static function removeAction(string $name): void {}
    }
}
namespace {
    define('__TYPECHO_ROOT_DIR__', __DIR__);
    define('COMMENTAUDIT_UPDATE_DIR', sys_get_temp_dir() . '/ca-settings-' . bin2hex(random_bytes(6)));
    function _t($text) { return $text; }
    spl_autoload_register(static function ($class) {
        $prefix = 'TypechoPlugin\\CommentAudit\\';
        if (strpos($class, $prefix) === 0) { require dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php'; }
    });
    use TypechoPlugin\CommentAudit\Admin\SettingsForm;
    use TypechoPlugin\CommentAudit\Plugin;
    $count = 0;
    function check($condition, string $message): void { global $count; if (!$condition) { throw new RuntimeException($message); } ++$count; }
    $settings = Plugin::defaultSettings();
    $settings['deepseekApiKey'] = 'fixture-secret';
    $merged = SettingsForm::merge($settings, ['deepseekApiKey' => '••••', 'blockWords' => " same\nsame\n other ", 'wordScopes' => [], 'cacheTtl' => '-1', 'logRetention' => '3651']);
    check($merged['deepseekApiKey'] === 'fixture-secret', 'Mask must preserve the saved credential');
    check($merged['blockWords'] === "same\nother", 'Trim and merge duplicate rule lines');
    check($merged['wordScopes'] === [], 'An empty scope selection must save');
    check($merged['cacheTtl'] === $settings['cacheTtl'] && $merged['logRetention'] === $settings['logRetention'], 'Invalid maintenance ranges must preserve saved values');
    $merged = SettingsForm::merge($settings, ['deepseekApiKey' => '', 'cacheTtl' => '8', 'logRetention' => '91', 'advancedCommentList' => '1']);
    check($merged['deepseekApiKey'] === '', 'An explicitly cleared credential must save');
    check($merged['cacheTtl'] === 8 && $merged['logRetention'] === 90 && $merged['advancedCommentList'] === 1, 'Log retention must be capped at 90 days');
    $merged = SettingsForm::merge($settings, ['keepConfigOnDeactivate' => '0']);
    check($merged['keepConfigOnDeactivate'] === 0, 'Deactivation configuration retention preference must save');
    foreach (['model' => 'connection', 'quota' => 'system', 'updates' => 'system', 'local' => 'rules', 'policy' => 'policy', 'unknown' => 'connection'] as $old => $new) {
        check(SettingsForm::normalizePanel($old) === $new, 'Navigation alias: ' . $old);
    }
    $options = \Widget\Options::alloc();
    $options->panelTable = ['child' => [3 => [['评论审核', '', 'extending.php?panel=CommentAudit%2Fpanel.php', 'administrator']]]];
    Plugin::ensureAdminMenu();
    check(count($options->panelTable['parent']) === 1 && reset($options->panelTable['parent']) === 'AI评论审核', 'Existing installs must gain the main menu');
    check($options->panelTable['child'][3] === [], 'Remove the old management submenu');
    $writes = \Utils\Helper::$writes;
    Plugin::ensureAdminMenu();
    check(\Utils\Helper::$writes === $writes, 'Normal page views must not rewrite the menu');
    Plugin::registerAdminMenu();
    check(count($options->panelTable['parent']) === 1 && count($options->panelTable['child'][10]) === 1, 'Re-enabling must not duplicate entries');
    Plugin::deactivate();
    check($options->panelTable['parent'] === [] && $options->panelTable['child'][10] === [], 'Deactivation cleans up navigation');
    echo "Settings and navigation: {$count} checks passed\n";
}
