<?php
// Pruebas del modo de respaldo (sin IA): php tests/prueba_respaldo.php
// Usa un reloj fijo (viernes 25/12/2026 16:00, feriado) y una base temporal.
declare(strict_types=1);

$raiz = dirname(__DIR__);
$dbArchivo = sys_get_temp_dir() . '/turnos_respaldo_' . getmypid() . '.sqlite';
putenv('BOT_DB_DSN=sqlite:' . $dbArchivo);
require $raiz . '/app/bootstrap.php';

$ok = 0;
$mal = 0;
function comprobar(string $nombre, bool $condicion, mixed $detalle = ''): void
{
    global $ok, $mal;
    $condicion ? $ok++ : $mal++;
    $extra = $condicion || $detalle === '' ? '' : '  → ' . (is_string($detalle) ? $detalle : json_encode($detalle, JSON_UNESCAPED_UNICODE));
    echo ($condicion ? '  ok   ' : '  FALLA ') . $nombre . $extra . "\n";
}

$agenda = new Agenda(Db::pdo(), Prompt::centro(), static fn (): DateTimeImmutable => new DateTimeImmutable('2026-12-25 16:00'));
(new ReflectionProperty(Agenda::class, 'instancia'))->setValue(null, $agenda);

// Números de conversación altos y propios de este proceso: no pisan estados reales de data/respaldo/.
$sig = 900_000_000 + getmypid() * 1000;
$usados = [];
register_shutdown_function(static function () use ($dbArchivo, $raiz, &$usados): void {
    foreach (array_merge(glob($dbArchivo . '*'), array_map(static fn (int $c): string => "$raiz/data/respaldo/$c.json", $usados)) as $f) {
        @unlink($f);
    }
});
/** Conversación nueva: manda los mensajes en orden y devuelve la última respuesta. */
$charla = static function (string ...$mensajes) use (&$sig, &$usados): string {
    $usados[] = $c = ++$sig;
    $r = '';
    foreach ($mensajes as $m) {
        $r = Respaldo::responder($c, $m);
    }
    return $r;
};
$elige = static fn (string $r, string $cuando): bool => str_starts_with($r, 'Perfecto, ' . $cuando . ' con ');
$lista = static fn (string $r): bool => str_contains($r, 'tengo estos horarios:');

// Ofrece: 1) lunes 28 14:00  2) lunes 28 14:45  3) martes 29 14:00  4) martes 29 14:45
$pedido = 'Quiero un turno de kinesiología a la tarde';
$oferta = $charla($pedido);
comprobar('la oferta de base es la esperada', str_contains($oferta, '2. Lunes 28/12 a las 14:45') && str_contains($oferta, '4. Martes 29/12 a las 14:45'), $oferta);

echo "Elegir escribiendo día y hora\n";
foreach ([
    'el martes 29 a las 14:45' => 'martes 29/12 a las 14:45',
    'el lunes a las 14:45' => 'lunes 28/12 a las 14:45',
    'El martes a las 14.45 👍' => 'martes 29/12 a las 14:45',
    'martes 14:45' => 'martes 29/12 a las 14:45',
    '29/12 a las 14:45' => 'martes 29/12 a las 14:45',
    'el 28 a las 14 hs' => 'lunes 28/12 a las 14:00',
    'el martes a las 2 de la tarde' => 'martes 29/12 a las 14:00',
    'el lunes a las 3 menos cuarto' => 'lunes 28/12 a las 14:45',
    'el turno del martes a las 14:45' => 'martes 29/12 a las 14:45',
    'el martes a las 14:45 con Ortiz' => 'martes 29/12 a las 14:45',
    'el lunes, el segundo' => 'lunes 28/12 a las 14:45',
] as $frase => $cuando) {
    $r = $charla($pedido, $frase);
    comprobar($frase, $elige($r, $cuando), $r);
}

