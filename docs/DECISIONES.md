# Decisiones del proyecto LIMS Metrología

Laboratorio de metrología de Confipetrol en Barrancabermeja. Mide para los
contratos y campos de la empresa, para contratos propios con clientes y para
otras empresas del sector. Marca del sistema: MetroLab Confipetrol (fase 5);
los documentos oficiales llevan la del laboratorio: Protexa + Confipetrol.

Documentos de partida:

- Propuesta técnica y alcance funcional (RF-01 a RF-12, RNF-01 a RNF-05).
- Propuesta técnica de plataforma base y menú Administración (SGD DICACOCU).

## Stack

- PHP 8.5, Laravel 13, Filament 5, Livewire 4, Tailwind 4, Pest 4.
- MySQL 8 en producción y desarrollo (WAMP); SQLite en memoria para pruebas.
- spatie/laravel-permission, spatie/laravel-activitylog, spatie/laravel-backup.
- laravel/socialite + Microsoft Azure.
- barryvdh/laravel-dompdf para certificados y etiquetas (no depende de Chrome
  en el servidor Windows).
- Producción: Windows Server + IIS. La cola la atiende el Programador de
  tareas con `schedule:run` cada minuto (sin worker permanente).
- Correo: Microsoft Graph (transporte propio), como el SGD.

## Modelo de alcance (adaptación de contratos/campos del SGD)

- **Cliente**: puede ser interno (Confipetrol), una empresa (NIT) o una persona
  natural (cédula). Varios contactos por cliente: solicitante, calidad y
  facturación.
- **Contrato**: pertenece a un cliente. Cubre los contratos de Confipetrol y
  los contratos propios con clientes.
- **Campo**: pertenece a un contrato. Es la ubicación física (planta, campo).
- **Instrumento**: pertenece a un cliente y, si aplica, a un contrato y un
  campo. Es un registro maestro que se reutiliza en cada OT, para tener la
  historia de calibraciones y la flota B2B.
- El personal del laboratorio no tiene alcance por contrato: ve todo según su
  rol.
- Los usuarios del cliente B2B solo ven lo de su cliente.

## Roles

| Rol | Uso |
|---|---|
| `super_admin` | Todo |
| `admin` | Administración del laboratorio; no toca cuentas super_admin |
| `recepcion` | Clientes, instrumentos, recepción y OT |
| `metrologo` | Ejecuta calibraciones y registra resultados |
| `director_tecnico` | Revisa y aprueba; firma certificados |
| `cliente` | Portal B2B (`/portal`), solo su cliente |

Quien ejecuta una calibración nunca puede aprobarla, aunque tenga los dos
roles (RF-09).

- La matriz de permisos vive en `App\Enums\Permiso::matriz()` y la siembra
  `RolesPermissionsSeeder` (idempotente, se corre en cada despliegue).
- Recepción puede crear y editar cuentas, pero solo con el rol Cliente (lo
  impone la jerarquía de usuarios del paso 4).
- Sin app móvil no hay tokens: desactivar una cuenta cierra sus sesiones.
- El primer superadministrador se crea con `php artisan usuarios:superadmin`.
- El rol Cliente no se combina con roles del laboratorio; una cuenta con rol
  Cliente siempre tiene su cliente y una del laboratorio nunca lo tiene.
- Si una cuenta gana un rol o cambia de cliente sin que le pongan contraseña
  nueva, la anterior se anula (un jefe anterior pudo conocerla).
- Abrir por URL una cuenta fuera del alcance responde 404 (no revela que
  existe); las políticas además la niegan.
- El cargo de la persona (catálogo «Cargos» del SGD) no aplica en el
  laboratorio y se omite.

## Acceso

- Personal del laboratorio: Microsoft 365, solo cuentas del dominio de
  Confipetrol (`AZURE_DOMINIO_PERMITIDO`).
- Usuarios externos: correo (o documento) y contraseña. Solo el personal del
  laboratorio crea esas cuentas; no hay registro público.
- Dos paneles Filament: `/admin` (laboratorio) y `/portal` (clientes B2B).

## Móvil y campo

- No hay app nativa ni tokens Sanctum. El modo campo es una PWA con
  IndexedDB que sincroniza contra rutas web autenticadas por sesión.
