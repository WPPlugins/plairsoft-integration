<?php
if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery -- $_GET solo filtra el listado del admin (las acciones con efecto usan check_admin_referer); las consultas son recuentos del admin con los valores preparados: solo se interpolan nombres de tabla de $wpdb.

/**
 * Leads de las webs "powered by Plairsoft".
 *
 * Cualquier formulario de la web registra sus envíos con Plairsoft_Leads::record().
 * Aquí se guardan, se cuentan y se exportan (Plairsoft → Leads).
 *
 * Consentimientos (RGPD art. 6.1.a y 7, LSSI art. 21):
 * - consent_privacy: aceptar la política de privacidad para tratar la consulta. Obligatorio.
 * - consent_plairsoft: cesión de los datos a Plairsoft para comunicaciones sobre airsoft.
 *   OPCIONAL, casilla aparte y desmarcada. Solo los leads con este consentimiento se
 *   pueden ceder; el resto cuentan como lead pero no salen de la web.
 * Con cada lead se guarda el texto exacto aceptado y la fecha, como prueba del consentimiento.
 */
class Plairsoft_Leads {

    const POST_TYPE       = 'plairsoft_lead';
    const CONSENT_VERSION = '2026-09-13b';

    /** Titular al que se ceden los datos (datos de su propia política de privacidad). */
    const PLAIRSOFT_ENTITY = [
        'name'    => 'ROILAB INTELLIGENCE, S.L. (Plairsoft)',
        'cif'     => 'B13853015',
        'address' => 'Avenida Tenerife 2, planta 3, puerta 2, 28703 San Sebastián de los Reyes (Madrid)',
        'email'   => 'info@plairsoft.com',
        'privacy' => 'https://plairsoft.com/politica-de-privacidad',
    ];

