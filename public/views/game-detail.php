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
$s = plairsoft_style_settings();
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
$minors_label = __('Menores', 'plairsoft-integration');
$minors_src = array_key_exists('allowMinors', $gf) ? $gf : $ff;

// Edad mínima para jugar (backend nov-2026): `edadMinimaEfectiva` es la que vale para esta partida,
// ya resuelta (la suya o la del campo; null = sin edad mínima). Con 18, «Solo mayores de edad»; por
// debajo, «Desde 16 años» y los requisitos de los menores; y sin edad en una partida de un campo que
// sí la tiene (una excepción del campo), «Todas las edades». Si la API no manda la clave (la de
// antes), o no hay edad ni en la partida ni en el campo, se dice lo de siempre con `allowMinors`.
$age_line = null;
$min_age  = 0;
if (array_key_exists('edadMinimaEfectiva', $game)) {
    $min_age   = is_numeric($game['edadMinimaEfectiva']) ? max(0, (int) $game['edadMinimaEfectiva']) : 0;
    $field_age = $gf['edadMinima'] ?? ($ff['edadMinima'] ?? null);
    if ($min_age >= 18) {
        $age_line = __('Solo mayores de edad', 'plairsoft-integration');
    } elseif ($min_age > 0) {
        /* translators: %d: edad mínima para jugar la partida (16) */
        $age_line = sprintf(__('Desde %d años', 'plairsoft-integration'), $min_age);
    } elseif (is_numeric($field_age) && (int) $field_age > 0) {
        $age_line = __('Todas las edades', 'plairsoft-integration');
    }
}

