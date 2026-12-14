<?php
if (!defined('ABSPATH')) exit;

class Plairsoft_Skins {

    public static function get_skins(): array {
        return [
            'default' => [
                'label'       => 'Plairsoft',
                'description' => __('Estilo por defecto de Plairsoft', 'plairsoft-integration'),
                'vars'        => [
                    // Los de la marca (plairsoft-diseno, juego claro): PLAIRSOFT_STYLE_DEFAULTS
                    'primary'      => '#A08B65',
                    'secondary'    => '#0A0B0B',
                    'bg'           => '#FFFFFF',
                    'text'         => '#15130F',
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
