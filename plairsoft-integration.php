<?php
/**
 * Plugin Name: Plairsoft Integration
 * Description: Integra el calendario de partidas de tu campo de airsoft en tu web WordPress.
 * Version: 1.9.0
 * Author: Plairsoft
 * Author URI: https://plairsoft.com
 * License: GPL v2 or later
 * Text Domain: plairsoft-integration
 * Domain Path: /languages
 * Requires at least: 6.0
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

define('PLAIRSOFT_VERSION', '1.9.0');
define('PLAIRSOFT_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('PLAIRSOFT_PLUGIN_URL', plugin_dir_url(__FILE__));
// Production API by default. To work against staging, in wp-config.php:
// define('PLAIRSOFT_API_BASE', 'https://dev.plairsoft.com');
if (!defined('PLAIRSOFT_API_BASE')) {
    define('PLAIRSOFT_API_BASE', 'https://app.plairsoft.com');
}

// OAuth client: never hardcoded here. Set the site's own client in the plugin
// settings or in wp-config.php (PLAIRSOFT_OAUTH_CLIENT_ID / _SECRET). The shared
// client of the dev backend goes in wp-config.php of the staging site too.

// Core includes
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-api.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-cache.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-pages.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-shortcodes.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-oauth.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-booking.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-skins.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/plairsoft-ui.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-leads.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-health.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-site-info.php';
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/plairsoft-js-strings.php';

// Traducciones del plugin (languages/): portugués de Portugal. En una web en español no carga nada.
// En init, no antes: desde WordPress 6.7 cargar un dominio antes de init avisa en el registro.
add_action('init', static function () {
    load_plugin_textdomain('plairsoft-integration', false, dirname(plugin_basename(__FILE__)) . '/languages');
    // Otra variante de portugués sin traducción propia (pt_PT_ao90, pt_BR, pt_AO…): la de Portugal,
    // mejor que el español del texto origen. Se mira si hay fichero de ese idioma (aquí o un paquete
    // de WordPress.org): desde WordPress 6.7 lo de arriba solo registra la ruta y no carga nada, así
    // que is_textdomain_loaded() daría siempre false y taparía una traducción propia que llegue después
    $locale = determine_locale();
    if ($locale !== 'pt_PT' && strpos($locale, 'pt_') === 0) {
        foreach ([WP_LANG_DIR . '/plugins/', PLAIRSOFT_PLUGIN_DIR . 'languages/'] as $dir) {
            foreach (['.mo', '.l10n.php'] as $ext) {
                if (is_readable($dir . 'plairsoft-integration-' . $locale . $ext)) return;
            }
        }
        load_textdomain('plairsoft-integration', PLAIRSOFT_PLUGIN_DIR . 'languages/plairsoft-integration-pt_PT.mo', $locale);
    }
}, 0);

// Leads de los formularios de la web (Plairsoft → Leads)
Plairsoft_Leads::init();

// Estado de la conexión: aviso en el admin y pruebas en Herramientas → Salud del sitio
Plairsoft_Health::init();

// Versión y estado de esta web en cada llamada a la API, y una llamada al día (panel de Plairsoft)
Plairsoft_Site_Info::init();

// URLs limpias por partida (/partida/{slug}-{id}/, /jogo/ en portugués) y SEO de cada partida con Yoast
Plairsoft_Pages::init_rewrites();
require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-seo.php';
Plairsoft_SEO::init();

// Admin includes
if (is_admin()) {
    require_once PLAIRSOFT_PLUGIN_DIR . 'admin/class-plairsoft-admin.php';
}

/**
 * Resolve a public view, letting the active theme override it.
 *
 * A theme can ship its own markup in `plairsoft/{view}` (e.g. `plairsoft/game-detail.php`
 * or `plairsoft/cards/card-event.php`); the variables available are the same as in the
 * plugin's view. Falls back to `public/views/{view}`.
 */
function plairsoft_view(string $view): string {
    $theme_view = locate_template('plairsoft/' . $view);
    $path = $theme_view ?: PLAIRSOFT_PLUGIN_DIR . 'public/views/' . $view;
    return apply_filters('plairsoft_view_path', $path, $view);
}

/**
 * Version of a plugin asset for its URL: the file's modification time. With the plugin
 * version alone, an update that doesn't bump it keeps browsers and page caches on the old file.
 */
function plairsoft_asset_ver(string $relative): string {
    $mtime = @filemtime(PLAIRSOFT_PLUGIN_DIR . $relative);
    return $mtime ? PLAIRSOFT_VERSION . '.' . $mtime : PLAIRSOFT_VERSION;
}

/**
 * HTML del vídeo de una partida (YouTube, Vimeo…), cacheado un día: wp_oembed_get() hace una
 * petición al proveedor cada vez que se pinta la ficha.
 */
function plairsoft_oembed(string $url): string {
    $url = esc_url_raw($url);
    if ($url === '') return '';
    $key = 'plairsoft_oembed_' . md5($url);
    $html = get_transient($key);
    if ($html === false) {
        $html = (string) wp_oembed_get($url);
        set_transient($key, $html, $html === '' ? HOUR_IN_SECONDS : DAY_IN_SECONDS);
    }
    return (string) $html;
}

/**
 * Etiquetas que puede traer el HTML de un vídeo: el reproductor (iframe) y el aviso que algunos
 * proveedores ponen en un blockquote. Nada de script ni de atributos de evento.
 */
function plairsoft_oembed_allowed_html(): array {
    $allowed = wp_kses_allowed_html('post');
    $allowed['iframe'] = [
        'src'             => true,
        'width'           => true,
        'height'          => true,
        'title'           => true,
        'frameborder'     => true,
        'allow'           => true,
        'allowfullscreen' => true,
        'referrerpolicy'  => true,
        'loading'         => true,
        'class'           => true,
        'style'           => true,
    ];
    return $allowed;
}

/**
 * Familia tipográfica válida para CSS («Roboto», "Open Sans", sans-serif) o '' si no lo es.
 * Solo letras, números, espacios, guiones, comas y comillas emparejadas: así no puede cerrar
 * la declaración (`;`, `}`) ni meter `url()` o `@import` en el CSS en línea.
 */
function plairsoft_css_font_family(string $value): string {
    $value = trim(preg_replace('/\s+/', ' ', $value));
    if ($value === '' || !preg_match('/^[\p{L}\p{N} ,\'"_-]+$/u', $value)) return '';
    if (substr_count($value, '"') % 2 || substr_count($value, "'") % 2) return '';
    return $value;
}

