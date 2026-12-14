<?php
if (!defined('ABSPATH')) exit;

/**
 * SEO de las fichas de partida.
 *
 * La página de detalle es una sola página de WordPress que pinta cualquier partida, así
 * que sin esto todas compartirían título, descripción y canonical. Aquí cada partida
 * recibe los suyos a partir de los datos de Plairsoft, más:
 * - datos estructurados SportsEvent (resultado enriquecido de eventos en Google),
 * - noindex para la página sin partida, partidas terminadas o canceladas,
 * - las próximas partidas en el sitemap.
 *
 * Quién pinta cada etiqueta depende de si la web tiene un plugin de SEO (seo_plugin()):
 * - Ninguno: título, canonical y robots con las funciones de WordPress, y el plugin pinta la
 *   descripción, Open Graph, Twitter y el JSON-LD (print_head()); sitemap de WordPress
 *   (wp-sitemap.xml) con un proveedor propio.
 * - Yoast SEO, Rank Math, All in One SEO o SEOPress: el plugin de SEO pinta sus etiquetas y aquí
 *   se le dan las de la partida por sus filtros; el plugin no pinta ninguna de esas, para que no
 *   salgan dos veces. El JSON-LD va en el grafo de Yoast, y con los demás aparte (ellos no pintan
 *   un SportsEvent). Las partidas, en su sitemap (Yoast, Rank Math, All in One SEO) o en uno
 *   propio que se anuncia en robots.txt (SEOPress).
 * - The SEO Framework, igual, por los datos con los que pinta sus etiquetas; el sitemap, en robots.txt.
 * - Otro plugin de SEO (Slim SEO, Squirrly…): el plugin no pinta ninguna de sus etiquetas; solo
 *   el JSON-LD de la partida y su propio sitemap, anunciado en robots.txt.
 */
class Plairsoft_SEO {

    /** Sitemap propio de las partidas cuando lo sirve el plugin (con Yoast lo sirve Yoast en la misma ruta). */
    const SITEMAP_PATH = 'partidas-sitemap.xml';

    private static ?array $game = null;
    private static ?array $field = null;
    private static bool $loaded = false;

