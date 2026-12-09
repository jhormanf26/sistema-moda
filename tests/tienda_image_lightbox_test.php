<?php
/**
 * Prueba del visor de imagen ampliada (Lightbox) con controles de zoom y manejo en Quick View.
 * Verifica la existencia del modal lightbox, controles de zoom/arrastre y el enlace desde la vista rápida.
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

$requiredElements = [
    'id="image-lightbox-modal"',
    'id="lightbox-img"',
    'id="lightbox-zoom-level"',
    'function abrirLightbox(',
    'function cerrarLightbox(',
    'function zoomLightbox(',
    'function resetLightboxZoom(',
    'abrirLightbox(this.src)',
    'cursor-zoom-in',
];

foreach ($requiredElements as $item) {
    if (strpos($html, $item) === false) {
        echo "FAIL: Falta el elemento o función requerida '$item' para el visor con zoom.\n";
        exit(1);
    }
}

echo "SUCCESS: El visor de imagen ampliada con zoom y arrastre está correctamente implementado.\n";
exit(0);
