<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
?>
<div class="plairsoft-admin__preview-toolbar">
    <span class="plairsoft-admin__preview-label"><?php esc_html_e('Vista previa', 'plairsoft-integration'); ?></span>
</div>
<div id="pv-desktop" class="plairsoft-admin__preview-desktop">
    <div class="plairsoft-admin__preview-scaler" id="pv-scaler">
        <div style="--plairsoft-primary:<?php echo esc_attr($primary); ?>;--plairsoft-secondary:<?php echo esc_attr($secondary); ?>;--plairsoft-bg:<?php echo esc_attr($bg); ?>;--plairsoft-text:<?php echo esc_attr($text); ?>;--plairsoft-radius:<?php echo esc_attr($radius); ?>px;padding:20px;background:var(--plairsoft-bg);" id="pv-root">
            <?php include PLAIRSOFT_PLUGIN_DIR . 'admin/views/preview-content.php'; ?>
        </div>
    </div>
</div>
