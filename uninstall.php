<?php
/**
 * Al borrar el plugin desde Plugins: fuera ajustes, credenciales, sesiones y cachés.
 *
 * Se conservan a propósito:
 * - las páginas del calendario y de la partida (son contenido del sitio y pueden estar en menús);
 * - los leads (tipo de entrada plairsoft_lead): son datos del campo y borrarlos no tiene vuelta.
 *   Si hay que eliminarlos, se hace desde Plairsoft → Leads antes de borrar el plugin.
 */
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

foreach ([
    'plairsoft_api_key',
    'plairsoft_field_id',
    'plairsoft_client_id',
    'plairsoft_client_secret',
    'plairsoft_style_settings',
    'plairsoft_calendar_page_id',
    'plairsoft_game_detail_page_id',
    'plairsoft_rewrite_signature',
    'plairsoft_detail_uri',
    'plairsoft_old_detail_uris',
    'plairsoft_cache_gen',
    'plairsoft_cache_flush',
    'plairsoft_api_status',
    'plairsoft_send_site_info',
] as $plairsoft_option) {
    delete_option($plairsoft_option);
}
delete_metadata('user', 0, 'plairsoft_auto_update_notice_dismissed', '', true);

// Transients: caché de la API, sesiones de jugadores, oEmbed y contadores
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- borrado único al desinstalar
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('_transient_plairsoft_') . '%',
        $wpdb->esc_like('_transient_timeout_plairsoft_') . '%'
    )
);

// La llamada diaria a Plairsoft (Plairsoft_Site_Info)
wp_clear_scheduled_hook('plairsoft_daily_contact');

flush_rewrite_rules(false);
