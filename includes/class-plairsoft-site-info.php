<?php
if (!defined('ABSPATH')) exit;

/**
 * Lo que esta web le dice a Plairsoft de sí misma en cada llamada a la API (desde la 1.4.0), para
 * que el equipo de Plairsoft vea qué webs llevan el plugin, con qué versión, si se actualizan
 * solas y si les falla algo (panel «Webs con el plugin» del backend; el gestor del campo lo ve
 * en Plairsoft Manager → Integraciones).
 *
 * Solo datos técnicos de la web, nunca de visitantes ni de jugadores:
 *
 *   X-Plairsoft-Plugin:  1.4.0
 *   X-Plairsoft-Web:     https://campo.example
 *   X-Plairsoft-Entorno: wp=6.8.1; php=8.2.29; auto=1; idioma=es_ES; tema=mi-tema;
 *                        vistas=game-detail.php; cache=litespeed; oauth=1; multisitio=0
 *   X-Plairsoft-Salud:   ok | error=plairsoft_unavailable; desde=1759400000; ruta=/api/fields/218/games
 *
 * Van en las llamadas que el plugin ya hace (filtro `http_request_args`, solo hacia la API de
 * Plairsoft) y en una al día por WP-Cron, para que una web sin visitas no desaparezca del panel.
 *
 * **Solo si el administrador lo activa** (casilla «Enviar el estado de la web a Plairsoft» en
 * Configuración, apagada por defecto): las normas de WordPress.org (n.º 7) no dejan mandar datos
 * a un servidor sin consentimiento expreso. Sin la casilla solo viajan `X-Plairsoft-Plugin` y el
 * idioma de la web (`Accept-Language`, para que la API conteste en él) en las llamadas que el
 * calendario ya hace, y no hay llamada diaria. Lo explica el readme, sección
 * «External services». El filtro `plairsoft_send_site_info` puede cambiar la decisión.
 */
class Plairsoft_Site_Info {

    const CRON_HOOK = 'plairsoft_daily_contact';
    const OPTION = 'plairsoft_send_site_info';
    const DISMISS_META = 'plairsoft_auto_update_notice_dismissed';

    /** ¿Ha activado el administrador el envío del estado de la web? Apagado por defecto. */
    public static function enabled(): bool {
        return (bool) apply_filters('plairsoft_send_site_info', (bool) get_option(self::OPTION, false));
    }

    public static function init(): void {
        add_filter('http_request_args', [self::class, 'add_headers'], 10, 2);
        add_action(self::CRON_HOOK, [self::class, 'daily_contact']);
        // Las webs que se actualizan sin pasar por la activación también se programan
        add_action('init', [self::class, 'schedule']);
        add_action('admin_notices', [self::class, 'auto_update_notice']);
        add_action('admin_post_plairsoft_dismiss_auto_update', [self::class, 'dismiss_auto_update_notice']);
        // Al marcar o desmarcar la casilla, la llamada diaria se programa o se quita en el acto
        add_action('update_option_' . self::OPTION, [self::class, 'schedule']);
        add_action('add_option_' . self::OPTION, [self::class, 'schedule']);
    }

    /**
     * En las pantallas del plugin, si no se actualiza solo: un botón para activarlo (el mismo
     * enlace que «Activar actualizaciones automáticas» de Plugins). Solo cuando WordPress ya
     * conoce el plugin en WordPress.org; antes, activarlo no haría nada.
     */
    public static function auto_update_notice(): void {
        if (!current_user_can('update_plugins') || self::auto_updates()) return;
        if (get_user_meta(get_current_user_id(), self::DISMISS_META, true)) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || !str_contains((string) $screen->id, 'plairsoft')) return;
        if (function_exists('wp_is_auto_update_enabled_for_type') && !wp_is_auto_update_enabled_for_type('plugin')) return;

        $file    = plugin_basename(PLAIRSOFT_PLUGIN_DIR . 'plairsoft-integration.php');
        $updates = get_site_transient('update_plugins');
        if (!is_object($updates) || (!isset($updates->response[$file]) && !isset($updates->no_update[$file]))) return;

