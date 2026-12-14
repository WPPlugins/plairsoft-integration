<?php
if (!defined('ABSPATH')) exit;

/**
 * Estado de la conexión con Plairsoft, para que el admin de la web se entere de lo que falla
 * (antes solo lo veían los visitantes, con la clave revocada o el cliente OAuth mal dado de alta).
 *
 * - Plairsoft_API anota aquí el último error y la vuelta a la normalidad (una escritura por
 *   cambio de estado, no por visita).
 * - Aviso en el escritorio y en las pantallas del plugin si hubo errores en las últimas 24 h.
 * - Dos pruebas en Herramientas → Salud del sitio: la API key y el cliente OAuth. La del cliente
 *   abre /oauth/authorize con la redirect_uri de esta web, que es lo que falla en silencio
 *   cuando cambia el dominio, el www o el https.
 */
class Plairsoft_Health {

    const OPTION = 'plairsoft_api_status';

    public static function init(): void {
        add_action('admin_notices', [self::class, 'admin_notice']);
        add_filter('site_status_tests', [self::class, 'site_status_tests']);
    }

    private static function status(): array {
        $s = get_option(self::OPTION, []);
        return is_array($s) ? $s : [];
    }

    public static function ok(): void {
        $s = self::status();
        if (($s['ok'] ?? true) === true && isset($s['at'])) return;
        update_option(self::OPTION, ['ok' => true, 'at' => time()] + array_intersect_key($s, array_flip(['last_error'])), false);
    }

    public static function error(string $code, string $message, string $path = ''): void {
        $s = self::status();
        $prev = $s['last_error'] ?? [];
        // Una escritura por error distinto, o cada 10 min si se repite
        if (($s['ok'] ?? true) === false && ($prev['code'] ?? '') === $code && time() - (int) ($prev['at'] ?? 0) < 10 * MINUTE_IN_SECONDS) return;
        update_option(self::OPTION, [
            'ok' => false,
            'at' => time(),
            'last_error' => ['code' => $code, 'message' => $message, 'path' => preg_replace('/\?.*$/', '', $path), 'at' => time()],
        ], false);
    }

    /** Error de las últimas 24 h que el admin debería ver, o null. */
    public static function recent_error(): ?array {
        $s = self::status();
        $e = $s['last_error'] ?? null;
        if (!$e || ($s['ok'] ?? true) === true || time() - (int) $e['at'] > DAY_IN_SECONDS) return null;
        return $e;
    }

