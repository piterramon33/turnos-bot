# Bot de turnos — avance

Objetivo: bot de turnos para un centro de rehabilitación ficticio, probado desde un link. Terminado cuando pasan 30 casos de prueba y se reserva un turno desde un celular.

## Decisiones
- PHP 8.1+ sin dependencias, pensado para Hostinger. SQLite por defecto; MySQL cambiando `db_dsn`.
- Canal de la demo: chat web. El motor (`Bot`) no depende del canal.
- Gemini por REST (`generateContent`). El contenido del modelo se guarda y reenvía tal cual, como objeto, para conservar `thoughtSignature` (obligatoria en Gemini 3 y 4 con funciones) y que `{}` no se vuelva `[]`.
- Las respuestas de funciones van todas juntas en un turno `user`, en el mismo orden que las llamadas.
- 3/12: se suma Claude (Haiku 5.5) como proveedor con `app/Claude.php`, que traduce el formato Gemini al de Claude y viceversa; se elige con `proveedor` en la configuración. 19 pruebas (`php tests/prueba_claude.php`).
- La clave vive en `config.local.php` (fuera del repo, bloqueado por `.htaccess`) o en la variable `GEMINI_API_KEY`.
- Datos del centro en `app/centro.json`: cambiar ese archivo arma la demo de otro negocio.

## Partes
- [x] 1. Conexión con Gemini, bucle del bot, API del chat y diagnóstico. 39 pruebas (`php tests/prueba_parte1.php`). Verificado en Hostinger con clave real el 27/11: responde y completa la ida y vuelta de funciones con firma. **Problema abierto: latencia de 12 a 26 s por llamada con gemini-3.6-flash; elegir modelo y nivel con la tabla de velocidad de `diagnostico.php`.**
- [x] 2. Motor de agenda (`app/Agenda.php`) y sus 7 herramientas (`app/AgendaHerramientas.php`). 65 pruebas (`php tests/prueba_agenda.php`), incluida una de 6 reservas simultáneas. **Pendiente: probar conversaciones reales de reserva con el modelo.**
- [ ] 3. Chat web con aspecto de mensajería (hoy hay una versión mínima en `index.php`).
- [ ] 4. Panel de recepción: agenda en vivo, conversaciones, tomar el chat, turnos fuera de horario (el dato ya se guarda en `turnos.fuera_de_horario`).
- [ ] 5. Límites: sin consejo médico, urgencias, derivación, vuelta automática al bot.
- [ ] 6. 30 casos de prueba contra el modelo real y hoja de una página con costo mensual.

## Reglas de agenda (en código, no en el prompt)
- Casilleros de 15 minutos; las duraciones de los servicios son múltiplos de 15.
- Los turnos se encadenan desde el inicio de cada bloque y a continuación de lo ya reservado.
- No se ofrecen turnos a menos de 30 minutos ni a más de 60 días. Feriados cerrados.
- Clave primaria (profesional, inicio) en `ocupacion`: imposible duplicar un turno.
- Cada chat solo ve, cancela y cambia sus propios turnos; tope de 25 pendientes.
- Series: `proponer_serie` simula, `reservar_serie` reserva todas o ninguna.
- No se pide DNI: nombre y apellido, teléfono y cobertura.

## Fuera de alcance en esta versión
WhatsApp real, notas de voz, lectura de la orden médica por foto, pagos, Google Calendar.

## Anotado para después
- Cuando recepción toma la conversación, hoy el bot queda en silencio hasta la parte 4/5.
