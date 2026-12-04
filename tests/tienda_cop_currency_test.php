<?php
/**
 * Prueba de formato de moneda colombiana (COP) en la vista de tienda.
 * Verifica que los precios en tarjetas, combos, carrito y vista rápida utilicen
 * separación de miles con punto y sin decimales innecesarios (.00).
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
    ['id' => 1, 'nombre' => 'Iluminadores', 'total_productos' => 1],
];
$productos = [
    [
        'id' => 10,
        'nombre' => 'Iluminador Arcoíris',
        'precio_venta' => 14500,
        'stock_total' => 5,
        'imagen' => '',
        'categoria_nombre' => 'Iluminadores',
    ],
];
$combos = [
    [
        'id' => 1,
        'nombre' => 'Combo Glow',
        'descripcion' => 'Pack',
        'precio' => 30000,
        'precio_original_total' => 45000,
        'ahorro' => 15000,
        'imagen' => '',
        'estado_stock' => 'disponible',
        'items' => [
            ['cantidad' => 1, 'producto_nombre' => 'Iluminador Arcoíris', 'stock_total_producto' => 5],
        ],
    ],
];
$sucursales = [];

ob_start();
include __DIR__ . '/../app/views/tienda/index.php';
$html = (string) ob_get_clean();

// 1. Verificar precios formateados en COP en el HTML renderizado
foreach (['14.500', '30.000', '45.000'] as $expectedPrice) {
    if (strpos($html, $expectedPrice) === false) {
        echo "FAIL: No se encontró el precio formateado en COP '$expectedPrice'.\n";
        exit(1);
    }
}

// 2. Verificar que no queden formatos decimales con .toFixed(2) o .00 iniciales
if (strpos($html, '.toFixed(2)') !== false) {
    echo "FAIL: Aún existen llamadas a .toFixed(2) en el JavaScript de la tienda.\n";
    exit(1);
}

if (strpos($html, '>0.00<') !== false || strpos($html, ' 0.00<') !== false) {
    echo "FAIL: Aún existen valores iniciales '0.00' en los totales del carrito.\n";
    exit(1);
}

// 3. Verificar helper JS formatCOP y su uso en vista rápida
if (strpos($html, 'function formatCOP(') === false) {
    echo "FAIL: Falta la función JavaScript formatCOP.\n";
    exit(1);
}

if (strpos($html, '${MONEDA} ${formatCOP(p.precio_venta)}') === false) {
    echo "FAIL: El modal de vista rápida no está usando formatCOP(p.precio_venta).\n";
    exit(1);
}

echo "SUCCESS: Todos los precios en tienda, carrito, WhatsApp y vista rápida usan formato colombiano (COP).\n";
exit(0);
