<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/TurnoRecepcionista.php';

class Finanzas {
    private $conn;
    private $turnoModel;
    
    public function __construct() {
        $this->conn = getConnection();
        $this->turnoModel = new TurnoRecepcionista();
    }
    
    // INGRESOS
    public function registrarIngreso($datos) {
        // Obtener recepcionista de sesión o especificado
        if (!isset($datos['recepcionista'])) {
            $datos['recepcionista'] = $_SESSION['recepcionista_actual'] ?? $_SESSION['usuario'] ?? 'Sistema';
        }
        
        $sql = "INSERT INTO ingresos (ocupacion_id, concepto, monto, metodo_pago, fecha, hora, observaciones, recepcionista)
                VALUES (:ocupacion_id, :concepto, :monto, :metodo_pago, :fecha, :hora, :observaciones, :recepcionista)";
        
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([
            ':ocupacion_id' => $datos['ocupacion_id'] ?? null,
            ':concepto' => $datos['concepto'],
            ':monto' => $datos['monto'],
            ':metodo_pago' => $datos['metodo_pago'],
            ':fecha' => $datos['fecha'],
            ':hora' => $datos['hora'] ?? date('H:i:s'),
            ':observaciones' => $datos['observaciones'] ?? null,
            ':recepcionista' => $datos['recepcionista']
        ]);
    }
    
