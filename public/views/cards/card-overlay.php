<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * Card Design: Overlay — dark card, all info on top of image
 * Variables: $game, $game_url, $start, $max, $count, $status_class, $status_label,
 *            $final_price, $price, $offer, $cover, $day, $month, $time, $date_full,
 *            $show_excerpt, $show_price, $s, $field_cover
 */
$field_name_card = $game['field']['name'] ?? '';
$field_score_card = $game['field']['score'] ?? null;
$field_logo_card = $game['field']['logo']['contentUrl'] ?? '';
?>
<a href="<?php echo esc_url($game_url); ?>" class="plairsoft-card-overlay">
    <div class="plairsoft-card-overlay__img">
        <?php if ($cover && !empty($cover_is_poster)): ?><img src="<?php echo esc_url($cover); ?>" alt="" aria-hidden="true" loading="lazy" class="plairsoft-cartel-fondo" /><?php endif; ?>
        <?php if ($cover): ?><img src="<?php echo esc_url($cover); ?>" alt="" loading="lazy"<?php echo !empty($cover_is_poster) ? ' class="plairsoft-cartel"' : ''; ?> /><?php endif; ?>
        <div class="plairsoft-card-overlay__gradient"></div>
    </div>
    <div class="plairsoft-card-overlay__content">
        <div class="plairsoft-card-overlay__top">
            <?php if ($max > 0 && empty($hide_count)): ?>
                <span class="plairsoft-card-overlay__players"><?php echo esc_html("{$count}/{$max}"); ?></span>
            <?php endif; ?>
            <?php // Llena (o con lista de espera), cerrada, cancelada…: se dice; «abierta» no hace falta ?>
            <?php if (!empty($status_class) && $status_class !== 'open'): ?>
                <span class="plairsoft-card-overlay__status plairsoft-card-overlay__status--<?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_label); ?></span>
            <?php endif; ?>
            <?php if ($show_price && $price > 0): ?>
                <span class="plairsoft-card-overlay__price"><?php echo esc_html(plairsoft_money($final_price, plairsoft_currency($game), 0)); ?></span>
            <?php endif; ?>
        </div>
        <div class="plairsoft-card-overlay__bottom">
            <h3 class="plairsoft-card-overlay__name"><?php echo esc_html($game['name'] ?? __('Partida', 'plairsoft-integration')); ?></h3>
            <div class="plairsoft-card-overlay__meta">
                <?php if ($field_score_card !== null): ?>
                    <span class="plairsoft-card-overlay__rating"><?php plairsoft_the_icon('star', 13); ?><?php echo esc_html(number_format_i18n((float) $field_score_card, 1)); ?></span>
                <?php endif; ?>
                <?php if ($start): ?>
                    <span><?php echo esc_html($date_full); ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>
</a>