    public static function init(): void {
        add_filter('document_title_parts', [self::class, 'document_title']);
        // Canonical y robots del núcleo: sin esto todas las partidas tenían como canonical la
        // página /partida/ genérica y las terminadas seguían indexables. Los plugins de SEO los
        // sustituyen por los suyos, que se filtran más abajo.
        add_filter('get_canonical_url', function ($url) {
            return self::seo_plugin() === 'yoast' ? $url : self::canonical($url);
        });
        add_filter('wp_robots', function (array $robots): array {
            // Con un plugin de SEO, los robots van por el suyo: si no, salían dos <meta name="robots">
            if (self::seo_plugin() !== '' || !self::is_detail_page()) return $robots;
            $r = self::robots([]);
            if (($r['index'] ?? '') === 'noindex') {
                unset($robots['max-image-preview']);
                $robots['noindex'] = true;
                $robots['follow']  = true;
            }
            return $robots;
        });
        // Sin plugin de SEO: descripción, Open Graph y Twitter; y el JSON-LD con todos menos Yoast
        add_action('wp_head', [self::class, 'print_head'], 5);
        add_action('wp_head', [self::class, 'print_schema'], 99);

        // Yoast SEO
        add_filter('wpseo_title', [self::class, 'title']);
        add_filter('wpseo_opengraph_title', [self::class, 'title']);
        add_filter('wpseo_twitter_title', [self::class, 'title']);
        add_filter('wpseo_metadesc', [self::class, 'description']);
        add_filter('wpseo_opengraph_desc', [self::class, 'description']);
        add_filter('wpseo_twitter_description', [self::class, 'description']);
        add_filter('wpseo_canonical', [self::class, 'canonical']);
        add_filter('wpseo_opengraph_url', [self::class, 'canonical']);
        add_filter('wpseo_opengraph_type', fn($type) => self::game() ? 'article' : $type);
        add_filter('wpseo_robots_array', [self::class, 'robots']);
        add_action('wpseo_add_opengraph_images', [self::class, 'og_image']);
        add_filter('wpseo_twitter_image', fn($img) => self::cover() ?: $img);
        add_filter('wpseo_schema_webpage', [self::class, 'schema_webpage']);
        add_filter('wpseo_schema_graph', [self::class, 'schema_graph'], 10, 2);

        // Rank Math (su Open Graph y Twitter salen de este título y esta descripción)
        add_filter('rank_math/frontend/title', [self::class, 'title']);
        add_filter('rank_math/frontend/description', [self::class, 'description']);
        add_filter('rank_math/frontend/canonical', [self::class, 'canonical']);
        add_filter('rank_math/opengraph/url', [self::class, 'canonical']);
        add_filter('rank_math/frontend/robots', [self::class, 'robots']);

        // All in One SEO
        add_filter('aioseo_title', [self::class, 'title']);
        add_filter('aioseo_description', [self::class, 'description']);
        add_filter('aioseo_canonical_url', [self::class, 'canonical']);
        add_filter('aioseo_robots_meta', [self::class, 'aioseo_robots']);
        add_filter('aioseo_facebook_tags', [self::class, 'aioseo_social']);
        add_filter('aioseo_twitter_tags', [self::class, 'aioseo_social']);

        // SEOPress (la canonical y los robots los filtra como etiqueta entera)
        add_filter('seopress_titles_title', [self::class, 'title']);
        add_filter('seopress_titles_desc', [self::class, 'description']);
        add_filter('seopress_titles_canonical', [self::class, 'seopress_canonical']);
        add_filter('seopress_titles_robots', [self::class, 'seopress_robots']);
        add_filter('seopress_social_og_title', [self::class, 'seopress_social']);
        add_filter('seopress_social_og_desc', [self::class, 'seopress_social']);
        add_filter('seopress_social_og_url', [self::class, 'seopress_social']);
        add_filter('seopress_social_twitter_card_title', [self::class, 'seopress_social']);
        add_filter('seopress_social_twitter_card_desc', [self::class, 'seopress_social']);

        // The SEO Framework: el título y la descripción que genera, y el resto de sus etiquetas
        // (canonical, robots, Open Graph, Twitter) en los datos con los que las pinta
        add_filter('the_seo_framework_title_from_generation', [self::class, 'title']);
        add_filter('the_seo_framework_generated_description', [self::class, 'description']);
        add_filter('the_seo_framework_meta_render_data', [self::class, 'tsf_render_data']);

        // Sitemap de partidas
        add_action('init', [self::class, 'register_sitemap'], 30);
        add_filter('wpseo_sitemap_index', [self::class, 'sitemap_index']);
        add_filter('wpseo_exclude_from_sitemap_by_post_ids', [self::class, 'exclude_detail_page']);
        add_filter('rank_math/sitemap/index', [self::class, 'sitemap_index']);
        add_filter('rank_math/sitemap/posts_to_exclude', [self::class, 'exclude_detail_page']);
        add_filter('aioseo_sitemap_indexes', [self::class, 'aioseo_sitemap_indexes']);
        add_filter('wp_sitemaps_posts_query_args', [self::class, 'core_sitemap_exclude_detail'], 10, 2);
        add_action('parse_request', [self::class, 'serve_sitemap'], 0);
        add_filter('robots_txt', [self::class, 'robots_txt'], 20, 2);
    }

    /**
     * El plugin de SEO que lleva las etiquetas de la web: 'yoast', 'rankmath', 'aioseo',
     * 'seopress', 'tsf' (The SEO Framework), 'other' (otro conocido, al que solo no se le pisan
     * las etiquetas) o '' si no hay ninguno. El filtro `plairsoft_seo_plugin` lo corrige para uno que no se detecte.
     */
    public static function seo_plugin(): string {
        if (defined('WPSEO_VERSION')) $plugin = 'yoast';
        elseif (defined('RANK_MATH_VERSION')) $plugin = 'rankmath';
        elseif (defined('AIOSEO_VERSION') || function_exists('aioseo')) $plugin = 'aioseo';
        elseif (defined('SEOPRESS_VERSION')) $plugin = 'seopress';
        elseif (defined('THE_SEO_FRAMEWORK_VERSION')) $plugin = 'tsf';
        elseif (defined('SLIM_SEO_VER') || defined('SQ_VERSION') || defined('WDS_VERSION')) $plugin = 'other';
        else $plugin = '';
        return (string) apply_filters('plairsoft_seo_plugin', $plugin);
    }

