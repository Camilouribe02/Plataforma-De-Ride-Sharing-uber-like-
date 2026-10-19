# Patrones de diseño aplicados en RideShare

RideShare está desarrollado en PHP y utiliza MySQL. Los patrones se organizan en `patrones/Patrones.php`; los módulos los utilizan según su responsabilidad.

## Patrones existentes

- **Singleton:** `conexion.php` centraliza la conexión a la base de datos.
- **Factory Method:** `UsuarioFactory`, `PasajeroFactory` y `ConductorFactory` organizan la creación de perfiles.
- **Abstract Factory:** `VehiculoAbstractFactory` crea familias de objetos relacionadas con motos y carros.
- **Builder:** `UsuarioBuilder` permite preparar los datos del usuario paso a paso.
- **Prototype:** `PerfilUsuario` permite obtener una copia de un perfil.
- **Adapter:** `SMTPAdapter` adapta el envío SMTP a la interfaz `ServicioCorreo`; se utiliza en la recuperación de contraseña.
- **Facade:** `AutenticacionFacade` centraliza la consulta y verificación de credenciales; se utiliza en `login.php`.
- **Decorator:** `ViajeBasico` y `EquipajeDecorator` permiten agregar un servicio opcional de equipaje sin cambiar el objeto base.
- **Proxy:** `PanelSeguroProxy` comprueba que exista una sesión antes de permitir el acceso al panel principal.

## Patrones incorporados en esta actualización

- **Bridge:** `ViajeConResumen` utiliza una implementación de `FormatoResumenViaje` para separar los datos del viaje de su presentación.
- **Composite:** `GrupoComponentesViaje` agrupa componentes como recogida, destino y vehículo mediante una interfaz común.
- **Flyweight:** `TipoVehiculoFactory` reutiliza instancias compartidas para los tipos de vehículo carro y moto.

## Integración

Bridge, Composite, Decorator y Flyweight se utilizan durante el procesamiento de una solicitud en `api.php`. Proxy se utiliza en el acceso al panel principal. Adapter y Facade ya se encontraban integrados en los procesos de recuperación de contraseña e inicio de sesión, respectivamente.

El parámetro opcional `equipaje=1` en una solicitud de tipo `request` agrega un recargo de $1.000. Si el parámetro no se envía, el viaje conserva el precio recibido. La base de datos y sus campos no fueron modificados por esta actualización.

## Verificación

Se revisó la sintaxis de todos los archivos PHP con `php -l`, sin errores de sintaxis. Antes de entregar o publicar el proyecto, se recomienda ejecutar pruebas funcionales en XAMPP con Apache y MySQL activos, incluyendo inicio de sesión, registro y solicitud de viajes.
