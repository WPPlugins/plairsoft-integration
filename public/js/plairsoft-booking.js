/* Plairsoft Booking Flow — Complete */
/* global plairsoftPublic */
(function () {
    'use strict';

    var modal, currentStep = 0;
    var gameId, bookingData = null;
    var selectedProducts = [];
    var selectedPaymentType = null;
    var selectedTeam = null;
    var selectedRole = null;
    var insuranceData = {};
    var signaturePad = null;
    var passwordVerified = false;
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
    function discountLabel(reason) {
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
            html += '<div class="plairsoft-booking-price__row plairsoft-booking-price__row--discount"><span>' + esc(discountLabel(d.reason)) + '</span><span>-' + money(d.amount) + '</span></div>';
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
        selectedPaymentType = null;
        selectedTeam = null;
        selectedRole = null;
        insuranceData = {};
        signaturePad = null; // la firma de una reserva anterior en la misma página no vale para esta
        passwordVerified = false;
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
            modal.innerHTML = '<div class="plairsoft-booking-modal">' +
                '<div class="plairsoft-booking-modal__header"><h3 id="pb-title">' + t('Reservar plaza') + '</h3>' +
                '<button type="button" class="plairsoft-booking-modal__close" onclick="plairsoftCloseBooking()">&times;</button></div>' +
                '<div class="plairsoft-booking-modal__progress" id="pb-progress"></div>' +
                '<div class="plairsoft-booking-modal__body" id="pb-body"></div>' +
                '<div class="plairsoft-booking-modal__footer" id="pb-footer"></div></div>';
            modal.addEventListener('click', function (e) { if (e.target === modal) plairsoftCloseBooking(); });
            document.body.appendChild(modal);
        }
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }

    window.plairsoftCloseBooking = function () {
        if (modal) modal.style.display = 'none';
        document.body.style.overflow = '';
    };
    function closeModal() { plairsoftCloseBooking(); }

    function showLoading() {
        el('pb-body').innerHTML = '<div style="text-align:center;padding:40px;color:#888">' + t('Cargando...') + '</div>';
        el('pb-footer').innerHTML = '';
    }

    function showError(msg) {
        el('pb-progress').innerHTML = '';
        el('pb-body').innerHTML = '<div style="text-align:center;padding:30px;color:#dc2626">' + esc(msg) + '</div>';
        el('pb-footer').innerHTML = '';
    }

    function setTitle(text) { el('pb-title').textContent = text; }

    /** No se puede seguir por aquí, pero sí por el otro camino (inscribirse o la lista de espera). */
    function offerSwitch(msg, action, toMode) {
        el('pb-progress').innerHTML = '';
        el('pb-body').innerHTML = '<div style="text-align:center;padding:24px"><p style="color:#444;font-size:14px;margin:0">' + esc(msg) + '</p></div>';
        renderFooter(null, esc(action), toMode === 'lista' ? 'plairsoftStartWaitlist(' + (parseInt(gameId, 10) || 0) + ')' : 'plairsoftStartBooking(' + (parseInt(gameId, 10) || 0) + ')');
    }

    function el(id) { return document.getElementById(id) || document.createElement('div'); }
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
        var html = '<div style="display:flex;justify-content:space-between;gap:12px">';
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
        var html = '<h4 style="margin:0 0 4px">' + t('Si alguien se borra, entras') + '</h4>';
        html += '<p style="color:#888;font-size:13px;margin:0 0 12px">' + t('Por turno de la lista. No hace falta estar pendiente del móvil.') + '</p>';
        html += '<ol class="plairsoft-booking-howto">';
        html += '<li><strong>' + t('Te apuntas gratis.') + '</strong> ' + t('Eliges extras y forma de pago. Ahora no pagas nada.') + '</li>';
        html += '<li><strong>' + t('Esperas tu turno.') + '</strong> ' + t('Ves tu puesto en la ficha de la partida. Puedes salir cuando quieras.') + '</li>';
        html += '<li><strong>' + t('Se libera una plaza.') + '</strong> ' + t('Pasa al primero de la lista. Según cómo pagues:') +
            '<ul><li>' + th('<strong>En el campo:</strong> entras directo y pagas en el campo.') + '</li>' +
            '<li>' + th('<strong>Online:</strong> tienes %1$s para pagar (%2$s si falta poco).', minutesText(plazo.minutos || 120), minutesText(plazo.minutosCercaDelInicio || 30)) + '</li></ul></li>';
        html += '</ol>';
        html += '<p style="color:#888;font-size:12px;margin:8px 0 0">' + t('Si te toca de noche, tu plazo empieza a contar a las %s (si la partida no es antes).', (parseInt(plazo.nocheHasta, 10) || 8) + ':00') + '</p>';
        if (wl.waiting) html += '<p style="color:#888;font-size:12px;margin:4px 0 0">' + tn('%d persona esperando', '%d personas esperando', (wl.waiting || 0) + (wl.held || 0)) + '</p>';
        el('pb-body').innerHTML = html;
        renderFooter(t('Ahora no'), t('Apuntarme a la lista'), 'plairsoftBookingNext()');
        // «Ahora no» cierra, no vuelve atrás (es el primer paso)
        var back = el('pb-footer').querySelector('.plairsoft-booking-btn--secondary');
        if (back) back.setAttribute('onclick', 'plairsoftCloseBooking()');
    }

    // ── Step: Password ───────────────────────────
    function renderPassword() {
        var html = '<h4 style="margin:0 0 8px">' + t('Contraseña de partida') + '</h4>';
        html += '<p style="color:#888;font-size:13px;margin-bottom:12px">' + t('Esta partida requiere contraseña para inscribirse.') + '</p>';
        html += '<div class="plairsoft-booking-form">';
        html += '<label>' + t('Contraseña') + '<input type="password" id="pb-pw" placeholder="' + t('Introduce la contraseña') + '" /></label>';
        html += '</div>';
        html += '<div id="pb-pw-status" style="margin-top:8px;font-size:12px"></div>';
        el('pb-body').innerHTML = html;
        renderFooter(null, t('Verificar y continuar'), 'plairsoftVerifyPassword()');
    }

    window.plairsoftVerifyPassword = function () {
        var pw = document.getElementById('pb-pw').value;
        var status = document.getElementById('pb-pw-status');
        if (!pw) { status.innerHTML = '<span style="color:#dc2626">' + t('Introduce la contraseña.') + '</span>'; return; }
        var btn = document.getElementById('pb-next');
        if (btn) { btn.disabled = true; btn.textContent = tr('Verificando...'); }
        ajax('check_password', { password: pw }, function (res) {
            if (res.success) {
                passwordVerified = true;
                plairsoftBookingNext();
            } else {
                status.innerHTML = '<span style="color:#dc2626">' + esc(res.data.message) + '</span>';
                if (btn) { btn.disabled = false; btn.textContent = tr('Verificar y continuar'); }
            }
        });
    };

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

    function renderExtras() {
        var products = bookingData.products || [];
        var html = '<h4 style="margin:0 0 8px">' + t('Extras opcionales') + '</h4>';
        html += '<p style="color:#888;font-size:13px;margin-bottom:12px">' + t('Añade extras a tu reserva.') + '</p>';
        if (soldOutMsg) html += '<p class="plairsoft-booking-alert">' + esc(soldOutMsg) + '</p>';
        products.forEach(function (p) {
            var fp = p.fieldProduct || p;
            var checked = selectedProducts.indexOf(fp.id) !== -1;
            var left = remainingOf(p);
            var soldOut = left !== null && left <= 0 && !checked;
            html += '<label class="plairsoft-booking-product ' + (checked ? 'plairsoft-booking-product--selected' : '') + (soldOut ? ' plairsoft-booking-product--soldout' : '') + '">';
            html += '<input type="checkbox" value="' + (parseInt(fp.id, 10) || 0) + '" ' + (checked ? 'checked' : '') + (soldOut ? ' disabled' : '') + ' onchange="plairsoftToggleProduct(this,' + (parseInt(fp.id, 10) || 0) + ')" />';
            html += '<div><strong>' + esc(fp.name) + '</strong>';
            var agotado = left !== null && left <= 0;
            if (agotado) {
                // Agotado se queda a la vista y lo dice: los campos contaban que, cuando un extra
                // «desaparecía», la gente creía que había que pedirlo aparte.
                html += '<span class="plairsoft-booking-product__soldout-detail">' + t('No quedan unidades para esta partida') + '</span>';
            } else if (left !== null) {
                if (left <= QUEDAN_HASTA) html += '<span style="font-size:11px;color:#888"> · ' + tn('Queda %d', 'Quedan %d', left) + '</span>';
            } else {
                // Backend anterior al tope: las unidades de la partida vienen en el envoltorio ({quantity, fieldProduct})
                var qty = p.fieldProduct ? p.quantity : fp.quantity;
                if (qty !== undefined && qty > 0) html += '<span style="font-size:11px;color:#888"> · ' + tn('%d disponible', '%d disponibles', parseInt(qty, 10) || 0) + '</span>';
            }
            html += '</div>' + (agotado
                ? '<span class="plairsoft-booking-product__soldout">' + t('Agotado') + '</span>'
                : '<span class="plairsoft-booking-product__price">' + money((fp.price || 0)) + '</span>');
            html += '</label>';
        });
        html += '<div id="pb-price-summary" style="margin-top:16px">' + renderPriceSummary() + '</div>';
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
        var ids = (d.sold_out || []).map(function (s) { return parseInt(s.id, 10); });
        (bookingData.products || []).forEach(function (p) {
            if (p.fieldProduct && ids.indexOf(p.fieldProduct.id) !== -1) p.remaining = 0;
        });
        selectedProducts = selectedProducts.filter(function (id) { return ids.indexOf(id) === -1; });
        soldOutMsg = d.message || tr('Se ha agotado uno de los extras elegidos.');
        var extras = STEPS.indexOf('extras');
        if (extras === -1) { showError(soldOutMsg); return true; }
        currentStep = extras;
        renderCurrentStep();
        return true;
    }

    window.plairsoftToggleProduct = function (cb, id) {
        var idx = selectedProducts.indexOf(id);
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
        var html = '<h4 style="margin:0 0 4px">' + t('Seguro obligatorio') + '</h4>';
        html += '<p style="color:#888;font-size:13px;margin-bottom:12px">' + t('Este campo requiere un seguro para participar.') + '</p>';
        html += '<div class="plairsoft-booking-form">';
        html += '<label>' + esc(doc.label || tr('DNI / NIE')) + '<input type="text" id="pb-dni" value="' + esc(insuranceData.identifierDocument || '') + '" placeholder="' + esc(doc.placeholder != null ? doc.placeholder : '12345678A') + '" /></label>';
        html += '<label>' + t('Dirección') + '<input type="text" id="pb-address" value="' + esc(insuranceData.address || '') + '" placeholder="' + t('Calle, número, ciudad') + '" /></label>';
        html += '<label>' + t('Fecha de nacimiento') + '<input type="date" id="pb-birthdate" value="' + esc(insuranceData.birthdate || '') + '" /></label>';
        html += '<label class="plairsoft-booking-checkbox"><input type="checkbox" id="pb-save-data" ' + (insuranceData.saveUserData ? 'checked' : '') + ' /> ' + t('Guardar datos para futuras partidas') + '</label>';
        html += '</div>';
        html += '<h4 style="margin:16px 0 8px">' + t('Firma') + '</h4>';
        html += '<p style="color:#888;font-size:13px;margin-bottom:8px">' + t('Firma en el recuadro.') + '</p>';
        html += '<div class="plairsoft-booking-signature"><canvas id="pb-sig" width="400" height="150"></canvas>';
        html += '<button type="button" class="plairsoft-booking-btn--link" onclick="plairsoftClearSig()">' + t('Borrar firma') + '</button></div>';
        el('pb-body').innerHTML = html;
        initSigPad(document.getElementById('pb-sig'));
        renderFooter(t('Atrás'), t('Continuar'), 'plairsoftSaveInsurance()');
    }

    function initSigPad(canvas) {
        if (!canvas) return;
        var ctx = canvas.getContext('2d'), drawing = false;
        ctx.strokeStyle = '#000'; ctx.lineWidth = 2; ctx.lineCap = 'round';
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
        var payLabels = plairsoftPublic.payLabels || { 0: 'Pago en efectivo en el campo', 1: 'Pago online con tarjeta', 2: 'Pago con tarjeta en el campo (datáfono)' };
        var payIcons = { 0: '💵', 1: '💳', 2: '📟' };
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

            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">📅</span><span>' + dateStr + '</span></div>';
            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">🕐</span><span>' + timeStr + '</span></div>';
        }

        // Field
        if (bookingData.fieldName) {
            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">📍</span><div><strong>' + esc(bookingData.fieldName) + '</strong></div></div>';
        }

        // Entry price
        var p = calcTotal();
        html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">🎟</span><div style="display:flex;justify-content:space-between;flex:1"><span>' + t('Entrada') + '</span><span>' + money(p.base) + '</span></div></div>';

        // Extras
        if (p.extras > 0) {
            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">🛒</span><div style="display:flex;justify-content:space-between;flex:1"><span>' + t('Extras') + '</span><span>+' + money(p.extras) + '</span></div></div>';
        }

        // Discounts (oferta anticipada, socio), tal y como los aplica el backend con esta forma de pago
        p.discounts.forEach(function (d) {
            html += '<div class="plairsoft-booking-ticket__row plairsoft-booking-ticket__row--discount"><span class="plairsoft-booking-ticket__icon">' + (d.reason === 'partner' ? '⭐' : '🏷') + '</span><div style="display:flex;justify-content:space-between;flex:1"><span>' + esc(discountLabel(d.reason)) + '</span><span>-' + money(d.amount) + '</span></div></div>';
        });

        // Payment method selected
        if (selectedPaymentType) {
            html += '<div class="plairsoft-booking-ticket__row"><span class="plairsoft-booking-ticket__icon">' + (payIcons[selectedPaymentType.type] || '💰') + '</span><span>' + esc(payLabels[selectedPaymentType.type] || tr('Otro')) + '</span></div>';
        }

        // Total (en la lista de espera ahora no se paga nada: lo que pagaría si consigue plaza)
        if (lista) {
            html += '<div class="plairsoft-booking-ticket__total"><span>' + t('Ahora pagas') + '</span><span>' + money(0) + '</span></div>';
            html += '<div class="plairsoft-booking-ticket__row" style="justify-content:space-between"><span>' + t('Si consigues plaza') + '</span><span>' + money(p.total) + '</span></div>';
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
            html += '<h4 style="margin:16px 0 8px">' + t(lista ? 'Si te toca, pagas con' : 'Método de pago') + '</h4>';
            pts.forEach(function (pt) {
                var sel = selectedPaymentType && selectedPaymentType.id === pt.id;
                html += '<label class="plairsoft-booking-option ' + (sel ? 'plairsoft-booking-option--selected' : '') + '">';
                html += '<input type="radio" name="pb-pay" value="' + esc(pt.id) + '" data-type="' + esc(pt.type) + '" ' + (sel ? 'checked' : '') + ' onchange="plairsoftSelectPay(this)" />';
                html += '<span>' + (payIcons[pt.type] || '') + ' ' + esc(payLabels[pt.type] || tr('Otro'));
                if (lista && listaNotes[pt.type]) html += '<small class="plairsoft-booking-option__note">' + esc(listaNotes[pt.type]) + '</small>';
                html += '</span></label>';
            });
        } else if (pts.length === 0) {
            html += '<p style="color:#888;font-size:13px">' + t('No hay métodos de pago disponibles.') + '</p>';
        }

        // ── Team selection ──
        if (bookingData.isTeamSelectable && teams.length >= 2) {
            html += '<h4 style="margin:16px 0 8px">' + t('Equipo') + '</h4>';
            teams.forEach(function (t) {
                var sel = selectedTeam === t.id;
                html += '<label class="plairsoft-booking-option ' + (sel ? 'plairsoft-booking-option--selected' : '') + '">';
                html += '<input type="radio" name="pb-team" value="' + t.id + '" ' + (sel ? 'checked' : '') + ' onchange="plairsoftSelectTeam(this)" />';
                html += '<span>' + esc(t.name) + '</span>';
                if (safeColor(t.color)) html += '<span style="width:12px;height:12px;border-radius:50%;background:' + safeColor(t.color) + ';display:inline-block;margin-left:6px"></span>';
                html += '</label>';
            });
        }

        // ── Role selection ──
        if (roles.length > 0) {
            html += '<h4 style="margin:16px 0 8px">' + t('Rol') + ' <span style="font-weight:400;color:#888;font-size:12px">' + t('(opcional)') + '</span></h4>';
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
        html += '<h4 style="margin:0 0 6px;font-size:13px">' + t('Política de cancelación y reembolsos') + '</h4>';
        html += '<p style="font-size:12px;color:#888;margin:0 0 10px">' + t('Los reembolsos y cancelaciones en Plairsoft dependen de las políticas de cada campo y de la comisión de servicio de Plairsoft.') + '</p>';
        html += '<p style="font-size:12px;color:#888;margin:0 0 10px">' + t('Antes de reservar, revisa las condiciones establecidas por el campo.') + '</p>';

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
        overlay.innerHTML = '<div class="plairsoft-booking-modal" style="max-width:400px">' +
            '<div class="plairsoft-booking-modal__header"><h3>' + t('Información') + '</h3><button type="button" class="plairsoft-booking-modal__close" onclick="this.closest(\'.plairsoft-booking-overlay\').remove()">&times;</button></div>' +
            '<div class="plairsoft-booking-modal__body" style="font-size:13px;line-height:1.6;color:#555">' + (texts[type] || '') + '</div></div>';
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
        el('pb-body').innerHTML = '<div style="text-align:center;padding:20px">' +
            '<div style="font-size:40px;margin-bottom:12px">⏳</div>' +
            '<h3 style="margin:0 0 8px">' + t('Estás en la lista de espera') + '</h3>' +
            (pos ? '<p style="color:#444;font-size:15px;margin:0 0 6px">' + (pos === 1 ? t('Vas en cabeza: la próxima plaza que se libere es tuya.') : t('Tu puesto: %1$s de %2$s.', pos + '.º', total || pos)) + '</p>' : '') +
            '<p style="color:#666;font-size:14px;margin:0 0 6px">' + t('No te hemos cobrado nada.') + '</p>' +
            '<p style="color:#888;font-size:13px;margin:0">' + t('Te avisamos en la app de Plairsoft y lo verás aquí, en esta partida.') + '</p>' +
            '</div>';
        el('pb-footer').innerHTML = '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" style="width:100%" onclick="plairsoftCloseBooking();location.reload()">' + t('Cerrar') + '</button>';
    }

    // ── Tarjeta: cobrar antes de inscribir ─────────
    function savePending(p) { try { sessionStorage.setItem(PAY_KEY + p.gameId, JSON.stringify(p)); return true; } catch (e) { return false; } }
    function readPending(gid) { try { return JSON.parse(sessionStorage.getItem(PAY_KEY + gid) || 'null'); } catch (e) { return null; } }
    function clearPending(gid) { try { sessionStorage.removeItem(PAY_KEY + gid); } catch (e) {} }

    function payFirst(data, btn) {
        var sign = (bookingData.insurance && signaturePad && signaturePad.canvas && insuranceData.identifierDocument)
            ? signaturePad.canvas.toDataURL('image/png') : null;
        var pending = { gameId: gameId, data: data, sign: sign, total: calcTotal().total, currency: bookingData.priceCurrency || 'EUR', t: Date.now() };
        var resetBtn = function () { if (btn) { btn.disabled = false; btn.textContent = tr('Reservar plaza'); } };

        // Si ya pagó esta partida (volvió de Stripe sin completar, otra pestaña…), no se cobra otra vez
        ajax('payment_status', {}, function (st) {
            if (st.success && st.data && st.data.paid === true) {
                joinAfterPayment(pending);
                return;
            }
            if (!savePending(pending)) {
                showError(tr('Tu navegador no deja guardar la reserva mientras pagas (¿ventana privada?). Prueba en una ventana normal o elige otro método de pago.'));
                resetBtn();
                return;
            }
            ajax('create_payment', { products: selectedProducts.join(','), return_url: location.origin + location.pathname }, function (pr) {
                if (pr.success && pr.data && pr.data.payment_url) {
                    window.location.href = pr.data.payment_url;
                    return;
                }
                clearPending(gameId);
                if (handleSoldOut(pr.data)) return;
                showPayFailed(pr.data || {});
            }, function () {
                clearPending(gameId);
                showPayFailed({ message: tr('Se ha perdido la conexión antes de llegar al pago.') });
            });
        }, function () { showError(tr('Error de conexión.')); resetBtn(); });
    }

    // No se ha llegado a Stripe: ni cobro ni inscripción. Se puede volver (p. ej. para elegir efectivo).
    function showPayFailed(d) {
        el('pb-body').innerHTML = '<div style="text-align:center;padding:24px">' +
            '<h3 style="margin:0 0 8px">' + t('No se ha completado la reserva') + '</h3>' +
            '<p style="color:#dc2626;font-size:14px;margin:0 0 10px">' + esc(d.message || tr('No se ha podido abrir el pago online.')) + '</p>' +
            '<p style="color:#666;font-size:13px;margin:0">' + t('No se te ha cobrado nada y no te has inscrito.') + '</p></div>';
        renderFooter(null, t('Volver al pago'), 'plairsoftBookingRetry()');
    }
    window.plairsoftBookingRetry = function () { renderCurrentStep(); };

    /** Ya pagado: inscribe con los datos guardados antes de ir a Stripe. */
    function joinAfterPayment(pending) {
        gameId = pending.gameId;
        setTitle(pending.spot ? tr('Lista de espera') : tr('Reservar plaza'));
        el('pb-body').innerHTML = '<div style="text-align:center;padding:40px;color:#888">' + t('Completando tu inscripción…') + '</div>';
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
        el('pb-body').innerHTML = '<div style="text-align:center;padding:20px">' +
            '<div style="font-size:48px;margin-bottom:12px">🎉</div>' +
            '<h3 style="margin:0 0 8px">' + (pending.spot ? t('¡Estás dentro!') : t('¡Reserva confirmada!')) + '</h3>' +
            '<p style="color:#666;font-size:14px">' + (pending.spot ? t('Se liberó una plaza y era tuya. Tu pago está hecho.') : t('Has pagado y te has inscrito correctamente.')) + '</p>' +
            '<p style="color:#888;font-size:13px;margin-top:8px">' + t('Recibirás un email de confirmación con los detalles de tu inscripción. ¡Nos vemos en el campo!') + '</p>' +
            (pending.total ? '<div style="margin-top:16px;padding:12px;background:#f9fafb;border-radius:8px;font-size:14px;font-weight:700">' + t('Pagado: %s', money(pending.total, pending.currency)) + '</div>' : '') +
            '</div>';
        el('pb-footer').innerHTML = '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" style="width:100%" onclick="plairsoftCloseBooking();location.reload()">' + t('Cerrar') + '</button>';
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
            el('pb-body').innerHTML = '<div style="text-align:center;padding:24px">' +
                '<h3 style="margin:0 0 8px">' + t('Tu pago está hecho') + '</h3>' +
                '<p style="color:#666;font-size:14px;margin:0">' + t('En unos minutos tendrás tu plaza: te avisaremos.') + '</p></div>';
            el('pb-footer').innerHTML = '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" style="width:100%" onclick="plairsoftCloseBooking();location.reload()">' + t('Cerrar') + '</button>';
            return;
        }
        el('pb-body').innerHTML = '<div style="text-align:center;padding:24px">' +
            '<h3 style="margin:0 0 8px">' + (notPaid ? t('No te hemos inscrito') : t('Has pagado, pero falta la inscripción')) + '</h3>' +
            '<p style="color:#dc2626;font-size:14px;margin:0 0 10px">' + esc(d.message || tr('No se ha podido completar la inscripción.')) + '</p>' +
            (notPaid ? '' : '<p style="color:#666;font-size:13px;margin:0">' + t('El cobro está hecho. Puedes reintentar sin que se te vuelva a cobrar; si no se puede, escribe al campo.') + '</p>') +
            '</div>';
        if (notPaid) {
            clearPending(pending.gameId);
            el('pb-footer').innerHTML = '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" style="width:100%" onclick="plairsoftCloseBooking();location.reload()">' + t('Cerrar') + '</button>';
        } else {
            el('pb-footer').innerHTML = '<div style="display:flex;justify-content:space-between;gap:12px">' +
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
            el('pb-body').innerHTML = '<div style="text-align:center;padding:24px"><h3 style="margin:0 0 8px">' + t('Pago cancelado') + '</h3>' +
                '<p style="color:#666;font-size:14px;margin:0">' + t('No se te ha cobrado nada y no se ha hecho la reserva.') + '</p></div>';
            el('pb-footer').innerHTML = '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" style="width:100%" onclick="plairsoftCloseBooking()">' + t('Cerrar') + '</button>';
            return;
        }
        if (!plairsoftPublic.isLoggedIn) {
            el('pb-body').innerHTML = '<div style="text-align:center;padding:24px"><h3 style="margin:0 0 8px">' + t('Tu pago está hecho') + '</h3>' +
                '<p style="color:#666;font-size:14px;margin:0">' + t('Inicia sesión y pulsa «Inscribirme» para completar la reserva. No se te volverá a cobrar.') + '</p></div>';
            return;
        }
        if (!pending) {
            el('pb-body').innerHTML = '<div style="text-align:center;padding:24px"><h3 style="margin:0 0 8px">' + t('Tu pago está hecho') + '</h3>' +
                '<p style="color:#666;font-size:14px;margin:0">' + t('Pulsa «Inscribirme» y vuelve a elegir tus opciones para completar la reserva. No se te volverá a cobrar.') + '</p></div>';
            el('pb-footer').innerHTML = '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" style="width:100%" onclick="plairsoftCloseBooking()">' + t('Cerrar') + '</button>';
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
        el('pb-body').innerHTML = '<div style="text-align:center;padding:20px">' +
            '<div style="font-size:48px;margin-bottom:12px">🎉</div>' +
            '<h3 style="margin:0 0 8px">' + t('¡Reserva confirmada!') + '</h3>' +
            '<p style="color:#666;font-size:14px">' + t('Te has inscrito correctamente.') + '</p>' +
            '<p style="color:#888;font-size:13px;margin-top:8px">' + t('Recibirás un email de confirmación con los detalles de tu inscripción. ¡Nos vemos en el campo!') + '</p>' +
            '<div style="margin-top:16px;padding:12px;background:#f9fafb;border-radius:8px;font-size:14px;font-weight:700">' + t('Total: %s', money(p.total)) + '</div>' +
            '</div>';
        el('pb-footer').innerHTML = '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" style="width:100%" onclick="plairsoftCloseBooking();location.reload()">' + t('Cerrar') + '</button>';
        el('pb-progress').innerHTML = '';
    }

    // ── Leave game ───────────────────────────────
    // ── Confetti ──────────────────────────────────
    function spawnConfetti() {
        var colors = ['#9A8866', '#16a34a', '#2563eb', '#dc2626', '#eab308', '#8b5cf6'];
        var container = document.querySelector('.plairsoft-booking-modal');
        if (!container) return;
        for (var i = 0; i < 50; i++) {
            var dot = document.createElement('div');
            dot.style.cssText = 'position:absolute;width:8px;height:8px;border-radius:50%;top:-10px;z-index:10;pointer-events:none;' +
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
        var fail = function (msg) { restore(); spotFeedback(msg); };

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
                ajax('create_payment', { products: ids.join(','), return_url: location.origin + location.pathname }, function (pr) {
                    if (pr.success && pr.data && pr.data.payment_url) { window.location.href = pr.data.payment_url; return; }
                    var d = pr.data || {};
                    if (d.need_login) { clearPending(gid); window.plairsoftOpenLogin(); return; }
                    // Un extra se ha agotado: la plaza sigue siendo suya; se le pregunta si paga sin él
                    if (d.code === 'product_sold_out' && d.sold_out && d.sold_out.length) {
                        var gone = d.sold_out.map(function (x) { return parseInt(x.id, 10); });
                        var rest = ids.filter(function (id) { return gone.indexOf(id) === -1; });
                        if (confirm(d.message)) {
                            ids.forEach(function (id) {
                                if (gone.indexOf(id) !== -1) pending.total = Math.max(0, pending.total - (parseFloat(s.extraPrices[id]) || 0));
                            });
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
                    var gone = (d.sold_out || []).map(function (x) { return parseInt(x.id, 10); });
                    // Sin esos extras: fuera de lo que manda y de lo que pagará en el campo
                    gone.forEach(function (id) {
                        if (s.productIds.indexOf(id) !== -1) s.total = Math.max(0, s.total - (parseFloat(s.extraPrices[id]) || 0));
                    });
                    s.productIds = s.productIds.filter(function (id) { return gone.indexOf(id) === -1; });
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
        el('pb-body').innerHTML = '<div style="text-align:center;padding:20px">' +
            '<div style="font-size:48px;margin-bottom:12px">🎉</div>' +
            '<h3 style="margin:0 0 8px">' + t('¡Estás dentro!') + '</h3>' +
            '<p style="color:#666;font-size:14px">' + t('Se liberó una plaza y era tuya.') + '</p>' +
            (s.total > 0 ? '<p style="color:#888;font-size:13px;margin-top:8px">' + t('Pagas %s en el campo el día de la partida.', money(s.total, s.currency)) + '</p>' : '') +
            '</div>';
        el('pb-footer').innerHTML = '<button type="button" class="plairsoft-booking-btn plairsoft-booking-btn--primary" style="width:100%" onclick="plairsoftCloseBooking();location.reload()">' + t('Ver la partida') + '</button>';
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
