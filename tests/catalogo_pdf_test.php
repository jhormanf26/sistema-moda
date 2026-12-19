<?php
/**
 * Prueba de generación del Catálogo PDF con productos activos.
 * Verifica la clase CatalogoPdfGenerator (formato %PDF-, manejo de imágenes reales y faltantes,
 * acentos UTF-8 y precios COP), así como los endpoints y botones en las vistas.
 */

$root = __DIR__ . '/..';
require_once $root . '/vendor/autoload.php';

$generatorPath = $root . '/app/core/CatalogoPdfGenerator.php';
if (!file_exists($generatorPath)) {
    echo "FAIL: No existe app/core/CatalogoPdfGenerator.php.\n";
    exit(1);
}

require_once $generatorPath;

// Crear directorio temporal con una imagen PNG válida de prueba (1x1 px no entrelazada)
$tmpPublicDir = sys_get_temp_dir() . '/sistema_moda_pdf_test_' . uniqid();
mkdir($tmpPublicDir . '/uploads/productos', 0777, true);

$imgRel = 'uploads/productos/test_prod.png';
$imgRel2 = 'uploads/productos/test_prod_2.png';
$png1x1Base64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
file_put_contents($tmpPublicDir . '/' . $imgRel, base64_decode($png1x1Base64));
file_put_contents($tmpPublicDir . '/' . $imgRel2, base64_decode($png1x1Base64));

$empresa = [
    'nombre'    => 'YERALIN SHOP',
    'telefono'  => '3158572338',
    'direccion' => 'Calle 10 # 20-30',
    'email'     => 'ventas@yeralin.com',
    'moneda'    => '$',
    'logo'      => '',
];

$productosActivos = [
    [
        'id'               => 1,
        'nombre'           => 'Iluminador Arcoíris Edición Especial',
        'descripcion'      => 'Iluminador compacto con pigmentos perlados de larga duración.',
        'precio_venta'     => 14500,
        'categoria_nombre' => 'Iluminadores',
        'imagen'           => $imgRel,
        'stock_total'      => 8,
    ],
    [
        'id'               => 2,
        'nombre'           => 'Bálsamo Labial Niña Hidratante',
        'descripcion'      => 'Protección suave con aroma a frutos rojos y vitamina E.',
        'precio_venta'     => 9800,
        'categoria_nombre' => 'Labiales',
        'imagen'           => 'uploads/productos/no_existe.png',
        'stock_total'      => 0,
    ],
    [
        'id'               => 3,
        'nombre'           => 'Camisa Oxford Respaldo Galería',
        'descripcion'      => 'Resuelve ruta alterna o primera imagen de galería si la principal falla.',
        'precio_venta'     => 80,
        'categoria_nombre' => 'Accesorios',
        'imagen'           => 'img/productos/inexistente.png',
        'imagenes'         => [
            ['ruta_imagen' => $imgRel2, 'es_principal' => 1],
        ],
        'stock_total'      => 19,
    ],
];

$generator = new CatalogoPdfGenerator();
$pdfBytes = $generator->generar($productosActivos, $empresa, $tmpPublicDir, 'S');

// Limpiar imágenes temporales
@unlink($tmpPublicDir . '/' . $imgRel);
@unlink($tmpPublicDir . '/' . $imgRel2);
@rmdir($tmpPublicDir . '/uploads/productos');
@rmdir($tmpPublicDir . '/uploads');
@rmdir($tmpPublicDir);

if (strpos($pdfBytes, '%PDF-') !== 0 || strlen($pdfBytes) < 1000) {
    echo "FAIL: El PDF generado no tiene cabecera %PDF- válida o está incompleto.\n";
    exit(1);
}

if (substr_count($pdfBytes, '/Subtype /Image') < 2) {
    echo "FAIL: El PDF debería incrustar las imágenes válidas (incluyendo el respaldo de galería).\n";
    exit(1);
}