        $url = wp_nonce_url(add_query_arg(['action' => 'enable-auto-update', 'plugin' => $file], self_admin_url('plugins.php')), 'updates');
        // Norma 11 de WordPress.org: un aviso se tiene que poder quitar. Se quita solo al activarlas
        // y, si el administrador no quiere, con «No volver a mostrar» (por usuario).
        $dismiss = wp_nonce_url(admin_url('admin-post.php?action=plairsoft_dismiss_auto_update'), 'plairsoft_dismiss_auto_update');
        printf(
            '<div class="notice notice-warning"><p><strong>Plairsoft:</strong> %s <a class="button button-primary" href="%s">%s</a> <a href="%s">%s</a></p></div>',
            esc_html__('Las actualizaciones automáticas del plugin están desactivadas. Actívalas para que esta web reciba los arreglos en cuanto salen.', 'plairsoft-integration'),
            esc_url($url),
            esc_html__('Activar actualizaciones automáticas', 'plairsoft-integration'),
            esc_url($dismiss),
            esc_html__('No volver a mostrar', 'plairsoft-integration')
        );
    }

    public static function dismiss_auto_update_notice(): void {
        if (!current_user_can('update_plugins') || !check_admin_referer('plairsoft_dismiss_auto_update')) {
            wp_die(esc_html__('No autorizado.', 'plairsoft-integration'), 403);
        }
        update_user_meta(get_current_user_id(), self::DISMISS_META, 1);
        wp_safe_redirect(wp_get_referer() ?: admin_url('admin.php?page=plairsoft'));
        exit;
    }

    /** La llamada diaria existe solo con el envío activado. */
    public static function schedule(): void {
        $scheduled = wp_next_scheduled(self::CRON_HOOK);
        if (self::enabled() && !$scheduled) {
            wp_schedule_event(time() + wp_rand(60, HOUR_IN_SECONDS), 'daily', self::CRON_HOOK);
        } elseif (!self::enabled() && $scheduled) {
            self::unschedule();
        }
    }

    public static function unschedule(): void {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /** Las cabeceras, solo en las peticiones a la API de Plairsoft. */
    public static function add_headers($args, $url) {
        if (!is_array($args) || !is_string($url) || strpos($url, rtrim(PLAIRSOFT_API_BASE, '/') . '/') !== 0) {
            return $args;
        }
        $args['headers'] = array_merge((array) ($args['headers'] ?? []), self::headers());
        return $args;
    }

    /**
     * El idioma de la web va siempre (no es un dato de la web para el panel, es el de la respuesta):
     * los textos que traduce la API salen en el idioma de la página y no en inglés, el de la API
     * por defecto. Pierde contra el idioma guardado del jugador en las llamadas con su sesión.
     *
     * @return array<string, string>
     */
    public static function headers(): array {
        $language = ['Accept-Language' => self::accept_language()];
        if (!self::enabled()) {
            return ['X-Plairsoft-Plugin' => PLAIRSOFT_VERSION] + $language;
        }
        return $language + [
            'X-Plairsoft-Plugin'  => PLAIRSOFT_VERSION,
            'X-Plairsoft-Web'     => home_url('/'),
            'X-Plairsoft-Entorno' => self::environment(),
            'X-Plairsoft-Salud'   => self::health(),
        ];
    }

    /** «pt-PT, pt;q=0.9»: el idioma de la web y, por si la API no tiene esa variante, el idioma a secas. */
    public static function accept_language(): string {
        $locale = function_exists('plairsoft_js_locale') ? plairsoft_js_locale() : 'es-ES';
        $lang   = strtok($locale, '-');
        return $lang !== $locale ? $locale . ', ' . $lang . ';q=0.9' : $locale;
    }

    /** Una llamada al día aunque nadie visite la web: así el panel sabe que sigue ahí. */
    public static function daily_contact(): void {
        if (!self::enabled()) return;
        $key   = (string) get_option('plairsoft_api_key', '');
        $field = (int) get_option('plairsoft_field_id', 0);
        if ($key === '' || !$field) return;
        Plairsoft_API::validate_key($key, $field); // GET /api/fields/{id} sin caché; no guarda nada
    }

    private static function environment(): string {
        global $wp_version;
        $values = [
            'wp'         => (string) $wp_version,
            'php'        => PHP_VERSION,
            'auto'       => self::auto_updates() ? '1' : '0',
            'idioma'     => get_locale(),
            'tema'       => get_stylesheet(),
            'vistas'     => implode(',', self::overridden_views()),
            'cache'      => self::page_cache(),
            'oauth'      => Plairsoft_OAuth::client_id() !== '' ? '1' : '0',
            'multisitio' => is_multisite() ? '1' : '0',
        ];
        $parts = [];
        foreach ($values as $name => $value) {
            if ($value !== '') $parts[] = $name . '=' . preg_replace('/[;=\r\n]/', '', $value);
        }
        return implode('; ', $parts);
    }

    /** ¿Se actualiza solo este plugin? (Plugins → «Activar actualizaciones automáticas») */
    public static function auto_updates(): bool {
        // Las mismas funciones que usa la pantalla de Plugins. Son de wp-admin y en la parte
        // pública (y en WP-Cron) no están cargadas: el fichero solo define funciones.
        // Se leen, nunca se cambian: el plugin no toca cómo se actualiza WordPress.
        if (!function_exists('wp_is_auto_update_forced_for_item')) {
            require_once ABSPATH . 'wp-admin/includes/update.php';
        }
        if (!wp_is_auto_update_enabled_for_type('plugin')) {
            return false;
        }
        $file = plugin_basename(PLAIRSOFT_PLUGIN_DIR . 'plairsoft-integration.php');
        // Un mu-plugin o el alojamiento pueden forzarlo, como en la pantalla de Plugins
        $forced = wp_is_auto_update_forced_for_item('plugin', null, (object) [
            'id' => 'w.org/plugins/plairsoft-integration', 'slug' => 'plairsoft-integration', 'plugin' => $file,
            'new_version' => '', 'url' => '', 'package' => '',
        ]);
        if ($forced !== null) return (bool) $forced;
        return in_array($file, (array) get_site_option('auto_update_plugins', []), true);
    }

    /**
     * Vistas del plugin que el tema sobrescribe (`plairsoft/{vista}`). Esas no cambian al
     * actualizar el plugin: es lo primero que mirar si una web se ve distinta a las demás.
     *
     * @return list<string>
     */
    private static function overridden_views(): array {
        $cached = get_transient('plairsoft_overridden_views');
        if (is_array($cached) && ($cached['theme'] ?? '') === get_stylesheet()) return $cached['views'];

        $views = [];
        $base  = PLAIRSOFT_PLUGIN_DIR . 'public/views/';
        foreach (array_merge(glob($base . '*.php') ?: [], glob($base . 'cards/*.php') ?: []) as $file) {
            $view = substr($file, strlen($base));
            if ($view === 'index.php' || substr($view, -10) === '/index.php') continue;
            if (locate_template('plairsoft/' . $view)) $views[] = $view;
        }
        set_transient('plairsoft_overridden_views', ['theme' => get_stylesheet(), 'views' => $views], 12 * HOUR_IN_SECONDS);
        return $views;
    }

    private static function page_cache(): string {
        $found = [];
        if (defined('LSCWP_V')) $found[] = 'litespeed';
        if (defined('WP_ROCKET_VERSION')) $found[] = 'wp-rocket';
        if (defined('W3TC')) $found[] = 'w3tc';
        if (defined('WPCACHEHOME')) $found[] = 'wp-super-cache';
        if (defined('WPFC_WP_CONTENT_BASENAME')) $found[] = 'wp-fastest-cache';
        if (defined('SiteGround_Optimizer\VERSION')) $found[] = 'siteground';
        return implode(',', $found);
    }

    /** El último fallo con la API que vio esta web (lo que el backend no ve si no le llega). */
    private static function health(): string {
        $error = Plairsoft_Health::recent_error();
        if (!$error) return 'ok';
        return sprintf('error=%s; desde=%d; ruta=%s', preg_replace('/[^a-z0-9_]/', '', (string) $error['code']), (int) $error['at'], preg_replace('/[^A-Za-z0-9_\/{}.-]/', '', (string) ($error['path'] ?? '')));
    }
}