- Por eso se omiten las pantallas «Dispositivos móviles» y «Actividad de la
  app» del SGD.

## Notificaciones

- Solo correo. **WhatsApp queda fuera del alcance.**

## Flujo operativo

- Una OT agrupa uno o varios instrumentos de una misma entrega.
- El código de rastreo (`MET-AAAA-NNNNN`) es por OT. Cada instrumento tiene su
  propio estado dentro de la OT.
- Cotización y facturación: solo el estado y el documento adjunto; el sistema
  no genera cotizaciones ni facturas.
- Próxima calibración: opcional por instrumento, con intervalo configurable
  (ISO/IEC 17025 no deja al laboratorio recomendarla si el cliente no la pide).

### Fase 1: recepción y órdenes de trabajo

- Las magnitudes y los puntos del checklist de recepción son catálogos que
  administra el laboratorio (Laboratorio → Magnitudes / Puntos de
  inspección). Se siembran unos de partida; los definitivos los confirma el
  laboratorio.
- Cada recepción guarda una copia del checklist con el nombre de cada punto:
  cambiar o quitar un punto no altera las actas ya hechas.
- El código `MET-AAAA-NNNNN` sale de un consecutivo por año con bloqueo de
  fila. Si la recepción falla, el número no se gasta.
- Al crear la OT se avisa por correo al contacto elegido o, si no tiene
  correo, al correo del cliente.
- Hacia adelante se pueden saltar pasos (p. ej. sin cotización para el
  cliente interno), pero «Entregado» solo sale de «Listo para entrega».
  Devolver un instrumento a un paso anterior exige un motivo. La OT va en el
  estado de su instrumento más atrasado.
- Desde la Fase 2, «En revisión» y «Listo para entrega» ya no se ponen a mano:
  los pone la calibración (ver abajo).
- Las OT nunca se borran: se anulan con motivo. La recepción solo se corrige
  mientras ningún instrumento ha avanzado, y el cliente de la OT no cambia.
- La línea de tiempo no se edita ni se borra. Cada paso marca si lo verá el
  cliente en el seguimiento público (Fase 2).
- Las fotos se reducen a 1600 px en el navegador antes de subirse y se guardan
  en el disco privado. En el acta PDF van reducidas a 640 px.

### Fase 2: seguimiento, patrones, calibración y revisión

- Seguimiento público en `/seguimiento`, sin login. Se consulta con el código
  de la OT más el NIT (con o sin dígito de verificación), la cédula o el
  correo que recibió el aviso. Si algo no coincide, el mensaje es el mismo
  que si la orden no existiera, para no revelar qué códigos existen. Máximo
  10 consultas por minuto y 50 por hora por IP.
- La orden consultada queda abierta solo en esa sesión del navegador. Las
  fotos se sirven reducidas a 800 px con enlaces firmados que vencen en 30
  minutos y exigen además la sesión. El cliente solo ve los comentarios
  marcados como públicos; los motivos de devolución técnica son internos.
- Patrones: vigente, por vencer (30 días), vencido, en mantenimiento o
  inactivo. Un patrón vencido, en mantenimiento o inactivo en la fecha de la
  calibración no se puede usar; se vuelve a comprobar al enviar a revisión.
  La calibración guarda el certificado y el vencimiento que tenía el patrón
  ese día.
- Aviso diario a las 06:30 (`patrones:avisar`) a superadministradores,
  administradores y directores técnicos: notificación en el panel y correo.
- Flujo de la calibración: el metrólogo la inicia (el instrumento pasa a «En
  calibración»), la registra y la envía a revisión («En revisión»). El
  director técnico la aprueba («Listo para entrega») o la devuelve con motivo
  («En calibración»). Enviada o aprobada, ya no se modifica.
- Separación de funciones: quien hizo la calibración nunca la revisa, ni
  siquiera si es director técnico o superadministrador. Esta regla y «solo el
  metrólogo dueño edita» se saltan la excepción general del superadministrador.
- Mientras llegan las hojas por magnitud, los puntos de medición son
  genéricos: referencia, hasta 5 lecturas, incertidumbre y k. El sistema
  calcula promedio, error y desviación estándar. Además se puede adjuntar la
  hoja de cálculo del laboratorio.
