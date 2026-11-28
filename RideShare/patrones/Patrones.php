<?php
/* Patrones GoF aplicados a RideShare. */

// 1. Abstract Factory
// Crea familias de objetos relacionados (vehículo + configuración) sin que
// el registro tenga que conocer las clases concretas.
interface VehiculoProducto {
    public function obtenerDatos(): array;
}

interface ConfiguracionVehiculoProducto {
    public function obtenerDatos(): array;
}

interface VehiculoAbstractFactory {
    public function crearVehiculo(array $datos): VehiculoProducto;
    public function crearConfiguracion(array $datos): ConfiguracionVehiculoProducto;
}

class MotoProducto implements VehiculoProducto {
    public function __construct(private array $datos) {
        $this->datos['tipo_vehiculo'] = 'moto';
    }
    public function obtenerDatos(): array { return $this->datos; }
}

class CarroProducto implements VehiculoProducto {
    public function __construct(private array $datos) {
        $this->datos['tipo_vehiculo'] = 'carro';
    }
    public function obtenerDatos(): array { return $this->datos; }
}

class MotoConfiguracion implements ConfiguracionVehiculoProducto {
    public function __construct(private array $datos) {}
    public function obtenerDatos(): array {
        return [
            'tipo_vehiculo' => 'moto',
            'placa' => $this->datos['placa'] ?? null,
            'color_vehiculo' => $this->datos['color_vehiculo'] ?? null
        ];
    }
}

class CarroConfiguracion implements ConfiguracionVehiculoProducto {
    public function __construct(private array $datos) {}
    public function obtenerDatos(): array {
        return [
            'tipo_vehiculo' => 'carro',
            'placa' => $this->datos['placa'] ?? null,
            'color_vehiculo' => $this->datos['color_vehiculo'] ?? null
        ];
    }
}

class MotoAbstractFactory implements VehiculoAbstractFactory {
    public function crearVehiculo(array $datos): VehiculoProducto {
        return new MotoProducto($datos);
    }
    public function crearConfiguracion(array $datos): ConfiguracionVehiculoProducto {
        return new MotoConfiguracion($datos);
    }
}

class CarroAbstractFactory implements VehiculoAbstractFactory {
    public function crearVehiculo(array $datos): VehiculoProducto {
        return new CarroProducto($datos);
    }
    public function crearConfiguracion(array $datos): ConfiguracionVehiculoProducto {
        return new CarroConfiguracion($datos);
    }
}

class VehiculoFactoryProvider {
    public static function obtener(string $tipo): VehiculoAbstractFactory {
        return match ($tipo) {
            'moto' => new MotoAbstractFactory(),
            'carro' => new CarroAbstractFactory(),
            default => throw new InvalidArgumentException('Tipo de vehículo no válido.')
        };
    }
}


// 2. Factory Method
// Producto: define lo que todos los perfiles creados por la fábrica deben entregar.
interface UsuarioProducto {
    public function obtenerDatos(): array;
}

// Productos concretos.
class Pasajero implements UsuarioProducto {
    public function __construct(private array $datos) {
        $this->datos['rol'] = 'pasajero';
        $this->datos['tipo_vehiculo'] = null;
        $this->datos['placa'] = null;
        $this->datos['color_vehiculo'] = null;
    }

    public function obtenerDatos(): array {
        return $this->datos;
    }
}

class Conductor implements UsuarioProducto {
    public function __construct(private array $datos) {
        $this->datos['rol'] = 'conductor';
    }

    public function obtenerDatos(): array {
        return $this->datos;
    }
}

// Creador: contiene la lógica común y delega la creación concreta.
abstract class UsuarioFactory {
    // Factory Method.
    abstract public function crearUsuario(array $datos): UsuarioProducto;

    public function prepararRegistro(array $datos): array {
        $usuario = $this->crearUsuario($datos);
        return $usuario->obtenerDatos();
    }

