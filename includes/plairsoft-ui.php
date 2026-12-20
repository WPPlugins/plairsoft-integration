<?php
/**
 * Piezas de interfaz comunes del plugin: la apariencia con sus valores por defecto (los de la marca), los iconos,
 * el logotipo de Plairsoft, la valoración y la regla del aforo. Lo usan las vistas, los shortcodes y el admin.
 *
 * Los valores por defecto salen del sistema de diseño de Plairsoft (plairsoft-diseno, tokens/tokens.json, juego
 * claro; su salida para el plugin es dist/wordpress/plairsoft-variables.css). Cada web de campo los cambia en
 * Plairsoft → Apariencia: la marca es el punto de partida, no una imposición.
 */
if (!defined('ABSPATH')) exit;

/** Apariencia por defecto: la de la marca (juego claro). */
const PLAIRSOFT_STYLE_DEFAULTS = [
    'skin'                => 'default',
    'primary_color'       => '#A08B65',
    'secondary_color'     => '#0A0B0B',
    'bg_color'            => '#FFFFFF',
    'text_color'          => '#15130F',
    'border_radius'       => 8,
    'color_status_open'   => '#2F7A45',
    'color_status_closed' => '#B5302F',
    'date_badge_style'    => 'square',
    'price_style'         => 'filled',
    'status_style'        => 'text',
    'card_style'          => 'border',
];

/**
 * Colores que eran el valor por defecto antes de la 1.7.0. Una web que los tiene guardados no los eligió: venían
 * de serie (el selector de color los guarda tal cual al pulsar «Guardar»). Al leer los ajustes pasan a los de
 * ahora; un color elegido a mano se respeta siempre.
 */
const PLAIRSOFT_STYLE_LEGACY = [
    'primary_color'       => ['#9a8866' => '#A08B65'],
    'secondary_color'     => ['#080a09' => '#0A0B0B', '#0a0b0a' => '#0A0B0B'],
    'text_color'          => ['#1a1a1a' => '#15130F'],
    'color_status_open'   => ['#16a34a' => '#2F7A45'],
    'color_status_closed' => ['#dc2626' => '#B5302F'],
    // El precio de la tarjeta «Evento» era rojo de serie: ahora sigue al color principal
    'event_price_color'   => ['#dc2626' => ''],
];

/**
 * Ajustes de apariencia guardados, con la migración suave de los colores antiguos por defecto. No escribe nada:
 * lo guardado cambia cuando el administrador vuelve a guardar la apariencia.
 */
function plairsoft_style_settings(): array {
    $s = get_option('plairsoft_style_settings', []);
    if (!is_array($s)) $s = [];
    foreach (PLAIRSOFT_STYLE_LEGACY as $key => $map) {
        if (!isset($s[$key]) || !is_string($s[$key])) continue;
        $old = strtolower(trim($s[$key]));
        if (array_key_exists($old, $map)) $s[$key] = $map[$old];
    }
    // La única piel que existe es «default» (antes se leía «minimal», que no existe, y no se aplicaba ninguna)
    if (!isset($s['skin']) || !array_key_exists((string) $s['skin'], Plairsoft_Skins::get_skins())) $s['skin'] = 'default';
    return $s;
}

/** Un ajuste de apariencia o, si no está guardado, su valor por defecto de marca. */
function plairsoft_style(array $s, string $key, $fallback = null) {
    if (isset($s[$key]) && $s[$key] !== '') return $s[$key];
    return PLAIRSOFT_STYLE_DEFAULTS[$key] ?? $fallback;
}

/**
 * Color de texto legible sobre un fondo (el de los botones principales): el texto de la marca sobre colores
 * claros, como el caqui, y blanco sobre los oscuros. Se elige el de más contraste (WCAG).
 */
