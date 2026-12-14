<?php
if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- ?game_id= es el id público de una partida en una página pública.

class Plairsoft_Pages {

    const CALENDAR_OPTION    = 'plairsoft_calendar_page_id';
    const GAME_DETAIL_OPTION = 'plairsoft_game_detail_page_id';
    /** Ruta actual de la ficha y las de antes (si la página cambió de slug), para redirigir. */
    const DETAIL_URI_OPTION  = 'plairsoft_detail_uri';
    const OLD_URIS_OPTION    = 'plairsoft_old_detail_uris';

    /**
     * Crea el calendario y la ficha, con título y slug en el idioma de la WEB y no en el del
     * perfil del administrador que pulsa el botón: en una web en portugués, /jogo/{slug}-{id}/.
     * Lo llaman la activación del plugin y el botón «Crear páginas» del panel. Si la página ya
     * existe (la guardada, o una con el shortcode que quedó de una instalación anterior: al
     * desinstalar se conservan las páginas, no sus ids), se usa esa y no se crea otra.
     */
    public static function maybe_create(): void {
        $switched = function_exists('switch_to_locale') && switch_to_locale(get_locale());
        self::maybe_create_calendar();
        self::maybe_create_game_detail();
        if ($switched) restore_previous_locale();
    }

    /** Slug de la página del calendario en el idioma de la web («calendario-partidas»). */
    public static function calendar_slug(): string {
        /* translators: slug de la URL de la página del calendario: minúsculas, sin tildes y con guiones */
        return sanitize_title(_x('calendario-partidas', 'slug', 'plairsoft-integration')) ?: 'calendario-partidas';
    }

    /** Slug de la página de la ficha en el idioma de la web: «partida» en /partida/{slug}-{id}/. */
    public static function detail_slug(): string {
        /* translators: slug de la URL de la ficha de una partida (/partida/{nombre}-{id}/): minúsculas, sin tildes */
        return sanitize_title(_x('partida', 'slug', 'plairsoft-integration')) ?: 'partida';
    }

    /**
     * Página del sitio que ya lleva el shortcode (de una instalación anterior del plugin, o hecha
     * a mano), o 0. Las de la papelera no cuentan.
     */
    private static function page_with_shortcode(string $shortcode): int {
        $pages = get_posts([
            'post_type'        => 'page',
            'post_status'      => ['publish', 'private', 'draft'],
            's'                => $shortcode,
            'numberposts'      => 20,
            'orderby'          => 'ID',
            'order'            => 'ASC',
        ]);
        foreach ($pages as $page) {
            if (has_shortcode((string) $page->post_content, $shortcode)) return (int) $page->ID;
        }
        return 0;
    }

    private static function maybe_create_calendar(): void {
        $page_id = get_option(self::CALENDAR_OPTION);
        if ($page_id && !in_array(get_post_status($page_id), [false, 'trash'], true)) { // en la papelera no sirve: se crea otra
            return;
        }
        if ($existing = self::page_with_shortcode('plairsoft_calendar')) {
            update_option(self::CALENDAR_OPTION, $existing);
            return;
        }

        $page_id = wp_insert_post([
            'post_title'   => __('Calendario de partidas', 'plairsoft-integration'),
            'post_name'    => self::calendar_slug(),
            'post_content' => '[plairsoft_calendar]',
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ]);

        if (!is_wp_error($page_id)) {
            update_option(self::CALENDAR_OPTION, $page_id);
        }
    }

    /**
     * Game detail page — hidden from nav menus, only accessed via direct link.
     */
    private static function maybe_create_game_detail(): void {
        $page_id = get_option(self::GAME_DETAIL_OPTION);
        if ($page_id && !in_array(get_post_status($page_id), [false, 'trash'], true)) { // en la papelera no sirve: se crea otra
            return;
        }
        if ($existing = self::page_with_shortcode('plairsoft_game_detail')) {
            update_option(self::GAME_DETAIL_OPTION, $existing);
            return;
        }

        $page_id = wp_insert_post([
            'post_title'   => __('Partida', 'plairsoft-integration'),
            'post_name'    => self::detail_slug(),
            'post_content' => '[plairsoft_game_detail]',
            'post_status'  => 'publish',
            'post_type'    => 'page',
        ]);

        if (!is_wp_error($page_id)) {
            update_option(self::GAME_DETAIL_OPTION, $page_id);
            update_post_meta($page_id, '_wp_page_template', 'default');
        }
    }