    /* ─────────────────────────────────────────────
       Datos de la partida actual
       ───────────────────────────────────────────── */

    private static function api(): ?Plairsoft_API {
        $key = get_option('plairsoft_api_key', '');
        return ($key && get_option('plairsoft_field_id')) ? new Plairsoft_API($key) : null;
    }

    /** Partida de la página actual (cacheada por el plugin), o null. */
    private static function game(): ?array {
        if (self::$loaded) {
            return self::$game;
        }
        self::$loaded = true;
        $detail = (int) get_option(Plairsoft_Pages::GAME_DETAIL_OPTION);
        $id = Plairsoft_Pages::current_game_id();
        if (!$detail || !$id || !is_page($detail) || !($api = self::api())) {
            return null;
        }
        $field_id = (int) get_option('plairsoft_field_id');
        $game = $api->get_game($field_id, $id);
        if (is_wp_error($game) || empty($game['id'])) {
            return null;
        }
        $field = $api->get_field($field_id);
        self::$field = is_wp_error($field) ? [] : $field;
        return self::$game = $game;
    }

    private static function field(): array {
        self::game();
        return self::$field ?? [];
    }

    private static function is_detail_page(): bool {
        $detail = (int) get_option(Plairsoft_Pages::GAME_DETAIL_OPTION);
        return $detail && is_page($detail);
    }

    /** Fecha de la partida en la hora del campo: el JSON-LD lleva el desfase de ese lugar (+01:00 en Canarias en invierno…). */
    private static function date(?string $value): ?DateTime {
        return $value ? plairsoft_datetime($value, plairsoft_game_timezone(self::game(), self::field())) : null;
    }

    /** «sábado 10 de octubre» o «10 oct», en el idioma de la web y en la hora del campo. */
    private static function human_date(DateTime $dt, bool $long = true): string {
        return $long
            /* translators: fecha de la descripción SEO en formato de PHP (sábado 10 de octubre) */
            ? plairsoft_date(__('l j \d\e F', 'plairsoft-integration'), $dt)
            /* translators: fecha corta del título SEO en formato de PHP (10 oct); se pasa a minúsculas */
            : mb_strtolower(plairsoft_date(__('j M', 'plairsoft-integration'), $dt));
    }

    private static function cover(): string {
        $g = self::game();
        if (!$g) {
            return '';
        }
        $f = self::field();
        return $g['frontPage']['contentUrl'] ?? ($f['frontPage']['contentUrl'] ?? '');
    }

    private static function fit(array $candidates, int $max): string {
        foreach ($candidates as $c) {
            $c = trim(preg_replace('/\s+/u', ' ', $c));
            if ($c !== '' && mb_strlen($c) <= $max) {
                return $c;
            }
        }
        return rtrim(mb_substr(trim(end($candidates)), 0, $max - 1)) . '…';
    }

    public static function game_url(array $game): string {
        return Plairsoft_Pages::get_game_detail_url((int) $game['id'], $game['slug'] ?? '');
    }

    /* ─────────────────────────────────────────────
       Metadatos
       ───────────────────────────────────────────── */

    /** Filtros de título (plugins de SEO y núcleo): lo que devuelven se pinta, así que va escapado. */
    public static function title($title) {
        return self::game() ? esc_html(self::title_text()) : $title;
    }

    /** Filtros de descripción, escapada por lo mismo. */
    public static function description($desc) {
        return self::game() ? esc_html(self::description_text()) : $desc;
    }

    /** Filtros de canonical. */
    public static function canonical($canonical) {
        $g = self::game();
        return $g ? esc_url(self::game_url($g)) : $canonical;
    }

