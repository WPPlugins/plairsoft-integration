<?php if (!defined('ABSPATH')) exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- plantilla incluida desde un método: sus variables son locales, no globales.
?>
<div class="wrap plairsoft-admin">

    <div class="plairsoft-admin__header">
        <div class="plairsoft-admin__logo">
            <?php plairsoft_the_logo(132); ?>
        </div>
        <span class="plairsoft-admin__version">v<?php echo esc_html(PLAIRSOFT_VERSION); ?></span>
    </div>

    <div class="plairsoft-admin__tabs">
        <a href="<?php echo esc_url(admin_url('admin.php?page=plairsoft')); ?>" class="plairsoft-admin__tab plairsoft-admin__tab--active">
            <?php esc_html_e('Configuración', 'plairsoft-integration'); ?>
        </a>
        <a href="<?php echo esc_url(admin_url('admin.php?page=plairsoft-appearance')); ?>" class="plairsoft-admin__tab">
            <?php esc_html_e('Apariencia', 'plairsoft-integration'); ?>
        </a>
    </div>

    <!-- Manager banner -->
    <?php $has_api_key = !empty(get_option('plairsoft_api_key', '')); ?>
    <?php if (!$has_api_key): ?>
    <div class="plairsoft-admin__welcome">
        <div>
            <div class="plairsoft-admin__welcome-title"><?php esc_html_e('¿Aún no tienes cuenta en Plairsoft?', 'plairsoft-integration'); ?></div>
            <div class="plairsoft-admin__welcome-text"><?php esc_html_e('Registra tu campo de airsoft gratis y gestiona partidas, jugadores y pagos desde una sola plataforma.', 'plairsoft-integration'); ?></div>
        </div>
        <div class="plairsoft-admin__welcome-actions">
            <a class="plairsoft-admin__welcome-primary" href="https://manager.plairsoft.com/register" target="_blank" rel="noopener"><?php esc_html_e('Registrar campo gratis', 'plairsoft-integration'); ?></a>
            <a class="plairsoft-admin__welcome-secondary" href="https://manager.plairsoft.com" target="_blank" rel="noopener"><?php esc_html_e('Iniciar sesión', 'plairsoft-integration'); ?></a>
        </div>
    </div>
    <?php else: ?>
    <div class="plairsoft-admin__links">
        <a class="plairsoft-admin__link" href="https://manager.plairsoft.com" target="_blank" rel="noopener">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
            <?php esc_html_e('Abrir Plairsoft Manager', 'plairsoft-integration'); ?>
        </a>
        <a class="plairsoft-admin__link" href="https://manager.plairsoft.com/integraciones" target="_blank" rel="noopener">
            <?php plairsoft_the_icon('link', 14); ?>
            <?php esc_html_e('Gestionar API Keys', 'plairsoft-integration'); ?>
        </a>
    </div>
    <?php endif; ?>

    <?php
    $calendar_page_id   = get_option(Plairsoft_Pages::CALENDAR_OPTION);
    $game_detail_page_id = get_option(Plairsoft_Pages::GAME_DETAIL_OPTION);
    $pages_exist        = $calendar_page_id && $game_detail_page_id;

    $api_key  = get_option('plairsoft_api_key', '');
    $field_id = get_option('plairsoft_field_id', '');
    ?>

    <?php if (isset($_GET['settings-updated'])): // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- solo enseña el aviso de guardado ?>
        <div class="plairsoft-notice plairsoft-notice--success">
            <?php esc_html_e('Configuración guardada.', 'plairsoft-integration'); ?>
        </div>
    <?php endif; ?>

    <div class="plairsoft-admin__card">
        <h2><?php esc_html_e('Conexión con Plairsoft', 'plairsoft-integration'); ?></h2>
        <p class="plairsoft-admin__desc">
            <?php
            /* translators: %1$s: apertura del enlace a Plairsoft Manager, %2$s: cierre del enlace */
            echo wp_kses(sprintf(__('Introduce el Field ID y la API Key de tu campo. Se crean en %1$sPlairsoft Manager → Integraciones%2$s.', 'plairsoft-integration'), '<a href="https://manager.plairsoft.com/integraciones" target="_blank" rel="noopener">', '</a>'), ['a' => ['href' => [], 'target' => [], 'rel' => []]]);
            ?>
        </p>

        <form id="plairsoft-settings-form" method="post" action="options.php">
            <?php settings_fields('plairsoft_settings'); ?>

            <table class="plairsoft-admin__table">
                <tr>
                    <th>
                        <label for="plairsoft_field_id"><?php esc_html_e('Field ID', 'plairsoft-integration'); ?></label>
                    </th>
                    <td>
                        <input
                            type="number"
                            id="plairsoft_field_id"
                            name="plairsoft_field_id"
                            value="<?php echo esc_attr($field_id); ?>"
                            class="regular-text"
                            min="1"
                            required
                        />
                        <p class="description"><?php esc_html_e('ID numérico de tu campo en Plairsoft.', 'plairsoft-integration'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th>
                        <label for="plairsoft_api_key"><?php esc_html_e('API Key', 'plairsoft-integration'); ?></label>
                    </th>
                    <td>
                        <div class="plairsoft-admin__key-row">
                            <input
                                type="password"
                                id="plairsoft_api_key"
                                name="plairsoft_api_key"
                                value="<?php echo esc_attr($api_key); ?>"
                                class="regular-text"
                                autocomplete="off"
                            />
                            <button type="button" id="plairsoft-toggle-key" class="button">
                                <?php esc_html_e('Mostrar', 'plairsoft-integration'); ?>
                            </button>
                            <button type="button" id="plairsoft-validate-key" class="button button-secondary">
                                <?php esc_html_e('Validar', 'plairsoft-integration'); ?>
                            </button>
                            <?php if ($api_key): ?>
                            <button type="button" class="button plairsoft-admin__danger" onclick="if(confirm('<?php echo esc_js(__('¿Eliminar la API Key? El plugin dejará de funcionar hasta que configures una nueva.', 'plairsoft-integration')); ?>')){document.getElementById('plairsoft_api_key').value='';this.closest('form').submit()}">
                                <?php esc_html_e('Eliminar', 'plairsoft-integration'); ?>
                            </button>
                            <?php endif; ?>
                        </div>
                        <span id="plairsoft-key-status" class="plairsoft-admin__key-status"></span>
                        <p class="description">
                            <?php esc_html_e('Genera una API Key en Plairsoft Manager → Integraciones. «Validar» comprueba que es de este campo y la guarda.', 'plairsoft-integration'); ?>
                        </p>
                    </td>
                </tr>
            </table>

            <h3 class="plairsoft-admin__subheading">
                <?php esc_html_e('Inscripción de jugadores', 'plairsoft-integration'); ?>
            </h3>
            <p class="plairsoft-admin__desc">
                <?php esc_html_e('Los jugadores pueden iniciar sesión con su cuenta de Plairsoft e inscribirse a partidas directamente desde tu web.', 'plairsoft-integration'); ?>
            </p>

            <?php
            $client_id_opt  = (string) get_option('plairsoft_client_id', '');
            $has_secret_opt = (string) get_option('plairsoft_client_secret', '') !== '';
            $by_constant    = $client_id_opt === '' && defined('PLAIRSOFT_OAUTH_CLIENT_ID');
            $oauth_ready    = Plairsoft_OAuth::client_id() !== '';
            ?>
            <table class="plairsoft-admin__table">
                <tr>
                    <th><label for="plairsoft_client_id"><?php esc_html_e('Client ID', 'plairsoft-integration'); ?></label></th>
                    <td>
                        <input type="text" id="plairsoft_client_id" name="plairsoft_client_id" value="<?php echo esc_attr($client_id_opt); ?>" class="regular-text" autocomplete="off" placeholder="plf_client_…" />
                        <?php if ($by_constant): ?><p class="description"><?php /* translators: %1$s: wp-config.php, %2$s: nombre de la constante PLAIRSOFT_OAUTH_CLIENT_ID */ echo wp_kses(sprintf(__('Ahora se usa el definido en %1$s (%2$s). Si rellenas este campo, tiene prioridad.', 'plairsoft-integration'), '<code>wp-config.php</code>', '<code>PLAIRSOFT_OAUTH_CLIENT_ID</code>'), ['code' => []]); ?></p><?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th><label for="plairsoft_client_secret"><?php esc_html_e('Client secret', 'plairsoft-integration'); ?></label></th>
                    <td>
                        <input type="password" id="plairsoft_client_secret" name="plairsoft_client_secret" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $has_secret_opt ? esc_attr__('Guardado. Déjalo vacío para mantenerlo', 'plairsoft-integration') : ''; ?>" />
                        <p class="description"><?php esc_html_e('Se da con el cliente, una sola vez. No se vuelve a mostrar.', 'plairsoft-integration'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Estado', 'plairsoft-integration'); ?></th>
                    <td>
                        <?php if ($oauth_ready): ?>
                            <span class="plairsoft-admin__state plairsoft-admin__state--ok"><?php plairsoft_the_icon('circle-check', 16); ?><?php esc_html_e('Configurado', 'plairsoft-integration'); ?></span>
                        <?php else: ?>
                            <span class="plairsoft-admin__state plairsoft-admin__state--ko"><?php plairsoft_the_icon('circle-x', 16); ?><?php esc_html_e('Sin cliente OAuth', 'plairsoft-integration'); ?></span>
                            <p class="description"><?php esc_html_e('Sin él, los jugadores no pueden iniciar sesión ni inscribirse desde la web (solo ver partidas).', 'plairsoft-integration'); ?></p>
                        <?php endif; ?>
                        <?php if ($oauth_ready): ?>
                            <p>
                                <button type="button" id="plairsoft-check-oauth" class="button button-secondary"><?php esc_html_e('Comprobar inicio de sesión', 'plairsoft-integration'); ?></button>
                                <span id="plairsoft-oauth-status" class="plairsoft-admin__key-status"></span>
                            </p>
                        <?php endif; ?>
                    </td>
                </tr>
                <tr>
                    <th><?php esc_html_e('Callback URL', 'plairsoft-integration'); ?></th>
                    <td>
                        <code><?php echo esc_html(Plairsoft_OAuth::redirect_uri()); ?></code>
                        <p class="description"><?php esc_html_e('Tiene que estar registrada, exacta (con o sin www, con https), en el alta del cliente OAuth en Plairsoft.', 'plairsoft-integration'); ?></p>
                    </td>
                </tr>
            </table>

            <h3><?php esc_html_e('Soporte', 'plairsoft-integration'); ?></h3>
            <table class="plairsoft-admin__table">
                <tr>
                    <th><?php esc_html_e('Estado de la web', 'plairsoft-integration'); ?></th>
                    <td>
                        <input type="hidden" name="<?php echo esc_attr(Plairsoft_Site_Info::OPTION); ?>" value="0" />
                        <label>
                            <input type="checkbox" name="<?php echo esc_attr(Plairsoft_Site_Info::OPTION); ?>" value="1" <?php checked((bool) get_option(Plairsoft_Site_Info::OPTION, false)); ?> />
                            <?php esc_html_e('Enviar a Plairsoft el estado técnico de esta web', 'plairsoft-integration'); ?>
                        </label>
                        <p class="description"><?php esc_html_e('Con cada consulta a Plairsoft y una vez al día: dirección de la web, versiones de WordPress y PHP, si el plugin se actualiza solo, idioma, tema y plantillas del plugin que sobrescribe, plugin de caché, si el inicio de sesión está configurado y el último fallo con Plairsoft. Sirve para que el equipo de Plairsoft vea qué webs necesitan una actualización o tienen problemas. Nada de visitantes ni de jugadores. Desactivado, solo se envía la versión del plugin.', 'plairsoft-integration'); ?></p>
                    </td>
                </tr>
            </table>

            <?php submit_button(__('Guardar configuración', 'plairsoft-integration')); ?>
        </form>
    </div>

    <div class="plairsoft-admin__card">
        <h2><?php esc_html_e('Páginas', 'plairsoft-integration'); ?></h2>
        <p class="plairsoft-admin__desc"><?php esc_html_e('El calendario y la ficha de partida son dos páginas con sus shortcodes. Si falta alguna, créala con el botón.', 'plairsoft-integration'); ?></p>

        <?php
        $plairsoft_pages = [
            __('Calendario de partidas', 'plairsoft-integration') => (int) $calendar_page_id,
            __('Ficha de partida', 'plairsoft-integration')       => (int) $game_detail_page_id,
        ];
        $missing = array_filter($plairsoft_pages, fn($id) => !$id || get_post_status($id) === false);
        ?>
        <div class="plairsoft-admin__pages-list">
            <?php foreach ($plairsoft_pages as $label => $id): if (isset($missing[$label])) continue; ?>
                <div class="plairsoft-admin__page-item">
                    <span class="plairsoft-admin__page-dot plairsoft-admin__page-dot--green"></span>
                    <strong><?php echo esc_html($label); ?></strong>
                    <a href="<?php echo esc_url(get_permalink($id)); ?>" target="_blank" rel="noopener" class="plairsoft-admin__page-link">
                        <?php echo esc_url(get_permalink($id)); ?>
                    </a>
                    <a href="<?php echo esc_url(get_edit_post_link($id)); ?>" class="button button-small"><?php esc_html_e('Editar', 'plairsoft-integration'); ?></a>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($missing): ?>
            <div class="plairsoft-admin__pages-missing">
                <p><?php /* translators: %s: lista de páginas que faltan, separadas por comas */ echo esc_html(sprintf(__('Falta: %s.', 'plairsoft-integration'), implode(', ', array_keys($missing)))); ?></p>
                <button type="button" id="plairsoft-create-pages" class="button button-primary"><?php esc_html_e('Crear páginas automáticamente', 'plairsoft-integration'); ?></button>
                <span id="plairsoft-pages-status" class="plairsoft-admin__key-status"></span>
            </div>
        <?php endif; ?>
    </div>

    <div class="plairsoft-admin__card plairsoft-admin__card--shortcodes">
        <h2><?php esc_html_e('Shortcodes disponibles', 'plairsoft-integration'); ?></h2>
        <table class="plairsoft-admin__table">
            <tr>
                <td><code>[plairsoft_calendar]</code></td>
                <td><?php esc_html_e('Muestra el listado de partidas próximas del campo.', 'plairsoft-integration'); ?></td>
            </tr>
            <tr>
                <td><code>[plairsoft_game_detail]</code></td>
                <td><?php esc_html_e('Ficha de una partida con la inscripción. Va en la página «Ficha de partida»; los enlaces del calendario llevan a ella.', 'plairsoft-integration'); ?></td>
            </tr>
            <tr>
                <td><code>[plairsoft_user_menu]</code></td>
                <td><?php esc_html_e('Botón de inicio de sesión / menú de usuario. Ideal para el header de tu web.', 'plairsoft-integration'); ?></td>
            </tr>
        </table>
    </div>

</div>