- Recepción no ve las calibraciones; las ven el personal técnico y la
  administración.

## Certificados y firma

- Firma electrónica: aprobación del director técnico autenticado, imagen de
  su firma, registro inalterable en la auditoría, hash SHA-256 del PDF y
  verificación pública por QR o código. Esto encaja en la firma electrónica de
  la Ley 527 de 1999 y el Decreto 2364 de 2012.
- La firma digital certificada (PAdES con certificado de una entidad de
  certificación acreditada por ONAC) se deja preparada para añadirla después
  sin cambiar el flujo. Ver pendientes.
- Un certificado aprobado no se edita: para corregirlo se anula y se emite una
  versión nueva que referencia a la anterior.
- La plantilla del certificado es la de la fase 4 (ISO/IEC 17025 §7.8, con
  ONAC configurable). Si calidad tiene un formato propio, se ajusta el diseño.

## Etiquetas

- Tres tamaños como mínimo: pequeña 40×20 mm, mediana 50×25 mm y grande
  70×40 mm (configurables).
- Se generan como PDF del tamaño exacto, para imprimir en Zebra o Brother
  desde el navegador.
- Cada etiqueta lleva QR, URL corta, código de verificación (`VER-XXXXX`),
  fecha de calibración, próxima fecha (si aplica) y número de certificado.

### Fase 3: certificados, etiquetas, verificación y vencimientos

- El certificado se emite al aprobar la calibración, en la misma operación:
  número `CERT-AAAA-NNNNN` (consecutivo por año), código `VER-XXXXX` sin
  caracteres que se confunden (0/O, 1/I/L), QR, firma de quien aprobó y
  huella SHA-256 del PDF. El PDF se guarda tal como se emitió y siempre se
  entrega ese archivo; la ficha del panel comprueba que siga íntegro.
- La firma es la imagen que cada director sube en «Mi firma». Si no la ha
  subido, el certificado sale con su nombre y la leyenda de firma
  electrónica, sin imagen.
- Un certificado no se modifica ni se borra (tampoco el superadministrador).
  Lo anula el director técnico con motivo, y elige qué sigue: devolver la
  calibración al metrólogo para corregirla, emitir otro igual (p. ej. tras
  corregir los datos del cliente) o solo anular. El nuevo dice a cuál
  reemplaza. Si el equipo ya se entregó, no vuelve a estados de laboratorio.
- La próxima calibración es opcional: la propone el metrólogo (se sugiere
  con el intervalo del equipo) y es la vigencia del certificado.
- Verificación pública en `/v` (URL corta de la etiqueta) y `/v/{código}`
  (QR): vigente, por vencer, vencido o anulado; marca, modelo, serie y TAG
  para comparar con el equipo; copia del PDF (no de los anulados) y huella.
  Límite de 30 consultas por minuto y 200 por hora por IP.
- Etiquetas en PDF del tamaño exacto: pequeña 40×20, mediana 50×25 y grande
  70×40 mm (`config/laboratorio.php` y `.env`). Se imprimen por certificado
  o todas las de una OT.
- Alertas de vencimiento de la calibración de los equipos (RF-13): todos los
  días a las 07:00 (`certificados:avisar-vencimientos`), 30 y 15 días antes y
  el día que vence (configurable con `LAB_AVISOS_VENCIMIENTO`). Un correo por
  destinatario (contacto de la OT o correo del cliente) con todos sus
  equipos, y aviso en el panel a recepción y administración. Cada umbral se
  avisa una sola vez (`avisos_vencimiento`); si un día no corre, se envía el
  más urgente y los anteriores quedan marcados. Solo cuenta el último
  certificado de cada equipo activo; no se avisa de vencidos hace más de 30
  días.
- Semáforo de calibración en el listado de instrumentos (con filtro), en los
  certificados y en un cuadro del inicio con los que vencen en 30 días.
- El seguimiento público enlaza el certificado de cada instrumento cuando ya
  está emitido.
- La plantilla de demostración se reemplazó en la fase 4.

### Fase 4: hojas de cálculo, certificado oficial, URL corta, portal, campo y despliegue

- Cada magnitud define su hoja de cálculo:
  - **Comparación**: lecturas contra la referencia.
  - **Histéresis**: lecturas subiendo y bajando; por defecto presión y par
    torsional.
