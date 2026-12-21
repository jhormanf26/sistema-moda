<?php
// app/models/Preventa.php
require_once __DIR__ . '/../core/Database.php';
require_once __DIR__ . '/Venta.php';

/**
 * Modelo para gestionar pre-ventas originadas desde el carrito de WhatsApp de la tienda pública.
 */
class Preventa
{
    private PDO $conn;
    private string $driver;

    /**
     * Inicializa el modelo de pre-ventas y garantiza la existencia de sus tablas.
     *
     * @param PDO|null $conn Conexión PDO opcional (útil para pruebas o transacciones).
     */
    public function __construct(?PDO $conn = null)
    {
        if ($conn !== null) {
            $this->conn = $conn;
        } else {
            $database = new Database();
            $this->conn = $database->getConnection();
        }
        $this->driver = (string) $this->conn->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->asegurarEsquema();
    }

    /**
     * Registra una nueva pre-venta en estado pendiente sin asignarla a ningún cliente ni descontar stock.
     *
     * @param array       $items      Ítems del carrito (producto_id, variante_id, combo_id, es_combo, nombre, cantidad, precio).
     * @param int         $sucursalId ID de la sucursal de referencia.
     * @param string|null $nota       Nota o resumen opcional del pedido enviado.
     * @return array{id: int, codigo: string, total: float} Datos básicos de la pre-venta creada.
     * @throws InvalidArgumentException Si la lista de ítems está vacía o es inválida.
     * @throws RuntimeException Si falla el registro en base de datos.
     */
    public function registrar(array $items, int $sucursalId = 1, ?string $nota = null): array
    {
        $itemsLimpios = [];
        $total = 0.0;

        foreach ($items as $item) {
            $cantidad = (int) ($item['cantidad'] ?? 0);
            $precio = max(0.0, (float) ($item['precio'] ?? 0));
            $nombre = trim((string) ($item['nombre'] ?? ''));
            if ($cantidad <= 0 || $nombre === '') {
                continue;
            }
            $subtotal = round($precio * $cantidad, 2);
            $total += $subtotal;

            $itemsLimpios[] = [
                'producto_id' => !empty($item['producto_id']) ? (int) $item['producto_id'] : null,
                'variante_id' => !empty($item['variante_id']) ? (int) $item['variante_id'] : null,
                'combo_id' => !empty($item['combo_id']) ? (int) $item['combo_id'] : null,
                'es_combo' => !empty($item['es_combo']) ? 1 : 0,
                'nombre_item' => $nombre,
                'cantidad' => $cantidad,
                'precio_unitario' => $precio,
                'subtotal' => $subtotal,
            ];
        }

        if (empty($itemsLimpios)) {
            throw new InvalidArgumentException('No hay productos válidos para registrar la pre-venta.');
        }

        try {
            $this->conn->beginTransaction();

            $stmt = $this->conn->prepare(
                "INSERT INTO preventas (codigo, sucursal_id, total, estado, nota, cliente_id)
                 VALUES ('PV-TEMP', :suc, :total, 'pendiente', :nota, NULL)"
            );
            $stmt->execute([
                ':suc' => $sucursalId,
                ':total' => $total,
                ':nota' => $nota,
            ]);

            $preventaId = (int) $this->conn->lastInsertId();
            $codigo = 'PV-' . str_pad((string) $preventaId, 6, '0', STR_PAD_LEFT);

            $stmtCode = $this->conn->prepare("UPDATE preventas SET codigo = :cod WHERE id = :id");
            $stmtCode->execute([':cod' => $codigo, ':id' => $preventaId]);

            $stmtDet = $this->conn->prepare(
                "INSERT INTO preventa_detalles
                 (preventa_id, producto_id, variante_id, combo_id, es_combo, nombre_item, cantidad, precio_unitario, subtotal)
                 VALUES (:pvid, :pid, :vid, :cid, :combo, :nom, :cant, :precio, :sub)"
            );

            foreach ($itemsLimpios as $det) {
                $stmtDet->execute([
                    ':pvid' => $preventaId,
                    ':pid' => $det['producto_id'],
                    ':vid' => $det['variante_id'],
                    ':cid' => $det['combo_id'],
                    ':combo' => $det['es_combo'],
                    ':nom' => $det['nombre_item'],
                    ':cant' => $det['cantidad'],
                    ':precio' => $det['precio_unitario'],
                    ':sub' => $det['subtotal'],
                ]);
            }

            $this->conn->commit();
            return [
                'id' => $preventaId,
                'codigo' => $codigo,
                'total' => $total,
            ];
        } catch (PDOException $e) {
            if ($this->conn->inTransaction()) {
                $this->conn->rollBack();
            }
            throw new RuntimeException('No se pudo registrar la pre-venta: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Lista las pre-ventas filtradas por estado ('pendiente', 'vendida', 'descartada' o 'todas').
     *
     * @param string $estado Estado deseado.
     * @return array Lista de pre-ventas con sus detalles adjuntos.
     */
    public function listarPorEstado(string $estado = 'pendiente'): array
    {
        $sql = "SELECT pv.*,
                       c.nombre AS cliente_nombre,
                       u.nombre AS usuario_gestion_nombre
                FROM preventas pv
                LEFT JOIN clientes c ON pv.cliente_id = c.id
                LEFT JOIN usuarios u ON pv.usuario_gestion_id = u.id";
        $params = [];

        if (in_array($estado, ['pendiente', 'vendida', 'descartada'], true)) {
            $sql .= " WHERE pv.estado = :estado";
            $params[':estado'] = $estado;
        }
        $sql .= " ORDER BY pv.id DESC";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['detalles'] = $this->obtenerDetalles((int) $row['id']);
        }
        return $rows;
    }

    /**
     * Cuenta las pre-ventas en estado pendiente para mostrar alertas en el panel.
     *
     * @return int Número de pre-ventas pendientes.
     */
    public function contarPendientes(): int
    {
        $val = $this->conn->query("SELECT COUNT(*) FROM preventas WHERE estado = 'pendiente'")->fetchColumn();
        return (int) $val;
    }

    /**
     * Obtiene una pre-venta específica junto a sus detalles.
     *
     * @param int $id ID de la pre-venta.
     * @return array|null Registro completo o null si no existe.
     */
    public function obtenerPorId(int $id): ?array
    {
        $stmt = $this->conn->prepare(
            "SELECT pv.*, c.nombre AS cliente_nombre
             FROM preventas pv
             LEFT JOIN clientes c ON pv.cliente_id = c.id
             WHERE pv.id = :id"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $row['detalles'] = $this->obtenerDetalles($id);
        return $row;
    }

    /**
     * Obtiene las líneas de detalle pertenecientes a una pre-venta.
     *
     * @param int $preventaId ID de la pre-venta.
     * @return array Lista de líneas de detalle.
     */
    public function obtenerDetalles(int $preventaId): array
    {
        $stmt = $this->conn->prepare(
            "SELECT d.*, pv.talla, pv.color
             FROM preventa_detalles d
             LEFT JOIN producto_variantes pv ON d.variante_id = pv.id
             WHERE d.preventa_id = :id
             ORDER BY d.id ASC"
        );
        $stmt->execute([':id' => $preventaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Marca una pre-venta pendiente como descartada ("No se vendió") para retirarla de pendientes.
     *
     * @param int $id        ID de la pre-venta.
     * @param int $usuarioId ID del usuario que realiza la acción.
     * @return bool True si se actualizó un registro pendiente.
     */
    public function descartar(int $id, int $usuarioId): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE preventas
             SET estado = 'descartada', usuario_gestion_id = :uid, fecha_gestion = CURRENT_TIMESTAMP
             WHERE id = :id AND estado = 'pendiente'"
        );
        $stmt->execute([':uid' => $usuarioId, ':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    /**
     * Convierte una pre-venta pendiente en una venta real registrada en ventas, detalles, stock y kardex.
     *
     * @param int   $preventaId ID de la pre-venta pendiente.
     * @param array $datosVenta Configuración de la venta (usuario_id, cliente_id, sucursal_id, forma_pago, items_ajustados).
     * @return array{status: bool, id_venta?: int, message?: string} Resultado de la operación.
     */
    public function concretarVenta(int $preventaId, array $datosVenta): array
    {
        $preventa = $this->obtenerPorId($preventaId);
        if (!$preventa) {
            return ['status' => false, 'message' => 'Pre-venta no encontrada.'];
        }
        if ($preventa['estado'] !== 'pendiente') {
            return ['status' => false, 'message' => 'Esta pre-venta ya fue procesada previamente.'];
        }

        $usuarioId = (int) ($datosVenta['usuario_id'] ?? 0);
        $clienteId = (int) ($datosVenta['cliente_id'] ?? 1);
        $sucursalId = (int) ($datosVenta['sucursal_id'] ?? 1);
        $formaPago = trim((string) ($datosVenta['forma_pago'] ?? 'efectivo')) ?: 'efectivo';
        $ajustes = is_array($datosVenta['items_ajustados'] ?? null) ? $datosVenta['items_ajustados'] : [];

        if ($usuarioId <= 0 || $clienteId <= 0) {
            return ['status' => false, 'message' => 'Usuario o cliente inválido para registrar la venta.'];
        }

        try {
            $carritoVenta = $this->construirCarritoVenta($preventa['detalles'], $ajustes, $sucursalId);
            if (empty($carritoVenta)) {
                return ['status' => false, 'message' => 'La pre-venta no tiene ítems válidos para facturar.'];
            }

            $totalVenta = 0.0;
            foreach ($carritoVenta as $item) {
                $totalVenta += ((float) $item['precio']) * ((int) $item['cantidad']);
            }
            $totalVenta = round($totalVenta, 2);

            $ventaModel = new Venta($this->conn);
            $resultado = $ventaModel->registrarVenta($usuarioId, $carritoVenta, $totalVenta, $clienteId, $sucursalId, $formaPago);
            if (empty($resultado['status'])) {
                return $resultado;
            }

            $ventaId = (int) $resultado['id_venta'];
            $stmtUpd = $this->conn->prepare(
                "UPDATE preventas
                 SET estado = 'vendida',
                     venta_id = :vid,
                     cliente_id = :cid,
                     sucursal_id = :sid,
                     total = :total,
                     usuario_gestion_id = :uid,
                     fecha_gestion = CURRENT_TIMESTAMP
                 WHERE id = :id"
            );
            $stmtUpd->execute([
                ':vid' => $ventaId,
                ':cid' => $clienteId,
                ':sid' => $sucursalId,
                ':total' => $totalVenta,
                ':uid' => $usuarioId,
                ':id' => $preventaId,
            ]);

            return ['status' => true, 'id_venta' => $ventaId];
        } catch (Exception $e) {
            return ['status' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Expande líneas de producto o combo hacia líneas concretas con variante_id para Venta::registrarVenta().
     *
     * @param array $detalles   Líneas originales de preventa_detalles.
     * @param array $ajustes    Sobrescrituras opcionales indexadas por detalle ID.
     * @param int   $sucursalId Sucursal donde se descontará el inventario.
     * @return array Ítems listos para Venta::registrarVenta().
     * @throws RuntimeException Si algún producto o combo no tiene variante con stock suficiente.
     */
    private function construirCarritoVenta(array $detalles, array $ajustes, int $sucursalId): array
    {
        $carrito = [];

        foreach ($detalles as $det) {
            $detId = (int) $det['id'];
            $ajuste = $ajustes[$detId] ?? [];
            $cantidad = isset($ajuste['cantidad']) ? (int) $ajuste['cantidad'] : (int) $det['cantidad'];
            $precioUnit = isset($ajuste['precio']) ? max(0.0, (float) $ajuste['precio']) : (float) $det['precio_unitario'];

            if ($cantidad <= 0) {
                continue;
            }

            if ((int) ($det['es_combo'] ?? 0) === 1 && !empty($det['combo_id'])) {
                $carrito = array_merge(
                    $carrito,
                    $this->expandirComboParaVenta((int) $det['combo_id'], $cantidad, $precioUnit, (string) $det['nombre_item'], $sucursalId)
                );
                continue;
            }

            $varianteId = !empty($ajuste['variante_id'])
                ? (int) $ajuste['variante_id']
                : (!empty($det['variante_id']) ? (int) $det['variante_id'] : null);

            if ($varianteId === null && !empty($det['producto_id'])) {
                $varianteId = $this->buscarVarianteDisponible((int) $det['producto_id'], $sucursalId, $cantidad);
            }

            if ($varianteId === null) {
                throw new RuntimeException('No se encontró variante disponible para: ' . $det['nombre_item']);
            }

            $carrito[] = [
                'variante_id' => $varianteId,
                'nombre' => $det['nombre_item'],
                'cantidad' => $cantidad,
                'precio' => $precioUnit,
            ];
        }

        return $carrito;
    }

    /**
     * Convierte un combo de pre-venta en sus productos componentes prorrateando el precio del combo.
     *
     * @param int    $comboId       ID del combo.
     * @param int    $cantCombo     Cantidad de combos vendidos.
     * @param float  $precioCombo   Precio unitario del combo.
     * @param string $nombreCombo   Nombre descriptivo del combo.
     * @param int    $sucursalId    Sucursal de venta.
     * @return array Líneas de producto individuales para Venta::registrarVenta().
     * @throws RuntimeException Si el combo no tiene componentes o variantes disponibles.
     */
    private function expandirComboParaVenta(int $comboId, int $cantCombo, float $precioCombo, string $nombreCombo, int $sucursalId): array
    {
        $stmt = $this->conn->prepare("SELECT producto_id, cantidad FROM combo_items WHERE combo_id = :cid");
        $stmt->execute([':cid' => $comboId]);
        $componentes = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($componentes)) {
            throw new RuntimeException('El combo "' . $nombreCombo . '" no tiene productos configurados.');
        }

        $totalUnidades = 0;
        foreach ($componentes as $comp) {
            $totalUnidades += max(1, (int) $comp['cantidad']) * $cantCombo;
        }
        $montoComboTotal = round($precioCombo * $cantCombo, 2);
        $acumulado = 0.0;
        $lineas = [];
        $ultimoIdx = count($componentes) - 1;

        foreach ($componentes as $idx => $comp) {
            $cantLinea = max(1, (int) $comp['cantidad']) * $cantCombo;
            $varId = $this->buscarVarianteDisponible((int) $comp['producto_id'], $sucursalId, $cantLinea);
            if ($varId === null) {
                throw new RuntimeException('Stock o variante insuficiente en sucursal para el combo: ' . $nombreCombo);
            }

            if ($idx === $ultimoIdx) {
                $subtotalLinea = round($montoComboTotal - $acumulado, 2);
                $precioLinea = $cantLinea > 0 ? round($subtotalLinea / $cantLinea, 4) : 0.0;
            } else {
                $precioLinea = $totalUnidades > 0 ? round($montoComboTotal / $totalUnidades, 4) : 0.0;
                $subtotalLinea = round($precioLinea * $cantLinea, 2);
                $acumulado += $subtotalLinea;
            }

            $lineas[] = [
                'variante_id' => $varId,
                'nombre' => $nombreCombo,
                'cantidad' => $cantLinea,
                'precio' => $precioLinea,
            ];
        }

        return $lineas;
    }

    /**
     * Busca la variante con mayor stock disponible en la sucursal para un producto dado.
     *
     * @param int $productoId ID del producto.
     * @param int $sucursalId ID de la sucursal.
     * @param int $minStock   Cantidad mínima preferida.
     * @return int|null ID de variante encontrado o null si el producto no tiene variantes.
     */
    private function buscarVarianteDisponible(int $productoId, int $sucursalId, int $minStock = 1): ?int
    {
        $stmt = $this->conn->prepare(
            "SELECT pv.id, IFNULL(inv.stock_actual, 0) AS stock_actual
             FROM producto_variantes pv
             LEFT JOIN inventario_sucursales inv ON pv.id = inv.variante_id AND inv.sucursal_id = :sid
             WHERE pv.producto_id = :pid
             ORDER BY (CASE WHEN IFNULL(inv.stock_actual, 0) >= :min_s THEN 0 ELSE 1 END),
                      IFNULL(inv.stock_actual, 0) DESC,
                      pv.id ASC
             LIMIT 1"
        );
        $stmt->execute([
            ':sid' => $sucursalId,
            ':pid' => $productoId,
            ':min_s' => $minStock,
        ]);
        $vid = $stmt->fetchColumn();
        return $vid !== false ? (int) $vid : null;
    }

    /**
     * Crea automáticamente las tablas de pre-ventas si aún no existen en MySQL o SQLite.
     *
     * @return void
     */
    private function asegurarEsquema(): void
    {
        if ($this->driver === 'sqlite') {
            $this->conn->exec("
                CREATE TABLE IF NOT EXISTS preventas (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    codigo TEXT NOT NULL,
                    sucursal_id INTEGER NOT NULL DEFAULT 1,
                    total REAL NOT NULL DEFAULT 0,
                    estado TEXT NOT NULL DEFAULT 'pendiente',
                    nota TEXT NULL,
                    venta_id INTEGER NULL,
                    cliente_id INTEGER NULL,
                    usuario_gestion_id INTEGER NULL,
                    fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP,
                    fecha_gestion DATETIME NULL
                );
                CREATE TABLE IF NOT EXISTS preventa_detalles (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    preventa_id INTEGER NOT NULL,
                    producto_id INTEGER NULL,
                    variante_id INTEGER NULL,
                    combo_id INTEGER NULL,
                    es_combo INTEGER NOT NULL DEFAULT 0,
                    nombre_item TEXT NOT NULL,
                    cantidad INTEGER NOT NULL DEFAULT 1,
                    precio_unitario REAL NOT NULL DEFAULT 0,
                    subtotal REAL NOT NULL DEFAULT 0,
                    FOREIGN KEY (preventa_id) REFERENCES preventas(id) ON DELETE CASCADE
                );
            ");
            return;
        }

        $this->conn->exec("
            CREATE TABLE IF NOT EXISTS preventas (
                id INT NOT NULL AUTO_INCREMENT,
                codigo VARCHAR(20) NOT NULL,
                sucursal_id INT NOT NULL DEFAULT 1,
                total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                estado ENUM('pendiente','vendida','descartada') NOT NULL DEFAULT 'pendiente',
                nota TEXT NULL,
                venta_id INT NULL,
                cliente_id INT NULL,
                usuario_gestion_id INT NULL,
                fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP,
                fecha_gestion DATETIME NULL,
                PRIMARY KEY (id),
                KEY idx_preventas_estado (estado)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
        ");

        $this->conn->exec("
            CREATE TABLE IF NOT EXISTS preventa_detalles (
                id INT NOT NULL AUTO_INCREMENT,
                preventa_id INT NOT NULL,
                producto_id INT NULL,
                variante_id INT NULL,
                combo_id INT NULL,
                es_combo TINYINT(1) NOT NULL DEFAULT 0,
                nombre_item VARCHAR(255) NOT NULL,
                cantidad INT NOT NULL DEFAULT 1,
                precio_unitario DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                PRIMARY KEY (id),
                KEY idx_pv_detalles_pv (preventa_id),
                CONSTRAINT fk_pv_detalles_preventa FOREIGN KEY (preventa_id) REFERENCES preventas(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
        ");
    }
}
