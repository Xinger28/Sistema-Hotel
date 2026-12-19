<?php
require_once __DIR__ . '/../config/config.php';

class RegistroOcupacion {
    public $conn; // Hacer público para acceso a errores
    
    public function __construct() {
        $this->conn = getConnection();
    }
    
    public function crear($datos) {
        try {
            $sql = "INSERT INTO registro_ocupacion (huesped_id, habitacion_id, nro_pieza, prox_destino, 
                    via_ingreso, fecha_ingreso, nro_dias, fecha_salida_estimada) 
                    VALUES (:huesped_id, :habitacion_id, :nro_pieza, :prox_destino, :via_ingreso, 
                    :fecha_ingreso, :nro_dias, :fecha_salida_estimada)";
            
            $stmt = $this->conn->prepare($sql);
            $result = $stmt->execute([
                ':huesped_id' => $datos['huesped_id'],
                ':habitacion_id' => $datos['habitacion_id'],
                ':nro_pieza' => $datos['nro_pieza'],
                ':prox_destino' => $datos['prox_destino'] ?? null,
                ':via_ingreso' => $datos['via_ingreso'] ?? null,
                ':fecha_ingreso' => $datos['fecha_ingreso'],
                ':nro_dias' => $datos['nro_dias'],
                ':fecha_salida_estimada' => $datos['fecha_salida_estimada']
            ]);
            
            if ($result) {
                $insertId = $this->conn->lastInsertId();
                
                $actualizado = $this->actualizarEstadoHabitacion($datos['habitacion_id'], 'ocupada');
                if (!$actualizado) {
                    error_log("ADVERTENCIA: No se pudo actualizar estado de habitación ID: " . $datos['habitacion_id']);
                }
                
                return $insertId;
            }
            return false;
        } catch (PDOException $e) {
            error_log("Error en RegistroOcupacion::crear: " . $e->getMessage());
            throw $e; // Lanzar la excepción para que el controlador pueda manejarla
        }
    }
    
    public static function obtenerCapacidadPorTipo($tipo) {
        switch (strtolower(trim((string)$tipo))) {
            case 'individual':
                return 1;
            case 'doble':
            case 'matrimonial':
                return 2;
            case 'triple':
                return 3;
            case 'familiar':
            case 'suite':
            case 'cuádruple':
            case 'cuadruple':
                return 4;
            default:
                return 2;
        }
    }

    public function obtenerActivos() {
        $sql = "SELECT ro.*, h.nombres_apellidos, h.ci_pasaporte, h.celular, h.genero, h.edad, 
                h.estado_civil, h.nacionalidad, h.profesion, h.objeto, h.procedencia,
                hab.numero as numero_habitacion, hab.tipo as tipo_habitacion,
                (SELECT COUNT(*) FROM registro_ocupacion ro_cnt
                 WHERE ro_cnt.habitacion_id = ro.habitacion_id AND ro_cnt.estado = 'activo') as ocupantes_actuales
                FROM registro_ocupacion ro
                INNER JOIN huespedes h ON ro.huesped_id = h.id
                INNER JOIN habitaciones hab ON ro.habitacion_id = hab.id
                WHERE ro.estado = 'activo'
                ORDER BY ro.fecha_ingreso DESC";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    /**
     * Obtener ocupaciones finalizadas recientemente (últimas 24-48 horas)
     * Útil para reactivar/extender si el huésped regresa el mismo día
     */
    public function obtenerRecientementeFinalizados($horas = 48) {
        $fecha_limite = date('Y-m-d H:i:s', strtotime("-$horas hours"));
        
        $sql = "SELECT ro.*, ro.huesped_id, h.nombres_apellidos, h.ci_pasaporte, h.genero, h.edad, 
                h.estado_civil, h.nacionalidad, h.profesion, h.objeto, h.procedencia,
                hab.numero as numero_habitacion
                FROM registro_ocupacion ro
                INNER JOIN huespedes h ON ro.huesped_id = h.id
                INNER JOIN habitaciones hab ON ro.habitacion_id = hab.id
                WHERE ro.estado = 'finalizado'
                AND ro.fecha_salida_real >= :fecha_limite
                ORDER BY ro.fecha_salida_real DESC";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':fecha_limite' => $fecha_limite]);
        return $stmt->fetchAll();
    }
    
    public function obtenerTodos($limit = 100) {
        $sql = "SELECT ro.*, h.nombres_apellidos, h.ci_pasaporte, hab.numero as numero_habitacion
                FROM registro_ocupacion ro
                INNER JOIN huespedes h ON ro.huesped_id = h.id
                INNER JOIN habitaciones hab ON ro.habitacion_id = hab.id
                ORDER BY ro.fecha_ingreso DESC
                LIMIT :limit";
        
        $stmt = $this->conn->prepare($sql);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
    
    public function finalizarOcupacion($id, $fecha_salida_real, $cambiar_estado = true) {
        $sql = "UPDATE registro_ocupacion SET 
                estado = 'finalizado',
                fecha_salida_real = :fecha_salida
                WHERE id = :id";
        
        $stmt = $this->conn->prepare($sql);
        $result = $stmt->execute([
            ':id' => $id,
            ':fecha_salida' => $fecha_salida_real
        ]);
        
        // Solo cambiar estado de habitación si se especifica
        if ($result && $cambiar_estado) {
            $ocupacion = $this->obtenerPorId($id);
            if ($ocupacion) {
                // Verificar si hay otros huéspedes activos en la misma habitación
                $sql = "SELECT COUNT(*) as total FROM registro_ocupacion 
                        WHERE habitacion_id = :habitacion_id 
                        AND estado = 'activo' 
                        AND id != :id_actual";
                $stmt = $this->conn->prepare($sql);
                $stmt->execute([
                    ':habitacion_id' => $ocupacion['habitacion_id'],
                    ':id_actual' => $id
                ]);
                $otros_huespedes = $stmt->fetch();
                
                // Si hay otros huéspedes activos, mantener habitación "ocupada"
                // Si no hay más huéspedes activos, cambiar a "limpieza"
                if ($otros_huespedes['total'] > 0) {
                    // Mantener como ocupada porque hay más huéspedes
                    $this->actualizarEstadoHabitacion($ocupacion['habitacion_id'], 'ocupada');
                } else {
                    // Cambiar a limpieza porque ya no hay huéspedes activos
                    $this->actualizarEstadoHabitacion($ocupacion['habitacion_id'], 'limpieza');
                }
            }
        }
        
        return $result;
    }
    
    public function obtenerPorId($id) {
        $sql = "SELECT * FROM registro_ocupacion WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }
    
    public function actualizar($id, $datos) {
        try {
            $actual = $this->obtenerPorId($id);
            if (!$actual) {
                throw new Exception("Ocupación no encontrada.");
            }

            $habitacion_id_nueva = $actual['habitacion_id'];
            if (!empty($datos['nro_pieza']) && $datos['nro_pieza'] != $actual['nro_pieza']) {
                $stmtHab = $this->conn->prepare("SELECT id FROM habitaciones WHERE numero = :num LIMIT 1");
                $stmtHab->execute([':num' => $datos['nro_pieza']]);
                $habNueva = $stmtHab->fetch();
                if ($habNueva) {
                    $habitacion_id_nueva = $habNueva['id'];
                }
            }

            $sql = "UPDATE registro_ocupacion SET 
                    habitacion_id = :habitacion_id,
                    nro_pieza = :nro_pieza,
                    prox_destino = :prox_destino,
                    via_ingreso = :via_ingreso,
                    nro_dias = :nro_dias,
                    fecha_salida_estimada = date(fecha_ingreso, '+' || :nro_dias_calc || ' days')
                    WHERE id = :id";
            
            $stmt = $this->conn->prepare($sql);
            $ok = $stmt->execute([
                ':id' => $id,
                ':habitacion_id' => $habitacion_id_nueva,
                ':nro_pieza' => $datos['nro_pieza'],
                ':prox_destino' => $datos['prox_destino'] ?? null,
                ':via_ingreso' => $datos['via_ingreso'] ?? null,
                ':nro_dias' => $datos['nro_dias'],
                ':nro_dias_calc' => $datos['nro_dias']
            ]);

            // Si cambió de habitación y la ocupación está activa, actualizar estados
            if ($ok && $habitacion_id_nueva != $actual['habitacion_id'] && $actual['estado'] === 'activo') {
                $this->actualizarEstadoHabitacion($habitacion_id_nueva, 'ocupada');
                $stmtOtros = $this->conn->prepare("SELECT COUNT(*) FROM registro_ocupacion WHERE habitacion_id = :hid AND estado = 'activo'");
                $stmtOtros->execute([':hid' => $actual['habitacion_id']]);
                if ((int)$stmtOtros->fetchColumn() === 0) {
                    $this->actualizarEstadoHabitacion($actual['habitacion_id'], 'disponible');
                }
            }

            return $ok;
        } catch (PDOException $e) {
            error_log("Error en RegistroOcupacion::actualizar: " . $e->getMessage());
            throw $e;
        }
    }
    
    private function actualizarEstadoHabitacion($habitacion_id, $estado) {
        $sql = "UPDATE habitaciones SET estado = :estado WHERE id = :id";
        $stmt = $this->conn->prepare($sql);
        return $stmt->execute([':estado' => $estado, ':id' => $habitacion_id]);
    }
    
    /**
     * Verifica automáticamente las fechas de salida estimadas
     * y cambia habitaciones a "limpieza" cuando el huésped debe salir.
     * Regla: se finaliza la ocupación cuando ya pasaron las 05:00 AM
     * del día siguiente a la fecha_salida_estimada (si el huésped no extendió
     * antes de ese momento, debe registrarse de nuevo).
     */
    public function verificarSalidasAutomaticas() {
        try {
            // Corte: 05:00 AM del día siguiente a la fecha_salida_estimada.
            // DATE_ADD(fecha_salida_estimada, INTERVAL 1 DAY) da el día siguiente;
            // comparamos contra la hora actual para saber si ya pasaron las 5am.
            $sql = "SELECT ro.*, hab.id as habitacion_id 
                    FROM registro_ocupacion ro
                    INNER JOIN habitaciones hab ON ro.habitacion_id = hab.id
                    WHERE ro.estado = 'activo' 
                    AND datetime(ro.fecha_salida_estimada, '+1 day', '+5 hours') <= datetime('now', 'localtime')";
            
            $stmt = $this->conn->prepare($sql);
            $stmt->execute();
            $ocupaciones_vencidas = $stmt->fetchAll();
            
            foreach ($ocupaciones_vencidas as $ocupacion) {
                // Finalizar la ocupación con hora actual
                $this->finalizarOcupacion($ocupacion['id'], date('Y-m-d H:i:s'), true);
            }
            
            return count($ocupaciones_vencidas);
        } catch (PDOException $e) {
            error_log("Error en verificarSalidasAutomaticas: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Buscar registro reciente de un huésped en una habitación específica.
     * Solo permite reactivar si la salida fue HOY y aún no son las 05:00 AM
     * del día siguiente (es decir, el huésped todavía está "en tiempo").
     * Pasadas las 5am del día siguiente, debe registrarse como nuevo ingreso.
     */
    public function buscarRegistroReciente($huesped_id, $habitacion_id, $dias_atras = 2) {
        try {
            // Límite: 05:00 AM del día siguiente a fecha_salida_estimada.
            // Si ya pasó ese momento, no se considera "reciente".
            $sql = "SELECT * FROM registro_ocupacion 
                    WHERE huesped_id = :huesped_id 
                    AND habitacion_id = :habitacion_id
                    AND estado = 'finalizado'
                    AND datetime(fecha_salida_estimada, '+1 day', '+5 hours') > datetime('now', 'localtime')
                    ORDER BY fecha_salida_estimada DESC 
                    LIMIT 1";
            
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([
                ':huesped_id'    => $huesped_id,
                ':habitacion_id' => $habitacion_id
            ]);
            
            return $stmt->fetch();
        } catch (PDOException $e) {
            error_log("Error en buscarRegistroReciente: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Obtener todos los huéspedes activos de una habitación
     */
    public function obtenerHuespedesActivosPorHabitacion($habitacion_id) {
        try {
            $sql = "SELECT ro.*, h.nombres_apellidos, h.ci_pasaporte, h.genero, h.edad, 
                    hab.numero, hab.precio_dia
                    FROM registro_ocupacion ro
                    INNER JOIN huespedes h ON ro.huesped_id = h.id
                    INNER JOIN habitaciones hab ON ro.habitacion_id = hab.id
                    WHERE ro.habitacion_id = :habitacion_id 
                    AND ro.estado = 'activo'
                    ORDER BY ro.fecha_ingreso ASC";
            
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':habitacion_id' => $habitacion_id]);
            return $stmt->fetchAll();
        } catch (Exception $e) {
            error_log("Error en obtenerHuespedesActivosPorHabitacion: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Extender la estadía de UNA HABITACIÓN (todos los huéspedes)
     * Actualiza fecha_salida_estimada, nro_dias y reactiva si está finalizado
     * TODOS los huéspedes de la habitación se extienden juntos
     */
    public function extenderEstadiaHabitacion($habitacion_id, $dias_adicionales) {
        try {
            $this->conn->beginTransaction();
            
            // Obtener TODOS los registros activos O finalizados aún dentro de la ventana
            // de gracia (hasta las 05:00 AM del día siguiente a la salida estimada).
            $sql = "SELECT * FROM registro_ocupacion 
                    WHERE habitacion_id = :habitacion_id 
                    AND (estado = 'activo' OR 
                         (estado = 'finalizado' AND datetime(fecha_salida_estimada, '+1 day', '+5 hours') > datetime('now', 'localtime')))
                    ORDER BY fecha_ingreso ASC";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':habitacion_id' => $habitacion_id]);
            $ocupaciones = $stmt->fetchAll();
            
            if (empty($ocupaciones)) {
                throw new Exception("No hay huéspedes en esta habitación para extender");
            }
            
            // Usar la fecha de salida del primer registro (todos deberían tener la misma)
            $fecha_salida_actual = $ocupaciones[0]['fecha_salida_estimada'];
            $nueva_fecha_salida = date('Y-m-d', strtotime($fecha_salida_actual . " +$dias_adicionales days"));

            // Validar que la extensión no pise una reserva futura (salir el mismo día de entrada de la reserva al mediodía SÍ está permitido)
            $stmtRes = $this->conn->prepare(
                "SELECT id, nombre_cliente, fecha_entrada, fecha_salida
                 FROM reservas
                 WHERE habitacion_id = :hid
                 AND estado IN ('pendiente', 'confirmada')
                 AND fecha_entrada < :nueva_salida
                 AND fecha_salida > :salida_actual
                 ORDER BY fecha_entrada ASC
                 LIMIT 1"
            );
            $stmtRes->execute([
                ':hid' => $habitacion_id,
                ':nueva_salida' => $nueva_fecha_salida,
                ':salida_actual' => $fecha_salida_actual
            ]);
            $reservaConflicto = $stmtRes->fetch();
            if ($reservaConflicto) {
                $maxPermitido = date('d/m/Y', strtotime($reservaConflicto['fecha_entrada']));
                throw new Exception(
                    "No se puede extender hasta el " . date('d/m/Y', strtotime($nueva_fecha_salida)) .
                    ": existe una reserva de {$reservaConflicto['nombre_cliente']} desde el {$maxPermitido}. " .
                    "Como máximo puede quedarse hasta el {$maxPermitido} (salida 12:00 PM)."
                );
            }
            
            // Actualizar TODOS los registros de la habitación (activos y finalizados recientes)
            $sql = "UPDATE registro_ocupacion 
                    SET nro_dias = nro_dias + :dias_adicionales,
                        fecha_salida_estimada = :fecha_salida_estimada,
                        estado = 'activo',
                        fecha_salida_real = NULL
                    WHERE habitacion_id = :habitacion_id 
                    AND (estado = 'activo' OR 
                         (estado = 'finalizado' AND datetime(fecha_salida_estimada, '+1 day', '+5 hours') > datetime('now', 'localtime')))";
            
            $stmt = $this->conn->prepare($sql);
            $result = $stmt->execute([
                ':dias_adicionales' => $dias_adicionales,
                ':fecha_salida_estimada' => $nueva_fecha_salida,
                ':habitacion_id' => $habitacion_id
            ]);
            
            if ($result) {
                // Asegurar que la habitación esté en estado 'ocupada'
                $this->actualizarEstadoHabitacion($habitacion_id, 'ocupada');
                
                $this->conn->commit();
                
                $nuevo_total_dias = $ocupaciones[0]['nro_dias'] + $dias_adicionales;
                $huespedes_actualizados = count($ocupaciones);
                
                return [
                    'success' => true,
                    'nueva_fecha_salida' => $nueva_fecha_salida,
                    'total_dias' => $nuevo_total_dias,
                    'huespedes_actualizados' => $huespedes_actualizados
                ];
            }
            
            $this->conn->rollBack();
            return ['success' => false, 'error' => 'No se pudo actualizar los registros'];
            
        } catch (Exception $e) {
            $this->conn->rollBack();
            error_log("Error en extenderEstadiaHabitacion: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
    
    /**
     * @deprecated Use extenderEstadiaHabitacion() en su lugar
     * Mantener por compatibilidad, pero redirige al nuevo método
     */
    public function extenderEstadia($ocupacion_id, $dias_adicionales) {
        try {
            // Obtener la habitación de esta ocupación
            $sql = "SELECT habitacion_id FROM registro_ocupacion WHERE id = :id";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':id' => $ocupacion_id]);
            $ocupacion = $stmt->fetch();
            
            if (!$ocupacion) {
                throw new Exception("Ocupación no encontrada");
            }
            
            // Usar el nuevo método que extiende toda la habitación
            return $this->extenderEstadiaHabitacion($ocupacion['habitacion_id'], $dias_adicionales);
            
        } catch (Exception $e) {
            error_log("Error en extenderEstadia: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Agrega un huésped adicional a una habitación ya activa.
     * Copia los datos de estadía del registro existente (fechas, días, pieza).
     * NO genera ningún ingreso/cobro adicional.
     */
    public function agregarHuespedAHabitacion($habitacion_id, $huesped_id) {
        try {
            // Validar que la habitación permita más huéspedes (no Individual ni llena)
            $sql = "SELECT numero, tipo FROM habitaciones WHERE id = :habitacion_id";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':habitacion_id' => $habitacion_id]);
            $hab = $stmt->fetch();
            if (!$hab) {
                throw new Exception("Habitación no encontrada.");
            }
            $capacidad_maxima = self::obtenerCapacidadPorTipo($hab['tipo']);

            $sql = "SELECT COUNT(*) as total FROM registro_ocupacion
                    WHERE habitacion_id = :habitacion_id AND estado = 'activo'";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':habitacion_id' => $habitacion_id]);
            $ocupantes_actuales = (int)$stmt->fetch()['total'];

            if ($ocupantes_actuales >= $capacidad_maxima) {
                throw new Exception("La habitación {$hab['numero']} ({$hab['tipo']}) ya alcanzó su capacidad máxima de {$capacidad_maxima} persona(s).");
            }

            // Verificar que el huésped no esté ya activo en esta habitación
            $sql = "SELECT id FROM registro_ocupacion
                    WHERE habitacion_id = :habitacion_id
                    AND huesped_id = :huesped_id
                    AND estado = 'activo'";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([
                ':habitacion_id' => $habitacion_id,
                ':huesped_id'    => $huesped_id
            ]);
            if ($stmt->fetch()) {
                throw new Exception("Este huésped ya está registrado activo en esa habitación.");
            }

            // Obtener el primer registro activo de la habitación para copiar datos de estadía
            $sql = "SELECT * FROM registro_ocupacion
                    WHERE habitacion_id = :habitacion_id
                    AND estado = 'activo'
                    ORDER BY fecha_ingreso ASC
                    LIMIT 1";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([':habitacion_id' => $habitacion_id]);
            $referencia = $stmt->fetch();

            if (!$referencia) {
                throw new Exception("No se encontró una ocupación activa para la habitación indicada.");
            }

            // Insertar la nueva fila en registro_ocupacion sin generar pago
            $sql = "INSERT INTO registro_ocupacion
                        (huesped_id, habitacion_id, nro_pieza, prox_destino, via_ingreso,
                         fecha_ingreso, nro_dias, fecha_salida_estimada, estado)
                    VALUES
                        (:huesped_id, :habitacion_id, :nro_pieza, :prox_destino, :via_ingreso,
                         :fecha_ingreso, :nro_dias, :fecha_salida_estimada, 'activo')";
            $stmt = $this->conn->prepare($sql);
            $stmt->execute([
                ':huesped_id'           => $huesped_id,
                ':habitacion_id'        => $habitacion_id,
                ':nro_pieza'            => $referencia['nro_pieza'],
                ':prox_destino'         => $referencia['prox_destino'],
                ':via_ingreso'          => $referencia['via_ingreso'],
                ':fecha_ingreso'        => $referencia['fecha_ingreso'],
                ':nro_dias'             => $referencia['nro_dias'],
                ':fecha_salida_estimada'=> $referencia['fecha_salida_estimada'],
            ]);

            return $this->conn->lastInsertId();

        } catch (Exception $e) {
            error_log("Error en agregarHuespedAHabitacion: " . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Retorna las habitaciones actualmente ocupadas (con al menos 1 registro activo).
     * Devuelve id, numero, tipo, y lista de huéspedes actuales.
     */
    public function obtenerHabitacionesOcupadas() {
        $sql = "SELECT DISTINCT hab.id, hab.numero, hab.tipo,
                    (SELECT GROUP_CONCAT(h2.nombres_apellidos, ', ')
                     FROM registro_ocupacion ro2
                     INNER JOIN huespedes h2 ON ro2.huesped_id = h2.id
                     WHERE ro2.habitacion_id = hab.id AND ro2.estado = 'activo'
                    ) as huespedes_actuales,
                    ro.fecha_ingreso,
                    ro.fecha_salida_estimada,
                    ro.nro_dias
                FROM habitaciones hab
                INNER JOIN registro_ocupacion ro ON hab.id = ro.habitacion_id
                WHERE ro.estado = 'activo'
                AND LOWER(hab.tipo) != 'individual'
                ORDER BY hab.numero ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
?>
