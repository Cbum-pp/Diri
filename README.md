# DIRI

Aplicación web para preparar trámites en La Paz. La persona elige un trámite, indica su ubicación y marca los documentos vigentes que ya tiene. DIRI incorpora la obtención de los requisitos pendientes al recorrido y organiza la visita final.

Esta es la versión reconstruida del proyecto, desarrollada con PHP estricto y MVC propio. Las versiones anteriores y sus contribuciones permanecen en el historial de Git.

## Tecnologías

- PHP 8.0 o superior, con PDO MySQL, cURL y mbstring.
- MySQL/MariaDB y Apache mediante XAMPP.
- HTML, JavaScript y CSS propio, sin frameworks.
- OpenStreetMap y el servicio peatonal OSRM de FOSSGIS para el mapa y las conexiones a pie.
- Enlaces de Google Maps para abrir las paradas en el orden planificado.

## Instalación en XAMPP

1. Iniciar Apache y MySQL.
2. Clonar el repositorio en una carpeta llamada **DIRI2**:

   ```bash
   git clone https://github.com/anthonycchavez132-del/DIRI.git C:/xampp/htdocs/DIRI2
   ```

3. Importar `diri2.sql` desde phpMyAdmin en una instalación nueva, con la base `diri2` vacía. El archivo contiene la estructura, los triggers de auditoría y el catálogo; no contiene cuentas personales ni las auditorías de la instalación original.
4. Importar `procedimientos_reportes.sql` en phpMyAdmin. También se puede ejecutar en una base `diri2` ya instalada; crea los procedimientos que utilizan los reportes estadísticos.
5. Revisar `modelos/Conexion.php`: la configuración local usa MySQL en `127.0.0.1:3306`, base `diri2`, usuario `root` y contraseña vacía. Adaptarla si XAMPP utiliza otras credenciales.
6. Abrir **http://localhost/DIRI2/**. Si Apache usa otro puerto, incluirlo en la dirección.
7. Crear una cuenta desde el formulario de registro. Las cuentas nuevas tienen rol `usuario`.

Para habilitar un administrador en tu propia instalación, después de registrar su cuenta, ejecutar en phpMyAdmin sustituyendo el correo:

```sql
UPDATE usuarios
SET rol = 'administrador'
WHERE correo = 'correo-de-tu-cuenta';
```

El nombre local `DIRI2` corresponde a la ruta de las cookies de sesión configurada en `index.php`. El repositorio público conserva el nombre DIRI.

## Funcionalidad actual

- Registro e inicio de sesión, contraseñas almacenadas con `password_hash` y comprobadas con `password_verify`.
- Roles de usuario y administrador, protección CSRF y validaciones del servidor.
- Administración de usuarios con confirmación y eliminación lógica; se bloquea el acceso de las cuentas inactivas.
- Catálogo con diez trámites básicos y fuentes consultadas.
- Gestión administrativa de trámites, documentos, establecimientos, gestiones y horarios; desactivación lógica de registros.
- Selección de documentos disponibles para omitir pasos de obtención.
- Planificación de visitas con dependencias, esperas entre días y horarios configurados.
- La salida se establece automáticamente con la fecha y hora actuales de La Paz al calcular el recorrido.
- Comparación de recorridos: menor distancia y tiempo estimado como desempate. La búsqueda tiene un límite de tiempo y avisa si no completó toda la comparación.
- Mapa con paradas numeradas y enlaces a Google Maps por tramos y visitas.
- Interfaz adaptable a celulares y hojas CSS separadas por responsabilidad.
- Navegación interna con botones para volver a los listados, ir al inicio y continuar los procesos mediante sus formularios. Las acciones de guardar y eliminar no se repiten al utilizar estos enlaces de regreso.

Los casos especiales se indican en la descripción de cada trámite. Los lugares sin horario publicado requieren confirmación; los tiempos de atención no registrados hacen que la finalización sea una estimación mínima. El mapa y el cálculo peatonal requieren conexión a Internet. Google Maps recalcula los caminos al abrir sus enlaces.

## Organización MVC

```text
DIRI2/
  index.php          Entrada y selección de controladores
  controladores/     Recepción de solicitudes, validaciones y respuestas
  modelos/           Conexión, consultas y reglas del recorrido
  vistas/            Pantallas HTML y su presentación
  publico/           Estilos generales y por módulo
  diri2.sql          Estructura y catálogo para una instalación nueva
```

La base contiene doce tablas: `usuarios`, `tramites`, `documentos`, `tramite_documentos`, `gestiones`, `gestion_dependencias`, `establecimientos`, `gestion_establecimientos`, `horarios`, `auditorias`, `intentos_acceso` y `recuperaciones_cuenta`.

## Validaciones y seguridad

