<?php
/**
 * Prueba de resolución de imágenes en la vista general de tienda.
 * Verifica que la vista general resuelva correctamente la imagen del producto
 * sin depender de rutas relativas frágiles ni ocultar imágenes de galería.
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
    ['id' => 1, 'nombre' => 'Iluminadores', 'total_productos' => 3],
];
$productos = [
    [
        'id' => 1,
        'nombre' => 'Iluminador Arcoíris',
        'precio_venta' => 14500,
        'stock_total' => 4,
        'imagen' => 'uploads/productos/prod_test_1.png',
        'categoria_nombre' => 'Iluminadores',
        'imagenes' => [],
    ],
    [
        'id' => 2,
        'nombre' => 'Producto Solo Galería',
        'precio_venta' => 20000,
        'stock_total' => 5,
        'imagen' => null,
        'categoria_nombre' => 'Iluminadores',
        'imagenes' => [
            ['ruta_imagen' => 'img/productos/prod_test_2.png', 'es_principal' => 1],
        ],
    ],
    [
        'id' => 3,
        'nombre' => 'Producto Sin Imagen',
        'precio_venta' => 10000,
        'stock_total' => 5,
        'imagen' => null,
        'categoria_nombre' => 'Iluminadores',
        'imagenes' => [],
    ],
];
$combos = [];
$sucursales = [];

ob_start();
include __DIR__ . '/../app/views/tienda/index.php';
$html = (string) ob_get_clean();

// 1. Producto con imagen configurada debe usar su ruta (no el bolso fallback)
if (strpos($html, BASE_URL . '/uploads/productos/prod_test_1.png') === false) {
    echo "FAIL: La vista general no usó la imagen configurada 'uploads/productos/prod_test_1.png'.\n";
    exit(1);
}

// 2. Producto con imagen principal nula pero con galería debe usar la primera imagen de galería
if (strpos($html, BASE_URL . '/img/productos/prod_test_2.png') === false) {
    echo "FAIL: La vista general no usó la imagen de galería 'img/productos/prod_test_2.png'.\n";
    exit(1);
}

// 3. Producto sin imagen debe usar el fallback
if (strpos($html, 'https://images.unsplash.com/photo-1584917865442-de89df76afd3') === false) {
    echo "FAIL: El producto sin imagen debería usar el fallback.\n";
    exit(1);
}

// 4. docker-entrypoint.sh debe proteger rm -rf si public/img/productos es punto de montaje
$entrypoint = file_get_contents(__DIR__ . '/../docker-entrypoint.sh');
if (strpos($entrypoint, 'mountpoint') === false && strpos($entrypoint, 'rm -rf "$IMG_DIR/productos" 2>/dev/null') === false) {
    echo "FAIL: docker-entrypoint.sh debe proteger rm -rf cuando img/productos es punto de montaje.\n";
    exit(1);
}

echo "SUCCESS: La vista general resuelve correctamente imágenes principales, de galería y puntos de montaje.\n";
exit(0);