if ($age_line !== null) {
    $minors_label = __('Edad', 'plairsoft-integration');
    $minors[] = $age_line;
    if ($min_age < 18) {
        if (!empty($minors_src['minorRequiresAdult'])) $minors[] = __('Los menores tienen que ir acompañados de un adulto.', 'plairsoft-integration');
        if (!empty($minors_src['minorRequiresWrittenAuth'])) $minors[] = __('Los menores necesitan autorización escrita de su tutor.', 'plairsoft-integration');
        if (!empty($minors_src['manageMinorAuthorizations'])) $minors[] = __('El campo gestiona las autorizaciones de los menores.', 'plairsoft-integration');
    }
} elseif (array_key_exists('allowMinors', $minors_src) && $minors_src['allowMinors'] !== null) {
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

// Cover image: el cartel de la partida (entero, plairsoft_game_cover) > field frontPage > first field image
[$cover_url, $cover_is_poster] = plairsoft_game_cover($game);
if ($cover_url === '' && !empty($ff['frontPage']['contentUrl'])) {
    $cover_url = $ff['frontPage']['contentUrl'];
} elseif ($cover_url === '' && !empty($ff['images'][0]['image']['contentUrl'])) {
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
// La misma, con la nota del JS para quien está en otra zona: la hora es la del campo, y desde España una plaza de
// Portugal decía «hasta las 13:51» con el reloj marcando las 13:32 y «Quedan 1 h 19 min» debajo
$spot_until_html = '';
if ($has_held) {
    $spot_until_html = '<span data-plairsoft-start="' . esc_attr(gmdate('Y-m-d\TH:i:s\Z', $spot_until->getTimestamp())) . '"'
        . ' data-plairsoft-tz="' . esc_attr($game_tz->getName()) . '"'
        . ' data-plairsoft-tz-label="' . esc_attr(plairsoft_timezone_label($game_tz)) . '"'
        /* translators: %s: hora del plazo en la zona del visitante */
        . ' data-plairsoft-your-time="' . esc_attr(__('(%s en tu hora)', 'plairsoft-integration')) . '"'
        . ' data-plairsoft-locale="' . esc_attr(plairsoft_js_locale()) . '">' . esc_html($spot_until_text) . '</span>';
}
// Lo único que puede llevar HTML en las dos frases del plazo: ese <span> con sus datos para el JS
$spot_until_kses = ['span' => array_fill_keys(['data-plairsoft-start', 'data-plairsoft-tz', 'data-plairsoft-tz-label', 'data-plairsoft-your-time', 'data-plairsoft-locale'], true)];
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
            // Desde dic-2026 un extra puede ir varias veces (`productIds: [12, 12]` son dos unidades):
            // una línea por extra, con «2 ×» y el precio de todas
            if (isset($spot_extras[(int) $pid])) {
                $spot_extras[(int) $pid]['units']++;
                $spot_extras[(int) $pid]['price'] += (float) ($fp['price'] ?? 0);
            } else {
                $spot_extras[(int) $pid] = ['name' => (string) ($fp['name'] ?? ''), 'price' => (float) ($fp['price'] ?? 0), 'units' => 1];
            }
            $spot_extra_prices[(int) $pid] = (float) ($fp['price'] ?? 0);
            $extras_total += (float) ($fp['price'] ?? 0);
            break;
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
            <div class="plairsoft-game-detail__person-avatar">
                <?php if ($u_avatar): ?>
                    <img src="<?php echo esc_url($u_avatar); ?>" alt="" />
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
        <span class="plairsoft-game-detail__mobile-bar-btn plairsoft-game-detail__mobile-bar-btn--inscribed"><?php plairsoft_the_icon('check', 18); ?><?php esc_html_e('Inscrito', 'plairsoft-integration'); ?></span>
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
        <?php plairsoft_the_icon('arrow-left', 18); ?><?php esc_html_e('Volver al calendario', 'plairsoft-integration'); ?>
    </a>

    <!-- Hero -->
    <div class="plairsoft-game-detail__hero<?php echo $cover_is_poster ? ' plairsoft-game-detail__hero--cartel' : ''; ?>">
        <?php if ($cover_url): ?>
            <?php if ($cover_is_poster): ?><img src="<?php echo esc_url($cover_url); ?>" alt="" aria-hidden="true" class="plairsoft-cartel-fondo" /><?php endif; ?>
            <img src="<?php echo esc_url($cover_url); ?>" alt="<?php echo esc_attr($game['name'] ?? ''); ?>" class="plairsoft-game-detail__hero-img<?php echo $cover_is_poster ? ' plairsoft-cartel' : ''; ?>" />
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
                    <?php echo wp_kses(plairsoft_rating_html($field_score, $field_reviews, 'plairsoft-rating plairsoft-game-detail__hero-rating'), plairsoft_rating_allowed_html()); ?>
                </div>
                <?php if ($max > 0): ?>
                    <span class="plairsoft-game-detail__hero-badge"><?php plairsoft_the_icon('users', 16); ?><?php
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
                                        <span class="plairsoft-game-detail__person-role plairsoft-game-detail__person-role--team" <?php if (sanitize_hex_color($p['team']['color'] ?? '')): ?>style="--ps-equipo: <?php echo esc_attr(sanitize_hex_color($p['team']['color'])); ?>"<?php endif; ?>>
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
                            <div class="plairsoft-game-detail__team-card" <?php if (sanitize_hex_color($team['color'] ?? '')): ?>style="--ps-equipo: <?php echo esc_attr(sanitize_hex_color($team['color'])); ?>"<?php endif; ?>>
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
                            <li><a href="<?php echo esc_url($file['url']); ?>" target="_blank" rel="noopener nofollow"><?php plairsoft_the_icon('file-text', 18); ?><?php echo esc_html($file['name']); ?></a></li>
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
                        <a class="plairsoft-game-detail__directions" href="<?php echo esc_url($maps_url); ?>" target="_blank" rel="noopener"><?php plairsoft_the_icon('navigation', 16); ?><?php esc_html_e('Cómo llegar', 'plairsoft-integration'); ?></a>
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
                        <span class="plairsoft-game-detail__price-offer-note"><?php plairsoft_the_icon('tag', 16); ?><?php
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
                            <div class="plairsoft-game-detail__progress-fill plairsoft-game-detail__progress-fill--<?php echo esc_attr($is_full ? 'alta' : plairsoft_capacity_level($count, $max)); ?><?php echo $is_full ? ' plairsoft-game-detail__progress-fill--full' : ''; ?>"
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
                            <span class="plairsoft-game-detail__deadline plairsoft-game-detail__deadline--closed"><?php plairsoft_the_icon('lock', 14); ?><?php echo esc_html($signup_deadline ? sprintf(__('Inscripción cerrada el %s', 'plairsoft-integration'), $signup_deadline) : __('Inscripción cerrada', 'plairsoft-integration')); ?></span>
                        <?php elseif ($signup_deadline): ?>
                            <?php /* translators: %s: fecha y hora (sáb 10 oct, 09:00) */ ?>
                            <span class="plairsoft-game-detail__deadline"><?php plairsoft_the_icon('clock', 14); ?><?php echo esc_html(sprintf(__('Inscripción hasta el %s', 'plairsoft-integration'), $signup_deadline)); ?></span>
                        <?php endif; ?>
                        <?php if ($leave_deadline): ?>
                            <?php /* translators: %s: fecha y hora (sáb 10 oct, 09:00) */ ?>
                            <span class="plairsoft-game-detail__deadline<?php echo $leave_closed ? ' plairsoft-game-detail__deadline--closed' : ''; ?>"><?php plairsoft_the_icon($leave_closed ? 'lock' : 'clock', 14); ?><?php echo esc_html($leave_closed ? sprintf(__('Bajas cerradas el %s', 'plairsoft-integration'), $leave_deadline) : sprintf(__('Bajas hasta el %s', 'plairsoft-integration'), $leave_deadline)); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Password protected -->
                <?php if (!empty($game['hasPassword'])): ?>
                    <div class="plairsoft-game-detail__badge-row">
                        <span class="plairsoft-game-detail__badge plairsoft-game-detail__badge--password">
                            <?php plairsoft_the_icon('lock', 14); ?><?php esc_html_e('Partida con contraseña', 'plairsoft-integration'); ?>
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
                        <span class="plairsoft-game-detail__label"><?php echo esc_html($minors_label); ?></span>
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
                            <span class="plairsoft-game-detail__label plairsoft-game-detail__payment-label"><?php esc_html_e('Métodos de pago', 'plairsoft-integration'); ?></span>
                        </div>
                        <div class="plairsoft-game-detail__payment-methods">
                            <?php foreach ($active_methods as $pm): ?>
                                <?php $pm_type = (int) ($pm['type'] ?? -1); ?>
                                <span class="plairsoft-game-detail__payment-badge">
                                    <?php plairsoft_the_icon([0 => 'banknote', 1 => 'globe', 2 => 'credit-card'][$pm_type] ?? 'credit-card', 14); ?>
                                    <?php echo esc_html(plairsoft_payment_label($pm_type)); ?>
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
                                <div class="plairsoft-game-detail__registered-badge" role="status">
                                    <?php plairsoft_the_icon('circle-check', 20); ?><?php esc_html_e('Ya estás inscrito en esta partida', 'plairsoft-integration'); ?>
                                </div>
                                <?php if ($leave_closed): ?>
                                    <p class="plairsoft-game-detail__cta-note"><?php echo esc_html($leave_deadline
                                        /* translators: %s: fecha y hora (sáb 10 oct, 09:00) */
                                        ? sprintf(__('Las bajas se cerraron el %s: sigues apuntado.', 'plairsoft-integration'), $leave_deadline)
                                        : __('Las bajas de esta partida ya están cerradas.', 'plairsoft-integration')); ?></p>
                                <?php else: ?>
                                    <button type="button" class="plairsoft-game-detail__leave-btn"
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
                                <span class="plairsoft-waitlist__eyebrow"><?php plairsoft_the_icon('circle-check', 14); ?><?php esc_html_e('Desde la lista de espera', 'plairsoft-integration'); ?></span>
                                <h3 class="plairsoft-waitlist__title"><?php esc_html_e('¡Tienes plaza!', 'plairsoft-integration'); ?></h3>
                                <p class="plairsoft-waitlist__text"><?php echo wp_kses($spot_to_pay
                                    /* translators: %s: plazo («hasta las 18:30», «hasta mañana a las 10:00») */
                                    ? sprintf(esc_html__('Te la guardamos %s. Paga para quedártela.', 'plairsoft-integration'), $spot_until_html)
                                    /* translators: %s: plazo («hasta las 18:30», «hasta mañana a las 10:00») */
                                    : sprintf(esc_html__('Te la guardamos %s. Confírmala para entrar.', 'plairsoft-integration'), $spot_until_html), $spot_until_kses); ?></p>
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
                                        if (($d['reason'] ?? '') === 'oferta') $d_label = plairsoft_offer_label($d);
                                    ?>
                                        <li class="plairsoft-waitlist__discount"><span><?php echo esc_html($d_label); ?></span><span>-<?php echo esc_html(plairsoft_money((float) $d['discount'], $currency)); ?></span></li>
                                    <?php endforeach; ?>
                                    <?php foreach ($spot_extras as $extra): ?>
                                        <li><span><?php echo esc_html(($extra['units'] > 1 ? $extra['units'] . ' × ' : '') . $extra['name']); ?></span><span>+<?php echo esc_html(plairsoft_money($extra['price'], $currency)); ?></span></li>
                                    <?php endforeach; ?>
                                    <li class="plairsoft-waitlist__total"><span><?php echo esc_html($spot_to_pay ? __('Total', 'plairsoft-integration') : __('Total en el campo', 'plairsoft-integration')); ?></span><span><?php echo esc_html($spot_total > 0 ? plairsoft_money($spot_total, $currency) : __('Gratis', 'plairsoft-integration')); ?></span></li>
                                </ul>
                                <p class="plairsoft-game-detail__cta-note"><?php echo wp_kses($spot_to_pay
                                    /* translators: %s: plazo («hasta las 18:30») */
                                    ? sprintf(esc_html__('Si no pagas %s, la plaza pasa al siguiente de la lista. Hasta que pagues, no te cobramos nada.', 'plairsoft-integration'), $spot_until_html)
                                    /* translators: %s: plazo («hasta las 18:30») */
                                    : sprintf(esc_html__('Si no la confirmas %s, la plaza pasa al siguiente de la lista.', 'plairsoft-integration'), $spot_until_html), $spot_until_kses); ?></p>
                                <?php if (!$spot_to_pay): ?>
                                    <p class="plairsoft-game-detail__cta-note"><?php echo esc_html($leave_closed
                                        ? __('Te preguntamos antes de meterte porque ya no podrías darte de baja de la partida.', 'plairsoft-integration')
                                        : __('Te preguntamos antes de meterte porque algo de lo que pediste ya no está disponible. Al confirmar te diremos qué.', 'plairsoft-integration')); ?></p>
                                <?php endif; ?>
                                <button type="button" class="plairsoft-game-detail__register-btn" id="plairsoft-spot-btn"
                                        onclick="<?php echo $spot_to_pay ? 'plairsoftPaySpot' : 'plairsoftConfirmSpot'; ?>(<?php echo (int) $game_id_int; ?>)">
                                    <?php echo esc_html($spot_to_pay ? __('Pagar mi plaza', 'plairsoft-integration') : __('Confirmar mi plaza', 'plairsoft-integration')); ?>
                                </button>
                                <button type="button" class="plairsoft-game-detail__leave-btn"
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
                                <span class="plairsoft-waitlist__eyebrow"><?php plairsoft_the_icon('hourglass', 14); ?><?php echo esc_html($pos === 1 ? __('Vas en cabeza', 'plairsoft-integration') : __('Estás en la lista de espera', 'plairsoft-integration')); ?></span>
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
                                        <li><span><?php echo esc_html(($extra['units'] > 1 ? $extra['units'] . ' × ' : '') . $extra['name']); ?></span><span>+<?php echo esc_html(plairsoft_money($extra['price'], $currency)); ?></span></li>
                                    <?php endforeach; ?>
                                    <?php if ($spot_team): ?><li><span><?php esc_html_e('Equipo', 'plairsoft-integration'); ?></span><span><?php echo esc_html($spot_team); ?></span></li><?php endif; ?>
                                    <?php if ($spot_role): ?><li><span><?php esc_html_e('Rol', 'plairsoft-integration'); ?></span><span><?php echo esc_html($spot_role); ?></span></li><?php endif; ?>
                                </ul>
                                <button type="button" class="plairsoft-game-detail__leave-btn"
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
                                    <p class="plairsoft-waitlist__count"><?php plairsoft_the_icon('hourglass', 16); ?><?php echo esc_html(sprintf(_n('%s persona esperando', '%s personas esperando', $waiting_people, 'plairsoft-integration'), $waiting_people)); ?></p>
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
                                    <button type="button" class="plairsoft-game-detail__register-btn" id="plairsoft-join-btn"
                                            onclick="plairsoftStartWaitlist(<?php echo (int) $game_id_int; ?>)">
                                        <?php esc_html_e('Apuntarme a la lista', 'plairsoft-integration'); ?>
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="plairsoft-game-detail__cta-join" onclick="plairsoftOpenLogin()">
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
                                    <?php plairsoft_the_logo(84); ?>
                                </p>
                            </div>

                        <?php else: ?>
                            <!-- State 2: Logged in, can join -->
                            <div id="plairsoft-state-join">
                                <?php $user_bar(); ?>
                                <button type="button" class="plairsoft-game-detail__register-btn" id="plairsoft-join-btn"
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
