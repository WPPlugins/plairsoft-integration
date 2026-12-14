/* global jQuery, plairsoftAdmin */
(function ($) {
    'use strict';

    // Toggle API key visibility
    $('#plairsoft-toggle-key').on('click', function () {
        var $input = $('#plairsoft_api_key');
        var isPassword = $input.attr('type') === 'password';
        $input.attr('type', isPassword ? 'text' : 'password');
        $(this).text(isPassword ? (plairsoftAdmin.i18n.hide || 'Ocultar') : (plairsoftAdmin.i18n.show || 'Mostrar'));
    });

    // Validate API key via AJAX
    $('#plairsoft-validate-key').on('click', function () {
        var $btn    = $(this);
        var $status = $('#plairsoft-key-status');
        var apiKey  = $('#plairsoft_api_key').val().trim();
        var fieldId = $('#plairsoft_field_id').val().trim();

        if (!apiKey) {
            $status.text(plairsoftAdmin.i18n.enterKey || 'Introduce la API Key.').removeClass('plairsoft-admin__key-status--success plairsoft-admin__key-status--error').addClass('plairsoft-admin__key-status--error');
            return;
        }

        $btn.prop('disabled', true);
        $status.text(plairsoftAdmin.i18n.validating)
               .removeClass('plairsoft-admin__key-status--success plairsoft-admin__key-status--error')
               .addClass('plairsoft-admin__key-status--loading');

        $.post(plairsoftAdmin.ajaxUrl, {
            action:   'plairsoft_validate_key',
            nonce:    plairsoftAdmin.nonce,
            api_key:  apiKey,
            field_id: fieldId,
        })
        .done(function (res) {
            if (res.success) {
                $status.text(plairsoftAdmin.i18n.valid)
                       .removeClass('plairsoft-admin__key-status--loading plairsoft-admin__key-status--error')
                       .addClass('plairsoft-admin__key-status--success');
            } else {
                $status.text(res.data.message || plairsoftAdmin.i18n.invalid)
                       .removeClass('plairsoft-admin__key-status--loading plairsoft-admin__key-status--success')
                       .addClass('plairsoft-admin__key-status--error');
            }
        })
        .fail(function () {
            $status.text(plairsoftAdmin.i18n.connError || 'Error de conexión.')
                   .removeClass('plairsoft-admin__key-status--loading plairsoft-admin__key-status--success')
                   .addClass('plairsoft-admin__key-status--error');
        })
        .always(function () {
            $btn.prop('disabled', false);
        });
    });

    // Comprobar el cliente OAuth (existe y tiene la redirect_uri de esta web)
    $('#plairsoft-check-oauth').on('click', function () {
        var $btn = $(this);
        var $status = $('#plairsoft-oauth-status');
        $btn.prop('disabled', true);
        $status.text(plairsoftAdmin.i18n.checking).removeClass('plairsoft-admin__key-status--success plairsoft-admin__key-status--error').addClass('plairsoft-admin__key-status--loading');
        $.post(plairsoftAdmin.ajaxUrl, { action: 'plairsoft_check_oauth', nonce: plairsoftAdmin.nonce })
            .done(function (res) {
                var ok = res && res.success;
                $status.text((res && res.data && res.data.message) || '')
                    .removeClass('plairsoft-admin__key-status--loading')
                    .addClass(ok ? 'plairsoft-admin__key-status--success' : 'plairsoft-admin__key-status--error');
            })
            .fail(function () {
                $status.text(plairsoftAdmin.i18n.connError || 'Error de conexión.').removeClass('plairsoft-admin__key-status--loading').addClass('plairsoft-admin__key-status--error');
            })
            .always(function () { $btn.prop('disabled', false); });
    });

    // Create pages via AJAX
    $('#plairsoft-create-pages').on('click', function () {
        var $btn    = $(this);
        var $status = $('#plairsoft-pages-status');

        $btn.prop('disabled', true);
        $status.text(plairsoftAdmin.i18n.creating)
               .removeClass('plairsoft-admin__key-status--success plairsoft-admin__key-status--error')
               .addClass('plairsoft-admin__key-status--loading');

        $.post(plairsoftAdmin.ajaxUrl, {
            action: 'plairsoft_create_pages',
            nonce:  plairsoftAdmin.nonce,
        })
        .done(function (res) {
            if (res.success) {
                $status.text(plairsoftAdmin.i18n.created)
                       .removeClass('plairsoft-admin__key-status--loading plairsoft-admin__key-status--error')
                       .addClass('plairsoft-admin__key-status--success');
                // Reload to show the new pages
                setTimeout(function () { location.reload(); }, 1200);
            } else {
                $status.text(res.data.message || plairsoftAdmin.i18n.createError || 'Error al crear páginas.')
                       .removeClass('plairsoft-admin__key-status--loading plairsoft-admin__key-status--success')
                       .addClass('plairsoft-admin__key-status--error');
                $btn.prop('disabled', false);
            }
        })
        .fail(function () {
            $status.text(plairsoftAdmin.i18n.connError || 'Error de conexión.')
                   .removeClass('plairsoft-admin__key-status--loading plairsoft-admin__key-status--success')
                   .addClass('plairsoft-admin__key-status--error');
            $btn.prop('disabled', false);
        });
    });

    // Layout picker — toggle active class
    $('.plairsoft-admin__layout-option input[type="radio"]').on('change', function () {
        $('.plairsoft-admin__layout-option').removeClass('plairsoft-admin__layout-option--active');
        $(this).closest('.plairsoft-admin__layout-option').addClass('plairsoft-admin__layout-option--active');
    });

}(jQuery));
