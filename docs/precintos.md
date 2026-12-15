# Modulo de precintos de seguridad

Control serializado de precintos (`P_CORREA` y `P_BOTELLA`) construido a partir del
libro `INVENTARIO Y CONTROL DE PRECINTOS .xlsx`. El modulo es independiente del
inventario fisico y del inventario legacy basado en `items`: no modifica esas tablas
ni reutiliza sus movimientos.

## Alcance

- Cada precinto es un serial unico por producto. Se conserva el serial original y una
  version normalizada para comparaciones (`A7723`, `a-7723` y `7723` cruzan igual).
- Las regionales son la tabla `cities` (`city_id`). `BOGOTA` es la regional compradora
  por configuracion (`config/precintos.php`).
- Los clientes son la tabla `customers`. Si un cliente del libro no existe se crea con
  los datos minimos que exige la tabla.
- El stock es calculado, no almacenado: se agrega desde compras, traslados y salidas.

## Tablas

| Tabla | Contenido |
| --- | --- |
| `precinto_products` | `P_CORREA` (bolsa) y `P_BOTELLA` (caja). |
| `precinto_packages` | 15 bolsas y 41 cajas del libro. |
| `precintos` | Un registro por serial, con estado y regional actual. |
| `precinto_purchases` | Compras e inventario inicial con rango de seriales. |
| `precinto_movements` | Una fila por precinto movido (cliente, placa o regional). |
| `precinto_counts` | Conteo fisico por producto, regional y fecha. |
| `precinto_vehicles` | Catalogo de placas y conductores. |
| `precinto_requesters` | Solicitantes normalizados. |
| `precinto_imports` / `precinto_import_errors` | Historial y detalle de importaciones. |

`precinto_movements.precinto_id` es unico: un precinto no puede tener dos movimientos.
El libro original tenia un serial repetido; el importador conserva el primero y reporta
la fila duplicada.

## Formula de stock

La formula replica la hoja `STOCK POR SEDE` del libro:

```
stock(city) =
    compras(city)
  + filas cuyo REGIONAL DESTINO = city y origen distinto
  - filas cuyo REGIONAL QUE DA SALIDA = city
  - filas cuyo origen = city y destino distinto
```

Consecuencias:

- Un traslado a regional descuenta de la regional origen de inmediato.
- El precinto trasladado suma al stock de la regional destino y permanece alli hasta
  que se registre su salida a cliente o placa desde esa regional.
- Las filas de cliente/placa con destino distinto al origen cuentan como salida del
  origen y como ingreso del destino, igual que el modelo del libro. Esto es intencional
  para reproducir el Excel y se refleja en la comparacion de referencia.

## Flujo regional

- Las compras crean empaques (`precinto_purchase_groups`) con sus precintos en la zona
  `BLOQUEOS`. Los traslados mueven el empaque completo a la zona `REGIONAL` y dejan los
  precintos en estado `EN_REGIONAL` en la regional destino.
- Un usuario regional solo ve el tab **Regionales**. Su regional se toma de
  `users.regional` y el servidor fuerza ese origen; no puede registrar traslados a otra
  regional ni elegir un origen distinto.
- El modal **Registrar salida** permite elegir producto, empaque y rol. Cliente y
  Placa / vehiculo funcionan como autocompletados: al escribir muestran en tiempo real las
  coincidencias parciales (sin distinguir mayusculas ni tildes), se pueden elegir con clic
  o teclado y tienen boton **Limpiar**. Al seleccionar un empaque se consultan sus
  precintos disponibles y se marcan los seriales individuales que salen (tambien se pueden
  escanear o escribir por rango).
- **Cargar documento** abre un modal con archivo obligatorio. Se pueden seleccionar una o
  varias salidas para agruparlas bajo el mismo soporte, o marcar una sola para un documento
  por precinto.
- La tabla de la regional muestra ingresos, precintos disponibles y salidas, con el estado
  del documento. Los traslados pendientes dejan de contarse cuando el precinto ya salio.

La comparacion contra el libro se muestra en el tablero y en el reporte de importacion.
El unico valor que difiere en 1 unidad (`P_CORREA` en `BOGOTA`) corresponde al serial
duplicado que el Excel cuenta dos veces y el modelo relacional cuenta una sola vez.

## Bajas de precintos

Desde `/precintos/custodia` (permiso `precintos.administrar`) se reportan bajas de uno o
varios precintos:

- **Daño**: mantiene el flujo actual; el precinto queda en estado `DANADO`.
- **Pérdida o hurto**: el precinto queda en estado `PERDIDO`. Al elegir esta opción el
  modal permite adjuntar el documento de baja (denuncia o soporte).
- El documento se guarda en el disco `public` (carpeta `precintos_bajas`) y queda
  disponible en la columna **Documento** de la tabla de bajas y en la columna
  **Documento** de la trazabilidad regional.
- Un precinto solo puede darse de baja una vez y sigue bloqueándose si su salida ya está
  completa (`support_returned`).

## Permisos