    // Alias para mantener compatible el código existente del proyecto.
    public function crear(array $datos): array {
        return $this->prepararRegistro($datos);
    }
}

// Creadores concretos.
class PasajeroFactory extends UsuarioFactory {
    public function crearUsuario(array $datos): UsuarioProducto {
        return new Pasajero($datos);
    }
}

class ConductorFactory extends UsuarioFactory {
    public function crearUsuario(array $datos): UsuarioProducto {
        return new Conductor($datos);
    }
}

// 3. Builder
class UsuarioBuilder {
    private array $d=[];
    public function nombre($v): self {$this->d['nombre']=$v; return $this;}
    public function apellido($v): self {$this->d['apellido']=$v; return $this;}
    public function correo($v): self {$this->d['correo']=$v; return $this;}
    public function telefono($v): self {$this->d['telefono']=$v; return $this;}
    public function password($v): self {$this->d['password']=$v; return $this;}
    public function tipoVehiculo($v): self {$this->d['tipo_vehiculo']=$v; return $this;}
    public function placa($v): self {$this->d['placa']=$v; return $this;}
    public function colorVehiculo($v): self {$this->d['color_vehiculo']=$v; return $this;}
    public function construir(): array { return $this->d; }
}

// 4. Prototype
class PerfilUsuario implements Stringable {
    public function __construct(public array $datos) {}
    public function __clone() {
        $this->datos = array_merge([], $this->datos);
    }
    public function clonar(): self {
        return clone $this;
    }
    public function __toString(): string {
        return $this->datos['correo'] ?? '';
    }
}

// 5. Adapter
interface ServicioCorreo { public function enviarCodigo(string $destino,string $nombre,string $codigo): void; }
class SMTPAdapter implements ServicioCorreo {
    public function enviarCodigo(string $destino,string $nombre,string $codigo): void { enviarCodigoPorCorreo($destino,$nombre,$codigo); }
}

// 6. Facade
class AutenticacionFacade {
    public function __construct(private mysqli $db) {}
    public function iniciarSesion(string $correo,string $password): ?array {
        $stmt=$this->db->prepare("SELECT id,nombre,apellido,correo,password,rol FROM usuarios WHERE correo=? AND estado='activo' LIMIT 1");
        $stmt->bind_param('s',$correo); $stmt->execute(); $u=$stmt->get_result()->fetch_assoc();
        return ($u && password_verify($password,$u['password'])) ? $u : null;
    }
}

// 7. Proxy
interface Panel { public function permitir(): bool; }
class PanelReal implements Panel { public function permitir(): bool { return true; } }
class PanelSeguroProxy implements Panel {
    public function __construct(private Panel $real) {}
    public function permitir(): bool { return isset($_SESSION['usuario_id']) && $this->real->permitir(); }
}

// 8. Strategy
interface TarifaStrategy { public function calcular(float $km): float; }
class TarifaMoto implements TarifaStrategy { public function calcular(float $km): float { return 3000 + ($km*900); } }
class TarifaCarro implements TarifaStrategy { public function calcular(float $km): float { return 4000 + ($km*1300); } }
class CalculadoraTarifa { public function __construct(private TarifaStrategy $s) {} public function calcular(float $km): float { return $this->s->calcular($km); } }

// 9. Observer
interface Observer { public function actualizar(string $evento,array $datos=[]): void; }
class EventoRecuperacion {
    private array $observadores=[];
    public function suscribir(Observer $o): void {$this->observadores[]= $o;}
    public function notificar(string $evento,array $datos=[]): void { foreach($this->observadores as $o) $o->actualizar($evento,$datos); }
}
class RegistroEventoObserver implements Observer {
    public function actualizar(string $evento,array $datos=[]): void { error_log('[RideShare] '.$evento); }
}

// 10. State
interface CuentaState { public function nombre(): string; public function permiteAcceso(): bool; }
class CuentaActiva implements CuentaState { public function nombre(): string{return 'activo';} public function permiteAcceso(): bool{return true;} }
class CuentaInactiva implements CuentaState { public function nombre(): string{return 'inactivo';} public function permiteAcceso(): bool{return false;} }

