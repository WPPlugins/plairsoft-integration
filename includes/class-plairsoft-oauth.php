<?php
if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- /plairsoft/login y /plairsoft/callback son el flujo OAuth: la vuelta se valida con el state firmado (read_state), no con un nonce.

/**
 * Sesión del jugador con su cuenta de Plairsoft (OAuth, código de autorización).
 *
 * - La sesión es un transient `plairsoft_user_{uid}` con los tokens y el perfil; el navegador
 *   solo lleva `plairsoft_uid` (aleatorio, HttpOnly, Secure en https, SameSite=Lax).
 * - El login empieza en /plairsoft/login, que genera el `state`, lo guarda en una cookie y
 *   redirige a Plairsoft; /plairsoft/callback lo comprueba antes de canjear el código.
 * - Las acciones con sesión exigen un token CSRF atado al uid (no un nonce de WordPress:
 *   para visitantes sin cuenta de WP ese nonce es el mismo para todos).
 * - Las páginas con sesión salen sin caché y se pide a las cachés de página que no sirvan
 *   la copia anónima a quien lleva la cookie: el HTML lleva su nombre y su email.
 */
class Plairsoft_OAuth {

    const COOKIE       = 'plairsoft_uid';
    /** Compañera sin secreto y legible por JS: le dice al navegador que hay sesión (ver no_cache_with_session). */
    const FLAG_COOKIE  = 'plairsoft_session';
    const STATE_COOKIE = 'plairsoft_oauth_state';
    const SESSION_TTL  = 30 * DAY_IN_SECONDS;
    const STATE_TTL    = 10 * MINUTE_IN_SECONDS;

    /** Datos de la sesión de esta petición (false = aún sin leer). */
    private static array|null|false $session = false;

    public function __construct() {
        // Se construye dentro de `init`: lo que tenga que ir antes de la plantilla va en parse_request
        add_action('parse_request', [$this, 'intercept_routes'], 1);
        add_action('send_headers', [self::class, 'no_cache_with_session']);

        // Cachés de página: variar o no servir la copia anónima si hay sesión de Plairsoft
        add_filter('litespeed_vary_cookies', [self::class, 'add_cookie']);
        add_filter('rocket_cache_reject_cookies', [self::class, 'add_cookie']);

        add_action('wp_ajax_plairsoft_logout', [$this, 'ajax_logout']);
        add_action('wp_ajax_nopriv_plairsoft_logout', [$this, 'ajax_logout']);
        add_action('wp_ajax_plairsoft_my_games', [$this, 'ajax_my_games']);
        add_action('wp_ajax_nopriv_plairsoft_my_games', [$this, 'ajax_my_games']);

        add_filter('wp_nav_menu_items', [$this, 'inject_nav_menu'], 10, 2);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_global_assets']);
        add_action('wp_footer', [$this, 'render_login_popup_container']);
    }

    public static function add_cookie($cookies): array {
        $cookies = (array) $cookies;
        $cookies[] = self::COOKIE;
        $cookies[] = self::FLAG_COOKIE;
        return array_values(array_unique($cookies));
    }

    /** Página actual, también en webs instaladas en un subdirectorio (home_url() + REQUEST_URI lo duplicaba). */
    public static function current_url(): string {
        $path = strtok(esc_url_raw(wp_unslash((string) ($_SERVER['REQUEST_URI'] ?? '/'))), '#') ?: '/';
        $home = wp_parse_url(home_url());
        $port = isset($home['port']) ? ':' . $home['port'] : '';
        return remove_query_arg('plairsoft_s', ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . $port . '/' . ltrim($path, '/'));
    }

    // ─────────────────────────────────────────────
    //  Configuración
    // ─────────────────────────────────────────────
    public static function client_id(): string {
        return (string) (get_option('plairsoft_client_id', '') ?: (defined('PLAIRSOFT_OAUTH_CLIENT_ID') ? PLAIRSOFT_OAUTH_CLIENT_ID : ''));
    }

    private static function client_secret(): string {
        return (string) (get_option('plairsoft_client_secret', '') ?: (defined('PLAIRSOFT_OAUTH_CLIENT_SECRET') ? PLAIRSOFT_OAUTH_CLIENT_SECRET : ''));
    }

    private static function api_base(): string {
        return rtrim(PLAIRSOFT_API_BASE, '/');
    }

