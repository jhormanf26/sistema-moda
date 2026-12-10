<?php
/**
 * Prueba unitaria para validar los métodos de pago mostrados en el pie de página de la tienda.
 */

$root = __DIR__ . '/..';
$src = file_get_contents($root . '/app/views/tienda/index.php');
if ($src === false) {
    echo "FAIL: No se pudo leer app/views/tienda/index.php.\n";
    exit(1);
}

foreach (['Pago contraentrega', 'Consignación'] as $esperado) {
    if (strpos($src, $esperado) === false) {
        echo "FAIL: Falta el método de pago esperado '$esperado'.\n";
        exit(1);
    }
}

foreach (['Efectivo en tienda', 'Yape / Plin', 'Tarjeta Débito/Crédito'] as $obsoleto) {
    if (strpos($src, $obsoleto) !== false) {
        echo "FAIL: El método de pago obsoleto '$obsoleto' aún aparece en la vista.\n";
        exit(1);
    }
}

echo "SUCCESS: Métodos de pago en el pie de página actualizados correctamente.\n";
exit(0);
