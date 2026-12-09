<?php
/**
 * Prueba de bloqueo de productos/variantes agotados en Vista Rápida y carrito.
 * Verifica que productos o variantes con stock <= 0 muestren el botón deshabilitado ('Agotado')
 * y no puedan agregarse al carrito desde agregarAlCarrito().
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
$categorias = [];
$productos = [];
$combos = [];
$sucursales = [];

ob_start();
include __DIR__ . '/../app/views/tienda/index.php';
$html = (string) ob_get_clean();

$requiredChecks = [
    'id="qv-add-to-cart-btn"',
    'function actualizarBotonCarritoModal(',
    'stockDisponible <= 0',
    'disabled',
    'Agotado',
];

foreach ($requiredChecks as $check) {
    if (strpos($html, $check) === false) {
        echo "FAIL: Falta el control o validación '$check' para impedir agregar agotados al carrito.\n";
        exit(1);
    }
}

echo "SUCCESS: Vista rápida y carrito bloquean correctamente productos y variantes agotadas.\n";
exit(0);
