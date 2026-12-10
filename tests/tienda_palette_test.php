<?php
/**
 * Test de verificación de paleta de colores para la tienda pública.
 * Valida la sustitución de la paleta naranja por la paleta lila / morado elegante.
 */

$viewPath = __DIR__ . '/../app/views/tienda/index.php';

if (!file_exists($viewPath)) {
    echo "FAIL: El archivo de la vista no existe.\n";
    exit(1);
}

$content = file_get_contents($viewPath);

// 1. Validar que no existan remanentes del naranja
$orangePatterns = [
    '#F97316',
    '#ea580c',
    'bg-orange-50',
    'border-orange-200',
    'border-orange-300'
];

foreach ($orangePatterns as $pattern) {
    if (strpos($content, $pattern) !== false) {
        echo "FAIL: Se encontró el patrón naranja legado '$pattern' en la vista.\n";
        exit(1);
    }
}

// 2. Validar que existan los nuevos colores lila y morado solicitados (#c267de)
$requiredLilacPurple = [
    '#c267de',
    '#ab51c8',
    'bg-purple-50',
    'border-purple-200/80',
    'hover:border-purple-300'
];

foreach ($requiredLilacPurple as $required) {
    if (strpos($content, $required) === false) {
        echo "FAIL: No se encontró el nuevo elemento de estilo '$required'.\n";
        exit(1);
    }
}

// 3. Validar que la tarjeta lateral 'Maquillaje & Cuidado Facial' armonice con la paleta #c267de/morado
$legacyPromoPatterns = [
    'bg-rose-50/80',
    'border-rose-200/80',
    'bg-rose-900',
];
foreach ($legacyPromoPatterns as $legacyPromo) {
    if (strpos($content, $legacyPromo) !== false) {
        echo "FAIL: La tarjeta promocional conserva el estilo rosado/rojo legado '$legacyPromo'.\n";
        exit(1);
    }
}

if (strpos($content, 'bg-[#c267de]/10') === false || strpos($content, 'border-[#c267de]/30') === false) {
    echo "FAIL: La tarjeta 'Maquillaje & Cuidado Facial' debe usar tonos #c267de acordes al tema.\n";
    exit(1);
}

echo "SUCCESS: Todos los elementos fueron actualizados exitosamente al color lila/morado #c267de.\n";
exit(0);
