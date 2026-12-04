<?php
/**
 * Prueba de visibilidad condicional del Hero Bento Banner en la vista de tienda.
 * Verifica que el banner principal y las tarjetas laterales se muestren solo cuando
 * no hay una categoría específica seleccionada ("Todos los productos").
 */

if (!defined('BASE_URL')) {
    define('BASE_URL', 'http://localhost/sistema_moda/public');
}

$viewPath = __DIR__ . '/../app/views/tienda/index.php';

/**
 * Renderiza la vista de tienda con datos mínimos simulados y parámetros GET dados.
 *
 * @param array $getParams Parámetros simulados para $_GET.
 * @param string $viewFile Ruta absoluta a la vista.
 * @return string HTML renderizado.
 */
function renderTiendaView(array $getParams, string $viewFile): string
{
    $_GET = $getParams;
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
        ['id' => 2, 'nombre' => 'Pantalones', 'total_productos' => 2],
    ];
    $productos = [];
    $combos = [];
    $sucursales = [];

    ob_start();
    include $viewFile;
    return (string) ob_get_clean();
}

// Escenario 1: "Todos los productos" (sin parámetro cat) -> El banner debe mostrarse
$htmlTodos = renderTiendaView([], $viewPath);
if (strpos($htmlTodos, 'HERO BENTO BANNER') === false || strpos($htmlTodos, 'Maquillaje & Skincare') === false) {
    echo "FAIL: El Hero Bento Banner debería mostrarse cuando se selecciona 'Todos los productos'.\n";
    exit(1);
}

// Escenario 2: Categoría específica seleccionada (cat=1) -> El banner debe ocultarse
$htmlCat = renderTiendaView(['cat' => '1'], $viewPath);
if (strpos($htmlCat, 'Maquillaje & Skincare') !== false || strpos($htmlCat, 'Joyería & Accesorios') !== false) {
    echo "FAIL: El Hero Bento Banner debería ocultarse cuando se selecciona una categoría específica.\n";
    exit(1);
}

if (strpos($htmlCat, 'Filtrado por Categoría') === false) {
    echo "FAIL: El catálogo filtrado por categoría debería seguir renderizándose.\n";
    exit(1);
}

echo "SUCCESS: El Hero Bento Banner se muestra solo en 'Todos los productos' y se oculta al filtrar por categoría.\n";
exit(0);
