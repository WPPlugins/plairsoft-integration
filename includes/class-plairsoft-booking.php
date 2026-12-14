<?php
if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.Security.NonceVerification.Missing -- cada acción AJAX empieza por get_token() → Plairsoft_OAuth::require_session(), que exige el token CSRF atado a la sesión del jugador (el nonce de WordPress sería el mismo para todos los visitantes sin cuenta de WP).

/**
 * Handles all booking-related API calls using the user's OAuth token
 */
class Plairsoft_Booking {

    public function __construct() {
        // AJAX endpoints (logged in plairsoft users via cookie)
        $actions = [
            'can_pay', 'check_password', 'join_game', 'leave_game', 'create_payment', 'payment_status', 'get_game_booking_data',
            // 1.6.0: el precio de cada forma de pago y la lista de espera
            'get_price', 'join_waitlist', 'leave_waitlist', 'accept_spot',
        ];
        foreach ($actions as $action) {
            add_action('wp_ajax_plairsoft_' . $action, [$this, 'ajax_' . $action]);
            add_action('wp_ajax_nopriv_plairsoft_' . $action, [$this, 'ajax_' . $action]);
        }
    }

    /** Token del jugador; corta la petición sin sesión o sin token CSRF válido. */
    private function get_token(): string {
        return Plairsoft_OAuth::require_session();
    }

    /**
     * Código de error de la API (`full`, `duplicated_player`…) o ''. Nunca el mensaje entero:
     * la API de dev devuelve trazas con rutas del servidor y eso no se enseña a un jugador.
     */
    private static function error_code($data): string {
        foreach (['code', 'error', 'message', 'detail'] as $k) {
            $v = is_array($data) ? ($data[$k] ?? '') : '';
            if (is_string($v) && preg_match('/^([a-z][a-z0-9_]{2,60})\b/', trim($v), $m)) return $m[1];
        }
        return '';
    }

    /**
     * El backend ya no acepta el token de esta web (desde oct-2026 lo mira en cada petición):
     * - `client_revoked`: Plairsoft ha desactivado el cliente OAuth de esta web. La sesión no
     *   sirve y volver a iniciarla tampoco, así que no se ofrece el login.
     * - `game_not_in_client_field`: la partida es de otro campo; el token de esta web solo vale
     *   para las partidas de su campo.
     */
    private static function stop_if_token_rejected($data): void {
        $code = self::error_code($data);
        if ($code === 'client_revoked') {
            Plairsoft_OAuth::logout();
            wp_send_json_error(['message' => __('La conexión de esta web con Plairsoft está desactivada. Puedes inscribirte desde la app o la web de Plairsoft, o escribir al campo.', 'plairsoft-integration'), 'code' => $code]);
        }
        if ($code === 'game_not_in_client_field') {
            wp_send_json_error(['message' => __('Esta partida no es de este campo. Búscala en Plairsoft para inscribirte.', 'plairsoft-integration'), 'code' => $code]);
        }
        // Una ruta que el backend aún no abre a las webs (la lista de espera, antes de oct-2026)
        if ($code === 'insufficient_scope') {
            wp_send_json_error(['message' => __('Esto todavía no se puede hacer desde esta web. Hazlo desde la app de Plairsoft.', 'plairsoft-integration'), 'code' => $code]);
        }
    }

    /** Mensaje de los códigos que pueden salir de varias llamadas (inscribirse, la lista de espera, pagar). */
    private static function common_message(string $code): ?string {
        $messages = [
            'full'                => __('La partida ya no tiene plazas disponibles.', 'plairsoft-integration'),
            'game_full'           => __('La partida ya no tiene plazas disponibles.', 'plairsoft-integration'),
            'in_other_game'       => __('Tienes otra partida en ese horario.', 'plairsoft-integration'),
            'game_cancelled'      => __('Esta partida se ha cancelado.', 'plairsoft-integration'),
            'game_ended'          => __('Esta partida ya ha terminado.', 'plairsoft-integration'),
            'game_started'        => __('La partida ya ha empezado.', 'plairsoft-integration'),
            'game_not_found'      => __('Esta partida ya no existe.', 'plairsoft-integration'),
            'sign_up_closed'      => __('Las inscripciones de esta partida ya están cerradas.', 'plairsoft-integration'),
            'banned_from_game'    => __('No puedes inscribirte en esta partida.', 'plairsoft-integration'),
            'banned_from_field'   => __('No puedes inscribirte en las partidas de este campo.', 'plairsoft-integration'),
            'duplicated_player'   => __('Ya estás inscrito en esta partida.', 'plairsoft-integration'),
            'not_available_role'  => __('Ese rol ya no está disponible. Elige otro.', 'plairsoft-integration'),
            'invalid_team'        => __('Ese equipo ya no está en esta partida. Elige otro.', 'plairsoft-integration'),
            'invalid_payment_type' => __('Esa forma de pago ya no está en esta partida. Elige otra.', 'plairsoft-integration'),
        ];
        return $messages[$code] ?? null;
    }

