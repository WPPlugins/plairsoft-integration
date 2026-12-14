<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * Single grid card — included inside foreach loop
 * Variables available: $game, $detail_base, $meses_cortos, $meses_largos, $dias_semana, $field_cover, $s
 */
$game_url    = Plairsoft_Pages::get_game_detail_url((int) $game['id'], $game['slug'] ?? '');
$start       = !empty($game['startAt']) ? plairsoft_datetime($game['startAt'], $game) : null;
$max         = (int) ($game['maxPlayers'] ?? 0);
$count       = (int) ($game['playersCount'] ?? 0);
$slots_left  = plairsoft_free_spots($game);
$status_code = (int) ($game['status'] ?? 0);
$is_full     = plairsoft_is_full($game);
$hide_count  = plairsoft_hides_player_count($game);
[$cover, $cover_is_poster] = plairsoft_game_cover($game, (string) ($field_cover ?? ''));

$is_user_inscribed = !empty($my_game_ids) && in_array((int) $game['id'], $my_game_ids, true);

[$status_class, $status_label] = plairsoft_card_status($game, $is_user_inscribed, $start);

// El precio de la partida: la oferta anticipada solo cuenta pagando online y con antelación
$price       = (float) ($game['price'] ?? 0);
$offer       = isset($game['offerPercentage']) ? (float) $game['offerPercentage'] : null;
$final_price = $price;
$offer_until = plairsoft_offer_until($game, $start);

$day       = $start ? (int) $start->format('d') : '--';
$month     = $start ? mb_strtoupper(plairsoft_date('M', $start)) : '';
$date_full = $start ? /* translators: fecha larga de PHP (10 de octubre de 2026) */ plairsoft_date(__('j \d\e F \d\e Y', 'plairsoft-integration'), $start) : '';
$time      = $start ? $start->format('H:i') : '';
$show_excerpt  = !isset($s['show_excerpt']) || $s['show_excerpt'];
$show_price    = !isset($s['show_price']) || $s['show_price'];
$date_style    = plairsoft_style($s, 'date_badge_style');
$price_style_v = plairsoft_style($s, 'price_style');
$status_style  = plairsoft_style($s, 'status_style');
$card_style    = plairsoft_style($s, 'card_style');
$cover_h       = $s['cover_height'] ?? '180';

$card_classes = 'plairsoft-gc plairsoft-gc--' . esc_attr($status_class);
$card_classes .= ' plairsoft-gc--date-' . esc_attr($date_style);
$card_classes .= ' plairsoft-gc--price-' . esc_attr($price_style_v);
$card_classes .= ' plairsoft-gc--status-style-' . esc_attr($status_style);
$card_classes .= ' plairsoft-gc--card-' . esc_attr($card_style);
?>
<a href="<?php echo esc_url($game_url); ?>" class="<?php echo esc_attr($card_classes); ?>" style="--gc-cover-h:<?php echo esc_attr($cover_h); ?>px">
    <div class="plairsoft-gc__cover">
        <?php if ($cover): ?>
            <?php if ($cover_is_poster): ?><img src="<?php echo esc_url($cover); ?>" alt="" aria-hidden="true" loading="lazy" class="plairsoft-cartel-fondo" /><?php endif; ?>
            <img src="<?php echo esc_url($cover); ?>" alt="" loading="lazy" class="plairsoft-gc__cover-img<?php echo $cover_is_poster ? ' plairsoft-cartel' : ''; ?>" />
        <?php endif; ?>
        <div class="plairsoft-gc__cover-overlay"></div>
        <div class="plairsoft-gc__date-badge">
            <span class="plairsoft-gc__date-month"><?php echo esc_html($month); ?></span>
            <span class="plairsoft-gc__date-day"><?php echo esc_html($day); ?></span>
        </div>
        <?php if ($max > 0 && !$hide_count): ?>
            <div class="plairsoft-gc__attendees"><?php /* translators: %s: número de jugadores inscritos */ echo esc_html(sprintf(__('Asistentes: %s', 'plairsoft-integration'), $count)); ?></div>
        <?php endif; ?>
    </div>
    <div class="plairsoft-gc__body">
        <h3 class="plairsoft-gc__name"><?php echo esc_html($game['name'] ?? __('Partida', 'plairsoft-integration')); ?></h3>
        <?php if ($show_excerpt && !empty($game['description'])): ?>
            <p class="plairsoft-gc__excerpt"><?php echo esc_html(wp_trim_words(wp_strip_all_tags($game['description']), 14, '…')); ?></p>
        <?php endif; ?>
        <div class="plairsoft-gc__details">
            <?php if ($start): ?>
                <span class="plairsoft-gc__detail">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <?php echo esc_html($date_full); ?> – <?php echo esc_html($time); ?>
                </span>
            <?php endif; ?>
            <?php if ($max > 0): ?>
                <span class="plairsoft-gc__detail">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    <?php echo esc_html($hide_count
                        /* translators: %s: plazas totales de la partida */
                        ? sprintf(_n('Aforo de %s jugador', 'Aforo de %s jugadores', $max, 'plairsoft-integration'), $max)
                        /* translators: 1: jugadores inscritos, 2: plazas totales */
                        : sprintf(_n('%1$s / %2$s jugador', '%1$s / %2$s jugadores', $max, 'plairsoft-integration'), $count, $max)); ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="plairsoft-gc__tags">
            <?php if ($show_price): ?>
                <?php if ($price > 0): ?>
                    <span class="plairsoft-gc__tag plairsoft-gc__tag--price"><?php echo esc_html(plairsoft_money($final_price, plairsoft_currency($game))); ?></span>
                <?php else: ?>
                    <span class="plairsoft-gc__tag plairsoft-gc__tag--free"><?php esc_html_e('Gratis', 'plairsoft-integration'); ?></span>
                <?php endif; ?>
                <?php if ($offer_until): ?>
                    <?php /* translators: %s: porcentaje de la oferta por pagar online con antelación */ ?>
                    <span class="plairsoft-gc__tag plairsoft-gc__tag--offer"><?php echo esc_html(sprintf(__('-%s %% online', 'plairsoft-integration'), plairsoft_number((float) $offer))); ?></span>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <div class="plairsoft-gc__status plairsoft-gc__status--<?php echo esc_attr($status_class); ?>">
            <?php echo esc_html($status_label); ?>
        </div>
    </div>
</a>
