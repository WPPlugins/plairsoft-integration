<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * Preview content using REAL plugin CSS classes
 * Variables: $active_subtab, $layout, $s
 */
$show_sb     = !empty($s['show_sidebar']);
$show_excerpt = !isset($s['show_excerpt']) || $s['show_excerpt'];
$show_price   = !isset($s['show_price']) || $s['show_price'];

// Field cover fallback
$api_key_pv  = get_option('plairsoft_api_key', '');
$field_id_pv = (int) get_option('plairsoft_field_id', 0);
$field_cover = '';
$field_logo  = '';
$ff_name     = __('Campo de Airsoft', 'plairsoft-integration');
// Fechas de ejemplo (abril de 2026) con wp_date(): días y meses en el idioma de la web
$pv_utc      = new DateTimeZone('UTC');
if ($api_key_pv && $field_id_pv) {
    $api_pv = new Plairsoft_API($api_key_pv);
    $ff_pv  = $api_pv->get_field($field_id_pv);
    if (!is_wp_error($ff_pv)) {
        $field_cover = $ff_pv['frontPage']['contentUrl'] ?? ($ff_pv['images'][0]['image']['contentUrl'] ?? '');
        $field_logo  = $ff_pv['logo']['contentUrl'] ?? '';
        $ff_name     = $ff_pv['name'] ?? $ff_name;
    }
}
?>