/**
 * Zona IANA válida o null. La API puede mandar una vacía o rara: no puede tumbar la página.
 */
function plairsoft_valid_timezone($name): ?DateTimeZone {
    if (!is_string($name) || $name === '' || (strpos($name, '/') === false && $name !== 'UTC')) return null;
    try {
        return new DateTimeZone($name);
    } catch (Exception $e) {
        return null;
    }
}

/**
 * Zona horaria de la web: la del campo de este WordPress. Una partida se juega a la hora del
 * campo, no a la de *Ajustes → Generales* (una web puede tenerla mal o en UTC) ni a la del
 * navegador. El campo sale de la API (1 h en caché); `wp_timezone()` solo si no hay otra.
 */
function plairsoft_site_timezone(): DateTimeZone {
    // Por sitio: en un multisitio, tras switch_to_blog() cada web tiene su campo
    static $cache = [];
    $blog = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
    if (isset($cache[$blog])) return $cache[$blog];
    $field = plairsoft_site_field();
    $tz = plairsoft_field_timezone($field) ?? wp_timezone();
    $tz = apply_filters('plairsoft_timezone', $tz, $field);
    if (!$tz instanceof DateTimeZone) $tz = wp_timezone();
    return $cache[$blog] = $tz;
}

/** Ficha del campo de esta web (la API la cachea 1 h); [] si no hay credenciales o falla. */
function plairsoft_site_field(): array {
    static $cache = [];
    $blog = function_exists('get_current_blog_id') ? (int) get_current_blog_id() : 0;
    if (isset($cache[$blog])) return $cache[$blog];
    $field    = [];
    $api_key  = get_option('plairsoft_api_key', '');
    $field_id = (int) get_option('plairsoft_field_id', 0);
    if ($api_key && $field_id && class_exists('Plairsoft_API')) {
        $f = (new Plairsoft_API($api_key))->get_field($field_id);
        if (is_array($f)) $field = $f;
    }
    return $cache[$blog] = $field;
}

/**
 * Zona por el NOMBRE de la provincia, para cuando la API todavía no manda `zonaHoraria` ni
 * `state.timezone` (el backend de producción a 1-oct-2026): sin esto, un campo canario
 * caería en la zona del país (Madrid), una hora mal. Solo las provincias con zona propia
 * de España y Portugal: las de otros países (Quintana Roo, Galápagos, Magallanes…) las
 * manda la API, que es la que las sabe. Usar plairsoft_state_timezone_fallback().
 */
function plairsoft_timezone_from_state_name($name): ?DateTimeZone {
    if (!is_string($name) || trim($name) === '') return null;
    $n = function_exists('remove_accents') ? remove_accents($name) : $name;
    $n = strtolower(trim(preg_replace('/\s+/', ' ', $n)));
    $map = [
        'las palmas'             => 'Atlantic/Canary',
        'santa cruz de tenerife' => 'Atlantic/Canary',
        'canarias'               => 'Atlantic/Canary',
        'islas canarias'         => 'Atlantic/Canary',
        'acores'                 => 'Atlantic/Azores',
        'azores'                 => 'Atlantic/Azores',
        'madeira'                => 'Atlantic/Madeira',
    ];
    return isset($map[$n]) ? new DateTimeZone($map[$n]) : null;
}

/**
 * La zona de una provincia por su nombre, solo cuando la API no ha dicho nada de ella. Si la
 * provincia trae la clave `timezone`, aunque sea null («no tiene zona propia, va con su
 * país»), manda la API: con 15 países la tabla de nombres no puede saber más que ella, y un
 * nombre repetido en otro país no puede llevar a un campo a la hora de Canarias. Tampoco se
 * aplica si el campo es de un país que no sea España ni Portugal.
 */
function plairsoft_state_timezone_fallback($state, string $country = ''): ?DateTimeZone {
    if (!is_array($state) || array_key_exists('timezone', $state)) return null;
    if ($country !== '' && !in_array($country, ['ES', 'PT'], true)) return null;
    return plairsoft_timezone_from_state_name($state['name'] ?? null);
}

/**
 * Zona de un campo tal y como la manda la API, por este orden: `zonaHoraria` (IANA, la nueva),
 * la de su provincia y la de su país. null si no trae ninguna.
 */
function plairsoft_field_timezone(?array $field): ?DateTimeZone {
    if (!$field) return null;
    foreach ([$field['zonaHoraria'] ?? null, $field['state']['timezone'] ?? null] as $candidate) {
        if ($tz = plairsoft_valid_timezone($candidate)) return $tz;
    }
    if ($tz = plairsoft_state_timezone_fallback($field['state'] ?? null, plairsoft_country_code($field))) return $tz;
    return plairsoft_valid_timezone($field['country']['timezone'] ?? null);
}

/**
 * Zona del lugar donde se juega una partida: su `zonaHoraria`, la de su campo (la del propio
 * juego o la ficha del campo que se pase), la de la provincia, la del país… y si la API no
 * trae ninguna (backend sin desplegar), la de la web.
 */
function plairsoft_game_timezone(?array $game, ?array $field = null): DateTimeZone {
    $game  = $game ?: [];
    $gf    = is_array($game['field'] ?? null) ? $game['field'] : [];
    // Sin ficha del campo, la de esta web: una web es de un campo, y su provincia evita que
    // una partida canaria caiga en la zona del país cuando la API aún no manda la zona
    $field = $field ?: plairsoft_site_field();
    foreach ([
        $game['zonaHoraria'] ?? null,
        $gf['zonaHoraria'] ?? null,
        $field['zonaHoraria'] ?? null,
        $gf['state']['timezone'] ?? null,
        $field['state']['timezone'] ?? null,
        $game['state']['timezone'] ?? null,
    ] as $candidate) {
        if ($tz = plairsoft_valid_timezone($candidate)) return $tz;
    }
    foreach ([
        [$gf['state'] ?? null, plairsoft_country_code($gf)],
        [$field['state'] ?? null, plairsoft_country_code($field)],
        [$game['state'] ?? null, plairsoft_country_code($game)],
    ] as [$state, $country]) {
        if ($tz = plairsoft_state_timezone_fallback($state, $country)) return $tz;
    }
    foreach ([
        $gf['country']['timezone'] ?? null,
        $game['country']['timezone'] ?? null,
        $field['country']['timezone'] ?? null,
    ] as $candidate) {
        if ($tz = plairsoft_valid_timezone($candidate)) return $tz;
    }
    return plairsoft_site_timezone();
}