    /**
     * Callback del login. Tiene que coincidir al carácter con la del alta del cliente OAuth, así
     * que no pasa por home_url(): WPML/Polylang le meten el idioma (/en/plairsoft/callback).
     * Sin enlaces permanentes va por query: en Apache sin el .htaccess de WordPress, una ruta
     * inventada da 404 antes de llegar a PHP.
     */
    public static function redirect_uri(): string {
        return self::route_url('callback');
    }

    private static function route_url(string $route): string {
        $home = untrailingslashit((string) get_option('home'));
        return get_option('permalink_structure') ? $home . '/plairsoft/' . $route : $home . '/?plairsoft_oauth=' . $route;
    }

    // ─────────────────────────────────────────────
    //  Cookies
    // ─────────────────────────────────────────────
    private static function set_cookie(string $name, string $value, int $expires, bool $httponly = true): void {
        if (headers_sent()) return;
        setcookie($name, $value, [
            'expires'  => $expires,
            'path'     => COOKIEPATH ?: '/',
            'domain'   => COOKIE_DOMAIN ?: '',
            'secure'   => is_ssl(),
            'httponly' => $httponly,
            'samesite' => 'Lax',
        ]);
    }

    /** uid de la cookie si tiene la forma que generamos; si no, ''. */
    private static function cookie_uid(): string {
        $uid = sanitize_text_field(wp_unslash((string) ($_COOKIE[self::COOKIE] ?? '')));
        return preg_match('/^[A-Za-z0-9]{32}$/', $uid) ? $uid : '';
    }

    private static function session(): ?array {
        if (self::$session !== false) return self::$session;
        $uid  = self::cookie_uid();
        $data = $uid ? get_transient('plairsoft_user_' . $uid) : false;
        return self::$session = (is_array($data) && !empty($data['access_token'])) ? $data + ['uid' => $uid] : null;
    }

    // ─────────────────────────────────────────────
    //  Sesión: lectura
    // ─────────────────────────────────────────────
    public static function is_logged_in(): bool {
        return self::session() !== null;
    }

    public static function get_user(): ?array {
        return self::session()['user'] ?? null;
    }

    /** Token de acceso vigente; si ha caducado, lo renueva con el refresh token. */
    public static function get_access_token(): ?string {
        $s = self::session();
        if (!$s) return null;
        if (empty($s['expires_at']) || $s['expires_at'] > time() + 60) {
            return $s['access_token'];
        }
        return self::refresh($s);
    }

    private static function refresh(array $s): ?string {
        if (empty($s['refresh_token'])) {
            self::logout();
            return null;
        }
        $response = wp_remote_post(self::api_base() . '/oauth/refresh', [
            'body'    => ['refresh_token' => $s['refresh_token']],
            'timeout' => 8,
        ]);
        if (is_wp_error($response)) return null; // red: se reintenta en la próxima acción
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($body['access_token'])) {
            // Rechazado (caducado, revocado): la sesión ya no sirve. Fuera, para que la web no
            // siga enseñando al jugador como conectado ni reintente en cada acción.
            $code = (int) wp_remote_retrieve_response_code($response);
            if ($code >= 400 && $code < 500) self::logout();
            return null;
        }