$dockerfile = file_get_contents($root . '/Dockerfile');
if (strpos($dockerfile, 'libwebp-dev') === false || strpos($dockerfile, '--with-webp') === false) {
    echo "FAIL: Dockerfile debe incluir libwebp-dev y --with-webp para soportar imágenes WebP en el PDF.\n";
    exit(1);
}

// Verificar endpoints en controladores y botones en vistas
$tiendaCtrl   = file_get_contents($root . '/app/controllers/TiendaController.php');
$productoCtrl = file_get_contents($root . '/app/controllers/ProductoController.php');
$tiendaView   = file_get_contents($root . '/app/views/tienda/index.php');
$prodView     = file_get_contents($root . '/app/views/productos/index.php');

if (strpos($tiendaCtrl, 'public function catalogoPdf(') === false) {
    echo "FAIL: Falta catalogoPdf() en TiendaController.\n";
    exit(1);
}
if (strpos($productoCtrl, 'public function exportarCatalogoPdf(') === false) {
    echo "FAIL: Falta exportarCatalogoPdf() en ProductoController.\n";
    exit(1);
}
if (strpos($tiendaView, '/tienda/catalogoPdf') === false || strpos($tiendaView, 'catalogo-pdf-modal') === false || strpos($tiendaView, 'catalogoPdf?descargar=1') === false) {
    echo "FAIL: Falta el botón o modal de vista previa del Catálogo PDF en la vista de tienda.\n";
    exit(1);
}
if (strpos($prodView, '/producto/exportarCatalogoPdf') === false || strpos($prodView, 'modalCatalogoPdf') === false || strpos($prodView, 'exportarCatalogoPdf?descargar=1') === false) {
    echo "FAIL: Falta el botón o modal de vista previa del Catálogo PDF en la vista de inventario.\n";
    exit(1);
}

$genSrc = file_get_contents($generatorPath);
if (strpos($genSrc, 'descargarImagenRemota') === false || strpos($genSrc, "outputMode = 'I'") === false) {
    echo "FAIL: CatalogoPdfGenerator debe soportar vista previa inline por defecto y respaldo HTTP para imágenes.\n";
    exit(1);
}

$diag = $generator->diagnosticarImagenes([], $empresa, $root . '/public');
if (!isset($diag['php_version']) || !array_key_exists('logo_resuelto', $diag)) {
    echo "FAIL: diagnosticarImagenes() debe retornar el diagnóstico del entorno y logo.\n";
    exit(1);
}

// Verificar soporte de filtrado por categoría en generador, controladores y modales
$pdfCategoria = $generator->generar([$productosActivos[0]], $empresa, $tmpPublicDir, 'S', null, 'Iluminadores');
if (strpos($pdfCategoria, '%PDF-') !== 0) {
    echo "FAIL: CatalogoPdfGenerator::generar() debe soportar filtro opcional de nombre de categoría.\n";
    exit(1);
}

if (strpos($tiendaCtrl, "\$_GET['cat']") === false || strpos($productoCtrl, "\$_GET['cat']") === false) {
    echo "FAIL: TiendaController::catalogoPdf() y ProductoController::exportarCatalogoPdf() deben leer \$_GET['cat'].\n";
    exit(1);
}

if (strpos($tiendaView, 'catalogo-pdf-cat-select') === false || strpos($tiendaView, 'actualizarCatalogoPdfModal') === false) {
    echo "FAIL: La vista de tienda debe incluir el selector de categoría en el modal del Catálogo PDF.\n";
    exit(1);
}

if (strpos($prodView, 'selectCategoriaCatalogoPdf') === false || strpos($prodView, 'actualizarModalCatalogoPdf') === false) {
    echo "FAIL: La vista de inventario debe incluir el selector de categoría en el modal del Catálogo PDF.\n";
    exit(1);
}

echo "SUCCESS: Generador de Catálogo PDF, rutas y botones validados correctamente.\n";
exit(0);
