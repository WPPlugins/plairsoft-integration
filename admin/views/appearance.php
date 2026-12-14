<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
$s = plairsoft_style_settings();
$active_subtab = sanitize_key(wp_unslash($_GET['subtab'] ?? 'general')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo elige la pestaña
// Lo que no está guardado, con los valores de la marca (PLAIRSOFT_STYLE_DEFAULTS)
$primary   = (string) plairsoft_style($s, 'primary_color');
$secondary = (string) plairsoft_style($s, 'secondary_color');
$bg        = (string) plairsoft_style($s, 'bg_color');
$text      = (string) plairsoft_style($s, 'text_color');
$radius    = (string) plairsoft_style($s, 'border_radius');
$layout    = $s['calendar_layout'] ?? 'grid';

// Logo SVG (shared)
$logo_svg = plairsoft_logo_svg(132);
?>
<div class="wrap plairsoft-admin">
    <div class="plairsoft-admin__header">
        <div class="plairsoft-admin__logo"><?php echo wp_kses($logo_svg, plairsoft_svg_allowed_html()); ?></div>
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
                <?php $date_style = plairsoft_style($s, 'date_badge_style'); ?>
                <tr><th><?php esc_html_e('Badge fecha', 'plairsoft-integration'); ?></th><td><div class="plairsoft-admin__mini-picker"><?php foreach (['circle'=>__('Círculo', 'plairsoft-integration'),'square'=>__('Cuadrado', 'plairsoft-integration'),'rounded'=>__('Redondeado', 'plairsoft-integration'),'none'=>__('Ocultar', 'plairsoft-integration')] as $v=>$l): ?><label class="plairsoft-admin__mini-option <?php echo esc_attr($date_style===$v?'plairsoft-admin__mini-option--active':''); ?>"><input type="radio" name="plairsoft_style_settings[date_badge_style]" value="<?php echo esc_attr($v); ?>" <?php checked($date_style,$v); ?> class="ps-style-change" data-class-prefix="plairsoft-gc--date-" data-target-class="plairsoft-gc" /><?php echo esc_html($l); ?></label><?php endforeach; ?></div></td></tr>
                <?php $price_style = plairsoft_style($s, 'price_style'); ?>
                <tr><th><?php esc_html_e('Precio', 'plairsoft-integration'); ?></th><td><div class="plairsoft-admin__mini-picker"><?php foreach (['filled'=>__('Relleno', 'plairsoft-integration'),'outline'=>__('Borde', 'plairsoft-integration'),'minimal'=>__('Solo texto', 'plairsoft-integration'),'none'=>__('Ocultar', 'plairsoft-integration')] as $v=>$l): ?><label class="plairsoft-admin__mini-option <?php echo esc_attr($price_style===$v?'plairsoft-admin__mini-option--active':''); ?>"><input type="radio" name="plairsoft_style_settings[price_style]" value="<?php echo esc_attr($v); ?>" <?php checked($price_style,$v); ?> class="ps-style-change" data-class-prefix="plairsoft-gc--price-" data-target-class="plairsoft-gc" /><?php echo esc_html($l); ?></label><?php endforeach; ?></div></td></tr>
                <?php $status_style = plairsoft_style($s, 'status_style'); ?>
                <tr><th><?php esc_html_e('Estado', 'plairsoft-integration'); ?></th><td><div class="plairsoft-admin__mini-picker"><?php foreach (['text'=>__('Texto', 'plairsoft-integration'),'badge'=>__('Badge', 'plairsoft-integration'),'dot'=>__('Con punto', 'plairsoft-integration'),'none'=>__('Ocultar', 'plairsoft-integration')] as $v=>$l): ?><label class="plairsoft-admin__mini-option <?php echo esc_attr($status_style===$v?'plairsoft-admin__mini-option--active':''); ?>"><input type="radio" name="plairsoft_style_settings[status_style]" value="<?php echo esc_attr($v); ?>" <?php checked($status_style,$v); ?> class="ps-style-change" data-class-prefix="plairsoft-gc--status-style-" data-target-class="plairsoft-gc" /><?php echo esc_html($l); ?></label><?php endforeach; ?></div></td></tr>
                <?php $card_style = plairsoft_style($s, 'card_style'); ?>
                <tr><th><?php esc_html_e('Card', 'plairsoft-integration'); ?></th><td><div class="plairsoft-admin__mini-picker"><?php foreach (['shadow'=>__('Sombra', 'plairsoft-integration'),'border'=>__('Borde', 'plairsoft-integration'),'flat'=>__('Plana', 'plairsoft-integration')] as $v=>$l): ?><label class="plairsoft-admin__mini-option <?php echo esc_attr($card_style===$v?'plairsoft-admin__mini-option--active':''); ?>"><input type="radio" name="plairsoft_style_settings[card_style]" value="<?php echo esc_attr($v); ?>" <?php checked($card_style,$v); ?> class="ps-style-change" data-class-prefix="plairsoft-gc--card-" data-target-class="plairsoft-gc" /><?php echo esc_html($l); ?></label><?php endforeach; ?></div></td></tr>
                <tr><th><?php esc_html_e('Color estado abierta', 'plairsoft-integration'); ?></th><td><input type="color" name="plairsoft_style_settings[color_status_open]" value="<?php echo esc_attr(plairsoft_style($s, 'color_status_open')); ?>" class="ps-live" data-var="--plairsoft-status-open" /></td></tr>
                <tr><th><?php esc_html_e('Color estado cerrada', 'plairsoft-integration'); ?></th><td><input type="color" name="plairsoft_style_settings[color_status_closed]" value="<?php echo esc_attr(plairsoft_style($s, 'color_status_closed')); ?>" class="ps-live" data-var="--plairsoft-status-closed" /></td></tr>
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
            <h3 class="plairsoft-admin__subheading plairsoft-admin__subheading--sm"><?php esc_html_e('Datos del organizador', 'plairsoft-integration'); ?></h3>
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