<?php if ($active_subtab === 'detail'): ?>
<!-- ═══ DETAIL PREVIEW ═══ -->
<div style="max-width:100%">
    <!-- Hero mock (not using real classes to avoid CSS conflicts in preview) -->
    <div style="position:relative;border-radius:var(--plairsoft-radius);overflow:hidden;height:160px;margin-bottom:14px">
        <?php if ($field_cover): ?><img src="<?php echo esc_url($field_cover); ?>" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover" /><?php endif; ?>
        <div style="position:absolute;inset:0;background:linear-gradient(to right,rgba(0,0,0,.7),rgba(0,0,0,.15))"></div>
        <div style="position:relative;z-index:1;height:100%;display:flex;align-items:flex-end;padding:14px 16px">
            <div>
                <span style="display:inline-block;font-size:8px;font-weight:700;padding:2px 8px;border-radius:var(--plairsoft-radius);background:var(--ps-exito);color:#fff"><?php esc_html_e('Inscripción abierta', 'plairsoft-integration'); ?></span>
                <div style="font-size:16px;font-weight:800;color:#fff;margin:4px 0 3px"><?php esc_html_e('Partida Domingo', 'plairsoft-integration'); ?></div>
                <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
                    <?php if ($field_logo): ?><img src="<?php echo esc_url($field_logo); ?>" style="width:16px;height:16px;border-radius:3px;object-fit:cover" /><?php endif; ?>
                    <span style="font-size:9px;color:rgba(255,255,255,.8)"><?php echo esc_html($ff_name); ?> · <?php plairsoft_the_icon('star', 9); ?> 4,5</span>
                </div>
                <span style="display:inline-block;margin-top:4px;font-size:8px;font-weight:600;padding:2px 8px;border:1px solid rgba(255,255,255,.35);border-radius:4px;color:#fff"><?php /* translators: %1$d: jugadores inscritos, %2$d: plazas totales */ echo esc_html(sprintf(_n('%1$d/%2$d jugador', '%1$d/%2$d jugadores', 40, 'plairsoft-integration'), 28, 40)); ?></span>
            </div>
        </div>
    </div>
    <div class="plairsoft-game-detail__layout">
        <div class="plairsoft-game-detail__main">
            <div class="plairsoft-game-detail__section pv-desc">
                <h2 style="font-size:15px"><?php esc_html_e('Descripción de la partida', 'plairsoft-integration'); ?></h2>
                <div class="plairsoft-game-detail__text" style="font-size:11px"><?php esc_html_e('Partida abierta para todos los niveles. Briefing a las 10:00, primera ronda a las 10:30. Equipamiento básico requerido.', 'plairsoft-integration'); ?></div>
            </div>
            <div class="plairsoft-game-detail__section pv-rules">
                <h2 style="font-size:15px"><?php esc_html_e('Normas', 'plairsoft-integration'); ?></h2>
                <div class="plairsoft-game-detail__text" style="font-size:11px"><?php esc_html_e('Bola bio obligatorio. Distancia mínima de seguridad 5 metros.', 'plairsoft-integration'); ?></div>
            </div>
            <div class="plairsoft-game-detail__section pv-power">
                <h2 style="font-size:15px"><?php esc_html_e('Potencia de réplicas', 'plairsoft-integration'); ?></h2>
                <div class="plairsoft-power-grid" style="grid-template-columns:repeat(3,1fr)">
                    <?php foreach([__('Pistola', 'plairsoft-integration')=>1.0,__('Asalto', 'plairsoft-integration')=>1.14,__('DMR', 'plairsoft-integration')=>1.88] as $n=>$v): ?>
                    <div class="plairsoft-power-item"><span class="plairsoft-power-label"><?php echo esc_html($n); ?></span><span class="plairsoft-power-value" style="font-size:16px"><?php echo esc_html($v); ?>J</span>
                    <div class="plairsoft-power-bar"><div class="plairsoft-power-bar__track"></div><div class="plairsoft-power-bar__indicator" style="left:<?php echo esc_attr(min(100,($v/3)*100)); ?>%"></div></div></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="plairsoft-game-detail__section pv-referees">
                <h2 style="font-size:15px"><?php esc_html_e('Árbitros', 'plairsoft-integration'); ?></h2>
                <div class="plairsoft-game-detail__people-grid"><div class="plairsoft-game-detail__person-card"><div class="plairsoft-game-detail__person-avatar plairsoft-game-detail__person-avatar--referee"><span>JR</span></div><div class="plairsoft-game-detail__person-info"><span class="plairsoft-game-detail__person-name">referee1</span><span class="plairsoft-game-detail__person-role plairsoft-game-detail__person-role--referee"><?php esc_html_e('Árbitro', 'plairsoft-integration'); ?></span></div></div></div>
            </div>
            <div class="plairsoft-game-detail__section pv-players">
                <h2 style="font-size:15px"><?php esc_html_e('Jugadores inscritos', 'plairsoft-integration'); ?></h2>
                <div class="plairsoft-game-detail__people-grid">
                    <?php foreach(['PlayerOne'=>'PO','xSniper'=>'XS','TacOps'=>'TO'] as $n=>$i): ?>
                    <div class="plairsoft-game-detail__person-card"><div class="plairsoft-game-detail__person-avatar"><span><?php echo esc_html($i); ?></span></div><div class="plairsoft-game-detail__person-info"><span class="plairsoft-game-detail__person-name"><?php echo esc_html($n); ?></span></div></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="plairsoft-game-detail__section pv-teams">
                <h2 style="font-size:15px"><?php esc_html_e('Equipos', 'plairsoft-integration'); ?></h2>
                <div class="plairsoft-game-detail__teams-grid">
                    <div class="plairsoft-game-detail__team-card" style="--ps-equipo:#4E6B3A"><div class="plairsoft-game-detail__team-header"><span class="plairsoft-game-detail__team-name">Alpha</span><span class="plairsoft-game-detail__team-slots">14/20</span></div></div>
                    <div class="plairsoft-game-detail__team-card" style="--ps-equipo:#8A5A2B"><div class="plairsoft-game-detail__team-header"><span class="plairsoft-game-detail__team-name">Bravo</span><span class="plairsoft-game-detail__team-slots">14/20</span></div></div>
                </div>
            </div>
        </div>
        <!-- Detail sidebar -->
        <aside class="plairsoft-game-detail__sidebar">
            <div class="plairsoft-game-detail__card">
                <div class="plairsoft-game-detail__price-block">
                    <span class="plairsoft-game-detail__price-final" style="font-size:22px"><?php echo esc_html(plairsoft_money(25)); ?></span>
                    <span class="plairsoft-game-detail__price-note"><?php esc_html_e('por persona', 'plairsoft-integration'); ?></span>
                </div>
                <hr class="plairsoft-game-detail__divider" />
                <div class="plairsoft-game-detail__row" style="font-size:11px">
                    <span class="plairsoft-game-detail__label" style="font-size:10px"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg> <?php esc_html_e('Fecha', 'plairsoft-integration'); ?></span>
                    <span class="plairsoft-game-detail__value" style="font-size:10px"><?php /* translators: formato de fecha de PHP de la ficha (domingo, 15 nov 2026) */ echo esc_html(plairsoft_ucfirst(wp_date(__('l, j M Y', 'plairsoft-integration'), gmmktime(12, 0, 0, 11, 15, 2026), $pv_utc))); ?></span>
                </div>
                <div class="plairsoft-game-detail__row" style="font-size:11px">
                    <span class="plairsoft-game-detail__label" style="font-size:10px"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg> <?php esc_html_e('Horario', 'plairsoft-integration'); ?></span>
                    <span class="plairsoft-game-detail__value" style="font-size:10px">10:00 – 14:00</span>
                </div>
                <div class="plairsoft-game-detail__row" style="font-size:11px">
                    <span class="plairsoft-game-detail__label" style="font-size:10px"><svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg> <?php esc_html_e('Plazas', 'plairsoft-integration'); ?></span>
                    <span class="plairsoft-game-detail__value" style="font-size:10px">28 / 40</span>
                </div>
                <div class="plairsoft-game-detail__progress-bar">
                    <div class="plairsoft-game-detail__progress-fill" style="width:70%"></div>
                </div>
                <p class="plairsoft-game-detail__slots" style="font-size:9px"><?php /* translators: %d: plazas libres */ echo esc_html(sprintf(_n('Queda %d plaza libre', 'Quedan %d plazas libres', 12, 'plairsoft-integration'), 12)); ?></p>
                <hr class="plairsoft-game-detail__divider" />
                <button type="button" class="plairsoft-game-detail__cta-join" style="font-size:10px;padding:8px" onclick="return false"><?php esc_html_e('Iniciar sesión para inscribirme', 'plairsoft-integration'); ?></button>
            </div>
        </aside>
    </div>
