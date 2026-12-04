<?php
/**
 * Prueba de secciones minimizables en la vista de tienda.
 * Verifica que cada sección principal cuente con su encabezado, botón para minimizar/expandir
 * y contenedor de cuerpo independiente, además de la función JS toggleSeccion.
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
$combos = [
    [
        'id' => 1,
        'nombre' => 'Combo Test',
        'descripcion' => 'Desc',
        'precio' => 50,
        'precio_original_total' => 70,
        'ahorro' => 20,
        'imagen' => '',
        'estado_stock' => 'disponible',
        'items' => [
            ['cantidad' => 1, 'producto_nombre' => 'Camisa', 'stock_total_producto' => 5],
        ],
    ],
];
$sucursales = [];

ob_start();
include __DIR__ . '/../app/views/tienda/index.php';
$html = (string) ob_get_clean();

$sections = [
    'sec-hero',
    'sec-beneficios',
    'sec-combos',
    'sec-catalogo',
    'sec-categorias',
];

foreach ($sections as $secId) {
    $bodyId = 'body-' . $secId;
    if (strpos($html, "id=\"$bodyId\"") === false) {
        echo "FAIL: Falta el contenedor colapsable '$bodyId'.\n";
        exit(1);
    }
    if (strpos($html, "toggleSeccion('$secId', this)") === false) {
        echo "FAIL: Falta el botón para minimizar la sección '$secId'.\n";
        exit(1);
    }
}

if (strpos($html, 'function toggleSeccion(') === false) {
    echo "FAIL: Falta la función JavaScript toggleSeccion.\n";
    exit(1);
}

echo "SUCCESS: Todas las secciones tienen botón para minimizar y contenedor colapsable.\n";
exit(0);