/**
 * Nombre de la zona para quien está en otra: el lugar, nunca una abreviatura («CET» no le dice
 * nada a nadie y en Canarias es mentira). Solo se enseña si el visitante está en otra zona.
 */
function plairsoft_timezone_label(DateTimeZone|string $tz): string {
    $name = $tz instanceof DateTimeZone ? $tz->getName() : $tz;
    switch ($name) {
        case 'Europe/Madrid':    return __('hora peninsular', 'plairsoft-integration');
        case 'Atlantic/Canary':  return __('hora de Canarias', 'plairsoft-integration');
        case 'Europe/Lisbon':    return __('hora de Portugal continental', 'plairsoft-integration');
        case 'Atlantic/Madeira': return __('hora de Madeira', 'plairsoft-integration');
        case 'Atlantic/Azores':  return __('hora de Azores', 'plairsoft-integration');
        case 'America/Bogota':   return __('hora de Colombia', 'plairsoft-integration');
        // Chile: el continente, y las tres que van aparte (legal/paises-latam-datos-practicos.md §6)
        case 'America/Santiago':     return __('hora de Chile', 'plairsoft-integration');
        case 'America/Coyhaique':    return __('hora de Aysén', 'plairsoft-integration');
        case 'America/Punta_Arenas': return __('hora de Magallanes', 'plairsoft-integration');
        case 'Pacific/Easter':       return __('hora de Isla de Pascua', 'plairsoft-integration');
        // México: las cinco del centro marcan lo mismo todo el año
        case 'America/Mexico_City':
        case 'America/Merida':
        case 'America/Monterrey':
        case 'America/Chihuahua':
        case 'America/Bahia_Banderas': return __('hora de Ciudad de México', 'plairsoft-integration');
        case 'America/Cancun':         return __('hora de Quintana Roo', 'plairsoft-integration');
        case 'America/Hermosillo':     return __('hora de Sonora', 'plairsoft-integration');
        case 'America/Mazatlan':       return __('hora del Pacífico de México', 'plairsoft-integration');
        case 'America/Tijuana':        return __('hora de Baja California', 'plairsoft-integration');
        case 'America/Ciudad_Juarez':  return __('hora de Ciudad Juárez', 'plairsoft-integration');
        case 'America/Ojinaga':        return __('hora de Ojinaga', 'plairsoft-integration');
        case 'America/Matamoros':      return __('hora de la frontera noreste de México', 'plairsoft-integration');
        case 'America/Guayaquil':      return __('hora de Ecuador', 'plairsoft-integration');
        case 'Pacific/Galapagos':      return __('hora de Galápagos', 'plairsoft-integration');
        case 'America/Lima':           return __('hora de Perú', 'plairsoft-integration');
        case 'America/Puerto_Rico':    return __('hora de Puerto Rico', 'plairsoft-integration');
        case 'America/Montevideo':     return __('hora de Uruguay', 'plairsoft-integration');
        case 'America/Santo_Domingo':  return __('hora de República Dominicana', 'plairsoft-integration');
        case 'America/El_Salvador':    return __('hora de El Salvador', 'plairsoft-integration');
        case 'America/Asuncion':       return __('hora de Paraguay', 'plairsoft-integration');
        case 'America/Costa_Rica':     return __('hora de Costa Rica', 'plairsoft-integration');
        case 'America/Tegucigalpa':    return __('hora de Honduras', 'plairsoft-integration');
        // Brasil: las de UTC−3 son «hora de Brasilia», que es como se dice allí; las de UTC−4 y
        // UTC−5 salen bien por su ciudad (Manaus, Porto Velho, Boa Vista, Campo Grande, Rio Branco)
        case 'America/Sao_Paulo':
        case 'America/Bahia':
        case 'America/Fortaleza':
        case 'America/Recife':
        case 'America/Maceio':
        case 'America/Belem':
        case 'America/Santarem':
        case 'America/Araguaina':      return __('hora de Brasilia', 'plairsoft-integration');
        case 'America/Cuiaba':         return __('hora de Cuiabá', 'plairsoft-integration');
        case 'America/Noronha':        return __('hora de Fernando de Noronha', 'plairsoft-integration');
    }
    // Argentina va entera en UTC−3 aunque la tz database tenga una zona por provincia
    if (strpos($name, 'America/Argentina/') === 0) return __('hora de Argentina', 'plairsoft-integration');
    $slash = strrpos($name, '/');
    $city  = str_replace('_', ' ', $slash === false ? $name : substr($name, $slash + 1));
    /* translators: %s: ciudad de la zona horaria (p. ej. «Ciudad de México» o «Buenos Aires») */
    return sprintf(__('hora de %s', 'plairsoft-integration'), $city);
}

/**
 * Parse an API date in the timezone of the place where the game is played.
 *
 * The API returns UTC ("2026-09-13 06:00:00Z"): formatting it as-is showed a game that opens
 * at 08:00 in Spain as 06:00. `$zone` is the game (array, see plairsoft_game_timezone()) or a
 * zone; without it, the site's field zone — so a theme view that still calls it with one
 * argument also gets the field's time.
 */
function plairsoft_datetime(string $value, DateTimeZone|array|null $zone = null): DateTime {
    try {
        $dt = new DateTime($value, new DateTimeZone('UTC'));
    } catch (Exception $e) {
        // Una fecha mal formada de la API no puede tumbar la página entera
        $dt = new DateTime('@0');
    }
    if (is_array($zone)) {
        $zone = plairsoft_game_timezone($zone);
    }
    return $dt->setTimezone($zone ?? plairsoft_site_timezone());
}

/**
 * Fecha y hora de una partida en la hora del campo, para el JS: el navegador pintaría la suya
 * y un jugador en Canarias o de viaje vería otra hora que la de la ficha. Los nombres de día y
 * mes salen con wp_date() en el idioma de la web.
 */
function plairsoft_when(?string $start, ?string $end = null, DateTimeZone|array|null $zone = null): ?array {
    if (!$start) return null;
    $tz = is_array($zone) ? plairsoft_game_timezone($zone) : ($zone ?? plairsoft_site_timezone());
    $s  = plairsoft_datetime($start, $tz);
    $e  = $end ? plairsoft_datetime($end, $tz) : null;
    return [
        'weekday'    => (int) $s->format('w'),
        'day'        => (int) $s->format('j'),
        'month'      => (int) $s->format('n'),
        'year'       => (int) $s->format('Y'),
        'time'       => $s->format('H:i'),
        'endTime'    => $e ? $e->format('H:i') : '',
        /* translators: formato de fecha de PHP del resumen de la reserva (sábado, 13 sep 2026) */
        'date'       => wp_date(__('l, j M Y', 'plairsoft-integration'), $s->getTimestamp(), $tz),
        'monthShort' => wp_date('M', $s->getTimestamp(), $tz),
        'tz'         => $tz->getName(),
    ];
}

