<?php
if (!defined('ABSPATH')) exit;

class Plairsoft_Shortcodes {

    public static function register(): void {
        add_shortcode('plairsoft_calendar', [self::class, 'render_calendar']);
        add_shortcode('plairsoft_game_detail', [self::class, 'render_game_detail']);
        add_shortcode('plairsoft_user_menu', [self::class, 'render_user_menu']);
    }

    // ─────────────────────────────────────────────
    //  [plairsoft_user_menu]
    // ─────────────────────────────────────────────
    public static function render_user_menu($atts = []): string {
        $is_logged_in = Plairsoft_OAuth::is_logged_in();
        $user = Plairsoft_OAuth::get_user();
        $login_url = Plairsoft_OAuth::get_login_url(Plairsoft_OAuth::current_url());

        // Theme override: plairsoft/user-menu.php gets $is_logged_in, $user and $login_url
        $theme_view = locate_template('plairsoft/user-menu.php');
        if ($theme_view) {
            ob_start();
            include $theme_view;
            return ob_get_clean();
        }

        if ($is_logged_in && $user) {
            $raw_name = (string) ($user['username'] ?: $user['name'] ?: __('Jugador', 'plairsoft-integration'));
            $name = esc_html($raw_name);
            $initials = esc_html(mb_strtoupper(mb_substr($raw_name, 0, 2)));
            $avatar_url = !empty($user['avatar']) && is_string($user['avatar']) ? $user['avatar'] : '';

            $avatar_html = $avatar_url
                ? '<img src="' . esc_url($avatar_url) . '" alt="" class="plairsoft-um__avatar-img" />'
                : '<span class="plairsoft-um__avatar-initials">' . $initials . '</span>';

            return '<div class="plairsoft-um plairsoft-um--logged-in">'
                . '<button type="button" class="plairsoft-um__toggle" onclick="this.parentElement.classList.toggle(\'plairsoft-um--open\')">'
                . '<span class="plairsoft-um__avatar">' . $avatar_html . '</span>'
                . '<span class="plairsoft-um__name">' . $name . '</span>'
                . '<svg class="plairsoft-um__chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>'
                . '</button>'
                . '<div class="plairsoft-um__dropdown">'
                . '<div class="plairsoft-um__dropdown-user">'
                . '<span class="plairsoft-um__avatar plairsoft-um__avatar--lg">' . $avatar_html . '</span>'
                . '<div><strong>' . $name . '</strong>'
                . (!empty($user['email']) ? '<br><span class="plairsoft-um__email">' . esc_html($user['email']) . '</span>' : '')
                . '</div></div>'
                . '<div class="plairsoft-um__dropdown-sep"></div>'
                // Sus próximas partidas en este campo: la misma ventana que el menú de la navegación
                . '<a href="#" class="plairsoft-um__dropdown-item plairsoft-my-games-link">'
                . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>'
                . esc_html__('Mis partidas', 'plairsoft-integration') . '</a>'
                . '<a href="' . esc_url(Plairsoft_Pages::get_calendar_url()) . '" class="plairsoft-um__dropdown-item">'
                . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>'
                . esc_html__('Partidas', 'plairsoft-integration') . '</a>'
                . '<div class="plairsoft-um__dropdown-sep"></div>'
                . '<button type="button" class="plairsoft-um__dropdown-item plairsoft-um__dropdown-item--logout" onclick="plairsoftLogoutReal ? plairsoftLogoutReal() : (document.cookie=\'plairsoft_uid=;path=/;max-age=0\',location.reload())">'
                . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>'
                . esc_html__('Cerrar sesión', 'plairsoft-integration') . '</button>'
                . '</div>'
                . '</div>';
        } else {
            return '<div class="plairsoft-um">'
                . '<button type="button" class="plairsoft-um__login-btn" onclick="plairsoftHeaderLogin ? plairsoftHeaderLogin() : (window.open(\'' . esc_js($login_url) . '\',\'plairsoft_login\',\'width=500,height=650\'))">'
                . '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>'
                . esc_html__('Iniciar sesión', 'plairsoft-integration') . '</button>'
                . '</div>';
        }
    }

