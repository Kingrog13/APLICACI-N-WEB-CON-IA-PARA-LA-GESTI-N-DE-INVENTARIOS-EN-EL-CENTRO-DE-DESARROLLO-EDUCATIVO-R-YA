<?php
// Reglas de negocio centralizadas.
// NOTA FUTURA: la actualización de stock_actual (registrar_movimiento) es el punto
// natural para reemplazar por un TRIGGER AFTER INSERT sobre movimientos_inventario.
require_once __DIR__ . '/helpers.php';

function en_transaccion(callable $fn) {
    $pdo = db();
    $propia = !$pdo->inTransaction();
    if ($propia) $pdo->beginTransaction();
    try {
        $r = $fn();
        if ($propia) $pdo->commit();
        return $r;
    } catch (Throwable $e) {
        if ($propia && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function registrar_movimiento(int $insumoId, string $tipo, string $cantidad, ?int $plantelId, string $motivo): int {
    return en_transaccion(function () use ($insumoId, $tipo, $cantidad, $plantelId, $motivo) {
        if ($tipo === 'salida') {
            // La condición evita stock negativo incluso con peticiones simultáneas
            $n = ejecutar('UPDATE insumos SET stock_actual = stock_actual - ? WHERE id = ? AND activo = 1 AND stock_actual >= ?',
                          [$cantidad, $insumoId, $cantidad]);
            if ($n === 0) throw new RuntimeException('Stock insuficiente o insumo inactivo.');
        } else {
            $n = ejecutar('UPDATE insumos SET stock_actual = stock_actual + ? WHERE id = ? AND activo = 1', [$cantidad, $insumoId]);
            if ($n === 0) throw new RuntimeException('Insumo no encontrado o inactivo.');
        }
        ejecutar('INSERT INTO movimientos_inventario (insumo_id, tipo, cantidad, plantel_id, motivo, usuario_id) VALUES (?,?,?,?,?,?)',
                 [$insumoId, $tipo, $cantidad, $plantelId, $motivo ?: null, usuario()['id']]);
        $id = (int)db()->lastInsertId();
        auditar($tipo, 'movimientos_inventario', $id, "insumo #$insumoId cantidad $cantidad");
        return $id;
    });
}

function registrar_entrega(int $programaId, int $beneficiarioId, ?int $insumoId, string $cantidad, string $fecha, string $obs): int {
    return en_transaccion(function () use ($programaId, $beneficiarioId, $insumoId, $cantidad, $fecha, $obs) {
        $prog = fila('SELECT nombre FROM programas_sociales WHERE id = ? AND activo = 1', [$programaId]);
        $ben  = fila('SELECT plantel_id FROM beneficiarios WHERE id = ?', [$beneficiarioId]);
        if (!$prog || !$ben) throw new RuntimeException('Programa o beneficiario no válido.');
        $movId = null;
        if ($insumoId) {
            $movId = registrar_movimiento($insumoId, 'salida', $cantidad,
                $ben['plantel_id'] ? (int)$ben['plantel_id'] : null, 'Entrega programa: ' . $prog['nombre']);
        }
        ejecutar('INSERT INTO entregas_programa (programa_id, beneficiario_id, insumo_id, cantidad, movimiento_id, usuario_id, fecha, observacion)
                  VALUES (?,?,?,?,?,?,?,?)',
                 [$programaId, $beneficiarioId, $insumoId ?: null, $cantidad, $movId, usuario()['id'], $fecha, $obs ?: null]);
        $id = (int)db()->lastInsertId();
        auditar('entrega', 'entregas_programa', $id, "programa #$programaId beneficiario #$beneficiarioId");
        return $id;
    });
}

function trasladar_bien(int $bienId, ?int $destinoId, string $motivo): void {
    en_transaccion(function () use ($bienId, $destinoId, $motivo) {
        $b = fila('SELECT plantel_id, estado FROM bienes WHERE id = ? FOR UPDATE', [$bienId]);
        if (!$b) throw new RuntimeException('Bien no encontrado.');
        if ($b['estado'] === 'desincorporado') throw new RuntimeException('El bien está desincorporado y no puede trasladarse.');
        $origen = $b['plantel_id'] !== null ? (int)$b['plantel_id'] : null;
        if ($origen === $destinoId) throw new RuntimeException('El destino es igual a la ubicación actual.');
        ejecutar('INSERT INTO movimientos_bienes (bien_id, plantel_origen_id, plantel_destino_id, motivo, usuario_id) VALUES (?,?,?,?,?)',
                 [$bienId, $origen, $destinoId, $motivo ?: null, usuario()['id']]);
        ejecutar('UPDATE bienes SET plantel_id = ? WHERE id = ?', [$destinoId, $bienId]);
        auditar('traslado', 'bienes', $bienId, 'Traslado de bien');
    });
}
