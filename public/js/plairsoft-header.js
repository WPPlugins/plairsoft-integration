/* Plairsoft Header JS — global nav menu */
/* global plairsoftHeader */
(function () {
    'use strict';

    var cfg = typeof plairsoftHeader !== 'undefined' ? plairsoftHeader : {};
    // Texto en el idioma de la web; la clave es el español, que también es el respaldo
    var I18N = cfg.i18n || {};
    function tr(text) { return typeof I18N[text] === 'string' ? I18N[text] : text; }
    /** Rellena los %s de un texto, en orden. */
    function fill(s, args) { var i = 0; return String(s).replace(/%s/g, function () { return String(args[i++] == null ? '' : args[i - 1]); }); }
    /** «28/40 jugadores», con el plural según las plazas (como _n() en la vista del calendario). */
    function playersOf(count, max) {
        var forms = I18N['%1$d/%2$d jugador|%1$d/%2$d jugadores'];
        var s = Array.isArray(forms) ? forms[max === 1 ? 0 : 1] : (max === 1 ? '%1$d/%2$d jugador' : '%1$d/%2$d jugadores');
        return s.replace('%1$d', count).replace('%2$d', max);
    }

    // ── Página servida por una caché sin la sesión ──
    // El servidor pone la cookie plairsoft_session (sin secretos) junto a la de sesión, que es
    // HttpOnly. Si está pero la página dice que no hay sesión, es la copia anónima de una caché
    // que no conoce la cookie (Cloudflare, WP Super Cache, Varnish…): se vuelve a pedir una vez
    // con ?plairsoft_s=, que ninguna caché tiene guardada, y el servidor la pinta con la sesión.
    // Si con eso sigue sin sesión, el servidor ha borrado las dos cookies y no se repite.
    (function () {
        if (!cfg.ajaxUrl || cfg.isLoggedIn) return;
        if (!/(?:^|;\s*)plairsoft_session=1(?:;|$)/.test(document.cookie)) return;
        if (/[?&]plairsoft_s=/.test(location.search)) return;
        var url = location.href.replace(/#.*$/, '');
        location.replace(url + (url.indexOf('?') < 0 ? '?' : '&') + 'plairsoft_s=' + Date.now() + location.hash);
    })();

    // Cerrar sesión desde cualquier página (el [plairsoft_user_menu] del tema lo usa fuera del
    // calendario y la ficha, donde plairsoft-public.js no se carga). La cookie es HttpOnly: solo
    // el servidor la puede borrar.
    if (typeof window.plairsoftLogoutReal !== 'function') {
        window.plairsoftLogoutReal = function () {
            if (!cfg.ajaxUrl) { location.reload(); return; }
            var data = new FormData();
            data.append('action', 'plairsoft_logout');
            data.append('nonce', cfg.nonce || '');
            fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
                .then(function () { location.reload(); }, function () { location.reload(); });
        };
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

    // Importe en la divisa de la partida y con el formato del idioma de la web
    function money(n, cur) {
        cur = cur || 'EUR';
        try {
            return new Intl.NumberFormat(safeLocale(cfg.locale), moneyOptions(cur)).format(+n || 0);
        } catch (e) {
            return (+n || 0) + ' ' + cur;
        }
    }

    // ── Dropdown toggle ──────────────────────────
    document.addEventListener('click', function (e) {
        var toggle = document.getElementById('plairsoft-nav-toggle');
        var dropdown = document.getElementById('plairsoft-nav-dropdown');
        if (!toggle || !dropdown) return;

        if (toggle.contains(e.target)) {
            var open = dropdown.classList.toggle('plairsoft-nav__dropdown--open');
            toggle.setAttribute('aria-expanded', open);
        } else if (!dropdown.contains(e.target)) {
            dropdown.classList.remove('plairsoft-nav__dropdown--open');
            toggle.setAttribute('aria-expanded', 'false');
        }
    });

    // ── My Games click ───────────────────────────
    document.addEventListener('click', function (e) {
        // El del menú de la navegación o el del shortcode [plairsoft_user_menu]
        var btn = e.target.closest('#plairsoft-nav-my-games, .plairsoft-my-games-link');
        if (!btn) return;
        e.preventDefault();

        // Close dropdown
        var dropdown = document.getElementById('plairsoft-nav-dropdown');
        if (dropdown) dropdown.classList.remove('plairsoft-nav__dropdown--open');
        var um = btn.closest('.plairsoft-um');
        if (um) um.classList.remove('plairsoft-um--open');

        // Show modal
        var modal = document.getElementById('plairsoft-games-modal');
        if (!modal) return;
        modal.style.display = 'flex';

        loadMyGames();
    });

    // Close modal on overlay click
    document.addEventListener('click', function (e) {
        if (e.target.id === 'plairsoft-games-modal') {
            e.target.style.display = 'none';
        }
    });

    // Close modal on Escape
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            var modal = document.getElementById('plairsoft-games-modal');
            if (modal) modal.style.display = 'none';
        }
    });

    function loadMyGames() {
        var list = document.getElementById('plairsoft-games-list');
        if (!list) return;

        list.innerHTML = '<div class="plairsoft-modal__loading">' + escHtml(tr('Cargando partidas...')) + '</div>';

        var data = new FormData();
        data.append('action', 'plairsoft_my_games');
        data.append('nonce', cfg.nonce || '');

        fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res.success) {
                    renderGames(list, res.data.games || [], res.data.waitlist || []);
                } else {
                    list.innerHTML = '<div class="plairsoft-modal__empty">' + escHtml(tr('No se pudieron cargar las partidas.')) + '</div>';
                }
            })
            .catch(function () {
                list.innerHTML = '<div class="plairsoft-modal__empty">' + escHtml(tr('Error de conexión.')) + '</div>';
            });
    }

    function renderGames(container, games, waitlist) {
        waitlist = waitlist || [];
        if (!games.length && !waitlist.length) {
            container.innerHTML = '<div class="plairsoft-modal__empty">' +
                '<svg class="plairsoft-modal__empty-icon" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/></svg>' +
                '<p>' + escHtml(tr('No estás inscrito en ninguna partida próxima.')) + '</p></div>';
            return;
        }

        var html = '';
        games.forEach(function (g) {
            // En la hora del campo, hecha en el servidor: nunca en la zona del navegador
            var w = g.when;
            var day = w ? w.day : '--';
            var month = w ? escHtml(w.monthShort || '') : '';
            var time = w ? w.time : '';
            var gameUrl = g.url || (cfg.gameUrl ? cfg.gameUrl + (cfg.gameUrl.indexOf('?') < 0 ? '?' : '&') + 'game_id=' + encodeURIComponent(g.id) : '#');

            html += '<a href="' + escHtml(gameUrl) + '" class="plairsoft-modal__game">' +
                '<div class="plairsoft-modal__game-date">' +
                '<span class="plairsoft-modal__game-day">' + day + '</span>' +
                '<span class="plairsoft-modal__game-month">' + month + '</span>' +
                '</div>' +
                '<div class="plairsoft-modal__game-info">' +
                '<div class="plairsoft-modal__game-name">' + escHtml(g.name || tr('Partida')) + '</div>' +
                '<div class="plairsoft-modal__game-meta">' + time + ' · ' + escHtml(playersOf(+g.playersCount || 0, +g.maxPlayers || 0)) + ' · ' + escHtml(money(g.price, g.currency)) + '</div>' +
                '</div></a>';
        });

        // Listas de espera: el puesto, o la plaza guardada y hasta cuándo (para pagarla o confirmarla en la ficha)
        if (waitlist.length) {
            html += '<div class="plairsoft-modal__section">' + escHtml(tr('En lista de espera')) + '</div>';
            waitlist.forEach(function (w) {
                var when = w.when;
                var status = w.heldUntil
                    ? '<strong class="plairsoft-modal__game-held">' + escHtml(tr('¡Tienes plaza!')) + '</strong> · ' + escHtml(fill(tr('hasta el %s'), [w.heldUntil]))
                    : escHtml(fill(tr('%s.º en la lista'), [w.position || '–']));
                html += '<a href="' + escHtml(w.url || '#') + '" class="plairsoft-modal__game plairsoft-modal__game--waitlist">' +
                    '<div class="plairsoft-modal__game-date">' +
                    '<span class="plairsoft-modal__game-day">' + (when ? when.day : '--') + '</span>' +
                    '<span class="plairsoft-modal__game-month">' + (when ? escHtml(when.monthShort || '') : '') + '</span>' +
                    '</div>' +
                    '<div class="plairsoft-modal__game-info">' +
                    '<div class="plairsoft-modal__game-name">' + escHtml(w.name || tr('Partida')) + '</div>' +
                    '<div class="plairsoft-modal__game-meta">' + (when ? when.time + ' · ' : '') + status + '</div>' +
                    '</div></a>';
            });
        }

        container.innerHTML = html;
    }

    // ── Header login (popup) ─────────────────────
    window.plairsoftHeaderLogin = function () {
        // En la ficha y el calendario, el mismo login que el de la inscripción
        if (typeof window.plairsoftOpenLogin === 'function') {
            window.plairsoftOpenLogin();
            return;
        }
        if (!cfg.loginUrl) return;
        var w = 500, h = 650;
        var popup = window.open(cfg.loginUrl, 'plairsoft_login',
            'width=' + w + ',height=' + h + ',left=' + ((screen.width - w) / 2) + ',top=' + ((screen.height - h) / 2) + ',toolbar=no,menubar=no,scrollbars=yes');
        if (!popup) window.location.href = cfg.loginUrl;
    };

    // ── Logout ───────────────────────────────────
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('#plairsoft-nav-logout');
        if (!btn) return;
        if (typeof window.plairsoftLogoutReal === 'function') {
            window.plairsoftLogoutReal();
            return;
        }
        var data = new FormData();
        data.append('action', 'plairsoft_logout');
        data.append('nonce', cfg.nonce || '');
        fetch(cfg.ajaxUrl, { method: 'POST', body: data, credentials: 'same-origin' })
            .then(function () { location.reload(); }, function () { location.reload(); });
    });

    // Aviso del callback en páginas sin ficha ni calendario (allí lo escucha plairsoft-public.js)
    window.addEventListener('message', function (event) {
        if (typeof window.plairsoftOpenLogin === 'function') return;
        if (event.origin !== window.location.origin || !event.data || event.data.type !== 'plairsoft_login_success') return;
        location.reload();
    });

    function escHtml(str) {
        return String(str == null ? '' : str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

})();
