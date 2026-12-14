<?php
if (!defined('ABSPATH')) exit;

/**
 * Las próximas partidas del campo en el sitemap de WordPress (wp-sitemap.xml), para las webs
 * sin plugin de SEO. Se carga solo si existe WP_Sitemaps_Provider (WordPress 5.5+).
 */
class Plairsoft_Sitemap_Provider extends WP_Sitemaps_Provider {

    public function __construct() {
        $this->name        = 'plairsoft';
        $this->object_type = 'partidas';
    }

    public function get_url_list($page_num, $object_subtype = '') {
        if ((int) $page_num !== 1) return [];
        return array_map(static fn(array $g): array => ['loc' => Plairsoft_SEO::game_url($g)], Plairsoft_SEO::upcoming());
    }

    public function get_max_num_pages($object_subtype = '') {
        return Plairsoft_SEO::upcoming() ? 1 : 0;
    }
}