- Cada magnitud define también cuántas lecturas se sugieren por punto (hasta
  5), su procedimiento y si está en el alcance acreditado por ONAC.
- El servidor calcula, por punto, el presupuesto de incertidumbre según la
  GUM:
  - repetibilidad s/√n (con la serie de mayor dispersión);
  - resolución d/√12;
  - patrón U/k (se puede indicar por punto);
  - histéresis h/√12;
  - contribuciones adicionales, absolutas o relativas a la referencia (%).
- Con esas contribuciones obtiene la incertidumbre combinada y la expandida
  U = k·uc (k = 2 por defecto). U se redondea hacia arriba a 2 cifras
  significativas.
- Regla de decisión ILAC-G8 con banda de guarda igual a U:
  - **conforme** si |E| + U ≤ EMP;
  - **no conforme** si |E| > EMP;
  - en otro caso, **zona de guarda** (no se declara).
- Con EMP, el resultado global lo da la regla. Declarar conforme o no
  conforme sin EMP no se permite.
- El certificado sigue la ISO/IEC 17025 §7.8:
  - cliente, ítem y su estado al recibirlo, fechas, lugar, método y
    condiciones;
  - trazabilidad al SI, resultados redondeados a los decimales de U y nota
    GUM;
  - declaración con la regla de decisión, firmas y QR, en una sola página.
- Sello y declaración ONAC solo si hay número (`LAB_ONAC_NUMERO`) y la
  magnitud está acreditada; si no, dice que no está en el alcance.
- Vencimiento de la acreditación (`LAB_ONAC_VENCIMIENTO`, renovada el
  2026-12-29 hasta el 2031-12-28):
  - un certificado emitido después de esa fecha no menciona a ONAC: ni
    número ni símbolo, aunque estén configurados. Los ya emitidos no cambian,
    porque el PDF queda guardado;
  - `acreditacion:avisar` avisa por campana y correo a superadmin,
    administración y dirección técnica 180, 90, 60, 30, 15, 7 y 1 día antes
    y el día que vence; vencida, cada lunes;
  - `sistema:revisar` da aviso desde 6 meses antes y falla si ya venció o si
    la fecha está mal escrita.
- URL corta propia, sin servicios externos:
  - `/s/{código OT}` para el seguimiento;
  - `/v` y `/v/{código}` para la verificación;
  - `/e/{código}` para enlaces que crea el administrador, con QR, vencimiento
    y conteo de visitas.
- El dominio impreso es `LAB_URL_CORTA`, o el de `APP_URL` si está vacío.
- Límite de los enlaces cortos: 60 consultas por minuto y 600 por hora por
  IP.
- Un enlace solo se puede borrar si nunca se visitó; si no, se desactiva.
- Portal B2B `/portal` (RF-14), solo lectura y limitado al alcance del
  usuario:
  - inicio con resumen y equipos por vencer;
  - «Mis equipos» con semáforo, filtros e historial de certificados;
  - certificados y órdenes (solo comentarios públicos).
- Descarga en ZIP (PDF más `indice.csv`): hasta 25 certificados se entregan
  al momento. Si son más, se preparan en la cola y llega un aviso con el
  enlace, que vale 24 horas y es solo para quien lo pidió.
- Un certificado anulado no se descarga (410).
- Modo campo (RF-15): `/admin/campo`, una página ligera instalable (PWA) que
  funciona sin conexión:
  - descarga al dispositivo (IndexedDB) las calibraciones abiertas del
    metrólogo, los instrumentos asignados y los de órdenes en sitio sin
    asignar, hasta 100;
  - descarga también los patrones.
- Las capturas se guardan en el dispositivo por usuario y se sincronizan al
  volver la señal, con las mismas reglas del panel. Cada captura lleva:
  - un UUID, para que no se aplique dos veces;
  - la versión descargada. Si la calibración cambió en el servidor, queda en
    conflicto y el metrólogo decide si sobrescribe.
- Enviar a revisión se hace en el panel.
- Despliegue en IIS: `public/web.config` y `docs/DESPLIEGUE.md`. HTTPS es
  obligatorio para el modo campo.

