<?php
if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery -- vaciar los transients propios de una vez (con caché de objetos persistente se usa la generación del prefijo).

class Plairsoft_Cache {

    const TTL_GAMES = MINUTE_IN_SECONDS;         // 1 minute
    const TTL_FIELD = HOUR_IN_SECONDS;           // 1 hour
    const TTL_STALE = DAY_IN_SECONDS;            // copy served while the API is down
    const TTL_DOWN  = 30;                        // don't retry a failing API for this long
    const PREFIX    = 'plairsoft_cache';          // + generación + '_': no se cruza con las sesiones (plairsoft_user_)
    const GEN_OPTION = 'plairsoft_cache_gen';
    const FLUSH_OPTION = 'plairsoft_cache_flush';

    /**
     * Prefijo de las claves. Lleva una generación que flush_all() sube: con una caché de objetos
     * persistente (Redis, Memcached, la de LiteSpeed) los transients no están en wp_options y
     * borrarlos por SQL no hace nada; cambiar el prefijo sí los deja atrás a todos.
     */
    private static function prefix(): string {
        return self::PREFIX . (int) get_option(self::FLUSH_OPTION, 0) . '_';
    }

    public static function get(string $key): mixed {
        return get_transient(self::prefix() . $key);
    }

    public static function set(string $key, mixed $value, int $ttl = self::TTL_GAMES): void {
        set_transient(self::prefix() . $key, $value, $ttl);
    }

    public static function delete(string $key): void {
        delete_transient(self::prefix() . $key);
    }

    /**
     * Generation of the games cache. It goes into the key of every games request, so bumping
     * it invalidates them all at once (after a booking) without deleting rows; the old
     * transients expire on their own in a minute.
     */
    public static function games_gen(): int {
        return (int) get_option(self::GEN_OPTION, 0);
    }

    public static function bump_games(): void {
        update_option(self::GEN_OPTION, self::games_gen() + 1, true);
    }

    /** Toda la caché de la API. Las sesiones de los jugadores no se tocan. */
    public static function flush_all(): void {
        update_option(self::FLUSH_OPTION, (int) get_option(self::FLUSH_OPTION, 0) + 1, true);
        // Sin caché de objetos persistente, además se borran las filas (con ella caducan solas)
        global $wpdb;
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                '_transient_' . $wpdb->esc_like(self::PREFIX) . '%',
                '_transient_timeout_' . $wpdb->esc_like(self::PREFIX) . '%'
            )
        );
    }
}
