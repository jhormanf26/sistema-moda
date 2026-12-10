<?php
/**
 * Prueba unitaria para Producto::actualizar(), edición/creación/eliminación de variantes
 * y validaciones de subida en ProductoController::actualizar().
 */

$root = __DIR__ . '/..';
require_once $root . '/app/models/Producto.php';

// Crear BD SQLite en memoria replicando el esquema relevante
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec("
    CREATE TABLE sucursales (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        nombre TEXT NOT NULL,
        activo INTEGER DEFAULT 1
    );
    CREATE TABLE productos (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        codigo_barras_base TEXT NULL,
        nombre TEXT NOT NULL,
        descripcion TEXT NULL,
        activo INTEGER DEFAULT 1,
        categoria_id INTEGER NULL,
        precio_compra REAL NOT NULL DEFAULT 0,
        precio_venta REAL NOT NULL,
        imagen TEXT NULL
    );
    CREATE TABLE producto_variantes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        producto_id INTEGER NOT NULL,
        talla TEXT NOT NULL,
        color TEXT NOT NULL,
        codigo_barras_variante TEXT NULL
    );
    CREATE TABLE inventario_sucursales (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        sucursal_id INTEGER NOT NULL,
        variante_id INTEGER NOT NULL,
        stock_actual INTEGER DEFAULT 0,
        stock_minimo INTEGER DEFAULT 5
    );
    CREATE TABLE venta_detalles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        variante_id INTEGER NOT NULL
    );
    CREATE TABLE compra_detalles (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        variante_id INTEGER NOT NULL
    );
    CREATE TABLE kardex (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        variante_id INTEGER NOT NULL
    );
");

$pdo->exec("INSERT INTO sucursales (id, nombre, activo) VALUES (1, 'Principal', 1)");
$pdo->exec("INSERT INTO productos (id, codigo_barras_base, nombre, descripcion, categoria_id, precio_compra, precio_venta) VALUES (1, 'OLD01', 'Set Bioaqua', 'Desc', 1, 0, 25000)");
$pdo->exec("INSERT INTO producto_variantes (id, producto_id, talla, color, codigo_barras_variante) VALUES (10, 1, 'Única', 'Estándar', '1-UNI-EST'), (11, 1, 'Tono 01', 'Claro', '1-T01'), (12, 1, 'Tono Vendido', 'Oscuro', '1-VEN')");
$pdo->exec("INSERT INTO inventario_sucursales (sucursal_id, variante_id, stock_actual) VALUES (1, 10, 5), (1, 11, 2), (1, 12, 3)");
$pdo->exec("INSERT INTO venta_detalles (variante_id) VALUES (12)");

// Verificar inyección PDO y actualización completa (editar, agregar y eliminar variantes)
$modelo = new Producto($pdo);
$ok = $modelo->actualizar(
    1,
    [
        'nombre'        => 'Set Bioaqua Vitamina C',
        'codigo'        => '',
        'categoria'     => 1,
        'precio_compra' => '',
        'precio_venta'  => '30000',
        'descripcion'   => 'Kit hidratante',
    ],
    [
        ['id_variante' => 10, 'talla' => 'Tono Base', 'color' => 'Natural', 'stock' => 12, 'codigo' => 'BIO-VIT-C'],
    ],
    1,
    [
        ['talla' => 'Tono 02', 'color' => 'Dorado', 'stock' => 7, 'codigo' => 'BIO-02'],
    ],
    [11, 12]
);

if (!$ok) {
    echo "FAIL: Producto::actualizar() falló con edición/creación/eliminación de variantes.\n";
    exit(1);
}

$prodRow = $pdo->query("SELECT * FROM productos WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$var10   = $pdo->query("SELECT * FROM producto_variantes WHERE id = 10")->fetch(PDO::FETCH_ASSOC);
$var11   = $pdo->query("SELECT * FROM producto_variantes WHERE id = 11")->fetch(PDO::FETCH_ASSOC);
$var12   = $pdo->query("SELECT * FROM producto_variantes WHERE id = 12")->fetch(PDO::FETCH_ASSOC);
$varNew  = $pdo->query("SELECT * FROM producto_variantes WHERE codigo_barras_variante = 'BIO-02'")->fetch(PDO::FETCH_ASSOC);
$inv10   = $pdo->query("SELECT * FROM inventario_sucursales WHERE variante_id = 10 AND sucursal_id = 1")->fetch(PDO::FETCH_ASSOC);

if ($prodRow['codigo_barras_base'] !== null || (float) $prodRow['precio_compra'] !== 0.0) {
    echo "FAIL: Normalización de código o precio_compra falló.\n";
    exit(1);
}
if ($var10['talla'] !== 'Tono Base' || $var10['color'] !== 'Natural' || $var10['codigo_barras_variante'] !== 'BIO-VIT-C' || (int) $inv10['stock_actual'] !== 12) {
    echo "FAIL: No se actualizó correctamente la variante existente.\n";
    exit(1);
}
if ($var11 !== false) {
    echo "FAIL: La variante sin movimientos (id=11) debió eliminarse.\n";
    exit(1);
}
if ($var12 === false || !in_array(12, $modelo->getVariantesBloqueadas(), true)) {
    echo "FAIL: La variante con ventas asociadas (id=12) no debe eliminarse y debe reportarse bloqueada.\n";
    exit(1);
}
if (!$varNew || $varNew['talla'] !== 'Tono 02') {
    echo "FAIL: No se insertó la nueva variante agregada en edición.\n";
    exit(1);
}

$invNew = $pdo->query("SELECT stock_actual FROM inventario_sucursales WHERE variante_id = " . (int) $varNew['id'] . " AND sucursal_id = 1")->fetchColumn();
if ((int) $invNew !== 7) {
    echo "FAIL: El stock inicial de la nueva variante no se registró correctamente.\n";
    exit(1);
}

// Verificar controles en vista editar.php y controlador
$ctrlSrc = file_get_contents($root . '/app/controllers/ProductoController.php');
$editSrc = file_get_contents($root . '/app/views/productos/editar.php');

foreach (['var_codigo', 'CONTENT_LENGTH', 'new_talla', 'delete_var_id'] as $token) {
    if (strpos($ctrlSrc, $token) === false) {
        echo "FAIL: ProductoController::actualizar() debe procesar '$token'.\n";
        exit(1);
    }
}

foreach (['agregarVarianteEditar', 'alternarEliminarVariante', 'new_talla[]', 'delete_var_id[]', 'var_talla[]'] as $uiToken) {
    if (strpos($editSrc, $uiToken) === false) {
        echo "FAIL: editar.php debe incluir '$uiToken'.\n";
        exit(1);
    }
}

echo "SUCCESS: Edición, adición y eliminación segura de variantes validadas correctamente.\n";
exit(0);