/**
 * Idioma de la web para `Intl` en el JS, solo «idioma-REGIÓN» (es-ES, pt-PT). WordPress tiene
 * locales con variante (`pt_PT_ao90`, `de_DE_formal`) que `Intl` no acepta y hacen saltar una
 * excepción en el navegador; se quedan en idioma y región. es-ES si no se reconoce.
 */
function plairsoft_js_locale(): string {
    $locale = function_exists('determine_locale') ? determine_locale() : get_locale();
    if (preg_match('/^([a-z]{2,3})(?:[_-]([A-Z]{2}|\d{3}))?(?:[_-]|$)/', (string) $locale, $m)) {
        return $m[1] . (!empty($m[2]) ? '-' . $m[2] : '');
    }
    return 'es-ES';
}

/** Divisa ISO 4217 del precio de una partida (la API la manda en `priceCurrency`); EUR si no viene. */
function plairsoft_currency(?array $game): string {
    $c = $game['priceCurrency'] ?? ($game['priceMoney']['currency'] ?? null);
    return is_string($c) && preg_match('/^[A-Za-z]{3}$/', $c) ? strtoupper($c) : 'EUR';
}

/**
 * Importe en su divisa y con el formato del idioma de la web: «25,00 €», «80.000 COP». Las
 * divisas sin céntimos (pesos colombianos, chilenos, yenes…) van siempre sin decimales;
 * `$decimals` solo cuenta para las demás. Con la extensión `intl`, NumberFormatter; sin ella,
 * number_format_i18n() con el símbolo detrás (€) o el código ISO.
 */
function plairsoft_money(float $amount, ?string $currency = 'EUR', int $decimals = 2): string {
    $currency = $currency && preg_match('/^[A-Za-z]{3}$/', $currency) ? strtoupper($currency) : 'EUR';
    $zero     = ['CLP', 'COP', 'ISK', 'JPY', 'KRW', 'PYG', 'UGX', 'VND', 'XAF', 'XOF'];
    $digits   = in_array($currency, $zero, true) ? 0 : max(0, $decimals);
    if (class_exists('NumberFormatter')) {
        $fmt = new NumberFormatter(get_locale(), NumberFormatter::CURRENCY);
        $fmt->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $digits);
        $fmt->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $digits);
        $out = $fmt->formatCurrency($amount, $currency);
        if (is_string($out) && $out !== '') return $out;
    }
    $number = number_format_i18n($amount, $digits);
    return $currency === 'EUR' ? $number . "\u{00A0}€" : $number . ' ' . $currency;
}

/** Número con el separador decimal del idioma de la web y sin ceros de más: «1,14», «1,5», «2». */
function plairsoft_number(float $value, int $max_decimals = 2): string {
    $decimals = 0;
    while ($decimals < $max_decimals && abs(round($value, $decimals) - $value) > 1e-9) $decimals++;
    return number_format_i18n($value, $decimals);
}

/** Fecha con wp_date(): nombres en el idioma de la web y en la zona de la propia fecha (la del campo). */
function plairsoft_date(string $format, DateTimeInterface $dt): string {
    return (string) wp_date($format, $dt->getTimestamp(), $dt->getTimezone());
}

/** Primera letra en mayúscula sin romper tildes («sábado» → «Sábado»). */
function plairsoft_ucfirst(string $s): string {
    return mb_strtoupper(mb_substr($s, 0, 1)) . mb_substr($s, 1);
}

/**
 * Nombre de un tipo de pago de Plairsoft (PaymentType::type en el backend). Un solo sitio para
 * la ficha y la ventana de reserva: «tarjeta» a secas confundía el pago online (Stripe) con la
 * tarjeta en el campo (datáfono).
 *   0 = efectivo en el campo · 1 = pago online con tarjeta (Stripe) · 2 = tarjeta en el campo (datáfono)
 */
function plairsoft_payment_label(int $type, bool $short = true): string {
    $labels = $short
        ? [0 => __('Efectivo en el campo', 'plairsoft-integration'), 1 => __('Pago online', 'plairsoft-integration'), 2 => __('Tarjeta en el campo', 'plairsoft-integration')]
        : [0 => __('Pago en efectivo en el campo', 'plairsoft-integration'), 1 => __('Pago online con tarjeta', 'plairsoft-integration'), 2 => __('Pago con tarjeta en el campo (datáfono)', 'plairsoft-integration')];
    return (string) apply_filters('plairsoft_payment_label', $labels[$type] ?? __('Otro', 'plairsoft-integration'), $type, $short);
}

/** Código ISO del país de un campo («ES», «PT», «CO») o '' si la API no lo trae. */
function plairsoft_country_code(?array $field): string {
    $c = $field['country']['code'] ?? ($field['country']['iso2'] ?? '');
    return is_string($c) && preg_match('/^[A-Za-z]{2}$/', $c) ? strtoupper($c) : '';
}

/**
 * Documento de identidad que pide el seguro, según el país del CAMPO y no el idioma de la web: un
 * campo de Colombia tiene la web en español y sus jugadores no tienen DNI. Etiqueta y ejemplo del
 * formulario de la reserva. Sin país (un backend que no manda `country`), el genérico: con
 * campos en 15 países, «DNI / NIE» ya no es la apuesta segura. El ejemplo solo se pone donde el
 * formato se conoce (legal/paises-latam-datos-practicos.md §3 del workspace: el número de dígitos; los guiones de El Salvador y República Dominicana son los de uso común).
 */