// 11. Command
interface Command { public function ejecutar(): void; }
class CrearSesionCommand implements Command {
    public function __construct(private array $u) {}
    public function ejecutar(): void { session_regenerate_id(true); foreach(['id'=>'usuario_id','nombre'=>'nombre','apellido'=>'apellido','correo'=>'correo','rol'=>'rol'] as $origen=>$destino) $_SESSION[$destino]=$this->u[$origen]; }
}

// 12. Decorator
interface DescripcionViaje { public function descripcion(): string; public function costoExtra(): float; }
class ViajeBasico implements DescripcionViaje { public function descripcion(): string{return 'Viaje básico';} public function costoExtra(): float{return 0;} }
abstract class ViajeDecorator implements DescripcionViaje { public function __construct(protected DescripcionViaje $viaje){} }
class EquipajeDecorator extends ViajeDecorator { public function descripcion(): string{return $this->viaje->descripcion().' + equipaje';} public function costoExtra(): float{return $this->viaje->costoExtra()+1000;} }


// 13. Bridge: separa los datos de un viaje de la forma en que se presenta.
interface FormatoResumenViaje {
    public function formatear(array $datos): string;
}
class ResumenViajeTexto implements FormatoResumenViaje {
    public function formatear(array $datos): string {
        return 'Viaje de ' . ($datos['origen'] ?? 'origen no definido')
            . ' a ' . ($datos['destino'] ?? 'destino no definido')
            . ' (' . ($datos['tipo_vehiculo'] ?? 'vehículo no definido') . ')';
    }
}
class ViajeConResumen {
    public function __construct(private array $datos, private FormatoResumenViaje $formato) {}
    public function resumen(): string { return $this->formato->formatear($this->datos); }
}

// 14. Composite: permite agrupar componentes que forman parte de un viaje.
interface ComponenteViaje {
    public function describir(): string;
}
class ElementoViaje implements ComponenteViaje {
    public function __construct(private string $nombre) {}
    public function describir(): string { return $this->nombre; }
}
class GrupoComponentesViaje implements ComponenteViaje {
    private array $componentes = [];
    public function agregar(ComponenteViaje $componente): void { $this->componentes[] = $componente; }
    public function describir(): string {
        return implode(' + ', array_map(
            static fn(ComponenteViaje $componente): string => $componente->describir(),
            $this->componentes
        ));
    }
}

// 15. Flyweight: comparte objetos de catálogo con características repetidas.
final class TipoVehiculoCompartido {
    public function __construct(
        public readonly string $tipo,
        public readonly string $etiqueta,
        public readonly int $tarifaBase
    ) {}
}
class TipoVehiculoFactory {
    private static array $tipos = [];
    public static function obtener(string $tipo): TipoVehiculoCompartido {
        $tipo = strtolower(trim($tipo));
        if (!isset(self::$tipos[$tipo])) {
            $catalogo = [
                'moto' => ['Moto', 3000],
                'carro' => ['Carro', 4000],
            ];
            if (!isset($catalogo[$tipo])) {
                throw new InvalidArgumentException('Tipo de vehículo no válido.');
            }
            self::$tipos[$tipo] = new TipoVehiculoCompartido($tipo, $catalogo[$tipo][0], $catalogo[$tipo][1]);
        }
        return self::$tipos[$tipo];
    }
}


// ================================================================
// PATRONES DE COMPORTAMIENTO (GoF) - módulo RideShare
// ================================================================