    /** Título de la partida en texto plano (para el schema, que va en JSON). */
    private static function title_text(): string {
        $g = self::game();
        $f     = self::field();
        $name  = $g['name'] ?? __('Partida', 'plairsoft-integration');
        $brand = $f['name'] ?? get_bloginfo('name');
        $city  = $f['city']['name'] ?? '';
        $start = self::date($g['startAt'] ?? null);
        $short = $start ? self::human_date($start, false) : '';

        return self::fit([
            /* translators: título SEO de una partida. 1: nombre de la partida, 2: fecha corta (10 oct), 3: ciudad, 4: nombre del campo */
            sprintf(__('%1$s · %2$s | Airsoft en %3$s · %4$s', 'plairsoft-integration'), $name, $short, $city, $brand),
            /* translators: título SEO corto de una partida. 1: nombre de la partida, 2: fecha corta (10 oct), 3: ciudad */
            sprintf(__('%1$s · %2$s | Airsoft %3$s', 'plairsoft-integration'), $name, $short, $city),
            "$name · $short | $brand",
            "$name | $brand",
            $name,
        ], 60);
    }

    public static function document_title(array $parts): array {
        if (self::seo_plugin() !== 'yoast' && self::game()) {
            $parts['title'] = self::title($parts['title'] ?? '');
            unset($parts['site']);
        }
        return $parts;
    }

    /** Descripción de la partida en texto plano (para el schema, que va en JSON). */
    private static function description_text(): string {
        $g = self::game();
        $f      = self::field();
        $name   = $g['name'] ?? __('Partida', 'plairsoft-integration');
        $brand  = $f['name'] ?? get_bloginfo('name');
        $place  = implode(', ', array_filter([$f['city']['name'] ?? '', $f['state']['name'] ?? '']));
        $start  = self::date($g['startAt'] ?? null);
        $end    = self::date($g['endAt'] ?? null);
        $when   = '';
        if ($start && $end) {
            /* translators: cuándo es la partida. 1: fecha (sábado 10 de octubre), 2: hora de inicio, 3: hora de fin */
            $when = sprintf(__('%1$s de %2$s a %3$s', 'plairsoft-integration'), self::human_date($start), $start->format('H:i'), $end->format('H:i'));
        } elseif ($start) {
            /* translators: cuándo es la partida (sin hora de fin). 1: fecha (sábado 10 de octubre), 2: hora de inicio */
            $when = sprintf(__('%1$s de %2$s', 'plairsoft-integration'), self::human_date($start), $start->format('H:i'));
        }
        $price  = isset($g['finalPrice']['finalPrice']) ? (float) $g['finalPrice']['finalPrice'] : (float) ($g['price'] ?? 0);
        $money  = $price > 0 ? plairsoft_money($price, plairsoft_currency($g), $price == floor($price) ? 0 : 2) : '';
        // Plazas libres para el público (con gente en la lista de espera, ninguna); si el campo oculta
        // cuántos van, solo si está completa
        $left   = plairsoft_free_spots($g);
        if ($left && plairsoft_hides_player_count($g)) $left = null;
        /* translators: %s: plazas libres de la partida */
        $slots  = $left === null ? '' : ($left ? sprintf(_n('Queda %s plaza', 'Quedan %s plazas', $left, 'plairsoft-integration'), $left) : __('Aforo completo', 'plairsoft-integration'));
        $where  = $brand . ($place ? " ($place)" : '');
        $extras = implode(' · ', array_filter([$money, $slots]));

        if ($extras === '') {
            // Gratis y sin límite de plazas: sin el hueco del precio (salía «… en X. . Inscríbete»)
            return self::fit([
                /* translators: descripción SEO de una partida gratis y sin límite de plazas. 1: nombre de la partida, 2: cuándo (sábado 10 de octubre de 10:00 a 14:00), 3: campo y lugar */
                sprintf(__('Partida de airsoft «%1$s» el %2$s en %3$s. Inscríbete online.', 'plairsoft-integration'), $name, $when, $where),
                /* translators: descripción SEO corta de una partida gratis y sin límite de plazas. 1: nombre de la partida, 2: cuándo (sábado 10 de octubre de 10:00 a 14:00), 3: campo (y lugar) */
                sprintf(__('Airsoft «%1$s» el %2$s en %3$s.', 'plairsoft-integration'), $name, $when, $where),
                /* translators: descripción SEO mínima de una partida. 1: nombre de la partida, 2: campo y lugar */
                sprintf(__('Partida de airsoft «%1$s» en %2$s.', 'plairsoft-integration'), $name, $where),
            ], 156);
        }

        return self::fit([
            /* translators: descripción SEO de una partida. 1: nombre de la partida, 2: cuándo (sábado 10 de octubre de 10:00 a 14:00), 3: campo y lugar, 4: precio y plazas («25 € · Quedan 4 plazas») */
            sprintf(__('Partida de airsoft «%1$s» el %2$s en %3$s. %4$s. Inscríbete online.', 'plairsoft-integration'), $name, $when, $where, $extras),
            /* translators: descripción SEO corta de una partida. 1: nombre de la partida, 2: cuándo (sábado 10 de octubre de 10:00 a 14:00), 3: campo (y lugar), 4: precio y plazas («25 € · Quedan 4 plazas») */
            sprintf(__('Airsoft «%1$s» el %2$s en %3$s. %4$s.', 'plairsoft-integration'), $name, $when, $where, $extras),
            /* translators: descripción SEO corta de una partida. 1: nombre de la partida, 2: cuándo (sábado 10 de octubre de 10:00 a 14:00), 3: campo (y lugar), 4: precio y plazas («25 € · Quedan 4 plazas») */
            sprintf(__('Airsoft «%1$s» el %2$s en %3$s. %4$s.', 'plairsoft-integration'), $name, $when, $brand, $extras),
            /* translators: descripción SEO mínima de una partida. 1: nombre de la partida, 2: campo y lugar */
            sprintf(__('Partida de airsoft «%1$s» en %2$s.', 'plairsoft-integration'), $name, $where),
        ], 156);
    }