echo "Elegir con el número o la palabra\n";
foreach (['2' => 'lunes 28/12 a las 14:45', 'la 3' => 'martes 29/12 a las 14:00', 'el primero' => 'lunes 28/12 a las 14:00', 'el último' => 'martes 29/12 a las 14:45', 'opción 4' => 'martes 29/12 a las 14:45'] as $frase => $cuando) {
    $r = $charla($pedido, (string) $frase);
    comprobar((string) $frase, $elige($r, $cuando), $r);
}

echo "No elegir de más\n";
$r = $charla($pedido, 'el martes');
comprobar('"el martes" con dos horarios: muestra los del martes', $lista($r) && str_contains($r, '1. Martes 29/12 a las 14:00'), $r);
$r = $charla($pedido, 'a las 14:45');
comprobar('"a las 14:45" en dos días: pregunta', !str_starts_with($r, 'Perfecto'), $r);
$r = $charla($pedido, 'a las 3');
comprobar('"a las 3" no es la opción 3', !str_starts_with($r, 'Perfecto'), $r);
$r = $charla($pedido, 'el lunes 4');
comprobar('"el lunes 4" no es la opción 4 ni el lunes 28', $lista($r) && str_contains($r, '1. Lunes 4/1'), $r);
$r = $charla($pedido, 'el miércoles');
comprobar('"el miércoles" no elige otro día', $lista($r) && str_contains($r, '1. Miércoles 30/12'), $r);
$r = $charla($pedido, 'otro día');
comprobar('"otro día" sigue mostrando los siguientes', $lista($r) && str_contains($r, '1. Miércoles 30/12'), $r);
$r = $charla($pedido, 'por la mañana');
comprobar('"por la mañana" cambia la franja', $lista($r) && str_contains($r, 'a las 8:00'), $r);

foreach (['el lunes no puedo, el martes a las 14:45', 'lunes o martes a las 14:45', 'el martes a las 14:45 no puedo', 'el martes de la semana que viene a las 14:45', 'el martes 5 a las 23:00', 'qué obras sociales aceptan?', '99', 'a las 25:80'] as $frase) {
    $r = $charla($pedido, $frase);
    comprobar($frase, !str_starts_with($r, 'Perfecto'), $r);
}

echo "Pedir un horario que no estaba en la lista\n";
$r = $charla($pedido, 'el jueves a las 16:15');
comprobar('libre: lo toma', $elige($r, 'jueves 31/12 a las 16:15'), $r);
$r = $charla($pedido, 'el 31 a las 14');
comprobar('"el 31 a las 14" es el día 31', $elige($r, 'jueves 31/12 a las 14:00'), $r);
$r = $charla($pedido, 'mañana a las 9:45');
comprobar('"mañana a las 9:45" es el sábado, no la franja', $elige($r, 'sábado 26/12 a las 9:45'), $r);
$r = $charla($pedido, 'mañana a las 10');
comprobar('"mañana a las 10" no existe: ofrece los del sábado', $lista($r) && str_contains($r, '1. Sábado 26/12'), $r);
$r = $charla($pedido, 'el jueves a las 16:00');
comprobar('no existe: ofrece los más cercanos', $lista($r) && str_contains($r, '15:30') && str_contains($r, '16:15'), $r);

echo "Cambiar un turno\n";
$reserva = [$pedido, '2', 'Ana Pérez', '261 555 0101', 'OSDE', 'sí'];
$r = $charla(...$reserva);
comprobar('reserva completa', str_contains($r, '¡Listo! Te reservé') && str_contains($r, 'lunes 28/12 a las 14:45'), $r);
$r = $charla(...[...$reserva, 'quiero cambiar el turno', 'el martes a las 14:45']);
comprobar('elige el horario nuevo por día y hora', str_contains($r, 'al martes 29/12 a las 14:45') && str_contains($r, '¿Lo confirmo?'), $r);
$r = $charla(...[...$reserva, 'quiero cambiar el turno', 'el turno del martes a las 14:45']);
comprobar('decir "turno" al elegir no empieza una reserva nueva', str_contains($r, 'al martes 29/12 a las 14:45') && str_contains($r, '¿Lo confirmo?'), $r);

echo "\n$ok correctas, $mal fallidas\n";
exit($mal === 0 ? 0 : 1);