    public function obtenerIngresos($fecha_inicio = null, $fecha_fin = null) {
        $sql = "SELECT i.*, ro.nro_pieza, h.nombres_apellidos 
                FROM ingresos i
                LEFT JOIN registro_ocupacion ro ON i.ocupacion_id = ro.id
                LEFT JOIN huespedes h ON ro.huesped_id = h.id
                WHERE 1=1";
        
        $params = [];
        if ($fecha_inicio) {
            $sql .= " AND i.fecha >= :fecha_inicio";
            $params[':fecha_inicio'] = $fecha_inicio;
        }
        if ($fecha_fin) {
            $sql .= " AND i.fecha <= :fecha_fin";
            $params[':fecha_fin'] = $fecha_fin;
        }
        
        $sql .= " ORDER BY i.fecha DESC, i.hora DESC";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    // EGRESOS
    public function registrarEgreso($datos) {
        // Obtener recepcionista de sesión o especificado
        if (!isset($datos['recepcionista'])) {
            $datos['recepcionista'] = $_SESSION['recepcionista_actual'] ?? $_SESSION['usuario'] ?? 'Sistema';
        }
        
        $sql = "INSERT INTO egresos (concepto, monto, categoria, fecha, hora, observaciones, recepcionista)
                VALUES (:concepto, :monto, :categoria, :fecha, :hora, :observaciones, :recepcionista)";
        
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([
            ':concepto' => $datos['concepto'],
            ':monto' => $datos['monto'],
            ':categoria' => $datos['categoria'] ?? null,
            ':fecha' => $datos['fecha'],
            ':hora' => $datos['hora'] ?? date('H:i:s'),
            ':observaciones' => $datos['observaciones'] ?? null,
            ':recepcionista' => $datos['recepcionista']
        ]);
    }
    
    public function obtenerEgresos($fecha_inicio = null, $fecha_fin = null) {
        $sql = "SELECT * FROM egresos WHERE 1=1";
        
        $params = [];
        if ($fecha_inicio) {
            $sql .= " AND fecha >= :fecha_inicio";
            $params[':fecha_inicio'] = $fecha_inicio;
        }
        if ($fecha_fin) {
            $sql .= " AND fecha <= :fecha_fin";
            $params[':fecha_fin'] = $fecha_fin;
        }
        
        $sql .= " ORDER BY fecha DESC, hora DESC";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    // PAGOS QR
    public function registrarPagoQR($datos) {
        // Obtener recepcionista de sesión o especificado
        if (!isset($datos['recepcionista'])) {
            $datos['recepcionista'] = $_SESSION['recepcionista_actual'] ?? $_SESSION['usuario'] ?? 'Sistema';
        }
        
        $sql = "INSERT INTO pagos_qr (ocupacion_id, monto, fecha, hora, numero_transaccion, observaciones, concepto, tipo, recepcionista)
                VALUES (:ocupacion_id, :monto, :fecha, :hora, :numero_transaccion, :observaciones, :concepto, :tipo, :recepcionista)";
        
        // Determinar tipo automáticamente si no se especifica
        $tipo = $datos['tipo'] ?? ($datos['ocupacion_id'] ? 'huesped' : 'externo');
        
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([
            ':ocupacion_id' => $datos['ocupacion_id'] ?? null,
            ':monto' => $datos['monto'],
            ':fecha' => $datos['fecha'],
            ':hora' => $datos['hora'] ?? date('H:i:s'),
            ':numero_transaccion' => $datos['numero_transaccion'] ?? null,
            ':observaciones' => $datos['observaciones'] ?? null,
            ':concepto' => $datos['concepto'] ?? null,
            ':tipo' => $tipo,
            ':recepcionista' => $datos['recepcionista']
        ]);
    }
    
    public function obtenerPagosQR($fecha_inicio = null, $fecha_fin = null) {
        $sql = "SELECT pqr.*, ro.nro_pieza, h.nombres_apellidos
                FROM pagos_qr pqr
                LEFT JOIN registro_ocupacion ro ON pqr.ocupacion_id = ro.id
                LEFT JOIN huespedes h ON ro.huesped_id = h.id
                WHERE 1=1";
        
        $params = [];
        if ($fecha_inicio) {
            $sql .= " AND pqr.fecha >= :fecha_inicio";
            $params[':fecha_inicio'] = $fecha_inicio;
        }
        if ($fecha_fin) {
            $sql .= " AND pqr.fecha <= :fecha_fin";
            $params[':fecha_fin'] = $fecha_fin;
        }
        
        $sql .= " ORDER BY pqr.fecha DESC, pqr.hora DESC";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
    
    /**
     * Obtener el total de pagos QR en un rango de fechas
     * Útil para el cierre de caja
     */
    public function obtenerTotalPagosQR($fecha_inicio, $fecha_fin) {
        $sql = "SELECT COALESCE(SUM(monto), 0) as total
                FROM pagos_qr
                WHERE fecha >= :fecha_inicio AND fecha <= :fecha_fin";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            ':fecha_inicio' => $fecha_inicio,
            ':fecha_fin' => $fecha_fin
        ]);
        $result = $stmt->fetch();
        return $result['total'];
    }
    
    // EDICIÓN Y GESTIÓN DE INGRESOS
    public function obtenerIngresoPorId($id) {
        $sql = "SELECT i.*, ro.nro_pieza, h.nombres_apellidos 
                FROM ingresos i
                LEFT JOIN registro_ocupacion ro ON i.ocupacion_id = ro.id
                LEFT JOIN huespedes h ON ro.huesped_id = h.id
                WHERE i.id = :id";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }
    
    public function editarMetodoPagoIngreso($id, $metodo_pago_nuevo, $numero_transaccion = null) {
        try {
            $this->conn->beginTransaction();
            
            // Obtener el ingreso actual
            $ingreso = $this->obtenerIngresoPorId($id);
            if (!$ingreso) {
                throw new Exception("Ingreso no encontrado");
            }
            
            $metodo_anterior = $ingreso['metodo_pago'];
            
            // Actualizar el método de pago en ingresos
            $sql = "UPDATE ingresos SET metodo_pago = :metodo_pago WHERE id = :id";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([
                ':metodo_pago' => $metodo_pago_nuevo,
                ':id' => $id
            ]);
            
            // Gestionar tabla pagos_qr
            if ($metodo_anterior === 'qr' && $metodo_pago_nuevo !== 'qr') {
                // Buscar el ID ESPECÍFICO del registro en pagos_qr (LIMIT 1 para seguridad)
                // Esto evita eliminar múltiples registros con el mismo monto y fecha
                $sql_buscar = "SELECT id FROM pagos_qr 
                               WHERE ocupacion_id = :ocupacion_id 
                               AND monto = :monto 
                               AND fecha = :fecha 
                               ORDER BY id DESC 
                               LIMIT 1";
                $stmt_buscar = $this->conn->prepare($sql_buscar);
                $stmt_buscar->execute([
                    ':ocupacion_id' => $ingreso['ocupacion_id'],
                    ':monto'        => $ingreso['monto'],
                    ':fecha'        => $ingreso['fecha']
                ]);
                $pago_qr = $stmt_buscar->fetch();
                
                if ($pago_qr) {
                    // Eliminar solo por ID — completamente seguro
                    $sql = "DELETE FROM pagos_qr WHERE id = :id";
                    $stmt = $this->conn->prepare($sql);
                    $stmt->execute([':id' => $pago_qr['id']]);
                }
            } elseif ($metodo_anterior !== 'qr' && $metodo_pago_nuevo === 'qr') {
                // Agregar a pagos_qr si se cambió a QR desde otro método
                $datos_qr = [
                    'ocupacion_id' => $ingreso['ocupacion_id'],
                    'monto' => $ingreso['monto'],
                    'fecha' => $ingreso['fecha'],
                    'hora' => $ingreso['hora'],
                    'numero_transaccion' => $numero_transaccion,
                    'observaciones' => 'Cambio de método de pago desde ' . strtoupper($metodo_anterior)
                ];
                $this->registrarPagoQR($datos_qr);
            }
            
            $this->conn->commit();
            return true;
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Error en editarMetodoPagoIngreso: " . $e->getMessage());
            return false;
        }
    }
    
    public function obtenerIngresosPendientes() {
        $sql = "SELECT i.*, ro.nro_pieza, h.nombres_apellidos, h.ci_pasaporte
                FROM ingresos i
                LEFT JOIN registro_ocupacion ro ON i.ocupacion_id = ro.id
                LEFT JOIN huespedes h ON ro.huesped_id = h.id
                WHERE i.metodo_pago = 'pendiente'
                ORDER BY i.fecha DESC, i.hora DESC";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    public function completarPagoPendiente($id, $metodo_pago, $numero_transaccion = null, $descuento = 0, $motivo_descuento = '') {
        try {
            $this->conn->beginTransaction();

            // Obtener el ingreso actual
            $ingreso = $this->obtenerIngresoPorId($id);
            if (!$ingreso) {
                throw new Exception("Ingreso no encontrado");
            }

            // Calcular monto final aplicando descuento
            $descuento  = max(0, floatval($descuento));
            $monto_original = floatval($ingreso['monto']);
            $monto_final    = max(0, $monto_original - $descuento);

            // Actualizar monto y método de pago en ingresos
            $concepto_nuevo = $ingreso['concepto'];
            if ($descuento > 0 && $motivo_descuento !== '') {
                $concepto_nuevo .= ' | Descuento: ' . $motivo_descuento;
            } elseif ($descuento > 0) {
                $concepto_nuevo .= ' | Descuento aplicado al completar pago pendiente';
            }

            $sql = "UPDATE ingresos SET metodo_pago = :metodo_pago, monto = :monto, concepto = :concepto WHERE id = :id";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([
                ':metodo_pago' => $metodo_pago,
                ':monto'       => $monto_final,
                ':concepto'    => $concepto_nuevo,
                ':id'          => $id
            ]);

            // Gestionar tabla pagos_qr igual que editarMetodoPagoIngreso
            $metodo_anterior = $ingreso['metodo_pago'];
            if ($metodo_anterior === 'qr' && $metodo_pago !== 'qr') {
                $sql_buscar = "SELECT id FROM pagos_qr 
                               WHERE ocupacion_id = :ocupacion_id 
                               AND monto = :monto 
                               AND fecha = :fecha 
                               ORDER BY id DESC 
                               LIMIT 1";
                $stmt_buscar = $this->conn->prepare($sql_buscar);
                $stmt_buscar->execute([
                    ':ocupacion_id' => $ingreso['ocupacion_id'],
                    ':monto'        => $monto_original,
                    ':fecha'        => $ingreso['fecha']
                ]);
                $pago_qr = $stmt_buscar->fetch();
                if ($pago_qr) {
                    $this->conn->prepare("DELETE FROM pagos_qr WHERE id = :id")->execute([':id' => $pago_qr['id']]);
                }
            } elseif ($metodo_anterior !== 'qr' && $metodo_pago === 'qr') {
                $this->registrarPagoQR([
                    'ocupacion_id'       => $ingreso['ocupacion_id'],
                    'monto'              => $monto_final,
                    'fecha'              => $ingreso['fecha'],
                    'hora'               => $ingreso['hora'],
                    'numero_transaccion' => $numero_transaccion,
                    'observaciones'      => 'Pago pendiente completado' . ($descuento > 0 ? " con descuento Bs. $descuento" : ''),
                    'concepto'           => $concepto_nuevo,
                    'tipo'               => $ingreso['ocupacion_id'] ? 'huesped' : 'externo'
                ]);
            }

            $this->conn->commit();
            return true;
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Error en completarPagoPendiente: " . $e->getMessage());
            return false;
        }
    }
    
    // RESUMEN
    public function obtenerResumen($fecha_inicio, $fecha_fin) {
        $resumen = [
            'total_ingresos' => 0,
            'total_egresos' => 0,
            'total_qr' => 0,
            'balance' => 0
        ];
        
        // Total ingresos
        $sql = "SELECT SUM(monto) as total FROM ingresos WHERE fecha BETWEEN :fi AND :ff";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':fi' => $fecha_inicio, ':ff' => $fecha_fin]);
        $result = $stmt->fetch();
        $resumen['total_ingresos'] = $result['total'] ?? 0;
        
        // Total egresos
        $sql = "SELECT SUM(monto) as total FROM egresos WHERE fecha BETWEEN :fi AND :ff";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':fi' => $fecha_inicio, ':ff' => $fecha_fin]);
        $result = $stmt->fetch();
        $resumen['total_egresos'] = $result['total'] ?? 0;
        
        // Total QR
        $sql = "SELECT SUM(monto) as total FROM pagos_qr WHERE fecha BETWEEN :fi AND :ff";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':fi' => $fecha_inicio, ':ff' => $fecha_fin]);
        $result = $stmt->fetch();
        $resumen['total_qr'] = $result['total'] ?? 0;
        
        $resumen['balance'] = $resumen['total_ingresos'] - $resumen['total_egresos'];
        
        return $resumen;
    }
}
?>