    /** ¿Fuera del índice? La página sin partida, una partida que no existe, terminada o cancelada. */
    private static function noindex(): bool {
        $g = self::game();
        $end = $g ? self::date($g['endAt'] ?? ($g['startAt'] ?? null)) : null;
        return !$g
            || in_array((int) ($g['status'] ?? 0), [1, 2], true)
            || ($end && $end < new DateTime('now', wp_timezone()));
    }

    /** Robots en forma de array clave → valor (Yoast y Rank Math). */
    public static function robots($robots) {
        if (!is_array($robots) || !self::is_detail_page()) {
            return $robots;
        }
        $robots['index'] = self::noindex() ? 'noindex' : 'index';
        $robots['follow'] = 'follow';
        return $robots;
    }

    /** Robots de All in One SEO: atributos con su nombre como clave ('noindex' => 'noindex'). */
    public static function aioseo_robots($attributes) {
        if (!is_array($attributes) || !self::is_detail_page()) {
            return $attributes;
        }
        if (self::noindex()) {
            $attributes['noindex'] = 'noindex';
            unset($attributes['index']);
        } else {
            unset($attributes['noindex']);
        }
        unset($attributes['nofollow']);
        return $attributes;
    }

    /** Open Graph y Twitter de All in One SEO: array etiqueta → valor. */
    public static function aioseo_social($tags) {
        if (!is_array($tags) || !self::game()) {
            return $tags;
        }
        $prefix = array_key_exists('twitter:card', $tags) || array_key_exists('twitter:title', $tags) ? 'twitter:' : 'og:';
        $tags[$prefix . 'title'] = self::title_text();
        $tags[$prefix . 'description'] = self::description_text();
        if ($prefix === 'og:') {
            $tags['og:url'] = self::game_url(self::game());
            $tags['og:type'] = 'article';
        }
        if ($cover = self::cover()) {
            $tags[$prefix . 'image'] = $cover;
        }
        return $tags;
    }

    /** SEOPress filtra la etiqueta <link rel="canonical"> entera: se cambia su href. */
    public static function seopress_canonical($tag) {
        $g = self::game();
        if (!$g || !is_string($tag)) return $tag;
        return '<link rel="canonical" href="' . esc_url(self::game_url($g)) . '">';
    }

    /** SEOPress filtra el <meta name="robots"> entero. */
    public static function seopress_robots($tag) {
        if (!is_string($tag) || !self::is_detail_page()) return $tag;
        return self::noindex() ? '<meta name="robots" content="noindex, follow">' . "\n" : $tag;
    }

