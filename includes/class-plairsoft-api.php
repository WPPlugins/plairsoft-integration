<?php
if (!defined('ABSPATH')) exit;

/**
 * Cliente de la API de Plairsoft con la API key del campo (solo lectura: el backend solo
 * deja a la clave el campo, sus partidas y la ficha de cada una).
 *
 * - Caché: partidas 60 s, campo 1 h. La ficha de una partida se invalida sola al reservar
 *   o abandonar (forget_game); los listados, por generación (Plairsoft_Cache::bump_games).
 * - Una copia de 24 h de cada respuesta buena se sirve si la API cae, rechaza la clave
 *   (401/403) o limita (429): la web del campo no se queda en blanco. El admin se entera
 *   por Plairsoft_Health.
 * - Los 404 y 403 se recuerdan 5 min: un bot recorriendo ids no gasta el cupo de la clave
 *   (60 peticiones por minuto en el backend).
 * - Una misma petición no repite llamada (redirección, SEO y shortcode piden la misma ficha).
 */
class Plairsoft_API {

    const TTL_NEGATIVE = 5 * MINUTE_IN_SECONDS;

    /** Respuestas ya obtenidas en esta petición PHP. */
    private static array $memo = [];

    private string $api_key;
    private string $base_url;

    public function __construct(string $api_key) {
        $this->api_key = $api_key;
        $this->base_url = rtrim(PLAIRSOFT_API_BASE, '/');
    }

    /** GET /api/fields/{fieldId} */
    public function get_field(int $field_id): array|WP_Error {
        return $this->get("/api/fields/{$field_id}");
    }

    /** GET /api/fields/{fieldId}/games */
    public function get_games(int $field_id, array $params = []): array|WP_Error {
        $query = !empty($params) ? '?' . http_build_query($params) : '';
        return $this->get("/api/fields/{$field_id}/games{$query}");
    }

    /** GET /api/games/{gameId} */
    public function get_game(int $field_id, int $game_id): array|WP_Error {
        return $this->get("/api/games/{$game_id}");
    }

    /** Claves de caché de una ruta (la ficha de una partida no lleva generación: se invalida sola). */
    private function keys(string $path): array {
        $is_list = (bool) preg_match('#^/api/fields/\d+/games#', $path);
        $gen = $is_list ? '|' . Plairsoft_Cache::games_gen() : '';
        $base = $this->base_url . $path . $this->api_key;
        return [
            'fresh' => 'api_' . md5($base . $gen),
            'stale' => 'stale_' . md5($base),
            'neg'   => 'neg_' . md5($base),
        ];
    }

    /** Tras reservar o abandonar: la ficha de esa partida (plazas, jugadores) ya no vale. */
    public static function forget_game(int $game_id): void {
        $key = (string) get_option('plairsoft_api_key', '');
        if ($key === '') return;
        $api  = new self($key);
        $keys = $api->keys("/api/games/{$game_id}");
        Plairsoft_Cache::delete($keys['fresh']);
        Plairsoft_Cache::delete($keys['neg']);
        unset(self::$memo[$keys['fresh']]);
    }

    private function get(string $path): array|WP_Error {
        $known = $this->lookup($path);
        if ($known !== null) return $known;

        return $this->store($path, $this->request($path));
    }

    /** Lo que ya se sabe de una ruta sin llamar a la API (memo, caché, error reciente, caída), o null. */
    private function lookup(string $path): array|WP_Error|null {
        $is_field = (bool) preg_match('#^/api/fields/\d+$#', $path);
        $ttl  = (int) apply_filters('plairsoft_cache_ttl', $is_field ? Plairsoft_Cache::TTL_FIELD : Plairsoft_Cache::TTL_GAMES, $path);
        $keys = $this->keys($path);

        if (array_key_exists($keys['fresh'], self::$memo)) {
            return self::$memo[$keys['fresh']];
        }

        if ($ttl > 0) {
            $cached = Plairsoft_Cache::get($keys['fresh']);
            if (is_array($cached)) return self::$memo[$keys['fresh']] = $cached;
        }

        // Error reciente (partida que no existe, de otro campo, clave rechazada): no se repite la llamada
        $neg = Plairsoft_Cache::get($keys['neg']);
        if (is_array($neg) && isset($neg['code'])) {
            return self::$memo[$keys['fresh']] = $this->fallback($keys, new WP_Error($neg['code'], $neg['message'] ?? ''));
        }

        // API caída hace nada: no se reintenta en cada visita
        if (Plairsoft_Cache::get('down_' . md5($this->base_url))) {
            return self::$memo[$keys['fresh']] = $this->fallback($keys, self::error('plairsoft_unavailable'));
        }
        return null;
    }