    public static function admin_notice(): void {
        if (!current_user_can('manage_options')) return;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && !in_array($screen->id, ['dashboard', 'plugins'], true) && !str_contains((string) $screen->id, 'plairsoft')) return;
        $e = self::recent_error();
        if (!$e) return;
        printf(
            '<div class="notice notice-error"><p><strong>Plairsoft:</strong> %s <em>(%s)</em> %s</p></div>',
            esc_html($e['message']),
            /* translators: %s: fecha y hora del último fallo */
            esc_html(sprintf(__('último fallo: %s', 'plairsoft-integration'), wp_date(/* translators: formato de fecha de PHP del último fallo (10 oct 14:30) */ __('j M H:i', 'plairsoft-integration'), (int) $e['at']))),
            /* translators: %s: URL de la configuración del plugin */
            wp_kses_post(sprintf(__('La web sirve la última copia buena mientras tanto. Revisa la <a href="%s">configuración</a>.', 'plairsoft-integration'), esc_url(admin_url('admin.php?page=plairsoft'))))
        );
    }

    public static function site_status_tests(array $tests): array {
        $tests['direct']['plairsoft_api'] = ['label' => __('Plairsoft: API key', 'plairsoft-integration'), 'test' => [self::class, 'test_api']];
        $tests['direct']['plairsoft_oauth'] = ['label' => __('Plairsoft: inicio de sesión', 'plairsoft-integration'), 'test' => [self::class, 'test_oauth']];
        return $tests;
    }

    private static function result(string $test, string $status, string $label, string $description): array {
        return [
            'label' => $label,
            'status' => $status, // good | recommended | critical
            'badge' => ['label' => 'Plairsoft', 'color' => $status === 'good' ? 'blue' : 'red'],
            'description' => '<p>' . $description . '</p>',
            'actions' => sprintf('<p><a href="%s">%s</a></p>', esc_url(admin_url('admin.php?page=plairsoft')), esc_html__('Configuración de Plairsoft', 'plairsoft-integration')),
            'test' => $test,
        ];
    }

    public static function test_api(): array {
        $key = (string) get_option('plairsoft_api_key', '');
        $field = (int) get_option('plairsoft_field_id', 0);
        if (!$key || !$field) {
            return self::result('plairsoft_api', 'critical', __('Plairsoft no está configurado', 'plairsoft-integration'), esc_html__('Falta la API key o el Field ID: el calendario no puede mostrar partidas.', 'plairsoft-integration'));
        }
        $check = Plairsoft_API::validate_key($key, $field);
        return $check['valid']
            ? self::result('plairsoft_api', 'good', __('La API key de Plairsoft funciona', 'plairsoft-integration'), esc_html__('La web lee las partidas de su campo.', 'plairsoft-integration'))
            : self::result('plairsoft_api', 'critical', __('La API key de Plairsoft no funciona', 'plairsoft-integration'), esc_html($check['error']));
    }

    /**
     * Comprueba el cliente OAuth sin iniciar sesión: la pantalla de /oauth/authorize dice si el
     * alta cuadra con esta web (cabecera X-Plairsoft-OAuth: ok, invalid_client, invalid_redirect_uri).
     * @return array{ok: bool|null, message: string}
     */
    public static function check_oauth(): array {
        $client = Plairsoft_OAuth::client_id();
        if ($client === '') {
            return ['ok' => false, 'message' => __('No hay cliente OAuth: los jugadores no pueden iniciar sesión ni inscribirse desde la web.', 'plairsoft-integration')];
        }
        $url = add_query_arg(array_map('rawurlencode', [
            'client_id' => $client,
            'redirect_uri' => Plairsoft_OAuth::redirect_uri(),
            'response_type' => 'code',
            'scope' => 'profile:read games:join',
            'lang' => 'es',
        ]), rtrim(PLAIRSOFT_API_BASE, '/') . '/oauth/authorize');
        $response = wp_remote_get($url, ['timeout' => 8]);
        if (is_wp_error($response)) {
            return ['ok' => null, 'message' => __('No se ha podido contactar con Plairsoft para comprobarlo.', 'plairsoft-integration')];
        }
        // El backend lo dice con un código (cabecera X-Plairsoft-OAuth, desde oct-2026). Un backend
        // anterior no la manda: entonces se busca el texto del error, como hasta la 1.3.x.
        $code = strtolower((string) wp_remote_retrieve_header($response, 'x-plairsoft-oauth'));
        if ($code === '') {
            $html = wp_remote_retrieve_body($response);
            $code = stripos($html, 'Invalid client_id') !== false ? 'invalid_client'
                : (stripos($html, 'Invalid redirect_uri') !== false ? 'invalid_redirect_uri' : 'ok');
        }
        if ($code === 'invalid_client') {
            return ['ok' => false, 'message' => __('Plairsoft no reconoce el client ID (no existe o está desactivado).', 'plairsoft-integration')];
        }
        if ($code === 'invalid_request') {
            return ['ok' => null, 'message' => __('Plairsoft no ha podido comprobar el inicio de sesión con estos datos.', 'plairsoft-integration')];
        }
        if ($code === 'invalid_redirect_uri') {
            return ['ok' => false, 'message' => sprintf(
                /* translators: %s: URL de vuelta (callback) de esta web */
                __('El cliente OAuth no tiene registrada la dirección de vuelta de esta web: %s. Hay que añadirla, exacta, en el alta del cliente.', 'plairsoft-integration'),
                Plairsoft_OAuth::redirect_uri()
            )];
        }
        return ['ok' => true, 'message' => __('El cliente OAuth está dado de alta para esta web.', 'plairsoft-integration')];
    }

    public static function test_oauth(): array {
        $c = self::check_oauth();
        if ($c['ok'] === true) return self::result('plairsoft_oauth', 'good', __('El inicio de sesión con Plairsoft está bien configurado', 'plairsoft-integration'), esc_html($c['message']));
        if ($c['ok'] === null) return self::result('plairsoft_oauth', 'recommended', __('No se ha podido comprobar el inicio de sesión con Plairsoft', 'plairsoft-integration'), esc_html($c['message']));
        return self::result('plairsoft_oauth', 'critical', __('El inicio de sesión con Plairsoft no funciona', 'plairsoft-integration'), esc_html($c['message']));
    }
}
