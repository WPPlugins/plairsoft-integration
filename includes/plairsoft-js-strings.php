<?php
/**
 * Textos del JS público en el idioma de la web.
 *
 * La clave es el propio texto en español, el mismo que hay en el JS (`t('…')`, `tr('…')`), así que
 * el JS sigue funcionando sin estos datos o con una página cacheada de antes: sale el español. Solo
 * se mandan los que cambian, nada en una web en español. Un plural va como «singular|plural» con
 * sus dos formas. Si añades un texto al JS, añádelo aquí con la misma clave.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Diccionario de la ficha, el calendario y la ventana de reserva (`plairsoftPublic.i18n`). */
function plairsoft_js_strings_public(): array {
    return plairsoft_js_strings_changed([
        'Entrada' => __('Entrada', 'plairsoft-integration'),
        'Extras' => __('Extras', 'plairsoft-integration'),
        'Total' => __('Total', 'plairsoft-integration'),
        'Error de conexión.' => __('Error de conexión.', 'plairsoft-integration'),
        'Error al cargar datos.' => __('Error al cargar datos.', 'plairsoft-integration'),
        'Esta partida ya ha comenzado o ha pasado.' => __('Esta partida ya ha comenzado o ha pasado.', 'plairsoft-integration'),
        'La partida está completa. No quedan plazas.' => __('La partida está completa. No quedan plazas.', 'plairsoft-integration'),
        'No hay métodos de pago disponibles para esta partida.' => __('No hay métodos de pago disponibles para esta partida.', 'plairsoft-integration'),
        'Reservar plaza' => __('Reservar plaza', 'plairsoft-integration'),
        'Cargando...' => __('Cargando...', 'plairsoft-integration'),
        'Acceso' => __('Acceso', 'plairsoft-integration'),
        'Seguro' => __('Seguro', 'plairsoft-integration'),
        'Pago' => __('Pago', 'plairsoft-integration'),
        'Listo' => __('Listo', 'plairsoft-integration'),
        'Contraseña de partida' => __('Contraseña de partida', 'plairsoft-integration'),
        'Esta partida requiere contraseña para inscribirse.' => __('Esta partida requiere contraseña para inscribirse.', 'plairsoft-integration'),
        'Contraseña' => __('Contraseña', 'plairsoft-integration'),
        'Introduce la contraseña' => __('Introduce la contraseña', 'plairsoft-integration'),
        'Verificar y continuar' => __('Verificar y continuar', 'plairsoft-integration'),
        'Introduce la contraseña.' => __('Introduce la contraseña.', 'plairsoft-integration'),
        'Verificando...' => __('Verificando...', 'plairsoft-integration'),
        'La contraseña no es la de esta partida. Puede que la organización la haya cambiado: escríbela de nuevo.' => __('La contraseña no es la de esta partida. Puede que la organización la haya cambiado: escríbela de nuevo.', 'plairsoft-integration'),
        'Extras opcionales' => __('Extras opcionales', 'plairsoft-integration'),
        'Añade extras a tu reserva.' => __('Añade extras a tu reserva.', 'plairsoft-integration'),
        'Añade extras para cuando consigas plaza.' => __('Añade extras para cuando consigas plaza.', 'plairsoft-integration'),
        'No quedan unidades para esta partida' => __('No quedan unidades para esta partida', 'plairsoft-integration'),
        'Agotado' => __('Agotado', 'plairsoft-integration'),
        // 1.9.0: varias unidades de un extra y sus avisos
        /* translators: %s: nombre del extra */
        'Unidades de %s' => __('Unidades de %s', 'plairsoft-integration'),
        'Quitar una unidad' => __('Quitar una unidad', 'plairsoft-integration'),
        'Añadir una unidad' => __('Añadir una unidad', 'plairsoft-integration'),
        'Léelo antes de añadir este extra a tu reserva.' => __('Léelo antes de añadir este extra a tu reserva.', 'plairsoft-integration'),
        'Léelo antes de añadir este extra.' => __('Léelo antes de añadir este extra.', 'plairsoft-integration'),
        'Cancelar' => __('Cancelar', 'plairsoft-integration'),
        'Entendido, añadir' => __('Entendido, añadir', 'plairsoft-integration'),
        'Atrás' => __('Atrás', 'plairsoft-integration'),
        'Continuar' => __('Continuar', 'plairsoft-integration'),
        'Se ha agotado uno de los extras elegidos.' => __('Se ha agotado uno de los extras elegidos.', 'plairsoft-integration'),
        'Seguro obligatorio' => __('Seguro obligatorio', 'plairsoft-integration'),
        'Este campo requiere un seguro para participar.' => __('Este campo requiere un seguro para participar.', 'plairsoft-integration'),
        'DNI / NIE' => __('DNI / NIE', 'plairsoft-integration'),
        'Dirección' => __('Dirección', 'plairsoft-integration'),
        'Calle, número, ciudad' => __('Calle, número, ciudad', 'plairsoft-integration'),
        'Fecha de nacimiento' => __('Fecha de nacimiento', 'plairsoft-integration'),
        'Guardar datos para futuras partidas' => __('Guardar datos para futuras partidas', 'plairsoft-integration'),
        'Firma' => __('Firma', 'plairsoft-integration'),
        'Firma en el recuadro.' => __('Firma en el recuadro.', 'plairsoft-integration'),
        'Borrar firma' => __('Borrar firma', 'plairsoft-integration'),
        'Rellena todos los campos del seguro.' => __('Rellena todos los campos del seguro.', 'plairsoft-integration'),
        'Otro' => __('Otro', 'plairsoft-integration'),
        'Método de pago' => __('Método de pago', 'plairsoft-integration'),
        'No hay métodos de pago disponibles.' => __('No hay métodos de pago disponibles.', 'plairsoft-integration'),
        'Equipo' => __('Equipo', 'plairsoft-integration'),
        'Rol' => __('Rol', 'plairsoft-integration'),
        '(opcional)' => __('(opcional)', 'plairsoft-integration'),
        /* translators: %d: plazas máximas del rol */
        '(máx. %d)' => __('(máx. %d)', 'plairsoft-integration'),
        'Política de cancelación y reembolsos' => __('Política de cancelación y reembolsos', 'plairsoft-integration'),
        'Los reembolsos y cancelaciones en Plairsoft dependen de las políticas de cada campo y de la comisión de servicio de Plairsoft.' => __('Los reembolsos y cancelaciones en Plairsoft dependen de las políticas de cada campo y de la comisión de servicio de Plairsoft.', 'plairsoft-integration'),
        'Antes de reservar, revisa las condiciones establecidas por el campo.' => __('Antes de reservar, revisa las condiciones establecidas por el campo.', 'plairsoft-integration'),
        'Antes de apuntarte, revisa las condiciones establecidas por el campo.' => __('Antes de apuntarte, revisa las condiciones establecidas por el campo.', 'plairsoft-integration'),
        'Reservas con pago online' => __('Reservas con pago online', 'plairsoft-integration'),
        'Leer' => __('Leer', 'plairsoft-integration'),
        'Reservas con pago en el campo' => __('Reservas con pago en el campo', 'plairsoft-integration'),
        'Comisión de servicio de Plairsoft' => __('Comisión de servicio de Plairsoft', 'plairsoft-integration'),
        'Confirmar reserva' => __('Confirmar reserva', 'plairsoft-integration'),
        'Al pagar online con tarjeta, el importe se cobra en el momento de la reserva, antes de inscribirte.' => __('Al pagar online con tarjeta, el importe se cobra en el momento de la reserva, antes de inscribirte.', 'plairsoft-integration'),
        /* translators: 1: horas de antelación, 2: porcentaje que se devuelve */
        'Si cancelas con más de <strong>%1$d horas</strong> de antelación, recibirás un reembolso del <strong>%2$d%%</strong> del importe.' => __('Si cancelas con más de <strong>%1$d horas</strong> de antelación, recibirás un reembolso del <strong>%2$d%%</strong> del importe.', 'plairsoft-integration'),
        /* translators: %d: horas de antelación */
        'Si cancelas con menos de %d horas de antelación, no se realizará reembolso.' => __('Si cancelas con menos de %d horas de antelación, no se realizará reembolso.', 'plairsoft-integration'),
        'Si pagas en el campo (en efectivo o con tarjeta en el datáfono), no se realiza ningún cobro en el momento de la reserva.' => __('Si pagas en el campo (en efectivo o con tarjeta en el datáfono), no se realiza ningún cobro en el momento de la reserva.', 'plairsoft-integration'),
        'Deberás pagar directamente en el campo el día de la partida.' => __('Deberás pagar directamente en el campo el día de la partida.', 'plairsoft-integration'),
        'Si no te presentas sin cancelar previamente, el campo podrá aplicar sus propias políticas.' => __('Si no te presentas sin cancelar previamente, el campo podrá aplicar sus propias políticas.', 'plairsoft-integration'),
        'Plairsoft aplica una pequeña comisión de servicio en los pagos online.' => __('Plairsoft aplica una pequeña comisión de servicio en los pagos online.', 'plairsoft-integration'),
        'Esta comisión cubre los costes de procesamiento del pago, gestión de la reserva y soporte técnico.' => __('Esta comisión cubre los costes de procesamiento del pago, gestión de la reserva y soporte técnico.', 'plairsoft-integration'),
        'En los pagos en el campo (efectivo o datáfono) no se aplica comisión de servicio.' => __('En los pagos en el campo (efectivo o datáfono) no se aplica comisión de servicio.', 'plairsoft-integration'),
        'Información' => __('Información', 'plairsoft-integration'),
        'Selecciona un método de pago.' => __('Selecciona un método de pago.', 'plairsoft-integration'),
        'Reservando...' => __('Reservando...', 'plairsoft-integration'),
        'No se puede reservar.' => __('No se puede reservar.', 'plairsoft-integration'),
        'Error al reservar.' => __('Error al reservar.', 'plairsoft-integration'),
        'Tu navegador no deja guardar la reserva mientras pagas (¿ventana privada?). Prueba en una ventana normal o elige otro método de pago.' => __('Tu navegador no deja guardar la reserva mientras pagas (¿ventana privada?). Prueba en una ventana normal o elige otro método de pago.', 'plairsoft-integration'),
        'Se ha perdido la conexión antes de llegar al pago.' => __('Se ha perdido la conexión antes de llegar al pago.', 'plairsoft-integration'),
        'No se ha completado la reserva' => __('No se ha completado la reserva', 'plairsoft-integration'),
        'No se ha podido abrir el pago online.' => __('No se ha podido abrir el pago online.', 'plairsoft-integration'),
        'No se te ha cobrado nada y no te has inscrito.' => __('No se te ha cobrado nada y no te has inscrito.', 'plairsoft-integration'),
        'Volver al pago' => __('Volver al pago', 'plairsoft-integration'),
        'Completando tu inscripción…' => __('Completando tu inscripción…', 'plairsoft-integration'),
        'Se ha perdido la conexión.' => __('Se ha perdido la conexión.', 'plairsoft-integration'),
        '¡Reserva confirmada!' => __('¡Reserva confirmada!', 'plairsoft-integration'),
        'Has pagado y te has inscrito correctamente.' => __('Has pagado y te has inscrito correctamente.', 'plairsoft-integration'),
        'Recibirás un email de confirmación con los detalles de tu inscripción. ¡Nos vemos en el campo!' => __('Recibirás un email de confirmación con los detalles de tu inscripción. ¡Nos vemos en el campo!', 'plairsoft-integration'),
        'Pagado' => __('Pagado', 'plairsoft-integration'),
        'Cerrar' => __('Cerrar', 'plairsoft-integration'),
        'No te hemos inscrito' => __('No te hemos inscrito', 'plairsoft-integration'),
        'Has pagado, pero falta la inscripción' => __('Has pagado, pero falta la inscripción', 'plairsoft-integration'),
        'No se ha podido completar la inscripción.' => __('No se ha podido completar la inscripción.', 'plairsoft-integration'),
        'El cobro está hecho. Puedes reintentar sin que se te vuelva a cobrar; si no se puede, escribe al campo.' => __('El cobro está hecho. Puedes reintentar sin que se te vuelva a cobrar; si no se puede, escribe al campo.', 'plairsoft-integration'),
        'Reintentar inscripción' => __('Reintentar inscripción', 'plairsoft-integration'),
        'Pago cancelado' => __('Pago cancelado', 'plairsoft-integration'),
        'No se te ha cobrado nada y no se ha hecho la reserva.' => __('No se te ha cobrado nada y no se ha hecho la reserva.', 'plairsoft-integration'),
        'Tu pago está hecho' => __('Tu pago está hecho', 'plairsoft-integration'),
        'Inicia sesión y pulsa «Inscribirme» para completar la reserva. No se te volverá a cobrar.' => __('Inicia sesión y pulsa «Inscribirme» para completar la reserva. No se te volverá a cobrar.', 'plairsoft-integration'),
        'Pulsa «Inscribirme» y vuelve a elegir tus opciones para completar la reserva. No se te volverá a cobrar.' => __('Pulsa «Inscribirme» y vuelve a elegir tus opciones para completar la reserva. No se te volverá a cobrar.', 'plairsoft-integration'),
        'Te has inscrito correctamente.' => __('Te has inscrito correctamente.', 'plairsoft-integration'),
        /* translators: 1: porcentaje que se devuelve, 2: horas de antelación */
        'Política de reembolso: %1$d%% si cancelas con más de %2$dh de antelación.' => __('Política de reembolso: %1$d%% si cancelas con más de %2$dh de antelación.', 'plairsoft-integration'),
        '¿Seguro que quieres abandonar esta partida?' => __('¿Seguro que quieres abandonar esta partida?', 'plairsoft-integration'),
        'Error al abandonar.' => __('Error al abandonar.', 'plairsoft-integration'),
        'Las inscripciones online no están disponibles en esta web. Inscríbete desde la app de Plairsoft.' => __('Las inscripciones online no están disponibles en esta web. Inscríbete desde la app de Plairsoft.', 'plairsoft-integration'),
        'No se ha podido iniciar sesión. Inténtalo de nuevo.' => __('No se ha podido iniciar sesión. Inténtalo de nuevo.', 'plairsoft-integration'),
        'No se pudo abandonar la partida.' => __('No se pudo abandonar la partida.', 'plairsoft-integration'),
        /* translators: %d: unidades del extra */
        'Queda %d|Quedan %d' => [_n('Queda %d', 'Quedan %d', 1, 'plairsoft-integration'), _n('Queda %d', 'Quedan %d', 2, 'plairsoft-integration')],
        /* translators: %d: unidades del extra */
        '%d disponible|%d disponibles' => [_n('%d disponible', '%d disponibles', 1, 'plairsoft-integration'), _n('%d disponible', '%d disponibles', 2, 'plairsoft-integration')],
        // 1.6.0: precio por forma de pago y lista de espera
        'Socio del campo' => __('Socio del campo', 'plairsoft-integration'),
        'Pago anticipado' => __('Pago anticipado', 'plairsoft-integration'),
        'Oferta' => __('Oferta', 'plairsoft-integration'),
        'Lista de espera' => __('Lista de espera', 'plairsoft-integration'),
        'Ya estás inscrito en esta partida.' => __('Ya estás inscrito en esta partida.', 'plairsoft-integration'),
        'Esta partida no tiene lista de espera.' => __('Esta partida no tiene lista de espera.', 'plairsoft-integration'),
        'Ya estás en la lista de espera de esta partida.' => __('Ya estás en la lista de espera de esta partida.', 'plairsoft-integration'),
        'Ya hay sitio en la partida: inscríbete directamente.' => __('Ya hay sitio en la partida: inscríbete directamente.', 'plairsoft-integration'),
        'Inscribirme' => __('Inscribirme', 'plairsoft-integration'),
        'El campo ha cerrado la lista de espera: no admite a más gente.' => __('El campo ha cerrado la lista de espera: no admite a más gente.', 'plairsoft-integration'),
        'Las inscripciones de esta partida ya están cerradas.' => __('Las inscripciones de esta partida ya están cerradas.', 'plairsoft-integration'),
        'La partida se ha llenado. Si alguien se borra, la plaza pasa al primero de la lista de espera. Apuntarse es gratis.' => __('La partida se ha llenado. Si alguien se borra, la plaza pasa al primero de la lista de espera. Apuntarse es gratis.', 'plairsoft-integration'),
        'Apuntarme a la lista' => __('Apuntarme a la lista', 'plairsoft-integration'),
        'Cómo funciona' => __('Cómo funciona', 'plairsoft-integration'),
        'Resumen' => __('Resumen', 'plairsoft-integration'),
        /* translators: %d: horas */
        '%d h' => __('%d h', 'plairsoft-integration'),
        /* translators: %d: minutos */
        '%d min' => __('%d min', 'plairsoft-integration'),
        'Si alguien se borra, entras' => __('Si alguien se borra, entras', 'plairsoft-integration'),
        'Por turno de la lista. No hace falta estar pendiente del móvil.' => __('Por turno de la lista. No hace falta estar pendiente del móvil.', 'plairsoft-integration'),
        'Te apuntas gratis.' => __('Te apuntas gratis.', 'plairsoft-integration'),
        'Eliges extras y forma de pago. Ahora no pagas nada.' => __('Eliges extras y forma de pago. Ahora no pagas nada.', 'plairsoft-integration'),
        'Esperas tu turno.' => __('Esperas tu turno.', 'plairsoft-integration'),
        'Ves tu puesto en la ficha de la partida. Puedes salir cuando quieras.' => __('Ves tu puesto en la ficha de la partida. Puedes salir cuando quieras.', 'plairsoft-integration'),
        'Se libera una plaza.' => __('Se libera una plaza.', 'plairsoft-integration'),
        'Pasa al primero de la lista. Según cómo pagues:' => __('Pasa al primero de la lista. Según cómo pagues:', 'plairsoft-integration'),
        '<strong>En el campo:</strong> entras directo y pagas en el campo.' => __('<strong>En el campo:</strong> entras directo y pagas en el campo.', 'plairsoft-integration'),
        /* translators: 1: plazo para pagar (2 h), 2: plazo cerca del inicio (30 min) */
        '<strong>Online:</strong> tienes %1$s para pagar (%2$s si falta poco).' => __('<strong>Online:</strong> tienes %1$s para pagar (%2$s si falta poco).', 'plairsoft-integration'),
        /* translators: %s: hora a la que empieza a contar el plazo por la mañana (8:00) */
        'Si te toca de noche, tu plazo empieza a contar a las %s (si la partida no es antes).' => __('Si te toca de noche, tu plazo empieza a contar a las %s (si la partida no es antes).', 'plairsoft-integration'),
        /* translators: %d: personas en la lista de espera */
        '%d persona esperando|%d personas esperando' => [_n('%d persona esperando', '%d personas esperando', 1, 'plairsoft-integration'), _n('%d persona esperando', '%d personas esperando', 2, 'plairsoft-integration')],
        'Ahora no' => __('Ahora no', 'plairsoft-integration'),
        'Tu plaza en espera' => __('Tu plaza en espera', 'plairsoft-integration'),
        'Ahora pagas' => __('Ahora pagas', 'plairsoft-integration'),
        'Si consigues plaza' => __('Si consigues plaza', 'plairsoft-integration'),
        'Si te toca, pagas con' => __('Si te toca, pagas con', 'plairsoft-integration'),
        'Entras directo. Pagas en el campo.' => __('Entras directo. Pagas en el campo.', 'plairsoft-integration'),
        /* translators: %s: plazo para pagar (2 h) */
        '%s para pagar tras el aviso.' => __('%s para pagar tras el aviso.', 'plairsoft-integration'),
        'Entras directo. Pagas con tarjeta en el campo.' => __('Entras directo. Pagas con tarjeta en el campo.', 'plairsoft-integration'),
        '(completo)' => __('(completo)', 'plairsoft-integration'),
        /* translators: %d: huecos que quedan en el rol */
        '(queda %d)|(quedan %d)' => [_n('(queda %d)', '(quedan %d)', 1, 'plairsoft-integration'), _n('(queda %d)', '(quedan %d)', 2, 'plairsoft-integration')],
        'Fotos en el campo' => __('Fotos en el campo', 'plairsoft-integration'),
        'Aceptas que el campo pueda tomar y utilizar fotografías durante la partida. Para más información, pregunta directamente al campo.' => __('Aceptas que el campo pueda tomar y utilizar fotografías durante la partida. Para más información, pregunta directamente al campo.', 'plairsoft-integration'),
        'Apuntándote...' => __('Apuntándote...', 'plairsoft-integration'),
        'No te hemos podido apuntar a la lista de espera. Inténtalo de nuevo.' => __('No te hemos podido apuntar a la lista de espera. Inténtalo de nuevo.', 'plairsoft-integration'),
        'Estás en la lista de espera' => __('Estás en la lista de espera', 'plairsoft-integration'),
        'Vas en cabeza: la próxima plaza que se libere es tuya.' => __('Vas en cabeza: la próxima plaza que se libere es tuya.', 'plairsoft-integration'),
        /* translators: 1: puesto en la lista (3.º), 2: personas en la lista */
        'Tu puesto: %1$s de %2$s.' => __('Tu puesto: %1$s de %2$s.', 'plairsoft-integration'),
        'No te hemos cobrado nada.' => __('No te hemos cobrado nada.', 'plairsoft-integration'),
        'Te avisamos en la app de Plairsoft y lo verás aquí, en esta partida.' => __('Te avisamos en la app de Plairsoft y lo verás aquí, en esta partida.', 'plairsoft-integration'),
        '¡Estás dentro!' => __('¡Estás dentro!', 'plairsoft-integration'),
        'Se liberó una plaza y era tuya. Tu pago está hecho.' => __('Se liberó una plaza y era tuya. Tu pago está hecho.', 'plairsoft-integration'),
        'En unos minutos tendrás tu plaza: te avisaremos.' => __('En unos minutos tendrás tu plaza: te avisaremos.', 'plairsoft-integration'),
        'Abriendo el pago…' => __('Abriendo el pago…', 'plairsoft-integration'),
        'Confirmando…' => __('Confirmando…', 'plairsoft-integration'),
        'No se ha podido confirmar la plaza. Inténtalo de nuevo.' => __('No se ha podido confirmar la plaza. Inténtalo de nuevo.', 'plairsoft-integration'),
        'Se liberó una plaza y era tuya.' => __('Se liberó una plaza y era tuya.', 'plairsoft-integration'),
        /* translators: %s: importe con su divisa */
        'Pagas %s en el campo el día de la partida.' => __('Pagas %s en el campo el día de la partida.', 'plairsoft-integration'),
        'Ver la partida' => __('Ver la partida', 'plairsoft-integration'),
        '¿Salir de la lista de espera?' => __('¿Salir de la lista de espera?', 'plairsoft-integration'),
        'Saliendo…' => __('Saliendo…', 'plairsoft-integration'),
        'No se ha podido salir de la lista de espera. Inténtalo de nuevo.' => __('No se ha podido salir de la lista de espera. Inténtalo de nuevo.', 'plairsoft-integration'),
        'Se acabó el plazo' => __('Se acabó el plazo', 'plairsoft-integration'),
        /* translators: 1: horas, 2: minutos que quedan */
        'Quedan %1$d h %2$d min' => __('Quedan %1$d h %2$d min', 'plairsoft-integration'),
        /* translators: %d: minutos que quedan */
        'Quedan %d min' => __('Quedan %d min', 'plairsoft-integration'),
        'Queda menos de un minuto' => __('Queda menos de un minuto', 'plairsoft-integration'),
        // La casilla del permiso para pagar (un menor de un país que lo pide)
        'Antes de pagar' => __('Antes de pagar', 'plairsoft-integration'),
        'Marca esta casilla para pagar.' => __('Marca esta casilla para pagar.', 'plairsoft-integration'),
        'Ir al pago' => __('Ir al pago', 'plairsoft-integration'),
    ]);
}

