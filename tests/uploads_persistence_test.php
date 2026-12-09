<?php
/**
 * Prueba de configuración de persistencia de imágenes para Docker / Dokploy.
 * Verifica que todos los controladores de subida (productos, combos y logos)
 * guarden archivos bajo public/uploads/, que docker-compose.yml monte esa ruta
 * y que Dockerfile/docker-entrypoint.sh preparen permisos y compatibilidad.
 */

$root = __DIR__ . '/..';

$productoCtrl = file_get_contents($root . '/app/controllers/ProductoController.php');
$comboCtrl    = file_get_contents($root . '/app/controllers/ComboController.php');
$configCtrl   = file_get_contents($root . '/app/controllers/ConfigController.php');
$compose      = file_get_contents($root . '/docker-compose.yml');
$dockerfile   = file_get_contents($root . '/Dockerfile');
$entrypointPath = $root . '/docker-entrypoint.sh';

if (strpos($productoCtrl, '../public/uploads/productos/') === false || strpos($productoCtrl, "'uploads/productos/'") === false) {
    echo "FAIL: ProductoController debe guardar imágenes en ../public/uploads/productos/.\n";
    exit(1);
}

if (strpos($comboCtrl, '../public/uploads/combos/') === false || strpos($comboCtrl, "'uploads/combos/'") === false) {
    echo "FAIL: ComboController debe guardar imágenes en ../public/uploads/combos/.\n";
    exit(1);
}

if (strpos($configCtrl, '../public/uploads/logos/') === false || strpos($configCtrl, "'uploads/logos/'") === false) {
    echo "FAIL: ConfigController debe guardar logos en ../public/uploads/logos/.\n";
    exit(1);
}

if (strpos($compose, 'uploads_data:/var/www/html/public/uploads') === false) {
    echo "FAIL: docker-compose.yml debe montar uploads_data en /var/www/html/public/uploads.\n";
    exit(1);
}

if (!file_exists($entrypointPath)) {
    echo "FAIL: Falta el archivo docker-entrypoint.sh.\n";
    exit(1);
}

$entrypoint = file_get_contents($entrypointPath);
foreach (['UPLOADS_DIR="/var/www/html/public/uploads"', '$UPLOADS_DIR/productos', '$UPLOADS_DIR/combos', '$UPLOADS_DIR/logos', 'www-data:www-data', 'public/img'] as $required) {
    if (strpos($entrypoint, $required) === false) {
        echo "FAIL: docker-entrypoint.sh no contiene '$required'.\n";
        exit(1);
    }
}

if (strpos($dockerfile, 'docker-entrypoint.sh') === false || strpos($dockerfile, 'upload_max_filesize') === false) {
    echo "FAIL: Dockerfile debe configurar docker-entrypoint.sh y upload_max_filesize.\n";
    exit(1);
}

echo "SUCCESS: Persistencia unificada de imágenes en public/uploads/ lista para Docker y Dokploy.\n";
exit(0);