function plairsoft_id_document(string $country): array {
    switch ($country) {
        case 'ES':
            $doc = ['label' => __('DNI / NIE', 'plairsoft-integration'), 'placeholder' => '12345678A'];
            break;
        case 'PT':
            /* translators: documento de identidad de Portugal en el seguro de la partida */
            $doc = ['label' => __('Cartão de Cidadão o NIF', 'plairsoft-integration'), 'placeholder' => ''];
            break;
        case 'CO':
            /* translators: documento de identidad de Colombia en el seguro de la partida */
            $doc = ['label' => __('Cédula de ciudadanía o de extranjería', 'plairsoft-integration'), 'placeholder' => '1234567890'];
            break;
        case 'CL':
            /* translators: documento de identidad de Chile en el seguro de la partida */
            $doc = ['label' => __('RUT (cédula de identidad)', 'plairsoft-integration'), 'placeholder' => '12.345.678-5'];
            break;
        case 'AR':
        case 'HN':
            /* translators: documento de identidad de Argentina y Honduras en el seguro de la partida */
            $doc = ['label' => __('DNI', 'plairsoft-integration'), 'placeholder' => ''];
            break;
        case 'MX':
            /* translators: documento de identidad de México en el seguro de la partida */
            $doc = ['label' => __('INE o CURP', 'plairsoft-integration'), 'placeholder' => ''];
            break;
        case 'PE':
            /* translators: documento de identidad de Perú en el seguro de la partida */
            $doc = ['label' => __('DNI o carné de extranjería', 'plairsoft-integration'), 'placeholder' => '12345678'];
            break;
        case 'PR':
            /* translators: documento de identidad de Puerto Rico en el seguro de la partida (no hay uno nacional) */
            $doc = ['label' => __('Licencia de conducir o tarjeta de identificación', 'plairsoft-integration'), 'placeholder' => ''];
            break;
        case 'SV':
            /* translators: documento de identidad de El Salvador en el seguro de la partida */
            $doc = ['label' => __('DUI', 'plairsoft-integration'), 'placeholder' => '01234567-8'];
            break;
        case 'DO':
            /* translators: documento de identidad de República Dominicana en el seguro de la partida */
            $doc = ['label' => __('Cédula de identidad y electoral', 'plairsoft-integration'), 'placeholder' => '001-1234567-8'];
            break;
        case 'CR':
            /* translators: documento de identidad de Costa Rica en el seguro de la partida */
            $doc = ['label' => __('Cédula de identidad o DIMEX', 'plairsoft-integration'), 'placeholder' => '1-0234-0567'];
            break;
        case 'EC':
            /* translators: documento de identidad de Ecuador, Uruguay y Paraguay en el seguro de la partida */
            $doc = ['label' => __('Cédula de identidad', 'plairsoft-integration'), 'placeholder' => '1712345678'];
            break;
        case 'BR':
            /* translators: documento de identidad de Brasil en el seguro de la partida */
            $doc = ['label' => __('CPF', 'plairsoft-integration'), 'placeholder' => '123.456.789-09'];
            break;
        case 'UY':
        case 'PY':
            /* translators: documento de identidad de Ecuador, Uruguay y Paraguay en el seguro de la partida */
            $doc = ['label' => __('Cédula de identidad', 'plairsoft-integration'), 'placeholder' => ''];
            break;
        default:
            $doc = ['label' => __('Documento de identidad', 'plairsoft-integration'), 'placeholder' => ''];
    }
    return (array) apply_filters('plairsoft_id_document', $doc, $country);
}

/**
 * Lista de espera de una partida (desde oct-2026; `lista-de-espera.md` del backend), o null si la
 * partida no la tiene encendida o la API no la manda. En un listado solo vienen los ajustes; las
 * cifras (`esperando`, plazas guardadas…) y `sePuedeApuntar`, solo en la ficha. `mine` es el puesto
 * del jugador: solo llega con su token, nunca por la API key.
 *
 * @return array{active: bool, mode: string, closed: bool, waiting: ?int, held: ?int, can_join: ?bool, mine: ?array, deadline: ?array}|null
 */
function plairsoft_waitlist(array $game): ?array {
    $e = is_array($game['estadoDeLaListaDeEspera'] ?? null) ? $game['estadoDeLaListaDeEspera'] : null;
    $active = $e ? !empty($e['activa']) : !empty($game['listaDeEspera']);
    if (!$active) return null;
    $mine = $e && is_array($e['miPuesto'] ?? null) ? $e['miPuesto'] : null;
    return [
        'active'   => true,
        'mode'     => (string) ($e['modo'] ?? ($game['listaDeEsperaModo'] ?? 'automatico')) === 'manual' ? 'manual' : 'automatico',
        'closed'   => $e ? !empty($e['cerrada']) : !empty($game['listaDeEsperaCerrada']),
        'waiting'  => $e ? (int) ($e['esperando'] ?? 0) : null,
        'held'     => $e ? (int) ($e['plazasGuardadas'] ?? 0) : null,
        'can_join' => $e ? !empty($e['sePuedeApuntar']) : null,
        'mine'     => $mine,
        'deadline' => $e && is_array($e['plazo'] ?? null) ? $e['plazo'] : null,
    ];
}

/**
 * ¿Está llena para el público? Mientras haya alguien en la lista de espera, una plaza que se
 * libera es de la lista: la partida sigue llena aunque sobre sitio, y quien intenta inscribirse
 * recibe `game_full`. Con la ficha se mira la lista (jugadores + plazas guardadas, o gente
 * esperando); en un listado, o con un backend anterior, inscritos contra el máximo.
 */
function plairsoft_is_full(array $game): bool {
    $max = (int) ($game['maxPlayers'] ?? 0);
    if ($max <= 0) return false;
    $e = $game['estadoDeLaListaDeEspera'] ?? null;
    if (is_array($e) && isset($e['jugadores'])) {
        return (int) $e['jugadores'] + (int) ($e['plazasGuardadas'] ?? 0) >= $max || (int) ($e['esperando'] ?? 0) > 0;
    }
    return (int) ($game['playersCount'] ?? 0) >= $max;
}

/**
 * La imagen con la que se pinta una partida: `[url, es_cartel]`.
 *
 * El cartel de la partida (`frontPage`, backend games.md §18.1) se sube vertical (4:5, 1080 × 1350): recortado a lo
 * ancho de una tarjeta o de la cabecera perdía la cabeza y los pies. Las plantillas lo pintan entero sobre la misma
 * imagen desenfocada (`plairsoft-cartel` y `plairsoft-cartel-fondo`, en plairsoft-public.css), sin cambiar el alto de
 * nada. Sin cartel, la de `$fallback` (la portada del campo), que se sigue pintando a todo el hueco, como siempre.
 *
 * Del cartel basta la variante de 600 (cabe en 600 × 600); si la API no la manda, el original.
 *
 * @return array{0: string, 1: bool}
 */
