# Bot de turnos (demo)

Asistente de turnos por chat para un centro de rehabilitación. PHP 8.1+, sin dependencias. Usa la API de Gemini.

## Instalación en Hostinger
1. Creá una clave en Google AI Studio (aistudio.google.com → Get API key).
2. En hPanel → Administrador de archivos, subí la carpeta `turnos-bot` dentro de `public_html` de un dominio o subdominio. Revisá que se haya subido también `.htaccess` (es un archivo oculto).
3. Copiá `config.local.example.php` como `config.local.php` y completá `gemini_api_key` y `diag_token`.
4. Abrí `https://TU-DOMINIO/turnos-bot/diagnostico.php?t=TU_TOKEN`. Tiene que quedar todo en verde.
5. El chat está en `https://TU-DOMINIO/turnos-bot/`.

## Actualizar a una versión nueva
1. Renombrá la carpeta `turnos-bot` del servidor a `turnos-bot-viejo`.
2. Subí el zip nuevo al mismo lugar y extraelo.
3. Mové `turnos-bot-viejo/config.local.php` a la carpeta nueva y borrá la vieja.

## Cambiar de negocio
Editá `app/centro.json`: nombre, servicios (duraciones múltiplo de 15 minutos), profesionales con su agenda, horario de recepción, feriados, obras sociales y políticas. El diagnóstico avisa si quedó algo mal armado.

## Pruebas
`php tests/prueba_parte1.php` y `php tests/prueba_agenda.php` corren sin gastar cupo: usan un Gemini de mentira y un reloj fijo.

## Datos
Con la clave del nivel gratuito, Google puede usar lo que se envía para mejorar sus productos. Sirve para la demo con datos ficticios; con pacientes reales va el nivel pago.
