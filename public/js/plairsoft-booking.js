/* Plairsoft Booking Flow — Complete */
/* global plairsoftPublic */
(function () {
    'use strict';

    var modal, currentStep = 0;
    var gameId, bookingData = null;
    // Los extras elegidos: el id del producto del campo, repetido una vez por unidad ([12, 12, 15])
    var selectedProducts = [];
    // Extras cuyos avisos ya se han aceptado en esta reserva (id del producto del campo → true)
    var acceptedNotices = {};
    var selectedPaymentType = null;
    var selectedTeam = null;
    var selectedRole = null;
    var insuranceData = {};
    var signaturePad = null;
    var passwordVerified = false;
    // Contraseña de la partida privada que check_password ha dado por buena, tal cual la escribió
    // (sin trim: la API la compara exacta). Solo en memoria: no va al HTML ni al sessionStorage.
    var gamePassword = '';
    // Por qué se ha vuelto al paso de la contraseña (la API la ha rechazado al apuntarse o al pagar)
    var passwordError = '';
    // 'reserva' (inscribirse) o 'lista' (apuntarse a la lista de espera de una partida llena)
    var mode = 'reserva';
    // Precio de la entrada con cada forma de pago (`get_price` del backend), por su tipo
    var prices = {};

    var STEPS = [];
    // Reserva a medias mientras el jugador paga en Stripe: la vuelta recarga la página
    var PAY_KEY = 'plairsoft_pending_payment_';

    // Textos en el idioma de la web (plairsoft_js_strings() en PHP). La clave es el propio texto en
    // español, que es también el respaldo: sin traducción, o con una página cacheada de antes, sale tal cual.
    var I18N = (typeof plairsoftPublic !== 'undefined' && plairsoftPublic.i18n) || {};
    function fill(s, args) {
        var i = 0;
        return String(s).replace(/%(?:(\d+)\$)?([sd%])/g, function (m, pos, type) {
            if (type === '%') return '%';
            var v = args[pos ? pos - 1 : i++];
            return type === 'd' ? String(parseInt(v, 10) || 0) : String(v == null ? '' : v);
        });
    }
    /** Texto traducido con los huecos (%s, %d, %1$s) rellenos, sin escapar: textContent, alert, confirm. */
    function tr(text) { return fill(typeof I18N[text] === 'string' ? I18N[text] : text, Array.prototype.slice.call(arguments, 1)); }
    /** Lo mismo, escapado para meterlo en HTML. */
    function t(text) {
        var args = Array.prototype.slice.call(arguments, 1).map(esc);
        return fill(esc(typeof I18N[text] === 'string' ? I18N[text] : text), args);
    }
    /** Texto con su propio marcado (<strong>): la traducción va tal cual y los huecos, escapados. */
    function th(text) {
        var args = Array.prototype.slice.call(arguments, 1).map(esc);
        return fill(typeof I18N[text] === 'string' ? I18N[text] : text, args);
    }
    /** Singular o plural según n (español y portugués: una forma para 1 y otra para el resto). */
    function tn(single, plural, n) {
        var forms = I18N[single + '|' + plural];
        var s = Array.isArray(forms) ? forms[n === 1 ? 0 : 1] : (n === 1 ? single : plural);
        return esc(fill(s, [n]));
    }

    // ── Price calculation ────────────────────────
    // El precio de la entrada lo pone el backend según la forma de pago (`get_price`): la oferta
    // anticipada solo cuenta pagando online y con antelación, y el descuento de socio solo para
    // quien lo es. Hasta elegir forma de pago, el precio de la partida, sin rebajar.
    // Una oferta del campo (primera vez, Premium, premio de la tarjeta) llega con su nombre (`label`).
    function discountLabel(reason, label) {
        if (reason === 'oferta') return label || tr('Oferta');
        return reason === 'partner' ? tr('Socio del campo') : tr('Pago anticipado');
    }

    function calcTotal() {
        if (!bookingData) return { base: 0, extras: 0, discounts: [], ticket: 0, total: 0 };
        var base = bookingData.basePrice || bookingData.price || 0;
        var ticket = base;
        var discounts = [];
        var priced = selectedPaymentType ? prices[selectedPaymentType.type] : null;
        if (priced) {
            base = priced.base;
            ticket = priced.final;
            discounts = priced.discounts || [];
        }

        var extras = 0;
        var products = bookingData.products || [];
        selectedProducts.forEach(function (pid) {
            products.forEach(function (p) {
                var fp = p.fieldProduct || p;
                if (fp.id === pid) extras += (fp.price || 0);
            });
        });

        return { base: base, extras: extras, discounts: discounts, ticket: ticket, total: Math.max(0, ticket) + extras };
    }

    /** Pide (una vez por forma de pago) el precio de la entrada y vuelve a pintar el paso. */
    function loadPrice(pt, then) {
        if (!pt || prices[pt.type]) { if (then) then(); return; }
        ajax('get_price', { payment_type: pt.type }, function (res) {
            if (res.success && res.data) prices[pt.type] = res.data;
            if (then) then();
        }, function () { if (then) then(); });
    }

    function renderPriceSummary() {
        var p = calcTotal();
        var html = '<div class="plairsoft-booking-price">';
        html += '<div class="plairsoft-booking-price__row"><span>' + t('Entrada') + '</span><span>' + money(p.base) + '</span></div>';
        p.discounts.forEach(function (d) {
            html += '<div class="plairsoft-booking-price__row plairsoft-booking-price__row--discount"><span>' + esc(discountLabel(d.reason, d.label)) + '</span><span>-' + money(d.amount) + '</span></div>';
        });
        if (p.extras > 0) {
            html += '<div class="plairsoft-booking-price__row"><span>' + t('Extras') + '</span><span>+' + money(p.extras) + '</span></div>';
        }
        html += '<div class="plairsoft-booking-price__total"><span>' + t(mode === 'lista' ? 'Si consigues plaza' : 'Total') + '</span><span>' + money(p.total) + '</span></div>';
        html += '</div>';
        return html;
    }

    // ── Open booking ─────────────────────────────
    function startFlow(gid, flowMode) {
        gameId = gid;
        mode = flowMode;
        currentStep = 0;
        selectedProducts = [];
        acceptedNotices = {};
        selectedPaymentType = null;
        selectedTeam = null;
        selectedRole = null;
        insuranceData = {};
        signaturePad = null; // la firma de una reserva anterior en la misma página no vale para esta
        passwordVerified = false;
        gamePassword = '';
        passwordError = '';
        soldOutMsg = '';
        prices = {};
        showModal();
        showLoading();
        loadBookingData();
    }
    window.plairsoftStartBooking = function (gid) { startFlow(gid, 'reserva'); };
    /** Apuntarse a la lista de espera de una partida llena: la misma reserva, sin cobrar nada. */
    window.plairsoftStartWaitlist = function (gid) { startFlow(gid, 'lista'); };

    function ajax(action, data, callback, onNetworkError) {
        var fd = new FormData();
        fd.append('action', 'plairsoft_' + action);
        fd.append('nonce', plairsoftPublic.nonce || '');
        fd.append('game_id', gameId);
        if (data) Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
        fetch(plairsoftPublic.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(callback)
            .catch(function () { if (onNetworkError) onNetworkError(); else showError(tr('Error de conexión.')); });
    }

    function loadBookingData() {
        ajax('get_game_booking_data', {}, function (res) {
            if (!res.success) {
                if (res.data && res.data.need_login) { window.plairsoftOpenLogin(); closeModal(); return; }
                showError(res.data ? res.data.message : tr('Error al cargar datos.'));
                return;
            }
            bookingData = res.data;
            var wl = bookingData.waitlist;
            setTitle(mode === 'lista' ? tr('Lista de espera') : tr('Reservar plaza'));

            // canJoin validation
            if (!bookingData.isUpcoming) { showError(tr('Esta partida ya ha comenzado o ha pasado.')); return; }
            if (bookingData.joined) { showError(tr('Ya estás inscrito en esta partida.')); return; }
            // No llega a la edad mínima de la partida, o le falta la fecha de nacimiento: se dice
            // ya (con la frase del backend), antes de pedirle extras, seguro y forma de pago
            if (bookingData.blocked && bookingData.blocked.message) { showError(bookingData.blocked.message); return; }
            if (mode === 'lista') {
                if (!wl) { showError(tr('Esta partida no tiene lista de espera.')); return; }
                if (wl.mine) { showError(tr('Ya estás en la lista de espera de esta partida.')); return; }
                if (!bookingData.isFull) { offerSwitch(tr('Ya hay sitio en la partida: inscríbete directamente.'), tr('Inscribirme'), 'reserva'); return; }
                if (wl.closed) { showError(tr('El campo ha cerrado la lista de espera: no admite a más gente.')); return; }
                if (bookingData.isSignUpClosed) { showError(tr('Las inscripciones de esta partida ya están cerradas.')); return; }
            } else if (bookingData.isFull) {
                // Llena (también con sitio si hay gente esperando): la lista, si la hay y admite gente
                if (wl && !wl.closed && !wl.mine && !bookingData.isSignUpClosed) {
                    offerSwitch(tr('La partida se ha llenado. Si alguien se borra, la plaza pasa al primero de la lista de espera. Apuntarse es gratis.'), tr('Apuntarme a la lista'), 'lista');
                } else {
                    showError(tr('La partida está completa. No quedan plazas.'));
                }
                return;
            } else if (bookingData.isSignUpClosed) {
                showError(tr('Las inscripciones de esta partida ya están cerradas.'));
                return;
            }
            if (!bookingData.hasAvailablePayments) { showError(tr('No hay métodos de pago disponibles para esta partida.')); return; }

            // Datos del seguro guardados en el perfil: solo si esta partida pide seguro
            if (bookingData.insurance && bookingData.userData) {
                if (bookingData.userData.identifierDocument) insuranceData.identifierDocument = bookingData.userData.identifierDocument;
                if (bookingData.userData.address) insuranceData.address = bookingData.userData.address;
                if (bookingData.userData.birthdate) insuranceData.birthdate = bookingData.userData.birthdate;
            }

            // Build steps
            STEPS = [];
            var hasProducts = bookingData.products && bookingData.products.length > 0;
            var hasInsurance = !!bookingData.insurance;
            var hasPassword = !!bookingData.hasPassword;

            if (mode === 'lista') STEPS.push('howto');
            if (hasPassword) STEPS.push('password');
            if (hasProducts) STEPS.push('extras');
            if (hasInsurance) STEPS.push('insurance');
            STEPS.push('payment');
            STEPS.push('done');

            renderCurrentStep();
        });
    }

    // ── Modal ────────────────────────────────────
    function showModal() {
        if (!modal) {
            modal = document.createElement('div');
            modal.className = 'plairsoft-booking-overlay';
            modal.innerHTML = '<div class="plairsoft-booking-modal" role="dialog" aria-modal="true" aria-labelledby="pb-title" tabindex="-1">' +
                '<div class="plairsoft-booking-modal__header"><h3 id="pb-title">' + t('Reservar plaza') + '</h3>' +
                '<button type="button" class="plairsoft-booking-modal__close" aria-label="' + t('Cerrar') + '" onclick="plairsoftCloseBooking()">' + icon('x', 20) + '</button></div>' +
                '<div class="plairsoft-booking-modal__progress" id="pb-progress"></div>' +
                '<div class="plairsoft-booking-modal__body" id="pb-body"></div>' +
                '<div class="plairsoft-booking-modal__footer" id="pb-footer"></div></div>';
            modal.addEventListener('click', function (e) { if (e.target === modal) plairsoftCloseBooking(); });
            document.body.appendChild(modal);
        }
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
        hideBackground();
        // El foco entra en la hoja: lo de detrás está inert y el teclado tiene que estar aquí
        var dialog = modal.querySelector('[role="dialog"]');
        if (dialog && !dialog.contains(document.activeElement)) dialog.focus();
    }

    // Escape cierra solo lo de más arriba: una ventana encima (política, avisos de un extra) antes
    // que la hoja. Cierra con el mismo botón que usaría el jugador, así pasa lo mismo que con él;
    // si ese botón no se puede usar en ese momento, Escape tampoco cierra. Los avisos de un extra
    // atienden su propio Escape (showNotices) y no llega aquí.
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape' && e.key !== 'Esc') return;
        if (e.defaultPrevented) return;
        var open = Array.prototype.filter.call(document.querySelectorAll('.plairsoft-booking-overlay'), function (o) {
            return o.style.display !== 'none' && o.getClientRects().length > 0;
        });
        var top = open[open.length - 1];
        if (!top) return;
        var close = top.querySelector('.plairsoft-booking-modal__close');
        if (!close || close.disabled || close.getAttribute('aria-disabled') === 'true') return;
        e.preventDefault();
        close.click();
    });

    // Con la hoja abierta, el resto de la página sale del alcance del lector y del tabulador
    // (aria-modal solo no basta en todos los lectores). Se marca lo que estaba sin marcar y se
    // devuelve tal cual al cerrar; las ventanas que se abren encima (avisos, política) van
    // después en el body y no se tocan.
    var hiddenBehind = [];
    var focusBefore = null;
    function hideBackground() {
        if (hiddenBehind.length) return;
        focusBefore = document.activeElement;
        Array.prototype.forEach.call(document.body.children, function (node) {
            if (node === modal || /^(SCRIPT|STYLE|LINK|TEMPLATE|NOSCRIPT)$/.test(node.tagName)) return;
            if (node.inert || node.getAttribute('aria-hidden') === 'true') return;
            node.inert = true;
            node.setAttribute('aria-hidden', 'true');
            hiddenBehind.push(node);
        });
    }
    function showBackground() {
        hiddenBehind.forEach(function (node) {
            node.inert = false;
            node.removeAttribute('aria-hidden');
        });
        hiddenBehind = [];
        if (focusBefore && document.contains(focusBefore) && focusBefore.focus) focusBefore.focus();
        focusBefore = null;
    }

    window.plairsoftCloseBooking = function () {
        if (modal) modal.style.display = 'none';
        document.body.style.overflow = '';
        showBackground();
    };
    function closeModal() { plairsoftCloseBooking(); }

    function showLoading() {
        el('pb-body').innerHTML = '<div class="pb-state pb-state--loading" role="status"><div class="pb-spinner"></div>' + t('Cargando...') + '</div>';
        el('pb-footer').innerHTML = '';
    }

    function showError(msg) {
        el('pb-progress').innerHTML = '';
        el('pb-body').innerHTML = stateHtml('error', 'alert', '', '<p class="pb-state__error">' + esc(msg) + '</p>');
        el('pb-footer').innerHTML = '';
    }

    function setTitle(text) { el('pb-title').textContent = text; }

    /** No se puede seguir por aquí, pero sí por el otro camino (inscribirse o la lista de espera). */
    function offerSwitch(msg, action, toMode) {
        el('pb-progress').innerHTML = '';
        el('pb-body').innerHTML = stateHtml('waiting', toMode === 'lista' ? 'hourglass' : 'ticket', '', '<p class="pb-state__text">' + esc(msg) + '</p>');
        renderFooter(null, esc(action), toMode === 'lista' ? 'plairsoftStartWaitlist(' + (parseInt(gameId, 10) || 0) + ')' : 'plairsoftStartBooking(' + (parseInt(gameId, 10) || 0) + ')');
    }

    function el(id) { return document.getElementById(id) || document.createElement('div'); }

    /**
     * Icono en SVG en línea, con los trazados que manda PHP (plairsoft_icon_paths(), en plairsoftPublic.icons):
     * los mismos que plairsoft_icon(). Hereda el color del texto y es decorativo (aria-hidden).
     */
    function icon(name, size) {
        var paths = (typeof plairsoftPublic !== 'undefined' && plairsoftPublic.icons) || {};
        if (!paths[name]) return '';
        size = size || 16;
        return '<svg class="plairsoft-icon" width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="' + (name === 'star' ? 'currentColor' : 'none') +
            '" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + paths[name] + '</svg>';
    }
    window.plairsoftIcon = icon;

    /** Icono de cada forma de pago: 0 efectivo en el campo · 1 online · 2 tarjeta en el campo. */
    function payIcon(type) { return icon({ 0: 'banknote', 1: 'globe', 2: 'credit-card' }[type] || 'credit-card'); }

    /**
     * Pantalla de resultado de la ventana (hecha, en espera, error): icono en su círculo, título y líneas. `kind`
     * es success | waiting | error | '' y solo cambia el color del icono: el título dice lo que ha pasado.
     */
    function stateHtml(kind, iconName, title, lines) {
        return '<div class="pb-state' + (kind ? ' pb-state--' + kind : '') + '" role="status">' +
            (iconName ? '<div class="pb-state__icon">' + icon(iconName, 30) + '</div>' : '') +
            (title ? '<h3 class="pb-state__title">' + title + '</h3>' : '') + (lines || '') + '</div>';
    }
    /** Botón ancho del pie (Cerrar, Ver la partida). */
    function blockButton(label, action) {
        return '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary plairsoft-booking-btn--block" onclick="' + action + '">' + label + '</button>';
    }
    function esc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    /** Color de equipo de la API: solo hexadecimal, que va dentro de un style. */
    function safeColor(c) { return /^#[0-9a-f]{3,8}$/i.test(String(c || '')) ? c : ''; }

    // ── Progress ─────────────────────────────────
    var stepLabels = { howto: t('Cómo funciona'), password: t('Acceso'), extras: t('Extras'), insurance: t('Seguro'), payment: t('Pago'), done: t('Listo') };

    function renderProgress() {
        var html = '<div class="plairsoft-booking-steps">';
        STEPS.forEach(function (s, i) {
            if (s === 'done') return; // Don't show "done" in progress
            var cls = i < currentStep ? 'completed' : (i === currentStep ? 'active' : '');
            // En la lista de espera no se paga: el último paso es el resumen
            var label = s === 'payment' && mode === 'lista' ? t('Resumen') : stepLabels[s];
            html += '<div class="plairsoft-booking-step plairsoft-booking-step--' + cls + '">' +
                '<span class="plairsoft-booking-step__num">' + (i + 1) + '</span>' +
                '<span class="plairsoft-booking-step__label">' + label + '</span></div>';
        });
        html += '</div>';
        el('pb-progress').innerHTML = html;
    }

    function renderCurrentStep() {
        renderProgress();
        var step = STEPS[currentStep];
        if (step === 'howto') renderHowto();
        else if (step === 'password') renderPassword();
        else if (step === 'extras') renderExtras();
        else if (step === 'insurance') renderInsurance();
        else if (step === 'payment') renderPayment();
        else if (step === 'done') renderDone();
    }

    function renderFooter(back, next, action, disabled) {
        var html = '<div class="pb-actions">';
        html += back ? '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--secondary" onclick="plairsoftBookingBack()">' + back + '</button>' : '<div></div>';
        html += next ? '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" id="pb-next" onclick="' + action + '"' + (disabled ? ' disabled' : '') + '>' + next + '</button>' : '';
        html += '</div>';
        el('pb-footer').innerHTML = html;
    }

    window.plairsoftBookingBack = function () { if (currentStep > 0) { currentStep--; renderCurrentStep(); } };
    window.plairsoftBookingNext = function () { currentStep++; renderCurrentStep(); };

    // ── Step: Cómo funciona (lista de espera) ────
    /** Plazo de la plaza guardada en palabras («2 h», «30 min»), con las cifras que manda el backend. */
    function minutesText(m) {
        m = parseInt(m, 10) || 0;
        return m >= 60 && m % 60 === 0 ? tr('%d h', m / 60) : tr('%d min', m);
    }

    function renderHowto() {
        var wl = bookingData.waitlist || {};
        var plazo = wl.deadline || {};
        var html = '<h4 class="pb-h">' + t('Si alguien se borra, entras') + '</h4>';
        html += '<p class="pb-hint">' + t('Por turno de la lista. No hace falta estar pendiente del móvil.') + '</p>';
        html += '<ol class="plairsoft-booking-howto">';
        html += '<li><strong>' + t('Te apuntas gratis.') + '</strong> ' + t('Eliges extras y forma de pago. Ahora no pagas nada.') + '</li>';
        html += '<li><strong>' + t('Esperas tu turno.') + '</strong> ' + t('Ves tu puesto en la ficha de la partida. Puedes salir cuando quieras.') + '</li>';
        html += '<li><strong>' + t('Se libera una plaza.') + '</strong> ' + t('Pasa al primero de la lista. Según cómo pagues:') +
            '<ul><li>' + th('<strong>En el campo:</strong> entras directo y pagas en el campo.') + '</li>' +
            '<li>' + th('<strong>Online:</strong> tienes %1$s para pagar (%2$s si falta poco).', minutesText(plazo.minutos || 120), minutesText(plazo.minutosCercaDelInicio || 30)) + '</li></ul></li>';
        html += '</ol>';
        html += '<p class="pb-hint pb-hint--sm">' + t('Si te toca de noche, tu plazo empieza a contar a las %s (si la partida no es antes).', (parseInt(plazo.nocheHasta, 10) || 8) + ':00') + '</p>';
        if (wl.waiting) html += '<p class="pb-hint pb-hint--sm">' + tn('%d persona esperando', '%d personas esperando', (wl.waiting || 0) + (wl.held || 0)) + '</p>';
        el('pb-body').innerHTML = html;
        renderFooter(t('Ahora no'), t('Apuntarme a la lista'), 'plairsoftBookingNext()');
        // «Ahora no» cierra, no vuelve atrás (es el primer paso)
        var back = el('pb-footer').querySelector('.plairsoft-booking-btn--secondary');
        if (back) back.setAttribute('onclick', 'plairsoftCloseBooking()');
    }

    // ── Step: Password ───────────────────────────
    function renderPassword() {
        var html = '<h4 class="pb-h">' + t('Contraseña de partida') + '</h4>';
        html += '<p class="pb-hint">' + t('Esta partida requiere contraseña para inscribirse.') + '</p>';
        html += '<div class="plairsoft-booking-form">';
        html += '<label>' + t('Contraseña') + '<input type="password" id="pb-pw" placeholder="' + t('Introduce la contraseña') + '" /></label>';
        html += '</div>';
        html += '<div id="pb-pw-status" class="pb-status" role="alert">' + (passwordError ? '<span class="pb-error-text">' + esc(passwordError) + '</span>' : '') + '</div>';
        el('pb-body').innerHTML = html;
        renderFooter(null, t('Verificar y continuar'), 'plairsoftVerifyPassword()');
    }

    window.plairsoftVerifyPassword = function () {
        var pw = document.getElementById('pb-pw').value;
        var status = document.getElementById('pb-pw-status');
        if (!pw) { status.innerHTML = '<span class="pb-error-text">' + t('Introduce la contraseña.') + '</span>'; return; }
        var btn = document.getElementById('pb-next');
        if (btn) { btn.disabled = true; btn.textContent = tr('Verificando...'); }
        ajax('check_password', { password: pw }, function (res) {
            if (res.success) {
                passwordVerified = true;
                gamePassword = pw;
                passwordError = '';
                plairsoftBookingNext();
            } else {
                status.innerHTML = '<span class="pb-error-text">' + esc(res.data.message) + '</span>';
                if (btn) { btn.disabled = false; btn.textContent = tr('Verificar y continuar'); }
            }
        });
    };

    /**
     * La API ha rechazado la contraseña al apuntarse o al pagar (`game_password_invalid`: la
     * organización la ha cambiado después de escribirla; `game_password_required`: no se ha
     * mandado). No se ha inscrito ni cobrado nada: se vuelve al paso de la contraseña con el
     * motivo para que la escriba otra vez. Si la reserva no tenía ese paso, se añade.
     */
    function backToPassword(d) {
        var code = d && d.code;
        if (code !== 'game_password_invalid' && code !== 'game_password_required') return false;
        passwordVerified = false;
        gamePassword = '';
        passwordError = d.message || tr('La contraseña no es la de esta partida. Puede que la organización la haya cambiado: escríbela de nuevo.');
        if (bookingData) bookingData.hasPassword = true;
        var idx = STEPS.indexOf('password');
        if (idx === -1) {
            idx = STEPS[0] === 'howto' ? 1 : 0;
            STEPS.splice(idx, 0, 'password');
        }
        currentStep = idx;
        renderCurrentStep();
        return true;
    }

    // ── Step: Extras ─────────────────────────────
    // Desde oct-2026 el backend impone las unidades de cada extra (games.md §11.25): el detalle
    // trae `remaining` (las que quedan) y, si se agota mientras se reserva, la inscripción y el
    // cobro responden 409 `product_sold_out` sin cobrar ni inscribir.
    var QUEDAN_HASTA = 10; // «Quedan N» solo con esto o menos, como la app y la web
    var soldOutMsg = '';   // aviso del último 409 `product_sold_out`, encima de los extras

    /** Unidades que quedan de un extra, o null si el backend no lo dice (uno anterior al tope). */
    function remainingOf(p) {
        return p.fieldProduct && typeof p.remaining === 'number' ? p.remaining : null;
    }

    // Desde dic-2026 (games.md §11.33 y §11.34) cada extra del campo puede traer tres claves más en
    // `fieldProduct`: `multiplePerPlayer` (se puede pedir más de uno por jugador), `description` (una
    // línea que lo explica) y `notices` (hasta 3 avisos que el jugador acepta al añadirlo). Sin ellas
    // —un backend anterior— todo sigue como antes: una casilla por extra, 0 o 1.
    //
    // Las unidades viajan repitiendo el id (`productIds: [12, 12, 15]`, `products=12,12,15`), así que la
    // selección es esa misma lista y nada la deduplica por el camino. Las cuentas son funciones sin
    // estado, a la vista en `window.plairsoftExtras` para poder probarlas.
    var MAX_UNITS = 99; // lo más que el backend registra y cobra de un extra (ExistenciasDeExtras::MAXIMO_POR_EXTRA)

    /** Un entero no negativo, o null si no es un número de verdad. */
    function wholeOrNull(n) {
        return typeof n === 'number' && isFinite(n) ? Math.max(0, Math.floor(n)) : null;
    }
    /** Si el extra se puede pedir más de una vez por jugador. Ausente o null (backend anterior): no. */
    function allowsMany(fp) { return !!fp && fp.multiplePerPlayer === true; }
    /** Hasta cuántas unidades se pueden elegir: una si no admite varias; si las admite, las que quedan y nunca más de 99. */
    function maxUnits(fp, left) {
        left = wholeOrNull(left);
        if (!allowsMany(fp)) return left === null ? 1 : Math.min(1, left);
        return Math.min(left === null ? MAX_UNITS : left, MAX_UNITS);
    }
    /** Cuántas unidades de un extra hay en una lista de ids: cada aparición es una. */
    function unitsOf(ids, id) {
        var n = 0;
        (ids || []).forEach(function (other) { if (other === id) n++; });
        return n;
    }
    /** La lista con `units` unidades del extra `id` (0 lo quita); los demás, como estaban. */
    function withUnits(ids, id, units) {
        var out = (ids || []).filter(function (other) { return other !== id; });
        for (var i = 0, n = wholeOrNull(units) || 0; i < n; i++) out.push(id);
        return out;
    }
    /** Deja cada extra en su tope como mucho (`capOf(id)`: undefined para no tocarlo; 0 lo quita entero). */
    function trimToCaps(ids, capOf) {
        var seen = {};
        return (ids || []).filter(function (id) {
            var cap = capOf(id);
            seen[id] = (seen[id] || 0) + 1;
            return cap === undefined || cap === null || seen[id] <= cap;
        });
    }
    /** Los extras elegidos, cada uno una vez y con sus unidades, en el orden en que los ofrece la partida. */
    function chosenExtras(products, ids) {
        var seen = {}, out = [];
        (products || []).forEach(function (p) {
            var fp = (p && p.fieldProduct) || p;
            if (!fp || seen[fp.id]) return;
            var units = unitsOf(ids, fp.id);
            if (!units) return;
            seen[fp.id] = true;
            out.push({ fp: fp, units: units });
        });
        return out;
    }
    /** La descripción del extra, o '' si no tiene (o el backend no la manda). */
    function extraDescription(fp) {
        return fp && typeof fp.description === 'string' ? fp.description.trim() : '';
    }
    /** Los avisos del extra que dicen algo, en su orden. Sin ellos (backend anterior), ninguno. */
    function extraNotices(fp) {
        var list = fp && Array.isArray(fp.notices) ? fp.notices : [];
        return list.filter(function (n) {
            return n && typeof n === 'object' && ((typeof n.title === 'string' && n.title.trim()) || (typeof n.text === 'string' && n.text.trim()));
        });
    }
    /**
     * Si pasar de `before` a `after` unidades enseña antes los avisos: solo al poner la primera, si el
     * extra tiene avisos y no se han aceptado ya en esta reserva. Subir de 1 a 2, bajar o quitarlo, nunca.
     */
    function asksNotices(fp, before, after, accepted) {
        return before === 0 && after > 0 && extraNotices(fp).length > 0 && !(accepted && accepted[fp.id]);
    }
    /**
     * La selección después de un 409 `product_sold_out`: cada extra de `soldOut` (`[{id, remaining}]`)
     * baja a las que quedan, y sale entero si no queda ninguna o el backend no dice cuántas (uno
     * anterior a dic-2026: agotado, como antes).
     */
    function afterSoldOut(ids, soldOut) {
        var left = {};
        (soldOut || []).forEach(function (s) {
            var id = parseInt(s && s.id, 10);
            if (id) left[id] = wholeOrNull(s.remaining) || 0;
        });
        return trimToCaps(ids, function (id) { return left.hasOwnProperty(id) ? left[id] : undefined; });
    }
    /** Lo que baja el total al pasar de `ids` a `rest` (unidades quitadas por el precio de cada extra). */
    function priceOfRemoved(ids, rest, priceOf) {
        var less = 0, done = {};
        (ids || []).forEach(function (id) {
            if (done[id]) return;
            done[id] = true;
            less += (unitsOf(ids, id) - unitsOf(rest, id)) * (parseFloat(priceOf[id]) || 0);
        });
        return less;
    }
    window.plairsoftExtras = {
        MAX_UNITS: MAX_UNITS, allowsMany: allowsMany, maxUnits: maxUnits, unitsOf: unitsOf, withUnits: withUnits,
        trimToCaps: trimToCaps, chosenExtras: chosenExtras, extraDescription: extraDescription, extraNotices: extraNotices,
        asksNotices: asksNotices, afterSoldOut: afterSoldOut, priceOfRemoved: priceOfRemoved
    };

    /** El extra de la partida con ese id de producto del campo (`{p, fp}`), o null. */
    function findExtra(id) {
        var found = null;
        ((bookingData && bookingData.products) || []).forEach(function (p) {
            var fp = p.fieldProduct || p;
            if (!found && fp && fp.id === id) found = { p: p, fp: fp };
        });
        return found;
    }

    function renderExtras() {
        var products = bookingData.products || [];
        var html = '<h4 class="pb-h">' + t('Extras opcionales') + '</h4>';
        html += '<p class="pb-hint">' + (mode === 'lista' ? t('Añade extras para cuando consigas plaza.') : t('Añade extras a tu reserva.')) + '</p>';
        if (soldOutMsg) html += '<p class="plairsoft-booking-alert">' + esc(soldOutMsg) + '</p>';
        products.forEach(function (p) {
            var fp = p.fieldProduct || p;
            var checked = selectedProducts.indexOf(fp.id) !== -1;
            var left = remainingOf(p);
            var soldOut = left !== null && left <= 0 && !checked;
            // Con «más de uno por jugador», un «− n +» en vez de la casilla (y no es una label: tocar el nombre no suma)
            var many = allowsMany(fp) && !soldOut;
            var pid = parseInt(fp.id, 10) || 0;
            var units = unitsOf(selectedProducts, fp.id);
            if (many) {
                html += '<div class="plairsoft-booking-product plairsoft-booking-product--qty' + (checked ? ' plairsoft-booking-product--selected' : '') + '">';
            } else {
                html += '<label class="plairsoft-booking-product ' + (checked ? 'plairsoft-booking-product--selected' : '') + (soldOut ? ' plairsoft-booking-product--soldout' : '') + '">';
                html += '<input type="checkbox" value="' + pid + '" ' + (checked ? 'checked' : '') + (soldOut ? ' disabled' : '') + ' onchange="plairsoftToggleProduct(this,' + pid + ')" />';
            }
            html += '<div><strong>' + esc(fp.name) + '</strong>';
            var agotado = left !== null && left <= 0;
            if (agotado) {
                // Agotado se queda a la vista y lo dice: los campos contaban que, cuando un extra
                // «desaparecía», la gente creía que había que pedirlo aparte.
                html += '<span class="pb-sr-only">, </span><span class="plairsoft-booking-product__soldout-detail">' + t('No quedan unidades para esta partida') + '</span>';
            } else if (left !== null) {
                if (left <= QUEDAN_HASTA) html += '<span class="plairsoft-booking-product__left"> · ' + tn('Queda %d', 'Quedan %d', left) + '</span>';
            } else {
                // Backend anterior al tope: las unidades de la partida vienen en el envoltorio ({quantity, fieldProduct})
                var qty = p.fieldProduct ? p.quantity : fp.quantity;
                if (qty !== undefined && qty > 0) html += '<span class="plairsoft-booking-product__left"> · ' + tn('%d disponible', '%d disponibles', parseInt(qty, 10) || 0) + '</span>';
            }
            var desc = extraDescription(fp);
            if (desc) html += '<span class="pb-sr-only">. </span><span class="plairsoft-booking-product__desc">' + esc(desc) + '</span>';
            // Pausa solo para el lector: sin ella leía «Quedan 312,00 €»
            html += '<span class="pb-sr-only">, </span></div>' + (agotado
                ? '<span class="plairsoft-booking-product__soldout">' + t('Agotado') + '</span>'
                : '<span class="plairsoft-booking-product__price">' + money((fp.price || 0)) + '</span>');
            if (many) {
                var cap = maxUnits(fp, left);
                html += '<div class="plairsoft-booking-qty" role="group" aria-label="' + t('Unidades de %s', fp.name) + '">';
                html += '<button type="button" class="plairsoft-booking-qty__btn" data-pb-qty="' + pid + ':-" aria-label="' + t('Quitar una unidad') + '"' + (units <= 0 ? ' disabled' : '') + ' onclick="plairsoftSetProductUnits(' + pid + ',' + (units - 1) + ',this)">' + (icon('minus', 18) || '&minus;') + '</button>';
                html += '<span class="plairsoft-booking-qty__n" aria-live="polite">' + units + '</span>';
                html += '<button type="button" class="plairsoft-booking-qty__btn" data-pb-qty="' + pid + ':+" aria-label="' + t('Añadir una unidad') + '"' + (units >= cap ? ' disabled' : '') + ' onclick="plairsoftSetProductUnits(' + pid + ',' + (units + 1) + ',this)">' + (icon('plus', 18) || '+') + '</button>';
                html += '</div></div>';
            } else {
                html += '</label>';
            }
        });
        html += '<div id="pb-price-summary">' + renderPriceSummary() + '</div>';
        el('pb-body').innerHTML = html;
        renderFooter(STEPS[currentStep - 1] ? t('Atrás') : null, t('Continuar'), 'plairsoftBookingNext()');
    }

    /**
     * El 409 `product_sold_out`: la reserva no se ha hecho (ni cobro ni inscripción). Los extras
     * agotados se marcan sin unidades, salen de la selección y se vuelve a los extras con el
     * aviso, para seguir sin ellos. Reintentar igual volvería a fallar. Devuelve false si el
     * error es otro.
     */
    function handleSoldOut(d) {
        if (!d || d.code !== 'product_sold_out') return false;
        // Desde dic-2026 cada extra del 409 dice cuántas quedan (`remaining`): 0, agotado; más, hay, pero
        // no las que se pedían, y la selección baja a esas. Sin el dato, agotado, como antes.
        (d.sold_out || []).forEach(function (s) {
            var id = parseInt(s.id, 10);
            (bookingData.products || []).forEach(function (p) {
                if (p.fieldProduct && p.fieldProduct.id === id) p.remaining = wholeOrNull(s.remaining) || 0;
            });
        });
        selectedProducts = afterSoldOut(selectedProducts, d.sold_out);
        soldOutMsg = d.message || tr('Se ha agotado uno de los extras elegidos.');
        var extras = STEPS.indexOf('extras');
        if (extras === -1) { showError(soldOutMsg); return true; }
        currentStep = extras;
        renderCurrentStep();
        return true;
    }

    /**
     * Los avisos de un extra, antes de añadirlo: una ventana encima de la reserva con cada aviso entero
     * (el texto respeta sus saltos de línea y va escapado, nunca como HTML). El extra solo entra con
     * «Entendido, añadir»; cerrar, Escape o tocar fuera no añaden nada. No se manda nada al backend.
     */
    function showNotices(fp, onAccept, onClose) {
        var overlay = document.createElement('div');
        overlay.className = 'plairsoft-booking-overlay';
        overlay.style.zIndex = '9999999';
        var html = '<div class="plairsoft-booking-modal plairsoft-booking-modal--info" role="dialog" aria-modal="true" aria-labelledby="pb-notices-title" tabindex="-1">' +
            '<div class="plairsoft-booking-modal__header"><h3 id="pb-notices-title">' + esc(fp.name) + '</h3>' +
            '<button type="button" class="plairsoft-booking-modal__close" data-pb-notices="close" aria-label="' + t('Cerrar') + '">' + icon('x', 20) + '</button></div>' +
            '<div class="plairsoft-booking-modal__body plairsoft-booking-info">' +
            '<p class="pb-hint">' + (mode === 'lista' ? t('Léelo antes de añadir este extra.') : t('Léelo antes de añadir este extra a tu reserva.')) + '</p>';
        extraNotices(fp).forEach(function (n) {
            html += '<div class="plairsoft-booking-notice">' +
                (typeof n.title === 'string' && n.title.trim() ? '<h4>' + esc(n.title.trim()) + '</h4>' : '') +
                (typeof n.text === 'string' && n.text.trim() ? '<p>' + esc(n.text.trim()) + '</p>' : '') + '</div>';
        });
        html += '</div><div class="plairsoft-booking-modal__footer"><div class="pb-actions">' +
            '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--secondary" data-pb-notices="close">' + t('Cancelar') + '</button>' +
            '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" data-pb-notices="accept">' + t('Entendido, añadir') + '</button>' +
            '</div></div></div>';
        overlay.innerHTML = html;

        var onKey = function (e) { if (e.key === 'Escape') { e.stopPropagation(); close(false); } };
        function close(accepted) {
            document.removeEventListener('keydown', onKey, true);
            overlay.remove();
            if (accepted) onAccept(); else if (onClose) onClose();
        }
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) { close(false); return; }
            var btn = e.target.closest ? e.target.closest('[data-pb-notices]') : null;
            if (btn) close(btn.getAttribute('data-pb-notices') === 'accept');
        });
        document.addEventListener('keydown', onKey, true);
        document.body.appendChild(overlay);
        var dialog = overlay.querySelector('[role="dialog"]');
        if (dialog && dialog.focus) dialog.focus();
    }

    /** Vuelve a pintar los extras y deja el foco donde estaba (`selector` dentro de la ventana). */
    function repaintExtras(selector) {
        if (STEPS[currentStep] !== 'extras') return;
        renderExtras();
        var node = selector ? el('pb-body').querySelector(selector) : null;
        // El botón que se acaba de pulsar puede haberse apagado (0 unidades, o el tope): el foco, al otro
        if (node && node.disabled && node.parentNode) node = node.parentNode.querySelector('.plairsoft-booking-qty__btn:not([disabled])');
        if (node && node.focus) node.focus();
    }

    /** El «− n +» de un extra que admite varias: `units` es lo que se pide, acotado a lo que se puede. */
    window.plairsoftSetProductUnits = function (id, units, btn) {
        var extra = findExtra(id);
        if (!extra) return;
        var before = unitsOf(selectedProducts, id);
        var after = Math.max(0, Math.min(wholeOrNull(units) || 0, maxUnits(extra.fp, remainingOf(extra.p))));
        var selector = btn && btn.getAttribute ? '[data-pb-qty="' + btn.getAttribute('data-pb-qty') + '"]' : '';
        if (asksNotices(extra.fp, before, after, acceptedNotices)) {
            // Con avisos, el extra entra (una unidad) solo al aceptarlos, y una vez por reserva
            showNotices(extra.fp, function () {
                acceptedNotices[id] = true;
                selectedProducts = withUnits(selectedProducts, id, 1);
                repaintExtras(selector);
            }, function () { if (btn && btn.focus) btn.focus(); });
            return;
        }
        selectedProducts = withUnits(selectedProducts, id, after);
        repaintExtras(selector);
    };

    window.plairsoftToggleProduct = function (cb, id) {
        var idx = selectedProducts.indexOf(id);
        var extra = cb.checked && idx === -1 ? findExtra(id) : null;
        if (extra && asksNotices(extra.fp, 0, 1, acceptedNotices)) {
            // La casilla no se marca hasta aceptar los avisos del extra
            cb.checked = false;
            showNotices(extra.fp, function () {
                acceptedNotices[id] = true;
                if (selectedProducts.indexOf(id) === -1) selectedProducts.push(id);
                repaintExtras('input[type="checkbox"][value="' + (parseInt(id, 10) || 0) + '"]');
            }, function () { if (cb.focus) cb.focus(); });
            return;
        }
        if (cb.checked && idx === -1) selectedProducts.push(id);
        else if (!cb.checked && idx !== -1) selectedProducts.splice(idx, 1);
        cb.closest('.plairsoft-booking-product').classList.toggle('plairsoft-booking-product--selected', cb.checked);
        // Update price dynamically
        var summary = document.getElementById('pb-price-summary');
        if (summary) summary.innerHTML = renderPriceSummary();
    };

    // ── Step: Insurance ──────────────────────────
    function renderInsurance() {
        // El documento es el del país del campo (DNI en España, cédula en Colombia…), no el del idioma
        var doc = bookingData.idDocument || {};
        var html = '<h4 class="pb-h">' + t('Seguro obligatorio') + '</h4>';
        html += '<p class="pb-hint">' + t('Este campo requiere un seguro para participar.') + '</p>';
        html += '<div class="plairsoft-booking-form">';
        html += '<label>' + esc(doc.label || tr('DNI / NIE')) + '<input type="text" id="pb-dni" value="' + esc(insuranceData.identifierDocument || '') + '" placeholder="' + esc(doc.placeholder != null ? doc.placeholder : '12345678A') + '" /></label>';
        html += '<label>' + t('Dirección') + '<input type="text" id="pb-address" value="' + esc(insuranceData.address || '') + '" placeholder="' + t('Calle, número, ciudad') + '" /></label>';
        html += '<label>' + t('Fecha de nacimiento') + '<input type="date" id="pb-birthdate" value="' + esc(insuranceData.birthdate || '') + '" /></label>';
        html += '<label class="plairsoft-booking-checkbox"><input type="checkbox" id="pb-save-data" ' + (insuranceData.saveUserData ? 'checked' : '') + ' /> ' + t('Guardar datos para futuras partidas') + '</label>';
        html += '</div>';
        html += '<h4 class="pb-h">' + t('Firma') + '</h4>';
        html += '<p class="pb-hint">' + t('Firma en el recuadro.') + '</p>';
        html += '<div class="plairsoft-booking-signature"><canvas id="pb-sig" width="400" height="150"></canvas>';
        html += '<button type="button" class="plairsoft-booking-btn--link" onclick="plairsoftClearSig()">' + t('Borrar firma') + '</button></div>';
        el('pb-body').innerHTML = html;
        initSigPad(document.getElementById('pb-sig'));
        renderFooter(t('Atrás'), t('Continuar'), 'plairsoftSaveInsurance()');
    }

    function initSigPad(canvas) {
        if (!canvas) return;
        var ctx = canvas.getContext('2d'), drawing = false;
        // La tinta, del color del texto de la web (el de la marca por defecto)
        ctx.strokeStyle = getComputedStyle(canvas).color || '#15130F'; ctx.lineWidth = 2; ctx.lineCap = 'round';
        function pos(e) { var r = canvas.getBoundingClientRect(), t = e.touches ? e.touches[0] : e; return { x: t.clientX - r.left, y: t.clientY - r.top }; }
        canvas.addEventListener('mousedown', function (e) { drawing = true; ctx.beginPath(); var p = pos(e); ctx.moveTo(p.x, p.y); });
        canvas.addEventListener('mousemove', function (e) { if (!drawing) return; var p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); });
        canvas.addEventListener('mouseup', function () { drawing = false; });
        canvas.addEventListener('mouseleave', function () { drawing = false; });
        canvas.addEventListener('touchstart', function (e) { e.preventDefault(); drawing = true; ctx.beginPath(); var p = pos(e); ctx.moveTo(p.x, p.y); }, { passive: false });
        canvas.addEventListener('touchmove', function (e) { e.preventDefault(); if (!drawing) return; var p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); }, { passive: false });
        canvas.addEventListener('touchend', function () { drawing = false; });
        signaturePad = { canvas: canvas, ctx: ctx };
    }

    window.plairsoftClearSig = function () { if (signaturePad) signaturePad.ctx.clearRect(0, 0, signaturePad.canvas.width, signaturePad.canvas.height); };

    window.plairsoftSaveInsurance = function () {
        insuranceData.identifierDocument = document.getElementById('pb-dni').value.trim();
        insuranceData.address = document.getElementById('pb-address').value.trim();
        insuranceData.birthdate = document.getElementById('pb-birthdate').value;
        insuranceData.saveUserData = document.getElementById('pb-save-data').checked;
        if (!insuranceData.identifierDocument || !insuranceData.address || !insuranceData.birthdate) {
            alert(tr('Rellena todos los campos del seguro.')); return;
        }
        plairsoftBookingNext();
    };

    // ── Step: Payment ────────────────────────────
    function renderPayment() {
        var pts = (bookingData.paymentTypes || []).filter(function (p) { return p.isEnabled !== false; });
        var teams = bookingData.teams || [];
        var roles = bookingData.roles || [];
        // 0 efectivo en el campo · 1 pago online (Stripe) · 2 tarjeta en el campo (datáfono); textos de plairsoft_payment_label()
        var payLabels = plairsoftPublic.payLabels || { 0: 'Efectivo en el campo', 1: 'Pago online', 2: 'Tarjeta en el campo' };
        var html = '';

        // Auto-select if only one payment type
        if (pts.length === 1 && !selectedPaymentType) selectedPaymentType = pts[0];
        // El precio de la forma de pago elegida lo da el backend: se pide y se vuelve a pintar
        if (selectedPaymentType && !prices[selectedPaymentType.type]) {
            loadPrice(selectedPaymentType, function () { if (STEPS[currentStep] === 'payment') renderPayment(); });
        }
        var lista = mode === 'lista';

        // ── Ticket summary ──
        html += '<div class="plairsoft-booking-ticket">';
        if (lista) html += '<div class="plairsoft-booking-ticket__head">' + t('Tu plaza en espera') + '</div>';

        // Date & time
        if (bookingData.startAt) {
            // En la hora del campo, como la ficha: el servidor la da hecha (y los nombres, en el
            // idioma de la web). Nunca en la zona del navegador.
            var dateStr, timeStr;
            var w = bookingData.when;
            if (w && w.date) {
                dateStr = esc(w.date);
                timeStr = w.time + (w.endTime ? ' - ' + w.endTime : '');
            } else {
                var tz = (w && w.tz) || plairsoftPublic.timezone || undefined;
                var loc = safeLocale(bookingData.locale || plairsoftPublic.locale);
                var fmtT = function (d) {
                    return new Intl.DateTimeFormat(loc, { timeZone: tz, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(d);
                };
                var startDt = new Date(bookingData.startAt);
                var endDt = bookingData.endAt ? new Date(bookingData.endAt) : null;
                try {
                    dateStr = esc(new Intl.DateTimeFormat(loc, { timeZone: tz, weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }).format(startDt));
                    timeStr = fmtT(startDt) + (endDt ? ' - ' + fmtT(endDt) : '');
                } catch (e) {
                    // Zona rara: mejor la fecha en ISO que dejar la reserva sin pintar
                    dateStr = esc(String(bookingData.startAt));
                    timeStr = '';
                }
            }

            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">' + icon('calendar') + '</span><span>' + dateStr + '</span></div>';
            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">' + icon('clock') + '</span><span>' + timeStr + '</span></div>';
        }

        // Field
        if (bookingData.fieldName) {
            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">' + icon('map-pin') + '</span><div><strong>' + esc(bookingData.fieldName) + '</strong></div></div>';
        }

        // Entry price
        var p = calcTotal();
        html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">' + icon('ticket') + '</span><div class="pb-line"><span>' + t('Entrada') + '</span><span>' + money(p.base) + '</span></div></div>';

        // Extras
        if (p.extras > 0) {
            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">' + icon('shopping-bag') + '</span><div class="pb-line"><span>' + t('Extras') + '</span><span>+' + money(p.extras) + '</span></div></div>';
            // Con más de una unidad de algo, el detalle: «2 × Bocadillo» y lo que suma cada extra
            var chosen = chosenExtras(bookingData.products, selectedProducts);
            if (chosen.some(function (c) { return c.units > 1; })) {
                chosen.forEach(function (c) {
                    html += '<div class="plairsoft-booking-ticket__row plairsoft-booking-ticket__row--detail"><span class="plairsoft-booking-ticket__icon"></span><div class="pb-line pb-line--muted"><span>' +
                        (c.units > 1 ? c.units + ' × ' : '') + esc(c.fp.name) + '</span><span>+' + money((c.fp.price || 0) * c.units) + '</span></div></div>';
                });
            }
        }

        // Discounts (oferta anticipada, socio), tal y como los aplica el backend con esta forma de pago
        p.discounts.forEach(function (d) {
            html += '<div class="plairsoft-booking-ticket__row plairsoft-booking-ticket__row--discount"><span class="plairsoft-booking-ticket__icon">' + icon(d.reason === 'partner' ? 'star' : 'tag') + '</span><div class="pb-line"><span>' + esc(discountLabel(d.reason, d.label)) + '</span><span>-' + money(d.amount) + '</span></div></div>';
        });

        // Payment method selected
        if (selectedPaymentType) {
            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">' + payIcon(selectedPaymentType.type) + '</span><span>' + esc(payLabels[selectedPaymentType.type] || tr('Otro')) + '</span></div>';
        }

        // Total (en la lista de espera ahora no se paga nada: lo que pagaría si consigue plaza)
        if (lista) {
            html += '<div class="plairsoft-booking-ticket__total"><span>' + t('Ahora pagas') + '</span><span>' + money(0) + '</span></div>';
            html += '<div class="plairsoft-booking-ticket__row"><div class="pb-line pb-line--muted"><span>' + t('Si consigues plaza') + '</span><span>' + money(p.total) + '</span></div></div>';
        } else {
            html += '<div class="plairsoft-booking-ticket__total"><span>' + t('Total') + '</span><span>' + money(p.total) + '</span></div>';
        }
        html += '</div>';

        // ── Payment type selection ──
        // En la lista, cómo pagaría si le toca, y qué pasa entonces con cada forma de pago
        var plazo = (bookingData.waitlist && bookingData.waitlist.deadline) || {};
        var listaNotes = {
            0: tr('Entras directo. Pagas en el campo.'),
            1: tr('%s para pagar tras el aviso.', minutesText(plazo.minutos || 120)),
            2: tr('Entras directo. Pagas con tarjeta en el campo.')
        };
        if (pts.length > 1 || (lista && pts.length === 1)) {
            html += '<h4 class="pb-h">' + t(lista ? 'Si te toca, pagas con' : 'Método de pago') + '</h4>';
            pts.forEach(function (pt) {
                var sel = selectedPaymentType && selectedPaymentType.id === pt.id;
                html += '<label class="plairsoft-booking-option ' + (sel ? 'plairsoft-booking-option--selected' : '') + '">';
                html += '<input type="radio" name="pb-pay" value="' + esc(pt.id) + '" data-type="' + esc(pt.type) + '" ' + (sel ? 'checked' : '') + ' onchange="plairsoftSelectPay(this)" />';
                html += '<span><span class="plairsoft-booking-option__label">' + payIcon(pt.type) + esc(payLabels[pt.type] || tr('Otro')) + '</span>';
                if (lista && listaNotes[pt.type]) html += '<small class="plairsoft-booking-option__note">' + esc(listaNotes[pt.type]) + '</small>';
                html += '</span></label>';
            });
        } else if (pts.length === 0) {
            html += '<p class="pb-hint">' + t('No hay métodos de pago disponibles.') + '</p>';
        }

        // ── Team selection ──
        if (bookingData.isTeamSelectable && teams.length >= 2) {
            html += '<h4 class="pb-h">' + t('Equipo') + '</h4>';
            teams.forEach(function (t) {
                var sel = selectedTeam === t.id;
                html += '<label class="plairsoft-booking-option ' + (sel ? 'plairsoft-booking-option--selected' : '') + '">';
                html += '<input type="radio" name="pb-team" value="' + t.id + '" ' + (sel ? 'checked' : '') + ' onchange="plairsoftSelectTeam(this)" />';
                html += '<span>' + esc(t.name) + '</span>';
                // El color del equipo es un dato del campo: el único estilo en línea que queda
                if (safeColor(t.color)) html += '<span class="plairsoft-booking-option__swatch" style="background:' + safeColor(t.color) + '"></span>';
                html += '</label>';
            });
        }

        // ── Role selection ──
        if (roles.length > 0) {
            html += '<h4 class="pb-h">' + t('Rol') + ' <small>' + t('(opcional)') + '</small></h4>';
            roles.forEach(function (r) {
                var sel = selectedRole === r.id;
                // Sin hueco no se puede elegir (el backend lo rechazaría con 410 al inscribir)
                var full = typeof r.available === 'number' && r.available <= 0 && !sel;
                html += '<label class="plairsoft-booking-option ' + (sel ? 'plairsoft-booking-option--selected' : '') + (full ? ' plairsoft-booking-option--disabled' : '') + '">';
                html += '<input type="radio" name="pb-role" value="' + (parseInt(r.id, 10) || 0) + '" ' + (sel ? 'checked' : '') + (full ? ' disabled' : '') + ' onchange="plairsoftSelectRole(this)" />';
                var extra = full ? t('(completo)')
                    : (typeof r.available === 'number' && r.max ? tn('(queda %d)', '(quedan %d)', r.available) : (r.max ? t('(máx. %d)', parseInt(r.max, 10) || 0) : ''));
                html += '<span>' + esc(r.name) + (extra ? ' ' + extra : '') + '</span>';
                html += '</label>';
            });
        }

        // ── Cancellation & refund policy ──
        html += '<div class="plairsoft-booking-policy">';
        html += '<h4>' + t('Política de cancelación y reembolsos') + '</h4>';
        html += '<p>' + t('Los reembolsos y cancelaciones en Plairsoft dependen de las políticas de cada campo y de la comisión de servicio de Plairsoft.') + '</p>';
        html += '<p>' + (mode === 'lista' ? t('Antes de apuntarte, revisa las condiciones establecidas por el campo.') : t('Antes de reservar, revisa las condiciones establecidas por el campo.')) + '</p>';

        html += '<div class="plairsoft-booking-policy__item"><span>' + t('Reservas con pago online') + '</span><button type="button" onclick="plairsoftShowPolicy(\'card\')">' + t('Leer') + '</button></div>';
        html += '<div class="plairsoft-booking-policy__item"><span>' + t('Reservas con pago en el campo') + '</span><button type="button" onclick="plairsoftShowPolicy(\'cash\')">' + t('Leer') + '</button></div>';
        html += '<div class="plairsoft-booking-policy__item"><span>' + t('Comisión de servicio de Plairsoft') + '</span><button type="button" onclick="plairsoftShowPolicy(\'commission\')">' + t('Leer') + '</button></div>';
        // Si el campo hace fotos y las usa (como en la app)
        if (bookingData.isPhotoPermission) {
            html += '<div class="plairsoft-booking-policy__item"><span>' + t('Fotos en el campo') + '</span><button type="button" onclick="plairsoftShowPolicy(\'photos\')">' + t('Leer') + '</button></div>';
        }
        html += '</div>';

        el('pb-body').innerHTML = html;
        renderFooter(t('Atrás'), lista ? t('Apuntarme a la lista') : t('Confirmar reserva'), lista ? 'plairsoftSubmitWaitlist()' : 'plairsoftSubmitBooking()', !selectedPaymentType);

        if (pts.length <= 1 && selectedPaymentType) {
            var btn = document.getElementById('pb-next');
            if (btn) btn.disabled = false;
        }
    }


    // Idioma para Intl: un locale que Intl no acepte (p. ej. «pt-PT-ao90») lanza una excepción
    // y cortaría el resto del fichero. Se comprueba antes y, si no vale, es-ES.
    function safeLocale(loc) {
        try {
            var c = Intl.getCanonicalLocales(loc || 'es-ES')[0];
            if (c && Intl.NumberFormat.supportedLocalesOf([c]).length) return c;
        } catch (e) {}
        return 'es-ES';
    }

    // Divisas sin céntimos: como plairsoft_money() en PHP («80.000 COP», nunca con ,00)
    var ZERO_DECIMALS = ['CLP', 'COP', 'ISK', 'JPY', 'KRW', 'PYG', 'UGX', 'VND', 'XAF', 'XOF'];
    function moneyOptions(cur) {
        var o = { style: 'currency', currency: cur };
        if (ZERO_DECIMALS.indexOf(cur) !== -1) { o.minimumFractionDigits = 0; o.maximumFractionDigits = 0; }
        return o;
    }

    // Importes en la divisa de la partida y con el formato del idioma de la web (25,00 €, 80.000 COP).
    // `cur` para cuando ya no hay bookingData (la vuelta de Stripe recarga la página).
    function money(n, cur) {
        cur = cur || (bookingData && bookingData.priceCurrency) || 'EUR';
        var loc = safeLocale((bookingData && bookingData.locale) || plairsoftPublic.locale);
        try {
            return new Intl.NumberFormat(loc, moneyOptions(cur)).format(+n || 0);
        } catch (e) {
            return (+n || 0).toFixed(ZERO_DECIMALS.indexOf(cur) !== -1 ? 0 : 2) + ' ' + cur;
        }
    }

    // ── Policy modals ────────────────────────────
    window.plairsoftShowPolicy = function (type) {
        var refundH = bookingData ? (bookingData.refundHours || 72) : 72;
        var refundP = bookingData ? (bookingData.refundPercentage || 100) : 100;
        var texts = {
            card: '<h4>' + t('Reservas con pago online') + '</h4>' +
                '<p>' + t('Al pagar online con tarjeta, el importe se cobra en el momento de la reserva, antes de inscribirte.') + '</p>' +
                '<p>' + th('Si cancelas con más de <strong>%1$d horas</strong> de antelación, recibirás un reembolso del <strong>%2$d%%</strong> del importe.', refundH, refundP) + '</p>' +
                '<p>' + t('Si cancelas con menos de %d horas de antelación, no se realizará reembolso.', refundH) + '</p>',
            cash: '<h4>' + t('Reservas con pago en el campo') + '</h4>' +
                '<p>' + t('Si pagas en el campo (en efectivo o con tarjeta en el datáfono), no se realiza ningún cobro en el momento de la reserva.') + '</p>' +
                '<p>' + t('Deberás pagar directamente en el campo el día de la partida.') + '</p>' +
                '<p>' + t('Si no te presentas sin cancelar previamente, el campo podrá aplicar sus propias políticas.') + '</p>',
            commission: '<h4>' + t('Comisión de servicio de Plairsoft') + '</h4>' +
                '<p>' + t('Plairsoft aplica una pequeña comisión de servicio en los pagos online.') + '</p>' +
                '<p>' + t('Esta comisión cubre los costes de procesamiento del pago, gestión de la reserva y soporte técnico.') + '</p>' +
                '<p>' + t('En los pagos en el campo (efectivo o datáfono) no se aplica comisión de servicio.') + '</p>',
            photos: '<h4>' + t('Fotos en el campo') + '</h4>' +
                '<p>' + t('Aceptas que el campo pueda tomar y utilizar fotografías durante la partida. Para más información, pregunta directamente al campo.') + '</p>'
        };

        var overlay = document.createElement('div');
        overlay.className = 'plairsoft-booking-overlay';
        overlay.style.zIndex = '9999999';
        overlay.innerHTML = '<div class="plairsoft-booking-modal plairsoft-booking-modal--info" role="dialog" aria-modal="true">' +
            '<div class="plairsoft-booking-modal__header"><h3>' + t('Información') + '</h3><button type="button" class="plairsoft-booking-modal__close" aria-label="' + t('Cerrar') + '" onclick="this.closest(\'.plairsoft-booking-overlay\').remove()">' + icon('x', 20) + '</button></div>' +
            '<div class="plairsoft-booking-modal__body plairsoft-booking-info">' + (texts[type] || '') + '</div></div>';
        overlay.addEventListener('click', function (e) { if (e.target === overlay) overlay.remove(); });
        document.body.appendChild(overlay);
    };

    window.plairsoftSelectPay = function (e) {
        var pts = bookingData.paymentTypes || [];
        selectedPaymentType = pts.find(function (p) { return p.id == e.value; }) || null;
        document.querySelectorAll('[name="pb-pay"]').forEach(function (r) { r.closest('.plairsoft-booking-option').classList.toggle('plairsoft-booking-option--selected', r.checked); });
        var btn = document.getElementById('pb-next');
        if (btn) btn.disabled = false;
        // Re-render the full step to update the ticket summary with payment method (y su precio)
        renderPayment();
    };
    window.plairsoftSelectTeam = function (e) {
        selectedTeam = parseInt(e.value);
        document.querySelectorAll('[name="pb-team"]').forEach(function (r) { r.closest('.plairsoft-booking-option').classList.toggle('plairsoft-booking-option--selected', r.checked); });
    };
    window.plairsoftSelectRole = function (e) {
        selectedRole = parseInt(e.value);
        document.querySelectorAll('[name="pb-role"]').forEach(function (r) { r.closest('.plairsoft-booking-option').classList.toggle('plairsoft-booking-option--selected', r.checked); });
    };

    // ── Submit ────────────────────────────────────
    window.plairsoftSubmitBooking = function () {
        if (!selectedPaymentType) { alert(tr('Selecciona un método de pago.')); return; }

        var btn = document.getElementById('pb-next');
        if (btn) { btn.disabled = true; btn.textContent = tr('Reservando...'); }

        ajax('can_pay', {}, function (res) {
            if (!res.success) {
                showError(res.data ? res.data.message : tr('No se puede reservar.'));
                if (btn) { btn.disabled = false; btn.textContent = tr('Reservar plaza'); }
                return;
            }

            var data = joinData();

            // Tarjeta con algo que cobrar: primero se paga y después se inscribe, como la app y la
            // web. Así no quedan plazas ocupadas sin pagar y el backend puede exigir el pago.
            if (String(selectedPaymentType.type) === '1' && calcTotal().total > 0) {
                payFirst(data, btn);
                return;
            }

            sendJoinForm('plairsoft_join_game', data, function (r) { handleJoin(r, btn); });
        });
    };

    /** Lo que se manda al inscribirse (y al apuntarse a la lista, que pide lo mismo). */
    function joinData() {
        var data = {
            paymentType: selectedPaymentType.id,
            productIds: JSON.stringify(selectedProducts),
        };
        if (selectedTeam) data.gameTeam = selectedTeam;
        if (selectedRole) data.gameRole = selectedRole;
        // La contraseña de la partida privada, solo si la tiene (la API la vuelve a mirar al apuntarse)
        if (bookingData.hasPassword && gamePassword !== '') data.password = gamePassword;
        // DNI, dirección y fecha de nacimiento solo viajan si la partida pide seguro
        if (bookingData.insurance && insuranceData.identifierDocument) {
            data.identifierDocument = insuranceData.identifierDocument;
            data.address = insuranceData.address;
            data.birthdate = insuranceData.birthdate;
            data.saveUserData = insuranceData.saveUserData ? 'true' : 'false';
        }
        return data;
    }

    /** POST de la reserva, con la firma del seguro si la partida lo pide. */
    function sendJoinForm(action, data, done) {
        var send = function (blob) {
            var fd = new FormData();
            fd.append('action', action);
            fd.append('nonce', plairsoftPublic.nonce || '');
            fd.append('game_id', gameId);
            Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
            if (blob) fd.append('sign', blob, 'signature.png');
            fetch(plairsoftPublic.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(done)
                .catch(function () { showError(tr('Error de conexión.')); });
        };
        if (bookingData.insurance && signaturePad && signaturePad.canvas && insuranceData.identifierDocument) {
            signaturePad.canvas.toBlob(send, 'image/png');
        } else {
            send(null);
        }
    }

    function handleJoin(res, btn) {
        if (!res.success) {
            if (res.data && res.data.need_login) { window.plairsoftOpenLogin(); closeModal(); return; }
            if (handleSoldOut(res.data)) return;
            if (backToPassword(res.data)) return;
            var code = res.data && res.data.code;
            // Se ha llenado mientras reservaba: si hay lista y admite gente, se le ofrece
            var wl = bookingData && bookingData.waitlist;
            if ((code === 'game_full' || code === 'full') && wl && !wl.closed) {
                offerSwitch(tr('La partida se ha llenado. Si alguien se borra, la plaza pasa al primero de la lista de espera. Apuntarse es gratis.'), tr('Apuntarme a la lista'), 'lista');
                return;
            }
            showError(res.data ? res.data.message : tr('Error al reservar.'));
            if (btn) { btn.disabled = false; btn.textContent = tr('Reservar plaza'); }
            return;
        }
        currentStep = STEPS.indexOf('done');
        renderCurrentStep();
    }

    // ── Lista de espera: apuntarse ────────────────
    window.plairsoftSubmitWaitlist = function () {
        if (!selectedPaymentType) { alert(tr('Selecciona un método de pago.')); return; }
        var btn = document.getElementById('pb-next');
        if (btn) { btn.disabled = true; btn.textContent = tr('Apuntándote...'); }
        sendJoinForm('plairsoft_join_waitlist', joinData(), function (res) {
            if (res.success) { renderWaitlistDone((res.data && res.data.waitlist) || {}); return; }
            var d = res.data || {};
            if (d.need_login) { window.plairsoftOpenLogin(); closeModal(); return; }
            if (handleSoldOut(d)) return;
            if (backToPassword(d)) return;
            // Algo de lo elegido ya no está: se vuelve al paso para cambiarlo
            if (d.code === 'not_available_role' || d.code === 'invalid_team' || d.code === 'invalid_payment_type') {
                alert(d.message);
                if (btn) { btn.disabled = false; btn.textContent = tr('Apuntarme a la lista'); }
                return;
            }
            if (d.code === 'not_full') { offerSwitch(d.message, tr('Inscribirme'), 'reserva'); return; }
            showError(d.message || tr('No te hemos podido apuntar a la lista de espera. Inténtalo de nuevo.'));
        });
    };

    function renderWaitlistDone(wl) {
        var mine = wl.mine || {};
        var pos = parseInt(mine.posicion, 10) || 0;
        var total = (parseInt(wl.waiting, 10) || 0) + (parseInt(wl.held, 10) || 0);
        el('pb-progress').innerHTML = '';
        el('pb-body').innerHTML = stateHtml('waiting', 'hourglass', t('Estás en la lista de espera'),
            (pos ? '<p class="pb-state__text">' + (pos === 1 ? t('Vas en cabeza: la próxima plaza que se libere es tuya.') : t('Tu puesto: %1$s de %2$s.', pos + '.º', total || pos)) + '</p>' : '') +
            '<p class="pb-state__text">' + t('No te hemos cobrado nada.') + '</p>' +
            '<p class="pb-state__note">' + t('Te avisamos en la app de Plairsoft y lo verás aquí, en esta partida.') + '</p>');
        el('pb-footer').innerHTML = blockButton(t('Cerrar'), 'plairsoftCloseBooking();location.reload()');
    }

    // ── Tarjeta: cobrar antes de inscribir ─────────
    function savePending(p) { try { sessionStorage.setItem(PAY_KEY + p.gameId, JSON.stringify(p)); return true; } catch (e) { return false; } }
    function readPending(gid) { try { return JSON.parse(sessionStorage.getItem(PAY_KEY + gid) || 'null'); } catch (e) { return null; } }
    function clearPending(gid) { try { sessionStorage.removeItem(PAY_KEY + gid); } catch (e) {} }

    function payFirst(data, btn) {
        var sign = (bookingData.insurance && signaturePad && signaturePad.canvas && insuranceData.identifierDocument)
            ? signaturePad.canvas.toDataURL('image/png') : null;
        // La contraseña no se guarda en el sessionStorage: a la vuelta de Stripe no hace falta (la API
        // deja entrar a quien ya ha pagado) y no debe quedarse en el navegador
        var stored = {};
        Object.keys(data).forEach(function (k) { if (k !== 'password') stored[k] = data[k]; });
        var pending = { gameId: gameId, data: stored, sign: sign, total: calcTotal().total, currency: bookingData.priceCurrency || 'EUR', t: Date.now() };
        var resetBtn = function () { if (btn) { btn.disabled = false; btn.textContent = tr('Reservar plaza'); } };

        // Si ya pagó esta partida (volvió de Stripe sin completar, otra pestaña…), no se cobra otra vez
        ajax('payment_status', {}, function (st) {
            if (st.success && st.data && st.data.paid === true) {
                joinAfterPayment(pending);
                return;
            }
            // `permiso`: la versión del texto de la casilla del permiso, cuando el jugador la ha marcado
            var open = function (permiso) {
                if (!savePending(pending)) {
                    showError(tr('Tu navegador no deja guardar la reserva mientras pagas (¿ventana privada?). Prueba en una ventana normal o elige otro método de pago.'));
                    resetBtn();
                    return;
                }
                var req = { products: selectedProducts.join(','), return_url: location.origin + location.pathname };
                if (permiso) req.permiso_version = permiso;
                // Con tarjeta se cobra antes de inscribir: es aquí donde la API mira la contraseña
                if (data.password !== undefined) req.password = data.password;
                ajax('create_payment', req, function (pr) {
                    if (pr.success && pr.data && pr.data.payment_url) {
                        window.location.href = pr.data.payment_url;
                        return;
                    }
                    clearPending(gameId);
                    if (handleSoldOut(pr.data)) return;
                    if (backToPassword(pr.data)) return;
                    if (needsPayPermission(pr.data)) {
                        askPayPermission(pr.data.permission, open, t('Atrás'), function () { renderCurrentStep(); });
                        return;
                    }
                    showPayFailed(pr.data || {});
                }, function () {
                    clearPending(gameId);
                    showPayFailed({ message: tr('Se ha perdido la conexión antes de llegar al pago.') });
                });
            };
            open('');
        }, function () { showError(tr('Error de conexión.')); resetBtn(); });
    }

    // ── Permiso para pagar (menores de un país que lo pide: Colombia) ──
    // `create_payment` contesta 403 `declaracion_requerida` con el texto de la casilla y su versión.
    // Se pinta sin marcar y, al marcarla, se repite el pago con esa versión. Si el texto ha cambiado
    // entre medias, el backend vuelve a contestar lo mismo y se pinta el nuevo, otra vez sin marcar.
    // Pagar en el campo no pasa por aquí.
    var payPermission = null; // { version, retry, cancel } de la casilla que hay en pantalla

    function needsPayPermission(d) {
        return !!(d && d.code === 'declaracion_requerida' && d.permission && d.permission.version && d.permission.text);
    }

    /** La casilla, en la ventana de reserva. `retry(version)` repite el pago; `cancel()` es el botón de volver. */
    function askPayPermission(permission, retry, backLabel, cancel) {
        payPermission = { version: String(permission.version), retry: retry, cancel: cancel };
        el('pb-progress').innerHTML = '';
        el('pb-body').innerHTML = '<div class="pb-permission">' +
            '<h4 class="pb-h">' + t('Antes de pagar') + '</h4>' +
            '<label class="plairsoft-booking-checkbox pb-permission__check"><input type="checkbox" id="pb-permission" onchange="plairsoftPermissionToggle(this)" /><span>' + esc(permission.text) + '</span></label>' +
            '<p class="pb-hint pb-hint--sm">' + t('Marca esta casilla para pagar.') + '</p></div>';
        el('pb-footer').innerHTML = '<div class="pb-actions">' +
            '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--secondary" onclick="plairsoftPermissionCancel()">' + backLabel + '</button>' +
            '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" id="pb-next" onclick="plairsoftPayWithPermission()" disabled>' + t('Ir al pago') + '</button></div>';
    }
    window.plairsoftPermissionToggle = function (box) {
        var btn = document.getElementById('pb-next');
        if (btn) btn.disabled = !box.checked;
    };
    window.plairsoftPermissionCancel = function () {
        var p = payPermission;
        payPermission = null;
        if (p && p.cancel) p.cancel();
    };
    window.plairsoftPayWithPermission = function () {
        var box = document.getElementById('pb-permission');
        var p = payPermission;
        if (!p || !box || !box.checked) return;
        payPermission = null;
        box.disabled = true;
        var btn = document.getElementById('pb-next');
        if (btn) { btn.disabled = true; btn.textContent = tr('Abriendo el pago…'); }
        p.retry(p.version);
    };

    // No se ha llegado a Stripe: ni cobro ni inscripción. Se puede volver (p. ej. para elegir efectivo).
    function showPayFailed(d) {
        el('pb-body').innerHTML = stateHtml('error', 'circle-x', t('No se ha completado la reserva'),
            '<p class="pb-state__error">' + esc(d.message || tr('No se ha podido abrir el pago online.')) + '</p>' +
            '<p class="pb-state__note">' + t('No se te ha cobrado nada y no te has inscrito.') + '</p>');
        renderFooter(null, t('Volver al pago'), 'plairsoftBookingRetry()');
    }
    window.plairsoftBookingRetry = function () { renderCurrentStep(); };

    /** Ya pagado: inscribe con los datos guardados antes de ir a Stripe. */
    function joinAfterPayment(pending) {
        gameId = pending.gameId;
        setTitle(pending.spot ? tr('Lista de espera') : tr('Reservar plaza'));
        el('pb-body').innerHTML = '<div class="pb-state pb-state--loading" role="status"><div class="pb-spinner"></div>' + t('Completando tu inscripción…') + '</div>';
        el('pb-footer').innerHTML = '';
        var fd = new FormData();
        fd.append('action', 'plairsoft_join_game');
        fd.append('nonce', plairsoftPublic.nonce || '');
        fd.append('game_id', pending.gameId);
        fd.append('paid_flow', '1');
        Object.keys(pending.data || {}).forEach(function (k) { fd.append(k, pending.data[k]); });
        var send = function () {
            fetch(plairsoftPublic.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (r) {
                    if (r.success) {
                        clearPending(pending.gameId);
                        renderPaidDone(pending);
                    } else {
                        showPaidNotJoined(pending, r.data || {});
                    }
                })
                .catch(function () { showPaidNotJoined(pending, { message: tr('Se ha perdido la conexión.') }); });
        };
        if (pending.sign) {
            fetch(pending.sign).then(function (r) { return r.blob(); })
                .then(function (blob) { fd.append('sign', blob, 'signature.png'); send(); })
                .catch(send);
        } else {
            send();
        }
    }

    function renderPaidDone(pending) {
        spawnConfetti();
        el('pb-progress').innerHTML = '';
        el('pb-body').innerHTML = stateHtml('success', 'circle-check', pending.spot ? t('¡Estás dentro!') : t('¡Reserva confirmada!'),
            '<p class="pb-state__text">' + (pending.spot ? t('Se liberó una plaza y era tuya. Tu pago está hecho.') : t('Has pagado y te has inscrito correctamente.')) + '</p>' +
            '<p class="pb-state__note">' + t('Recibirás un email de confirmación con los detalles de tu inscripción. ¡Nos vemos en el campo!') + '</p>' +
            (pending.total ? '<div class="pb-state__total"><span>' + t('Pagado') + '</span><span>' + money(pending.total, pending.currency) + '</span></div>' : ''));
        el('pb-footer').innerHTML = blockButton(t('Cerrar'), 'plairsoftCloseBooking();location.reload()');
    }

    // El peor caso: ha pagado y no entra (se llenó, un veto mientras pagaba…). Se dice el motivo
    // y que el cobro está hecho; reintentar no vuelve a cobrar.
    window.plairsoftRetryPaidJoin = function () { var p = readPending(gameId); if (p) joinAfterPayment(p); };
    function showPaidNotJoined(pending, d) {
        var notPaid = d.code === 'not_paid';
        // La plaza de la lista de espera la sienta el servidor en cuanto Stripe confirma el pago,
        // aunque aquí falle: no hay que reintentar ni escribir al campo
        if (pending.spot && !notPaid) {
            clearPending(pending.gameId);
            el('pb-progress').innerHTML = '';
            el('pb-body').innerHTML = stateHtml('success', 'circle-check', t('Tu pago está hecho'),
                '<p class="pb-state__text">' + t('En unos minutos tendrás tu plaza: te avisaremos.') + '</p>');
            el('pb-footer').innerHTML = blockButton(t('Cerrar'), 'plairsoftCloseBooking();location.reload()');
            return;
        }
        el('pb-body').innerHTML = stateHtml('error', 'alert', notPaid ? t('No te hemos inscrito') : t('Has pagado, pero falta la inscripción'),
            '<p class="pb-state__error">' + esc(d.message || tr('No se ha podido completar la inscripción.')) + '</p>' +
            (notPaid ? '' : '<p class="pb-state__note">' + t('El cobro está hecho. Puedes reintentar sin que se te vuelva a cobrar; si no se puede, escribe al campo.') + '</p>'));
        if (notPaid) {
            clearPending(pending.gameId);
            el('pb-footer').innerHTML = blockButton(t('Cerrar'), 'plairsoftCloseBooking();location.reload()');
        } else {
            el('pb-footer').innerHTML = '<div class="pb-actions">' +
                '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--secondary" onclick="plairsoftCloseBooking()">' + t('Cerrar') + '</button>' +
                '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" onclick="plairsoftRetryPaidJoin()">' + t('Reintentar inscripción') + '</button></div>';
        }
    }

    // ── Vuelta de Stripe (?payment=success|cancel&game=ID) ──
    function handlePaymentReturn() {
        var q = new URLSearchParams(location.search);
        var result = q.get('payment');
        var gid = parseInt(q.get('game') || '', 10);
        if ((result !== 'success' && result !== 'cancel') || !gid) return;
        // Copia anónima de una caché: la cabecera recarga con la sesión y se vuelve a pasar por aquí
        if (!plairsoftPublic.isLoggedIn && /(?:^|;\s*)plairsoft_session=1(?:;|$)/.test(document.cookie)) return;

        q.delete('payment');
        q.delete('game');
        var rest = q.toString();
        history.replaceState(null, '', location.pathname + (rest ? '?' + rest : '') + location.hash);

        gameId = gid;
        var pending = readPending(gid);
        showModal();
        if (result === 'cancel') {
            clearPending(gid);
            el('pb-body').innerHTML = stateHtml('', 'circle-x', t('Pago cancelado'),
                '<p class="pb-state__text">' + t('No se te ha cobrado nada y no se ha hecho la reserva.') + '</p>');
            el('pb-footer').innerHTML = blockButton(t('Cerrar'), 'plairsoftCloseBooking()');
            return;
        }
        if (!plairsoftPublic.isLoggedIn) {
            el('pb-body').innerHTML = stateHtml('success', 'circle-check', t('Tu pago está hecho'),
                '<p class="pb-state__text">' + t('Inicia sesión y pulsa «Inscribirme» para completar la reserva. No se te volverá a cobrar.') + '</p>');
            return;
        }
        if (!pending) {
            el('pb-body').innerHTML = stateHtml('success', 'circle-check', t('Tu pago está hecho'),
                '<p class="pb-state__text">' + t('Pulsa «Inscribirme» y vuelve a elegir tus opciones para completar la reserva. No se te volverá a cobrar.') + '</p>');
            el('pb-footer').innerHTML = blockButton(t('Cerrar'), 'plairsoftCloseBooking()');
            return;
        }
        joinAfterPayment(pending);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', handlePaymentReturn);
    } else {
        handlePaymentReturn();
    }

    // ── Step: Done ────────────────────────────────
    function renderDone() {
        var p = calcTotal();
        // Confetti burst
        spawnConfetti();
        el('pb-body').innerHTML = stateHtml('success', 'circle-check', t('¡Reserva confirmada!'),
            '<p class="pb-state__text">' + t('Te has inscrito correctamente.') + '</p>' +
            '<p class="pb-state__note">' + t('Recibirás un email de confirmación con los detalles de tu inscripción. ¡Nos vemos en el campo!') + '</p>' +
            '<div class="pb-state__total"><span>' + t('Total') + '</span><span>' + money(p.total) + '</span></div>');
        el('pb-footer').innerHTML = blockButton(t('Cerrar'), 'plairsoftCloseBooking();location.reload()');
        el('pb-progress').innerHTML = '';
    }

    // ── Leave game ───────────────────────────────
    // ── Confetti ──────────────────────────────────
    function spawnConfetti() {
        var container = document.querySelector('.plairsoft-booking-modal');
        if (!container) return;
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        // Los colores de la web: el principal, el texto y el de «hecho»
        var cs = getComputedStyle(container);
        var colors = ['--plairsoft-primary', '--plairsoft-text', '--ps-exito'].map(function (v) { return cs.getPropertyValue(v).trim(); }).filter(Boolean);
        if (!colors.length) colors = ['currentColor'];
        for (var i = 0; i < 50; i++) {
            var dot = document.createElement('div');
            dot.style.cssText = 'position:absolute;width:6px;height:10px;border-radius:1px;top:-10px;z-index:10;pointer-events:none;' +
                'left:' + (Math.random() * 100) + '%;' +
                'background:' + colors[Math.floor(Math.random() * colors.length)] + ';' +
                'animation:pbConfetti ' + (0.8 + Math.random() * 1.2) + 's ease-out forwards;' +
                'animation-delay:' + (Math.random() * 0.3) + 's;';
            container.appendChild(dot);
            setTimeout(function (d) { d.remove(); }, 3000, dot);
        }
        // Inject keyframes once
        if (!document.getElementById('pb-confetti-css')) {
            var style = document.createElement('style');
            style.id = 'pb-confetti-css';
            style.textContent = '@keyframes pbConfetti{0%{transform:translateY(0) rotate(0);opacity:1}100%{transform:translateY(' + (container.offsetHeight + 20) + 'px) rotate(' + (360 + Math.random() * 360) + 'deg);opacity:0}}';
            document.head.appendChild(style);
        }
    }

    window.plairsoftLeaveGame = function (gid) {
        // La ficha deja en el botón lo que hay que saber antes de darse de baja: a quién pasa la
        // plaza si hay lista de espera, la política de reembolso del campo y si devuelve el 100 %
        // cuando la plaza la cubre la lista. Una ficha de un tema que no lo lleve, como antes.
        var btn = document.querySelector('[data-plairsoft-leave-note]');
        var note = btn ? btn.getAttribute('data-plairsoft-leave-note') : '';
        if (!note && bookingData) {
            note = tr('Política de reembolso: %1$d%% si cancelas con más de %2$dh de antelación.', bookingData.refundPercentage || 100, bookingData.refundHours || 72);
        }
        if (!confirm(tr('¿Seguro que quieres abandonar esta partida?') + (note ? '\n\n' + note : ''))) return;
        gameId = gid;
        ajax('leave_game', {}, function (res) {
            if (res.success) { location.reload(); return; }
            if (res.data && res.data.need_login) { window.plairsoftOpenLogin(); return; }
            alert(res.data ? res.data.message : tr('Error al abandonar.'));
        });
    };

    // ── Lista de espera: la plaza guardada, salir ─
    /** Aviso debajo de la tarjeta de la lista de espera de la ficha (o un alert si no está). */
    function spotFeedback(message) {
        var box = document.getElementById('plairsoft-join-feedback');
        if (!box || !box.closest('#plairsoft-spot, #plairsoft-state-join')) { alert(message); return; }
        box.textContent = message;
        box.className = 'plairsoft-game-detail__feedback plairsoft-game-detail__feedback--error';
        box.style.display = 'block';
    }

    function spotData() {
        var card = document.getElementById('plairsoft-spot');
        if (!card) return null;
        var ids = [], extraPrices = {};
        try { ids = JSON.parse(card.getAttribute('data-product-ids') || '[]') || []; } catch (e) {}
        try { extraPrices = JSON.parse(card.getAttribute('data-extra-prices') || '{}') || {}; } catch (e) {}
        return {
            card: card,
            spotId: parseInt(card.getAttribute('data-spot-id'), 10) || 0,
            paymentType: parseInt(card.getAttribute('data-payment-type'), 10) || 0,
            productIds: ids.map(function (id) { return parseInt(id, 10); }).filter(Boolean),
            team: parseInt(card.getAttribute('data-game-team'), 10) || 0,
            role: parseInt(card.getAttribute('data-game-role'), 10) || 0,
            total: parseFloat(card.getAttribute('data-total')) || 0,
            extraPrices: extraPrices,
            currency: card.getAttribute('data-currency') || 'EUR'
        };
    }

    function busy(btn, text) {
        if (!btn) return function () {};
        var old = btn.textContent;
        btn.disabled = true;
        btn.textContent = text;
        return function () { btn.disabled = false; btn.textContent = old; };
    }

    /**
     * Pagar la plaza guardada (quien paga online): por el pago de siempre (`create_payment`), con
     * los extras que eligió al apuntarse. Al volver de Stripe se inscribe con lo que eligió; si no
     * vuelve, el servidor le sienta igualmente en cuanto Stripe confirma el pago.
     */
    window.plairsoftPaySpot = function (gid) {
        var s = spotData();
        if (!s) return;
        gameId = gid;
        var restore = busy(document.getElementById('plairsoft-spot-btn'), tr('Abriendo el pago…'));
        var data = { paymentType: s.paymentType, productIds: JSON.stringify(s.productIds) };
        if (s.team) data.gameTeam = s.team;
        if (s.role) data.gameRole = s.role;
        var pending = { gameId: gid, data: data, sign: null, total: s.total, currency: s.currency, spot: true, t: Date.now() };
        // La casilla del permiso para pagar se pide en la ventana de reserva: si después falla
        // algo, se cierra para que el aviso se vea en la ficha
        var inModal = false;
        var leaveModal = function () { if (inModal) { inModal = false; closeModal(); } };
        var fail = function (msg) { restore(); leaveModal(); spotFeedback(msg); };
        var permiso = '';

        ajax('payment_status', {}, function (st) {
            if (st.success && st.data && st.data.paid === true) {
                showModal();
                joinAfterPayment(pending);
                return;
            }
            if (!savePending(pending)) {
                fail(tr('Tu navegador no deja guardar la reserva mientras pagas (¿ventana privada?). Prueba en una ventana normal o elige otro método de pago.'));
                return;
            }
            var open = function (ids) {
                pending.data.productIds = JSON.stringify(ids);
                savePending(pending);
                var req = { products: ids.join(','), return_url: location.origin + location.pathname };
                if (permiso) req.permiso_version = permiso;
                ajax('create_payment', req, function (pr) {
                    if (pr.success && pr.data && pr.data.payment_url) { window.location.href = pr.data.payment_url; return; }
                    var d = pr.data || {};
                    if (d.need_login) { clearPending(gid); leaveModal(); window.plairsoftOpenLogin(); return; }
                    // Un menor de un país que lo pide: la casilla del permiso, y se repite el pago con ella
                    if (needsPayPermission(d)) {
                        clearPending(gid);
                        restore();
                        inModal = true;
                        showModal();
                        setTitle(tr('Lista de espera'));
                        askPayPermission(d.permission, function (version) { permiso = version; open(ids); }, t('Cerrar'), function () { inModal = false; closeModal(); });
                        return;
                    }
                    // Un extra se ha agotado: la plaza sigue siendo suya; se le pregunta si paga sin él
                    if (d.code === 'product_sold_out' && d.sold_out && d.sold_out.length) {
                        // Sin los agotados y, de los que quedan menos de las pedidas, con las que quedan
                        var rest = afterSoldOut(ids, d.sold_out);
                        if (confirm(d.message)) {
                            pending.total = Math.max(0, pending.total - priceOfRemoved(ids, rest, s.extraPrices));
                            open(rest);
                            return;
                        }
                    }
                    clearPending(gid);
                    fail(d.message || tr('No se ha podido abrir el pago online.'));
                }, function () { clearPending(gid); fail(tr('Se ha perdido la conexión antes de llegar al pago.')); });
            };
            open(s.productIds);
        }, function () { fail(tr('Error de conexión.')); });
    };

    /**
     * Confirmar la plaza guardada (quien paga en el campo). Si lo que pidió se ha acabado, el
     * backend lo dice y se le pregunta si la confirma sin ello, como en la app.
     */
    window.plairsoftConfirmSpot = function (gid) {
        var s = spotData();
        if (!s) return;
        gameId = gid;
        var restore = busy(document.getElementById('plairsoft-spot-btn'), tr('Confirmando…'));
        var send = function (extra) {
            ajax('accept_spot', Object.assign({ spot_id: s.spotId }, extra), function (res) {
                if (res.success) { renderInsideDone(s); return; }
                var d = res.data || {};
                if (d.need_login) { window.plairsoftOpenLogin(); restore(); return; }
                if (d.code === 'product_sold_out' && confirm(d.message)) {
                    // Sin esos extras (o con las unidades que quedan): fuera de lo que manda y de lo que pagará en el campo
                    var left = afterSoldOut(s.productIds, d.sold_out);
                    s.total = Math.max(0, s.total - priceOfRemoved(s.productIds, left, s.extraPrices));
                    s.productIds = left;
                    send(Object.assign({}, extra, { productIds: JSON.stringify(s.productIds) }));
                    return;
                }
                if (d.code === 'not_available_role' && confirm(d.message)) {
                    send(Object.assign({}, extra, { without_role: 1 }));
                    return;
                }
                restore();
                spotFeedback(d.message || tr('No se ha podido confirmar la plaza. Inténtalo de nuevo.'));
            }, function () { restore(); spotFeedback(tr('Error de conexión.')); });
        };
        send({});
    };

    /** «¡Estás dentro!» de quien confirma su plaza guardada y paga en el campo. */
    function renderInsideDone(s) {
        showModal();
        setTitle(tr('Lista de espera'));
        spawnConfetti();
        el('pb-progress').innerHTML = '';
        el('pb-body').innerHTML = stateHtml('success', 'circle-check', t('¡Estás dentro!'),
            '<p class="pb-state__text">' + t('Se liberó una plaza y era tuya.') + '</p>' +
            (s.total > 0 ? '<p class="pb-state__note">' + t('Pagas %s en el campo el día de la partida.', money(s.total, s.currency)) + '</p>' : ''));
        el('pb-footer').innerHTML = blockButton(t('Ver la partida'), 'plairsoftCloseBooking();location.reload()');
    }

    /** Salir de la lista de espera, o renunciar a la plaza guardada. */
    window.plairsoftLeaveWaitlist = function (gid, btn) {
        var question = (btn && btn.getAttribute('data-plairsoft-confirm')) || tr('¿Salir de la lista de espera?');
        if (!confirm(question)) return;
        gameId = gid;
        var restore = busy(btn, tr('Saliendo…'));
        ajax('leave_waitlist', {}, function (res) {
            if (res.success) { location.reload(); return; }
            restore();
            if (res.data && res.data.need_login) { window.plairsoftOpenLogin(); return; }
            spotFeedback((res.data && res.data.message) || tr('No se ha podido salir de la lista de espera. Inténtalo de nuevo.'));
        }, function () { restore(); spotFeedback(tr('Error de conexión.')); });
    };

    // Cuenta atrás de la plaza guardada («Quedan 1 h 5 min»). La hora límite la da el servidor;
    // pasada, la plaza ya no es suya aunque la página siga abierta.
    function tickCountdowns() {
        var now = Date.now();
        document.querySelectorAll('[data-plairsoft-countdown]').forEach(function (node) {
            var end = Date.parse(node.getAttribute('data-plairsoft-countdown') || '');
            if (isNaN(end)) return;
            var left = Math.floor((end - now) / 60000);
            if (end <= now) {
                node.textContent = node.getAttribute('data-plairsoft-expired') || tr('Se acabó el plazo');
                var btn = document.getElementById('plairsoft-spot-btn');
                if (btn) btn.disabled = true;
                return;
            }
            var h = Math.floor(left / 60), m = left % 60;
            node.textContent = h > 0 ? tr('Quedan %1$d h %2$d min', h, m) : (left > 0 ? tr('Quedan %d min', m) : tr('Queda menos de un minuto'));
        });
    }
    if (document.querySelector('[data-plairsoft-countdown]')) {
        tickCountdowns();
        setInterval(tickCountdowns, 15000);
    }

})();
