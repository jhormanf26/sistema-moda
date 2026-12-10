<?php
// app/models/Producto.php
require_once __DIR__ . '/../core/Database.php';

class Producto {
    private $conn;
    /** @var int[] IDs de variantes que no pudieron eliminarse por tener historial. */
    private array $variantesBloqueadas = [];

    /**
     * Inicializa el modelo de productos con la conexión proporcionada o la por defecto.
     *
     * @param PDO|null $conn Conexión PDO opcional (útil para pruebas aisladas).
     */
    public function __construct(?PDO $conn = null) {
        if ($conn !== null) {
            $this->conn = $conn;
            return;
        }
        $database = new Database();
        $this->conn = $database->getConnection();
    }

    // 1. LISTAR (CORREGIDO: Ahora incluye precio_compra e imagen)
    public function listar($sucursal_id) {
        $sql = "SELECT p.id, p.nombre, p.precio_compra, p.precio_venta, p.categoria_id, p.activo, p.imagen,
                c.nombre as categoria_nombre, 
                (SELECT IFNULL(SUM(inv.stock_actual), 0) FROM inventario_sucursales inv 
                 JOIN producto_variantes v ON inv.variante_id = v.id 
                 WHERE v.producto_id = p.id AND inv.sucursal_id = :sucursal) as stock_total
                FROM productos p
                LEFT JOIN categorias c ON p.categoria_id = c.id
                ORDER BY p.id DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':sucursal' => $sucursal_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 2. REGISTRAR (Producto + Variantes)
    public function registrar($datos, $variantes, $sucursal_activa_id) {
        try {
            $this->conn->beginTransaction();

            $sql = "INSERT INTO productos (nombre, codigo_barras_base, categoria_id, precio_compra, precio_venta, descripcion, imagen, activo) 
                    VALUES (:nom, :cod, :cat, :p_compra, :p_venta, :desc, :img, 1)";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([
                ':nom' => $datos['nombre'],
                ':cod' => !empty($datos['codigo']) ? $datos['codigo'] : null,
                ':cat' => $datos['categoria'],
                ':p_compra' => !empty($datos['precio_compra']) ? $datos['precio_compra'] : 0,
                ':p_venta' => $datos['precio_venta'],
                ':desc' => $datos['descripcion'],
                ':img' => !empty($datos['imagen']) ? $datos['imagen'] : null
            ]);
            
            $producto_id = $this->conn->lastInsertId();

            $sucursales = $this->obtenerSucursalesActivas($sucursal_activa_id);
            foreach ($variantes as $v) {
                $this->insertarVarianteConInventario((int) $producto_id, $v, (int) $sucursal_activa_id, $sucursales);
            }

            $this->conn->commit();
            return $producto_id;
        } catch (Exception $e) {
            $this->conn->rollBack();
            throw new Exception($e->getMessage());
        }
    }

    // 3. OBTENER VARIANTES
    public function obtenerVariantes($id_producto, $sucursal_id) {
        $sql = "SELECT v.id, v.talla, v.color, v.codigo_barras_variante, IFNULL(inv.stock_actual, 0) as stock_actual 
                FROM producto_variantes v
                LEFT JOIN inventario_sucursales inv ON v.id = inv.variante_id AND inv.sucursal_id = :sid
                WHERE v.producto_id = :pid";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':pid' => $id_producto, ':sid' => $sucursal_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 4. OBTENER UN PRODUCTO
    public function obtenerPorId($id) {
        $sql = "SELECT * FROM productos WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Obtiene los IDs de variantes que no pudieron eliminarse en la última actualización por tener movimientos asociados.
     *
     * @return int[] Lista de IDs bloqueados.
     */
    public function getVariantesBloqueadas(): array {
        return $this->variantesBloqueadas;
    }

    /**
     * Actualiza un producto, sus variantes existentes, crea nuevas variantes y elimina variantes sin historial.
     *
     * @param int   $id                 ID del producto.
     * @param array $datos              Datos generales del producto.
     * @param array $variantes_update   Variantes existentes a actualizar.
     * @param int   $sucursal_id        Sucursal activa donde se ajusta o inicializa el stock.
     * @param array $nuevas_variantes   Nuevas variantes a registrar para el producto.
     * @param array $eliminar_variantes IDs de variantes marcadas para eliminar.
     * @return bool True si la transacción finalizó con éxito, false en caso de error SQL.
     */
    public function actualizar($id, $datos, $variantes_update = [], $sucursal_id = 1, $nuevas_variantes = [], $eliminar_variantes = []) {
        $this->variantesBloqueadas = [];
        try {
            $this->conn->beginTransaction();

            $sql = "UPDATE productos SET 
                    nombre = :nombre, codigo_barras_base = :cod, categoria_id = :cat, 
                    precio_compra = :pcompra, precio_venta = :pventa, descripcion = :desc" . 
                    (!empty($datos['imagen']) ? ", imagen = :img " : " ") . 
                    "WHERE id = :id";
            $stmt = $this->conn->prepare($sql);

            $codigoBase = isset($datos['codigo']) && trim((string) $datos['codigo']) !== ''
                ? trim((string) $datos['codigo'])
                : null;
            $categoriaId = isset($datos['categoria']) && $datos['categoria'] !== ''
                ? (int) $datos['categoria']
                : null;
            $precioCompra = isset($datos['precio_compra']) && $datos['precio_compra'] !== ''
                ? (float) $datos['precio_compra']
                : 0.0;
            $precioVenta = isset($datos['precio_venta']) && $datos['precio_venta'] !== ''
                ? (float) $datos['precio_venta']
                : 0.0;

            $params = [
                ':nombre' => trim((string) ($datos['nombre'] ?? '')),
                ':cod' => $codigoBase,
                ':cat' => $categoriaId,
                ':pcompra' => $precioCompra,
                ':pventa' => $precioVenta,
                ':desc' => (string) ($datos['descripcion'] ?? ''),
                ':id' => (int) $id
            ];
            if (!empty($datos['imagen'])) {
                $params[':img'] = $datos['imagen'];
            }
            $stmt->execute($params);

            $productoId = (int) $id;
            $sucursalId = (int) $sucursal_id;

            if (!empty($eliminar_variantes)) {
                $this->eliminarVariantesSeguras($productoId, $eliminar_variantes);
            }

            if (!empty($variantes_update)) {
                $this->actualizarVariantesExistentes($productoId, $variantes_update, $sucursalId);
            }

            if (!empty($nuevas_variantes)) {
                $sucursales = $this->obtenerSucursalesActivas($sucursalId);
                foreach ($nuevas_variantes as $nv) {
                    $this->insertarVarianteConInventario($productoId, $nv, $sucursalId, $sucursales);
                }
            }

            $this->conn->commit();
            return true;
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            error_log('[Producto::actualizar] Error SQL: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Retorna los IDs de las sucursales activas garantizando al menos la sucursal de respaldo.
     *
     * @param int $sucursalFallback ID de sucursal usada si no hay registros activos.
     * @return int[] Lista de IDs de sucursales activas.
     */
    private function obtenerSucursalesActivas(int $sucursalFallback): array {
        $stmtSuc = $this->conn->query("SELECT id FROM sucursales WHERE activo = 1");
        $sucursales = array_map('intval', $stmtSuc->fetchAll(PDO::FETCH_COLUMN));
        return !empty($sucursales) ? $sucursales : [$sucursalFallback];
    }

    /**
     * Inserta una variante y su inventario inicial en todas las sucursales activas.
     *
     * @param int   $productoId       ID del producto padre.
     * @param array $variante         Datos de variante (talla, color, stock, codigo).
     * @param int   $sucursalActivaId ID de la sucursal que recibe el stock inicial.
     * @param int[] $sucursales       IDs de todas las sucursales activas.
     * @return void
     * @throws PDOException Si falla la inserción en variante o inventario.
     */
    private function insertarVarianteConInventario(int $productoId, array $variante, int $sucursalActivaId, array $sucursales): void {
        $talla = trim((string) ($variante['talla'] ?? ''));
        $talla = $talla !== '' ? $talla : 'Única';

        $color = trim((string) ($variante['color'] ?? ''));
        $color = $color !== '' ? $color : 'Estándar';

        $codigoBruto = trim((string) ($variante['codigo'] ?? ''));
        $codigoVar = $codigoBruto !== ''
            ? $codigoBruto
            : $productoId . '-' . $talla . '-' . substr($color, 0, 3);

        $stmtVar = $this->conn->prepare(
            "INSERT INTO producto_variantes (producto_id, talla, color, codigo_barras_variante)
             VALUES (:pid, :talla, :color, :cod_var)"
        );
        $stmtVar->execute([
            ':pid' => $productoId,
            ':talla' => $talla,
            ':color' => $color,
            ':cod_var' => strtoupper($codigoVar)
        ]);
        $varianteId = (int) $this->conn->lastInsertId();

        $stockVal = max(0, (int) ($variante['stock'] ?? 0));
        $stmtInv = $this->conn->prepare(
            "INSERT INTO inventario_sucursales (sucursal_id, variante_id, stock_actual, stock_minimo)
             VALUES (:sid, :vid, :stock, 5)"
        );
        foreach ($sucursales as $sId) {
            $stockInicial = ($sId === $sucursalActivaId) ? $stockVal : 0;
            $stmtInv->execute([
                ':sid' => $sId,
                ':vid' => $varianteId,
                ':stock' => $stockInicial
            ]);
        }
    }

    /**
     * Actualiza atributos, códigos de barras y stock por sucursal de variantes existentes.
     *
     * @param int   $productoId       ID del producto padre.
     * @param array $variantesUpdate  Lista de variantes con id_variante, talla, color, stock y codigo.
     * @param int   $sucursalId       ID de la sucursal activa.
     * @return void
     * @throws PDOException Si ocurre un error SQL durante la actualización.
     */
    private function actualizarVariantesExistentes(int $productoId, array $variantesUpdate, int $sucursalId): void {
        $stmtVar = $this->conn->prepare(
            "UPDATE producto_variantes
             SET talla = COALESCE(:talla, talla),
                 color = COALESCE(:color, color),
                 codigo_barras_variante = :cod
             WHERE id = :vid AND producto_id = :pid"
        );
        $stmtCheckInv = $this->conn->prepare(
            "SELECT id FROM inventario_sucursales WHERE variante_id = :vid AND sucursal_id = :sid"
        );
        $stmtInv = $this->conn->prepare(
            "UPDATE inventario_sucursales SET stock_actual = :stock WHERE variante_id = :vid AND sucursal_id = :sid"
        );
        $stmtInsertInv = $this->conn->prepare(
            "INSERT INTO inventario_sucursales (sucursal_id, variante_id, stock_actual) VALUES (:sid, :vid, :stock)"
        );

        foreach ($variantesUpdate as $v) {
            $vid = (int) ($v['id_variante'] ?? 0);
            if ($vid <= 0) {
                continue;
            }

            $tallaParam = array_key_exists('talla', $v)
                ? (trim((string) $v['talla']) !== '' ? trim((string) $v['talla']) : 'Única')
                : null;
            $colorParam = array_key_exists('color', $v)
                ? (trim((string) $v['color']) !== '' ? trim((string) $v['color']) : 'Estándar')
                : null;
            $codVar = isset($v['codigo']) && trim((string) $v['codigo']) !== ''
                ? trim((string) $v['codigo'])
                : null;
            $stockVal = isset($v['stock']) && $v['stock'] !== '' ? max(0, (int) $v['stock']) : 0;

            $stmtVar->execute([
                ':talla' => $tallaParam,
                ':color' => $colorParam,
                ':cod' => $codVar,
                ':vid' => $vid,
                ':pid' => $productoId
            ]);

            $stmtCheckInv->execute([':vid' => $vid, ':sid' => $sucursalId]);
            if ($stmtCheckInv->fetch()) {
                $stmtInv->execute([':stock' => $stockVal, ':vid' => $vid, ':sid' => $sucursalId]);
            } else {
                $stmtInsertInv->execute([':sid' => $sucursalId, ':vid' => $vid, ':stock' => $stockVal]);
            }
        }
    }

    /**
     * Elimina variantes que pertenezcan al producto solo si no tienen movimientos en ventas, compras ni kardex.
     *
     * @param int   $productoId   ID del producto padre.
     * @param array $varianteIds  IDs de variantes candidatas a eliminar.
     * @return void
     * @throws PDOException Si falla la eliminación SQL.
     */
    private function eliminarVariantesSeguras(int $productoId, array $varianteIds): void {
        $ids = array_values(array_unique(array_filter(array_map('intval', $varianteIds), static fn($id) => $id > 0)));
        if (empty($ids)) {
            return;
        }

        $stmtCheckOwner = $this->conn->prepare(
            "SELECT id FROM producto_variantes WHERE id = :vid AND producto_id = :pid"
        );
        $stmtDelInv = $this->conn->prepare("DELETE FROM inventario_sucursales WHERE variante_id = :vid");
        $stmtDelVar = $this->conn->prepare("DELETE FROM producto_variantes WHERE id = :vid AND producto_id = :pid");

        foreach ($ids as $vid) {
            $stmtCheckOwner->execute([':vid' => $vid, ':pid' => $productoId]);
            if (!$stmtCheckOwner->fetchColumn()) {
                continue;
            }

            if ($this->tieneMovimientosVariante($vid)) {
                $this->variantesBloqueadas[] = $vid;
                continue;
            }

            $stmtDelInv->execute([':vid' => $vid]);
            $stmtDelVar->execute([':vid' => $vid, ':pid' => $productoId]);
        }
    }

    /**
     * Verifica si una variante posee historial en ventas, compras o kardex.
     *
     * @param int $varianteId ID de la variante a verificar.
     * @return bool True si existe al menos un movimiento histórico.
     */
    private function tieneMovimientosVariante(int $varianteId): bool {
        $tablas = ['venta_detalles', 'compra_detalles', 'kardex'];
        foreach ($tablas as $tabla) {
            $stmt = $this->conn->prepare("SELECT 1 FROM {$tabla} WHERE variante_id = :vid LIMIT 1");
            $stmt->execute([':vid' => $varianteId]);
            if ($stmt->fetchColumn() !== false) {
                return true;
            }
        }
        return false;
    }

    // 6. CAMBIAR ESTADO
    public function cambiarEstado($id, $nuevo_estado) {
        $sql = "UPDATE productos SET activo = :estado WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([':estado' => $nuevo_estado, ':id' => $id]);
    }

    // 7. OBTENER IMÁGENES DEL PRODUCTO
    public function obtenerImagenes($producto_id) {
        $sql = "SELECT * FROM producto_imagenes WHERE producto_id = :pid ORDER BY es_principal DESC, id ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':pid' => $producto_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // 8. AGREGAR IMAGEN A LA GALERÍA
    public function agregarImagen($producto_id, $ruta, $es_principal = 0) {
        if ($es_principal == 1) {
            $this->conn->prepare("UPDATE producto_imagenes SET es_principal = 0 WHERE producto_id = :pid")->execute([':pid' => $producto_id]);
            $this->conn->prepare("UPDATE productos SET imagen = :img WHERE id = :pid")->execute([':img' => $ruta, ':pid' => $producto_id]);
        }
        $sql = "INSERT INTO producto_imagenes (producto_id, ruta_imagen, es_principal) VALUES (:pid, :ruta, :p)";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([':pid' => $producto_id, ':ruta' => $ruta, ':p' => $es_principal]);
    }

    // 9. ESTABLECER IMAGEN COMO PRINCIPAL
    public function establecerPrincipal($producto_id, $imagen_id) {
        $stmt = $this->conn->prepare("SELECT ruta_imagen FROM producto_imagenes WHERE id = :id AND producto_id = :pid");
        $stmt->execute([':id' => $imagen_id, ':pid' => $producto_id]);
        $img = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($img) {
            $this->conn->prepare("UPDATE producto_imagenes SET es_principal = 0 WHERE producto_id = :pid")->execute([':pid' => $producto_id]);
            $this->conn->prepare("UPDATE producto_imagenes SET es_principal = 1 WHERE id = :id")->execute([':id' => $imagen_id]);
            $this->conn->prepare("UPDATE productos SET imagen = :ruta WHERE id = :pid")->execute([':ruta' => $img['ruta_imagen'], ':pid' => $producto_id]);
            return true;
        }
        return false;
    }

    // 10. ELIMINAR IMAGEN DE LA GALERÍA
    public function eliminarImagen($imagen_id, $producto_id) {
        $stmt = $this->conn->prepare("SELECT * FROM producto_imagenes WHERE id = :id AND producto_id = :pid");
        $stmt->execute([':id' => $imagen_id, ':pid' => $producto_id]);
        $img = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($img) {
            $ruta_fisica = '../public/' . $img['ruta_imagen'];
            if (file_exists($ruta_fisica)) {
                @unlink($ruta_fisica);
            }
            $this->conn->prepare("DELETE FROM producto_imagenes WHERE id = :id")->execute([':id' => $imagen_id]);

            if ($img['es_principal'] == 1) {
                $stmtNext = $this->conn->prepare("SELECT * FROM producto_imagenes WHERE producto_id = :pid ORDER BY id ASC LIMIT 1");
                $stmtNext->execute([':pid' => $producto_id]);
                $nextImg = $stmtNext->fetch(PDO::FETCH_ASSOC);

                if ($nextImg) {
                    $this->establecerPrincipal($producto_id, $nextImg['id']);
                } else {
                    $this->conn->prepare("UPDATE productos SET imagen = NULL WHERE id = :pid")->execute([':pid' => $producto_id]);
                }
            }
            return true;
        }
        return false;
    }

    // 11. OBTENER PRODUCTOS PARA LA TIENDA PÚBLICA
    public function obtenerProductosTienda($categoria_id = null, $busqueda = null, $limite = null) {
        $sql = "SELECT p.id, p.nombre, p.descripcion, p.codigo_barras_base, p.precio_venta, p.categoria_id, p.imagen,
                c.nombre as categoria_nombre,
                (SELECT IFNULL(SUM(inv.stock_actual), 0) 
                 FROM inventario_sucursales inv 
                 JOIN producto_variantes v ON inv.variante_id = v.id 
                 WHERE v.producto_id = p.id) as stock_total
                FROM productos p
                LEFT JOIN categorias c ON p.categoria_id = c.id
                WHERE p.activo = 1 AND (p.categoria_id IS NULL OR c.activo = 1)";
        
        $params = [];
        if (!empty($categoria_id)) {
            $sql .= " AND p.categoria_id = :cat";
            $params[':cat'] = $categoria_id;
        }
        if (!empty($busqueda)) {
            $sql .= " AND (p.nombre LIKE :q OR p.descripcion LIKE :q OR c.nombre LIKE :q)";
            $params[':q'] = '%' . $busqueda . '%';
        }

        $sql .= " ORDER BY p.id DESC";

        if (!empty($limite)) {
            $sql .= " LIMIT " . intval($limite);
        }

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        $productos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Adjuntar imágenes de galería y variantes a cada producto
        foreach ($productos as &$p) {
            $p['imagenes'] = $this->obtenerImagenes($p['id']);
            $p['variantes'] = $this->obtenerVariantes($p['id'], 1);
        }

        return $productos;
    }

    // 12. DETALLE DE PRODUCTO CON VARIANTES E IMÁGENES PARA LA TIENDA
    public function obtenerDetalleTienda($id) {
        $sql = "SELECT p.id, p.nombre, p.descripcion, p.codigo_barras_base, p.precio_venta, p.categoria_id, p.imagen,
                c.nombre as categoria_nombre,
                (SELECT IFNULL(SUM(inv.stock_actual), 0) 
                 FROM inventario_sucursales inv 
                 JOIN producto_variantes v ON inv.variante_id = v.id 
                 WHERE v.producto_id = p.id) as stock_total
                FROM productos p
                LEFT JOIN categorias c ON p.categoria_id = c.id
                WHERE p.id = :id AND p.activo = 1 AND (p.categoria_id IS NULL OR c.activo = 1)";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        $prod = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($prod) {
            $prod['imagenes'] = $this->obtenerImagenes($prod['id']);
            $prod['variantes'] = $this->obtenerVariantes($prod['id'], 1);
        }

        return $prod;
    }
}