        $s['access_token']  = $body['access_token'];
        $s['refresh_token'] = $body['refresh_token'] ?? $s['refresh_token'];
        $s['expires_at']    = self::expires_at($body);
        $uid = $s['uid'];
        unset($s['uid']);
        set_transient('plairsoft_user_' . $uid, $s, self::SESSION_TTL);
        self::$session = $s + ['uid' => $uid];
        return $s['access_token'];
    }

    private static function expires_at(array $body): int {
        if (!empty($body['expires_at'])) return (int) $body['expires_at'];
        if (!empty($body['expires'])) return (int) $body['expires'];
        return time() + (int) ($body['expires_in'] ?? HOUR_IN_SECONDS);
    }

    // ─────────────────────────────────────────────
    //  CSRF
    // ─────────────────────────────────────────────
    /** Token para las acciones con sesión, atado al uid. Vacío sin sesión. */
    public static function csrf_token(): string {
        $s = self::session();
        return $s ? hash_hmac('sha256', 'plairsoft_csrf|' . $s['uid'], wp_salt('nonce')) : '';
    }

    public static function verify_csrf(): bool {
        $token = self::csrf_token();
        $sent  = sanitize_text_field(wp_unslash((string) ($_POST['nonce'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- es el propio token CSRF, se comprueba aquí
        return $token !== '' && $sent !== '' && hash_equals($token, $sent);
    }

    /** Corta la petición AJAX si no hay sesión o el token no cuadra. */
    public static function require_session(): string {
        if (!self::is_logged_in()) {
            wp_send_json_error(['message' => __('No has iniciado sesión. Inicia sesión con tu cuenta de Plairsoft.', 'plairsoft-integration'), 'need_login' => true]);
        }
        if (!self::verify_csrf()) {
            wp_send_json_error(['message' => __('La sesión ha caducado. Recarga la página e inténtalo de nuevo.', 'plairsoft-integration')], 403);
        }
        $token = self::get_access_token();
        if (!$token) {
            wp_send_json_error(['message' => __('Tu sesión de Plairsoft ha caducado. Vuelve a iniciar sesión.', 'plairsoft-integration'), 'need_login' => true]);
        }
        return $token;
    }

    // ─────────────────────────────────────────────
    //  Caché de página
    // ─────────────────────────────────────────────
    /**
     * Con sesión (o con una cookie de sesión), la página sale sin caché y le dice a LiteSpeed y a
     * WP Rocket que no la guarden. Las cachés que no conocen la cookie (Cloudflare «Cache
     * Everything», WP Super Cache, Varnish del hosting…) pueden servir igualmente la copia
     * anónima: para eso está FLAG_COOKIE, que plairsoft-header.js lee y, si la página vino sin
     * sesión, la vuelve a pedir con ?plairsoft_s= (una URL que ninguna caché tiene).
     */
    public static function no_cache_with_session(): void {
        if (is_admin() || (!isset($_COOKIE[self::COOKIE]) && !isset($_COOKIE[self::FLAG_COOKIE]))) return;
        if (!self::is_logged_in()) {
            // Cookie de una sesión que ya no existe: fuera (y esa respuesta, con su Set-Cookie, sin caché)
            self::set_cookie(self::COOKIE, '', time() - HOUR_IN_SECONDS);
            self::set_cookie(self::FLAG_COOKIE, '', time() - HOUR_IN_SECONDS, false);
        }
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- constante estándar de los plugins de caché
        nocache_headers();
        header('X-LiteSpeed-Cache-Control: no-cache');
    }

    // ─────────────────────────────────────────────
    //  Login
    // ─────────────────────────────────────────────
    /**
     * URL que abre el login. No lleva nada propio del visitante, así que sirve en páginas cacheadas:
     * el `state` se genera al entrar en /plairsoft/login.
     */
    public static function get_login_url(string $return_url = ''): string {
        if (!self::client_id()) return '';
        $url = self::route_url('login');
        return $return_url ? add_query_arg('return', rawurlencode($return_url), $url) : $url;
    }

    public function intercept_routes(): void {
        $path = trim((string) wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), PHP_URL_PATH), '/');
        $home = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home !== '' && str_starts_with($path, $home . '/')) {
            $path = substr($path, strlen($home) + 1);
        }
        $route = sanitize_key(wp_unslash((string) ($_GET['plairsoft_oauth'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige la ruta; el login lleva su propio state
        if ($path === 'plairsoft/login' || $route === 'login') {
            $this->start_login();
        } elseif ($path === 'plairsoft/callback' || $route === 'callback') {
            $this->handle_callback();
        }
    }

    private function start_login(): void {
        nocache_headers();
        $client_id = self::client_id();
        if (!$client_id) {
            wp_die(esc_html__('Las inscripciones online no están disponibles en esta web.', 'plairsoft-integration'), 'Plairsoft', ['response' => 503]);
        }
        $return = wp_validate_redirect(esc_url_raw(wp_unslash($_GET['return'] ?? '')), home_url('/'));

        // El state y la página de vuelta van en una cookie firmada: nada que guardar en la BD
        // por cada visita a esta URL (un bot la llenaba de transients)
        $state = wp_generate_password(32, false);
        self::set_cookie(self::STATE_COOKIE, self::sign_state($state, $return), time() + self::STATE_TTL);

        $lang = substr(get_locale(), 0, 2) ?: 'es';
        // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- a la pantalla de login de la API de Plairsoft (otro dominio, fijo)
        wp_redirect(add_query_arg(array_map('rawurlencode', [
            'client_id'     => $client_id,
            'redirect_uri'  => self::redirect_uri(),
            'response_type' => 'code',
            'scope'         => self::scopes(!empty($_GET['reserva'])),
            'state'         => $state,
            'lang'          => $lang,
        ]), self::api_base() . '/oauth/authorize'));
        exit;
    }

    /**
     * Permisos que se piden a Plairsoft. Los datos del seguro (DNI, dirección y fecha de
     * nacimiento, `profile:insurance`) solo cuando el jugador entra para inscribirse y el campo
     * pide seguro: con ellos se rellena el formulario. El resto de logins, sin ellos: si a esta
     * web le entraran, no tendría el DNI de quien solo ha mirado sus partidas.
     */
    private static function scopes(bool $to_book): string {
        $scopes = 'profile:read games:join';
        if (!$to_book) return $scopes;
        $key   = (string) get_option('plairsoft_api_key', '');
        $field = (int) get_option('plairsoft_field_id', 0);
        if ($key === '' || !$field) return $scopes;
        $data = (new Plairsoft_API($key))->get_field($field);
        return !is_wp_error($data) && !empty($data['insurance']) ? $scopes . ' profile:insurance' : $scopes;
    }

    private static function sign_state(string $state, string $return): string {
        $payload = rtrim(strtr(base64_encode((string) wp_json_encode(['s' => $state, 'r' => $return, 'e' => time() + self::STATE_TTL])), '+/', '-_'), '=');
        return $payload . '.' . hash_hmac('sha256', 'plairsoft_state|' . $payload, wp_salt('auth'));
    }

    /** Contenido de la cookie de state si es auténtica y vigente; si no, null. */
    private static function read_state(string $cookie): ?array {
        $parts = explode('.', $cookie);
        if (count($parts) !== 2 || !hash_equals(hash_hmac('sha256', 'plairsoft_state|' . $parts[0], wp_salt('auth')), $parts[1])) return null;
        $data = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/'), true), true);
        return is_array($data) && isset($data['s'], $data['r'], $data['e']) && $data['e'] >= time() ? $data : null;
    }

    // ─────────────────────────────────────────────
    //  Callback
    // ─────────────────────────────────────────────
    public function handle_callback(): void {
        nocache_headers();

        $state  = sanitize_text_field(wp_unslash($_GET['state'] ?? ''));
        $stored = self::read_state(sanitize_text_field(wp_unslash((string) ($_COOKIE[self::STATE_COOKIE] ?? ''))));
        self::set_cookie(self::STATE_COOKIE, '', time() - HOUR_IN_SECONDS);
        $return = $stored ? wp_validate_redirect($stored['r'], home_url('/')) : home_url('/');

        // WordPress quita `error` de $_GET al procesar la petición (class-wp.php): se lee de la URL
        parse_str(wp_unslash((string) ($_SERVER['QUERY_STRING'] ?? '')), $query); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cada valor se sanea al usarlo
        if (isset($query['error'])) {
            $this->finish_popup(false, sanitize_key((string) $query['error']), $return);
        }
        if ($state === '' || !$stored || !hash_equals((string) $stored['s'], $state)) {
            $this->finish_popup(false, 'invalid_state', $return);
        }

        $code = sanitize_text_field(wp_unslash($_GET['code'] ?? ''));
        if (!$code) {
            $this->finish_popup(false, 'missing_code', $return);
        }

        $response = wp_remote_post(self::api_base() . '/oauth/token', [
            'body' => [
                'grant_type'    => 'authorization_code',
                'code'          => $code,
                'client_id'     => self::client_id(),
                'client_secret' => self::client_secret(),
                'redirect_uri'  => self::redirect_uri(),
            ],
            'timeout' => 10,
        ]);
        $body = is_wp_error($response) ? null : json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['access_token'])) {
            // El detalle solo al log del servidor: la respuesta puede traer datos del cliente
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- solo con WP_DEBUG, para depurar el alta de una web
                error_log('Plairsoft OAuth: canje del código fallido (' . (is_wp_error($response) ? $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code($response) . ' ' . ($body['error'] ?? '')) . ')');
            }
            $this->finish_popup(false, 'token_exchange_failed', $return);
        }

        $user = null;
        $profile_response = wp_remote_get(self::api_base() . '/api/users/me', [
            'headers' => ['Authorization' => 'Bearer ' . $body['access_token'], 'Accept' => 'application/json'],
            'timeout' => 8,
        ]);
        if (!is_wp_error($profile_response) && wp_remote_retrieve_response_code($profile_response) === 200) {
            $profile = json_decode(wp_remote_retrieve_body($profile_response), true) ?: [];
            $avatar  = $profile['avatar'] ?? '';
            $user = [
                'id'       => (string) ($profile['id'] ?? ''),
                'username' => (string) ($profile['username'] ?? ''),
                // La API los llama name y surname; firstName/lastName no han existido nunca (el nombre salía vacío)
                'name'     => trim(($profile['name'] ?? $profile['firstName'] ?? '') . ' ' . ($profile['surname'] ?? $profile['lastName'] ?? '')),
                'avatar'   => (string) (is_array($avatar) ? ($avatar['contentUrl'] ?? '') : $avatar),
                'email'    => (string) ($profile['email'] ?? ''),
            ];
        }

        $uid = wp_generate_password(32, false);
        set_transient('plairsoft_user_' . $uid, [
            'access_token'  => $body['access_token'],
            'refresh_token' => $body['refresh_token'] ?? '',
            'expires_at'    => self::expires_at($body),
            'user'          => $user,
        ], self::SESSION_TTL);
        self::set_cookie(self::COOKIE, $uid, time() + self::SESSION_TTL);
        self::set_cookie(self::FLAG_COOKIE, '1', time() + self::SESSION_TTL, false);

        $this->finish_popup(true, '', $return);
    }

    /** Cierra la ventana emergente avisando a la web que la abrió, o vuelve a la página de origen. */
    private function finish_popup(bool $ok, string $error, string $return): void {
        $origin = (string) wp_parse_url(home_url(), PHP_URL_SCHEME) . '://' . wp_parse_url(home_url(), PHP_URL_HOST)
            . (wp_parse_url(home_url(), PHP_URL_PORT) ? ':' . wp_parse_url(home_url(), PHP_URL_PORT) : '');
        $message = $ok ? ['type' => 'plairsoft_login_success'] : ['type' => 'plairsoft_login_error', 'error' => $error];
        status_header($ok ? 200 : 400);
        header('Content-Type: text/html; charset=utf-8');
        // Página mínima, sin el tema ni wp_head(): el script se registra y se imprime aquí mismo
        wp_register_script('plairsoft-popup', PLAIRSOFT_PLUGIN_URL . 'public/js/plairsoft-popup.js', [], plairsoft_asset_ver('public/js/plairsoft-popup.js'), true);
        wp_localize_script('plairsoft-popup', 'plairsoftPopup', [
            'origin'  => $origin,
            'message' => $message,
            'return'  => $return,
        ]);
        ?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Plairsoft</title></head><body>
<p><?php echo esc_html($ok ? __('Sesión iniciada. Puedes cerrar esta ventana.', 'plairsoft-integration') : __('No se ha podido iniciar sesión. Puedes cerrar esta ventana e intentarlo de nuevo.', 'plairsoft-integration')); ?></p>
<?php wp_print_scripts('plairsoft-popup'); ?>
</body></html>
        <?php
        exit;
    }

    // ─────────────────────────────────────────────
    //  Logout
    // ─────────────────────────────────────────────
    public static function logout(): void {
        $uid = self::cookie_uid();
        if ($uid) {
            delete_transient('plairsoft_user_' . $uid);
            delete_transient('plairsoft_mygames_' . $uid);
        }
        self::set_cookie(self::COOKIE, '', time() - HOUR_IN_SECONDS);
        self::set_cookie(self::FLAG_COOKIE, '', time() - HOUR_IN_SECONDS, false);
        self::$session = null;
    }

    public function ajax_logout(): void {
        // Sin sesión no hay nada que cerrar; con sesión, solo desde la propia web
        if (self::is_logged_in() && !self::verify_csrf()) {
            wp_send_json_error(['message' => __('La sesión ha caducado. Recarga la página.', 'plairsoft-integration')], 403);
        }
        self::logout();
        wp_send_json_success(['message' => __('Sesión cerrada.', 'plairsoft-integration')]);
    }

    // ─────────────────────────────────────────────
    //  Partidas del jugador
    // ─────────────────────────────────────────────
    /** Cliente de la API con la clave del campo, o null sin configurar. */
    private static function field_api(): ?Plairsoft_API {
        $key = (string) get_option('plairsoft_api_key', '');
        return ($key && get_option('plairsoft_field_id')) ? new Plairsoft_API($key) : null;
    }

    /**
     * De estas partidas, en cuáles está inscrito el jugador.
     *
     * La API no tiene «mis próximas partidas» (/api/users/{id}/games_history solo trae las ya
     * jugadas), así que se mira la lista de jugadores de cada ficha. Son las mismas fichas que
     * pinta la web, cacheadas por el plugin para todos los visitantes: no hay llamadas por jugador.
     */
    public static function inscribed_in(array $game_ids): array {
        $user_id = (string) (self::get_user()['id'] ?? '');
        $api     = self::field_api();
        if ($user_id === '' || !$api) return [];
        $field_id = (int) get_option('plairsoft_field_id');
        $mine = [];
        $game_ids = array_slice(array_unique(array_map('intval', $game_ids)), 0, 20);
        // Con la caché fría eran hasta 20 llamadas en fila (segundos de espera): van a la vez
        $api->prefetch_games($game_ids);
        foreach ($game_ids as $id) {
            $game = $api->get_game($field_id, $id);
            if (is_wp_error($game)) continue;
            foreach ($game['players'] ?? [] as $p) {
                if ((string) ($p['user']['id'] ?? '') === $user_id) {
                    $mine[] = $id;
                    break;
                }
            }
        }
        return $mine;
    }

    /**
     * Próximas partidas de este campo en las que está inscrito el jugador, y sus puestos en las
     * listas de espera (60 s por jugador). null si falla.
     *
     * @return array{games: list<array>, waitlist: list<array>}|null
     */
    public static function my_games(): ?array {
        $s   = self::session();
        $api = self::field_api();
        if (!$s || !$api) return null;
        $key = 'plairsoft_mygames_' . $s['uid'];
        $cached = get_transient($key);
        if (is_array($cached)) return $cached;

        $list = $api->get_games((int) get_option('plairsoft_field_id'), ['limit' => 10, 'offset' => 0]);
        if (is_wp_error($list)) return null;
        $upcoming = array_filter($list['data'] ?? $list, fn($g) => is_array($g) && (int) ($g['status'] ?? 0) === 0);
        $mine = self::inscribed_in(array_column($upcoming, 'id'));

        $games = [];
        foreach ($upcoming as $g) {
            if (!in_array((int) $g['id'], $mine, true)) continue;
            $games[] = [
                'id'           => (int) $g['id'],
                'name'         => (string) ($g['name'] ?? ''),
                'startAt'      => !empty($g['startAt']) ? gmdate('c', strtotime($g['startAt'])) : '',
                'when'         => plairsoft_when($g['startAt'] ?? null, null, $g),
                'playersCount' => (int) ($g['playersCount'] ?? 0),
                'maxPlayers'   => (int) ($g['maxPlayers'] ?? 0),
                'price'        => (float) ($g['price'] ?? 0),
                'currency'     => plairsoft_currency($g),
                'url'          => Plairsoft_Pages::get_game_detail_url((int) $g['id'], (string) ($g['slug'] ?? '')),
            ];
        }
        $games = ['games' => $games, 'waitlist' => self::my_waitlist($api)];
        set_transient($key, $games, MINUTE_IN_SECONDS);
        return $games;
    }

    /**
     * Puestos del jugador en las listas de espera de este campo (`GET /api/me/lista-de-espera`; el
     * backend solo devuelve los del campo de esta web). [] si no tiene o la API no lo permite aún.
     */
    private static function my_waitlist(Plairsoft_API $api): array {
        $token = self::get_access_token();
        if (!$token) return [];
        $response = wp_remote_get(self::api_base() . '/api/me/lista-de-espera', [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
            'timeout' => 6,
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return [];
        $body     = json_decode(wp_remote_retrieve_body($response), true);
        $field_id = (int) get_option('plairsoft_field_id');
        $out      = [];
        foreach ((array) ($body['puestos'] ?? []) as $p) {
            $g = is_array($p['partida'] ?? null) ? $p['partida'] : null;
            if (!$g || empty($g['id']) || (int) ($g['field']['id'] ?? $field_id) !== $field_id) continue;
            $game  = $api->get_game($field_id, (int) $g['id']);
            $slug  = is_wp_error($game) ? '' : (string) ($game['slug'] ?? '');
            $tz    = plairsoft_game_timezone(is_wp_error($game) ? $g : $game);
            $held  = !empty($p['plazaGuardadaHasta']) && strtotime((string) $p['plazaGuardadaHasta']) > time();
            $out[] = [
                'id'       => (int) $g['id'],
                'name'     => (string) ($g['name'] ?? ''),
                'when'     => plairsoft_when($g['startAt'] ?? null, null, $tz),
                'position' => (int) ($p['posicion'] ?? 0),
                // Plaza guardada: hasta cuándo, en la hora del campo
                'heldUntil' => $held ? plairsoft_short_datetime((string) $p['plazaGuardadaHasta'], $tz) : '',
                'url'      => Plairsoft_Pages::get_game_detail_url((int) $g['id'], $slug),
            ];
        }
        return $out;
    }

    /** Tras inscribirse o darse de baja, la lista del jugador ha cambiado. */
    public static function forget_my_games(): void {
        $uid = self::cookie_uid();
        if ($uid) delete_transient('plairsoft_mygames_' . $uid);
    }

    public function ajax_my_games(): void {
        self::require_session();
        $mine = self::my_games();
        if ($mine === null) {
            wp_send_json_error(['message' => __('No se pudieron cargar las partidas.', 'plairsoft-integration')]);
        }
        // Una copia de antes de la 1.6.0 en caché era la lista de partidas a secas
        $games = isset($mine['games']) ? (array) $mine['games'] : $mine;
        wp_send_json_success(['games' => array_slice($games, 0, 10), 'waitlist' => array_slice((array) ($mine['waitlist'] ?? []), 0, 10)]);
    }

    // ─────────────────────────────────────────────
    //  Scripts
    // ─────────────────────────────────────────────

    /** Datos del JS del calendario y la ficha (lo llama Plairsoft_Integration::load_public_assets). */
    public static function localize_public(): void {
        $current_url = Plairsoft_Pages::current_game_id() || !is_singular() ? self::current_url() : (get_permalink() ?: self::current_url());

        wp_localize_script('plairsoft-public', 'plairsoftPublic', [
            'ajaxUrl'    => admin_url('admin-ajax.php'),
            'nonce'      => self::csrf_token(),
            'isLoggedIn' => self::is_logged_in(),
            'loginUrl'   => self::get_login_url($current_url),
            // Idioma y hora del campo para lo que pinta el JS (nunca la zona del navegador)
            'locale'     => plairsoft_js_locale(),
            'timezone'   => plairsoft_site_timezone()->getName(),
            // Nombres de los tipos de pago (plairsoft_payment_label), para la ventana de reserva
            // (los cortos, los mismos que la ficha: «Pago online», «Efectivo en el campo», «Tarjeta en el campo»)
            'payLabels'  => [0 => plairsoft_payment_label(0), 1 => plairsoft_payment_label(1), 2 => plairsoft_payment_label(2)],
            // Trazados de los iconos (los de plairsoft_icon()), para que el JS pinte los mismos
            'icons'      => plairsoft_icon_paths(),
            // Textos del JS en el idioma de la web (vacío en español: el JS ya los lleva)
            'i18n'       => (object) plairsoft_js_strings_public(),
        ]);
    }

    public function enqueue_global_assets(): void {
        Plairsoft_Integration::enqueue_tokens();
        wp_enqueue_style('plairsoft-header', PLAIRSOFT_PLUGIN_URL . 'public/css/plairsoft-header.css', ['plairsoft-tokens'], plairsoft_asset_ver('public/css/plairsoft-header.css'));
        wp_enqueue_script('plairsoft-header', PLAIRSOFT_PLUGIN_URL . 'public/js/plairsoft-header.js', [], plairsoft_asset_ver('public/js/plairsoft-header.js'), true);

        wp_localize_script('plairsoft-header', 'plairsoftHeader', [
            'ajaxUrl'     => admin_url('admin-ajax.php'),
            'nonce'       => self::csrf_token(),
            'isLoggedIn'  => self::is_logged_in(),
            'loginUrl'    => self::get_login_url(self::current_url()),
            'calendarUrl' => Plairsoft_Pages::get_calendar_url(),
            'gameUrl'     => Plairsoft_Pages::get_game_detail_base_url(),
            'locale'      => plairsoft_js_locale(),
            'i18n'        => (object) plairsoft_js_strings_header(),
        ]);
    }

    // ─────────────────────────────────────────────
    //  Menú de sesión en la navegación
    // ─────────────────────────────────────────────
    public function inject_nav_menu(string $items, object $args): string {
        static $injected = false;
        if ($injected) return $items;
        // Temas que pintan [plairsoft_user_menu] por su cuenta pueden apagarlo
        if (!apply_filters('plairsoft_inject_nav_menu', true, $args)) return $items;
        // Sin cliente OAuth no hay login posible: no se ofrece
        if (!self::client_id()) return $items;
        $injected = true;

        $user = self::get_user();

        if ($user) {
            $name     = esc_html($user['username'] ?: $user['name'] ?: __('Jugador', 'plairsoft-integration'));
            $initials = esc_html(mb_strtoupper(mb_substr($user['username'] ?: $user['name'] ?: __('Jugador', 'plairsoft-integration'), 0, 2)));
            $avatar   = !empty($user['avatar']) && is_string($user['avatar'])
                ? '<img src="' . esc_url($user['avatar']) . '" alt="" class="plairsoft-nav__avatar-img" />'
                : '<span class="plairsoft-nav__avatar-initials">' . $initials . '</span>';

            $items .= '<li class="menu-item plairsoft-nav__item">';
            $items .= '<button type="button" class="plairsoft-nav__profile-btn" id="plairsoft-nav-toggle" aria-expanded="false">';
            $items .= '<span class="plairsoft-nav__avatar">' . $avatar . '</span>';
            $items .= '<span class="plairsoft-nav__name">' . $name . '</span>';
            $items .= '<svg class="plairsoft-nav__chevron" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>';
            $items .= '</button>';
            $items .= '<div class="plairsoft-nav__dropdown" id="plairsoft-nav-dropdown">';
            $items .= '<div class="plairsoft-nav__dropdown-header">';
            $items .= '<span class="plairsoft-nav__avatar plairsoft-nav__avatar--lg">' . $avatar . '</span>';
            $items .= '<div><strong>' . $name . '</strong>';
            if (!empty($user['email'])) $items .= '<br><span class="plairsoft-nav__email">' . esc_html($user['email']) . '</span>';
            $items .= '</div></div>';
            $items .= '<div class="plairsoft-nav__dropdown-divider"></div>';
            $items .= '<a href="#" class="plairsoft-nav__dropdown-item" id="plairsoft-nav-my-games">';
            $items .= '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>';
            $items .= esc_html__('Mis partidas', 'plairsoft-integration') . '</a>';
            $items .= '<div class="plairsoft-nav__dropdown-divider"></div>';
            $items .= '<button type="button" class="plairsoft-nav__dropdown-item plairsoft-nav__dropdown-item--logout" id="plairsoft-nav-logout">';
            $items .= '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>';
            $items .= esc_html__('Cerrar sesión', 'plairsoft-integration') . '</button>';
            $items .= '</div></li>';
        } else {
            $items .= '<li class="menu-item plairsoft-nav__item">';
            $items .= '<button type="button" class="plairsoft-nav__login-btn" onclick="plairsoftHeaderLogin()">';
            $items .= '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>';
            $items .= esc_html__('Iniciar sesión', 'plairsoft-integration') . '</button>';
            $items .= '</li>';
        }

        return $items;
    }

    public function render_login_popup_container(): void {
        if (!self::is_logged_in()) return;
        ?>
        <div class="plairsoft-modal-overlay" id="plairsoft-games-modal" style="display:none">
            <div class="plairsoft-modal" role="dialog" aria-modal="true" aria-labelledby="plairsoft-games-title">
                <div class="plairsoft-modal__header">
                    <h3 id="plairsoft-games-title"><?php esc_html_e('Mis partidas', 'plairsoft-integration'); ?></h3>
                    <button type="button" class="plairsoft-modal__close" aria-label="<?php esc_attr_e('Cerrar', 'plairsoft-integration'); ?>" onclick="document.getElementById('plairsoft-games-modal').style.display='none'"><?php plairsoft_the_icon('x', 20); ?></button>
                </div>
                <div class="plairsoft-modal__body" id="plairsoft-games-list">
                    <div class="plairsoft-modal__loading"><?php esc_html_e('Cargando partidas...', 'plairsoft-integration'); ?></div>
                </div>
            </div>
        </div>
        <?php
    }
}