// Chain of Responsibility: validaciones encadenadas para solicitudes.
interface ValidadorSolicitud {
    public function establecerSiguiente(?ValidadorSolicitud $siguiente): ValidadorSolicitud;
    public function validar(array $datos): ?string;
}
abstract class ValidadorSolicitudBase implements ValidadorSolicitud {
    protected ?ValidadorSolicitud $siguiente = null;
    public function establecerSiguiente(?ValidadorSolicitud $siguiente): ValidadorSolicitud {
        $this->siguiente = $siguiente; return $siguiente ?? $this;
    }
    public function validar(array $datos): ?string {
        return $this->siguiente ? $this->siguiente->validar($datos) : null;
    }
}
class ValidarDestino extends ValidadorSolicitudBase {
    public function validar(array $datos): ?string {
        if (trim((string)($datos['destino'] ?? '')) === '') return 'Selecciona un destino válido.';
        return parent::validar($datos);
    }
}
class ValidarCoordenadas extends ValidadorSolicitudBase {
    public function validar(array $datos): ?string {
        foreach (['olat','olng','dlat','dlng'] as $campo) {
            if (!isset($datos[$campo]) || !is_numeric($datos[$campo])) return 'Las coordenadas del viaje no son válidas.';
        }
        if ((float)$datos['olat'] == 0.0 || (float)$datos['olng'] == 0.0 ||
            (float)$datos['dlat'] == 0.0 || (float)$datos['dlng'] == 0.0) {
            return 'Selecciona el origen y el destino en el mapa.';
        }
        return parent::validar($datos);
    }
}
class ValidarTipoPago extends ValidadorSolicitudBase {
    public function validar(array $datos): ?string {
        if (!in_array($datos['tipo'] ?? '', ['carro','moto'], true)) return 'Tipo de vehículo inválido.';
        if (!in_array($datos['pago'] ?? '', ['efectivo','tarjeta','nequi'], true)) return 'Método de pago inválido.';
        return parent::validar($datos);
    }
}
class CadenaValidacionViaje {
    public static function crear(): ValidadorSolicitud {
        $destino = new ValidarDestino();
        $coordenadas = new ValidarCoordenadas();
        $tipoPago = new ValidarTipoPago();
        $destino->establecerSiguiente($coordenadas)->establecerSiguiente($tipoPago);
        return $destino;
    }
}

// Command: encapsula operaciones de dominio como acciones ejecutables.
interface AccionViajeCommand { public function ejecutar(): bool; }
class ComandoActualizacionViaje implements AccionViajeCommand {
    public function __construct(private mysqli $db, private string $sql, private string $tipos, private array $parametros) {}
    public function ejecutar(): bool {
        $stmt = $this->db->prepare($this->sql);
        if (!$stmt) return false;
        $valores = $this->parametros;
        $argumentos = [$this->tipos];
        foreach ($valores as $indice => &$valor) {
            $argumentos[] = &$valor;
        }
        unset($valor);
        if (!call_user_func_array([$stmt, 'bind_param'], $argumentos)) return false;
        return $stmt->execute() && $stmt->affected_rows === 1;
    }
}
class InvocadorViaje {
    public function ejecutar(AccionViajeCommand $comando): bool { return $comando->ejecutar(); }
}

// Interpreter: evalúa reglas booleanas declaradas para la operación de tarifas.
interface ExpresionRegla { public function interpretar(array $contexto): bool; }
class ReglaComparacion implements ExpresionRegla {
    public function __construct(private string $campo, private string $operador, private float $valor) {}
    public function interpretar(array $contexto): bool {
        $actual = (float)($contexto[$this->campo] ?? 0);
        return match ($this->operador) {
            '>' => $actual > $this->valor, '>=' => $actual >= $this->valor,
            '<' => $actual < $this->valor, '<=' => $actual <= $this->valor,
            '==' => $actual == $this->valor, default => false
        };
    }
}
class ReglaAnd implements ExpresionRegla {
    public function __construct(private ExpresionRegla $izquierda, private ExpresionRegla $derecha) {}
    public function interpretar(array $contexto): bool { return $this->izquierda->interpretar($contexto) && $this->derecha->interpretar($contexto); }
}
class ReglaOr implements ExpresionRegla {
    public function __construct(private ExpresionRegla $izquierda, private ExpresionRegla $derecha) {}
    public function interpretar(array $contexto): bool { return $this->izquierda->interpretar($contexto) || $this->derecha->interpretar($contexto); }
}
class ReglaTarifaRideShare {
    private ExpresionRegla $regla;
    public function __construct() {
        $this->regla = new ReglaAnd(new ReglaComparacion('km','>',0), new ReglaComparacion('demanda','>=',1));
    }
    public function aplica(float $km, int $demanda = 1): bool {
        return $this->regla->interpretar(['km'=>$km,'demanda'=>$demanda]);
    }
}

