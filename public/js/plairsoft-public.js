/* Plairsoft Public JS */
/* global plairsoftPublic */
(function () {
    'use strict';

    var cfg = typeof plairsoftPublic !== 'undefined' ? plairsoftPublic : {};
    // Texto en el idioma de la web; la clave es el español, que también es el respaldo
    var I18N = cfg.i18n || {};
    function tr(text) { return typeof I18N[text] === 'string' ? I18N[text] : text; }

    // Smooth scroll on pagination
    document.querySelectorAll('.plairsoft-pagination__btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var cal = document.getElementById('plairsoft-calendar');
            if (cal) setTimeout(function () { cal.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 50);
        });
    });


    // Idioma para Intl: un locale que Intl no acepte (p. ej. «pt-PT-ao90») lanza una excepción
    // y cortaría el resto del fichero. Se comprueba antes y, si no vale, es-ES.
    function safeLocale(loc) {
        try {
            var c = Intl.getCanonicalLocales(loc || 'es-ES')[0];
            if (c && Intl.NumberFormat.supportedLocalesOf([c]).length) return c;
        } catch (e) {}
        return 'es-ES';
    }

    // ── Hora de la partida para quien está en otra zona ──
    // El servidor pinta la hora del campo («10:00 – 14:00»). Solo si el navegador está en otra
    // zona (que a esa hora tenga otro desfase) se añade el lugar y la hora del visitante:
    // «10:00 – 14:00 hora de Canarias (11:00 en tu hora)». En los listados no.
    function localTimeNote(el) {
        var start = new Date(el.getAttribute('data-plairsoft-start') || '');
        var tz = el.getAttribute('data-plairsoft-tz');
        if (!tz || isNaN(start.getTime()) || typeof Intl === 'undefined') return;
        var loc = safeLocale(el.getAttribute('data-plairsoft-locale') || cfg.locale);
        var mine;
        try { mine = Intl.DateTimeFormat().resolvedOptions().timeZone; } catch (e) { return; }
        if (!mine || mine === tz) return;
        function stamp(zone) {
            // Fecha y hora de reloj en esa zona: si coinciden, el desfase es el mismo
            return new Intl.DateTimeFormat('en-GB', { timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(start);
        }
        var there, here;
        try { there = stamp(tz); here = stamp(mine); } catch (e) { return; }
        if (there === here) return;
        var time = new Intl.DateTimeFormat(loc, { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(start);
        if (there.slice(0, 10) !== here.slice(0, 10)) {
            // Otro día en la zona del visitante: se dice cuál
            time = new Intl.DateTimeFormat(loc, { weekday: 'short', day: 'numeric' }).format(start) + ' ' + time;
        }
        var note = (el.getAttribute('data-plairsoft-your-time') || '(%s)').replace('%s', time);
        var label = el.getAttribute('data-plairsoft-tz-label') || '';
        var span = document.createElement('span');
        span.className = 'plairsoft-game-detail__local-time';
        span.textContent = ' ' + (label ? label + ' ' : '') + note;
        el.appendChild(span);
    }
    // Es un extra: si algo falla, no puede impedir que se definan el login, la baja y el resto
    document.querySelectorAll('[data-plairsoft-tz][data-plairsoft-start]').forEach(function (el) {
        try { localTimeNote(el); } catch (e) {}
    });

    function post(action, fields) {
        var data = new FormData();
        data.append('action', action);
        data.append('nonce', cfg.nonce || '');
        Object.keys(fields || {}).forEach(function (k) { data.append(k, fields[k]); });
        return fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); });
    }

    // ── Seguir con la inscripción tras el login ──
    // Quien pulsa «Inscribirme» sin sesión quiere inscribirse, no solo entrar: al volver del
    // login se abre la reserva sin que tenga que pulsar otra vez. Se guarda en sessionStorage
    // (solo esta pestaña, 15 min) para que valga igual con ventana emergente o en la misma pestaña.
    var RESUME_KEY = 'plairsoft_resume_booking';

    function rememberBooking() {
        try {
            sessionStorage.setItem(RESUME_KEY, JSON.stringify({ path: location.pathname, t: Date.now() }));
        } catch (e) {}
    }

    function resumeBooking() {
        // En la copia anónima de una caché (antes de que la cabecera recargue con la sesión) no se
        // gasta: la reserva tiene que abrirse en la carga buena
        if (!cfg.isLoggedIn) return;
        var saved = null;
        try {
            saved = JSON.parse(sessionStorage.getItem(RESUME_KEY) || 'null');
            sessionStorage.removeItem(RESUME_KEY);
        } catch (e) {}
        if (!saved || !cfg.isLoggedIn || saved.path !== location.pathname || Date.now() - saved.t > 15 * 60 * 1000) return;
        // Solo si la ficha ofrece inscribirse (no si ya está inscrito ni si se ha llenado)
        var btn = document.getElementById('plairsoft-join-btn');
        var state = document.getElementById('plairsoft-state-join');
        if (!btn || btn.disabled || (state && getComputedStyle(state).display === 'none')) return;
        (state || btn).scrollIntoView({ behavior: 'smooth', block: 'center' });
        btn.click();
    }

    if (document.readyState === 'complete') {
        setTimeout(resumeBooking, 0);
    } else {
        window.addEventListener('load', resumeBooking);
    }

    // ── Login (ventana emergente de Plairsoft) ───
    window.plairsoftOpenLogin = function () {
        // Lanzado desde la zona de inscripción de la ficha (o su barra móvil): al volver, a reservar
        var origin = window.event && window.event.target && window.event.target.closest
            ? window.event.target.closest('#plairsoft-auth-section, .plairsoft-game-detail__mobile-bar')
            : null;
        if (origin && cfg.loginUrl) rememberBooking();
        if (!cfg.loginUrl) {
            // Sin cliente OAuth en esta web no hay inscripción online
            var feedback = document.getElementById('plairsoft-join-feedback');
            showFeedback(feedback, tr('Las inscripciones online no están disponibles en esta web. Inscríbete desde la app de Plairsoft.'), 'error');
            return;
        }
        // Desde la inscripción, el login pide además los datos del seguro si el campo lo pide
        var url = origin ? cfg.loginUrl + (cfg.loginUrl.indexOf('?') === -1 ? '?' : '&') + 'reserva=1' : cfg.loginUrl;
        var w = 500, h = 650;
        var popup = window.open(
            url,
            'plairsoft_login',
            'width=' + w + ',height=' + h + ',left=' + ((screen.width - w) / 2) + ',top=' + ((screen.height - h) / 2) + ',toolbar=no,menubar=no,scrollbars=yes'
        );
        // Bloqueador de ventanas: el login en la misma pestaña vuelve a esta página
        if (!popup) window.location.href = url;
    };

    // Aviso del callback: solo se acepta de esta misma web
    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin || !event.data || typeof event.data !== 'object') return;
        if (event.data.type === 'plairsoft_login_success') {
            location.reload();
        } else if (event.data.type === 'plairsoft_login_error') {
            showFeedback(document.getElementById('plairsoft-join-feedback'), tr('No se ha podido iniciar sesión. Inténtalo de nuevo.'), 'error');
        }
    });

    // ── Cerrar sesión ────────────────────────────
    window.plairsoftLogoutReal = function () {
        if (!cfg.ajaxUrl) { location.reload(); return; }
        post('plairsoft_logout').then(function () { location.reload(); }, function () { location.reload(); });
    };
    window.plairsoftLogout = window.plairsoftLogoutReal;

    // ── Abandonar partida ────────────────────────
    window.plairsoftLeaveGame = function (gameId) {
        if (!cfg.ajaxUrl) return;
        if (!confirm(tr('¿Seguro que quieres abandonar esta partida?'))) return;
        post('plairsoft_leave_game', { game_id: gameId })
            .then(function (res) {
                if (res.success) { location.reload(); return; }
                if (res.data && res.data.need_login) { window.plairsoftOpenLogin(); return; }
                alert((res.data && res.data.message) || tr('No se pudo abandonar la partida.'));
            })
            .catch(function () { alert(tr('Error de conexión.')); });
    };

    function showFeedback(el, message, type) {
        // El hueco del aviso solo existe en la ficha con sesión: si no está, aviso nativo
        if (!el || !el.offsetParent) { alert(message); return; }
        el.textContent = message;
        el.className = 'plairsoft-game-detail__feedback plairsoft-game-detail__feedback--' + type;
        el.style.display = 'block';
    }

})();