    /**
     * 409 `product_sold_out` (backend desde oct-2026, games.md §11.25): uno o más extras pedidos
     * se han quedado sin unidades y la reserva se rechaza entera, sin cobrar ni inscribir. Corta
     * con el aviso de cuáles y la lista `sold_out` (`[{id, name}]`, el id es el del producto del
     * campo) para que la reserva los quite de la selección y vuelva a los extras.
     */
    private static function stop_if_sold_out($data, string $code): void {
        if ($code !== 'product_sold_out') return;
        $sold_out = [];
        foreach ((array) ($data['data']['products'] ?? []) as $p) {
            $id = absint(is_array($p) ? ($p['id'] ?? 0) : 0);
            if ($id) $sold_out[] = ['id' => $id, 'name' => trim(sanitize_text_field((string) ($p['name'] ?? '')))];
        }
        $names = array_values(array_filter(array_column($sold_out, 'name')));
        if ($names) {
            $msg = sprintf(
                /* translators: %s: nombre del extra agotado, o lista de nombres separados por comas */
                _n('Ya no quedan unidades de este extra: %s. Lo hemos quitado de tu reserva; revisa los extras y vuelve a confirmar.', 'Ya no quedan unidades de estos extras: %s. Los hemos quitado de tu reserva; revisa los extras y vuelve a confirmar.', count($names), 'plairsoft-integration'),
                implode(', ', $names)
            );
        } else {
            $msg = __('Se ha agotado uno de los extras elegidos. Revisa los extras y vuelve a confirmar.', 'plairsoft-integration');
        }
        wp_send_json_error(['message' => $msg, 'code' => $code, 'sold_out' => $sold_out]);
    }

    /** La partida cambió (plazas, jugadores): fuera su caché y la lista del jugador. */
    private function game_changed(int $game_id): void {
        Plairsoft_API::forget_game($game_id);
        Plairsoft_Cache::bump_games();
        Plairsoft_OAuth::forget_my_games();
    }