// Iterator: recorre resultados de historial sin exponer la estructura interna.
class HistorialViajesIterator implements Iterator {
    private int $posicion = 0;
    public function __construct(private array $viajes) {}
    public function current(): mixed { return $this->viajes[$this->posicion]; }
    public function key(): mixed { return $this->posicion; }
    public function next(): void { $this->posicion++; }
    public function rewind(): void { $this->posicion = 0; }
    public function valid(): bool { return isset($this->viajes[$this->posicion]); }
}
class ColeccionHistorialViajes implements IteratorAggregate {
    public function __construct(private array $viajes) {}
    public function getIterator(): Traversable { return new HistorialViajesIterator($this->viajes); }
}

// Mediator: coordina los avisos entre los componentes del ciclo de viaje.
interface ParticipanteViaje { public function recibirEvento(string $evento, array $datos): void; }
class MediadorViaje {
    private array $participantes = [];
    public function registrar(string $nombre, ParticipanteViaje $participante): void { $this->participantes[$nombre] = $participante; }
    public function publicar(string $evento, array $datos = []): void {
        foreach ($this->participantes as $participante) $participante->recibirEvento($evento, $datos);
    }
}
class RegistroViajeParticipante implements ParticipanteViaje {
    public function recibirEvento(string $evento, array $datos): void {
        error_log('[RideShare][Mediator] '.$evento.' '.json_encode($datos, JSON_UNESCAPED_UNICODE));
    }
}
class NotificacionViajeParticipante implements ParticipanteViaje {
    public function recibirEvento(string $evento, array $datos): void {
        // Punto de extensión para notificaciones al pasajero/conductor.
        if (function_exists('error_log')) error_log('[RideShare][Notificacion] '.$evento);
    }
}

// Memento: conserva una instantánea pequeña de un viaje para auditoría/restauración.
class ViajeMemento {
    public function __construct(private array $estado) {}
    public function obtenerEstado(): array { return $this->estado; }
}
class HistorialMementosViaje {
    private array $mementos = [];
    public function guardar(ViajeMemento $memento): void { $this->mementos[] = $memento; }
    public function ultimo(): ?ViajeMemento { return $this->mementos ? $this->mementos[count($this->mementos)-1] : null; }
}
class OrigenEstadoViaje {
    public function __construct(private array $estado) {}
    public function crearMemento(): ViajeMemento { return new ViajeMemento($this->estado); }
    public function restaurar(ViajeMemento $memento): void { $this->estado = $memento->obtenerEstado(); }
    public function obtenerEstado(): array { return $this->estado; }
}