function plairsoft_on_color(string $hex): string {
    $hex = ltrim((string) sanitize_hex_color($hex), '#');
    if (strlen($hex) === 3) $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
    if (strlen($hex) !== 6) return '#15130F';
    $lum = static function (string $h): float {
        $c = [];
        foreach ([0, 2, 4] as $i) {
            $v = hexdec(substr($h, $i, 2)) / 255;
            $c[] = $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    $bg    = $lum($hex);
    $dark  = ($bg + 0.05) / ($lum('15130F') + 0.05);
    $light = 1.05 / ($bg + 0.05);
    return $dark >= $light ? '#15130F' : '#FFFFFF';
}

/**
 * Regla del aforo de Plairsoft: más llena, más verde (plairsoft-diseno, regla.aforo). Para el jugador, poca
 * gente es neutra. Devuelve 'alta' (desde el 75 % o llena), 'media' (del 40 al 75 %) o 'baja'; '' sin límite.
 */
function plairsoft_capacity_level(int $count, int $max): string {
    if ($max <= 0) return '';
    $ratio = max(0, $count) / $max;
    if ($ratio >= 0.75) return 'alta';
    if ($ratio >= 0.4) return 'media';
    return 'baja';
}

/**
 * El nombre de un descuento de `get_price` con `reason: "oferta"` (una oferta del campo que gana al precio de
 * siempre: primera vez en el campo, Premium, premio de la tarjeta): su `motivo`, que el backend manda ya en el
 * idioma de la cuenta, o «Oferta» si no viene.
 */
function plairsoft_offer_label($discount): string {
    $motivo = is_array($discount) && is_string($discount['motivo'] ?? null) ? trim(sanitize_text_field($discount['motivo'])) : '';
    return $motivo !== '' ? $motivo : __('Oferta', 'plairsoft-integration');
}

/** Trazados de los iconos (Lucide, licencia ISC), por nombre. La misma tabla la recibe el JS (plairsoftPublic.icons). */
function plairsoft_icon_paths(): array {
    return [
        'calendar'      => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
        'clock'         => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
        'timer'         => '<line x1="10" x2="14" y1="2" y2="2"/><line x1="12" x2="15" y1="14" y2="11"/><circle cx="12" cy="14" r="8"/>',
        'map-pin'       => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'users'         => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user'          => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'ticket'        => '<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/>',
        'shopping-bag'  => '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'tag'           => '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>',
        'star'          => '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/>',
        'banknote'      => '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>',
        'credit-card'   => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
        'globe'         => '<circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/><path d="M2 12h20"/>',
        'check'         => '<path d="M20 6 9 17l-5-5"/>',
        'circle-check'  => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'circle-x'      => '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>',
        'lock'          => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'alert'         => '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        'info'          => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        'file-text'     => '<path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M10 9H8"/><path d="M16 13H8"/><path d="M16 17H8"/>',
        'hourglass'     => '<path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/><path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/>',
        'x'             => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'minus'         => '<path d="M5 12h14"/>',
        'plus'          => '<path d="M5 12h14"/><path d="M12 5v14"/>',
        'arrow-left'    => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'arrow-right'   => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'chevron-left'  => '<path d="m15 18-6-6 6-6"/>',
        'chevron-right' => '<path d="m9 18 6-6-6-6"/>',
        'shield'        => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'navigation'    => '<polygon points="3 11 22 2 13 21 11 13 3 11"/>',
        'crosshair'     => '<circle cx="12" cy="12" r="10"/><line x1="22" x2="18" y1="12" y2="12"/><line x1="6" x2="2" y1="12" y2="12"/><line x1="12" x2="12" y1="6" y2="2"/><line x1="12" x2="12" y1="22" y2="18"/>',
        'link'          => '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
        'calendar-x'    => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/><path d="m14 14-4 4"/><path d="m10 14 4 4"/>',
    ];
}

/**
 * Un icono como SVG en línea: hereda el color del texto (currentColor) y es decorativo (aria-hidden): si dice
 * algo, el texto de al lado lo dice también. `plairsoftIcon()` es su gemelo en el JS, con la misma tabla.
 */
function plairsoft_icon(string $name, int $size = 16, string $class = ''): string {
    $paths = plairsoft_icon_paths();
    if (!isset($paths[$name])) return '';
    $fill = $name === 'star' ? 'currentColor' : 'none';
    return '<svg class="plairsoft-icon' . ($class !== '' ? ' ' . esc_attr($class) : '') . '" width="' . $size . '" height="' . $size
        . '" viewBox="0 0 24 24" fill="' . $fill . '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'
        . $paths[$name] . '</svg>';
}

/** Etiquetas y atributos de los SVG del plugin (iconos y logotipo), para pasarlos por wp_kses. */
function plairsoft_svg_allowed_html(): array {
    $shape = ['fill' => true, 'stroke' => true, 'd' => true, 'cx' => true, 'cy' => true, 'r' => true, 'x' => true, 'y' => true,
        'x1' => true, 'x2' => true, 'y1' => true, 'y2' => true, 'rx' => true, 'ry' => true, 'width' => true, 'height' => true, 'points' => true];
    return [
        'svg'     => ['class' => true, 'width' => true, 'height' => true, 'viewbox' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true,
            'stroke-linecap' => true, 'stroke-linejoin' => true, 'aria-hidden' => true, 'focusable' => true, 'role' => true, 'aria-label' => true, 'xmlns' => true],
        'path'    => $shape,
        'circle'  => $shape,
        'rect'    => $shape,
        'line'    => $shape,
        'polygon' => $shape,
    ];
}

/** Escribe un icono. */
function plairsoft_the_icon(string $name, int $size = 16, string $class = ''): void {
    echo wp_kses(plairsoft_icon($name, $size, $class), plairsoft_svg_allowed_html());
}

/**
 * El logotipo de Plairsoft: las letras en el color del texto que lo rodea (currentColor), para que se lea en temas
 * claros y oscuros, y el símbolo en el caqui de la marca.
 */
function plairsoft_logo_svg(int $width = 96): string {
    $height = (int) round($width * 129 / 868);
    return '<svg class="plairsoft-logo" width="' . $width . '" height="' . $height . '" viewBox="0 0 868 129" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Plairsoft">'
        . '<path fill="#A08B65" d="M52.1112 45.9459V41.6484C52.1112 40.7223 51.6117 39.869 50.8001 39.4112L25.9411 25.4261C24.7861 24.7809 23.3501 25.6134 23.3501 26.9453V102.251C23.3501 103.156 24.3283 103.718 25.1087 103.27L52.1112 87.6827L77.4592 73.042C78.3541 72.5218 79.4779 73.1773 79.4779 74.2075V97.0894C79.4779 98.1716 78.8952 99.1705 77.9587 99.7012L29.1877 127.817C28.1263 128.431 26.8152 128.431 25.7434 127.817L13.7978 120.918L1.49841 113.822C0.57231 113.291 0 112.302 0 111.241V17.7363C0 16.6021 0.603521 15.5616 1.58165 14.9893L26.8256 0.421426C27.8037 -0.140475 29.0108 -0.140475 29.9889 0.421426L77.9795 28.1003C78.9056 28.631 79.4779 29.6091 79.4779 30.6809V53.5628C79.4779 54.6033 78.916 55.5607 78.0003 56.0497L51.2163 70.784C50.4359 71.2106 49.489 71.2003 48.719 70.7736L36.3571 63.9059L32.8296 61.9497C31.5081 61.2213 31.4977 59.3275 32.7984 58.5783L50.8313 48.1623C51.6221 47.7044 52.1112 46.8616 52.1112 45.9459Z"/>'
        . '<path fill="currentColor" d="M196.01 38.3914L186.218 29.0055C185.105 27.8921 183.7 27.3198 182.056 27.3198H116.282C113.515 27.3198 111.86 29.0159 111.86 31.8463V97.724C111.86 99.6907 113.046 100.919 114.951 100.919H130.965C132.931 100.919 134.159 99.6907 134.159 97.724V75.5185H178.081C180.069 75.5185 181.775 74.8213 183.138 73.4582L195.958 61.1484C196.905 60.3368 197.384 59.1921 197.384 57.7458V41.7316C197.384 40.4309 196.926 39.2967 196.01 38.3914ZM175.095 46.6326V54.6865C175.095 55.1756 174.96 55.4982 174.647 55.8103L168.924 61.3357C168.477 61.7727 167.957 62.0017 167.374 62.0017H134.159V41.3257C134.159 41.2529 134.159 41.2009 134.17 41.1697C134.201 41.1697 134.263 41.1697 134.326 41.1697H169.413C169.809 41.1697 169.986 41.2633 170.142 41.4194L174.637 45.7065C174.845 45.9146 175.095 46.2476 175.095 46.643V46.6326ZM276.008 89.7742V97.724C276.008 99.6907 274.822 100.919 272.918 100.919H226.821C225.281 100.919 223.876 100.357 222.857 99.3369L209.329 86.6213C208.382 85.6744 207.925 84.5506 207.925 83.2395V30.5143C207.925 28.5477 209.152 27.3198 211.119 27.3198H227.331C229.298 27.3198 230.525 28.5477 230.525 30.5143V79.7744C230.525 79.9409 230.546 80.0658 230.786 80.3051L237.071 86.1843C237.341 86.4548 237.664 86.5797 238.038 86.5797H272.918C274.822 86.5797 276.008 87.7971 276.008 89.7742ZM372.718 92.8958L371.219 93.3433L372.687 92.8126L350.242 30.3687C349.482 28.3812 347.952 27.3198 345.83 27.3198H311.054C309.441 27.3198 307.225 28.5997 306.621 30.3999L284.156 92.8958C283.74 94.0405 283.386 95.029 283.386 96.2985V97.724C283.386 99.6907 284.572 100.919 286.476 100.919H299.015C300.316 100.919 301.398 100.128 302.022 98.6605L306.445 86.3299H347.495L352.011 98.6814C352.708 100.534 353.967 100.919 354.903 100.919H370.408C372.312 100.919 373.498 99.6907 373.498 97.724V96.2985C373.498 95.029 373.134 94.0405 372.718 92.8958ZM311.252 73.1148L322.969 41.1593H330.991L342.677 73.1148H311.252ZM408.263 30.5143V97.724C408.263 99.6595 407.015 100.919 405.069 100.919H388.857C386.921 100.919 385.662 99.6595 385.662 97.724V30.5143C385.662 28.6413 386.973 27.3198 388.857 27.3198H405.069C406.952 27.3198 408.263 28.6413 408.263 30.5143ZM509.177 92.771L498.344 69.8371L506.117 62.522C507.304 61.3357 507.897 59.8373 507.897 58.0579V41.7316C507.897 40.3788 507.46 39.2238 506.627 38.3914L496.732 29.0055C495.618 27.8921 494.213 27.3198 492.569 27.3198H426.796C424.028 27.3198 422.373 29.0159 422.373 31.8463V97.724C422.373 99.6907 423.56 100.919 425.464 100.919H441.478C443.445 100.919 444.672 99.6907 444.672 97.724V75.5185H478.48L488.376 98.8478C488.927 100.128 490.103 100.919 491.446 100.919H506.846C510.04 100.919 510.04 98.3588 510.04 97.5159V96.4025C510.04 94.925 509.78 94.0925 509.177 92.771ZM444.672 62.1057V41.5339C444.672 41.3466 444.672 41.2321 444.704 41.1593H480.124C480.499 41.1593 480.593 41.2425 480.655 41.3049L485.348 45.8002C485.587 46.0395 485.608 46.154 485.608 46.3204V56.5387C485.608 56.5387 485.566 56.6324 485.39 56.8093L479.719 62.1057H444.672ZM602.432 70.2949V86.101C602.432 87.6098 601.859 88.9417 600.746 90.0551L591.246 99.1392C589.81 100.315 588.238 100.919 586.594 100.919H522.34C520.435 100.919 519.249 99.6907 519.249 97.724V90.2841C519.249 88.307 520.435 87.0895 522.34 87.0895H575.471C576.043 87.0895 576.418 86.9855 576.813 86.7357L580.164 83.2811C580.424 83.0209 580.445 82.8961 580.445 82.7296V75.2168C580.445 75.2168 580.34 75.1231 580.288 75.0711L576.324 71.2002C576.147 71.0233 575.835 70.9088 575.356 70.836H532.943C531.705 70.836 530.643 70.399 529.801 69.5561L522.1 61.0339C520.644 59.5876 520.373 58.4117 520.373 56.622V41.5339C520.373 39.2446 521.726 38.1104 522.839 37.1947L531.569 28.9743C532.652 27.8921 534.056 27.3198 535.701 27.3198H598.009C599.976 27.3198 601.204 28.5477 601.204 30.5143V38.0688C601.204 39.973 599.976 41.1593 598.009 41.1593H547.729C547.251 41.1593 546.928 41.2841 546.595 41.6171L542.922 45.1758C542.766 45.3007 542.568 45.5296 542.568 46.0187V51.8354C542.568 51.8354 542.589 51.9186 542.714 52.0539L546.782 56.0185C546.949 56.1849 547.001 56.1849 547.022 56.1849H588.53C590.351 56.1849 591.974 56.8405 593.202 58.0684L600.683 66.0598C601.859 67.3709 602.432 68.7549 602.432 70.2949ZM698.028 38.1833L688.142 28.7038C687.227 27.7881 686.03 27.3198 684.584 27.3198H629.007C627.561 27.3198 626.364 27.7881 625.48 28.6726L615.563 38.1833C614.533 39.2134 613.982 40.5557 613.982 42.0437V86.1947C613.982 87.6931 614.533 89.025 615.584 90.0759L625.459 99.545C626.364 100.45 627.561 100.919 629.007 100.919H684.584C686.03 100.919 687.227 100.45 688.111 99.5658L698.028 90.0551C699.068 89.025 699.609 87.6931 699.609 86.1947V42.0437C699.609 40.5453 699.068 39.2134 698.028 38.1833ZM677.321 46.7367V81.5122C677.321 81.9076 677.216 82.0844 677.071 82.2301L672.472 86.7253C672.243 86.9543 671.93 87.0895 671.639 87.0895H641.962C641.671 87.0895 641.348 86.9543 641.109 86.7149L636.531 82.2405C636.385 82.0844 636.281 81.9076 636.281 81.5122V46.7367C636.281 46.3412 636.385 46.1539 636.52 46.0083L641.13 41.5131C641.348 41.2945 641.671 41.1593 641.962 41.1593H671.639C671.93 41.1593 672.243 41.2945 672.472 41.5131L677.06 45.9979C677.216 46.154 677.321 46.3412 677.321 46.7367ZM734.687 46.3204V60.6698H777.891C779.805 60.6698 780.981 61.8976 780.981 63.8642V71.2106C780.981 73.1772 779.805 74.4051 777.891 74.4051H734.687V97.724C734.687 99.6907 733.459 100.919 731.492 100.919H715.28C713.366 100.919 712.19 99.6907 712.19 97.724V41.7316C712.19 40.4205 712.648 39.1926 713.459 38.3914L723.376 28.8807C724.385 27.8713 725.717 27.3198 727.205 27.3198H778.609C780.513 27.3198 781.699 28.5477 781.699 30.5143V38.0688C781.699 39.9418 780.482 41.1593 778.609 41.1593H740.16C739.931 41.1593 739.827 41.2113 739.733 41.3049L734.801 45.9354C734.749 45.9979 734.687 46.1019 734.687 46.3204ZM867.566 30.5143V38.4746C867.566 40.4413 866.38 41.6691 864.465 41.6691H839.512V97.724C839.512 99.6595 838.264 100.919 836.318 100.919H820.002C818.098 100.919 816.911 99.6907 816.911 97.724V41.6691H791.855C789.919 41.6691 788.671 40.4101 788.671 38.4746V30.5143C788.671 28.6413 789.982 27.3198 791.855 27.3198H864.465C866.317 27.3198 867.566 28.6101 867.566 30.5143Z"/></svg>';
}

/** Escribe el logotipo. */
function plairsoft_the_logo(int $width = 96): void {
    echo wp_kses(plairsoft_logo_svg($width), plairsoft_svg_allowed_html());
}

/** Valoración del campo: estrella, nota y opiniones («4,6 (31 opiniones)»). La estrella nunca va sin la cifra. */
function plairsoft_rating_html($score, int $reviews = 0, string $class = 'plairsoft-rating'): string {
    if ($score === null || $score === '' || (float) $score <= 0) return '';
    $html = '<span class="' . esc_attr($class) . '">' . plairsoft_icon('star', 14, 'plairsoft-rating__star')
        . '<span class="plairsoft-rating__score">' . esc_html(number_format_i18n((float) $score, 1)) . '</span>';
    if ($reviews > 0) {
        /* translators: %s: número de opiniones del campo */
        $html .= ' <span class="plairsoft-rating__count">' . esc_html(sprintf(_n('(%s opinión)', '(%s opiniones)', $reviews, 'plairsoft-integration'), number_format_i18n($reviews))) . '</span>';
    }
    return $html . '</span>';
}

/** HTML permitido de plairsoft_rating_html(). */
function plairsoft_rating_allowed_html(): array {
    return plairsoft_svg_allowed_html() + ['span' => ['class' => true]];
}