    /** Guarda la respuesta de la API (o el error) y devuelve lo que se sirve. */
    private function store(string $path, array|WP_Error $result): array|WP_Error {
        // Un 200 con otra forma (la API cambió algo) no pisa la copia buena: se trata como un
        // fallo, el admin ve el aviso y la web sigue con lo último que entendía.
        if (!is_wp_error($result) && !self::looks_right($path, $result)) {
            $result = self::error('plairsoft_unexpected');
        }
        $is_field = (bool) preg_match('#^/api/fields/\d+$#', $path);
        $ttl  = (int) apply_filters('plairsoft_cache_ttl', $is_field ? Plairsoft_Cache::TTL_FIELD : Plairsoft_Cache::TTL_GAMES, $path);
        $keys = $this->keys($path);
        $down_key = 'down_' . md5($this->base_url);

        if (!is_wp_error($result)) {
            if ($ttl > 0) Plairsoft_Cache::set($keys['fresh'], $result, $ttl);
            Plairsoft_Cache::set($keys['stale'], $result, Plairsoft_Cache::TTL_STALE);
            Plairsoft_Health::ok();
            return self::$memo[$keys['fresh']] = $result;
        }

        $code = $result->get_error_code();
        if ($code !== 'plairsoft_not_found') {
            Plairsoft_Health::error($code, $result->get_error_message(), $path);
        }
        if (in_array($code, ['plairsoft_unavailable', 'http_request_failed', 'plairsoft_rate_limited'], true)) {
            Plairsoft_Cache::set($down_key, 1, $code === 'plairsoft_rate_limited' ? MINUTE_IN_SECONDS : Plairsoft_Cache::TTL_DOWN);
        } elseif (in_array($code, ['plairsoft_not_found', 'plairsoft_forbidden', 'plairsoft_unauthorized'], true)) {
            Plairsoft_Cache::set($keys['neg'], ['code' => $code, 'message' => $result->get_error_message()], self::TTL_NEGATIVE);
        }
        return self::$memo[$keys['fresh']] = $this->fallback($keys, $result);
    }

    /**
     * Fichas de varias partidas de una vez: las que no están en caché se piden en paralelo y
     * quedan guardadas, así que los get_game() siguientes no llaman a la API. Si la librería
     * de WordPress para peticiones múltiples no está, no hace nada (get_game las pedirá una a una).
     */
    public function prefetch_games(array $game_ids): void {
        $paths = [];
        foreach ($game_ids as $id) {
            $path = '/api/games/' . (int) $id;
            if ($this->lookup($path) === null) $paths[] = $path;
        }
        if (count($paths) < 2) return;
        $requests = class_exists('\WpOrg\Requests\Requests') ? '\WpOrg\Requests\Requests' : (class_exists('\Requests') ? '\Requests' : null);
        if (!$requests) return;

        $batch = [];
        foreach ($paths as $path) {
            $batch[$path] = [
                'url'     => $this->base_url . $path,
                // Requests::request_multiple no pasa por http_request_args: las cabeceras de la web, a mano
                'headers' => ['Authorization' => 'Bearer ' . $this->api_key, 'Accept' => 'application/json'] + Plairsoft_Site_Info::headers(),
                'type'    => 'GET',
            ];
        }
        try {
            $responses = $requests::request_multiple($batch, [
                'timeout'          => (int) apply_filters('plairsoft_api_timeout', 5, '/api/games'),
                'connect_timeout'  => (int) apply_filters('plairsoft_api_timeout', 5, '/api/games'),
                'redirects'        => 3,
                'verify'           => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
                'useragent'        => 'WordPress/' . get_bloginfo('version') . '; ' . home_url('/'),
            ]);
        } catch (\Throwable $e) {
            return;
        }
        foreach ($responses as $path => $r) {
            $response = is_object($r) && isset($r->status_code)
                ? ['response' => ['code' => (int) $r->status_code, 'message' => ''], 'body' => (string) $r->body, 'headers' => []]
                : new WP_Error('http_request_failed', is_object($r) && method_exists($r, 'getMessage') ? $r->getMessage() : '');
            $this->store((string) $path, $this->parse_response($response));
        }
    }