### Fase 5: identidad visual MetroLab Confipetrol

Se aplicó el manual de identidad y el kit entregados por el usuario. Solo se
tomó lo que encaja con lo construido.

- **Marca del sistema:** MetroLab Confipetrol, con el eslogan «Mide · Calibra ·
  Confía». Se usa en los dos paneles, los inicios de sesión, las páginas
  públicas de seguimiento y verificación, el modo campo, el favicon y el
  nombre de la aplicación (`APP_NAME`).
- **Documentos oficiales:** el certificado lleva MetroLab a la izquierda y, a
  la derecha, el símbolo ONAC si la magnitud está acreditada o el logo de
  Protexa si no lo está. El nombre del laboratorio emisor (`LAB_NOMBRE`) sigue
  debajo del encabezado. DomPDF no lee SVG con fuentes, así que el
  certificado usa `metrolab-logo.png`, exportado del SVG. El acta de
  recepción sigue el mismo esquema: MetroLab a la izquierda y Protexa a la
  derecha. Tiene un estilo formal y sobrio, en negro y gris (el color queda
  para los logos y las novedades en rojo):
  - bloque de control con código del formato (`LAB_ACTA_FORMATO`, por defecto
    FT-MET-005), versión, fecha, tipo de servicio y cantidad de ítems;
  - secciones numeradas: cliente y entrega, tabla de ítems, inspección visual
    (solo si hay checklist, novedades o fotos) y declaraciones de recepción;
  - firmas con nombre, documento o cargo y fecha;
  - «Página X de Y» y marca de agua «ANULADA» si la orden se anuló.
- **Estilo común de los entregables:** certificado, acta y correos usan el
  mismo estilo sobrio: títulos de sección en negro con una línea debajo (sin
  barras de color), tablas con bordes en todas las celdas, fondos casi
  blancos y color solo en los logos y en los estados (conforme en verde, no
  conforme o novedad en rojo). Los correos usan el tema `metrolab`
  (`resources/views/mail/metrolab.blade.php`), que es el de Laravel con las
  tablas enmarcadas.
- **Etiquetas:** de una sola tinta, para impresoras térmicas. Llevan marco, QR,
  franja negra «CALIBRADO», número de certificado, fechas de calibración y
  próxima, código de verificación en recuadro y URL corta. La grande agrega
  el TAG y el logo de MetroLab en su versión de una tinta
  (`metrolab-logo-mono.png`); la mediana y la pequeña no llevan logo, porque
  no cabe legible junto al QR.
- **Logotipos:** van en `public/images/metrolab/` y se redibujaron en SVG
  calcando el logotipo del manual: arco de medidor azul y naranja en cuatro
  tramos, marcas, aguja, calibrador, matraz con líquido, engranaje gris y la
  curva inferior. Se le hicieron estos ajustes:
  - trazos del emblema limpios;
  - lienzo ajustado;
  - versión negativa para el modo oscuro;
  - versión compacta sin eslogan para la barra del panel, porque a esa altura
    no se leería;
  - versión completa para el inicio de sesión.

  El arte final vectorial que entregue diseño reemplaza esos archivos con los
  mismos nombres.
- **Paleta:**
  - azul corporativo #0B4A8B (primario);
  - naranja #F08A1F (solo acentos);
  - azul tecnológico #4F8DFF (informativo);
  - estados: esmeralda #059669 (conforme o vigente), ámbar #D97706
    (atención) y rojo #DC2626 (no conforme o vencido);
  - grises slate.

  Las escalas del azul, el naranja y el informativo están hechas a mano.
- **Tipografía:** Inter para el texto y Poppins (`@fontsource/poppins`,
  licencia SIL OFL, aprobada por el usuario) para títulos, servidas desde el
  propio servidor. Los SVG del logotipo llevan Poppins incrustada en woff2,
  porque una imagen SVG no carga fuentes externas.
- **Inicio del panel:** se agregaron dos cuadros.
  - Indicadores: órdenes en proceso, calibraciones en revisión técnica y
    equipos con calibración vigente, por vencer y vencida. Cada cifra sale de
    la consulta del listado al que enlaza y solo se ve si la persona puede
    abrirlo.
  - Certificados recientes.
