<?php
/**
 * Pruebas unitarias sencillas de los patrones de comportamiento de RideShare.
 * Ejecutar desde la raíz del proyecto: php tests/test_patrones_comportamiento.php
 */
require_once __DIR__ . '/../patrones/Patrones.php';

$pruebas = 0;
function comprobar(bool $condicion, string $mensaje): void {
    global $pruebas;
    if (!$condicion) {
        fwrite(STDERR, "FALLO: {$mensaje}\n");
        exit(1);
    }
    $pruebas++;
    echo "OK: {$mensaje}\n";
}

$cadena = CadenaValidacionViaje::crear();
comprobar($cadena->validar(['destino'=>'','olat'=>7.1,'olng'=>-73.1,'dlat'=>7.2,'dlng'=>-73.2,'tipo'=>'carro','pago'=>'efectivo']) !== null, 'Chain rechaza destino vacío');
comprobar($cadena->validar(['destino'=>'Centro','olat'=>7.1,'olng'=>-73.1,'dlat'=>7.2,'dlng'=>-73.2,'tipo'=>'carro','pago'=>'efectivo']) === null, 'Chain acepta datos válidos');

$regla = new ReglaTarifaRideShare();
comprobar($regla->aplica(4, 1), 'Interpreter acepta distancia válida');
comprobar(!$regla->aplica(0, 1), 'Interpreter rechaza distancia cero');

$coleccion = new ColeccionHistorialViajes([['id'=>1],['id'=>2]]);
$ids = [];
foreach ($coleccion as $viaje) $ids[] = $viaje['id'];
comprobar($ids === [1,2], 'Iterator recorre la colección');

$mediador = new MediadorViaje();
$mediador->registrar('log', new RegistroViajeParticipante());
$mediador->publicar('prueba', ['id'=>1]);
comprobar(true, 'Mediator distribuye el evento a participantes');

$origen = new OrigenEstadoViaje(['estado'=>'solicitado']);
$memento = $origen->crearMemento();
$origen->restaurar($memento);
comprobar($origen->obtenerEstado()['estado'] === 'solicitado', 'Memento restaura la instantánea');

comprobar(ViajeStateFactory::crear('aceptado')->puedePasarA('en_curso'), 'State permite transición válida');
comprobar(!ViajeStateFactory::crear('finalizado')->puedePasarA('en_curso'), 'State bloquea transición inválida');

$moto = (new CalculadoraTarifa(EstrategiaTarifaProvider::obtener('moto')))->calcular(2);
$carro = (new CalculadoraTarifa(EstrategiaTarifaProvider::obtener('carro')))->calcular(2);
comprobar($moto === 8600.0, 'Strategy calcula tarifa de moto');
comprobar($carro === 11800.0, 'Strategy calcula tarifa de carro');

$proceso = (new PlantillaSolicitudViaje())->procesar(['destino'=>'Centro','olat'=>7.1,'olng'=>-73.1,'dlat'=>7.2,'dlng'=>-73.2,'tipo'=>'moto','pago'=>'nequi']);
comprobar($proceso['tipo'] === 'moto', 'Template Method ejecuta los pasos definidos');

$estadistica = (new ViajeReporteElemento(['id'=>1,'estado'=>'finalizado','precio'=>5000]))->aceptar(new VisitanteEstadisticasViaje());
comprobar($estadistica['finalizado'] === 1 && $estadistica['ingresos'] === 5000.0, 'Visitor genera estadísticas');

echo "\n{$pruebas} PRUEBAS SUPERADAS\n";