    private function get_user_profile_data(string $token): array {
        $response = wp_remote_get(rtrim(PLAIRSOFT_API_BASE, '/') . '/api/users/me', [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
            'timeout' => 8,
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return [];
        $user = json_decode(wp_remote_retrieve_body($response), true) ?? [];
        return [
            'identifierDocument' => $user['identifierDocument'] ?? '',
            'address'            => $user['address'] ?? '',
            'birthdate'          => $user['birthdate'] ?? '',
        ];
    }

    private function api_get(string $path, string $token): array|WP_Error {
        $response = wp_remote_get(rtrim(PLAIRSOFT_API_BASE, '/') . $path, [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
            'timeout' => 10,
        ]);
        if (is_wp_error($response)) return $response;
        return json_decode(wp_remote_retrieve_body($response), true) ?? [];
    }

    private function api_delete(string $path, string $token): array {
        $response = wp_remote_request(rtrim(PLAIRSOFT_API_BASE, '/') . $path, [
            'method' => 'DELETE',
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'timeout' => 15,
        ]);
        if (is_wp_error($response)) return ['error' => $response->get_error_message()];
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true) ?? [];
        // La baja responde 200 también cuando NO se hace (`left: false`, con `status`
        // `leave_closed` o `refund_failed`): el cuerpo hay que leerlo.
        if ($code >= 200 && $code < 300) return ['success' => true] + (is_array($data) ? $data : []);
        return ['error' => $data['message'] ?? $data['detail'] ?? 'Error ' . $code, 'code' => (string) ($data['code'] ?? '')];
    }

    /**
     * La ficha de una partida vista por el jugador con sesión (su token): `joined` y su puesto en la
     * lista de espera (`estadoDeLaListaDeEspera.miPuesto`), que por la API key no salen. Sin caché:
     * el puesto y la plaza guardada cambian por minutos. null sin sesión o si la API no contesta;
     * la ficha se pinta entonces con lo público.
     */
    public static function player_game(int $game_id): ?array {
        if (!$game_id || !Plairsoft_OAuth::is_logged_in()) return null;
        $token = Plairsoft_OAuth::get_access_token();
        if (!$token) return null;
        $response = wp_remote_get(rtrim(PLAIRSOFT_API_BASE, '/') . "/api/games/{$game_id}", [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
            'timeout' => 6,
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return null;
        $game = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($game) && isset($game['id']) ? $game : null;
    }

    /**
     * Precio de la entrada con una forma de pago, visto por el jugador (`get_price`): null si falla.
     * Para la plaza guardada de la lista de espera, que se paga o se confirma con la forma de pago
     * que eligió al apuntarse.
     */
    public static function player_price(int $game_id, int $type): ?array {
        $token = Plairsoft_OAuth::get_access_token();
        if (!$token || !$game_id) return null;
        $response = wp_remote_get(rtrim(PLAIRSOFT_API_BASE, '/') . "/api/games/{$game_id}/get_price?paymentType={$type}", [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
            'timeout' => 6,
        ]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) return null;
        $price = json_decode(wp_remote_retrieve_body($response), true);
        return is_array($price) && isset($price['finalPrice']) ? $price : null;
    }

    // ─────────────────────────────────────────────
    //  Get game booking data (products, teams, roles, payment types, insurance)
    // ─────────────────────────────────────────────
    public function ajax_get_game_booking_data(): void {
        $token = $this->get_token();

        $game_id = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);

        // Get game detail with user token
        $game = $this->api_get("/api/games/{$game_id}", $token);
        if (is_wp_error($game)) wp_send_json_error(['message' => __('No se ha podido conectar con Plairsoft. Inténtalo de nuevo.', 'plairsoft-integration')]);

        // Also get game with API key for fields that might not come with user token
        $field_id = (int) get_option('plairsoft_field_id', 0);
        $api_key  = get_option('plairsoft_api_key', '');
        if ($api_key) {
            $api = new Plairsoft_API($api_key);
            $game_api = $api->get_game($field_id, $game_id);
            if (!is_wp_error($game_api)) {
                // Merge missing fields from API key response
                if (empty($game['paymentTypes']) && !empty($game_api['paymentTypes'])) $game['paymentTypes'] = $game_api['paymentTypes'];
                if (empty($game['products']) && !empty($game_api['products'])) $game['products'] = $game_api['products'];
                if (empty($game['teams']) && !empty($game_api['teams'])) $game['teams'] = $game_api['teams'];
                if (empty($game['roles']) && !empty($game_api['roles'])) $game['roles'] = $game_api['roles'];
                if (!isset($game['isTeamSelectable']) && isset($game_api['isTeamSelectable'])) $game['isTeamSelectable'] = $game_api['isTeamSelectable'];
                // Zona y divisa del campo, por si la respuesta con el token del jugador no las trae
                foreach (['zonaHoraria', 'priceCurrency', 'priceMoney', 'field', 'country'] as $k) {
                    if (empty($game[$k]) && !empty($game_api[$k])) $game[$k] = $game_api[$k];
                }
            }
        }

        // Get field data for insurance info
        $field = [];
        if ($api_key && $field_id) {
            $api = new Plairsoft_API($api_key);
            $f = $api->get_field($field_id);
            if (!is_wp_error($f)) $field = $f;
        }

        // Huecos de cada rol: lo que queda según los inscritos (el backend lo impone al inscribir)
        $roles = [];
        foreach ((array) ($game['roles'] ?? []) as $role) {
            if (!is_array($role)) continue;
            $taken = 0;
            foreach ((array) ($game['players'] ?? []) as $p) {
                if (is_array($p) && (int) ($p['role']['id'] ?? 0) === (int) ($role['id'] ?? -1)) $taken++;
            }
            if (!empty($role['max'])) $role['available'] = isset($role['available']) ? (int) $role['available'] : max(0, (int) $role['max'] - $taken);
            $roles[] = $role;
        }

        wp_send_json_success([
            'products'         => $game['products'] ?? [],
            'teams'            => $game['teams'] ?? [],
            'roles'            => $roles,
            'paymentTypes'     => $game['paymentTypes'] ?? [],
            'hasPassword'      => !empty($game['hasPassword']),
            'isTeamSelectable' => !empty($game['isTeamSelectable']),
            'maxPlayers'       => (int) ($game['maxPlayers'] ?? 0),
            'playersCount'     => (int) ($game['playersCount'] ?? 0),
            'price'            => (float) ($game['price'] ?? 0),
            'basePrice'        => (float) ($game['price'] ?? 0),
            'offerPercentage'  => (float) ($game['offerPercentage'] ?? 0),
            'finalPrice'       => $game['finalPrice'] ?? null,
            'prePaymentHourLimit' => isset($game['prePaymentHourLimit']) ? (int) $game['prePaymentHourLimit'] : null,
            'startAt'          => $game['startAt'] ?? null,
            'endAt'            => $game['endAt'] ?? null,
            'when'             => plairsoft_when($game['startAt'] ?? null, $game['endAt'] ?? null, plairsoft_game_timezone($game, $field)),
            'priceCurrency'    => plairsoft_currency($game),
            'locale'           => plairsoft_js_locale(),
            'fieldName'        => $game['field']['name'] ?? ($field['name'] ?? ''),
            'insurance'        => $field['insurance'] ?? null,
            // Documento del seguro según el país del campo (DNI, Cartão de Cidadão, cédula…)
            'idDocument'       => plairsoft_id_document(plairsoft_country_code($field ?: plairsoft_site_field())),
            'refundHours'      => (int) ($field['refundHours'] ?? 72),
            'refundPercentage' => (int) ($field['refundPercentage'] ?? 100),
            // DNI, dirección y fecha de nacimiento del perfil: solo si la partida pide seguro
            'userData'         => !empty($field['insurance']) ? $this->get_user_profile_data($token) : null,
            // canJoin checks
            'isUpcoming'       => !empty($game['startAt']) && strtotime($game['startAt']) > time(),
            // Llena para el público: también con sitio si hay gente en la lista de espera
            'isFull'           => plairsoft_is_full($game),
            'isSignUpClosed'   => !empty($game['isSignUpClosed']),
            'joined'           => !empty($game['joined']),
            'hasAvailablePayments' => !empty(array_filter((array) ($game['paymentTypes'] ?? []), static fn($p) => is_array($p) && ($p['isEnabled'] ?? true) !== false)),
            // La lista de espera, con el puesto del jugador (la ficha con su token lo trae)
            'waitlist'         => plairsoft_waitlist($game),
            'isPhotoPermission' => !empty($field['isPhotoPermission']),
        ]);
    }

    // ─────────────────────────────────────────────
    //  Precio con una forma de pago (como la app)
    // ─────────────────────────────────────────────
    /**
     * El precio de la entrada que cobra el backend con esa forma de pago (`get_price`): la oferta
     * anticipada solo cuenta pagando online y con antelación, y el descuento de socio solo para
     * quien lo es. Sin extras: esos se suman en la reserva.
     */
    public function ajax_get_price(): void {
        $token   = $this->get_token();
        $game_id = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);
        $type   = absint($_POST['payment_type'] ?? 0);
        $result = $this->api_get("/api/games/{$game_id}/get_price?paymentType={$type}", $token);
        if (is_wp_error($result) || !isset($result['finalPrice'])) {
            if (!is_wp_error($result)) self::stop_if_token_rejected($result);
            wp_send_json_error(['message' => __('No se ha podido calcular el precio.', 'plairsoft-integration')]);
        }
        $discounts = [];
        foreach ((array) ($result['discounts'] ?? []) as $d) {
            if (!is_array($d) || (float) ($d['discount'] ?? 0) <= 0) continue;
            $discounts[] = ['reason' => sanitize_key((string) ($d['reason'] ?? '')), 'amount' => (float) $d['discount']];
        }
        wp_send_json_success([
            'type'      => $type,
            'base'      => (float) ($result['basePrice'] ?? 0),
            'final'     => (float) $result['finalPrice'],
            'discounts' => $discounts,
        ]);
    }

    // ─────────────────────────────────────────────
    //  Can pay check
    // ─────────────────────────────────────────────
    public function ajax_can_pay(): void {
        $token = $this->get_token();

        $game_id = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);
        $result = $this->api_get("/api/games/{$game_id}/can_pay", $token);
        if (is_wp_error($result)) wp_send_json_error(['message' => __('No se ha podido conectar con Plairsoft. Inténtalo de nuevo.', 'plairsoft-integration')]);
        self::stop_if_token_rejected($result);

        if (!empty($result['error'])) {
            $error = self::error_code($result);
            // full, in_other_game, sign_up_closed y los vetos (banned_from_game / banned_from_field)
            wp_send_json_error(['message' => self::common_message($error) ?? __('Ahora mismo no puedes inscribirte en esta partida.', 'plairsoft-integration'), 'code' => $error]);
        }
        wp_send_json_success();
    }