- **No se incluyó:**
  - El módulo de mantenimiento y los estados «En mantenimiento» y «Fuera de
    servicio». Los equipos son de los clientes, no del laboratorio.
  - El reagrupamiento del menú. El actual ya sigue el flujo del laboratorio:
    Recepción → Laboratorio → Certificación.
  - Las clases CSS propias del kit, porque se usan los colores del tema.

## Copias, correo y tareas programadas

- Copias con spatie/laravel-backup en el disco `local`
  (`storage/app/private/lims-metrologia`): la base de datos cada noche y los
  archivos subidos a mano o en la copia completa. Retención: todas por 7 días,
  una diaria por 16, una semanal por 8 semanas, una mensual por 4 meses y una
  anual por 2 años, con tope de 5000 MB.
- La copia solo se envía por correo a administradores activos con correo. Los
  lunes va a los marcados en Copias de seguridad. Si pesa más de 3 MB, que es
  el límite de Graph en una sola llamada, sale sin adjunto y se descarga del
  panel.
- El correo sale por Microsoft Graph (`MAIL_MAILER=graph`) con una app de
  Entra ID con el permiso de aplicación Mail.Send. No usa SMTP.
- No hay un worker permanente: el Programador de tareas de Windows ejecuta
  `php artisan schedule:run` cada minuto, y eso atiende la cola durante un
  máximo de 50 segundos.
- La tabla de Estado del sistema, que también da `sistema:revisar`, marca falla
  en estos casos: el programador lleva más de 5 minutos sin correr, la última
  copia tiene más de 2 días, la depuración está encendida en producción, el
  sitio usa HTTPS sin cookie segura, o hay tareas esperando en la cola más de
  10 minutos.

## Orden de construcción

1. Plataforma base: pasos 1 a 8 del §11 de la propuesta de Administración,
   con sus pruebas Pest.
2. Fase 1: clientes, instrumentos, recepción, acta fotográfica y OT.
3. Fase 2: portal de seguimiento, patrones y hojas de medición, revisión.
4. Fase 3: certificados, etiquetas, verificación pública y alertas 30/15 días.
5. Fase 4: portal B2B con flota y ZIP, modo campo offline y despliegue.
6. Fase 5: identidad visual MetroLab Confipetrol e indicadores del inicio.

## Pendientes (los entrega el usuario)

- [x] Magnitudes y hojas de cálculo: resuelto en la fase 4 (comparación o
      histéresis, presupuesto GUM y regla ILAC-G8). Falta que el laboratorio
      confirme las magnitudes, procedimientos y EMP reales.
- [x] Plantilla del certificado: resuelta en la fase 4.
- [ ] Número de acreditación ONAC (`LAB_ONAC_NUMERO`), símbolo autorizado y
      qué magnitudes están acreditadas (anexo de alcance de ONAC). Las fechas
      ya se conocen: otorgamiento 2018-12-18, vencimiento 2031-12-28.
- [ ] Datos del laboratorio para el certificado (`LAB_*`) y códigos de formato
      del sistema de gestión: certificado (`LAB_CERT_FORMATO`, hoy FT-MET-010)
      y acta (`LAB_ACTA_FORMATO`, hoy FT-MET-005), con sus versiones.
- [ ] Revisar con calidad las declaraciones del acta de recepción.
- [ ] Confirmar si basta la firma electrónica o se requiere firma digital
      certificada (consultar con calidad o con el organismo acreditador).
- [ ] Dominio No-IP `*.sytes.net` para `APP_URL` y `LAB_URL_CORTA` (la URL
      corta ya es propia), con certificado TLS.
- [ ] Validar con diseño el logotipo redibujado (o entregar el arte final con
      los mismos nombres en `public/images/metrolab/`). Si cambia, volver a
      exportar `metrolab-logo.png` (certificado y acta) y
      `metrolab-logo-mono.png` (etiquetas).
- [ ] Imprimir etiquetas de prueba en la impresora real (QR legible, texto
      nítido) y confirmar los tamaños `LAB_ETIQUETA_*`.
- [ ] Credenciales de Azure (inicio de sesión) y de Microsoft Graph (correo).
- [ ] Dominio de correo exacto de Confipetrol para `AZURE_DOMINIO_PERMITIDO`.
