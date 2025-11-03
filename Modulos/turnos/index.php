<?php
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));
require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

// CONSULTA CORREGIDA - Usando solo tablas existentes
$query = "SELECT 
    d.id,
    d.numero_oficio,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    d.remitente,
    d.jud_destino,
    d.asunto,
    d.tipo,
    d.estatus,
    d.etapa,
    d.fecha_creacion,
    d.fecha_entrega,
    d.fecha_recepcion,
    u.username AS registrado_por
FROM documentos d
LEFT JOIN usuarios u ON d.usuario_registra = u.id
WHERE (d.tipo = 'TURNO' OR d.estatus = 'TURNADO')
AND d.estatus != 'ATENDIDO'
ORDER BY d.fecha_entrega ASC, d.fecha_creacion DESC";

$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Gestión de Turnos</title>
    <style>
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            margin: 0; 
            padding: 20px; 
            background-color: #f5f5f5; 
        }
        .header { 
            background: #ffc107; 
            color: black; 
            padding: 25px; 
            border-radius: 8px; 
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            background: white; 
            box-shadow: 0 1px 3px rgba(0,0,0,0.1); 
            border-radius: 8px;
            overflow: hidden;
        }
        th, td { 
            padding: 12px 15px; 
            border: 1px solid #ddd; 
            text-align: left; 
        }
        th { 
            background: #ffc107; 
            color: black; 
            font-weight: 600;
            position: sticky;
            top: 0;
        }
        tr:nth-child(even) { background: #f9f9f9; }
        tr:hover { background: #f1f1f1; }
        .btn { 
            padding: 8px 12px; 
            text-decoration: none; 
            border-radius: 4px; 
            margin: 2px; 
            font-size: 0.85em;
            display: inline-block;
            transition: all 0.3s ease;
        }
        .btn-crear { background: #28a745; color: white; }
        .btn-crear:hover { background: #218838; }
        .btn-ver { background: #17a2b8; color: white; }
        .btn-ver:hover { background: #138496; }
        .btn-seguimiento { background: #6f42c1; color: white; }
        .btn-seguimiento:hover { background: #5a359c; }
        
        .prioridad { 
            padding: 6px 10px; 
            border-radius: 12px; 
            font-size: 0.8em; 
            font-weight: 600;
            display: inline-block;
            min-width: 70px;
            text-align: center;
        }
        .urgente { background: #dc3545; color: white; }
        .normal { background: #28a745; color: white; }
        .atrasado { background: #6f42c1; color: white; }
        
        .estado-badge {
            padding: 4px 8px;
            border-radius: 10px;
            font-size: 0.8em;
            background: #e9ecef;
            color: #495057;
        }
        
        .nav-buttons {
            margin-bottom: 20px;
        }
        .nav-btn {
            display: inline-block;
            background: #5D2E36;
            color: white;
            padding: 10px 15px;
            text-decoration: none;
            border-radius: 4px;
            margin-right: 10px;
            font-weight: 600;
        }
        .nav-btn:hover {
            background: #722F37;
        }
        
        .info-box {
            background: #e7f3ff;
            padding: 15px;
            border-radius: 5px;
            border-left: 4px solid #a0bed4;
            margin-bottom: 20px;
        }
        
        .action-links {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
        }
    </style>
</head>
<body>
    <!-- Botones de navegación CORREGIDOS -->
    <div class="nav-buttons">
        <a href="/SISTEMA_OFICIOS/index.php" class="nav-btn">🏠 Inicio</a>
        <a href="/SISTEMA_OFICIOS/dashboard.php" class="nav-btn">📊 Dashboard</a>
        <a href="/SISTEMA_OFICIOS/modulos/entradas/index.php" class="nav-btn">📥 Ver Entradas</a>
    </div>

    <div class="header">
        <h1>🔄 Gestión de Turnos</h1>
        <p>Asignación y seguimiento de tareas específicas</p>
        <div style="margin-top: 15px;">
            <a href="/SISTEMA_OFICIOS/dashboard.php" class="nav-btn" style="background: #6c757d;">← Dashboard</a>
            <a href="/SISTEMA_OFICIOS/index.php" class="btn btn-crear">➕ Nuevo Documento</a>
        </div>
    </div>

    <!-- Información -->
    <div class="info-box">
        <strong>💡 Tipos de turnos:</strong>
        <ul style="margin: 10px 0; padding-left: 20px;">
            <li><strong>Turnos directos:</strong> Tareas específicas creadas como turnos</li>
            <li><strong>Documentos turnados:</strong> Oficios entrantes que fueron turnados a otras áreas</li>
        </ul>
    </div>

    <table>
        <thead>
            <tr>
                <th>N° Documento</th>
                <th>Asignado a (JUD)</th>
                <th>Asunto</th>
                <th>Fecha Límite</th>
                <th>Estado</th>
                <th>Prioridad</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (mysqli_num_rows($result) > 0): ?>
                <?php while ($row = mysqli_fetch_assoc($result)): 
                    // Calcular prioridad
                    $hoy = new DateTime();
                    $fecha_limite = new DateTime($row['fecha_entrega']);
                    $dias_restantes = $hoy->diff($fecha_limite)->days;
                    
                    if ($fecha_limite < $hoy) {
                        $prioridad = 'atrasado';
                        $texto_prioridad = '⚠️ Atrasado';
                    } elseif ($dias_restantes <= 2) {
                        $prioridad = 'urgente';
                        $texto_prioridad = '🚨 Urgente';
                    } else {
                        $prioridad = 'normal';
                        $texto_prioridad = '✅ Normal';
                    }
                    
                    // Determinar tipo de turno - CORREGIDO
                    $tipo = isset($row['tipo']) ? $row['tipo'] : '';
                    $es_turno_directo = $tipo === 'TURNO';
                    $tipo_turno = $es_turno_directo ? '🔄 Turno Directo' : '📥 Documento Turnado';
                ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($row['numero_oficio_mostrar']) ?></strong>
                        <br>
                        <small style="color: #666;"><?= $tipo_turno ?></small>
                    </td>
                    <td><?= htmlspecialchars($row['jud_destino']) ?></td>
                    <td>
                        <?= htmlspecialchars(substr($row['asunto'], 0, 60)) ?>
                        <?= strlen($row['asunto']) > 60 ? '...' : '' ?>
                    </td>
                    <td>
                        <?= date('d/m/Y', strtotime($row['fecha_entrega'])) ?>
                        <br>
                        <small style="color: <?= $prioridad === 'atrasado' ? '#dc3545' : '#666' ?>;">
                            <?= $dias_restantes ?> días
                        </small>
                    </td>
                    <td>
                        <span class="estado-badge">
                            <?= $row['estatus'] ?>
                        </span>
                    </td>
                    <td>
                        <span class="prioridad <?= $prioridad ?>">
                            <?= $texto_prioridad ?>
                        </span>
                    </td>
                    <td>
                        <div class="action-links">
                            <a href="detalle.php?id=<?= $row['id'] ?>" class="btn btn-ver" title="Ver detalles">
                                👁️ Ver
                            </a>
                            <a href="/SISTEMA_OFICIOS/historial.php?busqueda=<?= urlencode($row['numero_oficio_mostrar']) ?>" 
                               class="btn btn-seguimiento" title="Ver historial">
                                📊 Historial
                            </a>
                            <?php if (!$es_turno_directo): ?>
                                <a href="/SISTEMA_OFICIOS/modulos/entradas/detalle.php?id=<?= $row['id'] ?>" 
                                   class="btn" style="background: #a0bed4; color: white;" title="Ver documento original">
                                    📥 Original
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 40px; color: #666;">
                        <h3>🔄 No hay turnos asignados</h3>
                        <p>Los turnos pueden ser tareas específicas o documentos entrantes que fueron turnados a otras áreas.</p>
                        <div style="margin-top: 20px;">
                            <a href="/SISTEMA_OFICIOS/index.php" class="btn btn-crear">➕ Crear documento</a>
                            <a href="/SISTEMA_OFICIOS/modulos/entradas/index.php" class="btn" style="background: #a0bed4; color: white;">
                                📥 Ver documentos para turnar
                            </a>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>