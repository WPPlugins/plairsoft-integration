<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * Card Design: Minimal — clean, text-focused, subtle image
 */
?>
<a href="<?php echo esc_url($game_url); ?>" class="plairsoft-card-minimal">
    <div class="plairsoft-card-minimal__left">
        <div class="plairsoft-card-minimal__date">
            <span class="plairsoft-card-minimal__day"><?php echo esc_html($day); ?></span>
            <span class="plairsoft-card-minimal__month"><?php echo esc_html($month); ?></span>
        </div>
    </div>
    <div class="plairsoft-card-minimal__center">
        <h3 class="plairsoft-card-minimal__name"><?php echo esc_html($game['name'] ?? __('Partida', 'plairsoft-integration')); ?></h3>
        <div class="plairsoft-card-minimal__info">
            <?php if ($start): ?>
                <span><?php echo esc_html($time); ?></span>
            <?php endif; ?>
            <?php if ($max > 0): ?>
                <span><?php echo esc_html("{$count}/{$max}"); ?></span>
            <?php endif; ?>
            <span class="plairsoft-card-minimal__status plairsoft-card-minimal__status--<?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_label); ?></span>
        </div>
    </div>
    <div class="plairsoft-card-minimal__right">
        <?php if ($show_price && $price > 0): ?>
            <span class="plairsoft-card-minimal__price"><?php echo esc_html(plairsoft_money($final_price, plairsoft_currency($game), 0)); ?></span>
        <?php elseif ($show_price): ?>
            <span class="plairsoft-card-minimal__price plairsoft-card-minimal__price--free"><?php esc_html_e('Gratis', 'plairsoft-integration'); ?></span>
        <?php endif; ?>
        <?php if ($cover): ?>
            <div class="plairsoft-card-minimal__thumb">
                <?php if (!empty($cover_is_poster)): ?><img src="<?php echo esc_url($cover); ?>" alt="" aria-hidden="true" loading="lazy" class="plairsoft-cartel-fondo" /><?php endif; ?>
                <img src="<?php echo esc_url($cover); ?>" alt="" loading="lazy"<?php echo !empty($cover_is_poster) ? ' class="plairsoft-cartel"' : ''; ?> />
            </div>
        <?php endif; ?>
    </div>
</a>
