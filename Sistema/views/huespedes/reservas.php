<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../models/Reserva.php';
require_once __DIR__ . '/../../models/Habitacion.php';
require_once __DIR__ . '/../../models/Finanzas.php';

requireRoles(['administrador', 'recepcionista']);

$page_title = 'Reservas';
$reservaModel = new Reserva();
$habitacionModel = new Habitacion();
$finanzasModel = new Finanzas();

$mensaje = '';
$tipo_mensaje = '';

if (isset($_GET['msg'])) {
    $mensaje = clean_input($_GET['msg']);
    $tipo_mensaje = clean_input($_GET['type'] ?? 'success');
}

// Procesar acciones POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $accion = $_POST['accion'] ?? '';

        if ($accion === 'crear') {
            $nombre_cliente = clean_input($_POST['nombre_cliente'] ?? '');
            $ci_pasaporte   = clean_input($_POST['ci_pasaporte'] ?? '');
            $celular        = clean_input($_POST['celular'] ?? '');
            $nro_pieza      = clean_input($_POST['nro_pieza'] ?? '');
            $fecha_entrada  = $_POST['fecha_entrada'] ?? date('Y-m-d');
            $nro_dias       = max(1, (int)($_POST['nro_dias'] ?? 1));
            $adelanto       = max(0, floatval($_POST['adelanto'] ?? 0));
            $metodo_pago    = clean_input($_POST['metodo_pago_adelanto'] ?? 'efectivo');
            $observaciones  = clean_input($_POST['observaciones'] ?? '');

            if ($nombre_cliente === '' || $nro_pieza === '') {
                throw new Exception('El nombre del cliente y la habitación son obligatorios.');
            }

            $hab = $habitacionModel->obtenerPorNumero($nro_pieza);
            if (!$hab) {
                throw new Exception('Habitación no encontrada.');
            }

            $fecha_salida = date('Y-m-d', strtotime($fecha_entrada . " +{$nro_dias} days"));
            $estado_inicial = ($adelanto > 0) ? 'confirmada' : 'pendiente';

            $conn = getConnection();
            $conn->beginTransaction();
            try {
                $reserva_id = $reservaModel->crear([
                    'nombre_cliente' => $nombre_cliente,
                    'ci_pasaporte' => $ci_pasaporte !== '' ? $ci_pasaporte : null,
                    'celular' => $celular !== '' ? $celular : null,
                    'habitacion_id' => $hab['id'],
                    'nro_pieza' => $hab['numero'],
                    'fecha_entrada' => $fecha_entrada,
                    'fecha_salida' => $fecha_salida,
                    'nro_dias' => $nro_dias,
                    'adelanto' => $adelanto,
                    'metodo_pago_adelanto' => $metodo_pago,
                    'estado' => $estado_inicial,
                    'observaciones' => $observaciones !== '' ? $observaciones : null
                ]);

                // Registrar adelanto en finanzas si es mayor a 0
                if ($adelanto > 0) {
                    $concepto = "Adelanto reserva #{$reserva_id} - Hab. {$hab['numero']} - {$nombre_cliente}";
                    $finanzasModel->registrarIngreso([
                        'ocupacion_id' => null,
                        'concepto' => $concepto,
                        'monto' => $adelanto,
                        'metodo_pago' => $metodo_pago,
                        'fecha' => date('Y-m-d'),
                        'observaciones' => "Reserva del {$fecha_entrada} al {$fecha_salida}"
                    ]);
                    if ($metodo_pago === 'qr') {
                        $finanzasModel->registrarPagoQR([
                            'ocupacion_id' => null,
                            'monto' => $adelanto,
                            'fecha' => date('Y-m-d'),
                            'numero_transaccion' => !empty($_POST['numero_transaccion']) ? clean_input($_POST['numero_transaccion']) : null,
                            'observaciones' => "Adelanto reserva #{$reserva_id} - Hab. {$hab['numero']}",
                            'concepto' => $concepto,
                            'tipo' => 'externo'
                        ]);
                    }
                }

                $conn->commit();
                header('Location: reservas.php?msg=' . urlencode("Reserva #{$reserva_id} registrada correctamente.") . '&type=success');
                exit;
            } catch (Exception $e) {
                if ($conn->inTransaction()) $conn->rollBack();
                throw $e;
            }
        } elseif ($accion === 'cambiar_estado') {
            $id = (int)($_POST['id'] ?? 0);
            $nuevo_estado = $_POST['estado'] ?? '';
            if ($reservaModel->cambiarEstado($id, $nuevo_estado)) {
                header('Location: reservas.php?msg=' . urlencode("Estado de reserva actualizado a: " . strtoupper($nuevo_estado)) . '&type=success');
                exit;
            }
            throw new Exception('No se pudo actualizar el estado de la reserva.');
        }
    } catch (Exception $e) {
        $mensaje = $e->getMessage();
        $tipo_mensaje = 'danger';
    }
}