// State: valida las transiciones permitidas entre estados de un viaje.
interface EstadoViaje { public function nombre(): string; public function puedePasarA(string $nuevo): bool; }
abstract class EstadoViajeBase implements EstadoViaje {
    protected array $transiciones = [];
    public function puedePasarA(string $nuevo): bool { return in_array($nuevo, $this->transiciones, true); }
}
class ViajeSolicitadoState extends EstadoViajeBase {
    protected array $transiciones = ['aceptado','cancelado','rechazado'];
    public function nombre(): string { return 'solicitado'; }
}
class ViajeAceptadoState extends EstadoViajeBase {
    protected array $transiciones = ['en_curso','cancelado'];
    public function nombre(): string { return 'aceptado'; }
}
class ViajeEnCursoState extends EstadoViajeBase {
    protected array $transiciones = ['finalizado','cancelado'];
    public function nombre(): string { return 'en_curso'; }
}
class ViajeFinalizadoState extends EstadoViajeBase {
    public function nombre(): string { return 'finalizado'; }
}
class ViajeCanceladoState extends EstadoViajeBase {
    public function nombre(): string { return 'cancelado'; }
}
class ViajeStateFactory {
    public static function crear(string $estado): EstadoViaje {
        return match ($estado) {
            'solicitado' => new ViajeSolicitadoState(), 'aceptado' => new ViajeAceptadoState(),
            'en_curso' => new ViajeEnCursoState(), 'finalizado' => new ViajeFinalizadoState(),
            'cancelado','rechazado' => new ViajeCanceladoState(),
            default => throw new InvalidArgumentException('Estado de viaje desconocido.')
        };
    }
}

// Strategy: tarifas intercambiables para los tipos de vehículo.
class TarifaRideShareStrategy implements TarifaStrategy {
    public function __construct(private float $base, private float $porKm) {}
    public function calcular(float $km): float { return round($this->base + max(0, $km) * $this->porKm); }
}
class EstrategiaTarifaProvider {
    public static function obtener(string $tipo): TarifaStrategy {
        return match ($tipo) {
            'moto' => new TarifaRideShareStrategy(5000, 1800),
            'carro' => new TarifaRideShareStrategy(7000, 2400),
            default => throw new InvalidArgumentException('Tipo de vehículo no válido.')
        };
    }
}

// Template Method: define pasos comunes para procesar el ciclo de una solicitud.
abstract class PlantillaProcesoViaje {
    final public function procesar(array $datos): array {
        $this->validar($datos);
        $resultado = $this->ejecutarProceso($datos);
        $this->registrar($resultado);
        return $resultado;
    }
    protected function validar(array $datos): void {
        $error = CadenaValidacionViaje::crear()->validar($datos);
        if ($error) throw new InvalidArgumentException($error);
    }
    abstract protected function ejecutarProceso(array $datos): array;
    protected function registrar(array $resultado): void {
        error_log('[RideShare][TemplateMethod] proceso completado');
    }
}
class PlantillaSolicitudViaje extends PlantillaProcesoViaje {
    protected function ejecutarProceso(array $datos): array {
        return ['destino'=>trim((string)$datos['destino']), 'tipo'=>$datos['tipo'], 'pago'=>$datos['pago']];
    }
}

// Visitor: genera distintas salidas a partir de los datos de un viaje.
interface ElementoReporteViaje { public function aceptar(VisitanteReporteViaje $visitante): array; }
interface VisitanteReporteViaje { public function visitarViaje(array $viaje): array; }
class ViajeReporteElemento implements ElementoReporteViaje {
    public function __construct(private array $viaje) {}
    public function aceptar(VisitanteReporteViaje $visitante): array { return $visitante->visitarViaje($this->viaje); }
}
class VisitanteResumenViaje implements VisitanteReporteViaje {
    public function visitarViaje(array $viaje): array {
        return ['id'=>(int)($viaje['id'] ?? 0), 'estado'=>$viaje['estado'] ?? '',
            'origen'=>$viaje['origen'] ?? '', 'destino'=>$viaje['destino'] ?? '',
            'precio'=>(float)($viaje['precio'] ?? 0)];
    }
}
class VisitanteEstadisticasViaje implements VisitanteReporteViaje {
    public function visitarViaje(array $viaje): array {
        return ['finalizado'=>(($viaje['estado'] ?? '') === 'finalizado') ? 1 : 0,
            'cancelado'=>(($viaje['estado'] ?? '') === 'cancelado') ? 1 : 0,
            'ingresos'=>(($viaje['estado'] ?? '') === 'finalizado') ? (float)($viaje['precio'] ?? 0) : 0.0];
    }
}
