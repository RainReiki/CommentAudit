<?php if (!defined('__TYPECHO_ROOT_DIR__')) { exit; } ?>
<section class="commentaudit-setting-section">
    <header class="commentaudit-section-heading">
        <h3><?php _e('评论管理'); ?></h3>
        <p><?php _e('在 Typecho 评论列表中直接查看审核信息。'); ?></p>
    </header>
    <div class="commentaudit-section-body">
        <div class="commentaudit-preference-row">
            <div class="commentaudit-field-meta"><label for="ca-comment-list"><?php _e('评论列表增强'); ?></label><p class="description"><?php _e('显示审核理由、信誉、AI 置信度与快捷拉黑。'); ?></p></div>
            <div class="commentaudit-field-control"><label class="commentaudit-switch-row"><input id="ca-comment-list" type="checkbox" name="advancedCommentList" value="1"<?php if (!empty($plugin['advancedCommentList'])): ?> checked<?php endif; ?>><?php _e('启用增强'); ?></label></div>
        </div>
    </div>
</section>
<section class="commentaudit-setting-section">
    <header class="commentaudit-section-heading">
        <h3><?php _e('数据保留'); ?></h3>
        <p><?php _e('日志用于回溯审核，缓存用于减少重复调用。'); ?></p>
    </header>
    <div class="commentaudit-section-body commentaudit-maintenance-fields">
        <div class="commentaudit-preference-row">
            <div class="commentaudit-field-meta"><label for="ca-log-retention"><?php _e('日志保留天数'); ?></label><p class="description"><?php _e('默认 90 天。打开概览时清理超期日志。'); ?></p></div>
            <div class="commentaudit-field-control commentaudit-control-short"><input id="ca-log-retention" type="number" name="logRetention" min="1" max="3650" required value="<?php echo (int) $plugin['logRetention']; ?>"></div>
        </div>
        <div class="commentaudit-preference-row">
            <div class="commentaudit-field-meta"><label for="ca-cache-ttl"><?php _e('缓存有效天数'); ?></label><p class="description"><?php _e('默认 7 天，对新写入的缓存生效。'); ?></p></div>
            <div class="commentaudit-field-control commentaudit-control-short"><input id="ca-cache-ttl" type="number" name="cacheTtl" min="1" required value="<?php echo (int) $plugin['cacheTtl']; ?>"></div>
        </div>
    </div>
</section>
<section class="commentaudit-setting-section">
    <header class="commentaudit-section-heading">
        <h3><?php _e('缓存维护'); ?></h3>
        <p><?php _e('需要让相同内容重新审核时使用。'); ?></p>
    </header>
    <div class="commentaudit-section-body">
        <div class="commentaudit-preference-row">
            <div class="commentaudit-field-meta"><strong><?php _e('清空 AI 缓存'); ?></strong><p class="description"><?php _e('下次审核相同内容时重新调用 AI。'); ?></p></div>
            <div class="commentaudit-field-control"><button type="submit" class="btn" formnovalidate formaction="<?php echo $h($actionUrl('clear-cache')); ?>"><?php _e('清空缓存'); ?></button></div>
        </div>
    </div>
</section>
