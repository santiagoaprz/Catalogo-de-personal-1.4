<?php
define('ROOT_PATH', dirname(__FILE__));
require 'session_config.php';
require 'auth_middleware.php';
requireAuth();
require 'database.php';

// Generar reporte básico
$fecha_inicio = $_GET['fecha_inicio'] ?? date('Y-m-01');
$fecha_fin = $_GET['fecha_fin'] ?? date('Y-m-d');

$query_reporte = "SELECT 
    tipo,
    modulo,
    COUNT(*) as total,
    SUM(CASE WHEN estatus = 'ATENDIDO' THEN 1 ELSE 0 END) as atendidos,
    SUM(CASE WHEN estatus = 'SEGUIMIENTO' THEN 1 ELSE 0 END) as seguimiento,
    SUM(CASE WHEN estatus = 'TURNADO' THEN 1 ELSE 0 END) as turnados
FROM documentos 
WHERE fecha_creacion BETWEEN ? AND ?
GROUP BY tipo, modulo
ORDER BY modulo, tipo";

$stmt = $conn->prepare($query_reporte);
$stmt->bind_param('ss', $fecha_inicio, $fecha_fin);
$stmt->execute();
$reporte_data = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reportes Rápidos</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .header { background: #28a745; color: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .filtros { background: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        th, td { padding: 12px; border: 1px solid #ddd; text-align: center; }
        th { background: #28a745; color: white; }
        .total-row { background: #f8f9fa; font-weight: bold; }
    </style>
</head>
<body>
    <div class="header">
        <h1>📊 Reportes Rápidos</h1>
        <a href="dashboard.php" style="color: white;">← Dashboard</a>
    </div>

    <div class="filtros">
        <form method="GET">
            <label>Desde: <input type="date" name="fecha_inicio" value="<?= $fecha_inicio ?>"></label>
            <label>Hasta: <input type="date" name="fecha_fin" value="<?= $fecha_fin ?>"></label>
            <button type="submit" style="padding: 5px 15px; background: #28a745; color: white; border: none; border-radius: 3px;">Generar</button>
            <button type="button" onclick="window.print()" style="padding: 5px 15px; background: #6c757d; color: white; border: none; border-radius: 3px;">🖨️ Imprimir</button>
        </form>
    </div>

    <table>
        <thead>
            <tr>
                <th>Módulo</th>
                <th>Tipo</th>
                <th>Total</th>
                <th>Atendidos</th>
                <th>Seguimiento</th>
                <th>Turnados</th>
                <th>% Avance</th>
            </tr>
        </thead>
        <tbody>
            <?php 
            $totales = ['total' => 0, 'atendidos' => 0, 'seguimiento' => 0, 'turnados' => 0];
            while ($row = $reporte_data->fetch_assoc()): 
                $porcentaje = $row['total'] > 0 ? round(($row['atendidos'] / $row['total']) * 100, 1) : 0;
                
                // Acumular totales
                $totales['total'] += $row['total'];
                $totales['atendidos'] += $row['atendidos'];
                $totales['seguimiento'] += $row['seguimiento'];
                $totales['turnados'] += $row['turnados'];
            ?>
            <tr>
                <td><strong><?= $row['modulo'] ?></strong></td>
                <td><?= $row['tipo'] ?></td>
                <td><?= $row['total'] ?></td>
                <td><?= $row['atendidos'] ?></td>
                <td><?= $row['seguimiento'] ?></td>
                <td><?= $row['turnados'] ?></td>
                <td>
                    <div style="background: #e0e0e0; border-radius: 10px; height: 10px; margin: 5px 0;">
                        <div style="background: #28a745; height: 100%; width: <?= $porcentaje ?>%; border-radius: 10px;"></div>
                    </div>
                    <?= $porcentaje ?>%
                </td>
            </tr>
            <?php endwhile; ?>
            
            <!-- Totales -->
            <tr class="total-row">
                <td colspan="2"><strong>TOTAL GENERAL</strong></td>
                <td><strong><?= $totales['total'] ?></strong></td>
                <td><strong><?= $totales['atendidos'] ?></strong></td>
                <td><strong><?= $totales['seguimiento'] ?></strong></td>
                <td><strong><?= $totales['turnados'] ?></strong></td>
                <td>
                    <?php 
                    $porcentaje_total = $totales['total'] > 0 ? round(($totales['atendidos'] / $totales['total']) * 100, 1) : 0;
                    ?>
                    <strong><?= $porcentaje_total ?>%</strong>
                </td>
            </tr>
        </tbody>
    </table>

    <div style="margin-top: 20px; text-align: center; color: #666;">
        <p>Reporte generado el <?= date('d/m/Y H:i') ?> por <?= htmlspecialchars($_SESSION['user']['username']) ?></p>
    </div>
</body>
</html>