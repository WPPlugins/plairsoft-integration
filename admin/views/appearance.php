<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
$s = get_option('plairsoft_style_settings', []);
$active_subtab = sanitize_key(wp_unslash($_GET['subtab'] ?? 'general')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige la pestaña
$primary   = $s['primary_color'] ?? '#9A8866';
$secondary = $s['secondary_color'] ?? '#080A09';
$bg        = $s['bg_color'] ?? '#ffffff';
$text      = $s['text_color'] ?? '#1a1a1a';
$radius    = $s['border_radius'] ?? '8';
$layout    = $s['calendar_layout'] ?? 'grid';

// Logo SVG (shared)
$logo_svg = '<svg width="140" height="22" viewBox="0 0 334 52" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M82.76 16.52C83 16.76 83.12 17.0533 83.12 17.4V24.04C83.12 24.4133 83 24.6933 82.76 24.88L77.72 29.76C77.2667 30.16 76.7467 30.36 76.16 30.36H60.64V39.2C60.64 39.7333 60.3733 40 59.84 40H51.56C51.0533 40 50.8 39.7333 50.8 39.2V13.52C50.8 12.7467 51.16 12.36 51.88 12.36H77.76C78.2133 12.36 78.6 12.52 78.92 12.84L82.76 16.52ZM71.76 18.04C71.6 17.88 71.4 17.8 71.16 17.8H61.28C60.8533 17.8 60.64 18.0133 60.64 18.44V25.12H70.6C70.92 25.12 71.2267 24.9867 71.52 24.72L73 23.32C73.1867 23.1333 73.28 22.8933 73.28 22.6V19.84C73.28 19.6 73.1867 19.3867 73 19.2L71.76 18.04ZM95.7991 31.96C95.7991 32.1733 95.8791 32.36 96.0391 32.52L97.7191 34.04C97.8257 34.12 97.9324 34.1867 98.0391 34.24C98.1457 34.2933 98.2791 34.32 98.4391 34.32H110.519C111.026 34.32 111.279 34.5867 111.279 35.12V39.2C111.279 39.7333 111.026 40 110.519 40H92.5991C92.1457 40 91.7724 39.8533 91.4791 39.56L86.1591 34.56C85.9191 34.3733 85.7991 34.0933 85.7991 33.72V13.16C85.7991 12.6267 86.0657 12.36 86.5991 12.36H94.9991C95.5324 12.36 95.7991 12.6267 95.7991 13.16V31.96ZM146.773 37.52C146.906 37.92 146.973 38.28 146.973 38.6V39.24C146.973 39.7467 146.719 40 146.213 40H138.213C137.759 40 137.479 39.7867 137.373 39.36L135.893 34.72H122.453L120.933 39.32C120.879 39.5067 120.759 39.6667 120.573 39.8C120.413 39.9333 120.213 40 119.973 40H113.653C113.119 40 112.853 39.7467 112.853 39.24V38.36C112.853 38.1467 112.866 37.9467 112.893 37.76C112.946 37.5733 113.013 37.3733 113.093 37.16L121.293 13.16C121.373 12.92 121.519 12.7333 121.733 12.6C121.973 12.44 122.199 12.36 122.413 12.36H137.453C137.986 12.36 138.359 12.6267 138.573 13.16L146.773 37.52ZM128.213 18.76C127.999 18.76 127.853 18.88 127.773 19.12L123.813 30.52H134.493L130.573 19.12C130.493 18.88 130.333 18.76 130.093 18.76H128.213ZM160.261 39.2C160.261 39.7333 159.994 40 159.461 40H151.021C150.514 40 150.261 39.7333 150.261 39.2V13.16C150.261 12.6267 150.514 12.36 151.021 12.36H159.461C159.994 12.36 160.261 12.6267 160.261 13.16V39.2ZM196.198 16.52C196.412 16.7333 196.518 17.0267 196.518 17.4V24.28C196.518 24.8133 196.358 25.24 196.038 25.56L193.078 28.36L197.118 37.28C197.198 37.4667 197.252 37.64 197.278 37.8C197.332 37.9333 197.358 38.1067 197.358 38.32V39.16C197.358 39.4533 197.305 39.6667 197.198 39.8C197.092 39.9333 196.878 40 196.558 40H188.558C188.185 40 187.918 39.8133 187.758 39.44L184.358 30.64H174.038V39.2C174.038 39.7333 173.772 40 173.238 40H164.958C164.452 40 164.198 39.7333 164.198 39.2V13.52C164.198 12.7467 164.558 12.36 165.278 12.36H191.118C191.598 12.36 191.998 12.52 192.318 12.84L196.198 16.52ZM185.198 18.04C185.038 17.88 184.838 17.8 184.598 17.8H174.638C174.238 17.8 174.038 18.0133 174.038 18.44V25.4H184.758L186.398 23.84C186.585 23.6533 186.678 23.4533 186.678 23.24V19.72C186.678 19.5333 186.598 19.36 186.438 19.2L185.198 18.04ZM230.496 16.88C230.496 17.36 230.229 17.6 229.696 17.6H211.776C211.509 17.6 211.283 17.6933 211.096 17.88L210.096 18.88C209.909 19.04 209.816 19.24 209.816 19.48V21.24C209.816 21.4 209.883 21.5467 210.016 21.68L211.136 22.8C211.269 22.9333 211.416 23 211.576 23H226.176C226.469 23 226.736 23.04 226.976 23.12C227.243 23.2 227.469 23.3467 227.656 23.56L230.496 26.48C230.816 26.8 230.976 27.1733 230.976 27.6V34.76C230.976 35.16 230.843 35.4933 230.576 35.76L226.696 39.44C226.323 39.8133 225.843 40 225.256 40H200.336C199.829 40 199.576 39.7333 199.576 39.2V35.36C199.576 34.8267 199.829 34.56 200.336 34.56H219.376C219.669 34.56 219.923 34.48 220.136 34.32L221.056 33.4C221.216 33.24 221.296 33.0533 221.296 32.84V30.52C221.296 30.36 221.229 30.24 221.096 30.16L220.056 29.16C219.869 28.9733 219.656 28.88 219.416 28.88H204.256C203.963 28.88 203.709 28.7733 203.496 28.56L200.456 25.32C200.163 25.0267 200.016 24.6533 200.016 24.2V17.48C200.016 17.24 200.069 17.0533 200.176 16.92C200.283 16.76 200.403 16.6133 200.536 16.48L204.376 12.84C204.696 12.52 205.096 12.36 205.576 12.36H229.696C230.229 12.36 230.496 12.6267 230.496 13.16V16.88ZM265.957 16.44C266.25 16.7333 266.397 17.0933 266.397 17.52V34.84C266.397 35.32 266.25 35.68 265.957 35.92L262.077 39.64C261.837 39.88 261.517 40 261.117 40H239.277C238.903 40 238.597 39.88 238.357 39.64L234.437 35.92C234.17 35.68 234.037 35.32 234.037 34.84V17.52C234.037 17.0667 234.17 16.7067 234.437 16.44L238.357 12.72C238.597 12.48 238.903 12.36 239.277 12.36H261.117C261.517 12.36 261.837 12.48 262.077 12.72L265.957 16.44ZM255.037 18.08C254.823 17.8933 254.61 17.8 254.397 17.8H246.037C245.77 17.8 245.543 17.8933 245.357 18.08L244.117 19.28C243.957 19.44 243.877 19.6533 243.877 19.92V32.48C243.877 32.7467 243.957 32.96 244.117 33.12L245.357 34.32C245.57 34.5067 245.797 34.6 246.037 34.6H254.397C254.637 34.6 254.85 34.5067 255.037 34.32L256.277 33.12C256.437 32.96 256.517 32.7467 256.517 32.48V19.92C256.517 19.6533 256.437 19.44 256.277 19.28L255.037 18.08ZM295.824 17.04C295.824 17.5467 295.571 17.8 295.064 17.8H281.784C281.678 17.8 281.518 17.8667 281.304 18L279.984 19.24C279.824 19.3733 279.744 19.5333 279.744 19.72V24.88H294.784C295.291 24.88 295.544 25.1467 295.544 25.68V29.44C295.544 29.9733 295.291 30.24 294.784 30.24H279.744V39.2C279.744 39.7333 279.478 40 278.944 40H270.544C270.038 40 269.784 39.7333 269.784 39.2V17.4C269.784 17.0267 269.891 16.7333 270.104 16.52L273.984 12.8C274.278 12.5067 274.638 12.36 275.064 12.36H295.064C295.571 12.36 295.824 12.6267 295.824 13.16V17.04ZM326.933 17.24C326.933 17.7733 326.68 18.04 326.173 18.04H317.133V39.2C317.133 39.7333 316.867 40 316.333 40H307.853C307.373 40 307.133 39.7333 307.133 39.2V18.04H298.013C297.507 18.04 297.253 17.7733 297.253 17.24V13.16C297.253 12.6267 297.507 12.36 298.013 12.36H326.173C326.68 12.36 326.933 12.6267 326.933 13.16V17.24Z" fill="#252525"/><path d="M20.9814 18.6251V16.883C20.9814 16.5076 20.7803 16.1617 20.4535 15.9761L10.4446 10.307C9.97958 10.0455 9.40141 10.3829 9.40141 10.9228V41.4494C9.40141 41.8164 9.79523 42.0442 10.1095 41.8628L20.9814 35.544L31.1872 29.6091C31.5475 29.3982 32 29.664 32 30.0816V39.3572C32 39.7959 31.7654 40.2008 31.3883 40.416L11.7518 51.8133C11.3244 52.0622 10.7965 52.0622 10.365 51.8133L5.55538 49.0167L0.6033 46.14C0.230428 45.9248 0 45.5241 0 45.0939V7.18978C0 6.73 0.242994 6.30821 0.636814 6.07621L10.8007 0.170834C11.1946-0.0569447 11.6805-0.0569447 12.0744 0.170834L31.3967 11.391C31.7696 11.6062 32 12.0027 32 12.4371V21.7128C32 22.1346 31.7738 22.5227 31.4051 22.7209L20.6211 28.6938C20.3069 28.8667 19.9256 28.8625 19.6156 28.6896L14.6384 25.9056L13.2181 25.1126C12.686 24.8173 12.6819 24.0496 13.2055 23.7459L20.4661 19.5236C20.7845 19.338 20.9814 18.9963 20.9814 18.6251Z" fill="#9A8866"/></svg>';
?>
<div class="wrap plairsoft-admin">
    <div class="plairsoft-admin__header">
        <div class="plairsoft-admin__logo"><?php echo $logo_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG fijo del propio plugin. ?></div>
        <span class="plairsoft-admin__version">v<?php echo esc_html(PLAIRSOFT_VERSION); ?></span>
    </div>
    <div class="plairsoft-admin__tabs">
        <a href="<?php echo esc_url(admin_url('admin.php?page=plairsoft')); ?>" class="plairsoft-admin__tab"><?php esc_html_e('Configuración', 'plairsoft-integration'); ?></a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=plairsoft-appearance')); ?>" class="plairsoft-admin__tab plairsoft-admin__tab--active"><?php esc_html_e('Apariencia', 'plairsoft-integration'); ?></a>
    </div>
    <div class="plairsoft-admin__subtabs">
        <?php foreach (['general' => __('General', 'plairsoft-integration'), 'calendar' => __('Calendario', 'plairsoft-integration'), 'detail' => __('Detalle de partida', 'plairsoft-integration')] as $id => $label): ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=plairsoft-appearance&subtab=' . $id)); ?>" class="plairsoft-admin__subtab <?php echo $active_subtab === $id ? 'plairsoft-admin__subtab--active' : ''; ?>"><?php echo esc_html($label); ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (isset($_GET['settings-updated'])): // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo enseña el aviso de guardado ?><div class="plairsoft-notice plairsoft-notice--success"><?php esc_html_e('Apariencia guardada.', 'plairsoft-integration'); ?></div><?php endif; ?>

    <form method="post" action="options.php">
    <?php settings_fields('plairsoft_style_settings'); ?>
    <input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr(admin_url('admin.php?page=plairsoft-appearance&subtab=' . $active_subtab)); ?>" />

    <table style="width:100%;border-collapse:collapse"><tr style="vertical-align:top">
    <td style="width:420px;padding:0 24px 0 0">
    <div id="ps-form-col">

        <?php if ($active_subtab === 'general'): ?>
        <input type="hidden" name="plairsoft_style_settings[skin]" value="default" />
        <div class="plairsoft-admin__card"><h2><?php esc_html_e('Colores', 'plairsoft-integration'); ?></h2>
            <table class="plairsoft-admin__table">
                <tr><th><?php esc_html_e('Color principal', 'plairsoft-integration'); ?></th><td><input type="color" name="plairsoft_style_settings[primary_color]" value="<?php echo esc_attr($primary); ?>" class="ps-live" data-var="--plairsoft-primary" /></td></tr>
                <tr><th><?php esc_html_e('Color secundario', 'plairsoft-integration'); ?></th><td><input type="color" name="plairsoft_style_settings[secondary_color]" value="<?php echo esc_attr($secondary); ?>" class="ps-live" data-var="--plairsoft-secondary" /></td></tr>
                <tr><th><?php esc_html_e('Fondo', 'plairsoft-integration'); ?></th><td><input type="color" name="plairsoft_style_settings[bg_color]" value="<?php echo esc_attr($bg); ?>" class="ps-live" data-var="--plairsoft-bg" /></td></tr>
                <tr><th><?php esc_html_e('Texto', 'plairsoft-integration'); ?></th><td><input type="color" name="plairsoft_style_settings[text_color]" value="<?php echo esc_attr($text); ?>" class="ps-live" data-var="--plairsoft-text" /></td></tr>
            </table>
        </div>
        <div class="plairsoft-admin__card"><h2><?php esc_html_e('Forma y tipografía', 'plairsoft-integration'); ?></h2>
            <table class="plairsoft-admin__table">
                <tr><th><?php esc_html_e('Radio de borde', 'plairsoft-integration'); ?></th><td><input type="range" name="plairsoft_style_settings[border_radius]" value="<?php echo esc_attr($radius); ?>" min="0" max="50" class="ps-live" data-var="--plairsoft-radius" data-suffix="px" oninput="document.getElementById('rv').textContent=this.value" /> <span id="rv"><?php echo esc_html($radius); ?></span>px</td></tr>
                <tr><th><?php esc_html_e('Fuente títulos', 'plairsoft-integration'); ?></th><td><input type="text" name="plairsoft_style_settings[font_heading]" value="<?php echo esc_attr($s['font_heading'] ?? 'inherit'); ?>" class="regular-text" placeholder="inherit" /></td></tr>
                <tr><th><?php esc_html_e('Fuente cuerpo', 'plairsoft-integration'); ?></th><td><input type="text" name="plairsoft_style_settings[font_body]" value="<?php echo esc_attr($s['font_body'] ?? 'inherit'); ?>" class="regular-text" placeholder="inherit" /></td></tr>
                <tr><th><?php esc_html_e('Ancho contenido', 'plairsoft-integration'); ?></th><td><input type="number" name="plairsoft_style_settings[content_width]" value="<?php echo esc_attr($s['content_width'] ?? '1200'); ?>" min="600" max="1920" step="10" style="width:100px" /> px</td></tr>
            </table>
        </div>

        <?php elseif ($active_subtab === 'calendar'): ?>
        <div class="plairsoft-admin__card"><h2><?php esc_html_e('Diseño del listado', 'plairsoft-integration'); ?></h2>
            <?php $cur_layout = $s['calendar_layout'] ?? 'grid'; ?>
            <div class="plairsoft-admin__layout-picker">
                <?php foreach (['grid' => [__('Grid', 'plairsoft-integration'),__('Tarjetas con imagen', 'plairsoft-integration'),'<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/></svg>'], 'list' => [__('Lista', 'plairsoft-integration'),__('Filas compactas', 'plairsoft-integration'),'<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg>'], 'calendar' => [__('Calendario', 'plairsoft-integration'),__('Vista de mes', 'plairsoft-integration'),'<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>']] as $lid => $l): ?>
                    <label class="plairsoft-admin__layout-option <?php echo $cur_layout === $lid ? 'plairsoft-admin__layout-option--active' : ''; ?>">
                        <input type="radio" name="plairsoft_style_settings[calendar_layout]" value="<?php echo esc_attr($lid); ?>" <?php checked($cur_layout, $lid); ?> class="ps-layout" />
                        <div class="plairsoft-admin__layout-icon"><?php echo $l[2]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icono SVG fijo del propio plugin. ?></div>
                        <strong><?php echo esc_html($l[0]); ?></strong><span><?php echo esc_html($l[1]); ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="plairsoft-admin__card"><h2><?php esc_html_e('Opciones', 'plairsoft-integration'); ?></h2>
            <table class="plairsoft-admin__table">
                <tr><th><?php esc_html_e('Partidas por página', 'plairsoft-integration'); ?></th><td><input type="number" name="plairsoft_style_settings[games_per_page]" value="<?php echo esc_attr($s['games_per_page'] ?? '10'); ?>" min="1" max="50" style="width:70px" /></td></tr>
                <tr><th><?php esc_html_e('Título', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_calendar_title]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_calendar_title]" value="1" <?php checked(!isset($s['show_calendar_title']) || $s['show_calendar_title']); ?> class="ps-toggle" data-target="pv-cal-title" /> <?php esc_html_e('Mostrar "Calendario de partidas"', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Descripción', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_excerpt]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_excerpt]" value="1" <?php checked(!isset($s['show_excerpt']) || $s['show_excerpt']); ?> class="ps-toggle" data-target="pv-excerpt" /> <?php esc_html_e('Mostrar extracto', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Precio', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_price]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_price]" value="1" <?php checked(!isset($s['show_price']) || $s['show_price']); ?> class="ps-toggle" data-target="pv-price" /> <?php esc_html_e('Mostrar precio', 'plairsoft-integration'); ?></label></td></tr>
            </table>
        </div>
        <?php $cur_layout_val = $s['calendar_layout'] ?? 'grid'; ?>
        <div class="ps-grid-only" style="<?php echo $cur_layout_val !== 'grid' ? 'display:none' : ''; ?>">
        <?php // El selector de diseño ya no está en esta pestaña: se conserva el guardado (antes forzaba «classic» al guardar) ?>
        <input type="hidden" name="plairsoft_style_settings[card_design]" value="<?php echo esc_attr($s['card_design'] ?? 'classic'); ?>" />
        <div class="plairsoft-admin__card"><h2><?php esc_html_e('Personalización de tarjetas', 'plairsoft-integration'); ?></h2>
            <table class="plairsoft-admin__table">
                <?php $date_style = $s['date_badge_style'] ?? 'circle'; ?>
                <tr><th><?php esc_html_e('Badge fecha', 'plairsoft-integration'); ?></th><td><div class="plairsoft-admin__mini-picker"><?php foreach (['circle'=>__('Círculo', 'plairsoft-integration'),'square'=>__('Cuadrado', 'plairsoft-integration'),'rounded'=>__('Redondeado', 'plairsoft-integration'),'none'=>__('Ocultar', 'plairsoft-integration')] as $v=>$l): ?><label class="plairsoft-admin__mini-option <?php echo esc_attr($date_style===$v?'plairsoft-admin__mini-option--active':''); ?>"><input type="radio" name="plairsoft_style_settings[date_badge_style]" value="<?php echo esc_attr($v); ?>" <?php checked($date_style,$v); ?> class="ps-style-change" data-class-prefix="plairsoft-gc--date-" data-target-class="plairsoft-gc" /><?php echo esc_html($l); ?></label><?php endforeach; ?></div></td></tr>
                <?php $price_style = $s['price_style'] ?? 'filled'; ?>
                <tr><th><?php esc_html_e('Precio', 'plairsoft-integration'); ?></th><td><div class="plairsoft-admin__mini-picker"><?php foreach (['filled'=>__('Relleno', 'plairsoft-integration'),'outline'=>__('Borde', 'plairsoft-integration'),'minimal'=>__('Solo texto', 'plairsoft-integration'),'none'=>__('Ocultar', 'plairsoft-integration')] as $v=>$l): ?><label class="plairsoft-admin__mini-option <?php echo esc_attr($price_style===$v?'plairsoft-admin__mini-option--active':''); ?>"><input type="radio" name="plairsoft_style_settings[price_style]" value="<?php echo esc_attr($v); ?>" <?php checked($price_style,$v); ?> class="ps-style-change" data-class-prefix="plairsoft-gc--price-" data-target-class="plairsoft-gc" /><?php echo esc_html($l); ?></label><?php endforeach; ?></div></td></tr>
                <?php $status_style = $s['status_style'] ?? 'text'; ?>
                <tr><th><?php esc_html_e('Estado', 'plairsoft-integration'); ?></th><td><div class="plairsoft-admin__mini-picker"><?php foreach (['text'=>__('Texto', 'plairsoft-integration'),'badge'=>__('Badge', 'plairsoft-integration'),'dot'=>__('Con punto', 'plairsoft-integration'),'none'=>__('Ocultar', 'plairsoft-integration')] as $v=>$l): ?><label class="plairsoft-admin__mini-option <?php echo esc_attr($status_style===$v?'plairsoft-admin__mini-option--active':''); ?>"><input type="radio" name="plairsoft_style_settings[status_style]" value="<?php echo esc_attr($v); ?>" <?php checked($status_style,$v); ?> class="ps-style-change" data-class-prefix="plairsoft-gc--status-style-" data-target-class="plairsoft-gc" /><?php echo esc_html($l); ?></label><?php endforeach; ?></div></td></tr>
                <?php $card_style = $s['card_style'] ?? 'shadow'; ?>
                <tr><th><?php esc_html_e('Card', 'plairsoft-integration'); ?></th><td><div class="plairsoft-admin__mini-picker"><?php foreach (['shadow'=>__('Sombra', 'plairsoft-integration'),'border'=>__('Borde', 'plairsoft-integration'),'flat'=>__('Plana', 'plairsoft-integration')] as $v=>$l): ?><label class="plairsoft-admin__mini-option <?php echo esc_attr($card_style===$v?'plairsoft-admin__mini-option--active':''); ?>"><input type="radio" name="plairsoft_style_settings[card_style]" value="<?php echo esc_attr($v); ?>" <?php checked($card_style,$v); ?> class="ps-style-change" data-class-prefix="plairsoft-gc--card-" data-target-class="plairsoft-gc" /><?php echo esc_html($l); ?></label><?php endforeach; ?></div></td></tr>
                <tr><th><?php esc_html_e('Color estado abierta', 'plairsoft-integration'); ?></th><td><input type="color" name="plairsoft_style_settings[color_status_open]" value="<?php echo esc_attr($s['color_status_open'] ?? '#16a34a'); ?>" class="ps-live" data-var="--plairsoft-status-open" /></td></tr>
                <tr><th><?php esc_html_e('Color estado cerrada', 'plairsoft-integration'); ?></th><td><input type="color" name="plairsoft_style_settings[color_status_closed]" value="<?php echo esc_attr($s['color_status_closed'] ?? '#dc2626'); ?>" class="ps-live" data-var="--plairsoft-status-closed" /></td></tr>
            </table>
        </div>
        </div>

        </div><!-- /ps-grid-only -->

        <?php elseif ($active_subtab === 'detail'): ?>
        <div class="plairsoft-admin__card"><h2><?php esc_html_e('Secciones visibles', 'plairsoft-integration'); ?></h2>
            <p class="plairsoft-admin__desc"><?php esc_html_e('Elige qué secciones se muestran en la ficha.', 'plairsoft-integration'); ?></p>
            <table class="plairsoft-admin__table">
                <tr><th><?php esc_html_e('Descripción', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_description]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_description]" value="1" <?php checked(!isset($s['show_description']) || $s['show_description']); ?> class="ps-toggle" data-target="pv-desc" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Normas', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_rules]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_rules]" value="1" <?php checked(!isset($s['show_rules']) || $s['show_rules']); ?> class="ps-toggle" data-target="pv-rules" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Potencia', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_power]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_power]" value="1" <?php checked(!isset($s['show_power']) || $s['show_power']); ?> class="ps-toggle" data-target="pv-power" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Árbitros', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_referees]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_referees]" value="1" <?php checked(!isset($s['show_referees']) || $s['show_referees']); ?> class="ps-toggle" data-target="pv-referees" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Jugadores', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_players]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_players]" value="1" <?php checked(!isset($s['show_players']) || $s['show_players']); ?> class="ps-toggle" data-target="pv-players" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Equipos', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_teams]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_teams]" value="1" <?php checked(!isset($s['show_teams']) || $s['show_teams']); ?> class="ps-toggle" data-target="pv-teams" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
            </table>
        </div>
        <?php endif; ?>

        <?php
        $tab_fields = [
            'general'  => ['skin','primary_color','secondary_color','bg_color','text_color','border_radius','font_heading','font_body','content_width'],
            'calendar' => ['calendar_layout','games_per_page','show_calendar_title','show_excerpt','show_price','card_design','date_badge_style','price_style','status_style','card_style','cover_height','color_status_open','color_status_closed','overlay_opacity','overlay_color','overlay_price_color','event_weekday_color','event_tag_color','event_price_color','event_cover_height','show_sidebar','sidebar_address','sidebar_phone','sidebar_email','sidebar_directions','sidebar_organizer','sidebar_share','organizer_name','organizer_phone','organizer_email'],
            'detail'   => ['show_description','show_rules','show_power','show_referees','show_players','show_teams'],
        ];
        foreach ($tab_fields as $tab => $fields):
            if ($tab === $active_subtab) continue;
            foreach ($fields as $field):
                if (isset($s[$field])):
        ?><input type="hidden" name="plairsoft_style_settings[<?php echo esc_attr($field); ?>]" value="<?php echo esc_attr($s[$field]); ?>" />
        <?php endif; endforeach; endforeach; ?>
    <?php if ($active_subtab === 'calendar'): ?>
        <div class="plairsoft-admin__card"><h2><?php esc_html_e('Sidebar y organizador', 'plairsoft-integration'); ?></h2>
            <p class="plairsoft-admin__desc"><?php esc_html_e('Muestra información del campo junto al listado.', 'plairsoft-integration'); ?></p>
            <table class="plairsoft-admin__table">
                <tr><th><?php esc_html_e('Sidebar', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[show_sidebar]" value="0" /><input type="checkbox" name="plairsoft_style_settings[show_sidebar]" value="1" <?php checked(!empty($s['show_sidebar'])); ?> class="ps-toggle" data-target="pv-sidebar" /> <?php esc_html_e('Mostrar sidebar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Dirección', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[sidebar_address]" value="0" /><input type="checkbox" name="plairsoft_style_settings[sidebar_address]" value="1" <?php checked(!isset($s['sidebar_address']) || $s['sidebar_address']); ?> class="ps-toggle" data-target="pv-sb-address" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Teléfono', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[sidebar_phone]" value="0" /><input type="checkbox" name="plairsoft_style_settings[sidebar_phone]" value="1" <?php checked(!isset($s['sidebar_phone']) || $s['sidebar_phone']); ?> class="ps-toggle" data-target="pv-sb-phone" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Email', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[sidebar_email]" value="0" /><input type="checkbox" name="plairsoft_style_settings[sidebar_email]" value="1" <?php checked(!isset($s['sidebar_email']) || $s['sidebar_email']); ?> class="ps-toggle" data-target="pv-sb-email" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Cómo llegar', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[sidebar_directions]" value="0" /><input type="checkbox" name="plairsoft_style_settings[sidebar_directions]" value="1" <?php checked(!isset($s['sidebar_directions']) || $s['sidebar_directions']); ?> class="ps-toggle" data-target="pv-sb-directions" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Organizador', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[sidebar_organizer]" value="0" /><input type="checkbox" name="plairsoft_style_settings[sidebar_organizer]" value="1" <?php checked(!isset($s['sidebar_organizer']) || $s['sidebar_organizer']); ?> class="ps-toggle" data-target="pv-sb-organizer" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
                <tr><th><?php esc_html_e('Compartir', 'plairsoft-integration'); ?></th><td><label><input type="hidden" name="plairsoft_style_settings[sidebar_share]" value="0" /><input type="checkbox" name="plairsoft_style_settings[sidebar_share]" value="1" <?php checked(!isset($s['sidebar_share']) || $s['sidebar_share']); ?> class="ps-toggle" data-target="pv-sb-share" /> <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?></label></td></tr>
            </table>
            <h3 style="margin:16px 0 4px;padding-top:12px;border-top:1px solid #dcdcde;font-size:13px;font-weight:600"><?php esc_html_e('Datos del organizador', 'plairsoft-integration'); ?></h3>
            <p class="plairsoft-admin__desc" style="margin-bottom:8px"><?php esc_html_e('Si vacío, usa datos del campo.', 'plairsoft-integration'); ?></p>
            <table class="plairsoft-admin__table">
                <tr><th><?php esc_html_e('Nombre', 'plairsoft-integration'); ?></th><td><input type="text" name="plairsoft_style_settings[organizer_name]" value="<?php echo esc_attr($s['organizer_name'] ?? ''); ?>" class="regular-text" placeholder="<?php esc_attr_e('Nombre', 'plairsoft-integration'); ?>" /></td></tr>
                <tr><th><?php esc_html_e('Teléfono', 'plairsoft-integration'); ?></th><td><input type="text" name="plairsoft_style_settings[organizer_phone]" value="<?php echo esc_attr($s['organizer_phone'] ?? ''); ?>" class="regular-text" placeholder="<?php /* translators: ejemplo de teléfono con el prefijo del país */ esc_attr_e('+34 600 000 000', 'plairsoft-integration'); ?>" /></td></tr>
                <tr><th><?php esc_html_e('Email', 'plairsoft-integration'); ?></th><td><input type="email" name="plairsoft_style_settings[organizer_email]" value="<?php echo esc_attr($s['organizer_email'] ?? ''); ?>" class="regular-text" placeholder="<?php /* translators: ejemplo de email de un campo de airsoft */ esc_attr_e('info@campo.com', 'plairsoft-integration'); ?>" /></td></tr>
            </table>
        </div>
    <?php endif; ?>

    <?php submit_button(__('Guardar apariencia', 'plairsoft-integration')); ?>
    </div><!-- /ps-form-col -->
    </td>
    <td style="padding:0">
    <div style="position:sticky;top:32px">
        <?php include PLAIRSOFT_PLUGIN_DIR . 'admin/views/preview-panel.php'; ?>
    </div>
    </td>
    </tr></table>
    </form>
</div>