    public static function init(): void {
        add_action('init', [self::class, 'register_post_type']);
        add_action('admin_menu', [self::class, 'register_menu'], 20);
        add_action('admin_post_plairsoft_leads_export', [self::class, 'export_csv']);
        add_action('admin_post_plairsoft_leads_delete', [self::class, 'delete_lead']);
        add_action('wp_dashboard_setup', [self::class, 'dashboard_widget']);
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'register_eraser']);
    }

    public static function register_post_type(): void {
        register_post_type(self::POST_TYPE, [
            'label'           => __('Leads', 'plairsoft-integration'),
            'public'          => false,
            'show_ui'         => false,
            'supports'        => ['title'],
            'capability_type' => 'post',
            'map_meta_cap'    => true,
        ]);
    }

    /* ─────────────────────────────────────────────
       API para los formularios
       ───────────────────────────────────────────── */

    /**
     * Texto de la casilla de cesión. Corto a propósito: el detalle (titular, finalidad,
     * derechos) está en la política de privacidad, enlazada desde la propia casilla.
     * Es el texto que se guarda como prueba junto a la versión del consentimiento.
     */
    public static function plairsoft_consent_text(): string {
        return apply_filters('plairsoft_lead_consent_text', __('Quiero recibir novedades de airsoft.', 'plairsoft-integration'));
    }

    /** Casilla opcional de cesión, desmarcada. $id único por formulario. */
    public static function plairsoft_consent_field(string $id, string $name = 'plairsoft_consent'): string {
        $privacy = get_privacy_policy_url() ?: home_url('/politica-de-privacidad/');
        return sprintf(
            '<div class="plairsoft-lead-consent"><input type="checkbox" id="%1$s" name="%2$s" value="1"><label for="%1$s">%3$s <span class="plairsoft-lead-consent__optional">%4$s</span></label></div>',
            esc_attr($id),
            esc_attr($name),
            esc_html(self::plairsoft_consent_text()),
            wp_kses(sprintf(
                /* translators: %s: URL de la política de privacidad (sección de la cesión a Plairsoft) */
                __('(opcional · <a href="%s">más info</a>)', 'plairsoft-integration'),
                esc_url($privacy . '#cesion-plairsoft')
            ), ['a' => ['href' => []]])
        );
    }

    /**
     * Registra un lead.
     *
     * @param array{
     *   form: string, form_label?: string, name?: string, email?: string, phone?: string,
     *   fields?: array<string,string>, consent_privacy: bool, consent_plairsoft: bool,
     *   privacy_text?: string, source_url?: string
     * } $args
     */
    public static function record(array $args): int {
        $args = wp_parse_args($args, [
            'form'              => 'contacto',
            'form_label'        => '',
            'name'              => '',
            'email'             => '',
            'phone'             => '',
            'fields'            => [],
            'consent_privacy'   => false,
            'consent_plairsoft' => false,
            'privacy_text'      => '',
            'source_url'        => '',
        ]);

        $id = wp_insert_post([
            'post_type'   => self::POST_TYPE,
            'post_status' => 'private',
            'post_title'  => sanitize_text_field(($args['form_label'] ?: $args['form']) . ' · ' . $args['name']),
        ]);
        if (is_wp_error($id) || !$id) {
            return 0;
        }

        $meta = [
            '_pl_form'              => sanitize_key($args['form']),
            '_pl_form_label'        => sanitize_text_field($args['form_label'] ?: $args['form']),
            '_pl_name'              => sanitize_text_field($args['name']),
            '_pl_email'             => sanitize_email($args['email']),
            '_pl_phone'             => sanitize_text_field($args['phone']),
            '_pl_fields'            => wp_json_encode(array_map('sanitize_textarea_field', (array) $args['fields']), JSON_UNESCAPED_UNICODE),
            '_pl_consent_privacy'   => $args['consent_privacy'] ? 1 : 0,
            '_pl_consent_plairsoft' => $args['consent_plairsoft'] ? 1 : 0,
            '_pl_consent_version'   => self::CONSENT_VERSION,
            '_pl_consent_texts'     => wp_json_encode(array_filter([
                'privacidad' => $args['consent_privacy'] ? sanitize_text_field($args['privacy_text']) : '',
                'plairsoft'  => $args['consent_plairsoft'] ? self::plairsoft_consent_text() : '',
            ]), JSON_UNESCAPED_UNICODE),
            '_pl_source_url'        => esc_url_raw($args['source_url']),
            '_pl_ip'                => wp_privacy_anonymize_ip(sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''))),
        ];
        foreach ($meta as $key => $value) {
            update_post_meta($id, $key, $value);
        }

        delete_transient('plairsoft_leads_month');
        do_action('plairsoft_lead_recorded', $id, $args);
        return (int) $id;
    }

    /* ─────────────────────────────────────────────
       Consultas
       ───────────────────────────────────────────── */

    public static function counts(): array {
        global $wpdb;
        $type = self::POST_TYPE;
        $base = "FROM {$wpdb->posts} p WHERE p.post_type = %s AND p.post_status = 'private'";
        $consent_join = "FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_pl_consent_plairsoft' AND m.meta_value = '1' WHERE p.post_type = %s AND p.post_status = 'private'";

        $month_start = wp_date('Y-m-01 00:00:00');
        $days30      = wp_date('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS);

        $by_form = $wpdb->get_results($wpdb->prepare(
            "SELECT m.meta_value AS form, COUNT(*) AS total FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_pl_form_label' WHERE p.post_type = %s AND p.post_status = 'private' GROUP BY m.meta_value ORDER BY total DESC",
            $type
        ), ARRAY_A);

        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) $base", $type));
        $consent = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) $consent_join", $type));

        return [
            'total'   => $total,
            'month'   => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) $base AND p.post_date >= %s", $type, $month_start)),
            'days30'  => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) $base AND p.post_date >= %s", $type, $days30)),
            'consent' => $consent,
            'consent_pct' => $total ? round($consent / $total * 100) : 0,
            'by_form' => $by_form,
        ];
    }

    /** @return WP_Post[] */
    public static function query(array $filters, int $limit = -1, int $paged = 1): array {
        $meta_query = [];
        if (!empty($filters['form'])) {
            $meta_query[] = ['key' => '_pl_form', 'value' => sanitize_key($filters['form'])];
        }
        if (!empty($filters['consent'])) {
            $meta_query[] = ['key' => '_pl_consent_plairsoft', 'value' => '1'];
        }
        $date_query = [];
        if (!empty($filters['from'])) {
            $date_query['after'] = sanitize_text_field($filters['from']);
        }
        if (!empty($filters['to'])) {
            $date_query['before'] = sanitize_text_field($filters['to']) . ' 23:59:59';
        }
        if ($date_query) {
            $date_query['inclusive'] = true;
        }

        return get_posts([
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'private',
            'posts_per_page' => $limit,
            'paged'          => $paged,
            'orderby'        => 'date',
            'order'          => 'DESC',
            'meta_query'     => $meta_query,
            'date_query'     => $date_query ? [$date_query] : [],
        ]);
    }

    public static function row(WP_Post $post): array {
        $m = fn(string $k) => get_post_meta($post->ID, $k, true);
        return [
            'id'         => $post->ID,
            'date'       => get_post_time('Y-m-d H:i', false, $post),
            'form'       => $m('_pl_form_label') ?: $m('_pl_form'),
            'name'       => $m('_pl_name'),
            'email'      => $m('_pl_email'),
            'phone'      => $m('_pl_phone'),
            'fields'     => json_decode((string) $m('_pl_fields'), true) ?: [],
            'privacy'    => (bool) $m('_pl_consent_privacy'),
            'plairsoft'  => (bool) $m('_pl_consent_plairsoft'),
            'texts'      => json_decode((string) $m('_pl_consent_texts'), true) ?: [],
            'version'    => $m('_pl_consent_version'),
            'source'     => $m('_pl_source_url'),
        ];
    }

    private static function forms(): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT m1.meta_value AS slug, m2.meta_value AS label FROM {$wpdb->posts} p
             JOIN {$wpdb->postmeta} m1 ON m1.post_id = p.ID AND m1.meta_key = '_pl_form'
             JOIN {$wpdb->postmeta} m2 ON m2.post_id = p.ID AND m2.meta_key = '_pl_form_label'
             WHERE p.post_type = %s",
            self::POST_TYPE
        ), ARRAY_A);
    }

    /* ─────────────────────────────────────────────
       Panel
       ───────────────────────────────────────────── */

    /** Leads de este mes para el globo del menú: una consulta cacheada, no los cinco recuentos. */
    private static function month_count(): int {
        $cached = get_transient('plairsoft_leads_month');
        if ($cached !== false) return (int) $cached;
        global $wpdb;
        $count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'private' AND post_date >= %s",
            self::POST_TYPE,
            wp_date('Y-m-01 00:00:00')
        ));
        set_transient('plairsoft_leads_month', $count, HOUR_IN_SECONDS);
        return $count;
    }

    public static function register_menu(): void {
        $count = current_user_can('manage_options') ? self::month_count() : 0;
        $label = __('Leads', 'plairsoft-integration') . ($count ? ' <span class="awaiting-mod">' . (int) $count . '</span>' : '');
        add_submenu_page('plairsoft', __('Leads', 'plairsoft-integration'), $label, 'manage_options', 'plairsoft-leads', [self::class, 'render_page']);
    }

    private static function current_filters(): array {
        return [
            'form'    => sanitize_key($_GET['form'] ?? ''),
            'from'    => preg_match('/^\d{4}-\d{2}-\d{2}$/', $from = sanitize_text_field(wp_unslash($_GET['from'] ?? ''))) ? $from : '',
            'to'      => preg_match('/^\d{4}-\d{2}-\d{2}$/', $to = sanitize_text_field(wp_unslash($_GET['to'] ?? ''))) ? $to : '',
            'consent' => !empty($_GET['consent']) ? 1 : 0,
        ];
    }

    public static function render_page(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        $c       = self::counts();
        $filters = self::current_filters();
        $paged   = max(1, absint(wp_unslash($_GET['paged'] ?? 1)));
        $per     = 25;
        $leads   = self::query($filters, $per + 1, $paged);
        $more    = count($leads) > $per;
        $leads   = array_slice($leads, 0, $per);
        $base    = admin_url('admin.php?page=plairsoft-leads');
        $export  = wp_nonce_url(add_query_arg(array_filter($filters) + ['action' => 'plairsoft_leads_export'], admin_url('admin-post.php')), 'plairsoft_leads_export');
        ?>
        <div class="wrap plairsoft-leads">
            <h1 class="wp-heading-inline"><?php esc_html_e('Leads', 'plairsoft-integration'); ?></h1>
            <a href="<?php echo esc_url($export); ?>" class="page-title-action"><?php esc_html_e('Exportar CSV', 'plairsoft-integration'); ?></a>
            <p class="description"><?php echo wp_kses(__('Envíos de los formularios de esta web. Solo los marcados con <strong>cesión a Plairsoft</strong> pueden compartirse con Plairsoft; el resto se usan únicamente para responder la consulta.', 'plairsoft-integration'), ['strong' => []]); ?></p>

            <?php if (isset($_GET['deleted'])) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Lead eliminado.', 'plairsoft-integration'); ?></p></div>
            <?php endif; ?>

            <div class="plairsoft-leads__stats">
                <div><strong><?php echo esc_html(number_format_i18n($c['total'])); ?></strong><span><?php esc_html_e('Total', 'plairsoft-integration'); ?></span></div>
                <div><strong><?php echo esc_html(number_format_i18n($c['month'])); ?></strong><span><?php esc_html_e('Este mes', 'plairsoft-integration'); ?></span></div>
                <div><strong><?php echo esc_html(number_format_i18n($c['days30'])); ?></strong><span><?php esc_html_e('Últimos 30 días', 'plairsoft-integration'); ?></span></div>
                <div><strong><?php echo esc_html(number_format_i18n($c['consent'])); ?></strong><span><?php echo esc_html(sprintf(/* translators: %s: porcentaje de leads con cesión a Plairsoft (sin el signo %) */ __('Con cesión a Plairsoft (%s%%)', 'plairsoft-integration'), $c['consent_pct'])); ?></span></div>
                <?php foreach ($c['by_form'] as $f) : ?>
                    <div><strong><?php echo esc_html(number_format_i18n($f['total'])); ?></strong><span><?php echo esc_html($f['form']); ?></span></div>
                <?php endforeach; ?>
            </div>

            <form method="get" class="plairsoft-leads__filters">
                <input type="hidden" name="page" value="plairsoft-leads">
                <label><?php esc_html_e('Formulario', 'plairsoft-integration'); ?>
                    <select name="form">
                        <option value=""><?php esc_html_e('Todos', 'plairsoft-integration'); ?></option>
                        <?php foreach (self::forms() as $f) : ?>
                            <option value="<?php echo esc_attr($f['slug']); ?>" <?php selected($filters['form'], $f['slug']); ?>><?php echo esc_html($f['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label><?php esc_html_e('Desde', 'plairsoft-integration'); ?> <input type="date" name="from" value="<?php echo esc_attr($filters['from']); ?>"></label>
                <label><?php esc_html_e('Hasta', 'plairsoft-integration'); ?> <input type="date" name="to" value="<?php echo esc_attr($filters['to']); ?>"></label>
                <label><input type="checkbox" name="consent" value="1" <?php checked($filters['consent'], 1); ?>> <?php esc_html_e('Solo con cesión a Plairsoft', 'plairsoft-integration'); ?></label>
                <button class="button"><?php esc_html_e('Filtrar', 'plairsoft-integration'); ?></button>
                <?php if (array_filter($filters)) : ?><a class="button-link" href="<?php echo esc_url($base); ?>"><?php esc_html_e('Quitar filtros', 'plairsoft-integration'); ?></a><?php endif; ?>
            </form>

            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Fecha', 'plairsoft-integration'); ?></th><th><?php esc_html_e('Formulario', 'plairsoft-integration'); ?></th><th><?php esc_html_e('Contacto', 'plairsoft-integration'); ?></th><th><?php esc_html_e('Mensaje', 'plairsoft-integration'); ?></th><th><?php esc_html_e('Consentimientos', 'plairsoft-integration'); ?></th><th></th></tr></thead>
                <tbody>
                <?php if (!$leads) : ?>
                    <tr><td colspan="6"><?php echo esc_html(array_filter($filters) ? __('Todavía no hay leads con estos filtros.', 'plairsoft-integration') : __('Todavía no hay leads.', 'plairsoft-integration')); ?></td></tr>
                <?php endif; ?>
                <?php foreach ($leads as $post) : $r = self::row($post); ?>
                    <tr>
                        <td><?php echo esc_html($r['date']); ?></td>
                        <td><?php echo esc_html($r['form']); ?></td>
                        <td>
                            <strong><?php echo esc_html($r['name']); ?></strong><br>
                            <?php if ($r['email']) : ?><a href="mailto:<?php echo esc_attr($r['email']); ?>"><?php echo esc_html($r['email']); ?></a><br><?php endif; ?>
                            <?php echo esc_html($r['phone']); ?>
                        </td>
                        <td>
                            <details><summary><?php echo esc_html(wp_trim_words(implode(' · ', $r['fields']), 12)); ?></summary>
                                <dl class="plairsoft-leads__fields">
                                    <?php foreach ($r['fields'] as $label => $value) : ?><dt><?php echo esc_html($label); ?></dt><dd><?php echo nl2br(esc_html($value)); ?></dd><?php endforeach; ?>
                                    <?php if ($r['source']) : ?><dt><?php esc_html_e('Página', 'plairsoft-integration'); ?></dt><dd><?php echo esc_html($r['source']); ?></dd><?php endif; ?>
                                </dl>
                            </details>
                        </td>
                        <td>
                            <span class="plairsoft-leads__badge <?php echo $r['privacy'] ? 'is-yes' : 'is-no'; ?>"><?php esc_html_e('Privacidad', 'plairsoft-integration'); ?></span>
                            <span class="plairsoft-leads__badge <?php echo $r['plairsoft'] ? 'is-yes' : 'is-no'; ?>"><?php esc_html_e('Cesión Plairsoft', 'plairsoft-integration'); ?></span>
                        </td>
                        <td>
                            <a class="plairsoft-leads__delete" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=plairsoft_leads_delete&lead=' . $r['id']), 'plairsoft_leads_delete_' . $r['id'])); ?>" onclick="return confirm('<?php echo esc_js(__('¿Eliminar este lead? No se puede deshacer.', 'plairsoft-integration')); ?>')"><?php esc_html_e('Eliminar', 'plairsoft-integration'); ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <div class="tablenav"><div class="tablenav-pages">
                <?php if ($paged > 1) : ?><a class="button" href="<?php echo esc_url(add_query_arg(array_filter($filters) + ['paged' => $paged - 1], $base)); ?>">&larr; <?php esc_html_e('Anteriores', 'plairsoft-integration'); ?></a><?php endif; ?>
                <?php if ($more) : ?><a class="button" href="<?php echo esc_url(add_query_arg(array_filter($filters) + ['paged' => $paged + 1], $base)); ?>"><?php esc_html_e('Siguientes', 'plairsoft-integration'); ?> &rarr;</a><?php endif; ?>
            </div></div>
        </div>
        <?php
    }

    public static function dashboard_widget(): void {
        if (!current_user_can('manage_options')) {
            return;
        }
        wp_add_dashboard_widget('plairsoft_leads', __('Leads · Plairsoft', 'plairsoft-integration'), function () {
            $c = self::counts();
            printf(
                '<p style="display:flex;gap:18px;flex-wrap:wrap;margin:0 0 10px"><span><strong style="font-size:22px">%s</strong><br>%s</span><span><strong style="font-size:22px">%s</strong><br>%s</span><span><strong style="font-size:22px">%s</strong><br>%s</span></p><a class="button" href="%s">%s</a>',
                esc_html(number_format_i18n($c['month'])),
                esc_html__('este mes', 'plairsoft-integration'),
                esc_html(number_format_i18n($c['total'])),
                esc_html__('total', 'plairsoft-integration'),
                esc_html(number_format_i18n($c['consent'])),
                esc_html__('con cesión a Plairsoft', 'plairsoft-integration'),
                esc_url(admin_url('admin.php?page=plairsoft-leads')),
                esc_html__('Ver leads', 'plairsoft-integration')
            );
        });
    }

    /* ─────────────────────────────────────────────
       Exportar y borrar
       ───────────────────────────────────────────── */

    public static function export_csv(): void {
        if (!current_user_can('manage_options') || !check_admin_referer('plairsoft_leads_export')) {
            wp_die(esc_html__('No autorizado.', 'plairsoft-integration'), 403);
        }
        $filters = self::current_filters();
        $leads   = self::query($filters);
        $site    = wp_parse_url(home_url(), PHP_URL_HOST);

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="leads-' . sanitize_file_name($site) . '-' . wp_date('Y-m-d') . '.csv"');

        echo "\xEF\xBB\xBF"; // BOM: Excel abre bien tildes y eñes
        $out = fopen('php://output', 'w'); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- flujo de la descarga, no un fichero
        fputcsv($out, [
            __('Fecha', 'plairsoft-integration'),
            __('Web', 'plairsoft-integration'),
            __('Formulario', 'plairsoft-integration'),
            __('Nombre', 'plairsoft-integration'),
            __('Email', 'plairsoft-integration'),
            __('Teléfono', 'plairsoft-integration'),
            __('Datos del formulario', 'plairsoft-integration'),
            __('Consentimiento privacidad', 'plairsoft-integration'),
            __('Cesión a Plairsoft', 'plairsoft-integration'),
            __('Versión consentimiento', 'plairsoft-integration'),
            __('Texto aceptado (cesión)', 'plairsoft-integration'),
            __('Página', 'plairsoft-integration'),
        ], ';');
        foreach ($leads as $post) {
            $r = self::row($post);
            $fields = [];
            foreach ($r['fields'] as $label => $value) {
                $fields[] = $label . ': ' . preg_replace('/\s+/', ' ', $value);
            }
            fputcsv($out, array_map([self::class, 'csv_cell'], [
                $r['date'], $site, $r['form'], $r['name'], $r['email'], $r['phone'],
                implode(' | ', $fields),
                $r['privacy'] ? __('Sí', 'plairsoft-integration') : __('No', 'plairsoft-integration'),
                $r['plairsoft'] ? __('Sí', 'plairsoft-integration') : __('No', 'plairsoft-integration'),
                $r['version'],
                $r['texts']['plairsoft'] ?? '',
                $r['source'],
            ]), ';');
        }
        fclose($out); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- flujo de la descarga, no un fichero
        exit;
    }

    /**
     * Celda de CSV sin fórmulas: lo que escribe un visitante (=, +, -, @, tabulador…) se abriría
     * como fórmula en Excel. Un apóstrofo delante lo deja como texto.
     */
    public static function csv_cell($value): string {
        $value = (string) $value;
        return preg_match('/^[=+\-@\t\r|%]/', $value) ? "'" . $value : $value;
    }

    public static function delete_lead(): void {
        $id = absint($_GET['lead'] ?? 0);
        if (!current_user_can('manage_options') || !check_admin_referer('plairsoft_leads_delete_' . $id)) {
            wp_die(esc_html__('No autorizado.', 'plairsoft-integration'), 403);
        }
        if (get_post_type($id) === self::POST_TYPE) {
            wp_delete_post($id, true);
            delete_transient('plairsoft_leads_month');
        }
        wp_safe_redirect(admin_url('admin.php?page=plairsoft-leads&deleted=1'));
        exit;
    }

    /* ─────────────────────────────────────────────
       Herramientas de privacidad de WordPress (acceso y supresión por email)
       ───────────────────────────────────────────── */

    private static function by_email(string $email): array {
        return get_posts([
            'post_type'      => self::POST_TYPE,
            'post_status'    => 'private',
            'posts_per_page' => -1,
            'meta_query'     => [['key' => '_pl_email', 'value' => sanitize_email($email)]],
        ]);
    }

    public static function register_exporter(array $exporters): array {
        $exporters['plairsoft-leads'] = [
            'exporter_friendly_name' => __('Formularios (Plairsoft Leads)', 'plairsoft-integration'),
            'callback' => function (string $email) {
                $data = [];
                foreach (self::by_email($email) as $post) {
                    $r = self::row($post);
                    $item = [['name' => __('Fecha', 'plairsoft-integration'), 'value' => $r['date']], ['name' => __('Formulario', 'plairsoft-integration'), 'value' => $r['form']], ['name' => __('Nombre', 'plairsoft-integration'), 'value' => $r['name']], ['name' => __('Teléfono', 'plairsoft-integration'), 'value' => $r['phone']]];
                    foreach ($r['fields'] as $label => $value) {
                        $item[] = ['name' => $label, 'value' => $value];
                    }
                    $item[] = ['name' => __('Cesión a Plairsoft', 'plairsoft-integration'), 'value' => $r['plairsoft'] ? __('Sí', 'plairsoft-integration') : __('No', 'plairsoft-integration')];
                    $data[] = ['group_id' => 'plairsoft-leads', 'group_label' => __('Formularios', 'plairsoft-integration'), 'item_id' => 'lead-' . $r['id'], 'data' => $item];
                }
                return ['data' => $data, 'done' => true];
            },
        ];
        return $exporters;
    }

    public static function register_eraser(array $erasers): array {
        $erasers['plairsoft-leads'] = [
            'eraser_friendly_name' => __('Formularios (Plairsoft Leads)', 'plairsoft-integration'),
            'callback' => function (string $email) {
                $posts = self::by_email($email);
                foreach ($posts as $post) {
                    wp_delete_post($post->ID, true);
                }
                return ['items_removed' => count($posts), 'items_retained' => false, 'messages' => [], 'done' => true];
            },
        ];
        return $erasers;
    }
}
