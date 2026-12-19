<?php
require_once __DIR__ . '/../config/config.php';

class Reserva {
    private $conn;

    public function __construct() {
        $this->conn = getConnection();
    }

    public function existeCruce($habitacion_id, $fecha_entrada, $fecha_salida, $excluir_id = null) {
        $sql = "SELECT id, nombre_cliente, fecha_entrada, fecha_salida
                FROM reservas
                WHERE habitacion_id = :hid
                AND estado IN ('pendiente', 'confirmada')
                AND fecha_entrada < :salida
                AND fecha_salida > :entrada";
        $params = [
            ':hid' => $habitacion_id,
            ':entrada' => $fecha_entrada,
            ':salida' => $fecha_salida
        ];
        if ($excluir_id) {
            $sql .= " AND id != :excluir_id";
            $params[':excluir_id'] = $excluir_id;
        }
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    public function crear($datos) {
        $cruce = $this->existeCruce($datos['habitacion_id'], $datos['fecha_entrada'], $datos['fecha_salida']);
        if ($cruce) {
            throw new Exception(
                "La habitación {$datos['nro_pieza']} ya tiene una reserva activa de {$cruce['nombre_cliente']} " .
                "({$cruce['fecha_entrada']} al {$cruce['fecha_salida']})."
            );
        }

        $sql = "INSERT INTO reservas (
                    huesped_id, nombre_cliente, ci_pasaporte, celular,
                    habitacion_id, nro_pieza, fecha_entrada, fecha_salida, nro_dias,
                    adelanto, metodo_pago_adelanto, estado, observaciones, recepcionista
                ) VALUES (
                    :huesped_id, :nombre_cliente, :ci_pasaporte, :celular,
                    :habitacion_id, :nro_pieza, :fecha_entrada, :fecha_salida, :nro_dias,
                    :adelanto, :metodo_pago_adelanto, :estado, :observaciones, :recepcionista
                )";

        $stmt = $this->conn->prepare($sql);
        $stmt->execute([
            ':huesped_id' => $datos['huesped_id'] ?? null,
            ':nombre_cliente' => $datos['nombre_cliente'],
            ':ci_pasaporte' => $datos['ci_pasaporte'] ?? null,
            ':celular' => $datos['celular'] ?? null,
            ':habitacion_id' => $datos['habitacion_id'],
            ':nro_pieza' => $datos['nro_pieza'],
            ':fecha_entrada' => $datos['fecha_entrada'],
            ':fecha_salida' => $datos['fecha_salida'],
            ':nro_dias' => $datos['nro_dias'],
            ':adelanto' => $datos['adelanto'] ?? 0,
            ':metodo_pago_adelanto' => $datos['metodo_pago_adelanto'] ?? 'efectivo',
            ':estado' => $datos['estado'] ?? 'pendiente',
            ':observaciones' => $datos['observaciones'] ?? null,
            ':recepcionista' => $datos['recepcionista'] ?? ($_SESSION['usuario'] ?? 'Sistema')
        ]);

        return $this->conn->lastInsertId();
    }

    public function obtenerTodas($filtro = 'activas') {
        $sql = "SELECT r.*, hab.tipo as tipo_habitacion, hab.precio_dia
                FROM reservas r
                INNER JOIN habitaciones hab ON r.habitacion_id = hab.id
                WHERE 1=1";
        $params = [];

        if ($filtro === 'activas') {
            $sql .= " AND r.estado IN ('pendiente', 'confirmada')";
        } elseif ($filtro === 'hoy') {
            $sql .= " AND r.estado IN ('pendiente', 'confirmada') AND r.fecha_entrada = :hoy";
            $params[':hoy'] = date('Y-m-d');
        } elseif (in_array($filtro, ['pendiente', 'confirmada', 'convertida', 'cancelada'], true)) {
            $sql .= " AND r.estado = :estado";
            $params[':estado'] = $filtro;
        }

        $sql .= " ORDER BY r.fecha_entrada ASC, r.id DESC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function obtenerPorId($id) {
        $sql = "SELECT r.*, hab.tipo as tipo_habitacion, hab.precio_dia
                FROM reservas r
                INNER JOIN habitaciones hab ON r.habitacion_id = hab.id
                WHERE r.id = :id LIMIT 1";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    public function obtenerReservasDeHoy() {
        $hoy = date('Y-m-d');
        $sql = "SELECT * FROM reservas
                WHERE estado IN ('pendiente', 'confirmada')
                AND fecha_entrada <= :hoy1
                AND fecha_salida > :hoy2
                ORDER BY fecha_entrada ASC";
        $stmt = $this->conn->prepare($sql);
        $stmt->execute([':hoy1' => $hoy, ':hoy2' => $hoy]);
        $res = [];
        foreach ($stmt->fetchAll() as $r) {
            if (!isset($res[$r['nro_pieza']])) {
                $res[$r['nro_pieza']] = $r;
            }
        }
        return $res;
    }

    public function cambiarEstado($id, $estado) {
        $permitidos = ['pendiente', 'confirmada', 'cancelada', 'convertida'];
        if (!in_array($estado, $permitidos, true)) {
            return false;
        }
        $stmt = $this->conn->prepare("UPDATE reservas SET estado = :estado WHERE id = :id");
        return $stmt->execute([':estado' => $estado, ':id' => $id]);
    }
}
?>
