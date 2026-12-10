<?php
/**
 * Prueba unitaria para validar que el Hero Bento Banner de la tienda utilice
 * la imagen de fondo configurada en public/img/hero-beauty-bg.jpg con capa de legibilidad.
 */

$root = __DIR__ . '/..';
$imgPath = $root . '/public/img/hero-beauty-bg.jpg';
$viewPath = $root . '/app/views/tienda/index.php';

if (!is_file($imgPath) || filesize($imgPath) < 10240) {
    echo "FAIL: No existe la imagen public/img/hero-beauty-bg.jpg o está vacía.\n";
    exit(1);
}

$imgInfo = @getimagesize($imgPath);
if ($imgInfo === false) {
    echo "FAIL: public/img/hero-beauty-bg.jpg no es una imagen válida.\n";
    exit(1);
}

$src = file_get_contents($viewPath);
if ($src === false) {
    echo "FAIL: No se pudo leer app/views/tienda/index.php.\n";
    exit(1);
}

if (strpos($src, 'img/hero-beauty-bg.jpg') === false) {
    echo "FAIL: app/views/tienda/index.php no referencia img/hero-beauty-bg.jpg en el Hero Banner.\n";
    exit(1);
}

if (strpos($src, 'bg-gradient-to-r from-slate-950/') === false) {
    echo "FAIL: El Hero Banner debe conservar una capa oscura degradada para legibilidad del texto.\n";
    exit(1);
}

echo "SUCCESS: Imagen de fondo del Hero Banner y capa de contraste validadas correctamente.\n";
exit(0);
