# Despliegue en Windows Server + IIS

Guía para instalar y actualizar el LIMS de Metrología en el servidor del
laboratorio.

## 1. Requisitos del servidor

- Windows Server con IIS, el rol **CGI** (para FastCGI) y el módulo
  **URL Rewrite 2.1**.
- PHP 8.5 NTS x64 registrado en IIS por FastCGI (`php-cgi.exe`).
- Extensiones de PHP: `bcmath`, `ctype`, `curl`, `fileinfo`, `gd`, `intl`,
  `mbstring`, `openssl`, `pdo_mysql`, `zip`, `sodium`, `exif`.
- En `php.ini`: `upload_max_filesize = 20M`, `post_max_size = 25M`,
  `memory_limit = 512M` y `max_execution_time = 120`. Los PDF y los ZIP del
  portal necesitan memoria.
- MySQL 8 con una base `utf8mb4` y un usuario con permisos solo sobre ella.
- Composer 2 y Node 20 o superior. Node solo hace falta para compilar los
  estilos y los scripts; también se puede compilar en otro equipo y copiar
  `public/build`.
- Un certificado TLS para el dominio (por ejemplo `*.sytes.net` de No-IP con
  win-acme o Let's Encrypt). **HTTPS es obligatorio**: el modo campo sin
  conexión (service worker) no funciona sin él, y las cookies de sesión van
  marcadas como seguras.

## 2. Instalación

1. Copia el proyecto en, por ejemplo, `D:\Sitios\metrologia`. Puede ser con
   `git clone https://github.com/logo3x/metrologia.git`.
2. Crea un sitio en IIS cuya **ruta física sea la carpeta `public`**, nunca
   la raíz del proyecto. Asocia el enlace HTTPS con el certificado.
   `public/web.config` ya trae:
   - el redireccionamiento a HTTPS y a Laravel;
   - los tipos MIME (`.webmanifest`, `.woff2`);
   - el límite de subida de 25 MB;
   - las cabeceras de seguridad;
   - el bloqueo de `.env` y `.git`.
3. Da permiso de modificación a la identidad del grupo de aplicaciones (por
   ejemplo `IIS AppPool\metrologia`) sobre `storage` y `bootstrap\cache`.
4. Instala las dependencias y compila:

   ```powershell
   composer install --no-dev --optimize-autoloader
   npm ci
   npm run build
   ```

5. Copia `.env.example` a `.env` y completa los valores (ver la sección 3).
   Después ejecuta:

   ```powershell
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --force
   php artisan storage:link
   ```

   `db:seed` carga los roles y permisos, el cliente interno Confipetrol
   (dueño de los contratos y campos propios) y los catálogos del laboratorio.
   Se puede repetir sin duplicar nada.

   Crea el primer superadministrador. El comando muestra una contraseña
   temporal que se cambia en el primer ingreso:

   ```powershell
   php artisan usuarios:superadmin --correo=persona@confipetrol.com --nombre="Nombre Apellido"
   ```

6. Optimiza:

   ```powershell
   php artisan optimize
   php artisan filament:optimize
   ```

## 3. Variables del `.env` que no pueden faltar

| Variable | Valor en producción |
| --- | --- |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | `https://metrologia.sytes.net` (el dominio real, sin barra final) |
| `SESSION_SECURE_COOKIE` | `true` |
| `DB_*` | Conexión a MySQL |
| `MAIL_MAILER` y `MAIL_GRAPH_*` | `graph`, más el inquilino, el cliente, el secreto y el buzón de Entra ID |
| `AZURE_*` y `AZURE_DOMINIO_PERMITIDO` | Inicio de sesión con Microsoft 365 del personal |
| `LAB_URL_CORTA` | Dominio corto que se imprime en etiquetas y actas, sin `https://` (si se deja vacío, se usa el de `APP_URL`) |
| `LAB_NOMBRE`, `LAB_NIT`, `LAB_DIRECCION`, `LAB_TELEFONO`, `LAB_CORREO` | Datos del laboratorio que salen en el encabezado del certificado y del acta (NIT por defecto 900.179.369-6) |
| `LAB_ONAC_NUMERO` | Número de acreditación ONAC. Vacío: los certificados salen sin sello ni declaración de acreditación |
| `LAB_ONAC_VENCIMIENTO` | Fecha de vencimiento de la acreditación (AAAA-MM-DD, hoy 2031-12-28). Después de esa fecha los certificados dejan de declararla; el sistema avisa antes. Actualízala al renovar |
| `LAB_ONAC_OTORGAMIENTO` | Fecha del otorgamiento inicial (2018-12-18), como referencia |
| `LAB_CERT_FORMATO` / `LAB_CERT_VERSION` | Código y versión del formato del certificado en el sistema de gestión |
| `LAB_ACTA_FORMATO` / `LAB_ACTA_VERSION` | Código y versión del formato del acta de recepción |
| `LAB_ETIQUETA_*_ANCHO` / `_ALTO` | Medidas en mm de las etiquetas pequeña, mediana y grande, si el rollo no es de 40×20, 50×25 o 70×40 |

En Entra ID, la app del inicio de sesión debe tener registrada como URL de
redirección (plataforma Web) exactamente `AZURE_REDIRECT_URI`, es decir,
`https://metrologia.sytes.net/auth/azure/callback` con el dominio real.

El símbolo de ONAC va en `public/images/simbolo-onac.png`, solo si ONAC
autoriza su uso. Si no existe, el certificado muestra un recuadro con el
número.

## 4. Tareas programadas

No hay un servicio de cola permanente. Crea una tarea en el **Programador
de tareas** con estas características:

- Se ejecuta con la cuenta del servicio, haya o no una sesión iniciada.
- Desencadenador: diario, con repetición cada **1 minuto** e indefinida.
- Acción: `C:\php\php.exe`, con argumentos `artisan schedule:run` y
  «Iniciar en» la carpeta del proyecto.

La tarea atiende la cola de trabajos (correos y paquetes ZIP grandes del
portal). También ejecuta lo programado:

- copias de seguridad;
- avisos de vencimiento de patrones y de equipos de clientes;
- limpieza de paquetes del portal y de bitácoras.

En el panel, **Estado del sistema** marca falla si la tarea lleva más de
5 minutos sin correr.

## 5. Actualizar a una versión nueva

Usa el script `actualizar.ps1` de la raíz del proyecto, en una consola de
PowerShell abierta como administrador:

```powershell
cd D:\Sitios\metrologia
powershell -ExecutionPolicy Bypass -File .\actualizar.ps1 -Php C:\php\php.exe -GrupoIIS MetroLab
```

El script hace lo siguiente:

1. Se detiene si hay archivos modificados en el servidor o si no hay una
   versión nueva.
2. Saca una copia de la base de datos con `backup:run --only-db`. Para eso
   necesita `DB_DUMP_BINARY_PATH` en el `.env`.
3. Activa el modo mantenimiento.
4. Descarga el código, instala las dependencias y compila el frontend, esto
   último solo si cambió.
5. Ejecuta las migraciones y el seeder de permisos.
6. Regenera las cachés, reinicia la cola y recicla el grupo de aplicaciones.
7. Quita el mantenimiento y ejecuta `sistema:revisar`.

Opciones: `-OmitirRespaldo`, `-CompilarFrontend`, `-Forzar` (ejecuta todo
aunque no haya cambios) y `-Rama`. Si un paso falla, el sitio queda en
mantenimiento y el script muestra cómo volver a la versión anterior. El
registro queda en `storage\logs\actualizacion-*.log`.

Los pasos equivalentes, a mano:

```powershell
php artisan down
git pull
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan db:seed --class=RolesPermissionsSeeder --force
php artisan optimize
php artisan filament:optimize
php artisan up
```

El seeder de permisos se puede volver a ejecutar: solo agrega lo nuevo.

## 6. Comprobaciones después de instalar

- `php artisan sistema:revisar` no debe mostrar fallas.
- Entra en `/admin` con Microsoft 365 y en `/portal` con una cuenta de
  cliente.
- Abre `/v` y una URL corta `/s/MET-…` desde el celular.
- Prueba el modo campo:
  1. Abre `/admin/campo` en el celular y descarga el trabajo.
  2. Activa el modo avión y vuelve a abrir la página: debe cargar.
  3. Captura una medición y sincroniza al volver la señal.
- Descarga un certificado, un acta y una etiqueta, e imprime la etiqueta en
  la impresora real: el QR debe escanear y el texto pequeño debe salir
  nítido.
- Comprueba el correo con `php artisan correo:comprobar persona@confipetrol.com` o desde
  **Configuración**.
