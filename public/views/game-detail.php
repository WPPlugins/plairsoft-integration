<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * Variables: $game (array), $calendar_url (string)
 *
 * `$game` es la ficha por la API key (lo público). Con sesión, además: `_joined` (si el jugador
 * está inscrito), su `estadoDeLaListaDeEspera` con `miPuesto`, y `_spot_price` (el precio de su
 * plaza guardada). Ver Plairsoft_Shortcodes::render_game_detail().
 */

// Style settings
$s = get_option('plairsoft_style_settings', []);
$show_description = !isset($s['show_description']) || $s['show_description'];
$show_rules       = !isset($s['show_rules']) || $s['show_rules'];
$show_power       = !isset($s['show_power']) || $s['show_power'];
$show_referees    = !isset($s['show_referees']) || $s['show_referees'];
$show_players_list = !isset($s['show_players']) || $s['show_players'];
$show_teams_list  = !isset($s['show_teams']) || $s['show_teams'];

// Fecha y hora en la hora del campo (la del lugar donde se juega), no en la de la web ni la del navegador
$game_tz      = plairsoft_game_timezone($game, $game['_field_full'] ?? null);
$start        = !empty($game['startAt']) ? plairsoft_datetime($game['startAt'], $game_tz) : null;
$end          = !empty($game['endAt']) ? plairsoft_datetime($game['endAt'], $game_tz) : null;
$now          = new DateTime('now', $game_tz);
$status_code  = (int) ($game['status'] ?? 0);
$max          = (int) ($game['maxPlayers'] ?? 0);
$count        = (int) ($game['playersCount'] ?? 0);
// Llena para el público: con gente en la lista de espera, una plaza que se libera es de la lista
$slots_left   = plairsoft_free_spots($game);
$pct          = ($max > 0) ? min(100, round(($count / $max) * 100)) : 0;
$is_full      = plairsoft_is_full($game);

// Field full data
$ff           = $game['_field_full'] ?? [];
$gf           = is_array($game['field'] ?? null) ? $game['field'] : [];
// El campo puede ocultar cuántos van (como en la app): se enseña el aforo, no los inscritos
$hide_count   = plairsoft_hides_player_count($game);

// Price: el de la partida. La oferta anticipada solo cuenta pagando online y con antelación
// (la calcula el backend al reservar), así que aquí no se descuenta: se dice cuándo aplica.
$price        = (float) ($game['price'] ?? 0);
$offer        = isset($game['offerPercentage']) ? (float) $game['offerPercentage'] : null;
$final_price  = $price;
$offer_until  = plairsoft_offer_until($game, $start);

// Status
$is_upcoming = $start && $start > $now;
if ($status_code === 2) {
    $status_class = 'cancelled';
    $status_label = __('Cancelada', 'plairsoft-integration');
} elseif ($status_code === 1 || ($end && $end < $now)) {
    $status_class = 'finished';
    $status_label = __('Finalizada', 'plairsoft-integration');
} elseif ($start && $start <= $now) {
    $status_class = 'in-progress';
    $status_label = __('En curso', 'plairsoft-integration');
} else {
    $status_class = 'open';
    $status_label = __('Inscripción abierta', 'plairsoft-integration');
}

// Teams & Players
$teams    = $game['teams'] ?? [];
$players  = $game['players'] ?? [];
$referees = $game['referees'] ?? [];

// FPS limits
$fps_limits = [];
$fps_fields = [
    'maxPistolPower'       => __('Pistola', 'plairsoft-integration'),
    'maxAssaultRiflePower' => __('Asalto', 'plairsoft-integration'),
    'maxSniperPower'       => __('Francotirador', 'plairsoft-integration'),
    'maxShotgunPower'      => __('Escopeta', 'plairsoft-integration'),
    'maxSupportPower'      => __('Apoyo', 'plairsoft-integration'),
    'maxDMRPower'          => 'DMR',
];
foreach ($fps_fields as $key => $label) {
    if (!empty($game[$key]) && (float) $game[$key] > 0) {
        $joules = round((float) $game[$key], 2);
        $fps_limits[] = ['label' => $label, 'value' => $joules];
    }
}

// Fecha larga en el idioma de la web y en la hora del campo (Sábado 10 de octubre, 2026)
/* translators: fecha larga de la ficha en formato de PHP (sábado 10 de octubre, 2026) */
$fecha_larga = $start ? plairsoft_ucfirst(plairsoft_date(__('l j \d\e F, Y', 'plairsoft-integration'), $start)) : '';
// Partida de varios días (una milsim de fin de semana): «Sáb 10 oct – Dom 11 oct»
$multi_day = $start && $end && $start->format('Y-m-d') !== $end->format('Y-m-d');
if ($multi_day) {
    $fecha_larga = plairsoft_ucfirst(plairsoft_short_day($start)) . ' – ' . plairsoft_ucfirst(plairsoft_short_day($end));
}

// Importes en la divisa de la partida
$currency = plairsoft_currency($game);

// OAuth / Registration
$field_id      = (int) get_option('plairsoft_field_id', 0);
$is_logged_in  = Plairsoft_OAuth::is_logged_in();
$oauth_user    = Plairsoft_OAuth::get_user();
$login_url     = Plairsoft_OAuth::get_login_url(Plairsoft_Pages::get_game_detail_url((int) $game['id'], $game['slug'] ?? ''));
$has_oauth     = !empty(get_option('plairsoft_client_id', '')) || defined('PLAIRSOFT_OAUTH_CLIENT_ID');

// Check if current user is already inscribed (con su token, `joined`; si no, la lista pública)
$user_is_inscribed = !empty($game['_joined']);
if (!$user_is_inscribed && $is_logged_in && $oauth_user && !empty($players)) {
    foreach ($players as $p) {
        $pu = (isset($p['user']) && is_array($p['user'])) ? $p['user'] : null;
        if ($pu && isset($pu['id']) && $pu['id'] == $oauth_user['id']) {
            $user_is_inscribed = true;
            break;
        }
    }
}

// Inscripciones y bajas: hasta cuándo (en la hora del campo)
$signup_closed   = !empty($game['isSignUpClosed']);
$leave_closed    = !empty($game['isLeaveClosed']);
$signup_deadline = plairsoft_short_datetime($game['signUpDeadline'] ?? null, $game_tz);
$leave_deadline  = plairsoft_short_datetime($game['leaveDeadline'] ?? null, $game_tz);

// Lista de espera (partida llena): la de todos y, con sesión, el puesto del jugador
$waitlist   = plairsoft_waitlist($game);
$my_spot    = $waitlist['mine'] ?? null;
$spot_until = !empty($my_spot['plazaGuardadaHasta']) ? plairsoft_datetime((string) $my_spot['plazaGuardadaHasta'], $game_tz) : null;
$has_held   = $spot_until && $spot_until > $now;
$in_queue   = $my_spot && !$has_held && ($my_spot['estado'] ?? '') === 'esperando';
// Plaza guardada vencida que el reparto aún no ha retirado: ya no es suya (el backend mira la hora)
$spot_expired = $my_spot && !$has_held && !$in_queue;
// Quien está en la lista, o ya inscrito, no se apunta otra vez
$can_wait   = $waitlist && !$user_is_inscribed && !$my_spot && ($waitlist['can_join'] ?? (!$waitlist['closed'] && $is_full && !$signup_closed));

$is_open      = $status_class === 'open';
$can_register = $is_open && !$is_full && !$signup_closed && !$user_is_inscribed && !$my_spot;
$show_cta     = $is_open && ($can_register || $user_is_inscribed || $my_spot || $can_wait);

// Field
$field_name   = $ff['name'] ?? ($gf['name'] ?? '');
$field_logo   = $ff['logo']['contentUrl'] ?? ($gf['logo']['contentUrl'] ?? '');
$field_score  = $ff['score'] ?? ($gf['score'] ?? null);
$field_reviews = (int) ($ff['reviewsCount'] ?? ($ff['reviewCount'] ?? ($gf['reviewCount'] ?? 0)));
$field_address = $ff['address'] ?? ($gf['address'] ?? '');
$field_city   = $ff['city']['name'] ?? '';
$field_state  = $ff['state']['name'] ?? '';
$field_place  = implode(', ', array_filter([$field_city, $field_state]));
$field_types  = array_values(array_filter(array_map(static fn($c) => is_array($c) ? trim((string) ($c['name'] ?? '')) : '', (array) ($ff['characteristics'] ?? ($gf['characteristics'] ?? [])))));

// Cómo llegar: la ubicación de la partida o la del campo
$lat = $game['latitude'] ?? ($gf['latitude'] ?? ($ff['latitude'] ?? null));
$lng = $game['longitude'] ?? ($gf['longitude'] ?? ($ff['longitude'] ?? null));
$maps_url = ($lat && $lng)
    ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($lat . ',' . $lng)
    : ($field_address ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($field_address . ($field_place ? ', ' . $field_place : '')) : '');