    /**
     * ¿Tiene la respuesta lo mínimo que el plugin necesita para pintar algo? Campo: id y nombre.
     * Partida: id, nombre y fecha. Listado: una lista de partidas con id y fecha (vacía vale).
     * El contrato completo está en el backend (ContratoDelPlugin, docs/integration-api.md).
     */
    private static function looks_right(string $path, array $data): bool {
        $game_ok = static fn ($g) => is_array($g) && is_int($g['id'] ?? null) && is_string($g['startAt'] ?? null);
        if (preg_match('#^/api/fields/\d+$#', $path)) {
            return is_int($data['id'] ?? null) && is_string($data['name'] ?? null);
        }
        if (preg_match('#^/api/fields/\d+/games#', $path)) {
            $games = array_key_exists('data', $data) ? $data['data'] : $data;
            if (!is_array($games) || $games !== array_values($games)) return false; // una lista (PHP 8.0: sin array_is_list)
            foreach ($games as $game) {
                if (!$game_ok($game)) return false;
            }
            return true;
        }
        if (preg_match('#^/api/games/\d+$#', $path)) {
            return $game_ok($data) && is_string($data['name'] ?? null);
        }
        return true;
    }

    /** La última copia buena si la hay (salvo que la partida no exista); si no, el error. */
    private function fallback(array $keys, WP_Error $error): array|WP_Error {
        if ($error->get_error_code() === 'plairsoft_not_found') return $error;
        $stale = Plairsoft_Cache::get($keys['stale']);
        return is_array($stale) ? $stale : $error;
    }

    private function request(string $path): array|WP_Error {
        // Timeout corto: la página espera esta llamada
        $response = wp_remote_get($this->base_url . $path, [
            'timeout'     => (int) apply_filters('plairsoft_api_timeout', 5, $path),
            'redirection' => 3,
            'headers'     => [
                'Authorization' => 'Bearer ' . $this->api_key,
                'Accept'        => 'application/json',
            ],
        ]);

        return $this->parse_response($response);
    }

    /** Errores con texto propio: el de la API no se enseña a los visitantes. */
    private static function error(string $code): WP_Error {
        $messages = [
            'plairsoft_unauthorized' => __('La web no puede conectar con Plairsoft: la API key no es válida o se ha revocado.', 'plairsoft-integration'),
            'plairsoft_forbidden'    => __('Esta partida no pertenece al campo de esta web.', 'plairsoft-integration'),
            'plairsoft_not_found'    => __('Esta partida no existe o ya no está disponible.', 'plairsoft-integration'),
            'plairsoft_rate_limited' => __('Plairsoft está recibiendo demasiadas peticiones de esta web. Inténtalo en un minuto.', 'plairsoft-integration'),
            'plairsoft_unavailable'  => __('Plairsoft no responde ahora mismo. Inténtalo en unos minutos.', 'plairsoft-integration'),
            'plairsoft_json_error'   => __('Respuesta inválida de Plairsoft.', 'plairsoft-integration'),
            'plairsoft_unexpected'   => __('Plairsoft ha contestado con un formato que esta versión del plugin no entiende. Actualiza el plugin; mientras tanto la web enseña la última copia buena.', 'plairsoft-integration'),
            'plairsoft_api_error'    => __('No se han podido cargar las partidas ahora mismo.', 'plairsoft-integration'),
        ];
        return new WP_Error($code, $messages[$code] ?? $messages['plairsoft_api_error']);
    }

    private function parse_response(array|WP_Error $response): array|WP_Error {
        if (is_wp_error($response)) {
            return new WP_Error('http_request_failed', self::error('plairsoft_unavailable')->get_error_message());
        }

        $code = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code === 401) return self::error('plairsoft_unauthorized');
        if ($code === 403) return self::error('plairsoft_forbidden');
        if ($code === 404) return self::error('plairsoft_not_found');
        if ($code === 429) return self::error('plairsoft_rate_limited');
        if ($code >= 500)  return self::error('plairsoft_unavailable');
        if ($code < 200 || $code >= 300) return self::error('plairsoft_api_error');
        if (!is_array($data)) return self::error('plairsoft_json_error');

        return $data;
    }

    /**
     * Comprueba una API key y un id de campo contra la API, sin caché y sin guardar nada.
     * @return array{valid: bool, field_id: int|null, error: string|null}
     */
    public static function validate_key(string $api_key, int $field_id = 0): array {
        if ($api_key === '') {
            return ['valid' => false, 'field_id' => null, 'error' => __('La API Key no puede estar vacía.', 'plairsoft-integration')];
        }
        $field_id = $field_id ?: (int) get_option('plairsoft_field_id');
        if (!$field_id) {
            return ['valid' => false, 'field_id' => null, 'error' => __('Introduce primero el Field ID.', 'plairsoft-integration')];
        }

        $result = (new self($api_key))->request("/api/fields/{$field_id}");
        if (is_wp_error($result)) {
            $message = $result->get_error_code() === 'plairsoft_forbidden'
                ? __('La API key no es de este campo: revisa el Field ID.', 'plairsoft-integration')
                : $result->get_error_message();
            return ['valid' => false, 'field_id' => null, 'error' => $message];
        }

        return ['valid' => true, 'field_id' => $field_id, 'error' => null];
    }
}
