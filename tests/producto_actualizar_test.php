<?php
/**
 * Prueba unitaria para Producto::actualizar() y ProductoController::actualizar().
 * Verifica la normalización de campos numéricos/nulos (precio_compra vacío, códigos vacíos),
 * la actualización correcta de variantes usando var_codigo[] y la protección contra POST truncado.
 */

$root = __DIR__ . '/..';
require_once $root . '/app/models/Producto.php';

// Crear BD SQLite en memoria replicando el esquema relevante
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$pdo->exec("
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
        stock_actual INTEGER DEFAULT 0
    );
");

$pdo->exec("INSERT INTO productos (id, codigo_barras_base, nombre, descripcion, categoria_id, precio_compra, precio_venta) VALUES (1, 'OLD01', 'Set Bioaqua', 'Desc', 1, 0, 25000)");
$pdo->exec("INSERT INTO producto_variantes (id, producto_id, talla, color, codigo_barras_variante) VALUES (10, 1, 'Única', 'Estándar', '1-UNI-EST')");
$pdo->exec("INSERT INTO inventario_sucursales (sucursal_id, variante_id, stock_actual) VALUES (1, 10, 5)");

// Verificar que Producto::__construct acepte inyección de PDO y normalice '' -> 0 / null
$reflection = new ReflectionMethod(Producto::class, '__construct');
if ($reflection->getNumberOfParameters() < 1) {
    echo "FAIL: Producto::__construct debe aceptar ?PDO para inyección de dependencias.\n";
    exit(1);
}

$modelo = new Producto($pdo);
$ok = $modelo->actualizar(1, [
    'nombre'        => 'Set Bioaqua Vitamina C',
    'codigo'        => '',
    'categoria'     => 1,
    'precio_compra' => '',
    'precio_venta'  => '30000',
    'descripcion'   => 'Kit hidratante',
], [
    ['id_variante' => 10, 'stock' => 12, 'codigo' => 'BIO-VIT-C'],
], 1);

if (!$ok) {
    echo "FAIL: Producto::actualizar() falló con precio_compra vacío o código vacío.\n";
    exit(1);
}

$prodRow = $pdo->query("SELECT * FROM productos WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
$varRow  = $pdo->query("SELECT * FROM producto_variantes WHERE id = 10")->fetch(PDO::FETCH_ASSOC);
$invRow  = $pdo->query("SELECT * FROM inventario_sucursales WHERE variante_id = 10 AND sucursal_id = 1")->fetch(PDO::FETCH_ASSOC);

if ($prodRow['codigo_barras_base'] !== null) {
    echo "FAIL: codigo_barras_base vacío debe guardarse como NULL.\n";
    exit(1);
}
if ((float) $prodRow['precio_compra'] !== 0.0) {
    echo "FAIL: precio_compra vacío debe normalizarse a 0.\n";
    exit(1);
}
if ($varRow['codigo_barras_variante'] !== 'BIO-VIT-C' || (int) $invRow['stock_actual'] !== 12) {
    echo "FAIL: No se actualizó correctamente la variante o el stock.\n";
    exit(1);
}

// Verificar que ProductoController lea var_codigo y valide POST vacío (post_max_size)
$ctrlSrc = file_get_contents($root . '/app/controllers/ProductoController.php');
if (strpos($ctrlSrc, "var_codigo") === false) {
    echo "FAIL: ProductoController::actualizar() debe leer \$_POST['var_codigo'].\n";
    exit(1);
}
if (strpos($ctrlSrc, 'CONTENT_LENGTH') === false) {
    echo "FAIL: ProductoController::actualizar() debe detectar exceso de post_max_size.\n";
    exit(1);
}

echo "SUCCESS: Actualización de productos, variantes y validaciones de subida funcionan correctamente.\n";
exit(0);