| Permiso | Uso |
| --- | --- |
| `precintos.ver` | Stock, movimientos, custodia, compras, bloqueos, regionales, conteos. |
| `precintos.registrar` | Compras, salidas, soportes. |
| `precintos.traslados` | Reservado para traslados a regionales. |
| `precintos.salida_regional` | Registrar salidas y documentos de la regional. |
| `precintos.conteos` | Registrar conteos fisicos. |
| `precintos.importar` | Importar Excel y ver reportes. |
| `precintos.administrar` | Exportar stock y administrar el modulo. |

Los roles `ADMINISTRADOR`, `SUPERADMIN` y `SUPER_ADMIN` reciben todos los permisos. Los
roles que ya tenian `inventories.view` reciben `precintos.ver`. El rol `PRECINTOS_ADMIN`
recibe los siete permisos del modulo y puede descargar la plantilla de vehiculos con
`precintos.administrar` sin requerir `precintos.importar`. Si se le otorgan
`customers.view` y `customers.manage`, tambien puede entrar a `/customers` y crear o
editar clientes sin salir del contexto de Precintos. Para este rol los clientes nuevos
siempre quedan con tipo `NO_APLICA`, no puede cambiar el tipo de un cliente existente y
tampoco puede eliminarlos aunque tenga `customers.manage`.

## Rutas

Prefijo `/precintos`, nombres `precintos.*`:

- `GET /` stock por regional y comparacion con el libro.
- `GET /movimientos` salidas a cliente/placa de todas las regionales.
- `GET /custodia` inventario de bodega por empaque.
- `GET /compras` y `GET|POST /compras/crear` compras e inventario inicial.
- `GET /salidas/crear` y `POST /salidas` salidas a cliente, placa o regional.
- `POST /soportes` carga del documento de soporte.
- `GET /regionales` movimientos de la regional (ingresos, disponibles y salidas).
- `GET /grupos/{group}/precintos` precintos disponibles dentro de un empaque.
- `POST /custodia/danos` reporte de baja por daño o pérdida/hurto.
- `GET /custodia/bajas/{report}/documento` descarga del documento de baja.
- `GET /custodia/exportar` CSV de inventario por precinto.
- `GET|POST /importar`, `GET /importaciones/{id}`, `GET /importaciones/{id}/errores`.

## Instalacion

Las migraciones legacy del proyecto tienen un conflicto conocido no relacionado con este
modulo (`sms_logs` ya existe). Por eso las migraciones nuevas se aplican por ruta:

```bash
php artisan migrate --path=database/migrations/2026_12_04_000001_create_precinto_inventory_tables.php --force
php artisan migrate --path=database/migrations/2026_12_04_000002_add_precinto_permissions.php --force
php artisan precintos:setup
```

`precintos:setup` crea productos, embalajes y solicitantes base. Con `--demo` agrega una
compra y una salida de ejemplo.

## Importacion

```bash
# Simulacion: valida, calcula el stock y no escribe datos de inventario
php artisan precintos:importar "ruta/al/libro.xlsx" --simular

# Importacion real e idempotente
php artisan precintos:importar "ruta/al/libro.xlsx" --chunk=500

# Asociar el registro a un usuario
php artisan precintos:importar "ruta/al/libro.xlsx" --user=1
```

Tambien esta disponible en `/precintos/importar` con carga de archivo, modo simulacion,
plantilla y descarga de errores en CSV.

El importador:

- Detecta la fila de encabezados de cada hoja aunque haya titulos o metadatos arriba.
- Lee las hojas `CUSTODIA PRECINTOS`, `INVENTARIOS-ENTRADA`,
  `INVENTARIO DE SALIDAS`, `PRODUCTOS`, `DATOS DE CONDUCTORES` y `CONDUCTORES`.
- Procesa por bloques (`--chunk`, 500 por defecto) y usa `insertOrIgnore`/`updateOrCreate`
  con claves naturales para poder re-ejecutarse sin duplicar.
- No calcula formulas del libro: lee los valores almacenados, de modo que las referencias
  estructuradas (`Tabla7`, `Tabla132223`) no rompen la carga.
- En simulacion no crea productos, embalajes, clientes, vehiculos, precintos, compras,
  movimientos ni conteos. Solo deja el registro de importacion y su reporte.

## Incidencias de datos reportadas

El libro contiene, entre otras, las siguientes incidencias que quedan en el reporte:

- Seriales de salida que no existen en custodia: se crean marcados `no_custody` para no
  perder trazabilidad.
- Serial repetido en `INVENTARIO DE SALIDAS`.
- Serie vacia en una fila de salida.
- 14 placas con formato invalido.
- 48 discrepancias de embalaje entre custodia y salida.
- Clientes del libro que no existian en `customers`.
- El stock negativo de Bogota en botellas: el libro entrega mas precintos de los que
  registra como comprados. El sistema conserva el valor calculado y lo muestra como
  alerta, sin inventar compras.

## Pruebas

```bash
php artisan test tests/Feature/PrecintoInventoryTest.php
php artisan test tests/Feature/PrecintoImportTest.php
```

Las pruebas usan `DatabaseTransactions`, por lo que requieren las tablas ya migradas y
no alteran los datos existentes.
