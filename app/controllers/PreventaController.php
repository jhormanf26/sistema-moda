<?php
// app/controllers/PreventaController.php
require_once '../app/models/Preventa.php';
require_once '../app/models/Cliente.php';
require_once '../app/models/Sucursal.php';
require_once '../app/models/Empresa.php';

/**
 * Controlador administrativo para revisar, descartar o convertir en ventas reales
 * las pre-ventas generadas desde el botón de WhatsApp en la tienda pública.
 */
class PreventaController
{
    /**
     * Valida que exista sesión iniciada antes de acceder al panel de pre-ventas.
     */
    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        if (!isset($_SESSION['user_id'])) {
            header('Location: ' . BASE_URL . '/auth/index');
            exit;
        }
    }

    /**
     * Muestra la bandeja de pre-ventas filtradas por estado ('pendiente', 'vendida', 'descartada', 'todas').
     *
     * @return void
     */
    public function index(): void
    {
        $estado = $_GET['estado'] ?? 'pendiente';
        if (!in_array($estado, ['pendiente', 'vendida', 'descartada', 'todas'], true)) {
            $estado = 'pendiente';
        }

        $preventaModel = new Preventa();
        $clienteModel = new Cliente();
        $sucursalModel = new Sucursal();
        $empresaModel = new Empresa();

        $preventas = $preventaModel->listarPorEstado($estado);
        $totalPendientes = $preventaModel->contarPendientes();
        $clientes = $clienteModel->listar();
        $sucursales = $sucursalModel->listarActivas();
        $empresa = $empresaModel->obtener() ?: [];

        require_once '../app/views/preventas/index.php';
    }

    /**
     * Marca una pre-venta pendiente como descartada ("No se vendió") para retirarla de pendientes.
     *
     * @return void
     */
    public function descartar(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $payload = json_decode((string) file_get_contents('php://input'), true);
        $id = (int) ($payload['id'] ?? ($_POST['id'] ?? 0));

        if ($id <= 0) {
            echo json_encode(['status' => false, 'message' => 'ID de pre-venta inválido.']);
            return;
        }

        $preventaModel = new Preventa();
        $ok = $preventaModel->descartar($id, (int) $_SESSION['user_id']);
        echo json_encode([
            'status' => $ok,
            'message' => $ok ? 'Pre-venta marcada como no vendida y retirada de pendientes.' : 'No se pudo descartar la pre-venta.',
        ]);
    }

    /**
     * Convierte una pre-venta pendiente en una venta oficial asignando cliente (existente o nuevo),
     * forma de pago, sucursal y cantidades finales.
     *
     * @return void
     */
    public function concretar(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $payload = json_decode((string) file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            echo json_encode(['status' => false, 'message' => 'Solicitud inválida.']);
            return;
        }

        $preventaId = (int) ($payload['preventa_id'] ?? 0);
        if ($preventaId <= 0) {
            echo json_encode(['status' => false, 'message' => 'Pre-venta no especificada.']);
            return;
        }

        $clienteId = (int) ($payload['cliente_id'] ?? 0);
        if (!empty($payload['nuevo_cliente']) && is_array($payload['nuevo_cliente'])) {
            $nc = $payload['nuevo_cliente'];
            $nombreNuevo = trim((string) ($nc['nombre'] ?? ''));
            if ($nombreNuevo === '') {
                echo json_encode(['status' => false, 'message' => 'Ingresa el nombre del nuevo cliente.']);
                return;
            }
            $clienteModel = new Cliente();
            $nuevoId = $clienteModel->registrarYRetornarId([
                'nombre' => $nombreNuevo,
                'documento' => trim((string) ($nc['documento'] ?? '')),
                'telefono' => trim((string) ($nc['telefono'] ?? '')),
                'correo' => trim((string) ($nc['correo'] ?? '')),
                'direccion' => trim((string) ($nc['direccion'] ?? '')),
            ]);
            if ($nuevoId === null) {
                echo json_encode(['status' => false, 'message' => 'No se pudo registrar el nuevo cliente.']);
                return;
            }
            $clienteId = $nuevoId;
        }

        if ($clienteId <= 0) {
            $clienteId = 1;
        }

        $sucursalId = (int) ($payload['sucursal_id'] ?? ($_SESSION['sucursal_id'] ?? 1));
        $formaPago = trim((string) ($payload['forma_pago'] ?? 'contraentrega'));

        $preventaModel = new Preventa();
        $resultado = $preventaModel->concretarVenta($preventaId, [
            'usuario_id' => (int) $_SESSION['user_id'],
            'cliente_id' => $clienteId,
            'sucursal_id' => $sucursalId > 0 ? $sucursalId : 1,
            'forma_pago' => $formaPago,
            'items_ajustados' => $payload['items_ajustados'] ?? [],
        ]);

        echo json_encode($resultado);
    }
}
