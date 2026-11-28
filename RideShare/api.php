<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once 'conexion.php';
require_once 'patrones/Patrones.php';

$panelProtegido = new PanelSeguroProxy(new PanelReal());
if (!$panelProtegido->permitir()) { http_response_code(401); echo json_encode(['ok'=>false,'error'=>'Sesión no válida.']); exit; }
$uid=(int)$_SESSION['usuario_id'];
$action=$_POST['action'] ?? '';

function out($data){ echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
function getUser($db,$id){$s=$db->prepare('SELECT * FROM usuarios WHERE id=? LIMIT 1');$s->bind_param('i',$id);$s->execute();return $s->get_result()->fetch_assoc();}
function getRide($db,$id){
 $sql="SELECT v.*, p.nombre pasajero_nombre,p.apellido pasajero_apellido,p.telefono pasajero_telefono,p.foto_perfil pasajero_foto,
 c.nombre conductor_nombre,c.apellido conductor_apellido,c.telefono conductor_telefono,c.foto_perfil conductor_foto,c.placa,c.tipo_vehiculo,c.color_vehiculo
 FROM viajes v JOIN usuarios p ON p.id=v.pasajero_id LEFT JOIN usuarios c ON c.id=v.conductor_id WHERE v.id=? LIMIT 1";
 $s=$db->prepare($sql);$s->bind_param('i',$id);$s->execute();return $s->get_result()->fetch_assoc();
}

$me=getUser($conexion,$uid); if(!$me) out(['ok'=>false,'error'=>'Usuario no encontrado.']);

switch($action){
 case 'request':
  if($me['rol']!=='pasajero') out(['ok'=>false,'error'=>'Solo un pasajero puede solicitar viajes.']);
  $tipo=$_POST['tipo']??'carro'; $pago=$_POST['pago']??'efectivo';
  if(!in_array($tipo,['carro','moto'],true)||!in_array($pago,['efectivo','tarjeta','nequi'],true)) out(['ok'=>false,'error'=>'Datos de viaje inválidos.']);
  // Chain of Responsibility + Template Method: valida la solicitud en cadena
  // y ejecuta los pasos comunes del proceso sin alterar el flujo existente.
  $datosSolicitud = ['destino'=>$_POST['destino']??'', 'olat'=>$_POST['olat']??null,
    'olng'=>$_POST['olng']??null, 'dlat'=>$_POST['dlat']??null, 'dlng'=>$_POST['dlng']??null,
    'tipo'=>$tipo, 'pago'=>$pago];
  try {
      $errorValidacion = CadenaValidacionViaje::crear()->validar($datosSolicitud);
      if ($errorValidacion) out(['ok'=>false,'error'=>$errorValidacion]);
      (new PlantillaSolicitudViaje())->procesar($datosSolicitud);
  } catch (InvalidArgumentException $e) { out(['ok'=>false,'error'=>$e->getMessage()]); }

  // Strategy + Interpreter: la tarifa se selecciona por vehículo y la regla
  // comprueba que exista distancia válida antes de calcular el valor de respaldo.
  $tipoCompartido = TipoVehiculoFactory::obtener($tipo);
  $origen=trim($_POST['origen']??'Mi ubicación');$destino=trim($_POST['destino']??'');
  $olat=(float)($_POST['olat']??0);$olng=(float)($_POST['olng']??0);$dlat=(float)($_POST['dlat']??0);$dlng=(float)($_POST['dlng']??0);$kmRuta=(float)($_POST['km']??0);$precio=(int)($_POST['precio']??0);
  // Decorator: agrega un servicio opcional sin modificar ViajeBasico.
  $servicioViaje = new ViajeBasico();
  if (($_POST['equipaje'] ?? '0') === '1') {
      $servicioViaje = new EquipajeDecorator($servicioViaje);
      $precio += (int)$servicioViaje->costoExtra();
  }
  $km = $kmRuta > 0 ? $kmRuta : 6371 * 2 * asin(sqrt(pow(sin(deg2rad($dlat-$olat)/2),2) + cos(deg2rad($olat))*cos(deg2rad($dlat))*pow(sin(deg2rad($dlng-$olng)/2),2)));
  $reglaTarifa = new ReglaTarifaRideShare();
  if ($reglaTarifa->aplica($km)) {
      // El servidor calcula el importe con la misma estrategia mostrada en la interfaz.
      $precio = (int)(new CalculadoraTarifa(EstrategiaTarifaProvider::obtener($tipo)))->calcular($km);
  }
  // Bridge y Composite: preparan un resumen del viaje y agrupan sus componentes.
  $viajeResumen = new ViajeConResumen(
      ['origen'=>$origen, 'destino'=>$destino, 'tipo_vehiculo'=>$tipoCompartido->etiqueta],
      new ResumenViajeTexto()
  );
  $componentes = new GrupoComponentesViaje();
  $componentes->agregar(new ElementoViaje('Recogida: '.$origen));
  $componentes->agregar(new ElementoViaje('Destino: '.$destino));
  $componentes->agregar(new ElementoViaje('Vehículo: '.$tipoCompartido->etiqueta));

  $q=$conexion->prepare("SELECT id FROM viajes WHERE pasajero_id=? AND estado IN ('solicitado','aceptado','en_curso') LIMIT 1");$q->bind_param('i',$uid);$q->execute();if($q->get_result()->fetch_assoc())out(['ok'=>false,'error'=>'Ya tienes un viaje activo.']);
  $s=$conexion->prepare("INSERT INTO viajes(pasajero_id,tipo_vehiculo,origen,destino,origen_lat,origen_lng,destino_lat,destino_lng,medio_pago,precio,estado) VALUES(?,?,?,?,?,?,?,?,?,?, 'solicitado')");
  $s->bind_param('isssddddsi',$uid,$tipo,$origen,$destino,$olat,$olng,$dlat,$dlng,$pago,$precio);$s->execute();
  $mediador = new MediadorViaje();
  $mediador->registrar('registro', new RegistroViajeParticipante());
  $mediador->registrar('notificaciones', new NotificacionViajeParticipante());
  $mediador->publicar('viaje_solicitado', ['pasajero_id'=>$uid,'viaje_id'=>$conexion->insert_id]);
  error_log('[RideShare] '.$viajeResumen->resumen().' | '.$componentes->describir());
  out(['ok'=>true,'viaje_id'=>$conexion->insert_id]);
 case 'status':
  if($me['rol']==='pasajero'){$s=$conexion->prepare("SELECT id FROM viajes WHERE pasajero_id=? AND (estado IN ('solicitado','aceptado','en_curso') OR (estado='finalizado' AND finalizado_en >= NOW() - INTERVAL 1 DAY) OR (estado='cancelado' AND motivo_cancelacion='Cancelado por conductor' AND cancelado_en >= NOW() - INTERVAL 1 DAY)) ORDER BY id DESC LIMIT 1");}
  else {$s=$conexion->prepare("SELECT id FROM viajes WHERE conductor_id=? AND estado IN ('aceptado','en_curso') ORDER BY id DESC LIMIT 1");}
  $s->bind_param('i',$uid);$s->execute();$r=$s->get_result()->fetch_assoc();out(['ok'=>true,'viaje'=>$r?getRide($conexion,$r['id']):null]);
 case 'driver_requests':
  if($me['rol']!=='conductor')out(['ok'=>false,'error'=>'No eres conductor.']);
  $tipo=$me['tipo_vehiculo']??'';
  $s=$conexion->prepare("SELECT v.*,u.nombre pasajero_nombre,u.apellido pasajero_apellido,u.telefono pasajero_telefono,u.foto_perfil pasajero_foto FROM viajes v JOIN usuarios u ON u.id=v.pasajero_id WHERE v.estado='solicitado' AND v.tipo_vehiculo=? ORDER BY v.id DESC LIMIT 20");$s->bind_param('s',$tipo);$s->execute();out(['ok'=>true,'solicitudes'=>$s->get_result()->fetch_all(MYSQLI_ASSOC)]);
 case 'accept':
  if($me['rol']!=='conductor')out(['ok'=>false,'error'=>'No autorizado.']);$id=(int)$_POST['viaje_id'];
  $actual=getRide($conexion,$id);
  if(!$actual || !ViajeStateFactory::crear($actual['estado'])->puedePasarA('aceptado')) out(['ok'=>false,'error'=>'El viaje ya no está disponible.']);
  $conexion->begin_transaction();
  $comando = new ComandoActualizacionViaje($conexion, "UPDATE viajes SET conductor_id=?,estado='aceptado',aceptado_en=NOW() WHERE id=? AND estado='solicitado' AND tipo_vehiculo=?", 'iis', [$uid,$id,$me['tipo_vehiculo']]);
  if(!(new InvocadorViaje())->ejecutar($comando)){$conexion->rollback();out(['ok'=>false,'error'=>'La solicitud ya fue tomada.']);}
  $conexion->commit();
  $_SESSION['viaje_memento_'.$id] = (new OrigenEstadoViaje($actual))->crearMemento()->obtenerEstado();
  $m = new MediadorViaje(); $m->registrar('log',new RegistroViajeParticipante()); $m->registrar('notificacion',new NotificacionViajeParticipante()); $m->publicar('viaje_aceptado',['viaje_id'=>$id]);
  out(['ok'=>true]);
 case 'start':
  $id=(int)$_POST['viaje_id']; $actual=getRide($conexion,$id);
  if(!$actual || (int)$actual['conductor_id']!==$uid || !ViajeStateFactory::crear($actual['estado'])->puedePasarA('en_curso')) out(['ok'=>false,'error'=>'Transición de estado no permitida.']);
  $cmd=new ComandoActualizacionViaje($conexion,"UPDATE viajes SET estado='en_curso',iniciado_en=NOW() WHERE id=? AND conductor_id=? AND estado='aceptado'",'ii',[$id,$uid]);
  $ok=(new InvocadorViaje())->ejecutar($cmd);
  if($ok){$_SESSION['viaje_memento_'.$id]=(new OrigenEstadoViaje($actual))->crearMemento()->obtenerEstado();$m=new MediadorViaje();$m->registrar('log',new RegistroViajeParticipante());$m->publicar('viaje_iniciado',['viaje_id'=>$id]);}
  out(['ok'=>$ok,'error'=>$ok?'':'No se pudo iniciar.']);
 case 'finish':
  $id=(int)$_POST['viaje_id']; $actual=getRide($conexion,$id);
  if(!$actual || (int)$actual['conductor_id']!==$uid || !ViajeStateFactory::crear($actual['estado'])->puedePasarA('finalizado')) out(['ok'=>false,'error'=>'Transición de estado no permitida.']);
  $cmd=new ComandoActualizacionViaje($conexion,"UPDATE viajes SET estado='finalizado',finalizado_en=NOW() WHERE id=? AND conductor_id=? AND estado='en_curso'",'ii',[$id,$uid]);
  $ok=(new InvocadorViaje())->ejecutar($cmd);
  if($ok){$_SESSION['viaje_memento_'.$id]=(new OrigenEstadoViaje($actual))->crearMemento()->obtenerEstado();$m=new MediadorViaje();$m->registrar('log',new RegistroViajeParticipante());$m->registrar('notificacion',new NotificacionViajeParticipante());$m->publicar('viaje_finalizado',['viaje_id'=>$id]);}
  out(['ok'=>$ok]);
 case 'cancel_driver':
  if($me['rol']!=='conductor')out(['ok'=>false,'error'=>'Solo el conductor puede cancelar este viaje.']);
  $id=(int)($_POST['viaje_id']??0);
  $s=$conexion->prepare("UPDATE viajes SET estado='cancelado',motivo_cancelacion='Cancelado por conductor',cancelado_en=NOW() WHERE id=? AND conductor_id=? AND estado IN ('aceptado','en_curso')");
  $s->bind_param('ii',$id,$uid);$s->execute();out(['ok'=>$s->affected_rows===1,'error'=>$s->affected_rows?'':'No se pudo cancelar el viaje.']);
 case 'cancel':
  if($me['rol']!=='pasajero') out(['ok'=>false,'error'=>'Solo el pasajero puede cancelar esta solicitud.']);
  $id=(int)($_POST['viaje_id']??0);
  $mot=trim($_POST['motivo']??'Sin motivo');
  if($id<=0) out(['ok'=>false,'error'=>'Solicitud inválida.']);
  $actual=getRide($conexion,$id);
  if(!$actual || (int)$actual['pasajero_id']!==$uid || !ViajeStateFactory::crear($actual['estado'])->puedePasarA('cancelado')) out(['ok'=>false,'error'=>'El viaje ya no se puede cancelar o no existe.']);
  $s=$conexion->prepare("UPDATE viajes SET estado='cancelado',motivo_cancelacion=?,cancelado_en=NOW() WHERE id=? AND pasajero_id=? AND estado IN ('solicitado','aceptado')");
  $s->bind_param('sii',$mot,$id,$uid); $s->execute();
  if($s->affected_rows===1){$_SESSION['viaje_memento_'.$id]=(new OrigenEstadoViaje($actual))->crearMemento()->obtenerEstado();$m=new MediadorViaje();$m->registrar('log',new RegistroViajeParticipante());$m->publicar('viaje_cancelado',['viaje_id'=>$id]);out(['ok'=>true,'message'=>'Viaje cancelado correctamente.']);}
  out(['ok'=>false,'error'=>'El viaje ya no se puede cancelar o no existe.']);
 case 'delete_request':
  if($me['rol']!=='conductor')out(['ok'=>false]);$id=(int)$_POST['viaje_id'];$s=$conexion->prepare("UPDATE viajes SET estado='rechazado' WHERE id=? AND estado='solicitado'");$s->bind_param('i',$id);$s->execute();out(['ok'=>true]);
 case 'surveys':
  if($me['rol']!=='conductor')out(['ok'=>false,'error'=>'Solo el conductor puede ver encuestas.']);
  $s=$conexion->prepare("SELECT c.estrellas,c.comentario,c.creado_en,CONCAT(u.nombre,' ',u.apellido) pasajero_nombre,v.origen,v.destino FROM calificaciones c JOIN usuarios u ON u.id=c.pasajero_id JOIN viajes v ON v.id=c.viaje_id WHERE c.conductor_id=? ORDER BY c.id DESC LIMIT 50");
  $s->bind_param('i',$uid);$s->execute();out(['ok'=>true,'encuestas'=>$s->get_result()->fetch_all(MYSQLI_ASSOC)]);
 case 'history':
  $col=$me['rol']==='conductor'?'conductor_id':'pasajero_id';$s=$conexion->prepare("SELECT id,creado_en,origen,destino,estado,precio,medio_pago FROM viajes WHERE $col=? ORDER BY id DESC LIMIT 50");$s->bind_param('i',$uid);$s->execute();
  $filas=$s->get_result()->fetch_all(MYSQLI_ASSOC);
  $coleccion=new ColeccionHistorialViajes($filas); $historial=[];
  $visitante=new VisitanteResumenViaje();
  foreach($coleccion as $fila){$historial[]=(new ViajeReporteElemento($fila))->aceptar($visitante)+['creado_en'=>$fila['creado_en'],'medio_pago'=>$fila['medio_pago']];}
  out(['ok'=>true,'historial'=>$historial]);
 case 'send_chat':
  $id=(int)$_POST['viaje_id'];$msg=trim($_POST['mensaje']??'');if(!$msg)out(['ok'=>false]);$v=getRide($conexion,$id);if(!$v||((int)$v['pasajero_id']!==$uid&&(int)($v['conductor_id']??0)!==$uid))out(['ok'=>false,'error'=>'No autorizado.']);$s=$conexion->prepare('INSERT INTO mensajes(viaje_id,emisor_id,mensaje) VALUES(?,?,?)');$s->bind_param('iis',$id,$uid,$msg);$s->execute();out(['ok'=>true]);
 case 'chat':
  $id=(int)$_POST['viaje_id'];$v=getRide($conexion,$id);if(!$v||((int)$v['pasajero_id']!==$uid&&(int)($v['conductor_id']??0)!==$uid))out(['ok'=>false]);$s=$conexion->prepare("SELECT m.id,m.mensaje,m.emisor_id,CONCAT(u.nombre,' ',u.apellido) AS emisor,m.creado_en FROM mensajes m JOIN usuarios u ON u.id=m.emisor_id WHERE m.viaje_id=? ORDER BY m.id ASC");$s->bind_param('i',$id);$s->execute();out(['ok'=>true,'mensajes'=>$s->get_result()->fetch_all(MYSQLI_ASSOC)]);
 case 'rate':
  $id=(int)$_POST['viaje_id'];$stars=max(1,min(5,(int)($_POST['estrellas']??5)));$comment=trim($_POST['comentario']??'');$v=getRide($conexion,$id);if(!$v||$v['pasajero_id']!=$uid||!in_array($v['estado'],['finalizado','cancelado'],true))out(['ok'=>false]);$s=$conexion->prepare('INSERT INTO calificaciones(viaje_id,pasajero_id,conductor_id,estrellas,comentario) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE estrellas=VALUES(estrellas),comentario=VALUES(comentario)');$s->bind_param('iiiis',$id,$uid,$v['conductor_id'],$stars,$comment);$s->execute();out(['ok'=>true]);
 case 'reports':
  $col=$me['rol']==='conductor'?'conductor_id':'pasajero_id';
  $s=$conexion->prepare("SELECT id,estado,precio FROM viajes WHERE $col=? ORDER BY id DESC LIMIT 500");
  $s->bind_param('i',$uid);$s->execute();$rows=$s->get_result()->fetch_all(MYSQLI_ASSOC);
  $visitor=new VisitanteEstadisticasViaje();$totales=['viajes'=>0,'finalizados'=>0,'cancelados'=>0,'ingresos'=>0];
  foreach($rows as $row){$v=(new ViajeReporteElemento($row))->aceptar($visitor);$totales['viajes']++;$totales['finalizados']+=$v['finalizado'];$totales['cancelados']+=$v['cancelado'];$totales['ingresos']+=$v['ingresos'];}
  out(['ok'=>true,'reporte'=>$totales]);
 case 'last_snapshot':
  $id=(int)($_POST['viaje_id']??0);$snapshot=$_SESSION['viaje_memento_'.$id]??null;
  out(['ok'=>true,'estado_anterior'=>$snapshot]);
 default: out(['ok'=>false,'error'=>'Acción no reconocida.']);
}
