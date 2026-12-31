<?php
// Pruebas del pase a recepción por plan: php tests/prueba_derivacion.php
// Compara el plan Centro (opción ausente o true) con el plan Consultorio ("derivacion_recepcion": false).
// No usa red ni gasta cupo.
declare(strict_types=1);

$raiz = dirname(__DIR__);
$dbArchivo = sys_get_temp_dir() . '/turnos_derivacion_' . getmypid() . '.sqlite';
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

$original = Prompt::centro();
/** Arranca el bot como si centro.json tuviera esta opción (null = sin la opción). */
$plan = static function (?bool $deriva, array $cambios = []) use ($original): void {
    $centro = array_merge($original, $cambios);
    unset($centro['derivacion_recepcion']);
    if ($deriva !== null) {
        $centro['derivacion_recepcion'] = $deriva;
    }
    (new ReflectionProperty(Prompt::class, 'centro'))->setValue(null, $centro);
    (new ReflectionProperty(Agenda::class, 'instancia'))->setValue(null, null);
    (new ReflectionProperty(Herramientas::class, 'registro'))->setValue(null, []);
    Herramientas::cargarBase();
    AgendaHerramientas::registrar();
};
$herramientas = static fn (): array => array_column(Herramientas::declaraciones(), 'name');

$sig = 800_000_000 + getmypid() * 1000;
$usados = [];
register_shutdown_function(static function () use ($dbArchivo, $raiz, &$usados): void {
    foreach (array_merge(glob($dbArchivo . '*'), array_map(static fn (int $c): string => "$raiz/data/respaldo/$c.json", $usados)) as $f) {
        @unlink($f);
    }
});
$charla = static function (string ...$mensajes) use (&$sig, &$usados): string {
    $usados[] = $c = ++$sig;
    $r = '';
    foreach ($mensajes as $m) {
        $r = Respaldo::responder($c, $m);
    }
    return $r;
};

$db = Db::pdo();
$bot = new Bot(new Claude('sin-uso', 'claude-haiku-5-5', 'http://127.0.0.1:1'), $db);
$conv = $bot->crearConversacion();
$db->prepare("UPDATE conversaciones SET estado = 'humano' WHERE id = ?")->execute([$conv['id']]);

echo "Plan Centro\n";
foreach (['sin la opción' => null, 'con la opción en true' => true] as $caso => $valor) {
    $plan($valor);
    $s = Prompt::sistema();
    comprobar("$caso: tiene la herramienta", in_array('derivar_a_recepcion', $herramientas(), true), $herramientas());
    comprobar("$caso: las instrucciones la usan", str_contains($s, 'ofrecé pasar la consulta a recepción.') && str_contains($s, 'usá derivar_a_recepcion.'));
    comprobar("$caso: el chat tomado por recepción sigue así", $bot->conversacion($conv['token'])['estado'] === 'humano');
    $r = $charla('quiero hablar con una persona');
    comprobar("$caso: sin IA, ofrece recepción", str_contains($r, 'te paso con recepción'), $r);
}

echo "Plan Consultorio\n";
$plan(false);
$s = Prompt::sistema();
$tel = $original['telefono_recepcion'];
comprobar('no tiene la herramienta y conserva las siete de agenda', !in_array('derivar_a_recepcion', $herramientas(), true) && count($herramientas()) === 7, $herramientas());
comprobar('si el modelo la pide igual, da error', isset(Herramientas::ejecutar('derivar_a_recepcion', ['motivo' => 'x'], ['conversacion_id' => $conv['id']])['error']));
comprobar('las instrucciones no nombran la herramienta ni la opción', !str_contains($s, 'derivar_a_recepcion') && !str_contains($s, 'derivacion_recepcion'));
comprobar('las instrucciones no ofrecen pasar la consulta', !str_contains($s, 'pasar la consulta a recepción'));
comprobar('las instrucciones dan el teléfono', substr_count($s, 'sugerí llamar al ' . $tel) === 2);
comprobar('un chat que tenía recepción vuelve al bot', $bot->conversacion($conv['token'])['estado'] === 'bot');
foreach (['quiero hablar con una persona', 'quiero hablar con recepción', 'tengo un reclamo'] as $frase) {
    $r = $charla($frase);
    comprobar("sin IA, \"$frase\": da el teléfono y no promete el pase", str_contains($r, $tel) && str_contains($r, 'no puedo pasarte') && !str_contains($r, 'te paso'), $r);
}
$r = $charla('Quiero un turno de kinesiología a la tarde', 'quiero hablar con una persona', '2');
comprobar('preguntar por una persona no corta la reserva', str_starts_with($r, 'Perfecto, '), $r);
$r = $charla('Quiero un turno de kinesiología a la tarde', 'quiero hablar con una persona');
comprobar('"una persona" no elige la opción 1', str_contains($r, 'no puedo pasarte') && !str_contains($r, 'Perfecto'), $r);
$r = $charla('Quiero un turno de kinesiología a la tarde', '2', 'quiero hablar con una persona', 'Ana Pérez');
comprobar('tampoco se toma como nombre del paciente', str_starts_with($r, 'Gracias, Ana.'), $r);
$plan(false, ['es_demo' => false]);
$r = $charla('quiero hablar con una persona');
comprobar('en un cliente real no dice "número de ejemplo"', str_contains($r, $tel) && !str_contains($r, 'ejemplo') && !str_contains($r, 'demo'), $r);

echo "Revisión de centro.json\n";
$problemas = static fn (array $cambios): array => Agenda::problemasDeConfiguracion(array_merge($original, $cambios));
comprobar('acepta true y false', $problemas(['derivacion_recepcion' => true]) === [] && $problemas(['derivacion_recepcion' => false]) === []);
comprobar('avisa si la opción está entre comillas', count($problemas(['derivacion_recepcion' => 'false'])) === 1);
comprobar('avisa si falta el teléfono', count($problemas(['telefono_recepcion' => ''])) === 1);

echo "\n$ok correctas, $mal fallidas\n";
exit($mal === 0 ? 0 : 1);