$filtro = $_GET['filtro'] ?? 'activas';
$reservas = $reservaModel->obtenerTodas($filtro);
$reservas_hoy = $reservaModel->obtenerReservasDeHoy();
$todas_activas = $reservaModel->obtenerTodas('activas');
$total_adelantos = array_sum(array_column($todas_activas, 'adelanto'));
$habitaciones = $habitacionModel->obtenerTodas();

include __DIR__ . '/../../includes/header.php';
?>

<div class="mb-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
        <h1 class="text-2xl sm:text-3xl font-bold text-gray-900 dark:text-white">Reservas de Habitaciones</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400">Registra reservas futuras, controla adelantos y convierte a Check-in en 1 clic</p>
    </div>
    <a href="<?php echo BASE_PATH; ?>/views/huespedes/activos.php"
       class="px-4 py-2 text-sm font-medium border border-gray-300 dark:border-gray-700 rounded-lg text-gray-700 dark:text-gray-300 hover:bg-gray-50 dark:hover:bg-gray-800 text-center">
        Ver huéspedes activos
    </a>
</div>

<?php if ($mensaje): ?>
    <div class="mb-6 px-4 py-3 rounded-xl border text-sm <?php echo $tipo_mensaje === 'success' ? 'bg-green-50 border-green-200 text-green-800 dark:bg-green-900/20 dark:border-green-800 dark:text-green-200' : 'bg-red-50 border-red-200 text-red-800 dark:bg-red-900/20 dark:border-red-800 dark:text-red-200'; ?>">
        <?php echo $mensaje; ?>
    </div>
<?php endif; ?>

<!-- KPIs -->
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
    <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4">
        <div class="text-xs font-semibold uppercase text-gray-400">Reservas activas</div>
        <div class="text-2xl font-bold text-gray-900 dark:text-white mt-1"><?php echo count($todas_activas); ?></div>
    </div>
    <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4">
        <div class="text-xs font-semibold uppercase text-amber-500">Llegadas para hoy</div>
        <div class="text-2xl font-bold text-amber-600 dark:text-amber-400 mt-1"><?php echo count($reservas_hoy); ?></div>
    </div>
    <div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-4">
        <div class="text-xs font-semibold uppercase text-green-600">Adelantos vigentes</div>
        <div class="text-2xl font-bold text-green-700 dark:text-green-400 mt-1">Bs. <?php echo number_format($total_adelantos, 2); ?></div>
    </div>
</div>