function plairsoft_game_cover(array $game, string $fallback = ''): array {
    $fp = $game['frontPage'] ?? null;
    if (is_array($fp)) {
        $url = (string) ($fp['content600'] ?? '');
        if ($url === '') $url = (string) ($fp['contentUrl'] ?? '');
        if ($url !== '') return [$url, true];
    }
    return [$fallback, false];
}

/** Plazas libres para el público (0 si está llena, también con gente en la lista), o null sin máximo. */
function plairsoft_free_spots(array $game): ?int {
    $max = (int) ($game['maxPlayers'] ?? 0);
    if ($max <= 0) return null;
    if (plairsoft_is_full($game)) return 0;
    $e = $game['estadoDeLaListaDeEspera'] ?? null;
    if (is_array($e) && isset($e['plazasLibres'])) return max(0, (int) $e['plazasLibres']);
    return max(0, $max - (int) ($game['playersCount'] ?? 0));
}

/**
 * Fecha y hora cortas de un plazo («sáb 10 oct, 09:00») en la hora del campo, o '' si no hay.
 * Para el cierre de inscripciones y de bajas, y la plaza guardada de la lista de espera.
 */
function plairsoft_short_datetime(?string $value, DateTimeZone $tz): string {
    return $value ? plairsoft_short_date_time(plairsoft_datetime($value, $tz)) : '';
}

/** Lo mismo con una fecha ya en la zona del campo. */
function plairsoft_short_date_time(DateTimeInterface $dt): string {
    /* translators: fecha y hora cortas de un plazo, en formato de PHP (sáb 10 oct, 09:00) */
    return plairsoft_date(__('D j M, H:i', 'plairsoft-integration'), $dt);
}

/** Día corto («sáb 10 oct») en la zona de la propia fecha. */
function plairsoft_short_day(DateTimeInterface $dt): string {
    /* translators: día corto en formato de PHP (sáb 10 oct) */
    return plairsoft_date(__('D j M', 'plairsoft-integration'), $dt);
}

/** Puesto en la lista de espera con su ordinal («3.º»). */
function plairsoft_ordinal(int $n): string {
    /* translators: %s: puesto en la lista de espera (3 → «3.º») */
    return sprintf(__('%s.º', 'plairsoft-integration'), $n);
}

/**
 * El cierre del campo (desde oct-2026; `fields.md` §2.18.5 del backend) tal y como se enseña hoy,
 * como en la web de Plairsoft: cerrado ahora, o un cierre que empieza en los próximos 30 días.
 * null si está abierto, si el temporal ya ha terminado o si falta más de un mes. Los días son de
 * la hora del campo: `cierraEl` es el primer día cerrado y `reabreEl` el primero que vuelve a abrir.
 *
 * @return array{type: string, now: bool, from: DateTimeImmutable, until: ?DateTimeImmutable, note: string, moved_to: ?array, summary: ?array}|null
 */
function plairsoft_field_closure(?array $field): ?array {
    $c = is_array($field['cierre'] ?? null) ? $field['cierre'] : null;
    if (!$c || empty($c['cierraEl'])) return null;
    $type = ($c['tipo'] ?? '') === 'permanente' ? 'permanente' : 'temporal';
    $tz   = plairsoft_field_timezone($field) ?? plairsoft_site_timezone();
    try {
        $today = new DateTimeImmutable('today', $tz);
        $from  = new DateTimeImmutable((string) $c['cierraEl'], $tz);
        $until = $type === 'temporal' && !empty($c['reabreEl']) ? new DateTimeImmutable((string) $c['reabreEl'], $tz) : null;
    } catch (Exception $e) {
        return null;
    }
    if ($until && $until <= $today) return null; // ya ha vuelto a abrir
    $now = $from <= $today;
    if (!$now && $from > $today->modify('+30 days')) return null;
    $moved = is_array($c['trasladadoA'] ?? null) && !empty($c['trasladadoA']['name']) ? $c['trasladadoA'] : null;
    return [
        'type'     => $type,
        'now'      => $now,
        'from'     => $from,
        'until'    => $until,
        'note'     => trim((string) ($c['nota'] ?? '')),
        'moved_to' => $moved,
        'summary'  => is_array($c['resumen'] ?? null) ? $c['resumen'] : null,
    ];
}

/**
 * Hasta cuándo vale la oferta anticipada de una partida, o null si no hay o ya no vale. No es un
 * descuento sobre el precio: el backend solo lo aplica pagando online y con más antelación que
 * `prePaymentHourLimit` horas (AnticipatedOfferRule). Por eso los listados y la ficha enseñan el
 * precio de la partida, y la oferta como «-10 % pagando online antes del …».
 */
function plairsoft_offer_until(array $game, ?DateTimeInterface $start): ?DateTimeImmutable {
    $offer = (float) ($game['offerPercentage'] ?? 0);
    if ($offer <= 0 || !$start) return null;
    $online = false;
    foreach ((array) ($game['paymentTypes'] ?? []) as $pt) {
        if (is_array($pt) && (int) ($pt['type'] ?? -1) === 1 && ($pt['isEnabled'] ?? true) !== false) $online = true;
    }
    if (!$online) return null;
    $until = DateTimeImmutable::createFromInterface($start)->modify('-' . (int) ($game['prePaymentHourLimit'] ?? 0) . ' hours');
    return $until > new DateTimeImmutable('now', $until->getTimezone()) ? $until : null;
}

/**
 * Estado de una partida en el calendario (tarjetas, lista y mes): clase CSS y texto. Una partida
 * llena con lista de espera que admite gente dice «Lista de espera», no «Completo».
 *
 * @return array{0: string, 1: string} [clase, texto]
 */
function plairsoft_card_status(array $game, bool $inscribed, ?DateTimeInterface $start): array {
    $status = (int) ($game['status'] ?? 0);
    $now    = new DateTimeImmutable('now');
    $end    = !empty($game['endAt']) ? plairsoft_datetime((string) $game['endAt'], $game) : null;
    if ($status === 2) return ['cancelled', __('Cancelada', 'plairsoft-integration')];
    if ($status === 1 || ($end && $end < $now)) return ['finished', __('Finalizada', 'plairsoft-integration')];
    if ($inscribed) return ['inscribed', __('Inscrito', 'plairsoft-integration')];
    if ($start && $start <= $now) return ['in-progress', __('En curso', 'plairsoft-integration')];
    if (plairsoft_is_full($game)) {
        $wl = plairsoft_waitlist($game);
        return $wl && !$wl['closed'] && empty($game['isSignUpClosed'])
            ? ['waitlist', __('Lista de espera', 'plairsoft-integration')]
            : ['full', __('Completo', 'plairsoft-integration')];
    }
    if (!empty($game['isSignUpClosed'])) return ['closed', __('Inscripciones cerradas', 'plairsoft-integration')];
    return ['open', __('Inscripción abierta', 'plairsoft-integration')];
}