// Menores: lo que dice el campo (como la app)
$minors = [];
$minors_src = array_key_exists('allowMinors', $gf) ? $gf : $ff;
if (array_key_exists('allowMinors', $minors_src) && $minors_src['allowMinors'] !== null) {
    if (!$minors_src['allowMinors']) {
        $minors[] = __('El campo no admite menores.', 'plairsoft-integration');
    } else {
        $minors[] = __('El campo admite menores.', 'plairsoft-integration');
        if (!empty($minors_src['minorRequiresAdult'])) $minors[] = __('Los menores tienen que ir acompañados de un adulto.', 'plairsoft-integration');
        if (!empty($minors_src['minorRequiresWrittenAuth'])) $minors[] = __('Los menores necesitan autorización escrita de su tutor.', 'plairsoft-integration');
        if (!empty($minors_src['manageMinorAuthorizations'])) $minors[] = __('El campo gestiona las autorizaciones de los menores.', 'plairsoft-integration');
    }
}

// Roles con su hueco: lo que queda según los inscritos (el backend lo impone al inscribir)
$roles = [];
foreach ((array) ($game['roles'] ?? []) as $role) {
    if (!is_array($role) || empty($role['name'])) continue;
    $taken = 0;
    foreach ((array) $players as $p) {
        if (is_array($p) && (int) ($p['role']['id'] ?? 0) === (int) ($role['id'] ?? -1)) $taken++;
    }
    $role_max = (int) ($role['max'] ?? 0);
    $roles[] = ['name' => (string) $role['name'], 'max' => $role_max, 'free' => $role_max > 0 ? max(0, $role_max - $taken) : null];
}

// Galería y archivos de la partida
$images = [];
foreach ((array) ($game['images'] ?? []) as $img) {
    $src = is_array($img) ? ($img['image'] ?? $img) : null;
    if (!is_array($src) || empty($src['contentUrl'])) continue;
    $images[] = ['thumb' => $src['content600'] ?? ($src['content300'] ?? $src['contentUrl']), 'full' => $src['content1200'] ?? $src['contentUrl']];
}
$files = [];
foreach ((array) ($game['files'] ?? []) as $file) {
    if (!is_array($file) || empty($file['id']) || empty($file['fileObject']['contentUrl'])) continue;
    // Por el plugin: la URL de Plairsoft está firmada y caduca en una hora, y la página se cachea
    $files[] = ['name' => trim((string) ($file['name'] ?? '')) ?: __('Archivo', 'plairsoft-integration'), 'url' => Plairsoft_Pages::game_file_url((int) $game['id'], (int) $file['id'])];
}

// Cover image: game frontPage > field frontPage > first field image
$cover_url = '';
if (!empty($game['frontPage']['contentUrl'])) {
    $cover_url = $game['frontPage']['contentUrl'];
} elseif (!empty($ff['frontPage']['contentUrl'])) {
    $cover_url = $ff['frontPage']['contentUrl'];
} elseif (!empty($ff['images'][0]['image']['contentUrl'])) {
    $cover_url = $ff['images'][0]['image']['contentUrl'];
}

// Política de reembolso del campo, para el aviso al darse de baja
$refund_hours = (int) ($ff['refundHours'] ?? ($gf['refundHours'] ?? 72));
$refund_pct   = (int) ($ff['refundPercentage'] ?? 100);
$leave_note   = [];
if ($waitlist && (int) ($waitlist['waiting'] ?? 0) > 0) {
    $leave_note[] = $waitlist['mode'] === 'manual'
        ? __('El campo elige a quién de la lista de espera da tu plaza.', 'plairsoft-integration')
        : __('Tu plaza pasa al primero de la lista de espera.', 'plairsoft-integration');
}
/* translators: 1: porcentaje que se devuelve, 2: horas de antelación */
$leave_note[] = sprintf(__('Política de reembolso: %1$d%% si cancelas con más de %2$dh de antelación.', 'plairsoft-integration'), $refund_pct, $refund_hours);
if ($waitlist && (int) ($waitlist['waiting'] ?? 0) > 0 && !empty($ff['devolverSiSeCubre'])) {
    $leave_note[] = __('Si pagaste online y tu plaza la ocupa alguien de la lista de espera, te devolvemos el 100 %.', 'plairsoft-integration');
}

// La plaza guardada: hasta cuándo, en palabras («hasta las 18:30», «hasta mañana a las 10:00»)
$spot_until_text = '';
if ($has_held) {
    $today = (new DateTime('now', $game_tz))->format('Y-m-d');
    $tomorrow = (new DateTime('tomorrow', $game_tz))->format('Y-m-d');
    $day = $spot_until->format('Y-m-d');
    $time = $spot_until->format('H:i');
    /* translators: %s: hora (18:30) */
    if ($day === $today) $spot_until_text = sprintf(__('hasta las %s', 'plairsoft-integration'), $time);
    /* translators: %s: hora (10:00) */
    elseif ($day === $tomorrow) $spot_until_text = sprintf(__('hasta mañana a las %s', 'plairsoft-integration'), $time);
    /* translators: 1: día (sáb 10 oct), 2: hora (10:00) */
    else $spot_until_text = sprintf(__('hasta el %1$s a las %2$s', 'plairsoft-integration'), plairsoft_short_day($spot_until), $time);
}
$spot_to_pay   = $has_held && ($my_spot['paraQue'] ?? '') === 'pagar';
$spot_pay_type = (int) ($my_spot['formaDePago']['type'] ?? -1);

// Lo que eligió al apuntarse a la lista: extras (con su precio) y el total de su plaza
$spot_extras = [];
$spot_extra_prices = [];
$extras_total = 0.0;
foreach ((array) ($my_spot['productIds'] ?? []) as $pid) {
    foreach ((array) ($game['products'] ?? []) as $prod) {
        $fp = is_array($prod) ? ($prod['fieldProduct'] ?? $prod) : null;
        if (is_array($fp) && (int) ($fp['id'] ?? 0) === (int) $pid) {
            $spot_extras[] = ['name' => (string) ($fp['name'] ?? ''), 'price' => (float) ($fp['price'] ?? 0)];
            $spot_extra_prices[(int) $pid] = (float) ($fp['price'] ?? 0);
            $extras_total += (float) ($fp['price'] ?? 0);
        }
    }
}
$spot_price = is_array($game['_spot_price'] ?? null) ? $game['_spot_price'] : null;
$spot_ticket = $spot_price ? (float) $spot_price['finalPrice'] : $price;
$spot_total  = $spot_ticket + $extras_total;
$spot_team   = null;
$spot_role   = null;
foreach ((array) $teams as $t) if (is_array($t) && (int) ($t['id'] ?? 0) === (int) ($my_spot['gameTeam'] ?? -1)) $spot_team = (string) ($t['name'] ?? '');
foreach ((array) ($game['roles'] ?? []) as $r) if (is_array($r) && (int) ($r['id'] ?? 0) === (int) ($my_spot['gameRole'] ?? -1)) $spot_role = (string) ($r['name'] ?? '');

// Plazo de la plaza guardada, para explicarlo («2 h para pagar, 30 min si falta poco»)
$plazo     = $waitlist['deadline'] ?? [];
$plazo_min = (int) ($plazo['minutos'] ?? 120);
$plazo_cerca = (int) ($plazo['minutosCercaDelInicio'] ?? 30);
$fmt_minutes = static function (int $m): string {
    /* translators: %d: horas */
    if ($m >= 60 && $m % 60 === 0) return sprintf(__('%d h', 'plairsoft-integration'), intdiv($m, 60));
    /* translators: %d: minutos */
    return sprintf(__('%d min', 'plairsoft-integration'), $m);
};
$waiting_people = (int) ($waitlist['waiting'] ?? 0) + (int) ($waitlist['held'] ?? 0);

// Barra de usuario (nombre y «Cerrar sesión») de los estados con sesión
$u_name = $oauth_user['username'] ?? $oauth_user['name'] ?? __('Jugador', 'plairsoft-integration');
$u_initials = mb_strtoupper(mb_substr($u_name, 0, 2));
$u_avatar = $oauth_user['avatar'] ?? '';
$user_bar = static function () use ($u_avatar, $u_initials, $u_name): void { ?>
    <div class="plairsoft-game-detail__user-bar">
        <div class="plairsoft-game-detail__user-info">
            <div class="plairsoft-game-detail__person-avatar" style="width:28px;height:28px">
                <?php if ($u_avatar): ?>
                    <img src="<?php echo esc_url($u_avatar); ?>" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:50%" />
                <?php else: ?>
                    <span><?php echo esc_html($u_initials); ?></span>
                <?php endif; ?>
            </div>
            <span class="plairsoft-game-detail__user-name"><?php echo esc_html($u_name); ?></span>
        </div>
        <button type="button" class="plairsoft-game-detail__logout-btn" onclick="plairsoftLogoutReal()"><?php esc_html_e('Cerrar sesión', 'plairsoft-integration'); ?></button>
    </div>
<?php };
$game_id_int = (int) $game['id'];
?>