</div>

<?php else: ?>
<!-- ═══ CALENDAR PREVIEW ═══ -->
<div class="plairsoft-calendar" style="max-width:100%;padding:0">
    <h1 class="plairsoft-calendar__title pv-cal-title" style="font-size:16px;<?php echo (isset($s['show_calendar_title']) && !$s['show_calendar_title']) ? 'display:none' : ''; ?>"><?php esc_html_e('Calendario de partidas', 'plairsoft-integration'); ?></h1>
    <div class="plairsoft-calendar__content <?php echo $show_sb ? 'plairsoft-calendar__content--with-sidebar' : ''; ?>">
    <div class="plairsoft-calendar__main">

    <?php
    $pv_design = (string) apply_filters('plairsoft_card_design', $s['card_design'] ?? 'classic');
    $pv_date_style   = plairsoft_style($s, 'date_badge_style');
    $pv_price_style  = plairsoft_style($s, 'price_style');
    $pv_status_style = plairsoft_style($s, 'status_style');
    $pv_card_style   = plairsoft_style($s, 'card_style');
    $mock_games = [
        ['day' => 15, 'name' => __('Partida Domingo', 'plairsoft-integration'), 'price' => 25.0, 'count' => 28, 'time' => '10:00'],
        ['day' => 22, 'name' => __('Milsim Nocturna', 'plairsoft-integration'), 'price' => 35.0, 'count' => 12, 'time' => '20:00'],
    ];
    ?>

    <!-- Grid -->
    <div class="pv-layout-grid" style="display:<?php echo $layout === 'grid' ? '' : 'none'; ?>">

        <!-- Classic -->
        <div class="pv-design pv-design-classic" style="display:<?php echo $pv_design === 'classic' ? '' : 'none'; ?>">
            <div class="plairsoft-calendar__grid" style="grid-template-columns:1fr 1fr">
            <?php foreach ($mock_games as $mg):
                $pv_classes = "plairsoft-gc plairsoft-gc--open plairsoft-gc--date-{$pv_date_style} plairsoft-gc--price-{$pv_price_style} plairsoft-gc--status-style-{$pv_status_style} plairsoft-gc--card-{$pv_card_style}";
            ?>
                <a class="<?php echo esc_attr($pv_classes); ?>" href="#" onclick="return false" style="--gc-cover-h:100px">
                    <div class="plairsoft-gc__cover" style="height:100px"><?php if ($field_cover): ?><img src="<?php echo esc_url($field_cover); ?>" class="plairsoft-gc__cover-img" /><?php endif; ?><div class="plairsoft-gc__cover-overlay"></div><div class="plairsoft-gc__date-badge" style="width:36px;height:36px"><span class="plairsoft-gc__date-month" style="font-size:6px"><?php echo esc_html(mb_strtoupper(wp_date('M', gmmktime(12, 0, 0, 11, $mg['day'], 2026), $pv_utc))); ?></span><span class="plairsoft-gc__date-day" style="font-size:14px"><?php echo esc_html($mg['day']); ?></span></div><div class="plairsoft-gc__attendees" style="font-size:8px"><?php /* translators: %d: número de asistentes */ echo esc_html(sprintf(__('Asistentes: %d', 'plairsoft-integration'), $mg['count'])); ?></div></div>
                    <div class="plairsoft-gc__body" style="padding:10px 12px;gap:6px"><h3 class="plairsoft-gc__name" style="font-size:12px"><?php echo esc_html($mg['name']); ?></h3><div class="plairsoft-gc__details"><span class="plairsoft-gc__detail" style="font-size:8px"><?php echo esc_html(wp_date('j M', gmmktime(12, 0, 0, 11, $mg['day'], 2026), $pv_utc)); ?> – <?php echo esc_html($mg['time']); ?></span></div><div class="plairsoft-gc__tags pv-price"><span class="plairsoft-gc__tag plairsoft-gc__tag--price" style="font-size:8px"><?php echo esc_html(plairsoft_money($mg['price'])); ?></span></div><div class="plairsoft-gc__status plairsoft-gc__status--open" style="font-size:8px;padding-top:6px"><?php esc_html_e('Inscripción abierta', 'plairsoft-integration'); ?></div></div>
                </a>
            <?php endforeach; ?>
            </div>
        </div>

        <!-- Overlay -->
        <div class="pv-design pv-design-overlay" style="display:<?php echo $pv_design === 'overlay' ? '' : 'none'; ?>">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
            <?php foreach ($mock_games as $mg): ?>
                <a class="plairsoft-card-overlay" href="#" onclick="return false" style="aspect-ratio:4/3">
                    <div class="plairsoft-card-overlay__img"><?php if ($field_cover): ?><img src="<?php echo esc_url($field_cover); ?>" /><?php endif; ?><div class="plairsoft-card-overlay__gradient"></div></div>
                    <div class="plairsoft-card-overlay__content"><div class="plairsoft-card-overlay__top"><span class="plairsoft-card-overlay__players"><?php echo esc_html($mg['count']); ?>/40</span><span class="plairsoft-card-overlay__price" style="font-size:14px"><?php echo esc_html(plairsoft_money($mg['price'])); ?></span></div><div class="plairsoft-card-overlay__bottom"><h3 class="plairsoft-card-overlay__name" style="font-size:13px"><?php echo esc_html($mg['name']); ?></h3><div class="plairsoft-card-overlay__meta" style="font-size:9px"><span class="plairsoft-card-overlay__rating"><?php plairsoft_the_icon('star', 9); ?>4,5</span><span><?php echo esc_html(wp_date('j M', gmmktime(12, 0, 0, 11, $mg['day'], 2026), $pv_utc)); ?></span></div></div></div>
                </a>
            <?php endforeach; ?>
            </div>
        </div>

        <!-- Event -->
        <div class="pv-design pv-design-event" style="display:<?php echo $pv_design === 'event' ? '' : 'none'; ?>">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
            <?php foreach ($mock_games as $mg): ?>
                <a class="plairsoft-card-event" href="#" onclick="return false">
                    <div class="plairsoft-card-event__img" style="height:100px"><?php if ($field_cover): ?><img src="<?php echo esc_url($field_cover); ?>" /><?php endif; ?><div class="plairsoft-card-event__gradient"></div><div class="plairsoft-card-event__date-badge" style="width:36px;height:36px"><span class="plairsoft-card-event__date-month" style="font-size:6px"><?php echo esc_html(mb_strtoupper(wp_date('M', gmmktime(12, 0, 0, 11, $mg['day'], 2026), $pv_utc))); ?></span><span class="plairsoft-card-event__date-day" style="font-size:14px"><?php echo esc_html($mg['day']); ?></span></div></div>
                    <div class="plairsoft-card-event__body" style="padding:10px;gap:4px"><h3 class="plairsoft-card-event__title" style="font-size:11px"><span class="plairsoft-card-event__weekday" style="font-size:9px"><?php echo esc_html(mb_strtoupper(wp_date('D', gmmktime(12, 0, 0, 11, $mg['day'], 2026), $pv_utc))); ?> <?php echo esc_html($mg['day']); ?></span> <?php echo esc_html($mg['name']); ?></h3><div class="plairsoft-card-event__date-line" style="font-size:8px"><?php echo esc_html(wp_date('j M', gmmktime(12, 0, 0, 11, $mg['day'], 2026), $pv_utc)); ?> – <?php echo esc_html($mg['time']); ?></div><div class="plairsoft-card-event__tags" style="gap:3px"><span class="plairsoft-card-event__tag" style="font-size:7px;padding:2px 6px"><?php echo esc_html(plairsoft_money($mg['price'])); ?></span></div><div class="plairsoft-card-event__status plairsoft-card-event__status--open" style="font-size:8px;padding-top:4px"><?php esc_html_e('Inscripción abierta', 'plairsoft-integration'); ?></div></div>
                </a>
            <?php endforeach; ?>
            </div>
        </div>

    </div>

    <!-- List -->
    <div class="pv-layout-list" style="display:<?php echo $layout === 'list' ? '' : 'none'; ?>">
        <div class="plairsoft-list">
            <?php for ($i = 0; $i < 3; $i++): $md = [15,22,28][$i]; $mn = [__('Partida Domingo', 'plairsoft-integration'),__('Milsim Nocturna', 'plairsoft-integration'),__('CQB Sábado', 'plairsoft-integration')][$i]; ?>
            <a href="#" onclick="return false" class="plairsoft-list__item plairsoft-list__item--open">
                <div class="plairsoft-list__date"><span class="plairsoft-list__date-day"><?php echo esc_html($md); ?></span><span class="plairsoft-list__date-month"><?php echo esc_html(mb_strtoupper(wp_date('M', gmmktime(12, 0, 0, 11, $md, 2026), $pv_utc))); ?></span></div>
                <?php if ($field_cover): ?><div class="plairsoft-list__thumb"><img src="<?php echo esc_url($field_cover); ?>" /></div><?php endif; ?>
                <div class="plairsoft-list__info"><h3 class="plairsoft-list__name" style="font-size:11px"><?php echo esc_html($mn); ?></h3><div class="plairsoft-list__meta" style="font-size:8px">10:00 · 28/40</div></div>
                <div class="plairsoft-list__price pv-price" style="font-size:12px;<?php echo !$show_price ? 'display:none' : ''; ?>"><?php echo esc_html(plairsoft_money(25, 'EUR', 0)); ?></div>
                <span class="plairsoft-list__status plairsoft-list__status--open"><?php esc_html_e('Abierta', 'plairsoft-integration'); ?></span>
            </a>
            <?php endfor; ?>
        </div>
    </div>

    <!-- Calendar month -->
    <div class="pv-layout-calendar" style="display:<?php echo $layout === 'calendar' ? '' : 'none'; ?>">
        <div class="plairsoft-month">
            <div class="plairsoft-month__nav"><a class="plairsoft-month__nav-btn" href="#" onclick="return false">&larr;</a><h2 class="plairsoft-month__title" style="font-size:14px"><?php echo esc_html(plairsoft_ucfirst(wp_date(__('F Y', 'plairsoft-integration'), gmmktime(12, 0, 0, 11, 15, 2026), $pv_utc))); ?></h2><a class="plairsoft-month__nav-btn" href="#" onclick="return false">&rarr;</a></div>
            <div class="plairsoft-month__grid">
                <?php $pv_ws = (int) get_option('start_of_week', 1) % 7; // la semana empieza como en la web; el 1-nov-2026 es domingo ?>
                <?php for ($d = 0; $d < 7; $d++): ?><div class="plairsoft-month__header"><?php echo esc_html(plairsoft_ucfirst(wp_date('D', gmmktime(12, 0, 0, 1, 4 + ($pv_ws + $d) % 7, 2026), $pv_utc))); ?></div><?php endfor; ?>
                <?php for ($d = 0; $d < (7 - $pv_ws) % 7; $d++): ?><div class="plairsoft-month__cell plairsoft-month__cell--empty"></div><?php endfor; ?>
                <?php for ($d = 1; $d <= 30; $d++): $has = in_array($d, [5,12,15,17,19,22,24,26,29]); ?>
                    <div class="plairsoft-month__cell <?php echo $has ? 'plairsoft-month__cell--has-games' : ''; ?> <?php echo $d === 12 ? 'plairsoft-month__cell--today' : ''; ?>">
                        <span class="plairsoft-month__day"><?php echo esc_html($d); ?></span>
                        <?php if ($has): ?><div class="plairsoft-month__events"><a href="#" onclick="return false" class="plairsoft-month__event"><span class="plairsoft-month__event-time">10:00</span></a></div><?php endif; ?>
                    </div>
                <?php endfor; ?>
            </div>
        </div>
    </div>

    </div><!-- /main -->

    <!-- Sidebar -->
    <aside class="plairsoft-sidebar pv-sidebar" style="<?php echo !$show_sb ? 'display:none' : ''; ?>">
        <div class="plairsoft-sidebar__card">
            <div class="plairsoft-sidebar__field-header">
                <?php if ($field_logo): ?><img src="<?php echo esc_url($field_logo); ?>" class="plairsoft-sidebar__field-logo" /><?php endif; ?>
                <div><strong class="plairsoft-sidebar__field-name" style="font-size:12px"><?php echo esc_html($ff_name); ?></strong>
                <div class="plairsoft-sidebar__rating" style="font-size:10px"><span class="plairsoft-sidebar__stars"><?php for ($pv_i = 0; $pv_i < 5; $pv_i++) plairsoft_the_icon('star', 10); ?></span> 4,5</div></div>
            </div>
            <div class="plairsoft-sidebar__row pv-sb-address" style="font-size:10px"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg><div><?php /* translators: ejemplo de dirección de un campo de airsoft */ esc_html_e('Polígono 56, Agost', 'plairsoft-integration'); ?><br/><span class="plairsoft-sidebar__muted"><?php /* translators: ejemplo de provincia o región del campo */ esc_html_e('Alicante', 'plairsoft-integration'); ?></span></div></div>
            <div class="plairsoft-sidebar__row pv-sb-phone" style="font-size:10px"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3"/></svg><span><?php /* translators: ejemplo de teléfono con el prefijo del país */ esc_html_e('+34 653 73 18 53', 'plairsoft-integration'); ?></span></div>
            <div class="plairsoft-sidebar__row pv-sb-email" style="font-size:10px"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg><span><?php /* translators: ejemplo de email de un campo de airsoft */ esc_html_e('info@campo.com', 'plairsoft-integration'); ?></span></div>
            <a class="plairsoft-sidebar__directions-btn pv-sb-directions" href="#" onclick="return false" style="font-size:10px;padding:6px"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg><?php esc_html_e('Cómo llegar', 'plairsoft-integration'); ?></a>
        </div>
        <div class="plairsoft-sidebar__card pv-sb-organizer">
            <h4 class="plairsoft-sidebar__heading" style="font-size:11px"><?php esc_html_e('Organizador', 'plairsoft-integration'); ?></h4>
            <div class="plairsoft-sidebar__organizer"><strong style="font-size:11px"><?php echo esc_html($ff_name); ?></strong><span class="plairsoft-sidebar__org-detail" style="font-size:9px"><?php /* translators: ejemplo de email de un campo de airsoft */ esc_html_e('info@campo.com', 'plairsoft-integration'); ?></span></div>
        </div>
        <div class="plairsoft-sidebar__card pv-sb-share">
            <h4 class="plairsoft-sidebar__heading" style="font-size:11px"><?php esc_html_e('Compartir', 'plairsoft-integration'); ?></h4>
            <div class="plairsoft-sidebar__share-btns">
                <span class="plairsoft-sidebar__share-btn" style="width:28px;height:28px;font-size:9px">WA</span>
                <span class="plairsoft-sidebar__share-btn" style="width:28px;height:28px;font-size:9px">X</span>
                <span class="plairsoft-sidebar__share-btn" style="width:28px;height:28px;font-size:9px">FB</span>
                <span class="plairsoft-sidebar__share-btn" style="width:28px;height:28px"><?php plairsoft_the_icon('link', 12); ?></span>
            </div>
        </div>
    </aside>

    </div><!-- /content -->
</div>
<?php endif; ?>
