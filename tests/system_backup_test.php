<?php
/**
 * Prueba unitaria TDD para el servicio de respaldo y restauración completa (SystemBackupService)
 * y su integración en ConfigController y config/index.php.
 */

$root = __DIR__ . '/..';
$servicePath = $root . '/app/core/SystemBackupService.php';

if (!is_file($servicePath)) {
    echo "FAIL: No existe app/core/SystemBackupService.php.\n";
    exit(1);
}

require_once $servicePath;

// 1. Preparar BD SQLite en memoria y directorio temporal simulando public/
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec('PRAGMA foreign_keys = ON;');

$pdo->exec("
    CREATE TABLE empresa (
        id INTEGER PRIMARY KEY,
        nombre TEXT,
        ruc TEXT,
        direccion TEXT,
        telefono TEXT,
        email TEXT,
        mensaje_ticket TEXT,
        logo TEXT,
        moneda TEXT,
        licencia_token TEXT
    );
    CREATE TABLE sucursales (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        direccion TEXT,
        telefono TEXT,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE usuarios (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        email TEXT NOT NULL,
        password TEXT NOT NULL,
        rol TEXT DEFAULT 'vendedor',
        sucursal_id INTEGER DEFAULT 1,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE categorias (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        descripcion TEXT,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE proveedores (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ruc TEXT,
        razon_social TEXT NOT NULL,
        telefono TEXT,
        correo TEXT,
        direccion TEXT,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE clientes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        documento TEXT,
        telefono TEXT,
        correo TEXT,
        direccion TEXT,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE productos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        codigo_barras_base TEXT,
        nombre TEXT NOT NULL,
        descripcion TEXT,
        activo INTEGER DEFAULT 1,
        categoria_id INTEGER,
        precio_compra REAL,
        precio_venta REAL,
        imagen TEXT,
        FOREIGN KEY (categoria_id) REFERENCES categorias(id)
    );
    CREATE TABLE producto_variantes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        producto_id INTEGER NOT NULL,
        talla TEXT NOT NULL,
        color TEXT NOT NULL,
        stock_actual INTEGER DEFAULT 0,
        stock_minimo INTEGER DEFAULT 5,
        codigo_barras_variante TEXT,
        FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
    );
    CREATE TABLE producto_imagenes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        producto_id INTEGER NOT NULL,
        ruta_imagen TEXT NOT NULL,
        es_principal INTEGER DEFAULT 0,
        FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
    );
    CREATE TABLE inventario_sucursales (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        sucursal_id INTEGER NOT NULL,
        variante_id INTEGER NOT NULL,
        stock_actual INTEGER DEFAULT 0,
        stock_minimo INTEGER DEFAULT 5,
        FOREIGN KEY (sucursal_id) REFERENCES sucursales(id),
        FOREIGN KEY (variante_id) REFERENCES producto_variantes(id) ON DELETE CASCADE
    );
    CREATE TABLE combos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        descripcion TEXT,
        precio REAL NOT NULL DEFAULT 0,
        imagen TEXT,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE combo_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        combo_id INTEGER NOT NULL,
        producto_id INTEGER NOT NULL,
        cantidad INTEGER NOT NULL DEFAULT 1,
        FOREIGN KEY (combo_id) REFERENCES combos(id) ON DELETE CASCADE,
        FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE CASCADE
    );
");

// Insertar datos semilla completos
$pdo->exec("INSERT INTO empresa (id, nombre, ruc, direccion, telefono, email, mensaje_ticket, logo, moneda, licencia_token) VALUES (1, 'YERALIN SHOP', '1099887766', 'Calle 10', '3158572338', 'hola@yeralin.com', 'Gracias', 'uploads/logos/logo1.png', '$', 'TOKEN-PROD')");
$pdo->exec("INSERT INTO sucursales (id, nombre, direccion, telefono, activo) VALUES (1, 'Principal', 'Centro', '3001112233', 1)");
$pdo->exec("INSERT INTO usuarios (id, nombre, email, password, rol, sucursal_id, activo) VALUES (3, 'Admin', 'admin@yeralin.com', 'hash123', 'admin', 1, 1)");
$pdo->exec("INSERT INTO categorias (id, nombre, descripcion, activo) VALUES (1, 'Iluminadores', 'Brillo facial', 1), (2, 'Accesorios', 'Aretes y moños', 1)");
$pdo->exec("INSERT INTO proveedores (id, ruc, razon_social, activo) VALUES (1, '900123', 'Beauty Proveedor', 1)");
$pdo->exec("INSERT INTO clientes (id, nombre, documento, telefono, activo) VALUES (1, 'Laura Gómez', '10203040', '3100001122', 1)");
$pdo->exec("INSERT INTO productos (id, codigo_barras_base, nombre, descripcion, activo, categoria_id, precio_compra, precio_venta, imagen) VALUES (10, 'ILU-01', 'Iluminador Arcoiris', 'Glow', 1, 1, 10000, 14500, 'uploads/productos/prod1.png')");
$pdo->exec("INSERT INTO producto_variantes (id, producto_id, talla, color, codigo_barras_variante) VALUES (20, 10, 'Única', 'Perla', '10-UNI-PER')");
$pdo->exec("INSERT INTO producto_imagenes (id, producto_id, ruta_imagen, es_principal) VALUES (30, 10, 'uploads/productos/prod1.png', 1)");
$pdo->exec("INSERT INTO inventario_sucursales (id, sucursal_id, variante_id, stock_actual) VALUES (40, 1, 20, 8)");
$pdo->exec("INSERT INTO combos (id, nombre, descripcion, precio, imagen, activo) VALUES (5, 'Kit Glow', 'Combo especial', 25000, 'uploads/combos/combo1.png', 1)");
$pdo->exec("INSERT INTO combo_items (id, combo_id, producto_id, cantidad) VALUES (6, 5, 10, 1)");

$tmpBase = sys_get_temp_dir() . '/sm_backup_test_' . uniqid();
$publicDir = $tmpBase . '/public';
@mkdir($publicDir . '/uploads/productos', 0777, true);
@mkdir($publicDir . '/uploads/combos', 0777, true);
@mkdir($publicDir . '/uploads/logos', 0777, true);

file_put_contents($publicDir . '/uploads/productos/prod1.png', 'PNGDATA_PROD1');
file_put_contents($publicDir . '/uploads/combos/combo1.png', 'PNGDATA_COMBO1');
file_put_contents($publicDir . '/uploads/logos/logo1.png', 'PNGDATA_LOGO1');

$backupZip = $tmpBase . '/respaldo.zip';
$service = new SystemBackupService($pdo, $publicDir);
$meta = $service->crearArchivoRespaldo($backupZip);

if (!is_file($backupZip) || filesize($backupZip) < 100) {
    echo "FAIL: No se generó el archivo ZIP de respaldo.\n";
    exit(1);
}

$zip = new ZipArchive();
if ($zip->open($backupZip) !== true || $zip->locateName('backup.json') === false || $zip->locateName('files/uploads/productos/prod1.png') === false) {
    echo "FAIL: El ZIP generado no contiene backup.json ni las imágenes esperadas.\n";
    exit(1);
}
$zip->close();

// 2. Simular pérdida total de datos e imágenes
$pdo->exec('PRAGMA foreign_keys = OFF;');
foreach (['combo_items', 'combos', 'inventario_sucursales', 'producto_imagenes', 'producto_variantes', 'productos', 'clientes', 'proveedores', 'categorias', 'usuarios', 'sucursales'] as $t) {
    $pdo->exec("DELETE FROM {$t}");
}
$pdo->exec("UPDATE empresa SET nombre = 'TIENDA VACIA', moneda = 'X' WHERE id = 1");
$pdo->exec('PRAGMA foreign_keys = ON;');

@unlink($publicDir . '/uploads/productos/prod1.png');
@unlink($publicDir . '/uploads/combos/combo1.png');
@unlink($publicDir . '/uploads/logos/logo1.png');

// 3. Validar rechazo de archivo corrupto sin dañar datos actuales
$badFile = $tmpBase . '/invalido.json';
file_put_contents($badFile, '{"incompleto": true}');
$falloControlado = false;
try {
    $service->restaurarDesdeArchivo($badFile);
} catch (RuntimeException $e) {
    $falloControlado = true;
}
if (!$falloControlado) {
    echo "FAIL: Un archivo inválido debió lanzar RuntimeException.\n";
    exit(1);
}

// 4. Restaurar desde el respaldo ZIP
$resumen = $service->restaurarDesdeArchivo($backupZip);

$empresaNombre = $pdo->query("SELECT nombre FROM empresa WHERE id = 1")->fetchColumn();
$prodNombre = $pdo->query("SELECT nombre FROM productos WHERE id = 10")->fetchColumn();
$catCount = (int) $pdo->query("SELECT COUNT(*) FROM categorias")->fetchColumn();
$cliNombre = $pdo->query("SELECT nombre FROM clientes WHERE id = 1")->fetchColumn();
$stock = (int) $pdo->query("SELECT stock_actual FROM inventario_sucursales WHERE variante_id = 20 AND sucursal_id = 1")->fetchColumn();
$comboProd = (int) $pdo->query("SELECT producto_id FROM combo_items WHERE combo_id = 5")->fetchColumn();

if ($empresaNombre !== 'YERALIN SHOP' || $prodNombre !== 'Iluminador Arcoiris' || $catCount !== 2 || $cliNombre !== 'Laura Gómez' || $stock !== 8 || $comboProd !== 10) {
    echo "FAIL: Los datos de la base de datos no se restauraron fielmente.\n";
    exit(1);
}

if (@file_get_contents($publicDir . '/uploads/productos/prod1.png') !== 'PNGDATA_PROD1' || @file_get_contents($publicDir . '/uploads/logos/logo1.png') !== 'PNGDATA_LOGO1') {
    echo "FAIL: Las imágenes del respaldo no se restauraron correctamente.\n";
    exit(1);
}

if (($resumen['tablas'] ?? 0) < 10 || ($resumen['archivos'] ?? 0) < 3) {
    echo "FAIL: El resumen retornado por restaurarDesdeArchivo() es incompleto.\n";
    exit(1);
}

// 5. Verificar integración en ConfigController y vista config/index.php
$ctrlSrc = file_get_contents($root . '/app/controllers/ConfigController.php');
$viewSrc = file_get_contents($root . '/app/views/config/index.php');

foreach (['exportarBackup', 'importarBackup', 'SystemBackupService'] as $token) {
    if (strpos($ctrlSrc, $token) === false) {
        echo "FAIL: ConfigController.php debe implementar '$token'.\n";
        exit(1);
    }
}

foreach (['/config/exportarBackup', '/config/importarBackup', 'archivo_backup'] as $uiToken) {
    if (strpos($viewSrc, $uiToken) === false) {
        echo "FAIL: app/views/config/index.php debe incluir '$uiToken'.\n";
        exit(1);
    }
}

echo "SUCCESS: Respaldo completo y restauración de datos e imágenes validados correctamente.\n";
exit(0);
