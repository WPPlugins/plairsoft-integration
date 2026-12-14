<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
/**
 * Sidebar for calendar page
 * Variables: $field_data (array), $s (style_settings array)
 */
$fd = $field_data ?? [];
$field_name    = $fd['name'] ?? '';
$field_logo    = $fd['logo']['contentUrl'] ?? '';
$field_address = $fd['address'] ?? '';
$field_city    = $fd['city']['name'] ?? '';
$field_state   = $fd['state']['name'] ?? '';
$field_country = $fd['country']['name'] ?? '';
$field_phone   = $fd['phone'] ?? '';
$field_email   = $fd['email'] ?? '';
$field_lat     = $fd['latitude'] ?? '';
$field_lng     = $fd['longitude'] ?? '';
$field_score   = $fd['score'] ?? null;
$field_reviews = (int) ($fd['reviewsCount'] ?? ($fd['reviewCount'] ?? 0));

$org_name  = $s['organizer_name'] ?? '';
$org_phone = $s['organizer_phone'] ?? '';
$org_email = $s['organizer_email'] ?? '';

$show_address    = !isset($s['sidebar_address']) || $s['sidebar_address'];
$show_phone      = !isset($s['sidebar_phone']) || $s['sidebar_phone'];
$show_email      = !isset($s['sidebar_email']) || $s['sidebar_email'];
$show_directions = !isset($s['sidebar_directions']) || $s['sidebar_directions'];
$show_organizer  = !isset($s['sidebar_organizer']) || $s['sidebar_organizer'];
$show_share      = !isset($s['sidebar_share']) || $s['sidebar_share'];

$full_address = implode(', ', array_filter([$field_address, $field_city, $field_state, $field_country]));
$maps_url     = $field_lat && $field_lng ? "https://www.google.com/maps/dir/?api=1&destination={$field_lat},{$field_lng}" : ($full_address ? 'https://www.google.com/maps/search/' . urlencode($full_address) : '');
$share_url    = get_permalink();
$share_title  = get_the_title() . ' — ' . $field_name;
?>

<aside class="plairsoft-sidebar">

    <!-- Field card -->
    <?php if ($field_name): ?>
        <div class="plairsoft-sidebar__card">
            <div class="plairsoft-sidebar__field-header">
                <?php if ($field_logo): ?>
                    <img src="<?php echo esc_url($field_logo); ?>" alt="" class="plairsoft-sidebar__field-logo" />
                <?php endif; ?>
                <div>
                    <strong class="plairsoft-sidebar__field-name"><?php echo esc_html($field_name); ?></strong>
                    <?php if ($field_score !== null): ?>
                        <div class="plairsoft-sidebar__rating">
                            <span class="plairsoft-sidebar__stars"><?php
                                // Cinco estrellas en SVG (las llenas, del color principal); la nota va al lado en cifra
                                $full = (int) round((float) $field_score);
                                for ($i = 0; $i < 5; $i++) plairsoft_the_icon('star', 14, $i < $full ? '' : 'plairsoft-icon--empty');
                            ?></span>
                            <span><?php echo esc_html(number_format_i18n((float) $field_score, 1)); ?></span>
                            <?php if ($field_reviews > 0): ?>
                                <span class="plairsoft-sidebar__reviews">(<?php echo esc_html($field_reviews); ?>)</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($show_address && $full_address): ?>
                <div class="plairsoft-sidebar__row">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    <div>
                        <?php if ($field_address): ?><span><?php echo esc_html($field_address); ?></span><br/><?php endif; ?>
                        <?php if ($field_city || $field_state): ?>
                            <span class="plairsoft-sidebar__muted"><?php echo esc_html(implode(', ', array_filter([$field_city, $field_state]))); ?></span><br/>
                        <?php endif; ?>
                        <?php if ($field_country): ?>
                            <span class="plairsoft-sidebar__muted"><?php echo esc_html($field_country); ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($show_phone && $field_phone): ?>
                <div class="plairsoft-sidebar__row">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                    <a href="tel:<?php echo esc_attr($field_phone); ?>"><?php echo esc_html($field_phone); ?></a>
                </div>
            <?php endif; ?>

            <?php if ($show_email && $field_email): ?>
                <div class="plairsoft-sidebar__row">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                    <a href="mailto:<?php echo esc_attr($field_email); ?>"><?php echo esc_html($field_email); ?></a>
                </div>
            <?php endif; ?>

            <?php if ($show_directions && $maps_url): ?>
                <a href="<?php echo esc_url($maps_url); ?>" target="_blank" rel="noopener" class="plairsoft-sidebar__directions-btn">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
                    <?php esc_html_e('Cómo llegar', 'plairsoft-integration'); ?>
                </a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Organizer -->
    <?php if ($show_organizer && ($org_name || $field_name)): ?>
        <div class="plairsoft-sidebar__card">
            <h4 class="plairsoft-sidebar__heading"><?php esc_html_e('Organizador', 'plairsoft-integration'); ?></h4>
            <div class="plairsoft-sidebar__organizer">
                <strong><?php echo esc_html($org_name ?: $field_name); ?></strong>
                <?php if ($org_phone || $field_phone): ?>
                    <a href="tel:<?php echo esc_attr($org_phone ?: $field_phone); ?>" class="plairsoft-sidebar__org-detail">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.79 19.79 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        <?php echo esc_html($org_phone ?: $field_phone); ?>
                    </a>
                <?php endif; ?>
                <?php if ($org_email || $field_email): ?>
                    <a href="mailto:<?php echo esc_attr($org_email ?: $field_email); ?>" class="plairsoft-sidebar__org-detail">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                        <?php echo esc_html($org_email ?: $field_email); ?>
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Share -->
    <?php if ($show_share): ?>
        <div class="plairsoft-sidebar__card">
            <h4 class="plairsoft-sidebar__heading"><?php esc_html_e('Compartir', 'plairsoft-integration'); ?></h4>
            <p class="plairsoft-sidebar__share-text"><?php esc_html_e('Comparte las partidas de tu campo con la comunidad.', 'plairsoft-integration'); ?></p>
            <div class="plairsoft-sidebar__share-btns">
                <a href="https://wa.me/?text=<?php echo urlencode($share_title . ' ' . $share_url); ?>" target="_blank" rel="noopener" class="plairsoft-sidebar__share-btn plairsoft-sidebar__share-btn--wa" title="WhatsApp">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>
                </a>
                <a href="https://twitter.com/intent/tweet?text=<?php echo urlencode($share_title); ?>&url=<?php echo urlencode($share_url); ?>" target="_blank" rel="noopener" class="plairsoft-sidebar__share-btn plairsoft-sidebar__share-btn--tw" title="X / Twitter">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                </a>
                <a href="https://www.facebook.com/sharer/sharer.php?u=<?php echo urlencode($share_url); ?>" target="_blank" rel="noopener" class="plairsoft-sidebar__share-btn plairsoft-sidebar__share-btn--fb" title="Facebook">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                </a>
                <button type="button" class="plairsoft-sidebar__share-btn plairsoft-sidebar__share-btn--link" title="<?php esc_attr_e('Copiar enlace', 'plairsoft-integration'); ?>" onclick="navigator.clipboard.writeText('<?php echo esc_js($share_url); ?>');this.title='<?php echo esc_js(__('¡Copiado!', 'plairsoft-integration')); ?>'">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                </button>
            </div>
        </div>
    <?php endif; ?>

</aside>
