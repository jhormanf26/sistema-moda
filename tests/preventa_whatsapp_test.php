<?php
/**
 * Prueba unitaria TDD para el módulo de Pre-ventas desde WhatsApp:
 * - Registro sin asignar cliente ni descontar stock
 * - Descarte ("No se vendió")
 * - Conversión a venta real (cliente asignado, forma de pago, ventas, venta_detalles, stock y kardex)
 * - Integración en TiendaController, tienda/index.php, PreventaController, vista y menú
 */

$root = __DIR__ . '/..';
$modelPath = $root . '/app/models/Preventa.php';
$ctrlPath = $root . '/app/controllers/PreventaController.php';
$viewPath = $root . '/app/views/preventas/index.php';

if (!is_file($modelPath)) {
    echo "FAIL: No existe app/models/Preventa.php.\n";
    exit(1);
}

require_once $modelPath;
require_once $root . '/app/models/Venta.php';

// Crear BD SQLite en memoria replicando el esquema necesario
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec("
    CREATE TABLE sucursales (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE usuarios (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        email TEXT NOT NULL,
        password TEXT NOT NULL,
        rol TEXT DEFAULT 'admin',
        sucursal_id INTEGER DEFAULT 1,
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
        nombre TEXT NOT NULL,
        precio_venta REAL NOT NULL,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE producto_variantes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        producto_id INTEGER NOT NULL,
        talla TEXT NOT NULL,
        color TEXT NOT NULL
    );
    CREATE TABLE inventario_sucursales (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        sucursal_id INTEGER NOT NULL,
        variante_id INTEGER NOT NULL,
        stock_actual INTEGER DEFAULT 0
    );
    CREATE TABLE combos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        precio REAL NOT NULL,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE combo_items (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        combo_id INTEGER NOT NULL,
        producto_id INTEGER NOT NULL,
        cantidad INTEGER NOT NULL DEFAULT 1
    );
    CREATE TABLE ventas (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        usuario_id INTEGER NOT NULL,
        cliente_id INTEGER DEFAULT 1,
        sucursal_id INTEGER NOT NULL DEFAULT 1,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        total REAL,
        forma_pago TEXT DEFAULT 'efectivo',
        estado TEXT DEFAULT 'completada'
    );
    CREATE TABLE venta_detalles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        venta_id INTEGER NOT NULL,
        variante_id INTEGER NOT NULL,
        cantidad INTEGER NOT NULL,
        precio_unitario REAL,
        subtotal REAL
    );
    CREATE TABLE kardex (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        variante_id INTEGER NOT NULL,
        tipo TEXT NOT NULL,
        cantidad INTEGER NOT NULL,
        descripcion TEXT,
        usuario_id INTEGER,
        fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
        sucursal_id INTEGER NOT NULL DEFAULT 1
    );
");

$pdo->exec("INSERT INTO sucursales (id, nombre) VALUES (1, 'Principal')");
$pdo->exec("INSERT INTO usuarios (id, nombre, email, password, rol, sucursal_id) VALUES (3, 'Admin', 'admin@tienda.com', 'hash', 'admin', 1)");
$pdo->exec("INSERT INTO clientes (id, nombre, documento) VALUES (1, 'Público General', '00000000'), (2, 'Ana Sofía', '10987654')");
$pdo->exec("INSERT INTO productos (id, nombre, precio_venta) VALUES (10, 'Iluminador', 14500), (11, 'Labial Velvet', 20000)");
$pdo->exec("INSERT INTO producto_variantes (id, producto_id, talla, color) VALUES (100, 10, 'Única', 'Perla'), (101, 11, 'Tono 01', 'Rojo')");
$pdo->exec("INSERT INTO inventario_sucursales (sucursal_id, variante_id, stock_actual) VALUES (1, 100, 10), (1, 101, 5)");
$pdo->exec("INSERT INTO combos (id, nombre, precio) VALUES (50, 'Combo Glow', 30000)");
$pdo->exec("INSERT INTO combo_items (combo_id, producto_id, cantidad) VALUES (50, 10, 1), (50, 11, 1)");

$preventaModel = new Preventa($pdo);

// 1. Registrar pre-venta 1 para descartar
$pv1 = $preventaModel->registrar([
    ['producto_id' => 10, 'variante_id' => 100, 'nombre' => 'Iluminador (Perla)', 'cantidad' => 2, 'precio' => 14500],
]);
if (empty($pv1['id']) || $pv1['codigo'] !== 'PV-000001') {
    echo "FAIL: No se generó correctamente el registro de pre-venta.\n";
    exit(1);
}

$rowPv1 = $preventaModel->obtenerPorId((int) $pv1['id']);
if ($rowPv1['estado'] !== 'pendiente' || $rowPv1['cliente_id'] !== null) {
    echo "FAIL: La pre-venta debe crearse en estado 'pendiente' y sin cliente asignado.\n";
    exit(1);
}

$stockAntes = (int) $pdo->query("SELECT stock_actual FROM inventario_sucursales WHERE variante_id = 100")->fetchColumn();
if ($stockAntes !== 10) {
    echo "FAIL: La pre-venta no debe descontar stock hasta confirmarse como venta.\n";
    exit(1);
}

// 2. Descartar ("No se vendió")
$descartada = $preventaModel->descartar((int) $pv1['id'], 3);
if (!$descartada) {
    echo "FAIL: No se pudo marcar la pre-venta como descartada.\n";
    exit(1);
}
if (count($preventaModel->listarPorEstado('pendiente')) !== 0) {
    echo "FAIL: Una pre-venta descartada debe desaparecer de pendientes.\n";
    exit(1);
}

// 3. Registrar pre-venta 2 (producto + combo) y concretar como venta real con cliente asignado
$pv2 = $preventaModel->registrar([
    ['producto_id' => 10, 'variante_id' => 100, 'nombre' => 'Iluminador (Perla)', 'cantidad' => 1, 'precio' => 14500],
    ['combo_id' => 50, 'es_combo' => 1, 'nombre' => 'Combo Glow', 'cantidad' => 1, 'precio' => 30000],
]);

$resVenta = $preventaModel->concretarVenta((int) $pv2['id'], [
    'usuario_id' => 3,
    'cliente_id' => 2,
    'sucursal_id' => 1,
    'forma_pago' => 'contraentrega',
]);

if (empty($resVenta['status']) || empty($resVenta['id_venta'])) {
    echo "FAIL: concretarVenta() debió registrar la venta real. Error: " . ($resVenta['message'] ?? '') . "\n";
    exit(1);
}

$ventaId = (int) $resVenta['id_venta'];
$ventaRow = $pdo->query("SELECT * FROM ventas WHERE id = {$ventaId}")->fetch(PDO::FETCH_ASSOC);
if (!$ventaRow || (int) $ventaRow['cliente_id'] !== 2 || $ventaRow['forma_pago'] !== 'contraentrega' || (float) $ventaRow['total'] !== 44500.0) {
    echo "FAIL: La venta generada desde pre-venta no guardó cliente, forma de pago o total esperado.\n";
    exit(1);
}

$stockVar100 = (int) $pdo->query("SELECT stock_actual FROM inventario_sucursales WHERE variante_id = 100")->fetchColumn();
$stockVar101 = (int) $pdo->query("SELECT stock_actual FROM inventario_sucursales WHERE variante_id = 101")->fetchColumn();
if ($stockVar100 !== 8 || $stockVar101 !== 4) {
    echo "FAIL: El stock no se descontó correctamente tras concretar la pre-venta (100={$stockVar100}, 101={$stockVar101}).\n";
    exit(1);
}

$kardexCount = (int) $pdo->query("SELECT COUNT(*) FROM kardex WHERE tipo = 'salida'")->fetchColumn();
if ($kardexCount < 3) {
    echo "FAIL: Deben registrarse salidas en kardex para todos los ítems de la venta.\n";
    exit(1);
}

$pv2Final = $preventaModel->obtenerPorId((int) $pv2['id']);
if ($pv2Final['estado'] !== 'vendida' || (int) $pv2Final['venta_id'] !== $ventaId || (int) $pv2Final['cliente_id'] !== 2) {
    echo "FAIL: La pre-venta concretada debe quedar marcada como 'vendida' con su venta_id y cliente_id.\n";
    exit(1);
}

// 4. Verificar archivos de controlador, vista, menú, tienda y respaldo
if (!is_file($ctrlPath) || !is_file($viewPath)) {
    echo "FAIL: Faltan PreventaController.php o app/views/preventas/index.php.\n";
    exit(1);
}

$tiendaCtrl = file_get_contents($root . '/app/controllers/TiendaController.php');
$tiendaView = file_get_contents($root . '/app/views/tienda/index.php');
$menuSrc = file_get_contents($root . '/app/views/layouts/menu_items.php');
$backupSrc = file_get_contents($root . '/app/core/SystemBackupService.php');

if (strpos($tiendaCtrl, 'registrarPreventa') === false || strpos($tiendaView, 'tienda/registrarPreventa') === false) {
    echo "FAIL: TiendaController y tienda/index.php deben registrar la pre-venta al enviar por WhatsApp.\n";
    exit(1);
}

if (strpos($menuSrc, '/preventa/index') === false) {
    echo "FAIL: El menú administrativo debe incluir enlace a /preventa/index.\n";
    exit(1);
}

if (strpos($backupSrc, "'preventas'") === false || strpos($backupSrc, "'preventa_detalles'") === false) {
    echo "FAIL: SystemBackupService debe contemplar las tablas preventas y preventa_detalles.\n";
    exit(1);
}

echo "SUCCESS: Flujo completo de pre-ventas WhatsApp, descarte y conversión a venta validado correctamente.\n";
exit(0);