<!-- Formulario Nueva Reserva -->
<div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl p-5 mb-8">
    <h2 class="text-base font-bold text-gray-900 dark:text-white mb-4">Nueva Reserva</h2>
    <form method="POST" class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <input type="hidden" name="accion" value="crear">

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Nombre del Cliente *</label>
            <input type="text" name="nombre_cliente" required placeholder="Ej: Juan Pérez"
                   class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Celular (opcional)</label>
            <input type="tel" name="celular" placeholder="Ej: 71234567"
                   class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">CI / Pasaporte (opcional)</label>
            <input type="text" name="ci_pasaporte" placeholder="Opcional"
                   class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Habitación *</label>
            <select name="nro_pieza" required
                    class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
                <option value="">Seleccione habitación</option>
                <?php foreach ($habitaciones as $hab): ?>
                    <option value="<?php echo htmlspecialchars($hab['numero']); ?>">
                        Hab. <?php echo htmlspecialchars($hab['numero']); ?> - <?php echo htmlspecialchars($hab['tipo']); ?> (Bs. <?php echo number_format($hab['precio_dia'], 0); ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Fecha Entrada *</label>
            <input type="date" name="fecha_entrada" required value="<?php echo date('Y-m-d'); ?>"
                   class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Noches *</label>
            <input type="number" name="nro_dias" required min="1" value="1"
                   class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Adelanto (Bs.)</label>
            <input type="number" name="adelanto" min="0" step="0.50" value="0"
                   class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
        </div>

        <div>
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Método de Adelanto</label>
            <select name="metodo_pago_adelanto"
                    class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
                <option value="efectivo">Efectivo</option>
                <option value="qr">QR</option>
            </select>
        </div>

        <div class="md:col-span-3">
            <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400 mb-1">Observaciones</label>
            <input type="text" name="observaciones" placeholder="Hora estimada de llegada, cama adicional, etc."
                   class="w-full px-3 py-2 text-sm border border-gray-300 dark:border-gray-700 rounded-lg dark:bg-gray-800 dark:text-white">
        </div>

        <div class="flex items-end">
            <button type="submit"
                    class="w-full px-4 py-2 text-sm font-semibold text-white bg-gray-900 hover:bg-gray-800 dark:bg-white dark:text-gray-900 rounded-lg transition-colors">
                Guardar Reserva
            </button>
        </div>
    </form>
</div>

<!-- Filtros -->
<div class="flex flex-wrap gap-2 mb-4">
    <?php
    $tabs = [
        'activas'    => 'Activas',
        'hoy'        => 'Llegadas Hoy',
        'convertida' => 'Convertidas a Check-in',
        'cancelada'  => 'Canceladas',
        'todas'      => 'Todas'
    ];
    foreach ($tabs as $k => $lbl):
        $active = ($filtro === $k);
    ?>
        <a href="reservas.php?filtro=<?php echo $k; ?>"
           class="px-3 py-1.5 text-xs font-semibold rounded-lg border transition-colors <?php echo $active ? 'bg-gray-900 text-white border-gray-900 dark:bg-white dark:text-gray-900' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50 dark:bg-gray-900 dark:text-gray-300 dark:border-gray-700'; ?>">
            <?php echo $lbl; ?>
        </a>
    <?php endforeach; ?>
</div>

<!-- Tabla de Reservas -->
<div class="bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-800 rounded-xl overflow-hidden">
    <?php if (empty($reservas)): ?>
        <div class="p-10 text-center text-sm text-gray-500 dark:text-gray-400">
            No hay reservas en esta categoría.
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-gray-50 dark:bg-gray-800 border-b border-gray-200 dark:border-gray-700 text-xs uppercase text-gray-600 dark:text-gray-400">
                    <tr>
                        <th class="px-4 py-3 text-left">Cliente / Celular</th>
                        <th class="px-4 py-3 text-center">Habitación</th>
                        <th class="px-4 py-3 text-left">Entrada / Salida</th>
                        <th class="px-4 py-3 text-right">Adelanto</th>
                        <th class="px-4 py-3 text-center">Estado</th>
                        <th class="px-4 py-3 text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                    <?php foreach ($reservas as $r):
                        $badge = 'bg-amber-100 text-amber-800';
                        if ($r['estado'] === 'confirmada') $badge = 'bg-blue-100 text-blue-800';
                        elseif ($r['estado'] === 'convertida') $badge = 'bg-green-100 text-green-800';
                        elseif ($r['estado'] === 'cancelada') $badge = 'bg-red-100 text-red-800';
                    ?>
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                        <td class="px-4 py-3">
                            <div class="font-semibold text-gray-900 dark:text-white"><?php echo htmlspecialchars($r['nombre_cliente']); ?></div>
                            <?php if (!empty($r['celular'])): ?>
                                <div class="text-xs text-blue-600 dark:text-blue-400">📱 <?php echo htmlspecialchars($r['celular']); ?></div>
                            <?php endif; ?>
                            <?php if (!empty($r['observaciones'])): ?>
                                <div class="text-xs text-gray-500 mt-0.5"><?php echo htmlspecialchars($r['observaciones']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-block px-2 py-1 text-xs font-bold bg-gray-800 text-white rounded">
                                <?php echo htmlspecialchars($r['nro_pieza']); ?>
                            </span>
                            <div class="text-[11px] text-gray-500 mt-0.5"><?php echo htmlspecialchars($r['tipo_habitacion']); ?></div>
                        </td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-300">
                            <div><?php echo date('d/m/Y', strtotime($r['fecha_entrada'])); ?> → <?php echo date('d/m/Y', strtotime($r['fecha_salida'])); ?></div>
                            <div class="text-xs text-gray-500"><?php echo (int)$r['nro_dias']; ?> noche(s)</div>
                        </td>
                        <td class="px-4 py-3 text-right font-semibold text-gray-900 dark:text-white">
                            Bs. <?php echo number_format((float)$r['adelanto'], 2); ?>
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold <?php echo $badge; ?>">
                                <?php echo strtoupper($r['estado']); ?>
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-center gap-1.5 flex-wrap">
                                <?php if (in_array($r['estado'], ['pendiente', 'confirmada'], true)): ?>
                                    <a href="<?php echo BASE_PATH; ?>/views/huespedes/nuevo.php?reserva_id=<?php echo (int)$r['id']; ?>"
                                       class="px-2.5 py-1.5 text-xs font-semibold text-white bg-green-700 hover:bg-green-800 rounded">
                                        Hacer Check-in
                                    </a>
                                    <?php if ($r['estado'] === 'pendiente'): ?>
                                    <form method="POST" class="inline">
                                        <input type="hidden" name="accion" value="cambiar_estado">
                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                        <input type="hidden" name="estado" value="confirmada">
                                        <button type="submit" class="px-2.5 py-1.5 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded">
                                            Confirmar
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                    <form method="POST" class="inline" onsubmit="return confirm('¿Cancelar esta reserva?');">
                                        <input type="hidden" name="accion" value="cambiar_estado">
                                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>">
                                        <input type="hidden" name="estado" value="cancelada">
                                        <button type="submit" class="px-2.5 py-1.5 text-xs font-semibold text-white bg-red-700 hover:bg-red-800 rounded">
                                            Cancelar
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs text-gray-400">—</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/../../includes/footer.php'; ?>
