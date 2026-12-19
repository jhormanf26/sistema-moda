<?php
// app/controllers/ProductoController.php
require_once '../app/models/Producto.php';

class ProductoController {

    public function __construct() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '/auth/index');
            exit;
        }
    }

    // 1. LISTAR (Público)
    public function index() {
        require_once '../app/models/Categoria.php';
        $productoModel = new Producto();
        $categoriaModel = new Categoria();
        $sucursal_id = $_SESSION['sucursal_id'] ?? 1;
        $productos = $productoModel->listar($sucursal_id);
        $categorias = $categoriaModel->listarActivas();
        require_once '../app/views/productos/index.php';
    }

    // 2. CREAR (Solo Admin)
    public function crear() {
        if ($_SESSION['user_rol'] != 'admin') { header('Location: ' . BASE_URL . '/producto/index'); return; }
        
        require_once '../app/models/Categoria.php';
        $categoriaModel = new Categoria();
        $categorias = $categoriaModel->listarActivas();
        
        require_once '../app/views/productos/crear.php';
    }

    // 3. GUARDAR (Solo Admin)
    public function guardar() {
        if ($_SESSION['user_rol'] != 'admin') { return; }
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $productoModel = new Producto();
            
            $datos = [
                'nombre' => $_POST['nombre'], 
                'codigo' => $_POST['codigo'] ?? '', 
                'categoria' => $_POST['categoria'],
                'precio_compra' => $_POST['precio_compra'] ?? 0, 
                'precio_venta' => $_POST['precio_venta'], 
                'descripcion' => $_POST['descripcion'] ?? ''
            ];

            $variantes = [];
            if (isset($_POST['stock'])) {
                for ($i = 0; $i < count($_POST['stock']); $i++) {
                    $talla = !empty(trim($_POST['talla'][$i] ?? '')) ? trim($_POST['talla'][$i]) : 'Única';
                    $color = !empty(trim($_POST['color'][$i] ?? '')) ? trim($_POST['color'][$i]) : 'Estándar';
                    $stock = isset($_POST['stock'][$i]) ? intval($_POST['stock'][$i]) : 0;
                    $codigo = trim($_POST['codigo_var'][$i] ?? '');

                    $variantes[] = [
                        'talla' => $talla,
                        'color' => $color,
                        'stock' => $stock,
                        'codigo' => $codigo
                    ];
                }
            }

            // Si por alguna razón la lista de variantes quedó vacía, aseguramos al menos una variante base
            if (empty($variantes)) {
                $variantes[] = [
                    'talla' => 'Única',
                    'color' => 'Estándar',
                    'stock' => 0,
                    'codigo' => $_POST['codigo'] ?? ''
                ];
            }

            try {
                $sucursal_id = $_SESSION['sucursal_id'] ?? 1;
                $producto_id = $productoModel->registrar($datos, $variantes, $sucursal_id);

                // Manejo de múltiples imágenes subidas al crear
                if ($producto_id && isset($_FILES['imagenes'])) {
                    $this->procesarSubidaImagenes((int) $producto_id, $_FILES['imagenes'], $productoModel, false);
                }

                header('Location: ' . BASE_URL . '/producto/index?msg=success');
            } catch (Exception $e) {
                echo "Error: " . $e->getMessage();
            }
        }
    }

    // 4. API VARIANTES (Público)
    public function obtenerVariantes($id) {
        if(empty($id)) { echo json_encode([]); return; }
        $productoModel = new Producto();
        $sucursal_id = $_SESSION['sucursal_id'] ?? 1;
        $datos = $productoModel->obtenerVariantes($id, $sucursal_id);
        header('Content-Type: application/json');
        echo json_encode($datos);
    }

    // 5. VISTA EDITAR (Solo Admin)
    public function editar($id) {
        if ($_SESSION['user_rol'] != 'admin') { header('Location: ' . BASE_URL . '/producto/index'); return; }

        $productoModel = new Producto();
        $p = $productoModel->obtenerPorId($id);
        
        if (!$p) { header('Location: ' . BASE_URL . '/producto/index'); return; }
        
        $sucursal_id = $_SESSION['sucursal_id'] ?? 1;
        $variantes = $productoModel->obtenerVariantes($id, $sucursal_id);
        $imagenes = $productoModel->obtenerImagenes($id);

        require_once '../app/models/Categoria.php';
        $categoriaModel = new Categoria();
        $categorias = $categoriaModel->listarActivas();

        require_once '../app/views/productos/editar.php';
    }

    // 6. PROCESAR ACTUALIZACIÓN (Solo Admin)
    public function actualizar() {
        if (($_SESSION['user_rol'] ?? '') != 'admin') { return; }

        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            if (empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) {
                header('Location: ' . BASE_URL . '/producto/index?msg=error_size');
                return;
            }

            $id = (int) ($_POST['id'] ?? 0);
            if ($id <= 0 || empty(trim((string) ($_POST['nombre'] ?? '')))) {
                echo "Error al actualizar: datos del producto incompletos.";
                return;
            }

            $datos = [
                'nombre' => $_POST['nombre'] ?? '',
                'codigo' => $_POST['codigo'] ?? '',
                'categoria' => $_POST['categoria'] ?? '',
                'precio_compra' => $_POST['precio_compra'] ?? 0,
                'precio_venta' => $_POST['precio_venta'] ?? 0,
                'descripcion' => $_POST['descripcion'] ?? ''
            ];

            $eliminar_variantes = [];
            if (isset($_POST['delete_var_id']) && is_array($_POST['delete_var_id'])) {
                $eliminar_variantes = array_values(array_unique(array_filter(
                    array_map('intval', $_POST['delete_var_id']),
                    static fn($vid) => $vid > 0
                )));
            }

            $variantes_update = [];
            if (isset($_POST['var_id']) && is_array($_POST['var_id'])) {
                for ($i = 0; $i < count($_POST['var_id']); $i++) {
                    $vid = (int) $_POST['var_id'][$i];
                    if ($vid <= 0 || in_array($vid, $eliminar_variantes, true)) {
                        continue;
                    }
                    $item = [
                        'id_variante' => $vid,
                        'stock' => $_POST['var_stock'][$i] ?? 0,
                        'codigo' => $_POST['var_codigo'][$i] ?? ($_POST['codigo_var'][$i] ?? '')
                    ];
                    if (isset($_POST['var_talla'][$i])) {
                        $item['talla'] = $_POST['var_talla'][$i];
                    }
                    if (isset($_POST['var_color'][$i])) {
                        $item['color'] = $_POST['var_color'][$i];
                    }
                    $variantes_update[] = $item;
                }
            }

            $nuevas_variantes = [];
            if (isset($_POST['new_talla']) && is_array($_POST['new_talla'])) {
                $totalNuevas = count($_POST['new_talla']);
                for ($i = 0; $i < $totalNuevas; $i++) {
                    $talla = trim((string) ($_POST['new_talla'][$i] ?? ''));
                    $color = trim((string) ($_POST['new_color'][$i] ?? ''));
                    $stock = $_POST['new_stock'][$i] ?? '';
                    $codigo = trim((string) ($_POST['new_codigo_var'][$i] ?? ''));

                    if ($talla === '' && $color === '' && $codigo === '' && ($stock === '' || (int) $stock <= 0)) {
                        continue;
                    }

                    $nuevas_variantes[] = [
                        'talla' => $talla !== '' ? $talla : 'Única',
                        'color' => $color !== '' ? $color : 'Estándar',
                        'stock' => $stock !== '' ? (int) $stock : 0,
                        'codigo' => $codigo
                    ];
                }
            }

            $productoModel = new Producto();
            $sucursal_id = $_SESSION['sucursal_id'] ?? 1;

            if ($productoModel->actualizar($id, $datos, $variantes_update, $sucursal_id, $nuevas_variantes, $eliminar_variantes)) {
                // Procesar nuevas imágenes agregadas al actualizar
                if (isset($_FILES['imagenes'])) {
                    $imgsActuales = $productoModel->obtenerImagenes($id);
                    $tienePrincipal = false;
                    foreach ($imgsActuales as $im) {
                        if ($im['es_principal'] == 1) { $tienePrincipal = true; break; }
                    }
                    $this->procesarSubidaImagenes($id, $_FILES['imagenes'], $productoModel, $tienePrincipal);
                }

                $statusMsg = !empty($productoModel->getVariantesBloqueadas()) ? 'variant_in_use' : 'updated';
                header('Location: ' . BASE_URL . '/producto/editar/' . $id . '?msg=' . $statusMsg);
            } else {
                header('Location: ' . BASE_URL . '/producto/editar/' . $id . '?msg=error_update');
            }
        }
    }

    // 7. MARCAR IMAGEN COMO PRINCIPAL (Solo Admin)
    public function marcarPrincipal($imagen_id, $producto_id) {
        if ($_SESSION['user_rol'] != 'admin') { header('Location: ' . BASE_URL . '/producto/index'); return; }
        $productoModel = new Producto();
        $productoModel->establecerPrincipal($producto_id, $imagen_id);
        header('Location: ' . BASE_URL . '/producto/editar/' . $producto_id . '?msg=principal_set');
    }

    // 8. ELIMINAR IMAGEN DE LA GALERÍA (Solo Admin)
    public function eliminarImagen($imagen_id, $producto_id) {
        if ($_SESSION['user_rol'] != 'admin') { header('Location: ' . BASE_URL . '/producto/index'); return; }
        $productoModel = new Producto();
        $productoModel->eliminarImagen($imagen_id, $producto_id);
        header('Location: ' . BASE_URL . '/producto/editar/' . $producto_id . '?msg=img_deleted');
    }

    // 9. CAMBIAR ESTADO (Solo Admin)
    public function cambiarEstado($id, $estadoActual) {
        if ($_SESSION['user_rol'] != 'admin') { header('Location: ' . BASE_URL . '/producto/index'); return; }

        $productoModel = new Producto();
        $nuevoEstado = ($estadoActual == 1) ? 0 : 1;
        
        if ($productoModel->cambiarEstado($id, $nuevoEstado)) {
            header('Location: ' . BASE_URL . '/producto/index?msg=status_changed');
        } else {
            echo "Error al cambiar estado.";
        }
    }

    // 10. EXPORTAR A EXCEL (Solo Admin)
    public function exportar() {
        if ($_SESSION['user_rol'] != 'admin') { header('Location: ' . BASE_URL . '/producto/index'); return; }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $productoModel = new Producto();
        $sucursal_id = $_SESSION['sucursal_id'] ?? 1;
        $productos = $productoModel->listar($sucursal_id);

        header("Content-Type: application/vnd.ms-excel; charset=utf-8");
        header("Content-Disposition: attachment; filename=inventario_" . date('Y-m-d') . ".xls");
        header("Pragma: no-cache"); header("Expires: 0");
        echo "\xEF\xBB\xBF"; 

        echo "<table border='1'>";
        echo "<tr style='background-color: #f0f0f0; font-weight: bold;'>
                <th>ID</th><th>Producto</th><th>Categoria</th><th>Precio Costo</th><th>Precio Venta</th><th>Stock Total</th><th>Estado</th>
              </tr>";

        foreach ($productos as $p) {
            $estado = ($p['activo'] == 1) ? 'Activo' : 'Inactivo';
            $precio_c = number_format($p['precio_compra'] ?? 0, 2);
            $precio_v = number_format($p['precio_venta'] ?? 0, 2);
            
            echo "<tr>
                    <td>{$p['id']}</td><td>{$p['nombre']}</td><td>{$p['categoria_nombre']}</td>
                    <td>{$precio_c}</td><td>{$precio_v}</td><td>{$p['stock_total']}</td><td>{$estado}</td>
                  </tr>";
        }
        echo "</table>";
        exit;
    }

    /**
     * Exporta un catálogo PDF con todos los productos activos (imágenes, descripción y precios)
     * optimizado para enviarse por WhatsApp.
     *
     * @return void
     */
    public function exportarCatalogoPdf() {
        require_once '../app/models/Empresa.php';
        require_once '../app/models/Categoria.php';
        require_once '../app/core/CatalogoPdfGenerator.php';

        $productoModel  = new Producto();
        $empresaModel   = new Empresa();
        $categoriaModel = new Categoria();

        $catId = (isset($_GET['cat']) && intval($_GET['cat']) > 0) ? intval($_GET['cat']) : null;
        $categoriaNombre = null;
        if ($catId !== null) {
            $catInfo = $categoriaModel->obtenerPorId($catId);
            if ($catInfo && !empty($catInfo['nombre'])) {
                $categoriaNombre = (string) $catInfo['nombre'];
            }
        }

        $productos = $productoModel->obtenerProductosTienda($catId);
        $empresa   = $empresaModel->obtener() ?: [];

        if (isset($_GET['diagnostico']) && $_GET['diagnostico'] == '1') {
            header('Content-Type: application/json; charset=utf-8');
            $generator = new CatalogoPdfGenerator();
            echo json_encode($generator->diagnosticarImagenes($productos, $empresa), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            exit;
        }

        $forzarDescarga = isset($_GET['descargar']) && $_GET['descargar'] == '1';

        CatalogoPdfGenerator::descargarCatalogo($productos, $empresa, $forzarDescarga, null, $categoriaNombre);
        exit;
    }

    // 11. API KARDEX (HISTORIAL DE MOVIMIENTOS)
    public function historial($id) {
        require_once '../app/models/Kardex.php';
        $kardexModel = new Kardex();
        $sucursal_id = $_SESSION['sucursal_id'] ?? 1;
        $movimientos = $kardexModel->obtenerHistorial($id, $sucursal_id);
        
        header('Content-Type: application/json');
        echo json_encode($movimientos);
    }

    /**
     * Guarda imágenes subidas de un producto bajo public/uploads/productos/ y las registra en BD.
     *
     * @param int      $productoId       ID del producto.
     * @param array    $files            Estructura $_FILES['imagenes'].
     * @param Producto $productoModel    Modelo de producto para persistir rutas en BD.
     * @param bool     $yaTienePrincipal Indica si el producto ya tiene una imagen principal asignada.
     * @return void
     */
    private function procesarSubidaImagenes(int $productoId, array $files, Producto $productoModel, bool $yaTienePrincipal): void
    {
        $permitidos = ['image/jpeg', 'image/png', 'image/jpg', 'image/webp'];
        $extPermitidas = ['jpg', 'jpeg', 'png', 'webp'];
        $dest_dir = '../public/uploads/productos/';
        if (!file_exists($dest_dir)) {
            @mkdir($dest_dir, 0775, true);
        }

        $count = isset($files['name']) && is_array($files['name']) ? count($files['name']) : 0;
        $tienePrincipal = $yaTienePrincipal;

        for ($k = 0; $k < $count; $k++) {
            $ext = strtolower(pathinfo($files['name'][$k] ?? '', PATHINFO_EXTENSION));
            $mime = strtolower($files['type'][$k] ?? '');
            if (($files['error'][$k] ?? UPLOAD_ERR_NO_FILE) === 0 && (in_array($mime, $permitidos) || in_array($ext, $extPermitidas))) {
                $nombre_img = 'prod_' . $productoId . '_' . time() . '_' . rand(100, 999) . '.' . $ext;
                if (move_uploaded_file($files['tmp_name'][$k], $dest_dir . $nombre_img)) {
                    $ruta_rel = 'uploads/productos/' . $nombre_img;
                    $es_p = !$tienePrincipal ? 1 : 0;
                    $productoModel->agregarImagen($productoId, $ruta_rel, $es_p);
                    $tienePrincipal = true;
                }
            }
        }
    }
}