<!-- Mobile sticky bottom bar -->
<?php if ($show_cta && !$spot_expired): ?>
<div class="plairsoft-game-detail__mobile-bar">
    <div class="plairsoft-game-detail__mobile-bar-price">
        <?php if ($has_held): ?>
            <span class="plairsoft-game-detail__mobile-bar-label"><?php esc_html_e('¡Tienes plaza!', 'plairsoft-integration'); ?></span>
            <span class="plairsoft-game-detail__mobile-bar-amount" data-plairsoft-countdown="<?php echo esc_attr(gmdate('Y-m-d\TH:i:s\Z', $spot_until->getTimestamp())); ?>"></span>
        <?php elseif ($in_queue): ?>
            <span class="plairsoft-game-detail__mobile-bar-label"><?php esc_html_e('En la lista de espera', 'plairsoft-integration'); ?></span>
            <span class="plairsoft-game-detail__mobile-bar-amount"><?php echo esc_html(plairsoft_ordinal((int) ($my_spot['posicion'] ?? 0))); ?></span>
        <?php elseif ($can_wait): ?>
            <span class="plairsoft-game-detail__mobile-bar-label"><?php esc_html_e('Lista de espera', 'plairsoft-integration'); ?></span>
            <?php /* translators: %s: importe (0,00 €) */ ?>
            <span class="plairsoft-game-detail__mobile-bar-amount"><?php echo esc_html(sprintf(__('Ahora %s', 'plairsoft-integration'), plairsoft_money(0, $currency))); ?></span>
        <?php else: ?>
            <span class="plairsoft-game-detail__mobile-bar-label"><?php esc_html_e('Total', 'plairsoft-integration'); ?></span>
            <span class="plairsoft-game-detail__mobile-bar-amount"><?php echo esc_html($price > 0 ? plairsoft_money($final_price, $currency) : __('Gratis', 'plairsoft-integration')); ?></span>
        <?php endif; ?>
    </div>
    <?php if ($user_is_inscribed): ?>
        <span class="plairsoft-game-detail__mobile-bar-btn plairsoft-game-detail__mobile-bar-btn--inscribed">✓ <?php esc_html_e('Inscrito', 'plairsoft-integration'); ?></span>
    <?php elseif ($has_held && $spot_to_pay): ?>
        <button type="button" class="plairsoft-game-detail__mobile-bar-btn" onclick="plairsoftPaySpot(<?php echo (int) $game_id_int; ?>)"><?php esc_html_e('Pagar mi plaza', 'plairsoft-integration'); ?></button>
    <?php elseif ($has_held): ?>
        <button type="button" class="plairsoft-game-detail__mobile-bar-btn" onclick="plairsoftConfirmSpot(<?php echo (int) $game_id_int; ?>)"><?php esc_html_e('Confirmar mi plaza', 'plairsoft-integration'); ?></button>
    <?php elseif ($in_queue): ?>
        <a class="plairsoft-game-detail__mobile-bar-btn plairsoft-game-detail__mobile-bar-btn--secondary" href="#plairsoft-auth-section"><?php esc_html_e('Mi puesto', 'plairsoft-integration'); ?></a>
    <?php elseif (!$is_logged_in): ?>
        <button type="button" class="plairsoft-game-detail__mobile-bar-btn" onclick="plairsoftOpenLogin()"><?php esc_html_e('Iniciar sesión', 'plairsoft-integration'); ?></button>
    <?php elseif ($can_wait): ?>
        <button type="button" class="plairsoft-game-detail__mobile-bar-btn" onclick="plairsoftStartWaitlist(<?php echo (int) $game_id_int; ?>)"><?php esc_html_e('Apuntarme a la lista', 'plairsoft-integration'); ?></button>
    <?php else: ?>
        <button type="button" class="plairsoft-game-detail__mobile-bar-btn" onclick="plairsoftStartBooking(<?php echo (int) $game_id_int; ?>)"><?php esc_html_e('Reservar', 'plairsoft-integration'); ?></button>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="plairsoft-game-detail">

    <a class="plairsoft-game-detail__back" href="<?php echo esc_url($calendar_url); ?>">
        &larr; <?php esc_html_e('Volver al calendario', 'plairsoft-integration'); ?>
    </a>

    <!-- Hero -->
    <div class="plairsoft-game-detail__hero">
        <?php if ($cover_url): ?>
            <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($game['name'] ?? ''); ?>" class="plairsoft-game-detail__hero-img" />
        <?php endif; ?>
        <div class="plairsoft-game-detail__hero-overlay"></div>
        <div class="plairsoft-game-detail__hero-content">
            <div class="plairsoft-game-detail__hero-bottom">
                <?php if ($status_class !== 'open'): ?>
                    <span class="plairsoft-game-detail__status plairsoft-game-detail__status--<?php echo esc_attr($status_class); ?>"><?php echo esc_html($status_label); ?></span>
                <?php elseif (!empty($game['hasPassword'])): ?>
                    <span class="plairsoft-game-detail__status"><?php esc_html_e('Partida privada', 'plairsoft-integration'); ?></span>
                <?php endif; ?>
                <h1 class="plairsoft-game-detail__title">
                    <?php echo esc_html($game['name'] ?? __('Partida', 'plairsoft-integration')); ?>
                </h1>
                <div class="plairsoft-game-detail__hero-meta">
                    <?php if ($field_logo): ?>
                        <img src="<?php echo esc_url($field_logo); ?>" alt="" class="plairsoft-game-detail__hero-field-logo" />
                    <?php endif; ?>
                    <span class="plairsoft-game-detail__hero-field-name"><?php echo esc_html($field_name); ?></span>
                    <?php if ($field_score !== null): ?>
                        <span class="plairsoft-game-detail__hero-rating">★ <?php echo esc_html(number_format_i18n((float) $field_score, 1)); ?></span>
                        <?php if ($field_reviews > 0): ?>
                            <span class="plairsoft-game-detail__hero-reviews">(<?php echo esc_html($field_reviews); ?>)</span>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php if ($max > 0): ?>
                    <span class="plairsoft-game-detail__hero-badge"><?php
                        echo esc_html($hide_count
                            /* translators: %s: plazas totales de la partida */
                            ? sprintf(_n('Aforo de %s jugador', 'Aforo de %s jugadores', $max, 'plairsoft-integration'), $max)
                            /* translators: 1: jugadores inscritos, 2: plazas totales */
                            : sprintf(_n('%1$s/%2$s jugador inscrito', '%1$s/%2$s jugadores inscritos', $max, 'plairsoft-integration'), $count, $max));
                    ?></span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="plairsoft-game-detail__layout">

        <!-- Main content -->
        <div class="plairsoft-game-detail__main">

            <?php if ($status_code === 2): ?>
                <div class="plairsoft-game-detail__cancelled-notice" role="status">
                    <strong><?php esc_html_e('Esta partida se ha cancelado', 'plairsoft-integration'); ?></strong>
                    <p><?php echo esc_html(!empty($game['cancelledText']) ? $game['cancelledText'] : __('Quien la organizaba la ha cancelado y ya no admite inscripciones.', 'plairsoft-integration')); ?></p>
                    <a href="<?php echo esc_url($calendar_url); ?>"><?php esc_html_e('Ver otras partidas', 'plairsoft-integration'); ?></a>
                </div>
            <?php elseif ($status_class === 'finished'): ?>
                <div class="plairsoft-game-detail__finished-notice" role="status">
                    <?php esc_html_e('Esta partida ya ha terminado.', 'plairsoft-integration'); ?>
                    <a href="<?php echo esc_url($calendar_url); ?>"><?php esc_html_e('Ver las próximas', 'plairsoft-integration'); ?></a>
                </div>
            <?php endif; ?>

            <?php if ($show_description && !empty($game['description'])): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Descripción de la partida', 'plairsoft-integration'); ?></h2>
                    <div class="plairsoft-game-detail__text">
                        <?php echo wp_kses_post($game['description']); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (!empty($game['itinerary'])): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Itinerario', 'plairsoft-integration'); ?></h2>
                    <div class="plairsoft-game-detail__text">
                        <?php echo wp_kses_post(wpautop((string) $game['itinerary'])); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($show_rules && !empty($game['rules'])): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Normas', 'plairsoft-integration'); ?></h2>
                    <div class="plairsoft-game-detail__text">
                        <?php echo wp_kses_post($game['rules']); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($images): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Galería de fotos', 'plairsoft-integration'); ?></h2>
                    <div class="plairsoft-game-detail__gallery">
                        <?php foreach ($images as $img): ?>
                            <a href="<?php echo esc_url($img['full']); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url($img['thumb']); ?>" alt="" loading="lazy" /></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($show_power && !empty($fps_limits)): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Potencia de réplicas', 'plairsoft-integration'); ?></h2>
                    <div class="plairsoft-power-grid">
                        <?php foreach ($fps_limits as $item):
                            // Max reference: 3J (sniper territory). Clamp percentage.
                            $pct_power = min(100, ($item['value'] / 3) * 100);
                            // Color zones: green < 1J, yellow 1-1.5J, red > 1.5J
                            if ($item['value'] < 1) $zone = 'green';
                            elseif ($item['value'] <= 1.5) $zone = 'yellow';
                            else $zone = 'red';
                        ?>
                            <div class="plairsoft-power-item">
                                <span class="plairsoft-power-label"><?php echo esc_html($item['label']); ?></span>
                                <span class="plairsoft-power-value"><?php echo esc_html(plairsoft_number((float) $item['value'])); ?>&nbsp;J</span>
                                <div class="plairsoft-power-bar">
                                    <div class="plairsoft-power-bar__track"></div>
                                    <div class="plairsoft-power-bar__indicator" style="left:<?php echo esc_attr($pct_power); ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($roles): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Roles disponibles', 'plairsoft-integration'); ?></h2>
                    <ul class="plairsoft-game-detail__roles">
                        <?php foreach ($roles as $role): ?>
                            <li>
                                <span><?php echo esc_html($role['name']); ?></span>
                                <?php if ($role['free'] !== null): ?>
                                    <span class="plairsoft-game-detail__role-free<?php echo $role['free'] === 0 ? ' plairsoft-game-detail__role-free--none' : ''; ?>"><?php
                                        echo esc_html($role['free'] === 0
                                            ? __('Completo', 'plairsoft-integration')
                                            /* translators: 1: huecos libres del rol, 2: huecos totales */
                                            : sprintf(_n('%1$s libre de %2$s', '%1$s libres de %2$s', $role['free'], 'plairsoft-integration'), $role['free'], $role['max']));
                                    ?></span>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php
            // Helper to extract person data safely
            if (!function_exists('plairsoft_person_data')) {
            function plairsoft_person_data(array $entry, bool $is_referee = false): array {
                if ($is_referee) {
                    $u = (isset($entry['user']) && is_array($entry['user'])) ? $entry['user'] : $entry;
                    $name = $u['username'] ?? ($u['firstName'] ?? __('Árbitro', 'plairsoft-integration'));
                } else {
                    $u = (isset($entry['user']) && is_array($entry['user'])) ? $entry['user'] : null;
                    $name = !empty($entry['displayName']) ? $entry['displayName']
                        : ($u ? ($u['username'] ?? $u['firstName'] ?? '') : '');
                    if (empty($name)) $name = __('Jugador', 'plairsoft-integration');
                }
                $avatar = !empty($entry['avatar']) ? $entry['avatar'] : ($u && !empty($u['avatar']) ? $u['avatar'] : null);
                if (is_array($avatar)) $avatar = $avatar['contentUrl'] ?? $avatar['content200'] ?? null;
                $team = (isset($entry['team']) && is_array($entry['team'])) ? $entry['team'] : null;
                $role = (isset($entry['role']) && is_array($entry['role'])) ? $entry['role'] : null;
                return compact('name', 'avatar', 'team', 'role');
            }
            }
            ?>

            <!-- Referees (first) -->
            <?php if ($show_referees && !empty($referees) && is_array($referees)): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Árbitros', 'plairsoft-integration'); ?></h2>
                    <div class="plairsoft-game-detail__people-grid">
                        <?php foreach ($referees as $ref):
                            if (!is_array($ref)) continue;
                            $p = plairsoft_person_data($ref, true);
                        ?>
                            <div class="plairsoft-game-detail__person-card">
                                <div class="plairsoft-game-detail__person-avatar plairsoft-game-detail__person-avatar--referee">
                                    <?php if ($p['avatar'] && is_string($p['avatar'])): ?>
                                        <img src="<?php echo esc_url($p['avatar']); ?>" alt="" loading="lazy" />
                                    <?php else: ?>
                                        <span><?php echo esc_html(mb_strtoupper(mb_substr($p['name'], 0, 2))); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="plairsoft-game-detail__person-info">
                                    <span class="plairsoft-game-detail__person-name"><?php echo esc_html($p['name']); ?></span>
                                    <span class="plairsoft-game-detail__person-role plairsoft-game-detail__person-role--referee"><?php esc_html_e('Árbitro', 'plairsoft-integration'); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($hide_count && ($show_players_list || $show_teams_list) && !empty($players)): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Jugadores inscritos', 'plairsoft-integration'); ?></h2>
                    <p class="plairsoft-game-detail__muted"><?php esc_html_e('El campo ha decidido no mostrar los jugadores inscritos.', 'plairsoft-integration'); ?></p>
                </div>
            <?php endif; ?>

            <!-- Players (inscribed) -->
            <?php if (!$hide_count && $show_players_list && !empty($players) && is_array($players)): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Jugadores inscritos', 'plairsoft-integration'); ?></h2>
                    <div class="plairsoft-game-detail__people-grid">
                        <?php foreach ($players as $player):
                            if (!is_array($player)) continue;
                            $p = plairsoft_person_data($player);
                        ?>
                            <div class="plairsoft-game-detail__person-card">
                                <div class="plairsoft-game-detail__person-avatar">
                                    <?php if ($p['avatar'] && is_string($p['avatar'])): ?>
                                        <img src="<?php echo esc_url($p['avatar']); ?>" alt="" loading="lazy" />
                                    <?php else: ?>
                                        <span><?php echo esc_html(mb_strtoupper(mb_substr($p['name'], 0, 2))); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="plairsoft-game-detail__person-info">
                                    <span class="plairsoft-game-detail__person-name"><?php echo esc_html($p['name']); ?></span>
                                    <?php if ($p['team'] && !empty($p['team']['name'])): ?>
                                        <span class="plairsoft-game-detail__person-role" <?php if (sanitize_hex_color($p['team']['color'] ?? '')): ?>style="color:<?php echo esc_attr(sanitize_hex_color($p['team']['color'])); ?>"<?php endif; ?>>
                                            <?php echo esc_html($p['team']['name']); ?>
                                        </span>
                                    <?php elseif ($p['role'] && !empty($p['role']['name'])): ?>
                                        <span class="plairsoft-game-detail__person-role"><?php echo esc_html($p['role']['name']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Teams -->
            <?php if ($show_teams_list && !empty($teams) && count($teams) >= 2): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Equipos', 'plairsoft-integration'); ?></h2>
                    <?php if (array_key_exists('isTeamSelectable', $game)): ?>
                        <p class="plairsoft-game-detail__muted"><?php echo esc_html(!empty($game['isTeamSelectable'])
                            ? __('Eliges equipo al inscribirte. El campo puede cambiarte para equilibrar.', 'plairsoft-integration')
                            : __('El campo reparte los equipos.', 'plairsoft-integration')); ?></p>
                    <?php endif; ?>
                    <div class="plairsoft-game-detail__teams-grid">
                        <?php foreach ($teams as $team):
                            $team_players = $hide_count ? [] : ($team['players'] ?? []);
                        ?>
                            <div class="plairsoft-game-detail__team-card" <?php if (sanitize_hex_color($team['color'] ?? '')): ?>style="border-left: 4px solid <?php echo esc_attr(sanitize_hex_color($team['color'])); ?>"<?php endif; ?>>
                                <div class="plairsoft-game-detail__team-header">
                                    <span class="plairsoft-game-detail__team-name">
                                        <?php echo esc_html($team['name'] ?? __('Equipo', 'plairsoft-integration')); ?>
                                    </span>
                                    <?php if (isset($team['maxPlayers']) && !$hide_count): ?>
                                        <span class="plairsoft-game-detail__team-slots">
                                            <?php echo esc_html(count($team['players'] ?? []) . ' / ' . $team['maxPlayers']); ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($team_players)): ?>
                                    <ul class="plairsoft-game-detail__team-players">
                                        <?php foreach ($team_players as $tp):
                                            $tp_name = $tp['displayName'] ?? ($tp['user']['username'] ?? ($tp['user']['firstName'] ?? __('Jugador', 'plairsoft-integration')));
                                        ?>
                                            <li><?php echo esc_html($tp_name); ?></li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($files): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Archivos adjuntos', 'plairsoft-integration'); ?></h2>
                    <ul class="plairsoft-game-detail__files">
                        <?php foreach ($files as $file): ?>
                            <li><a href="<?php echo esc_url($file['url']); ?>" target="_blank" rel="noopener nofollow"><?php echo esc_html($file['name']); ?></a></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if (!empty($game['mainVideo'])): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Vídeo', 'plairsoft-integration'); ?></h2>
                    <div class="plairsoft-game-detail__video">
                        <?php echo wp_kses(plairsoft_oembed((string) $game['mainVideo']), plairsoft_oembed_allowed_html()); ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($field_address || $maps_url): ?>
                <div class="plairsoft-game-detail__section">
                    <h2><?php esc_html_e('Ubicación', 'plairsoft-integration'); ?></h2>
                    <p class="plairsoft-game-detail__text">
                        <?php echo esc_html(implode(', ', array_filter([$field_address, $field_place]))); ?>
                    </p>
                    <?php if ($maps_url): ?>
                        <a class="plairsoft-game-detail__directions" href="<?php echo esc_url($maps_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Cómo llegar', 'plairsoft-integration'); ?> &rarr;</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar -->
        <aside class="plairsoft-game-detail__sidebar">
            <div class="plairsoft-game-detail__card">

                <!-- Price -->
                <div class="plairsoft-game-detail__price-block">
                    <span class="plairsoft-game-detail__price-final">
                        <?php echo esc_html($price > 0 ? plairsoft_money($final_price, $currency) : __('Gratis', 'plairsoft-integration')); ?>
                    </span>
                    <?php if ($price > 0): ?>
                        <span class="plairsoft-game-detail__price-note"><?php esc_html_e('por persona', 'plairsoft-integration'); ?></span>
                    <?php endif; ?>
                    <?php if ($offer_until): ?>
                        <span class="plairsoft-game-detail__price-offer-note"><?php
                            /* translators: 1: porcentaje de descuento, 2: fecha y hora límite (sáb 10 oct, 09:00) */
                            echo esc_html(sprintf(__('-%1$s %% pagando online antes del %2$s', 'plairsoft-integration'), plairsoft_number((float) $offer), plairsoft_short_date_time($offer_until)));
                        ?></span>
                    <?php endif; ?>
                </div>

                <hr class="plairsoft-game-detail__divider" />

                <!-- Date/time -->
                <?php if ($start): ?>
                    <div class="plairsoft-game-detail__row">
                        <span class="plairsoft-game-detail__label"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg> <?php esc_html_e('Fecha', 'plairsoft-integration'); ?></span>
                        <span class="plairsoft-game-detail__value"><?php echo esc_html($fecha_larga); ?></span>
                    </div>
                    <div class="plairsoft-game-detail__row">
                        <span class="plairsoft-game-detail__label"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg> <?php esc_html_e('Horario', 'plairsoft-integration'); ?></span>
                        <?php // El JS añade «hora peninsular (11:00 en tu hora)» si el visitante está en otra zona ?>
                        <span class="plairsoft-game-detail__value"
                            data-plairsoft-start="<?php echo esc_attr(gmdate('Y-m-d\TH:i:s\Z', $start->getTimestamp())); ?>"
                            data-plairsoft-tz="<?php echo esc_attr($game_tz->getName()); ?>"
                            data-plairsoft-tz-label="<?php echo esc_attr(plairsoft_timezone_label($game_tz)); ?>"
                            data-plairsoft-your-time="<?php /* translators: %s: hora de la partida en la zona del visitante */ echo esc_attr(__('(%s en tu hora)', 'plairsoft-integration')); ?>"
                            data-plairsoft-locale="<?php echo esc_attr(plairsoft_js_locale()); ?>">
                            <?php echo esc_html($start->format('H:i')); ?>
                            <?php if ($end): ?> – <?php echo esc_html($end->format('H:i')); ?><?php endif; ?>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Duration -->
                <?php if ($start && $end):
                    // Con los instantes, no con la hora de reloj: el día del cambio de hora no descuadra
                    $secs  = max(0, $end->getTimestamp() - $start->getTimestamp());
                    $hours = intdiv($secs, 3600);
                    $mins  = intdiv($secs % 3600, 60);
                ?>
                    <div class="plairsoft-game-detail__row">
                        <span class="plairsoft-game-detail__label"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22c5.523 0 10-4.477 10-10S17.523 2 12 2 2 6.477 2 12s4.477 10 10 10z"/><path d="M12 6v6l4 2"/></svg> <?php esc_html_e('Duración', 'plairsoft-integration'); ?></span>
                        <span class="plairsoft-game-detail__value">
                            <?php
                            if ($hours >= 24) {
                                // Una milsim de fin de semana: «1 d 5 h»
                                echo esc_html($hours % 24
                                    /* translators: duración de una partida de varios días. 1: días, 2: horas (1 d 5 h) */
                                    ? sprintf(__('%1$s d %2$s h', 'plairsoft-integration'), intdiv($hours, 24), $hours % 24)
                                    /* translators: duración de una partida en días justos (2 d) */
                                    : sprintf(__('%s d', 'plairsoft-integration'), intdiv($hours, 24)));
                            } else {
                                echo esc_html($mins > 0
                                    /* translators: duración de la partida. 1: horas, 2: minutos (4h 30min) */
                                    ? sprintf(__('%1$sh %2$smin', 'plairsoft-integration'), $hours, $mins)
                                    /* translators: duración de la partida en horas justas (4h) */
                                    : sprintf(__('%sh', 'plairsoft-integration'), $hours));
                            }
                            ?>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Capacity -->
                <?php if ($max > 0): ?>
                    <div class="plairsoft-game-detail__row">
                        <span class="plairsoft-game-detail__label"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg> <?php esc_html_e('Plazas', 'plairsoft-integration'); ?></span>
                        <span class="plairsoft-game-detail__value"><?php echo esc_html($hide_count ? (string) $max : "{$count} / {$max}"); ?></span>
                    </div>
                    <?php if (!$hide_count): ?>
                        <div class="plairsoft-game-detail__progress-bar">
                            <div class="plairsoft-game-detail__progress-fill <?php echo $is_full ? 'plairsoft-game-detail__progress-fill--full' : ''; ?>"
                                 style="width:<?php echo esc_attr($is_full ? 100 : $pct); ?>%"></div>
                        </div>
                    <?php endif; ?>
                    <?php if ($slots_left !== null && $is_open && ($is_full || !$signup_closed)): ?>
                        <p class="plairsoft-game-detail__slots <?php echo $is_full ? 'plairsoft-game-detail__slots--full' : ''; ?>">
                            <?php if ($is_full): ?>
                                <?php esc_html_e('Aforo completo', 'plairsoft-integration'); ?>
                            <?php elseif (!$hide_count): ?>
                                <?php /* translators: %s: plazas libres de la partida */ echo esc_html(sprintf(_n('Queda %s plaza libre', 'Quedan %s plazas libres', $slots_left, 'plairsoft-integration'), $slots_left)); ?>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                <?php endif; ?>

                <!-- Plazos: inscripción y bajas -->
                <?php if ($is_open && ($signup_deadline || $leave_deadline || $signup_closed)): ?>
                    <div class="plairsoft-game-detail__deadlines">
                        <?php if ($signup_closed): ?>
                            <?php /* translators: %s: fecha y hora (sáb 10 oct, 09:00) */ ?>
                            <span class="plairsoft-game-detail__deadline plairsoft-game-detail__deadline--closed"><?php echo esc_html($signup_deadline ? sprintf(__('Inscripción cerrada el %s', 'plairsoft-integration'), $signup_deadline) : __('Inscripción cerrada', 'plairsoft-integration')); ?></span>
                        <?php elseif ($signup_deadline): ?>
                            <?php /* translators: %s: fecha y hora (sáb 10 oct, 09:00) */ ?>
                            <span class="plairsoft-game-detail__deadline"><?php echo esc_html(sprintf(__('Inscripción hasta el %s', 'plairsoft-integration'), $signup_deadline)); ?></span>
                        <?php endif; ?>
                        <?php if ($leave_deadline): ?>
                            <?php /* translators: %s: fecha y hora (sáb 10 oct, 09:00) */ ?>
                            <span class="plairsoft-game-detail__deadline<?php echo $leave_closed ? ' plairsoft-game-detail__deadline--closed' : ''; ?>"><?php echo esc_html($leave_closed ? sprintf(__('Bajas cerradas el %s', 'plairsoft-integration'), $leave_deadline) : sprintf(__('Bajas hasta el %s', 'plairsoft-integration'), $leave_deadline)); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Password protected -->
                <?php if (!empty($game['hasPassword'])): ?>
                    <div class="plairsoft-game-detail__badge-row">
                        <span class="plairsoft-game-detail__badge plairsoft-game-detail__badge--password">
                            🔒 <?php esc_html_e('Partida con contraseña', 'plairsoft-integration'); ?>
                        </span>
                    </div>
                <?php endif; ?>

                <!-- Field info -->
                <?php if ($field_name): ?>
                    <hr class="plairsoft-game-detail__divider" />
                    <div class="plairsoft-game-detail__field-info">
                        <span class="plairsoft-game-detail__label"><?php esc_html_e('Campo', 'plairsoft-integration'); ?></span>
                        <span class="plairsoft-game-detail__field-name"><?php echo esc_html($field_name); ?></span>
                        <?php if ($field_place): ?>
                            <span class="plairsoft-game-detail__field-location"><?php echo esc_html($field_place); ?></span>
                        <?php endif; ?>
                        <?php if ($field_types): ?>
                            <span class="plairsoft-game-detail__field-location"><?php echo esc_html(implode(' · ', $field_types)); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Menores -->
                <?php if ($minors): ?>
                    <div class="plairsoft-game-detail__minors">
                        <span class="plairsoft-game-detail__label"><?php esc_html_e('Menores', 'plairsoft-integration'); ?></span>
                        <?php foreach ($minors as $line): ?>
                            <span class="plairsoft-game-detail__minors-line"><?php echo esc_html($line); ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Payment methods -->
                <?php if (!empty($game['paymentTypes'])):
                    $active_methods = array_filter($game['paymentTypes'], fn($pt) => !empty($pt['isEnabled']));
                ?>
                    <?php if (!empty($active_methods)): ?>
                        <hr class="plairsoft-game-detail__divider" />
                        <div class="plairsoft-game-detail__row">
                            <span class="plairsoft-game-detail__label"><?php esc_html_e('Métodos de pago', 'plairsoft-integration'); ?></span>
                        </div>
                        <div class="plairsoft-game-detail__payment-methods">
                            <?php foreach ($active_methods as $pm): ?>
                                <span class="plairsoft-game-detail__payment-badge">
                                    <?php echo esc_html(plairsoft_payment_label((int) ($pm['type'] ?? -1))); ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>

                <!-- Registration CTA (at bottom of sidebar) -->
                <?php if ($show_cta): ?>
                    <hr class="plairsoft-game-detail__divider" />
                    <div id="plairsoft-auth-section">
                        <?php if ($user_is_inscribed): ?>
                            <!-- State 3: Already joined -->
                            <div id="plairsoft-state-joined">
                                <?php $user_bar(); ?>
                                <div class="plairsoft-game-detail__registered-badge" style="margin-top:12px">
                                    ✓ <?php esc_html_e('Ya estás inscrito en esta partida', 'plairsoft-integration'); ?>
                                </div>
                                <?php if ($leave_closed): ?>
                                    <p class="plairsoft-game-detail__cta-note"><?php echo esc_html($leave_deadline
                                        /* translators: %s: fecha y hora (sáb 10 oct, 09:00) */
                                        ? sprintf(__('Las bajas se cerraron el %s: sigues apuntado.', 'plairsoft-integration'), $leave_deadline)
                                        : __('Las bajas de esta partida ya están cerradas.', 'plairsoft-integration')); ?></p>
                                <?php else: ?>
                                    <button type="button" class="plairsoft-game-detail__leave-btn" style="margin-top:8px"
                                            data-plairsoft-leave-note="<?php echo esc_attr(implode("\n", $leave_note)); ?>"
                                            onclick="plairsoftLeaveGame(<?php echo (int) $game_id_int; ?>)">
                                        <?php esc_html_e('Abandonar partida', 'plairsoft-integration'); ?>
                                    </button>
                                <?php endif; ?>
                            </div>

                        <?php elseif ($has_held): ?>
                            <!-- Lista de espera: se le ha guardado la plaza -->
                            <div class="plairsoft-waitlist plairsoft-waitlist--held" id="plairsoft-spot"
                                 data-spot-id="<?php echo (int) ($my_spot['id'] ?? 0); ?>"
                                 data-payment-type="<?php echo (int) ($my_spot['formaDePago']['id'] ?? 0); ?>"
                                 data-product-ids="<?php echo esc_attr((string) wp_json_encode(array_values(array_map('intval', (array) ($my_spot['productIds'] ?? []))))); ?>"
                                 data-game-team="<?php echo (int) ($my_spot['gameTeam'] ?? 0); ?>"
                                 data-game-role="<?php echo (int) ($my_spot['gameRole'] ?? 0); ?>"
                                 data-total="<?php echo esc_attr((string) $spot_total); ?>"
                                 data-extra-prices="<?php echo esc_attr((string) wp_json_encode((object) $spot_extra_prices)); ?>"
                                 data-currency="<?php echo esc_attr($currency); ?>">
                                <?php $user_bar(); ?>
                                <span class="plairsoft-waitlist__eyebrow"><?php esc_html_e('Desde la lista de espera', 'plairsoft-integration'); ?></span>
                                <h3 class="plairsoft-waitlist__title"><?php esc_html_e('¡Tienes plaza!', 'plairsoft-integration'); ?></h3>
                                <p class="plairsoft-waitlist__text"><?php echo esc_html($spot_to_pay
                                    /* translators: %s: plazo («hasta las 18:30», «hasta mañana a las 10:00») */
                                    ? sprintf(__('Te la guardamos %s. Paga para quedártela.', 'plairsoft-integration'), $spot_until_text)
                                    /* translators: %s: plazo («hasta las 18:30», «hasta mañana a las 10:00») */
                                    : sprintf(__('Te la guardamos %s. Confírmala para entrar.', 'plairsoft-integration'), $spot_until_text)); ?></p>
                                <p class="plairsoft-waitlist__countdown">
                                    <span><?php echo esc_html($spot_to_pay ? __('Tiempo para pagar', 'plairsoft-integration') : __('Tiempo para confirmar', 'plairsoft-integration')); ?></span>
                                    <strong data-plairsoft-countdown="<?php echo esc_attr(gmdate('Y-m-d\TH:i:s\Z', $spot_until->getTimestamp())); ?>"
                                            data-plairsoft-expired="<?php esc_attr_e('Se acabó el plazo: la plaza ha pasado al siguiente.', 'plairsoft-integration'); ?>"></strong>
                                </p>
                                <ul class="plairsoft-waitlist__breakdown">
                                    <li><span><?php esc_html_e('Entrada', 'plairsoft-integration'); ?></span><span><?php echo esc_html(plairsoft_money($spot_price ? (float) $spot_price['basePrice'] : $price, $currency)); ?></span></li>
                                    <?php foreach ((array) ($spot_price['discounts'] ?? []) as $d):
                                        if (!is_array($d) || (float) ($d['discount'] ?? 0) <= 0) continue;
                                        $d_label = ($d['reason'] ?? '') === 'partner' ? __('Socio del campo', 'plairsoft-integration') : __('Pago anticipado', 'plairsoft-integration');
                                    ?>
                                        <li class="plairsoft-waitlist__discount"><span><?php echo esc_html($d_label); ?></span><span>-<?php echo esc_html(plairsoft_money((float) $d['discount'], $currency)); ?></span></li>
                                    <?php endforeach; ?>
                                    <?php foreach ($spot_extras as $extra): ?>
                                        <li><span><?php echo esc_html($extra['name']); ?></span><span>+<?php echo esc_html(plairsoft_money($extra['price'], $currency)); ?></span></li>
                                    <?php endforeach; ?>
                                    <li class="plairsoft-waitlist__total"><span><?php echo esc_html($spot_to_pay ? __('Total', 'plairsoft-integration') : __('Total en el campo', 'plairsoft-integration')); ?></span><span><?php echo esc_html($spot_total > 0 ? plairsoft_money($spot_total, $currency) : __('Gratis', 'plairsoft-integration')); ?></span></li>
                                </ul>
                                <p class="plairsoft-game-detail__cta-note"><?php echo esc_html($spot_to_pay
                                    /* translators: %s: plazo («hasta las 18:30») */
                                    ? sprintf(__('Si no pagas %s, la plaza pasa al siguiente de la lista. Hasta que pagues, no te cobramos nada.', 'plairsoft-integration'), $spot_until_text)
                                    /* translators: %s: plazo («hasta las 18:30») */
                                    : sprintf(__('Si no la confirmas %s, la plaza pasa al siguiente de la lista.', 'plairsoft-integration'), $spot_until_text)); ?></p>
                                <?php if (!$spot_to_pay): ?>
                                    <p class="plairsoft-game-detail__cta-note"><?php echo esc_html($leave_closed
                                        ? __('Te preguntamos antes de meterte porque ya no podrías darte de baja de la partida.', 'plairsoft-integration')
                                        : __('Te preguntamos antes de meterte porque algo de lo que pediste ya no está disponible. Al confirmar te diremos qué.', 'plairsoft-integration')); ?></p>
                                <?php endif; ?>
                                <button type="button" class="plairsoft-game-detail__register-btn" id="plairsoft-spot-btn" style="margin-top:12px"
                                        onclick="<?php echo $spot_to_pay ? 'plairsoftPaySpot' : 'plairsoftConfirmSpot'; ?>(<?php echo (int) $game_id_int; ?>)">
                                    <?php echo esc_html($spot_to_pay ? __('Pagar mi plaza', 'plairsoft-integration') : __('Confirmar mi plaza', 'plairsoft-integration')); ?>
                                </button>
                                <button type="button" class="plairsoft-game-detail__leave-btn" style="margin-top:8px"
                                        data-plairsoft-confirm="<?php esc_attr_e('¿Renunciar a la plaza? Pasará al siguiente de la lista.', 'plairsoft-integration'); ?>"
                                        onclick="plairsoftLeaveWaitlist(<?php echo (int) $game_id_int; ?>, this)">
                                    <?php esc_html_e('Renunciar a la plaza', 'plairsoft-integration'); ?>
                                </button>
                                <div id="plairsoft-join-feedback" class="plairsoft-game-detail__feedback" style="display:none"></div>
                            </div>

                        <?php elseif ($in_queue):
                            $pos = (int) ($my_spot['posicion'] ?? 0);
                            $pays_online = (int) ($my_spot['formaDePago']['type'] ?? -1) === 1;
                        ?>
                            <!-- Lista de espera: esperando su turno -->
                            <div class="plairsoft-waitlist" id="plairsoft-spot">
                                <?php $user_bar(); ?>
                                <span class="plairsoft-waitlist__eyebrow"><?php echo esc_html($pos === 1 ? __('Vas en cabeza', 'plairsoft-integration') : __('Estás en la lista de espera', 'plairsoft-integration')); ?></span>
                                <h3 class="plairsoft-waitlist__title"><?php echo esc_html(plairsoft_ordinal($pos)); ?>
                                    <?php if ($waiting_people > 0): ?>
                                        <?php /* translators: %s: personas en la lista de espera */ ?>
                                        <small><?php echo esc_html(sprintf(__('de %s esperando', 'plairsoft-integration'), $waiting_people)); ?></small>
                                    <?php endif; ?>
                                </h3>
                                <p class="plairsoft-waitlist__text"><?php
                                    if ($pos <= 1) echo esc_html__('La próxima plaza que se libere es tuya.', 'plairsoft-integration');
                                    elseif ($pos === 2) echo esc_html__('Una persona va delante de ti.', 'plairsoft-integration');
                                    /* translators: %s: personas por delante en la lista de espera */
                                    else echo esc_html(sprintf(_n('%s persona va delante de ti.', '%s personas van delante de ti.', $pos - 1, 'plairsoft-integration'), $pos - 1));
                                ?></p>
                                <p class="plairsoft-waitlist__text"><?php echo esc_html($pays_online
                                    /* translators: 1: plazo para pagar (2 h), 2: plazo cerca del inicio (30 min) */
                                    ? sprintf(__('Cuando te toque tendrás %1$s para pagar online (%2$s si falta poco). Hasta entonces, no pagas nada.', 'plairsoft-integration'), $fmt_minutes($plazo_min), $fmt_minutes($plazo_cerca))
                                    : __('Cuando te toque entras directo y te avisamos. Pagas el día de la partida.', 'plairsoft-integration')); ?></p>
                                <p class="plairsoft-game-detail__cta-note"><?php esc_html_e('Te avisamos en la app de Plairsoft y lo verás aquí, en esta partida. Si no queda plaza antes de que empiece, la lista se cierra y no pagas nada.', 'plairsoft-integration'); ?></p>
                                <ul class="plairsoft-waitlist__breakdown">
                                    <li><span><?php esc_html_e('Forma de pago', 'plairsoft-integration'); ?></span><span><?php echo esc_html(plairsoft_payment_label((int) ($my_spot['formaDePago']['type'] ?? -1))); ?></span></li>
                                    <?php foreach ($spot_extras as $extra): ?>
                                        <li><span><?php echo esc_html($extra['name']); ?></span><span>+<?php echo esc_html(plairsoft_money($extra['price'], $currency)); ?></span></li>
                                    <?php endforeach; ?>
                                    <?php if ($spot_team): ?><li><span><?php esc_html_e('Equipo', 'plairsoft-integration'); ?></span><span><?php echo esc_html($spot_team); ?></span></li><?php endif; ?>
                                    <?php if ($spot_role): ?><li><span><?php esc_html_e('Rol', 'plairsoft-integration'); ?></span><span><?php echo esc_html($spot_role); ?></span></li><?php endif; ?>
                                </ul>
                                <button type="button" class="plairsoft-game-detail__leave-btn" style="margin-top:8px"
                                        data-plairsoft-confirm="<?php esc_attr_e('¿Salir de la lista de espera? Perderás tu puesto. Si vuelves a apuntarte, irás al final de la cola.', 'plairsoft-integration'); ?>"
                                        onclick="plairsoftLeaveWaitlist(<?php echo (int) $game_id_int; ?>, this)">
                                    <?php esc_html_e('Salir de la lista', 'plairsoft-integration'); ?>
                                </button>
                            </div>

                        <?php elseif ($spot_expired): ?>
                            <!-- Lista de espera: se le acabó el plazo de la plaza guardada -->
                            <div class="plairsoft-waitlist" id="plairsoft-spot">
                                <?php $user_bar(); ?>
                                <p class="plairsoft-waitlist__text"><?php esc_html_e('Se acabó el plazo para tu plaza y ha pasado al siguiente de la lista.', 'plairsoft-integration'); ?></p>
                            </div>

                        <?php elseif ($can_wait): ?>
                            <!-- Partida llena: apuntarse a la lista de espera -->
                            <div class="plairsoft-waitlist" id="plairsoft-state-join">
                                <?php if ($is_logged_in) $user_bar(); ?>
                                <h3 class="plairsoft-waitlist__title"><?php esc_html_e('Lista de espera', 'plairsoft-integration'); ?></h3>
                                <p class="plairsoft-waitlist__text"><?php esc_html_e('Si alguien se borra, la plaza pasa al primero de la lista. Apuntarse es gratis.', 'plairsoft-integration'); ?></p>
                                <?php if ($waiting_people > 0): ?>
                                    <?php /* translators: %s: personas en la lista de espera */ ?>
                                    <p class="plairsoft-waitlist__count"><?php echo esc_html(sprintf(_n('%s persona esperando', '%s personas esperando', $waiting_people, 'plairsoft-integration'), $waiting_people)); ?></p>
                                <?php endif; ?>
                                <details class="plairsoft-waitlist__how">
                                    <summary><?php esc_html_e('Cómo funciona', 'plairsoft-integration'); ?></summary>
                                    <ol>
                                        <li><strong><?php esc_html_e('Te apuntas gratis.', 'plairsoft-integration'); ?></strong> <?php esc_html_e('Eliges extras y forma de pago. Ahora no pagas nada.', 'plairsoft-integration'); ?></li>
                                        <li><strong><?php esc_html_e('Esperas tu turno.', 'plairsoft-integration'); ?></strong> <?php esc_html_e('Ves tu puesto aquí. Puedes salir cuando quieras.', 'plairsoft-integration'); ?></li>
                                        <li><strong><?php esc_html_e('Se libera una plaza.', 'plairsoft-integration'); ?></strong> <?php esc_html_e('Pasa al primero de la lista. Si pagas en el campo, entras directo; si pagas online, te la guardamos para que la pagues:', 'plairsoft-integration'); ?>
                                            <?php /* translators: 1: plazo para pagar (2 h), 2: plazo cerca del inicio (30 min) */ ?>
                                            <?php echo esc_html(sprintf(__('tienes %1$s (%2$s si falta poco).', 'plairsoft-integration'), $fmt_minutes($plazo_min), $fmt_minutes($plazo_cerca))); ?></li>
                                    </ol>
                                    <?php /* translators: %s: hora a la que empieza a contar el plazo por la mañana (8:00) */ ?>
                                    <p><?php echo esc_html(sprintf(__('Si te toca de noche, tu plazo empieza a contar a las %s (si la partida no es antes).', 'plairsoft-integration'), ((int) ($plazo['nocheHasta'] ?? 8)) . ':00')); ?></p>
                                    <p><?php esc_html_e('El campo puede dar una plaza fuera de turno, por ejemplo si sube el aforo.', 'plairsoft-integration'); ?></p>
                                </details>
                                <?php if ($is_logged_in): ?>
                                    <button type="button" class="plairsoft-game-detail__register-btn" id="plairsoft-join-btn" style="margin-top:12px"
                                            onclick="plairsoftStartWaitlist(<?php echo (int) $game_id_int; ?>)">
                                        <?php esc_html_e('Apuntarme a la lista', 'plairsoft-integration'); ?>
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="plairsoft-game-detail__cta-join" style="margin-top:12px" onclick="plairsoftOpenLogin()">
                                        <?php esc_html_e('Iniciar sesión para apuntarme a la lista', 'plairsoft-integration'); ?>
                                    </button>
                                <?php endif; ?>
                                <div id="plairsoft-join-feedback" class="plairsoft-game-detail__feedback" style="display:none"></div>
                            </div>

                        <?php elseif (!$is_logged_in): ?>
                            <!-- State 1: Not logged in -->
                            <div id="plairsoft-state-login">
                                <button type="button" class="plairsoft-game-detail__cta-join" onclick="plairsoftOpenLogin()">
                                    <?php esc_html_e('Iniciar sesión para inscribirme', 'plairsoft-integration'); ?>
                                </button>
                                <p class="plairsoft-game-detail__cta-note">
                                    <?php /* translators: va seguido del logotipo de Plairsoft */ esc_html_e('Inicia sesión con tu cuenta de', 'plairsoft-integration'); ?>
                                    <svg width="80" height="12" viewBox="0 0 334 52" fill="none" xmlns="http://www.w3.org/2000/svg" style="vertical-align:middle;margin-left:2px"><path d="M82.76 16.52C83 16.76 83.12 17.0533 83.12 17.4V24.04C83.12 24.4133 83 24.6933 82.76 24.88L77.72 29.76C77.2667 30.16 76.7467 30.36 76.16 30.36H60.64V39.2C60.64 39.7333 60.3733 40 59.84 40H51.56C51.0533 40 50.8 39.7333 50.8 39.2V13.52C50.8 12.7467 51.16 12.36 51.88 12.36H77.76C78.2133 12.36 78.6 12.52 78.92 12.84L82.76 16.52ZM71.76 18.04C71.6 17.88 71.4 17.8 71.16 17.8H61.28C60.8533 17.8 60.64 18.0133 60.64 18.44V25.12H70.6C70.92 25.12 71.2267 24.9867 71.52 24.72L73 23.32C73.1867 23.1333 73.28 22.8933 73.28 22.6V19.84C73.28 19.6 73.1867 19.3867 73 19.2L71.76 18.04ZM95.7991 31.96C95.7991 32.1733 95.8791 32.36 96.0391 32.52L97.7191 34.04C97.8257 34.12 97.9324 34.1867 98.0391 34.24C98.1457 34.2933 98.2791 34.32 98.4391 34.32H110.519C111.026 34.32 111.279 34.5867 111.279 35.12V39.2C111.279 39.7333 111.026 40 110.519 40H92.5991C92.1457 40 91.7724 39.8533 91.4791 39.56L86.1591 34.56C85.9191 34.3733 85.7991 34.0933 85.7991 33.72V13.16C85.7991 12.6267 86.0657 12.36 86.5991 12.36H94.9991C95.5324 12.36 95.7991 12.6267 95.7991 13.16V31.96ZM146.773 37.52C146.906 37.92 146.973 38.28 146.973 38.6V39.24C146.973 39.7467 146.719 40 146.213 40H138.213C137.759 40 137.479 39.7867 137.373 39.36L135.893 34.72H122.453L120.933 39.32C120.879 39.5067 120.759 39.6667 120.573 39.8C120.413 39.9333 120.213 40 119.973 40H113.653C113.119 40 112.853 39.7467 112.853 39.24V38.36C112.853 38.1467 112.866 37.9467 112.893 37.76C112.946 37.5733 113.013 37.3733 113.093 37.16L121.293 13.16C121.373 12.92 121.519 12.7333 121.733 12.6C121.973 12.44 122.199 12.36 122.413 12.36H137.453C137.986 12.36 138.359 12.6267 138.573 13.16L146.773 37.52ZM128.213 18.76C127.999 18.76 127.853 18.88 127.773 19.12L123.813 30.52H134.493L130.573 19.12C130.493 18.88 130.333 18.76 130.093 18.76H128.213ZM160.261 39.2C160.261 39.7333 159.994 40 159.461 40H151.021C150.514 40 150.261 39.7333 150.261 39.2V13.16C150.261 12.6267 150.514 12.36 151.021 12.36H159.461C159.994 12.36 160.261 12.6267 160.261 13.16V39.2ZM196.198 16.52C196.412 16.7333 196.518 17.0267 196.518 17.4V24.28C196.518 24.8133 196.358 25.24 196.038 25.56L193.078 28.36L197.118 37.28C197.198 37.4667 197.252 37.64 197.278 37.8C197.332 37.9333 197.358 38.1067 197.358 38.32V39.16C197.358 39.4533 197.305 39.6667 197.198 39.8C197.092 39.9333 196.878 40 196.558 40H188.558C188.185 40 187.918 39.8133 187.758 39.44L184.358 30.64H174.038V39.2C174.038 39.7333 173.772 40 173.238 40H164.958C164.452 40 164.198 39.7333 164.198 39.2V13.52C164.198 12.7467 164.558 12.36 165.278 12.36H191.118C191.598 12.36 191.998 12.52 192.318 12.84L196.198 16.52ZM185.198 18.04C185.038 17.88 184.838 17.8 184.598 17.8H174.638C174.238 17.8 174.038 18.0133 174.038 18.44V25.4H184.758L186.398 23.84C186.585 23.6533 186.678 23.4533 186.678 23.24V19.72C186.678 19.5333 186.598 19.36 186.438 19.2L185.198 18.04ZM230.496 16.88C230.496 17.36 230.229 17.6 229.696 17.6H211.776C211.509 17.6 211.283 17.6933 211.096 17.88L210.096 18.88C209.909 19.04 209.816 19.24 209.816 19.48V21.24C209.816 21.4 209.883 21.5467 210.016 21.68L211.136 22.8C211.269 22.9333 211.416 23 211.576 23H226.176C226.469 23 226.736 23.04 226.976 23.12C227.243 23.2 227.469 23.3467 227.656 23.56L230.496 26.48C230.816 26.8 230.976 27.1733 230.976 27.6V34.76C230.976 35.16 230.843 35.4933 230.576 35.76L226.696 39.44C226.323 39.8133 225.843 40 225.256 40H200.336C199.829 40 199.576 39.7333 199.576 39.2V35.36C199.576 34.8267 199.829 34.56 200.336 34.56H219.376C219.669 34.56 219.923 34.48 220.136 34.32L221.056 33.4C221.216 33.24 221.296 33.0533 221.296 32.84V30.52C221.296 30.36 221.229 30.24 221.096 30.16L220.056 29.16C219.869 28.9733 219.656 28.88 219.416 28.88H204.256C203.963 28.88 203.709 28.7733 203.496 28.56L200.456 25.32C200.163 25.0267 200.016 24.6533 200.016 24.2V17.48C200.016 17.24 200.069 17.0533 200.176 16.92C200.283 16.76 200.403 16.6133 200.536 16.48L204.376 12.84C204.696 12.52 205.096 12.36 205.576 12.36H229.696C230.229 12.36 230.496 12.6267 230.496 13.16V16.88ZM265.957 16.44C266.25 16.7333 266.397 17.0933 266.397 17.52V34.84C266.397 35.32 266.25 35.68 265.957 35.92L262.077 39.64C261.837 39.88 261.517 40 261.117 40H239.277C238.903 40 238.597 39.88 238.357 39.64L234.437 35.92C234.17 35.68 234.037 35.32 234.037 34.84V17.52C234.037 17.0667 234.17 16.7067 234.437 16.44L238.357 12.72C238.597 12.48 238.903 12.36 239.277 12.36H261.117C261.517 12.36 261.837 12.48 262.077 12.72L265.957 16.44ZM255.037 18.08C254.823 17.8933 254.61 17.8 254.397 17.8H246.037C245.77 17.8 245.543 17.8933 245.357 18.08L244.117 19.28C243.957 19.44 243.877 19.6533 243.877 19.92V32.48C243.877 32.7467 243.957 32.96 244.117 33.12L245.357 34.32C245.57 34.5067 245.797 34.6 246.037 34.6H254.397C254.637 34.6 254.85 34.5067 255.037 34.32L256.277 33.12C256.437 32.96 256.517 32.7467 256.517 32.48V19.92C256.517 19.6533 256.437 19.44 256.277 19.28L255.037 18.08ZM295.824 17.04C295.824 17.5467 295.571 17.8 295.064 17.8H281.784C281.678 17.8 281.518 17.8667 281.304 18L279.984 19.24C279.824 19.3733 279.744 19.5333 279.744 19.72V24.88H294.784C295.291 24.88 295.544 25.1467 295.544 25.68V29.44C295.544 29.9733 295.291 30.24 294.784 30.24H279.744V39.2C279.744 39.7333 279.478 40 278.944 40H270.544C270.038 40 269.784 39.7333 269.784 39.2V17.4C269.784 17.0267 269.891 16.7333 270.104 16.52L273.984 12.8C274.278 12.5067 274.638 12.36 275.064 12.36H295.064C295.571 12.36 295.824 12.6267 295.824 13.16V17.04ZM326.933 17.24C326.933 17.7733 326.68 18.04 326.173 18.04H317.133V39.2C317.133 39.7333 316.867 40 316.333 40H307.853C307.373 40 307.133 39.7333 307.133 39.2V18.04H298.013C297.507 18.04 297.253 17.7733 297.253 17.24V13.16C297.253 12.6267 297.507 12.36 298.013 12.36H326.173C326.68 12.36 326.933 12.6267 326.933 13.16V17.24Z" fill="#252525"/><path d="M20.9814 18.6251V16.883C20.9814 16.5076 20.7803 16.1617 20.4535 15.9761L10.4446 10.307C9.97958 10.0455 9.40141 10.3829 9.40141 10.9228V41.4494C9.40141 41.8164 9.79523 42.0442 10.1095 41.8628L20.9814 35.544L31.1872 29.6091C31.5475 29.3982 32 29.664 32 30.0816V39.3572C32 39.7959 31.7654 40.2008 31.3883 40.416L11.7518 51.8133C11.3244 52.0622 10.7965 52.0622 10.365 51.8133L5.55538 49.0167L0.6033 46.14C0.230428 45.9248 0 45.5241 0 45.0939V7.18978C0 6.73 0.242994 6.30821 0.636814 6.07621L10.8007 0.170834C11.1946-0.0569447 11.6805-0.0569447 12.0744 0.170834L31.3967 11.391C31.7696 11.6062 32 12.0027 32 12.4371V21.7128C32 22.1346 31.7738 22.5227 31.4051 22.7209L20.6211 28.6938C20.3069 28.8667 19.9256 28.8625 19.6156 28.6896L14.6384 25.9056L13.2181 25.1126C12.686 24.8173 12.6819 24.0496 13.2055 23.7459L20.4661 19.5236C20.7845 19.338 20.9814 18.9963 20.9814 18.6251Z" fill="#9A8866"/></svg>
                                </p>
                            </div>

                        <?php else: ?>
                            <!-- State 2: Logged in, can join -->
                            <div id="plairsoft-state-join">
                                <?php $user_bar(); ?>
                                <button type="button" class="plairsoft-game-detail__register-btn" id="plairsoft-join-btn" style="margin-top:12px"
                                        onclick="plairsoftStartBooking(<?php echo (int) $game_id_int; ?>)">
                                    <?php esc_html_e('Inscribirme en esta partida', 'plairsoft-integration'); ?>
                                </button>
                                <div id="plairsoft-join-feedback" class="plairsoft-game-detail__feedback" style="display:none"></div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php elseif ($is_open && $signup_closed): ?>
                    <hr class="plairsoft-game-detail__divider" />
                    <div class="plairsoft-game-detail__register-btn plairsoft-game-detail__register-btn--disabled">
                        <?php esc_html_e('Inscripciones cerradas', 'plairsoft-integration'); ?>
                    </div>
                <?php elseif ($is_full && $is_open): ?>
                    <hr class="plairsoft-game-detail__divider" />
                    <?php if ($waitlist && $waitlist['closed']): ?>
                        <p class="plairsoft-game-detail__cta-note"><?php esc_html_e('El campo ha cerrado la lista de espera de esta partida: no admite a más gente.', 'plairsoft-integration'); ?></p>
                    <?php endif; ?>
                    <div class="plairsoft-game-detail__register-btn plairsoft-game-detail__register-btn--disabled">
                        <?php esc_html_e('Aforo completo', 'plairsoft-integration'); ?>
                    </div>
                <?php elseif ($status_class === 'in-progress'): ?>
                    <hr class="plairsoft-game-detail__divider" />
                    <div class="plairsoft-game-detail__register-btn plairsoft-game-detail__register-btn--disabled">
                        <?php esc_html_e('La partida ya ha empezado', 'plairsoft-integration'); ?>
                    </div>
                <?php endif; ?>

            </div>
        </aside>
    </div>
</div>