/** ¿El campo de esta web oculta cuántos jugadores van? (como en la app: se enseña el aforo) */
function plairsoft_hides_player_count(?array $game = null): bool {
    if (is_array($game['field'] ?? null) && array_key_exists('isPlayerNumberHidden', $game['field'])) {
        return !empty($game['field']['isPlayerNumberHidden']);
    }
    return !empty(plairsoft_site_field()['isPlayerNumberHidden']);
}

/** Ficha de un campo en la web de Plairsoft (en portugués si la web lo está). */
function plairsoft_web_field_url(string $slug): string {
    $lang = strpos((string) get_locale(), 'pt') === 0 ? '/pt' : '';
    return 'https://plairsoft.com' . $lang . '/campo/' . rawurlencode($slug);
}

/**
 * Main plugin class
 */
final class Plairsoft_Integration {

    private static ?self $instance = null;

    public static function instance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('init', [$this, 'init']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_public_assets']);
        register_activation_hook(__FILE__, [$this, 'activate']);
        register_deactivation_hook(__FILE__, [$this, 'deactivate']);
    }

    public function init(): void {

        Plairsoft_Shortcodes::register();
        new Plairsoft_OAuth();
        new Plairsoft_Booking();

        if (is_admin()) {
            new Plairsoft_Admin();
        }

        // Hide page title on Plairsoft pages
        add_filter('the_title', [$this, 'hide_page_title'], 10, 2);
        add_filter('post_class', [$this, 'add_no_title_class']);
        add_action('wp_enqueue_scripts', [$this, 'hide_title_css']);

        // Exclude game detail page from page lists
        add_filter('wp_list_pages_excludes', function ($exclude) {
            $detail_id = (int) get_option('plairsoft_game_detail_page_id');
            if ($detail_id) $exclude[] = $detail_id;
            return $exclude;
        });
        // Y de la «Lista de páginas» de los temas de bloques (Twenty Twenty-Five…), que no pasa por
        // wp_list_pages(): sin esto, la navegación enseñaba «Partida», una página vacía sin partida
        add_filter('get_pages', static function ($pages) {
            if (is_admin() || !is_array($pages)) return $pages;
            $detail_id = (int) get_option('plairsoft_game_detail_page_id');
            if (!$detail_id) return $pages;
            return array_values(array_filter($pages, static fn($p) => !is_object($p) || (int) $p->ID !== $detail_id));
        });
    }

    /**
     * Vacía el título de las páginas del plugin. El resto sale filtrado con wp_kses_post: lo que
     * devuelve un filtro de the_title se pinta tal cual, y un título puede llevar HTML legítimo.
     */
    public function hide_page_title($title, $id = 0) {
        // Otros plugins llaman a the_title con null o con un objeto: sin tipos estrictos
        if (!is_string($title)) return $title;
        $id = (int) (is_object($id) ? ($id->ID ?? 0) : $id);
        if (is_singular() && in_the_loop() && is_main_query() && $id) {
            $calendar_id = (int) get_option('plairsoft_calendar_page_id');
            $detail_id   = (int) get_option('plairsoft_game_detail_page_id');
            if ($id === $detail_id || $id === $calendar_id) return '';
        }
        return wp_kses_post($title);
    }

    public function add_no_title_class($classes) {
        if (!is_array($classes)) return $classes;
        if (!is_singular()) return $classes;
        $detail_id   = (int) get_option('plairsoft_game_detail_page_id');
        $calendar_id = (int) get_option('plairsoft_calendar_page_id');
        $post_id     = get_the_ID();
        if ($post_id === $detail_id || $post_id === $calendar_id) {
            $classes[] = 'plairsoft-no-title';
            $classes[] = 'plairsoft-page';
        }
        return $classes;
    }

    public function hide_title_css(): void {
        if (!is_singular()) return;
        $detail_id   = (int) get_option('plairsoft_game_detail_page_id');
        $calendar_id = (int) get_option('plairsoft_calendar_page_id');
        $post_id     = get_the_ID();
        if ($post_id === $detail_id || $post_id === $calendar_id) {
            // Hoja sin fichero: solo lleva este CSS en línea
            wp_register_style('plairsoft-no-title', false, [], PLAIRSOFT_VERSION);
            wp_enqueue_style('plairsoft-no-title');
            wp_add_inline_style('plairsoft-no-title',
                '.plairsoft-no-title .entry-title,' .
                '.plairsoft-no-title .page-title,' .
                '.plairsoft-no-title .wp-block-post-title,' .
                '.plairsoft-no-title h1.entry-title,' .
                '.plairsoft-no-title header.entry-header,' .
                '.plairsoft-no-title .elementor-heading-title,' .
                '.plairsoft-no-title h1:not(.plairsoft-calendar__title):not(.plairsoft-game-detail__title){' .
                'display:none!important}'
            );
        }
    }

    public function enqueue_public_assets(): void {
        if ($this->has_plairsoft_shortcode()) {
            $this->load_public_assets();
        }
    }

    /**
     * CSS, JS y datos para el JS del calendario y la ficha. Se llama al detectar el shortcode en
     * el contenido y también desde los propios shortcodes: en una plantilla del tema, Elementor o
     * un widget no está en `post_content`, y sin JS no hay login ni reserva. Si se llama cuando la
     * cabecera ya salió, WordPress imprime el CSS al pie.
     */
    public function load_public_assets(): void {
        static $done = false;
        if ($done) return;
        $done = true;

        self::enqueue_tokens();
        wp_enqueue_style(
            'plairsoft-public',
            PLAIRSOFT_PLUGIN_URL . 'public/css/plairsoft-public.css',
            ['plairsoft-tokens'],
            plairsoft_asset_ver('public/css/plairsoft-public.css')
        );

        wp_enqueue_script(
            'plairsoft-public',
            PLAIRSOFT_PLUGIN_URL . 'public/js/plairsoft-public.js',
            [],
            plairsoft_asset_ver('public/js/plairsoft-public.js'),
            true
        );

        wp_enqueue_style(
            'plairsoft-booking',
            PLAIRSOFT_PLUGIN_URL . 'public/css/plairsoft-booking.css',
            ['plairsoft-tokens'],
            plairsoft_asset_ver('public/css/plairsoft-booking.css')
        );

        wp_enqueue_script(
            'plairsoft-booking',
            PLAIRSOFT_PLUGIN_URL . 'public/js/plairsoft-booking.js',
            ['plairsoft-public'],
            plairsoft_asset_ver('public/js/plairsoft-booking.js'),
            true
        );

        Plairsoft_OAuth::localize_public();
    }

