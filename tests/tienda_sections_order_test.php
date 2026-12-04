<?php
/**
 * Prueba de orden de secciones en la vista de tienda.
 * Verifica que "Categorías Destacadas" se renderice después de "Catálogo General".
 */

if (!defined('BASE_URL')) {
    define('BASE_URL', 'http://localhost/sistema_moda/public');
}

$_GET = [];
$_SESSION = [];

$empresa = [
    'nombre' => 'Tienda Test',
    'telefono' => '3001234567',
    'moneda' => '$',
    'direccion' => 'Calle Test',
    'email' => 'test@tienda.com',
    'mensaje' => 'Mensaje test',
];
$categorias = [
    ['id' => 1, 'nombre' => 'Camisas', 'total_productos' => 3],
];
$productos = [];
$combos = [];
$sucursales = [];

ob_start();
include __DIR__ . '/../app/views/tienda/index.php';
$html = (string) ob_get_clean();

$posCatalogo = strpos($html, 'Catálogo General');
$posCategorias = strpos($html, 'Categorías Destacadas');

if ($posCatalogo === false || $posCategorias === false) {
    echo "FAIL: No se encontraron las secciones esperadas en la vista.\n";
    exit(1);
}

if ($posCategorias <= $posCatalogo) {
    echo "FAIL: 'Categorías Destacadas' ($posCategorias) debería estar después de 'Catálogo General' ($posCatalogo).\n";
    exit(1);
}

echo "SUCCESS: 'Categorías Destacadas' se encuentra correctamente debajo de 'Catálogo General'.\n";
exit(0);