- **Validaciones:** `controladores/UsuarioController.php`, método `registro()`: nombres, correo, longitud de contraseña, confirmación y correo duplicado. El servidor rechaza entradas inválidas aunque se evite la validación HTML.
- **Datos personales:** nombre y apellidos admiten letras, espacios, guiones y apóstrofes; cada campo requiere al menos tres letras y admite hasta 50 caracteres. El apellido materno es opcional.
- **Inicio de sesión:** correo válido, contraseña obligatoria, verificación del hash y cuenta activa. Las credenciales incorrectas y las cuentas inactivas reciben un mensaje general. Al iniciar sesión se renuevan el identificador de sesión y el token CSRF.
- **Eliminación de usuarios:** el administrador selecciona una cuenta y confirma la acción. El servidor exige POST, CSRF válido, confirmación explícita e identificador válido. Vuelve a comprobar el permiso del responsable dentro de una transacción, impide la eliminación de la propia cuenta y conserva al menos un administrador activo. La cuenta queda inactiva y el trigger registra el cambio.
- **Sesiones existentes:** cada solicitud protegida consulta el estado y el rol actuales en la base de datos; una cuenta desactivada pierde acceso aunque conserve una sesión anterior.
- **Otros formularios:** los controladores validan identificadores, longitudes, estados y permisos. También se comprueban las coordenadas y fuentes de los establecimientos, los solapamientos de horarios y las dependencias entre gestiones.
- **Tipos estrictos:** `declare(strict_types=1)` en los archivos PHP. `modelos/Usuario.php`, método `crear()`, declara parámetros `string`, un apellido opcional `?string` y retorno `int`.
- **Estructuras de datos:** `modelos/Recorrido.php` usa arreglos asociativos para documentos y gestiones, matrices de distancias y duraciones, y relaciones de dependencias que representan un grafo dirigido. `explorar()` recorre alternativas de forma recursiva respetando sus requisitos previos.
- **Persistencia:** `modelos/Usuario.php` utiliza consultas preparadas PDO para insertar y consultar usuarios.
- **Auditorías:** los triggers de las tablas de negocio registran cambios en `auditorias`. Las contraseñas no se incluyen en el contenido de esas auditorías.

## Acceso y estadísticas

- El inicio de sesión permite cinco verificaciones fallidas por correo en cinco minutos. El sexto intento se bloquea aunque se abra otra sesión. También se limita el número de fallos por IP. El tiempo de bloqueo depende de cuándo caduquen los intentos anteriores.
- `intentos_acceso` registra los resultados y las fechas en UTC. Los correos se identifican mediante SHA-256 y las contraseñas nunca se guardan en ese registro.
- En Administración → Reportes estadísticos se consultan los totales actuales de usuarios, trámites y establecimientos, los registros por día y los resultados de acceso del período elegido. El reporte admite descarga CSV e impresión.
- Los procedimientos `sp_diri2_resumen_catalogo()` y `sp_diri2_intentos_login(desde, hasta)` agrupan los estados del catálogo y los intentos de acceso; `modelos/Estadistica.php` los llama para construir los reportes.
- En Iniciar sesión → Olvidé mi contraseña se solicita la recuperación. El enlace dura veinte minutos, se utiliza una sola vez y deja de ser válido al solicitar otro. En la base solo se guarda su hash. Al restablecer la contraseña, las sesiones anteriores pierden acceso.

## Correo de recuperación

El archivo privado `configuracion_correo.php` está excluido de Git. Si no existe en una instalación nueva, créalo con esta configuración y completa los datos del remitente:

```php
<?php

declare(strict_types=1);

return [
    'habilitado' => true,
    'host' => 'smtp.gmail.com',
    'puerto' => 587,
    'seguridad' => 'tls',
    'usuario' => 'tu-correo@gmail.com',
    'clave' => 'TU_CONTRASENA_DE_APLICACION',
    'remitente' => 'tu-correo@gmail.com',
    'url_recuperacion' => 'http://localhost/DIRI2/index.php?pagina=restablecer_contrasena',
];
```

Para Gmail, activa la verificación en dos pasos y genera una contraseña de aplicación en https://myaccount.google.com/apppasswords. Usa esa clave en `clave`. También puedes suministrarla mediante la variable de entorno `DIRI_SMTP_PASSWORD`, como está preparado en el archivo local. Ajusta la URL al puerto y carpeta de la instalación; en un servidor público utiliza HTTPS. No publiques las credenciales.

El envío permanece desactivado hasta configurar un remitente real. La pantalla informa cuando falta la configuración. Después de activarlo, comprueba la llegada del mensaje y revisa el correo no deseado. Los fallos de entrega se registran sin contraseñas ni tokens en el registro de PHP.

Los enlaces `localhost` deben abrirse en el equipo donde corre XAMPP. Para abrirlos desde otro dispositivo se necesita una dirección accesible hacia esa instalación.

## Integrantes

- Anthony Chavez Coronado.
- Sebastian Peñarrieta Peña.
- Abel Daniel Osco Aquino.
