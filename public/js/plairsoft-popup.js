/* Ventana emergente del login: avisa a la web que la abrió y se cierra, o vuelve a la página de origen. */
(function () {
    var data = window.plairsoftPopup || {};
    if (window.opener && !window.opener.closed) {
        try { window.opener.postMessage(data.message, data.origin); } catch (e) {}
        setTimeout(function () { window.close(); }, 200);
    } else if (data.return) {
        window.location.replace(data.return);
    }
})();