    /** SEOPress filtra cada etiqueta social entera: se cambia su content por el de la partida. */
    public static function seopress_social($tag) {
        $g = self::game();
        if (!$g || !is_string($tag) || !preg_match('/(property|name)="([^"]+)"/', $tag, $m)) return $tag;
        $values = [
            'og:title'            => self::title_text(),
            'og:description'      => self::description_text(),
            'og:url'              => self::game_url($g),
            'twitter:title'       => self::title_text(),
            'twitter:description' => self::description_text(),
        ];
        if (!isset($values[$m[2]])) return $tag;
        $value = $m[2] === 'og:url' ? esc_url($values[$m[2]]) : esc_attr($values[$m[2]]);
        return '<meta ' . $m[1] . '="' . esc_attr($m[2]) . '" content="' . $value . '">' . "\n";
    }

    /**
     * The SEO Framework pinta todas sus etiquetas desde una lista (id → atributos): la canonical,
     * los robots y las de Open Graph y Twitter se cambian ahí por las de la partida.
     */
    public static function tsf_render_data($tags) {
        $g = self::game();
        if (!is_array($tags) || !$g) {
            return $tags;
        }
        $values = [
            'og:title'            => self::title_text(),
            'og:description'      => self::description_text(),
            'og:url'              => self::game_url($g),
            'twitter:title'       => self::title_text(),
            'twitter:description' => self::description_text(),
        ];
        foreach ($tags as $id => $tag) {
            if (!is_array($tag) || !is_array($tag['attributes'] ?? null)) continue;
            $a = $tag['attributes'];
            if (($a['rel'] ?? '') === 'canonical') {
                $tags[$id]['attributes']['href'] = self::game_url($g);
            } elseif (($a['name'] ?? '') === 'robots' && self::noindex()) {
                $tags[$id]['attributes']['content'] = 'noindex,follow';
            } elseif (isset($values[$a['property'] ?? ($a['name'] ?? '')])) {
                $tags[$id]['attributes']['content'] = $values[$a['property'] ?? $a['name']];
            }
        }
        return $tags;
    }

    public static function og_image($container): void {
        $url = self::cover();
        if ($url && is_object($container) && method_exists($container, 'add_image')) {
            $container->add_image(['url' => $url]);
        }
    }

    /**
     * Sin plugin de SEO, la descripción, Open Graph y Twitter de la partida los pinta el plugin
     * (con uno, los pinta él con lo que se le da por sus filtros: así no salen dos veces).
     */
    public static function print_head(): void {
        $g = self::game();
        if (!$g || self::seo_plugin() !== '') return;
        $title = self::title_text();
        $desc  = self::description_text();
        $url   = self::game_url($g);
        $cover = self::cover();
        $tags = [
            ['name', 'description', $desc],
            ['property', 'og:type', 'article'],
            ['property', 'og:title', $title],
            ['property', 'og:description', $desc],
            ['property', 'og:url', $url],
            ['property', 'og:site_name', get_bloginfo('name')],
            ['property', 'og:locale', get_locale()],
            ['name', 'twitter:card', $cover ? 'summary_large_image' : 'summary'],
            ['name', 'twitter:title', $title],
            ['name', 'twitter:description', $desc],
        ];
        if ($cover) {
            $tags[] = ['property', 'og:image', $cover];
            $tags[] = ['name', 'twitter:image', $cover];
        }
        foreach ($tags as [$attr, $name, $content]) {
            $value = in_array($name, ['og:url', 'og:image', 'twitter:image'], true) ? esc_url($content) : esc_attr($content);
            echo '<meta ' . esc_attr($attr) . '="' . esc_attr($name) . '" content="' . $value . '" />' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $value escapado justo arriba según su tipo
        }
    }

    /* ─────────────────────────────────────────────
       Schema: SportsEvent
       ───────────────────────────────────────────── */

    public static function schema_webpage(array $data): array {
        if ($g = self::game()) {
            $data['name'] = self::title_text();
            $data['description'] = self::description_text();
            $data['url'] = $data['@id'] = self::game_url($g);
        }
        return $data;
    }

    /** El SportsEvent dentro del grafo de Yoast. */
    public static function schema_graph(array $graph, $context = null): array {
        $event = self::event();
        if ($event) {
            $graph[] = $event;
        }
        return $graph;
    }

