<?php
if (!defined('ABSPATH')) exit;

class Plairsoft_Skins {

    public static function get_skins(): array {
        return [
            'default' => [
                'label'       => 'Plairsoft',
                'description' => __('Estilo por defecto de Plairsoft', 'plairsoft-integration'),
                'vars'        => [
                    'primary'      => '#9A8866',
                    'secondary'    => '#080A09',
                    'bg'           => '#ffffff',
                    'text'         => '#1a1a1a',
                    'radius'       => '8',
                    'font_heading' => 'inherit',
                    'font_body'    => 'inherit',
                ],
                'extra_css' => '',
            ],
        ];
    }

    public static function get_skin_css(string $skin_id): string {
        $skins = self::get_skins();
        if (!isset($skins[$skin_id])) return '';
        return $skins[$skin_id]['extra_css'] ?? '';
    }

    public static function get_skin_vars(string $skin_id): array {
        $skins = self::get_skins();
        if (!isset($skins[$skin_id])) return [];
        return $skins[$skin_id]['vars'] ?? [];
    }
}
