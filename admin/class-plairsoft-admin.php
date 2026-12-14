<?php
if (!defined('ABSPATH')) exit;

class Plairsoft_Admin {

    public function __construct() {
        add_action('admin_menu',            [$this, 'register_menu']);
        add_action('admin_init',            [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_plairsoft_validate_key', [$this, 'ajax_validate_key']);
        add_action('wp_ajax_plairsoft_create_pages', [$this, 'ajax_create_pages']);
        add_action('wp_ajax_plairsoft_check_oauth', [$this, 'ajax_check_oauth']);

        // Redirect back to correct subtab after saving appearance
        add_filter('wp_redirect', [$this, 'redirect_after_save']);
    }

    public function redirect_after_save(string $location): string {
        if (strpos($location, 'page=plairsoft-appearance') !== false && isset($_POST['_wp_http_referer'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php ya ha comprobado el nonce del formulario
            $referer = esc_url_raw(wp_unslash($_POST['_wp_http_referer'])); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php ya ha comprobado el nonce del formulario
            $parsed  = wp_parse_url($referer);
            if (!empty($parsed['query'])) {
                parse_str($parsed['query'], $params);
                if (!empty($params['subtab'])) {
                    $location = add_query_arg('subtab', sanitize_text_field($params['subtab']), $location);
                }
            }
        }
        return $location;
    }

    // ─────────────────────────────────────────────
    //  Menu
    // ─────────────────────────────────────────────
    public function register_menu(): void {
        add_menu_page(
            __('Plairsoft', 'plairsoft-integration'),
            __('Plairsoft', 'plairsoft-integration'),
            'manage_options',
            'plairsoft',
            [$this, 'render_dashboard'],
            'data:image/svg+xml;base64,' . base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 32 52" fill="none"><path d="M20.9814 18.6251V16.883C20.9814 16.5076 20.7803 16.1617 20.4535 15.9761L10.4446 10.307C9.97958 10.0455 9.40141 10.3829 9.40141 10.9228V41.4494C9.40141 41.8164 9.79523 42.0442 10.1095 41.8628L20.9814 35.544L31.1872 29.6091C31.5475 29.3982 32 29.664 32 30.0816V39.3572C32 39.7959 31.7654 40.2008 31.3883 40.416L11.7518 51.8133C11.3244 52.0622 10.7965 52.0622 10.365 51.8133L5.55538 49.0167L0.6033 46.14C0.230428 45.9248 0 45.5241 0 45.0939V7.18978C0 6.73 0.242994 6.30821 0.636814 6.07621L10.8007 0.170834C11.1946-0.0569447 11.6805-0.0569447 12.0744 0.170834L31.3967 11.391C31.7696 11.6062 32 12.0027 32 12.4371V21.7128C32 22.1346 31.7738 22.5227 31.4051 22.7209L20.6211 28.6938C20.3069 28.8667 19.9256 28.8625 19.6156 28.6896L14.6384 25.9056L13.2181 25.1126C12.686 24.8173 12.6819 24.0496 13.2055 23.7459L20.4661 19.5236C20.7845 19.338 20.9814 18.9963 20.9814 18.6251Z" fill="currentColor"/></svg>'),
            30
        );

        add_submenu_page('plairsoft', __('Configuración', 'plairsoft-integration'), __('Configuración', 'plairsoft-integration'), 'manage_options', 'plairsoft', [$this, 'render_dashboard']);
        add_submenu_page('plairsoft', __('Apariencia', 'plairsoft-integration'), __('Apariencia', 'plairsoft-integration'), 'manage_options', 'plairsoft-appearance', [$this, 'render_appearance']);
    }

    // ─────────────────────────────────────────────
    //  Settings registration
    // ─────────────────────────────────────────────
    public function register_settings(): void {
        register_setting('plairsoft_settings', 'plairsoft_api_key',       ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('plairsoft_settings', 'plairsoft_field_id',     ['sanitize_callback' => 'absint']);
        // El formulario lleva los dos campos. Antes no los llevaba y options.php guardaba en blanco
        // todo lo del grupo que no llegaba: cada «Guardar» borraba el cliente OAuth y rompía el login.
        register_setting('plairsoft_settings', 'plairsoft_client_id',    ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('plairsoft_settings', 'plairsoft_client_secret',['sanitize_callback' => [$this, 'sanitize_client_secret']]);
        // Envío del estado técnico de la web a Plairsoft: apagado salvo que el administrador lo marque
        register_setting('plairsoft_settings', Plairsoft_Site_Info::OPTION, [
            'type'              => 'boolean',
            'default'           => false,
            'sanitize_callback' => static fn($value): int => empty($value) ? 0 : 1,
        ]);
        register_setting('plairsoft_style_settings', 'plairsoft_style_settings', ['sanitize_callback' => [$this, 'sanitize_style_settings']]);
    }

    /**
     * El secret no se reenvía al navegador: vacío = se conserva el guardado. Se guarda tal cual
     * (options.php ya le ha quitado las barras): sanitize_text_field podría cambiar un secret con
     * `%xx`, `<` o espacios. Solo se quitan los espacios de los extremos y los caracteres de control.
     */
    public function sanitize_client_secret($input): string {
        $input = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', is_scalar($input) ? (string) $input : ''));
        if ($input !== '') return $input;
        // Sin client ID (ni en el formulario ni en wp-config.php) no hay secret que conservar
        $client_id = sanitize_text_field(wp_unslash((string) ($_POST['plairsoft_client_id'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- sanitize_callback de register_setting: options.php ya ha comprobado el nonce
        if ($client_id === '' && !defined('PLAIRSOFT_OAUTH_CLIENT_ID')) return '';
        return (string) get_option('plairsoft_client_secret', '');
    }

    public function sanitize_style_settings($input): array {
        if (!is_array($input)) $input = [];
        $clean = [];

        // Colors
        foreach (['primary_color', 'secondary_color', 'bg_color', 'text_color', 'color_status_open', 'color_status_closed', 'overlay_color', 'overlay_price_color', 'event_weekday_color', 'event_tag_color', 'event_price_color'] as $field) {
            if (isset($input[$field])) {
                $clean[$field] = sanitize_hex_color($input[$field]) ?? '';
            }
        }

        // Integers with range
        if (isset($input['border_radius'])) $clean['border_radius'] = min(50, max(0, (int) $input['border_radius']));
        if (isset($input['content_width'])) $clean['content_width'] = min(1920, max(600, (int) $input['content_width']));
        if (isset($input['games_per_page'])) $clean['games_per_page'] = min(50, max(1, (int) $input['games_per_page']));

        // Fuentes: van al CSS en línea, así que solo se acepta una familia tipográfica válida
        foreach (['font_heading', 'font_body'] as $field) {
            if (isset($input[$field])) $clean[$field] = plairsoft_css_font_family(sanitize_text_field($input[$field])) ?: 'inherit';
        }

        // Text fields
        foreach (['organizer_name', 'organizer_phone', 'organizer_email'] as $field) {
            if (isset($input[$field])) $clean[$field] = sanitize_text_field($input[$field]);
        }

        // Enums
        if (isset($input['skin']) && array_key_exists((string) $input['skin'], Plairsoft_Skins::get_skins())) {
            $clean['skin'] = (string) $input['skin'];
        }
        if (isset($input['calendar_layout']) && in_array($input['calendar_layout'], ['grid', 'list', 'calendar'], true)) {
            $clean['calendar_layout'] = $input['calendar_layout'];
        }
        if (isset($input['card_design']) && in_array($input['card_design'], ['classic', 'overlay', 'event'], true)) {
            $clean['card_design'] = $input['card_design'];
        }
        $enum_fields = [
            'date_badge_style' => ['circle', 'square', 'rounded', 'none'],
            'price_style'      => ['filled', 'outline', 'minimal', 'none'],
            'status_style'     => ['text', 'badge', 'dot', 'none'],
            'card_style'       => ['shadow', 'border', 'flat'],
        ];
        foreach ($enum_fields as $field => $allowed) {
            if (isset($input[$field]) && in_array($input[$field], $allowed, true)) {
                $clean[$field] = $input[$field];
            }
        }
        if (isset($input['cover_height'])) $clean['cover_height'] = min(300, max(100, (int) $input['cover_height']));
        if (isset($input['overlay_opacity'])) $clean['overlay_opacity'] = min(100, max(30, (int) $input['overlay_opacity']));
        if (isset($input['event_cover_height'])) $clean['event_cover_height'] = min(350, max(120, (int) $input['event_cover_height']));

        // Casillas: cada una lleva delante un oculto a 0, así que desmarcada llega 0 (antes no llegaba y volvía a salir marcada)
        $checkbox_fields = [
            'show_calendar_title', 'show_excerpt', 'show_price',
            'show_description', 'show_rules', 'show_power', 'show_referees', 'show_players', 'show_teams',
            'show_sidebar', 'sidebar_address', 'sidebar_phone', 'sidebar_email', 'sidebar_directions', 'sidebar_organizer', 'sidebar_share',
        ];
        foreach ($checkbox_fields as $field) {
            if (isset($input[$field])) {
                $clean[$field] = (int) $input[$field];
            }
        }

        return $clean;
    }

    // ─────────────────────────────────────────────
    //  Assets
    // ─────────────────────────────────────────────
    public function enqueue_assets(string $hook): void {
        if (!str_contains($hook, 'plairsoft')) return;

        // Hoja pública para la vista previa de Apariencia (antes iba con un <link> en el HTML)
        Plairsoft_Integration::enqueue_tokens();
        wp_enqueue_style('plairsoft-public-preview', PLAIRSOFT_PLUGIN_URL . 'public/css/plairsoft-public.css', ['plairsoft-tokens'], plairsoft_asset_ver('public/css/plairsoft-public.css'));

        wp_enqueue_style(
            'plairsoft-admin',
            PLAIRSOFT_PLUGIN_URL . 'admin/css/plairsoft-admin.css',
            [],
            plairsoft_asset_ver('admin/css/plairsoft-admin.css')
        );

        wp_enqueue_script(
            'plairsoft-admin',
            PLAIRSOFT_PLUGIN_URL . 'admin/js/plairsoft-admin.js',
            ['jquery'],
            plairsoft_asset_ver('admin/js/plairsoft-admin.js'),
            true
        );

        if (str_contains($hook, 'plairsoft-appearance')) {
            wp_enqueue_script(
                'plairsoft-appearance',
                PLAIRSOFT_PLUGIN_URL . 'admin/js/plairsoft-appearance.js',
                [],
                plairsoft_asset_ver('admin/js/plairsoft-appearance.js'),
                true
            );
        }

        wp_localize_script('plairsoft-admin', 'plairsoftAdmin', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('plairsoft_admin'),
            'i18n'    => [
                'validating'  => __('Validando...', 'plairsoft-integration'),
                'valid'       => __('API Key válida', 'plairsoft-integration'),
                'invalid'     => __('API Key inválida', 'plairsoft-integration'),
                'creating'    => __('Creando páginas...', 'plairsoft-integration'),
                'created'     => __('Páginas creadas', 'plairsoft-integration'),
                'checking'    => __('Comprobando…', 'plairsoft-integration'),
                'show'        => __('Mostrar', 'plairsoft-integration'),
                'hide'        => __('Ocultar', 'plairsoft-integration'),
                'enterKey'    => __('Introduce la API Key.', 'plairsoft-integration'),
                'connError'   => __('Error de conexión.', 'plairsoft-integration'),
                'createError' => __('Error al crear páginas.', 'plairsoft-integration'),
            ],
        ]);
    }

    // ─────────────────────────────────────────────
    //  Pages
    // ─────────────────────────────────────────────
    public function render_dashboard(): void {
        include PLAIRSOFT_PLUGIN_DIR . 'admin/views/dashboard.php';
    }

    public function render_appearance(): void {
        include PLAIRSOFT_PLUGIN_DIR . 'admin/views/appearance.php';
    }

    // ─────────────────────────────────────────────
    //  AJAX
    // ─────────────────────────────────────────────
    public function ajax_validate_key(): void {
        check_ajax_referer('plairsoft_admin', 'nonce');
        if (!current_user_can('manage_options')) wp_die();

        $api_key  = sanitize_text_field(wp_unslash($_POST['api_key'] ?? ''));
        $field_id = absint($_POST['field_id'] ?? 0);

        if (!$field_id) {
            wp_send_json_error(['message' => __('Introduce el Field ID primero.', 'plairsoft-integration')]);
        }

        // Se comprueba antes de guardar nada: un Field ID equivocado dejaba el calendario roto
        $result = Plairsoft_API::validate_key($api_key, $field_id);

        if ($result['valid']) {
            update_option('plairsoft_field_id', $field_id);
            update_option('plairsoft_api_key', $api_key);
            Plairsoft_Cache::flush_all();
            wp_send_json_success(['message' => __('API Key válida. Configuración guardada.', 'plairsoft-integration')]);
        } else {
            wp_send_json_error(['message' => $result['error']]);
        }
    }

    /** «Comprobar»: que el cliente OAuth existe y tiene registrada la redirect_uri de esta web. */
    public function ajax_check_oauth(): void {
        check_ajax_referer('plairsoft_admin', 'nonce');
        if (!current_user_can('manage_options')) wp_die();
        $check = Plairsoft_Health::check_oauth();
        $check['ok'] === true ? wp_send_json_success($check) : wp_send_json_error($check);
    }

    public function ajax_create_pages(): void {
        check_ajax_referer('plairsoft_admin', 'nonce');
        if (!current_user_can('manage_options')) wp_die();

        Plairsoft_Pages::maybe_create();

        wp_send_json_success([
            'calendar_url'     => Plairsoft_Pages::get_calendar_url(),
            'game_detail_url'  => Plairsoft_Pages::get_game_detail_base_url(),
            'message'          => __('Páginas creadas correctamente.', 'plairsoft-integration'),
        ]);
    }
}