    /**
     * El SportsEvent en su propio JSON-LD, salvo con Yoast (va en su grafo). Ningún plugin de SEO
     * pinta un SportsEvent de la partida, así que no sale dos veces.
     */
    public static function print_schema(): void {
        if (self::seo_plugin() === 'yoast' || !($event = self::event())) return;
        $json = wp_json_encode(['@context' => 'https://schema.org'] + $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
        if ($json) {
            echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON con JSON_HEX_TAG: no puede cerrar el script
        }
    }

    /** El SportsEvent de la partida de la página, o null. */
    private static function event(): ?array {
        $g = self::game();
        if (!$g) {
            return null;
        }
        $f     = self::field();
        $url   = self::game_url($g);
        $start = self::date($g['startAt'] ?? null);
        $end   = self::date($g['endAt'] ?? null);
        if (!$start) {
            return null;
        }
        $status = (int) ($g['status'] ?? 0);
        $max    = (int) ($g['maxPlayers'] ?? 0);
        $price  = isset($g['finalPrice']['finalPrice']) ? (float) $g['finalPrice']['finalPrice'] : (float) ($g['price'] ?? 0);

        $event = [
            '@type'               => 'SportsEvent',
            '@id'                 => $url . '#event',
            'name'                => $g['name'] ?? __('Partida de airsoft', 'plairsoft-integration'),
            'sport'               => 'Airsoft',
            'url'                 => $url,
            'mainEntityOfPage'    => ['@id' => $url],
            'startDate'           => $start->format(DATE_ATOM),
            'eventStatus'         => $status === 2 ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'location'            => array_filter([
                '@type'   => 'Place',
                'name'    => $f['name'] ?? get_bloginfo('name'),
                'address' => array_filter([
                    '@type'           => 'PostalAddress',
                    'streetAddress'   => $f['address'] ?? '',
                    'addressLocality' => $f['city']['name'] ?? '',
                    'addressRegion'   => $f['state']['name'] ?? '',
                    // Sin país, se omite: con campos en 15 países, poner España sería mentirle a Google
                    'addressCountry'  => plairsoft_country_code($f),
                ]),
                'geo' => isset($f['latitude'], $f['longitude']) ? ['@type' => 'GeoCoordinates', 'latitude' => (float) $f['latitude'], 'longitude' => (float) $f['longitude']] : null,
            ]),
            'organizer' => array_filter([
                '@type' => 'Organization',
                'name'  => $f['name'] ?? get_bloginfo('name'),
                'url'   => home_url('/'),
                'telephone' => $f['phone'] ?? null,
                'email' => $f['email'] ?? null,
            ]),
        ];
        if ($end) {
            $event['endDate'] = $end->format(DATE_ATOM);
        }
        if ($cover = self::cover()) {
            $event['image'] = [$cover];
        }
        if (!empty($g['description'])) {
            $event['description'] = mb_substr(trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($g['description']))), 0, 500);
        }
        if ($max) {
            $event['maximumAttendeeCapacity']   = $max;
            // Con gente en la lista de espera la partida está llena para el público; y si el campo
            // oculta cuántos van, no se publica
            if (!plairsoft_hides_player_count($g)) $event['remainingAttendeeCapacity'] = (int) plairsoft_free_spots($g);
        }
        $event['offers'] = [
            '@type'         => 'Offer',
            'url'           => $url,
            'price'         => round($price, 2),
            'priceCurrency' => plairsoft_currency($g),
            'availability'  => plairsoft_is_full($g) || !empty($g['isSignUpClosed']) ? 'https://schema.org/SoldOut' : 'https://schema.org/InStock',
            'validFrom'     => (clone $start)->modify('-60 days')->format(DATE_ATOM),
        ];
        return $event;
    }

    /* ─────────────────────────────────────────────
       Sitemap de partidas
       ───────────────────────────────────────────── */

    /** Próximas partidas del campo, para los sitemaps. */
    public static function upcoming(): array {
        $api = self::api();
        if (!$api) {
            return [];
        }
        $result = $api->get_games((int) get_option('plairsoft_field_id'), ['limit' => 100]);
        if (is_wp_error($result)) {
            return [];
        }
        $now = time();
        return array_values(array_filter($result['data'] ?? [], fn($g) =>
            (int) ($g['status'] ?? 0) === 0 && !empty($g['startAt']) && strtotime($g['startAt']) > $now
        ));
    }

    private static function sitemap_xml(): string {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (self::upcoming() as $g) {
            $xml .= "\t<url>\n\t\t<loc>" . esc_url(self::game_url($g)) . "</loc>\n\t</url>\n";
        }
        return $xml . '</urlset>';
    }

    private static function sitemap_url(): string {
        return home_url('/' . self::SITEMAP_PATH);
    }

    /** El sitemap de Yoast, y el proveedor del sitemap de WordPress (wp-sitemap.xml). */
    public static function register_sitemap(): void {
        if (!empty($GLOBALS['wpseo_sitemaps']) && method_exists($GLOBALS['wpseo_sitemaps'], 'register_sitemap')) {
            $GLOBALS['wpseo_sitemaps']->register_sitemap('partidas', function () {
                $GLOBALS['wpseo_sitemaps']->set_sitemap(preg_replace('/^<\?xml[^>]*>\s*/', '', self::sitemap_xml()));
            });
        }
        // Sin plugin de SEO, el de WordPress (los plugins de SEO lo apagan y usan el suyo)
        if (function_exists('wp_register_sitemap_provider') && class_exists('WP_Sitemaps_Provider') && self::api()) {
            require_once PLAIRSOFT_PLUGIN_DIR . 'includes/class-plairsoft-sitemap-provider.php';
            wp_register_sitemap_provider('plairsoft', new Plairsoft_Sitemap_Provider());
        }
    }

    /** El sitemap de las partidas en el índice de Yoast y de Rank Math (mismo formato). */
    public static function sitemap_index($index) {
        if (!self::api() || !is_string($index)) {
            return $index;
        }
        return $index . "\t<sitemap>\n\t\t<loc>" . esc_url(self::sitemap_url()) . "</loc>\n\t</sitemap>\n";
    }

    /** En el índice de All in One SEO. */
    public static function aioseo_sitemap_indexes($indexes) {
        if (!self::api() || !is_array($indexes)) {
            return $indexes;
        }
        $indexes[] = ['loc' => self::sitemap_url(), 'lastmod' => gmdate('c'), 'count' => count(self::upcoming())];
        return $indexes;
    }

    /** La página de la ficha sin partida no va en los sitemaps: van las partidas. */
    public static function exclude_detail_page($ids) {
        $detail = (int) get_option(Plairsoft_Pages::GAME_DETAIL_OPTION);
        return $detail ? array_merge((array) $ids, [$detail]) : $ids;
    }

    public static function core_sitemap_exclude_detail($args, $post_type) {
        if ($post_type === 'page' && ($detail = (int) get_option(Plairsoft_Pages::GAME_DETAIL_OPTION))) {
            $args['post__not_in'] = array_merge((array) ($args['post__not_in'] ?? []), [$detail]); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- una sola página, en la consulta del sitemap
        }
        return $args;
    }

    /**
     * /partidas-sitemap.xml lo sirve el plugin con cualquier plugin de SEO menos Yoast (que lo
     * sirve él) y sin ninguno (va en el de WordPress). Antes de que el plugin de SEO mire la URL.
     */
    public static function serve_sitemap(): void {
        $plugin = self::seo_plugin();
        if ($plugin === '' || $plugin === 'yoast') return;
        $path = trim((string) wp_parse_url(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), PHP_URL_PATH), '/');
        $home = trim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ($home !== '' && str_starts_with($path, $home . '/')) $path = substr($path, strlen($home) + 1);
        if ($path !== self::SITEMAP_PATH || !self::api()) return;
        status_header(200);
        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex, follow');
        echo self::sitemap_xml(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML hecho arriba con esc_url
        exit;
    }

    /** Con un plugin de SEO cuyo índice no se puede ampliar, el sitemap de las partidas se anuncia en robots.txt. */
    public static function robots_txt($output, $public) {
        if (!$public || !self::api() || !in_array(self::seo_plugin(), ['seopress', 'tsf', 'other'], true)) return $output;
        return rtrim((string) $output) . "\nSitemap: " . esc_url_raw(self::sitemap_url()) . "\n";
    }
}
