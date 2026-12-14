<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * Calendar month view
 * Variables: $games (array), $detail_base (string), $meses_largos, $dias_semana
 */
// El mes y el año vienen acotados del shortcode (los mismos con los que se pidieron las partidas)
// «Hoy» y el mes por defecto, en la hora del campo
$site_tz       = plairsoft_site_timezone();
$today         = new DateTime('now', $site_tz);
$current_month = (int) ($cal_month ?? $today->format('n'));
$current_year  = (int) ($cal_year ?? $today->format('Y'));

// Clamp
if ($current_month < 1) { $current_month = 12; $current_year--; }
if ($current_month > 12) { $current_month = 1; $current_year++; }

$days_in_month = (int) gmdate('t', gmmktime(0, 0, 0, $current_month, 1, $current_year)); // sin la extensión calendar
$first_day_of_week = (int) gmdate('w', gmmktime(0, 0, 0, $current_month, 1, $current_year)); // 0=Sunday

// Group games by day
$games_by_day = [];
foreach ($games as $game) {
    if (empty($game['startAt'])) continue;
    $dt = plairsoft_datetime($game['startAt'], $game);
    if ((int) $dt->format('n') === $current_month && (int) $dt->format('Y') === $current_year) {
        $day = (int) $dt->format('j');
        $games_by_day[$day][] = $game;
    }
}

/* translators: formato de fecha de PHP del título del calendario mensual (octubre 2026) */
$month_label = plairsoft_ucfirst(plairsoft_date(__('F Y', 'plairsoft-integration'), new DateTimeImmutable(sprintf('%04d-%02d-15 12:00:00', $current_year, $current_month), $site_tz)));
$prev_month  = $current_month - 1;
$prev_year   = $current_year;
if ($prev_month < 1) { $prev_month = 12; $prev_year--; }
$next_month  = $current_month + 1;
$next_year   = $current_year;
if ($next_month > 12) { $next_month = 1; $next_year++; }
$base_url    = get_permalink();

// La semana empieza el día de *Ajustes → Generales* (lunes en España y Portugal; en Colombia se
// suele empezar en domingo). Cabecera en el idioma de la web (4-ene-2026 es domingo)
$week_start = (int) get_option('start_of_week', 1) % 7;
$day_names = [];
for ($i = 0; $i < 7; $i++) {
    $day_names[] = plairsoft_ucfirst(plairsoft_date('D', new DateTimeImmutable(sprintf('2026-01-%02d 12:00:00', 4 + ($week_start + $i) % 7), $site_tz)));
}
// Huecos antes del día 1
$start_offset = ($first_day_of_week - $week_start + 7) % 7;
?>

<div class="plairsoft-month">
    <!-- Navigation -->
    <div class="plairsoft-month__nav">
        <a href="<?php echo esc_url(add_query_arg(['plairsoft_month' => $prev_month, 'plairsoft_year' => $prev_year], $base_url)); ?>" class="plairsoft-month__nav-btn" aria-label="<?php esc_attr_e('Mes anterior', 'plairsoft-integration'); ?>"><?php plairsoft_the_icon('chevron-left', 20); ?></a>
        <h2 class="plairsoft-month__title"><?php echo esc_html($month_label); ?></h2>
        <a href="<?php echo esc_url(add_query_arg(['plairsoft_month' => $next_month, 'plairsoft_year' => $next_year], $base_url)); ?>" class="plairsoft-month__nav-btn" aria-label="<?php esc_attr_e('Mes siguiente', 'plairsoft-integration'); ?>"><?php plairsoft_the_icon('chevron-right', 20); ?></a>
    </div>

    <!-- Grid -->
    <div class="plairsoft-month__grid">
        <?php foreach ($day_names as $dn): ?>
            <div class="plairsoft-month__header"><?php echo esc_html($dn); ?></div>
        <?php endforeach; ?>

        <?php for ($i = 0; $i < $start_offset; $i++): ?>
            <div class="plairsoft-month__cell plairsoft-month__cell--empty"></div>
        <?php endfor; ?>

        <?php for ($d = 1; $d <= $days_in_month; $d++):
            $has_games = isset($games_by_day[$d]);
            $is_today  = ($d === (int) $today->format('j') && $current_month === (int) $today->format('n') && $current_year === (int) $today->format('Y'));
        ?>
            <div class="plairsoft-month__cell <?php echo $has_games ? 'plairsoft-month__cell--has-games' : ''; ?> <?php echo $is_today ? 'plairsoft-month__cell--today' : ''; ?>">
                <span class="plairsoft-month__day"><?php echo esc_html($d); ?></span>
                <?php if ($has_games): ?>
                    <div class="plairsoft-month__events">
                        <?php foreach ($games_by_day[$d] as $g):
                            $url  = Plairsoft_Pages::get_game_detail_url((int) $g['id'], $g['slug'] ?? '');
                            $time = plairsoft_datetime($g['startAt'], $g)->format('H:i');
                            $status_code = (int) ($g['status'] ?? 0);
                            $is_inscribed_month = !empty($my_game_ids) && in_array((int) $g['id'], $my_game_ids, true);
                            [$sc] = plairsoft_card_status($g, $is_inscribed_month, plairsoft_datetime($g['startAt'], $g));
                        ?>
                            <a href="<?php echo esc_url($url); ?>" class="plairsoft-month__event plairsoft-month__event--<?php echo esc_attr($sc); ?>">
                                <span class="plairsoft-month__event-time"><?php echo esc_html($time); ?></span>
                                <span class="plairsoft-month__event-name"><?php echo esc_html($g['name'] ?? __('Partida', 'plairsoft-integration')); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endfor; ?>
    </div>
</div>
