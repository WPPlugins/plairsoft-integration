<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * Card Design: Event — large image, prominent date, location, tags
 */
$weekday_ev = $start ? plairsoft_date('l', $start) : '';
$field_location = $game['field']['address'] ?? '';
?>
<a href="<?php echo esc_url($game_url); ?>" class="plairsoft-card-event">
    <div class="plairsoft-card-event__img">
        <?php if ($cover && !empty($cover_is_poster)): ?><img src="<?php echo esc_url($cover); ?>" alt="" aria-hidden="true" loading="lazy" class="plairsoft-cartel-fondo" /><?php endif; ?>
        <?php if ($cover): ?><img src="<?php echo esc_url($cover); ?>" alt="" loading="lazy"<?php echo !empty($cover_is_poster) ? ' class="plairsoft-cartel"' : ''; ?> /><?php endif; ?>
        <div class="plairsoft-card-event__gradient"></div>
        <div class="plairsoft-card-event__date-badge">
            <span class="plairsoft-card-event__date-month"><?php echo esc_html($month); ?></span>
            <span class="plairsoft-card-event__date-day"><?php echo esc_html($day); ?></span>
        </div>
        <?php if ($max > 0 && empty($hide_count)): ?>
            <div class="plairsoft-card-event__attendees"><?php /* translators: %s: número de jugadores inscritos */ echo esc_html(sprintf(__('Asistentes: %s', 'plairsoft-integration'), $count)); ?></div>
        <?php endif; ?>
    </div>
    <div class="plairsoft-card-event__body">
        <h3 class="plairsoft-card-event__title">
            <?php if ($start): ?><span class="plairsoft-card-event__weekday"><?php echo esc_html(mb_strtoupper($weekday_ev)); ?> <?php echo esc_html($day); ?></span> <?php endif; ?>
            <?php echo esc_html($game['name'] ?? __('Partida', 'plairsoft-integration')); ?>
        </h3>
        <?php if ($start): ?>
            <div class="plairsoft-card-event__date-line"><?php echo esc_html($date_full); ?> – <?php echo esc_html($time); ?></div>
        <?php endif; ?>
        <?php if ($field_location): ?>
            <div class="plairsoft-card-event__location"><?php echo esc_html($field_location); ?></div>
        <?php endif; ?>
        <div class="plairsoft-card-event__tags">
            <?php if ($show_price && $price > 0): ?>
                <span class="plairsoft-card-event__tag plairsoft-card-event__tag--price"><?php echo esc_html(plairsoft_money($final_price, plairsoft_currency($game))); ?></span>
            <?php endif; ?>
            <?php if (!empty($offer_until)): ?>
                <?php /* translators: %s: porcentaje de la oferta por pagar online con antelación */ ?>
                <span class="plairsoft-card-event__tag"><?php echo esc_html(sprintf(__('-%s %% online', 'plairsoft-integration'), plairsoft_number((float) $offer))); ?></span>
            <?php endif; ?>
            <?php if ($max > 0): ?>
                <span class="plairsoft-card-event__tag"><?php echo esc_html(!empty($hide_count)
                    /* translators: %s: plazas totales de la partida */
                    ? sprintf(_n('Aforo de %s jugador', 'Aforo de %s jugadores', $max, 'plairsoft-integration'), $max)
                    /* translators: 1: jugadores inscritos, 2: plazas totales */
                    : sprintf(_n('%1$s/%2$s plaza', '%1$s/%2$s plazas', $max, 'plairsoft-integration'), $count, $max)); ?></span>
            <?php endif; ?>
        </div>
        <div class="plairsoft-card-event__status plairsoft-card-event__status--<?php echo esc_attr($status_class); ?>">
            <?php echo esc_html($status_label); ?>
        </div>
    </div>
</a>