    // ─────────────────────────────────────────────
    //  Check password
    // ─────────────────────────────────────────────
    public function ajax_check_password(): void {
        $token = $this->get_token();

        $game_id  = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);
        $password = sanitize_text_field(wp_unslash($_POST['password'] ?? ''));
        $result = $this->api_get("/api/games/{$game_id}/check_password?password=" . urlencode($password), $token);
        if (is_wp_error($result)) wp_send_json_error(['message' => __('No se ha podido conectar con Plairsoft. Inténtalo de nuevo.', 'plairsoft-integration')]);
        self::stop_if_token_rejected($result);

        if (!empty($result['result'])) {
            wp_send_json_success();
        } else {
            wp_send_json_error(['message' => __('Contraseña incorrecta.', 'plairsoft-integration')]);
        }
    }

    // ─────────────────────────────────────────────
    //  Join game (the main booking endpoint)
    // ─────────────────────────────────────────────
    public function ajax_join_game(): void {
        $token = $this->get_token();

        $game_id = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);

        // Vuelta de Stripe: solo se inscribe si Plairsoft tiene el pago. Si Stripe no contesta
        // (null) se sigue, como hace el backend: mejor una inscripción de más que dejar sin
        // plaza a quien sí ha pagado.
        if (!empty($_POST['paid_flow']) && $this->paid($game_id, $token) === false) {
            wp_send_json_error([
                'message' => __('Plairsoft no tiene constancia de tu pago, así que no te hemos inscrito. Si te han cobrado, escribe al campo; si no, vuelve a intentarlo.', 'plairsoft-integration'),
                'code'    => 'not_paid',
            ]);
        }

        $response = $this->post_join_form("/api/games/{$game_id}/players", $token);
        if (is_wp_error($response)) {
            wp_send_json_error(['message' => __('No se ha podido conectar con Plairsoft. Inténtalo de nuevo.', 'plairsoft-integration')]);
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true) ?? [];

        if ($code >= 200 && $code < 300) {
            $this->game_changed($game_id);
            // Con tarjeta ya se ha cobrado antes de llegar aquí (ver plairsoft-booking.js)
            wp_send_json_success([
                'message' => __('¡Te has inscrito correctamente!', 'plairsoft-integration'),
                'player' => $data,
            ]);
        }

        // Parse error
        self::stop_if_token_rejected($data);
        $error_key = self::error_code($data);
        self::stop_if_sold_out($data, $error_key);
        $error_messages = [
            // Solo si el backend exige el pago antes de inscribir (PAYMENT_VERIFICATION_ENFORCED)
            'payment_required'   => __('Esta plaza hay que pagarla online antes de inscribirte.', 'plairsoft-integration'),
            // La plaza guardada de la lista de espera se ha gastado entre medias (raro)
            'waitlist_spot_gone' => __('Ya no tienes esta plaza guardada: se acabó el plazo o ha pasado al siguiente de la lista.', 'plairsoft-integration'),
        ];
        $msg = $error_messages[$error_key] ?? self::common_message($error_key) ?? __('No se pudo completar la reserva. Revisa tus datos e inténtalo de nuevo.', 'plairsoft-integration');
        wp_send_json_error(['message' => $msg, 'code' => $error_key]);
    }

    /**
     * Los datos de la inscripción tal y como los manda la reserva (forma de pago, extras, equipo,
     * rol y seguro), saneados, y la firma del seguro si viene. Los usan la inscripción y la lista
     * de espera, que pide lo mismo para que, cuando al jugador le toque, no haya que preguntarle nada.
     *
     * @return array{0: array<string, string>, 1: ?array} cuerpo y fichero de la firma
     */
    private static function join_form(): array {
        $body = [
            'paymentType' => sanitize_text_field(wp_unslash($_POST['paymentType'] ?? '')),
            'productIds'  => sanitize_text_field(wp_unslash($_POST['productIds'] ?? '[]')),
        ];

        if (!empty($_POST['gameTeam'])) $body['gameTeam'] = sanitize_text_field(wp_unslash($_POST['gameTeam']));
        if (!empty($_POST['gameRole'])) $body['gameRole'] = sanitize_text_field(wp_unslash($_POST['gameRole']));

        // Insurance fields
        if (!empty($_POST['identifierDocument'])) $body['identifierDocument'] = sanitize_text_field(wp_unslash($_POST['identifierDocument']));
        if (!empty($_POST['address'])) $body['address'] = sanitize_text_field(wp_unslash($_POST['address']));
        if (!empty($_POST['birthdate'])) $body['birthdate'] = sanitize_text_field(wp_unslash($_POST['birthdate']));
        if (isset($_POST['saveUserData'])) $body['saveUserData'] = $_POST['saveUserData'] === 'true' ? 'true' : 'false';

        // Firma del seguro: un PNG pequeño subido de verdad
        $sign = $_FILES['sign'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- se valida justo debajo: subida real, < 1 MB y PNG
        if ($sign && (($sign['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($sign['tmp_name'])
            || (int) $sign['size'] > 1024 * 1024 || (@getimagesize($sign['tmp_name']) ?: [2 => 0])[2] !== IMAGETYPE_PNG)) {
            wp_send_json_error(['message' => __('La firma no es válida. Vuelve a firmar e inténtalo de nuevo.', 'plairsoft-integration')]);
        }
        return [$body, $sign ?: null];
    }

    /** POST de la inscripción (o de apuntarse a la lista de espera) con lo que manda la reserva. */
    private function post_join_form(string $path, string $token): array|WP_Error {
        [$body, $sign] = self::join_form();

        if ($sign) {
            // For file uploads, we need boundary-based multipart
            $boundary = wp_generate_password(24, false);
            $payload = '';
            foreach ($body as $k => $v) {
                $payload .= "--{$boundary}\r\n";
                $payload .= "Content-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
            }
            $file_content = file_get_contents($sign['tmp_name']);
            $payload .= "--{$boundary}\r\n";
            $payload .= "Content-Disposition: form-data; name=\"sign\"; filename=\"signature.png\"\r\n";
            $payload .= "Content-Type: image/png\r\n\r\n";
            $payload .= $file_content . "\r\n";
            $payload .= "--{$boundary}--\r\n";

            return wp_remote_post(rtrim(PLAIRSOFT_API_BASE, '/') . $path, [
                'headers' => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
                ],
                'body'    => $payload,
                'timeout' => 20,
            ]);
        }
        return wp_remote_post(rtrim(PLAIRSOFT_API_BASE, '/') . $path, [
            'headers' => ['Authorization' => 'Bearer ' . $token],
            'body'    => $body,
            'timeout' => 15,
        ]);
    }

    // ─────────────────────────────────────────────
    //  Lista de espera (partida llena)
    // ─────────────────────────────────────────────
    /**
     * Apuntarse a la lista de espera de una partida llena (`POST /api/games/{id}/lista-de-espera`).
     * Con los mismos datos que la inscripción y sin cobrar nada: cuando le toque, entra directo
     * (paga en el campo) o se le guarda la plaza para que la pague o la confirme.
     */
    public function ajax_join_waitlist(): void {
        $token   = $this->get_token();
        $game_id = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);

        $response = $this->post_join_form("/api/games/{$game_id}/lista-de-espera", $token);
        if (is_wp_error($response)) {
            wp_send_json_error(['message' => __('No se ha podido conectar con Plairsoft. Inténtalo de nuevo.', 'plairsoft-integration')]);
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true) ?? [];
        if ($code >= 200 && $code < 300) {
            $this->game_changed($game_id);
            wp_send_json_success(['waitlist' => plairsoft_waitlist(['estadoDeLaListaDeEspera' => $data])]);
        }

        self::stop_if_token_rejected($data);
        $error = self::error_code($data);
        $messages = [
            'not_full'          => __('Ya hay sitio en la partida: inscríbete directamente.', 'plairsoft-integration'),
            'already_waiting'   => __('Ya estás en la lista de espera de esta partida.', 'plairsoft-integration'),
            'waitlist_disabled' => __('Esta partida no tiene lista de espera.', 'plairsoft-integration'),
            'waitlist_closed'   => __('El campo ha cerrado la lista de espera: no admite a más gente.', 'plairsoft-integration'),
        ];
        wp_send_json_error([
            'message' => $messages[$error] ?? self::common_message($error) ?? __('No te hemos podido apuntar a la lista de espera. Inténtalo de nuevo.', 'plairsoft-integration'),
            'code'    => $error,
        ]);
    }

    /** Salir de la lista de espera, o renunciar a la plaza guardada: pasa al siguiente. */
    public function ajax_leave_waitlist(): void {
        $token   = $this->get_token();
        $game_id = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);

        $result = $this->api_delete("/api/games/{$game_id}/lista-de-espera", $token);
        self::stop_if_token_rejected($result);
        if (!empty($result['error'])) {
            wp_send_json_error(['message' => __('No se ha podido salir de la lista de espera. Inténtalo de nuevo.', 'plairsoft-integration')]);
        }
        $this->game_changed($game_id);
        wp_send_json_success(['message' => __('Has salido de la lista de espera.', 'plairsoft-integration')]);
    }

    /**
     * Confirmar la plaza guardada de quien paga en el campo (`POST /api/lista-de-espera/{id}/aceptar`).
     * Si algo de lo que pidió se ha acabado, el backend contesta 409 `product_sold_out` (con cuáles)
     * o 410 `not_available_role`, y la ficha le pregunta si la confirma sin ello: entonces se
     * vuelve a mandar con `productIds` sin los agotados o con `gameRole` a null.
     */
    public function ajax_accept_spot(): void {
        $token   = $this->get_token();
        $game_id = absint($_POST['game_id'] ?? 0);
        $spot_id = absint($_POST['spot_id'] ?? 0);
        if (!$game_id || !$spot_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);

        $body = [];
        if (isset($_POST['productIds'])) {
            $ids = json_decode(sanitize_text_field(wp_unslash((string) $_POST['productIds'])), true);
            $body['productIds'] = array_values(array_filter(array_map('absint', is_array($ids) ? $ids : [])));
        }
        if (!empty($_POST['without_role'])) $body['gameRole'] = null;

        $response = wp_remote_post(rtrim(PLAIRSOFT_API_BASE, '/') . "/api/lista-de-espera/{$spot_id}/aceptar", [
            'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
            'body'    => (string) wp_json_encode((object) $body),
            'timeout' => 20,
        ]);
        if (is_wp_error($response)) {
            wp_send_json_error(['message' => __('No se ha podido conectar con Plairsoft. Inténtalo de nuevo.', 'plairsoft-integration')]);
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true) ?? [];
        if ($code >= 200 && $code < 300) {
            $this->game_changed($game_id);
            wp_send_json_success(['message' => __('¡Estás dentro!', 'plairsoft-integration')]);
        }

        self::stop_if_token_rejected($data);
        $error = self::error_code($data);
        if ($error === 'product_sold_out') {
            $sold_out = [];
            foreach ((array) ($data['data']['products'] ?? []) as $p) {
                $id = absint(is_array($p) ? ($p['id'] ?? 0) : 0);
                if ($id) $sold_out[] = ['id' => $id, 'name' => trim(sanitize_text_field((string) ($p['name'] ?? '')))];
            }
            $names = implode(', ', array_filter(array_column($sold_out, 'name')));
            wp_send_json_error([
                'code'     => $error,
                'sold_out' => $sold_out,
                'message'  => $names !== ''
                    /* translators: %s: extras agotados, separados por comas */
                    ? sprintf(__('Ya no quedan unidades de: %s. ¿Confirmas tu plaza sin ello?', 'plairsoft-integration'), $names)
                    : __('Se ha agotado uno de los extras que elegiste. ¿Confirmas tu plaza sin él?', 'plairsoft-integration'),
            ]);
        }
        $messages = [
            'not_available_role' => __('El rol que elegiste ya no tiene hueco. ¿Confirmas tu plaza sin rol?', 'plairsoft-integration'),
            'not_waiting'        => __('Ya no tienes esa plaza: se acabó el plazo o ya no estás en la lista.', 'plairsoft-integration'),
            'payment_required'   => __('Esta plaza hay que pagarla con tarjeta.', 'plairsoft-integration'),
            'game_full'          => __('Ya no tienes esta plaza guardada: se acabó el plazo o ha pasado al siguiente de la lista.', 'plairsoft-integration'),
        ];
        wp_send_json_error([
            'message' => $messages[$error] ?? self::common_message($error) ?? __('No se ha podido confirmar la plaza. Inténtalo de nuevo.', 'plairsoft-integration'),
            'code'    => $error,
        ]);
    }

    // ─────────────────────────────────────────────
    //  Create payment (card redirect)
    // ─────────────────────────────────────────────
    public function ajax_create_payment(): void {
        $token = $this->get_token();

        $game_id  = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);
        // Ids de producto separados por comas, nada más
        $products = implode(',', array_filter(array_map('absint', explode(',', sanitize_text_field(wp_unslash((string) ($_POST['products'] ?? '')))))));
        $query = [];
        if ($products) $query['products'] = $products;

        // Stripe vuelve a esta misma página (el backend acepta el dominio porque es el de la
        // callback del cliente OAuth). Solo una URL de esta web y sin query: la añade el backend.
        $return = esc_url_raw(wp_unslash((string) ($_POST['return_url'] ?? '')));
        $home_host = wp_parse_url(home_url(), PHP_URL_HOST);
        if ($return !== '' && wp_parse_url($return, PHP_URL_HOST) === $home_host) {
            $return = strtok(strtok($return, '#'), '?');
            $query['origin'] = 'web';
            $query['return_url'] = $return;
        }
        $url = "/api/games/{$game_id}/create_payment" . ($query ? '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');

        $result = $this->api_get($url, $token);
        $payment_url = is_wp_error($result) ? '' : (string) ($result['url'] ?? '');
        if ($payment_url && wp_parse_url($payment_url, PHP_URL_SCHEME) === 'https' && wp_http_validate_url($payment_url)) {
            wp_send_json_success(['payment_url' => $payment_url]);
        }

        if (!is_wp_error($result)) self::stop_if_token_rejected($result);
        $error = is_wp_error($result) ? '' : self::error_code($result);
        if (!is_wp_error($result)) self::stop_if_sold_out($result, $error);
        $messages = [
            'owner_not_onboarded'    => __('Este campo todavía no puede cobrar online. Elige otro método de pago o pregunta al campo.', 'plairsoft-integration'),
            'payment_session_failed' => __('No se ha podido abrir el pago online. Inténtalo de nuevo dentro de un rato.', 'plairsoft-integration'),
            // Lo que Stripe no puede cobrar en la divisa o el importe de esta partida
            'mixed_currencies'       => __('Esta partida no se puede pagar online. Elige pagar en el campo o pregunta al campo.', 'plairsoft-integration'),
            'currency_not_settleable' => __('Esta partida no se puede pagar online. Elige pagar en el campo o pregunta al campo.', 'plairsoft-integration'),
            'below_minimum'          => __('El importe es demasiado pequeño para pagarlo online. Elige pagar en el campo.', 'plairsoft-integration'),
            // Pagar la plaza guardada de la lista de espera cuando ya no es suya
            'game_full'              => __('La partida ya no tiene plazas disponibles.', 'plairsoft-integration'),
        ];
        $msg = is_wp_error($result)
            ? __('No se ha podido conectar con Plairsoft para abrir el pago.', 'plairsoft-integration')
            : ($messages[$error] ?? self::common_message($error) ?? __('No se ha podido abrir el pago online.', 'plairsoft-integration'));
        wp_send_json_error(['message' => $msg, 'code' => $error]);
    }

    // ─────────────────────────────────────────────
    //  Payment status (¿ya ha pagado esta partida?)
    // ─────────────────────────────────────────────
    public function ajax_payment_status(): void {
        $token   = $this->get_token();
        $game_id = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);
        wp_send_json_success(['paid' => $this->paid($game_id, $token)]);
    }

    /** true = pagado, false = sin pago, null = no se sabe (Stripe o la API no han contestado). */
    private function paid(int $game_id, string $token): ?bool {
        $result = $this->api_get("/api/games/{$game_id}/payment_status", $token);
        if (is_wp_error($result) || !array_key_exists('paid', $result)) return null;
        return $result['paid'] === null ? null : (bool) $result['paid'];
    }

    // ─────────────────────────────────────────────
    //  Leave game (cancel inscription)
    // ─────────────────────────────────────────────
    public function ajax_leave_game(): void {
        $token = $this->get_token();

        $game_id = absint($_POST['game_id'] ?? 0);
        if (!$game_id) wp_send_json_error(['message' => __('ID de partida no válido.', 'plairsoft-integration')]);

        $result = $this->api_delete("/api/games/{$game_id}/players", $token);
        self::stop_if_token_rejected($result);
        if (!empty($result['error']) || ($result['left'] ?? true) === false) {
            $code = self::error_code($result) ?: (string) ($result['status'] ?? '');
            $messages = [
                'leave_closed'  => __('Ya no se puede abandonar esta partida.', 'plairsoft-integration'),
                'refund_failed' => __('No se ha podido hacer el reembolso, así que sigues inscrito. Inténtalo más tarde o contacta con el campo.', 'plairsoft-integration'),
            ];
            wp_send_json_error(['message' => $messages[$code] ?? __('No se pudo abandonar la partida. Inténtalo de nuevo o contacta con el campo.', 'plairsoft-integration'), 'code' => $code]);
        }
        $this->game_changed($game_id);
        wp_send_json_success(['message' => __('Has abandonado la partida.', 'plairsoft-integration')]);
    }
}