    // ─────────────────────────────────────────────
    //  [plairsoft_calendar]
    // ─────────────────────────────────────────────
    public static function render_calendar($atts = []): string {
        Plairsoft_Integration::instance()->load_public_assets();
        $api_key  = get_option('plairsoft_api_key', '');
        $field_id = (int) get_option('plairsoft_field_id', 0);

        if (!$api_key || !$field_id) {
            return self::notice(__('Plairsoft: configura la API Key desde el panel de administración.', 'plairsoft-integration'), 'warning');
        }

        $s        = get_option('plairsoft_style_settings', []);
        $layout   = $s['calendar_layout'] ?? 'grid';
        $per_page = (int) ($s['games_per_page'] ?? 10);
        $page     = min(1000, max(1, absint(wp_unslash($_GET['plairsoft_page'] ?? 1)))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- paginación pública
        $params   = ['limit' => $per_page, 'offset' => ($page - 1) * $per_page];

        // For calendar month view, fetch more games for the whole month
        if ($layout === 'calendar') {
            // El mes es el del campo: del día 1 a las 00:00 al día 1 del mes siguiente a las 00:00
            // en su hora, enviados como instantes UTC con «Z». Sin zona, el backend los leía en
            // UTC y el mes empezaba y acababa una o dos horas tarde (y más lejos de Greenwich).
            $tz        = plairsoft_site_timezone();
            $now       = new DateTimeImmutable('now', $tz);
            $cal_month = min(12, max(1, absint(wp_unslash($_GET['plairsoft_month'] ?? $now->format('n'))))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navegación pública del calendario
            $cal_year  = min((int) $now->format('Y') + 2, max((int) $now->format('Y') - 2, absint(wp_unslash($_GET['plairsoft_year'] ?? $now->format('Y'))))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navegación pública del calendario
            $from      = new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $cal_year, $cal_month), $tz);
            $to        = $from->modify('first day of next month');
            $utc       = new DateTimeZone('UTC');
            $params = [
                'limit'   => 100,
                'startAt' => $from->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
                'endAt'   => $to->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            ];
            if (strpos($tz->getName(), '/') !== false) {
                $params['tz'] = $tz->getName();
            }
        }

        $api    = new Plairsoft_API($api_key);
        $result = $api->get_games($field_id, $params);

        if (is_wp_error($result)) {
            return self::notice($result->get_error_message(), 'error');
        }

        $data        = $result;
        $games       = $data['data'] ?? $data;
        $total       = $data['total'] ?? count($games);
        $total_pages = ($layout !== 'calendar' && $per_page > 0) ? (int) ceil($total / $per_page) : 1;

        // Página más allá de la última (enlace viejo o inventado): se pinta la última
        if ($layout !== 'calendar' && $total_pages > 0 && $page > $total_pages) {
            $page   = $total_pages;
            $result = $api->get_games($field_id, ['limit' => $per_page, 'offset' => ($page - 1) * $per_page]);
            if (is_wp_error($result)) {
                return self::notice($result->get_error_message(), 'error');
            }
            $games = $result['data'] ?? $result;
        }

        // Fetch field data for sidebar and cover fallback
        $field_data  = null;
        $show_sidebar = !empty($s['show_sidebar']);
        if ($show_sidebar || $layout === 'grid') {
            $field_data = $api->get_field($field_id);
            if (is_wp_error($field_data)) $field_data = [];
        }

        // Partidas del listado en las que está inscrito el jugador (fichas cacheadas del plugin)
        $my_game_ids = Plairsoft_OAuth::is_logged_in() && is_array($games) ? Plairsoft_OAuth::inscribed_in(array_column($games, 'id')) : [];

        $detail_base  = Plairsoft_Pages::get_game_detail_base_url();
        // Nombres de meses y días en el idioma de la web. Las vistas del plugin ya usan wp_date();
        // estas variables se quedan para las vistas de un tema que todavía las lean.
        $utc          = new DateTimeZone('UTC');
        $meses_cortos = [''];
        $meses_largos = [''];
        for ($m = 1; $m <= 12; $m++) {
            $ts = gmmktime(12, 0, 0, $m, 15, 2026);
            $meses_cortos[] = mb_strtoupper(wp_date('M', $ts, $utc));
            $meses_largos[] = wp_date('F', $ts, $utc);
        }
        $dias_semana = [];
        for ($d = 0; $d < 7; $d++) {
            $dias_semana[] = plairsoft_ucfirst(wp_date('l', gmmktime(12, 0, 0, 1, 4 + $d, 2026), $utc)); // 4-ene-2026 es domingo
        }

        ob_start();
        ?>
        <div class="plairsoft-calendar" id="plairsoft-calendar">

            <?php if (!isset($s['show_calendar_title']) || $s['show_calendar_title']): ?>
                <h1 class="plairsoft-calendar__title"><?php esc_html_e('Calendario de partidas', 'plairsoft-integration'); ?></h1>
            <?php endif; ?>

            <?php
            // El campo cierra o ha cerrado (como en la web de Plairsoft): las partidas de esas
            // fechas ya están canceladas y no salen; se dice por qué y hasta cuándo
            $closure = plairsoft_field_closure(is_array($field_data) && $field_data ? $field_data : plairsoft_site_field());
            if ($closure) echo self::closure_notice($closure, !empty($games)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- closure_notice() escapa cada texto
            ?>

            <div class="plairsoft-calendar__content <?php echo $show_sidebar ? 'plairsoft-calendar__content--with-sidebar' : ''; ?>">
            <div class="plairsoft-calendar__main">

                <?php if (empty($games) && $layout !== 'calendar'): ?>
                    <div class="plairsoft-calendar__empty">
                        <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" style="opacity:.3;margin:0 auto 12px;display:block">
                            <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                        </svg>
                        <p><?php esc_html_e('No hay partidas programadas próximamente.', 'plairsoft-integration'); ?></p>
                    </div>
                <?php else: ?>

                    <?php if ($layout === 'grid'):
                        // Un tema que depende de un diseño (sus filtros leen sus tarjetas) lo fija con este filtro
                        $card_design = (string) apply_filters('plairsoft_card_design', $s['card_design'] ?? 'classic');
                        $field_cover = '';
                        if (is_array($field_data)) {
                            $field_cover = $field_data['frontPage']['contentUrl'] ?? ($field_data['images'][0]['image']['contentUrl'] ?? '');
                        }
                        // Determine card template
                        $card_template = 'calendar-grid-card.php';
                        if ($card_design === 'overlay') $card_template = 'cards/card-overlay.php';
                        elseif ($card_design === 'event') $card_template = 'cards/card-event.php';

                        $grid_class = 'plairsoft-calendar__grid';
                    ?>
                        <div class="<?php echo esc_attr($grid_class); ?>">
                            <?php
                            foreach ($games as $game):
                                // Prepare common variables for all card designs
                                $game_url    = Plairsoft_Pages::get_game_detail_url((int) $game['id'], $game['slug'] ?? '');
                                $start       = !empty($game['startAt']) ? plairsoft_datetime($game['startAt'], $game) : null;
                                $max         = (int) ($game['maxPlayers'] ?? 0);
                                $count       = (int) ($game['playersCount'] ?? 0);
                                $status_code = (int) ($game['status'] ?? 0);
                                $is_full     = plairsoft_is_full($game);
                                $cover       = $game['frontPage']['contentUrl'] ?? $field_cover;
                                $price       = (float) ($game['price'] ?? 0);
                                $offer       = isset($game['offerPercentage']) ? (float) $game['offerPercentage'] : null;
                                // El precio de la partida: la oferta anticipada solo cuenta pagando
                                // online y con antelación ($offer_until), no es un descuento sin más
                                $final_price = $price;
                                $offer_until = plairsoft_offer_until($game, $start);
                                $hide_count  = plairsoft_hides_player_count($game);
                                $day         = $start ? (int) $start->format('d') : '--';
                                $month       = $start ? mb_strtoupper(plairsoft_date('M', $start)) : '';
                                $date_full   = $start ? /* translators: fecha larga de PHP (10 de octubre de 2026) */ plairsoft_date(__('j \d\e F \d\e Y', 'plairsoft-integration'), $start) : '';
                                $time        = $start ? $start->format('H:i') : '';
                                $show_excerpt = !isset($s['show_excerpt']) || $s['show_excerpt'];
                                $show_price   = !isset($s['show_price']) || $s['show_price'];

                                $is_user_inscribed = !empty($my_game_ids) && in_array((int) $game['id'], $my_game_ids, true);

                                [$status_class, $status_label] = plairsoft_card_status($game, $is_user_inscribed, $start);

                                include plairsoft_view($card_template);
                            endforeach;
                            ?>
                        </div>
                    <?php elseif ($layout === 'list'): ?>
                        <?php include plairsoft_view('calendar-list.php'); ?>
                    <?php elseif ($layout === 'calendar'): ?>
                        <?php include plairsoft_view('calendar-month.php'); ?>
                    <?php endif; ?>

                    <?php if ($layout !== 'calendar' && $total_pages > 1):
                        $current_url = get_permalink();
                    ?>
                        <nav class="plairsoft-pagination">
                            <?php if ($page > 1): ?>
                                <a class="plairsoft-pagination__btn" href="<?php echo esc_url(add_query_arg('plairsoft_page', $page - 1, $current_url)); ?>">&larr; <?php esc_html_e('Anterior', 'plairsoft-integration'); ?></a>
                            <?php endif; ?>
                            <span class="plairsoft-pagination__info"><?php /* translators: 1: página actual, 2: número total de páginas */ echo esc_html(sprintf(__('Página %1$s de %2$s', 'plairsoft-integration'), $page, $total_pages)); ?></span>
                            <?php if ($page < $total_pages): ?>
                                <a class="plairsoft-pagination__btn" href="<?php echo esc_url(add_query_arg('plairsoft_page', $page + 1, $current_url)); ?>"><?php esc_html_e('Siguiente', 'plairsoft-integration'); ?> &rarr;</a>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>

                <?php endif; ?>
            </div>

            <?php if ($show_sidebar && is_array($field_data)): ?>
                <?php include plairsoft_view('calendar-sidebar.php'); ?>
            <?php endif; ?>

            </div><!-- /content -->
        </div>
        <?php
        return ob_get_clean();
    }

    // ─────────────────────────────────────────────
    //  [plairsoft_game_detail]
    // ─────────────────────────────────────────────
    public static function render_game_detail($atts = []): string {
        Plairsoft_Integration::instance()->load_public_assets();
        $api_key  = get_option('plairsoft_api_key', '');
        $field_id = (int) get_option('plairsoft_field_id', 0);

        if (!$api_key || !$field_id) {
            return self::notice(__('Plairsoft: configura la API Key desde el panel de administración.', 'plairsoft-integration'), 'warning');
        }

        $game_id = Plairsoft_Pages::current_game_id();
        if (!$game_id) {
            return self::notice(__('No se ha indicado ninguna partida.', 'plairsoft-integration'), 'warning');
        }

        $api    = new Plairsoft_API($api_key);
        $result = $api->get_game($field_id, $game_id);

        if (is_wp_error($result)) {
            return self::notice($result->get_error_message(), 'error');
        }

        $game = $result;

        $field_data = $api->get_field($field_id);
        if (!is_wp_error($field_data)) {
            $game['_field_full'] = $field_data;
        }

        // Con sesión, lo que es de cada jugador y no sale por la API key: si está inscrito
        // (`joined`) y su puesto en la lista de espera. La página con sesión no se cachea.
        $player_game = Plairsoft_Booking::player_game($game_id);
        if ($player_game) {
            $game['_joined'] = !empty($player_game['joined']);
            if (is_array($player_game['estadoDeLaListaDeEspera'] ?? null)) {
                $game['estadoDeLaListaDeEspera'] = $player_game['estadoDeLaListaDeEspera'];
            }
            // La plaza guardada se paga o se confirma con la forma de pago que eligió al apuntarse
            $mine = $game['estadoDeLaListaDeEspera']['miPuesto'] ?? null;
            if (is_array($mine) && !empty($mine['plazaGuardadaHasta']) && isset($mine['formaDePago']['type'])) {
                $game['_spot_price'] = Plairsoft_Booking::player_price($game_id, (int) $mine['formaDePago']['type']);
            }
        }

        $calendar_url = Plairsoft_Pages::get_calendar_url();

        ob_start();
        include plairsoft_view('game-detail.php');
        return ob_get_clean();
    }

    /**
     * Aviso del cierre del campo encima del calendario (fields.md §2.18.5 del backend), con los
     * mismos casos que la web: cerrado ahora (temporal, con o sin vuelta; o para siempre, con a
     * dónde se ha trasladado y lo que se jugó), o un cierre que empieza en los próximos 30 días.
     */
    private static function closure_notice(array $c, bool $has_games): string {
        /* translators: fecha de un cierre en formato de PHP (3 de noviembre) */
        $fmt_day = __('j \d\e F', 'plairsoft-integration');
        $day     = static fn(DateTimeInterface $d): string => plairsoft_date($fmt_day, $d);
        $lines   = [];

        if ($c['type'] === 'permanente' && $c['now']) {
            $title = __('Cerrado permanentemente', 'plairsoft-integration');
            /* translators: %s: mes y año del cierre (septiembre de 2026) */
            $lines[] = sprintf(__('Desde %s.', 'plairsoft-integration'), plairsoft_date(__('F \d\e Y', 'plairsoft-integration'), $c['from']));
        } elseif ($c['now']) {
            $title = __('Cerrado temporalmente', 'plairsoft-integration');
            /* translators: %s: primer día que vuelve a abrir (18 de noviembre) */
            $lines[] = $c['until'] ? sprintf(__('Vuelve a abrir el %s.', 'plairsoft-integration'), $day($c['until'])) : __('Hasta nuevo aviso.', 'plairsoft-integration');
        } else {
            if ($c['type'] === 'permanente') {
                /* translators: %s: primer día cerrado (3 de noviembre) */
                $title = sprintf(__('Cierra definitivamente el %s', 'plairsoft-integration'), $day($c['from']));
            } elseif ($c['until']) {
                $last = $c['until']->modify('-1 day'); // reabreEl es el primer día abierto
                $title = $last <= $c['from']
                    /* translators: %s: día del cierre (3 de noviembre) */
                    ? sprintf(__('Cierra el %s', 'plairsoft-integration'), $day($c['from']))
                    /* translators: 1: primer día cerrado, 2: último día cerrado (3 de noviembre) */
                    : sprintf(__('Cierra del %1$s al %2$s', 'plairsoft-integration'), $day($c['from']), $day($last));
            } else {
                /* translators: %s: primer día cerrado (3 de noviembre) */
                $title = sprintf(__('Cierra a partir del %s', 'plairsoft-integration'), $day($c['from']));
            }
            $lines[] = __('Hasta entonces abre con normalidad.', 'plairsoft-integration');
        }
        if ($c['note'] !== '') $lines[] = $c['note'];

        $html = '<div class="plairsoft-closure plairsoft-closure--' . esc_attr($c['now'] ? $c['type'] : 'programado') . '" role="status">'
            . '<strong class="plairsoft-closure__title">' . esc_html($title) . '</strong>';
        foreach ($lines as $line) $html .= '<p>' . esc_html($line) . '</p>';

        if ($c['type'] === 'permanente' && $c['now']) {
            if (!empty($c['moved_to']['slug'])) {
                /* translators: %s: nombre del campo al que se ha trasladado */
                $html .= '<p><a href="' . esc_url(plairsoft_web_field_url((string) $c['moved_to']['slug'])) . '" target="_blank" rel="noopener">' . esc_html(sprintf(__('Ahora juega en %s', 'plairsoft-integration'), (string) $c['moved_to']['name'])) . ' &rarr;</a></p>';
            }
            $sum = $c['summary'];
            if ($sum && (int) ($sum['partidas'] ?? 0) > 0 && !empty($sum['desde'])) {
                $tz    = $c['from']->getTimezone();
                $fmt_m = __('F \d\e Y', 'plairsoft-integration');
                try {
                    $from = plairsoft_date($fmt_m, new DateTimeImmutable((string) $sum['desde'], $tz));
                    $to   = !empty($sum['hasta']) ? plairsoft_date($fmt_m, new DateTimeImmutable((string) $sum['hasta'], $tz)) : $from;
                } catch (Exception $e) {
                    return $html . '</div>'; // una fecha rara de la API no tumba el calendario
                }
                $parts = [
                    /* translators: 1: mes de la primera partida, 2: mes de la última (febrero de 2025) */
                    $from === $to ? sprintf(__('Abierto en %s', 'plairsoft-integration'), $from) : sprintf(__('Abierto de %1$s a %2$s', 'plairsoft-integration'), $from, $to),
                    /* translators: %s: partidas que se jugaron en el campo */
                    sprintf(_n('%s partida', '%s partidas', (int) $sum['partidas'], 'plairsoft-integration'), number_format_i18n((int) $sum['partidas'])),
                ];
                if ((int) ($sum['jugadores'] ?? 0) > 0) {
                    /* translators: %s: jugadores distintos que jugaron en el campo */
                    $parts[] = sprintf(_n('%s jugador', '%s jugadores', (int) $sum['jugadores'], 'plairsoft-integration'), number_format_i18n((int) $sum['jugadores']));
                }
                $html .= '<p class="plairsoft-closure__summary">' . esc_html(implode(' · ', $parts)) . '</p>';
            }
        } elseif ($c['now'] && $has_games) {
            $html .= '<p>' . esc_html__('Las próximas partidas que ves abajo son de después de la vuelta.', 'plairsoft-integration') . '</p>';
        }
        return $html . '</div>';
    }

    private static function notice(string $message, string $type = 'info'): string {
        $icon = $type === 'error' ? '⚠️' : 'ℹ️';
        return '<div class="plairsoft-notice plairsoft-notice--' . esc_attr($type) . '">'
             . $icon . ' ' . esc_html($message)
             . '</div>';
    }
}
