<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * List view
 * Variables: $games (array), $detail_base, $meses_cortos, $dias_semana
 */
?>

<div class="plairsoft-list">
    <?php foreach ($games as $game):
        $game_url    = Plairsoft_Pages::get_game_detail_url((int) $game['id'], $game['slug'] ?? '');
        $start       = !empty($game['startAt']) ? plairsoft_datetime($game['startAt'], $game) : null;
        $max         = (int) ($game['maxPlayers'] ?? 0);
        $count       = (int) ($game['playersCount'] ?? 0);
        $status_code = (int) ($game['status'] ?? 0);
        $price       = (float) ($game['price'] ?? 0);
        [$cover, $cover_is_poster] = plairsoft_game_cover($game);

        $is_user_inscribed_list = !empty($my_game_ids) && in_array((int) $game['id'], $my_game_ids, true);
        $hide_count  = plairsoft_hides_player_count($game);

        // Llena, con lista de espera, inscripciones cerradas, en curso… como las tarjetas
        [$sc, $sl] = plairsoft_card_status($game, $is_user_inscribed_list, $start);
        if ($sc === 'open') $sl = __('Abierta', 'plairsoft-integration');

        $day   = $start ? (int) $start->format('d') : '--';
        $month = $start ? mb_strtoupper(plairsoft_date('M', $start)) : '';
        $time  = $start ? $start->format('H:i') : '';
        $weekday = $start ? plairsoft_ucfirst(plairsoft_date('l', $start)) : '';
    ?>
        <a href="<?php echo esc_url($game_url); ?>" class="plairsoft-list__item plairsoft-list__item--<?php echo esc_attr($sc); ?>">
            <!-- Date -->
            <div class="plairsoft-list__date">
                <span class="plairsoft-list__date-day"><?php echo esc_html($day); ?></span>
                <span class="plairsoft-list__date-month"><?php echo esc_html($month); ?></span>
            </div>

            <!-- Thumbnail -->
            <?php if ($cover): ?>
                <div class="plairsoft-list__thumb">
                    <?php if ($cover_is_poster): ?><img src="<?php echo esc_url($cover); ?>" alt="" aria-hidden="true" loading="lazy" class="plairsoft-cartel-fondo" /><?php endif; ?>
                    <img src="<?php echo esc_url($cover); ?>" alt="" loading="lazy"<?php echo $cover_is_poster ? ' class="plairsoft-cartel"' : ''; ?> />
                </div>
            <?php endif; ?>

            <!-- Info -->
            <div class="plairsoft-list__info">
                <h3 class="plairsoft-list__name"><?php echo esc_html($game['name'] ?? __('Partida', 'plairsoft-integration')); ?></h3>
                <div class="plairsoft-list__meta">
                    <?php if ($start): ?>
                        <span><?php echo esc_html($weekday . ' ' . $time); ?></span>
                    <?php endif; ?>
                    <?php if ($max > 0): ?>
                        <span><?php echo esc_html($hide_count
                            /* translators: %s: plazas totales de la partida */
                            ? sprintf(_n('Aforo de %s jugador', 'Aforo de %s jugadores', $max, 'plairsoft-integration'), $max)
                            /* translators: 1: jugadores inscritos, 2: plazas totales */
                            : sprintf(_n('%1$s/%2$s jugador', '%1$s/%2$s jugadores', $max, 'plairsoft-integration'), $count, $max)); ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Price -->
            <div class="plairsoft-list__price">
                <?php if ($price > 0): ?>
                    <?php echo esc_html(plairsoft_money($price, plairsoft_currency($game))); ?>
                <?php else: ?>
                    <?php esc_html_e('Gratis', 'plairsoft-integration'); ?>
                <?php endif; ?>
            </div>

            <!-- Status -->
            <span class="plairsoft-list__status plairsoft-list__status--<?php echo esc_attr($sc); ?>">
                <?php echo esc_html($sl); ?>
            </span>
        </a>
    <?php endforeach; ?>
</div>