    public static function get_calendar_url(): string {
        $page_id = get_option(self::CALENDAR_OPTION);
        return $page_id ? get_permalink($page_id) : home_url('/' . self::calendar_slug());
    }

    /**
     * URL of a game. With pretty permalinks and the slug known: /partida/{slug}-{id}/
     * (same shape as plairsoft.com; the first part is the detail page's slug, /jogo/ in
     * Portuguese). Otherwise the legacy ?game_id= form.
     */
    public static function get_game_detail_url(int $game_id, string $slug = ''): string {
        $base = self::get_game_detail_base_url();
        $slug = sanitize_title($slug);
        if ($slug && get_option('permalink_structure') && get_option(self::GAME_DETAIL_OPTION)) {
            return trailingslashit($base) . $slug . '-' . $game_id . '/';
        }
        return add_query_arg('game_id', $game_id, $base);
    }

    public static function get_game_detail_base_url(): string {
        $page_id = get_option(self::GAME_DETAIL_OPTION);
        return $page_id ? get_permalink($page_id) : home_url('/' . self::detail_slug());
    }

    /** Game being viewed: from the pretty URL or from ?game_id=. */
    public static function current_game_id(): int {
        return (int) (get_query_var('plairsoft_game_id') ?: absint(wp_unslash($_GET['game_id'] ?? 0))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- id público de la partida
    }

    /* ─────────────────────────────────────────────
       Pretty game URLs
       ───────────────────────────────────────────── */

    public static function init_rewrites(): void {
        add_filter('query_vars', function (array $vars): array {
            $vars[] = 'plairsoft_game_id';
            $vars[] = 'plairsoft_moved_slug';
            return $vars;
        });
        add_action('init', [self::class, 'add_rewrite'], 20);
        add_action('template_redirect', [self::class, 'redirect_moved_url'], 0);
        add_action('template_redirect', [self::class, 'redirect_legacy_url'], 1);
        add_action('template_redirect', [self::class, 'not_found_status'], 2);
        add_action('template_redirect', [self::class, 'redirect_game_file'], 0);
    }

    /**
     * Enlace a un archivo de una partida (las bases, un mapa…) por la propia web. La URL de
     * Plairsoft está firmada y caduca en una hora, y la ficha puede estar en la caché de la web
     * mucho más: así, cada clic pide la ficha (60 s en caché) y va a la URL de ahora.
     */
    public static function game_file_url(int $game_id, int $file_id): string {
        return add_query_arg(['plairsoft_archivo' => $file_id, 'partida' => $game_id], home_url('/'));
    }

    /** ?plairsoft_archivo={id}&partida={id} → la URL firmada de ese archivo de esa partida (302). */
    public static function redirect_game_file(): void {
        $file_id = absint(wp_unslash($_GET['plairsoft_archivo'] ?? 0));
        $game_id = absint(wp_unslash($_GET['partida'] ?? 0));
        if (!$file_id || !$game_id) {
            return;
        }
        $api_key  = get_option('plairsoft_api_key', '');
        $field_id = (int) get_option('plairsoft_field_id', 0);
        $game = ($api_key && $field_id) ? (new Plairsoft_API($api_key))->get_game($field_id, $game_id) : null;
        foreach ((!$game || is_wp_error($game)) ? [] : (array) ($game['files'] ?? []) as $file) {
            $url = is_array($file) && (int) ($file['id'] ?? 0) === $file_id ? (string) ($file['fileObject']['contentUrl'] ?? '') : '';
            // Solo una URL https de un archivo de esta partida: nada de redirigir adonde diga la petición
            if ($url !== '' && wp_parse_url($url, PHP_URL_SCHEME) === 'https') {
                nocache_headers();
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- al almacén de archivos de Plairsoft, con la URL que da la API para esta partida
                wp_redirect($url, 302);
                exit;
            }
        }
        wp_die(esc_html__('Este archivo ya no está disponible.', 'plairsoft-integration'), 'Plairsoft', ['response' => 404]);
    }

    public static function add_rewrite(): void {
        $page_id = (int) get_option(self::GAME_DETAIL_OPTION);
        if (!$page_id || !get_option('permalink_structure')) {
            return;
        }
        $uri = get_page_uri($page_id);
        if (!$uri) {
            return;
        }
        $regex = '^' . preg_quote($uri, '#') . '/[^/]+-(\d+)/?$';
        add_rewrite_rule($regex, 'index.php?page_id=' . $page_id . '&plairsoft_game_id=$matches[1]', 'top');

        // La ficha cambió de slug (p. ej. de /partida/ a /jogo/ al pasar la web a portugués): las
        // URLs de antes, ya indexadas o compartidas, redirigen a la nueva (redirect_moved_url)
        $old  = array_values(array_diff((array) get_option(self::OLD_URIS_OPTION, []), [$uri]));
        $last = (string) get_option(self::DETAIL_URI_OPTION, '');
        if ($last !== $uri) {
            if ($last !== '' && !in_array($last, $old, true)) $old[] = $last;
            $old = array_slice($old, -5);
            update_option(self::OLD_URIS_OPTION, $old);
            update_option(self::DETAIL_URI_OPTION, $uri);
        }
        foreach ($old as $old_uri) {
            add_rewrite_rule('^' . preg_quote((string) $old_uri, '#') . '/([^/]+)-(\d+)/?$', 'index.php?plairsoft_moved_slug=$matches[1]&plairsoft_game_id=$matches[2]', 'top');
        }

        // Flush once when the detail page, its slug or the site domain changes (e.g. after a
        // migration), or when the stored rules don't have ours
        $signature = md5($page_id . '|' . $uri . '|' . home_url() . '|' . implode(',', $old));
        $rules     = get_option('rewrite_rules');
        if (get_option('plairsoft_rewrite_signature') !== $signature || !is_array($rules) || !isset($rules[$regex])) {
            flush_rewrite_rules(false);
            update_option('plairsoft_rewrite_signature', $signature);
        }
    }

    /**
     * Partida borrada, de otro campo o con un id inventado: la ficha dice «no encontrada», pero
     * con un 200 Google la guarda como página válida (soft 404). Se responde 404 con la misma
     * página; la API ya tiene la respuesta en caché negativa, así que no cuesta otra petición.
     */
    public static function not_found_status(): void {
        $page_id = (int) get_option(self::GAME_DETAIL_OPTION);
        $game_id = self::current_game_id();
        if (!$page_id || !$game_id || !is_page($page_id)) {
            return;
        }
        $api_key  = get_option('plairsoft_api_key', '');
        $field_id = (int) get_option('plairsoft_field_id', 0);
        if (!$api_key || !$field_id) {
            return;
        }
        $game = (new Plairsoft_API($api_key))->get_game($field_id, $game_id);
        if (is_wp_error($game) && in_array($game->get_error_code(), ['plairsoft_not_found', 'plairsoft_forbidden'], true)) {
            status_header(404);
            nocache_headers();
        }
    }

    /** URL con el slug de antes de la ficha (/partida/x-123/ tras pasarla a /jogo/) → la de ahora (301). */
    public static function redirect_moved_url(): void {
        $slug    = sanitize_title((string) get_query_var('plairsoft_moved_slug'));
        $game_id = (int) get_query_var('plairsoft_game_id');
        if ($slug === '' || !$game_id || !get_option(self::GAME_DETAIL_OPTION)) {
            return;
        }
        // Con el nombre de ahora si la API lo da (la ficha está en caché): un solo salto a la canónica
        $api_key  = get_option('plairsoft_api_key', '');
        $field_id = (int) get_option('plairsoft_field_id', 0);
        if ($api_key && $field_id) {
            $game = (new Plairsoft_API($api_key))->get_game($field_id, $game_id);
            if (!is_wp_error($game) && !empty($game['slug'])) $slug = (string) $game['slug'];
        }
        wp_safe_redirect(self::get_game_detail_url($game_id, $slug), 301);
        exit;
    }

    /** /partida/?game_id=123 → /partida/{slug}-123/ (301), so each game has one URL. */
    public static function redirect_legacy_url(): void {
        $page_id = (int) get_option(self::GAME_DETAIL_OPTION);
        if (!$page_id || !is_page($page_id) || empty($_GET['game_id']) || get_query_var('plairsoft_game_id') || !get_option('permalink_structure')) {
            return;
        }
        // Coming back from the OAuth popup or with extra params: leave it alone
        if (count($_GET) > 1) {
            return;
        }
        $api_key  = get_option('plairsoft_api_key', '');
        $field_id = (int) get_option('plairsoft_field_id', 0);
        if (!$api_key || !$field_id) {
            return;
        }
        $game = (new Plairsoft_API($api_key))->get_game($field_id, absint($_GET['game_id']));
        if (!is_wp_error($game) && !empty($game['slug'])) {
            wp_safe_redirect(self::get_game_detail_url((int) $game['id'], $game['slug']), 301);
            exit;
        }
    }
}
