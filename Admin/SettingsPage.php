<?php

namespace TypechoPlugin\CommentAudit\Admin;

use Typecho\Widget\Helper\Form;
use Typecho\Widget\Helper\Layout;
use TypechoPlugin\CommentAudit\Plugin;
use TypechoPlugin\CommentAudit\Update\Guard;
use Utils\Helper;
use Widget\Options;

if (!defined('__TYPECHO_ROOT_DIR__')) { exit; }

final class SettingsPage
{
    public static function render(Form $form, array $plugin): void
    {
        $options = Options::alloc();
        $h = static fn($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $actionUrl = static fn($action) => Helper::security()->getIndex('/action/comment-audit?do=' . $action);
        ob_start();
        echo '<link rel="stylesheet" href="' . $h(Plugin::assetUrl('admin.css')) . '">';
        echo '<link rel="stylesheet" href="' . $h(Plugin::assetUrl('settings.css')) . '">';
        Navigation::renderSettings();
        $form->addItem((new Layout())->html(ob_get_clean()));

        $form->setAction($actionUrl('save-settings'));
        $form->setAttribute('data-initial-panel', $options->request->get('section') === 'system' ? 'system' : 'connection');
        $form->setAttribute('data-update-pending', Guard::pending() ? '1' : '0');
        SettingsForm::render($form, $plugin);
        $form->setAttribute('class', $form->getAttribute('class') . ' commentaudit-settings-host');
    }
}