    private function has_plairsoft_shortcode(): bool {
        global $post;
        if (!$post) return false;
        return has_shortcode($post->post_content, 'plairsoft_calendar')
            || has_shortcode($post->post_content, 'plairsoft_game_detail');
    }

    /**
     * Hoja de variables (los valores por defecto de la marca y sus derivados) y, detrás, las de la apariencia
     * de esta web. Va en todas las páginas porque el menú del jugador y «Mis partidas» están en todas; el
     * calendario, la ficha, la reserva y la vista previa del admin dependen de ella. Se encola una vez.
     */
    public static function enqueue_tokens(): void {
        if (wp_style_is('plairsoft-tokens', 'enqueued')) return;
        wp_enqueue_style('plairsoft-tokens', PLAIRSOFT_PLUGIN_URL . 'public/css/plairsoft-tokens.css', [], plairsoft_asset_ver('public/css/plairsoft-tokens.css'));
        $settings = plairsoft_style_settings();
        $css = self::css_variables($settings);
        $skin_css = Plairsoft_Skins::get_skin_css((string) $settings['skin']);
        if ($skin_css) $css .= "\n" . $skin_css;
        wp_add_inline_style('plairsoft-tokens', $css);
    }

    /**
     * Variables CSS de la apariencia. Cada valor se vuelve a validar aquí, al pintarlo, según su tipo (color,
     * número o familia tipográfica): lo guardado o un filtro no pueden meter CSS. Lo que no está guardado toma
     * el valor de la marca (PLAIRSOFT_STYLE_DEFAULTS).
     */
    public static function css_variables(array $settings): string {
        $skin_vars = Plairsoft_Skins::get_skin_vars((string) ($settings['skin'] ?? 'default'));
        $color = static function ($key, string $default) use ($settings): string {
            return sanitize_hex_color((string) ($settings[$key] ?? '')) ?: $default;
        };
        $d = PLAIRSOFT_STYLE_DEFAULTS;

        $primary   = $color('primary_color', $skin_vars['primary'] ?? $d['primary_color']);
        $secondary = $color('secondary_color', $skin_vars['secondary'] ?? $d['secondary_color']);
        $bg        = $color('bg_color', $skin_vars['bg'] ?? $d['bg_color']);
        $text      = $color('text_color', $skin_vars['text'] ?? $d['text_color']);
        $radius    = min(50, absint($settings['border_radius'] ?? ($skin_vars['radius'] ?? $d['border_radius'])));
        $font_heading = plairsoft_css_font_family((string) ($settings['font_heading'] ?? '')) ?: 'inherit';
        $font_body = plairsoft_css_font_family((string) ($settings['font_body'] ?? '')) ?: 'inherit';
        $content_width = absint($settings['content_width'] ?? 1200) ?: 1200;

        // Colores de cada diseño de tarjeta; los que no se han tocado siguen al principal
        $status_open    = $color('color_status_open', $d['color_status_open']);
        $status_closed  = $color('color_status_closed', $d['color_status_closed']);
        $overlay_color  = $color('overlay_color', '#0A0B0B');
        $overlay_price  = $color('overlay_price_color', '#FFFFFF');
        $overlay_opacity = min(100, absint($settings['overlay_opacity'] ?? 80));
        $event_weekday  = $color('event_weekday_color', 'var(--ps-caqui-texto)');
        $event_tag      = $color('event_tag_color', 'var(--ps-sup-2)');
        $event_tag_text = sanitize_hex_color((string) ($settings['event_tag_color'] ?? '')) ? plairsoft_on_color($event_tag) : 'var(--ps-texto)';
        $event_price    = $color('event_price_color', $primary);
        $event_cover_h  = absint($settings['event_cover_height'] ?? 200) ?: 200;

        return ":root {
            --plairsoft-primary: {$primary};
            --plairsoft-on-primary: " . plairsoft_on_color($primary) . ";
            --plairsoft-secondary: {$secondary};
            --plairsoft-on-secondary: " . plairsoft_on_color($secondary) . ";
            --plairsoft-bg: {$bg};
            --plairsoft-text: {$text};
            --plairsoft-radius: {$radius}px;
            --plairsoft-font-heading: {$font_heading};
            --plairsoft-font-body: {$font_body};
            --plairsoft-content-width: {$content_width}px;
            --plairsoft-status-open: {$status_open};
            --plairsoft-status-closed: {$status_closed};
            --plairsoft-overlay-color: {$overlay_color};
            --plairsoft-overlay-price: {$overlay_price};
            --plairsoft-overlay-opacity: {$overlay_opacity}%;
            --plairsoft-event-weekday: {$event_weekday};
            --plairsoft-event-tag: {$event_tag};
            --plairsoft-event-tag-text: {$event_tag_text};
            --plairsoft-event-price: {$event_price};
            --plairsoft-on-event-price: " . plairsoft_on_color(str_starts_with($event_price, '#') ? $event_price : $primary) . ";
            --plairsoft-event-cover-h: {$event_cover_h}px;
        }";
    }

    /**
     * Al activar: crea las páginas del calendario y de la ficha de cada partida (o recupera las
     * de una instalación anterior), como dice el readme. En una activación de red, en cada sitio.
     */
    public function activate($network_wide = false): void {
        if (is_multisite() && $network_wide) {
            foreach (get_sites(['fields' => 'ids', 'number' => 500]) as $blog_id) {
                switch_to_blog((int) $blog_id);
                $this->activate_site();
                restore_current_blog();
            }
            return;
        }
        $this->activate_site();
    }

    private function activate_site(): void {
        Plairsoft_Pages::maybe_create();
        // /plairsoft/login y /plairsoft/callback se atienden en parse_request, sin reglas propias;
        // la de /partida/{slug}-{id}/ la añade Plairsoft_Pages::add_rewrite() en init
        flush_rewrite_rules();
        Plairsoft_Site_Info::schedule();
    }

    public function deactivate(): void {
        Plairsoft_Site_Info::unschedule();
        Plairsoft_Cache::flush_all();
        flush_rewrite_rules();
    }
}

Plairsoft_Integration::instance();