/** Diccionario del menú de sesión de la cabecera (`plairsoftHeader.i18n`). */
function plairsoft_js_strings_header(): array {
    return plairsoft_js_strings_changed([
        'Cargando partidas...' => __('Cargando partidas...', 'plairsoft-integration'),
        'No se pudieron cargar las partidas.' => __('No se pudieron cargar las partidas.', 'plairsoft-integration'),
        'Error de conexión.' => __('Error de conexión.', 'plairsoft-integration'),
        'No estás inscrito en ninguna partida próxima.' => __('No estás inscrito en ninguna partida próxima.', 'plairsoft-integration'),
        'Partida' => __('Partida', 'plairsoft-integration'),
        /* translators: %1$d: jugadores inscritos, %2$d: plazas totales */
        '%1$d/%2$d jugador|%1$d/%2$d jugadores' => [_n('%1$d/%2$d jugador', '%1$d/%2$d jugadores', 1, 'plairsoft-integration'), _n('%1$d/%2$d jugador', '%1$d/%2$d jugadores', 2, 'plairsoft-integration')],
        // 1.6.0: «Mis partidas» con las listas de espera
        'En lista de espera' => __('En lista de espera', 'plairsoft-integration'),
        '¡Tienes plaza!' => __('¡Tienes plaza!', 'plairsoft-integration'),
        /* translators: %s: fecha y hora límite de la plaza guardada (sáb 10 oct, 18:30) */
        'hasta el %s' => __('hasta el %s', 'plairsoft-integration'),
        /* translators: %s: puesto en la lista de espera (3) */
        '%s.º en la lista' => __('%s.º en la lista', 'plairsoft-integration'),
    ]);
}

/** Solo lo traducido: en una web en español el diccionario va vacío. */
function plairsoft_js_strings_changed(array $strings): array {
    return array_filter($strings, static function ($value, $key) {
        return is_array($value) ? implode('|', $value) !== $key : $value !== $key;
    }, ARRAY_FILTER_USE_BOTH);
}
