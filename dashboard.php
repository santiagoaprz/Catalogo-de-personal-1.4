<?php
// Configurar la ruta base del proyecto
define('ROOT_PATH', dirname(__FILE__));

require 'session_config.php';
require 'auth_middleware.php';
requireAuth();
require 'database.php';

// CORREGIR ZONA HORARIA
date_default_timezone_set('America/Mexico_City');

// Estadísticas para el dashboard
$stats = [];

// Total de documentos por módulo - CONSULTA MEJORADA
$query_stats = "SELECT 
    modulo,
    COUNT(*) as total,
    SUM(CASE WHEN etapa = 'RECIBIDO' THEN 1 ELSE 0 END) as recibidos,
    SUM(CASE WHEN estatus = 'TURNADO' THEN 1 ELSE 0 END) as turnados,
    SUM(CASE WHEN etapa = 'RESPUESTA' THEN 1 ELSE 0 END) as respuestas,
    SUM(CASE WHEN etapa = 'ACUSE' THEN 1 ELSE 0 END) as acuses,
    SUM(CASE WHEN etapa = 'FINALIZADO' OR estatus = 'ATENDIDO' THEN 1 ELSE 0 END) as finalizados
FROM documentos 
GROUP BY modulo";

$result_stats = mysqli_query($conn, $query_stats);
while ($row = mysqli_fetch_assoc($result_stats)) {
    $stats[$row['modulo']] = $row;
}

// ESTADÍSTICAS ESPECÍFICAS PARA TURNOS
$query_turnos_detalle = "SELECT 
    COUNT(*) as total_turnos,
    SUM(CASE WHEN estatus = 'TURNADO' THEN 1 ELSE 0 END) as turnados_activos,
    SUM(CASE WHEN estatus = 'ATENDIDO' THEN 1 ELSE 0 END) as turnados_atendidos
FROM documentos 
WHERE tipo = 'TURNO' OR estatus = 'TURNADO'";

$result_turnos = mysqli_query($conn, $query_turnos_detalle);
$turnos_stats = mysqli_fetch_assoc($result_turnos);

// Documentos pendientes de recepción
$query_pendientes = "SELECT COUNT(*) as pendientes FROM documentos 
WHERE fecha_recepcion IS NULL AND modulo = 'ENTRADA'";
$result_pendientes = mysqli_query($conn, $query_pendientes);
$pendientes = mysqli_fetch_assoc($result_pendientes)['pendientes'];

// Documentos recientes (últimos 10)
$query_recientes = "SELECT 
    d.id, d.numero_oficio, d.numero_oficio_usuario, d.remitente, 
    d.asunto, d.tipo, d.estatus, d.etapa, d.modulo, d.fecha_creacion,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) as numero_mostrar
FROM documentos d 
ORDER BY d.fecha_creacion DESC 
LIMIT 10";

$recientes = mysqli_query($conn, $query_recientes);

// Alertas pendientes
$query_alertas = "SELECT 
    COUNT(*) as pendientes 
FROM documentos 
WHERE (etapa IN ('RECIBIDO', 'TURNADO') OR fecha_recepcion IS NULL)
AND modulo = 'ENTRADA' 
AND estatus != 'ATENDIDO'";

$alerta_result = mysqli_query($conn, $query_alertas);
$alertas_pendientes = mysqli_fetch_assoc($alerta_result)['pendientes'];

// Estadísticas por tipo de documento
$query_ni = "SELECT COUNT(*) as total FROM documentos WHERE tipo = 'NOTA_INFORMATIVA'";
$result_ni = mysqli_query($conn, $query_ni);
$notas_informativas = mysqli_fetch_assoc($result_ni)['total'];

$query_turnos = "SELECT COUNT(*) as total FROM documentos WHERE tipo = 'TURNO'";
$result_turnos_count = mysqli_query($conn, $query_turnos);
$turnos_total = mysqli_fetch_assoc($result_turnos_count)['total'];

$query_circ = "SELECT COUNT(*) as total FROM documentos WHERE tipo = 'CIRCULAR'";
$result_circ = mysqli_query($conn, $query_circ);
$circulares = mysqli_fetch_assoc($result_circ)['total'];

$query_nc = "SELECT COUNT(*) as total FROM documentos WHERE tipo = 'CONOCIMIENTO'";
$result_nc = mysqli_query($conn, $query_nc);
$notas_conocimiento = mysqli_fetch_assoc($result_nc)['total'];



// DATOS PARA GRÁFICA - Documentos por estado
$query_grafica_estados = "SELECT 
    CASE 
        WHEN etapa = 'RECIBIDO' THEN 'Recibidos'
        WHEN estatus = 'TURNADO' THEN 'Turnados'
        WHEN etapa = 'RESPUESTA' THEN 'En Respuesta'
        WHEN etapa = 'ACUSE' THEN 'Con Acuse'
        WHEN etapa = 'FINALIZADO' OR estatus = 'ATENDIDO' THEN 'Finalizados'
        ELSE 'Pendientes'
    END as estado,
    COUNT(*) as cantidad
FROM documentos 
GROUP BY estado 
ORDER BY cantidad DESC";

$result_grafica_estados = mysqli_query($conn, $query_grafica_estados);
$datos_grafica_estados = [];
while ($row = mysqli_fetch_assoc($result_grafica_estados)) {
    $datos_grafica_estados[] = $row;
}

// DATOS PARA GRÁFICA - Documentos últimos 7 días
$query_grafica_tiempo = "SELECT 
    DATE(fecha_creacion) as fecha,
    COUNT(*) as cantidad
FROM documentos 
WHERE fecha_creacion >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
GROUP BY DATE(fecha_creacion)
ORDER BY fecha ASC";

$result_grafica_tiempo = mysqli_query($conn, $query_grafica_tiempo);
$datos_grafica_tiempo = [];
while ($row = mysqli_fetch_assoc($result_grafica_tiempo)) {
    $datos_grafica_tiempo[] = $row;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Sistema de Control de Oficios</title>
    
    <style>
        :root {
            --primary-color: #a0bed4;
            --entrada-color: #3498db;
            --salida-color: #2ecc71;
            --turnos-color: #ffc107;
            --warning-color: #f39c12;
            --danger-color: #e74c3c;
            --notas-color: #17a2b8;
            --circulares-color: #6f42c1;
            --conocimiento-color: #fd7e14;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f8f9fa;
            line-height: 1.6;
        }
        
        .header {
            background: linear-gradient(135deg, var(--primary-color), #2c3e50);
            color: white;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .header h1 {
            margin: 0;
            font-size: 2.5em;
        }
        
        .header p {
            margin: 10px 0 0;
            opacity: 0.9;
        }
        
        .main-grid {
            display: grid;
            grid-template-columns: 1fr 350px;
            gap: 30px;
            margin-bottom: 30px;
        }
        
        @media (max-width: 1200px) {
            .main-grid {
                grid-template-columns: 1fr;
            }
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 5px solid var(--primary-color);
            transition: transform 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-card.entrada { border-left-color: var(--entrada-color); }
        .stat-card.salida { border-left-color: var(--salida-color); }
        .stat-card.turnos { border-left-color: var(--turnos-color); }
        .stat-card.warning { border-left-color: var(--warning-color); }
        
        .stat-number {
            font-size: 2.5em;
            font-weight: bold;
            margin: 10px 0;
            color: #2c3e50;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9em;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-weight: 600;
        }
        
        .stats-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            font-size: 0.9em;
            margin-top: 15px;
        }
        
        .stat-detail {
            padding: 8px;
            background: #f8f9fa;
            border-radius: 5px;
            text-align: center;
        }
        
        /* GRÁFICAS */
        .charts-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .chart-card {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .chart-container {
            height: 250px;
            margin-top: 15px;
            position: relative;
        }
        
        .chart-bar {
            display: flex;
            align-items: end;
            height: 200px;
            gap: 10px;
            padding: 20px 0;
            border-bottom: 2px solid #e0e0e0;
        }
        
        .bar {
            flex: 1;
            background: linear-gradient(to top, var(--primary-color), #3498db);
            border-radius: 4px 4px 0 0;
            position: relative;
            transition: all 0.3s ease;
            min-height: 20px;
        }
        
        .bar:hover {
            opacity: 0.8;
            transform: scaleY(1.05);
        }
        
        .bar-label {
            position: absolute;
            bottom: -25px;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 0.8em;
            color: #666;
        }
        
        .bar-value {
            position: absolute;
            top: -25px;
            left: 0;
            right: 0;
            text-align: center;
            font-weight: bold;
            font-size: 0.9em;
            color: #2c3e50;
        }
        
        .chart-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            margin-top: 20px;
            justify-content: center;
        }
        
        .legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.85em;
        }
        
        .legend-color {
            width: 12px;
            height: 12px;
            border-radius: 2px;
        }
        
        /* SIDEBAR */
        .sidebar {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            height: fit-content;
        }
        
        .sidebar-section {
            margin-bottom: 30px;
        }
        
        .sidebar-section:last-child {
            margin-bottom: 0;
        }
        
        .sidebar-section h3 {
            margin: 0 0 20px 0;
            color: #2c3e50;
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 10px;
        }
        
        .quick-action-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .quick-action {
            display: flex;
            align-items: center;
            padding: 15px;
            background: #f8f9fa;
            border-radius: 8px;
            text-decoration: none;
            color: #333;
            transition: all 0.3s ease;
            border-left: 4px solid var(--primary-color);
        }
        
        .quick-action:hover {
            background: var(--primary-color);
            color: white;
            transform: translateX(5px);
        }
        
        .quick-action.entrada { border-left-color: var(--entrada-color); }
        .quick-action.salida { border-left-color: var(--salida-color); }
        .quick-action.turnos { border-left-color: var(--turnos-color); }
        .quick-action.notas { border-left-color: var(--notas-color); }
        .quick-action.circulares { border-left-color: var(--circulares-color); }
        .quick-action.conocimiento { border-left-color: var(--conocimiento-color); }
        
        .quick-action-icon {
            font-size: 1.5em;
            margin-right: 15px;
            width: 30px;
            text-align: center;
        }
        
        .quick-action-text {
            flex: 1;
        }
        
        .quick-action-title {
            font-weight: 600;
            font-size: 0.95em;
        }
        
        .quick-action-desc {
            font-size: 0.8em;
            opacity: 0.7;
            margin-top: 2px;
        }
        
        /* ACTIVIDAD RECIENTE */
        .recent-activity {
            background: white;
            padding: 25px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 30px;
        }
        
        .activity-list {
            margin-top: 20px;
        }
        
        .activity-item {
            display: flex;
            align-items: center;
            padding: 15px;
            border-left: 4px solid var(--primary-color);
            background: #f8f9fa;
            margin-bottom: 10px;
            border-radius: 5px;
            transition: all 0.3s ease;
        }
        
        .activity-item:hover {
            background: #e9ecef;
            transform: translateX(5px);
        }
        
        .activity-item.entrada { border-left-color: var(--entrada-color); }
        .activity-item.salida { border-left-color: var(--salida-color); }
        .activity-item.turnos { border-left-color: var(--turnos-color); }
        
        .activity-icon {
            font-size: 1.5em;
            margin-right: 15px;
            width: 40px;
            text-align: center;
        }
        
        .activity-content {
            flex: 1;
        }
        
        .activity-title {
            font-weight: 600;
            margin-bottom: 5px;
        }
        
        .activity-meta {
            font-size: 0.85em;
            color: #666;
        }
        
        .activity-badge {
            background: #e0e0e0;
            padding: 2px 8px;
            border-radius: 3px;
            font-size: 0.8em;
            margin-left: 5px;
        }
        
        /* NAVEGACIÓN SUPERIOR */
        .top-navigation {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }
        
        .nav-btn {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            background: white;
            border: 2px solid var(--primary-color);
            border-radius: 8px;
            text-decoration: none;
            color: #333;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .nav-btn:hover {
            background: var(--primary-color);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        .nav-btn.active {
            background: var(--primary-color);
            color: white;
        }
        
        /* MÓDULOS ESPECIALIZADOS */
        .modules-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .module-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            border-left: 4px solid var(--primary-color);
            text-align: center;
            transition: all 0.3s ease;
        }
        
        .module-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .module-card.notas { border-left-color: var(--notas-color); }
        .module-card.turnos { border-left-color: var(--turnos-color); }
        .module-card.circulares { border-left-color: var(--circulares-color); }
        .module-card.conocimiento { border-left-color: var(--conocimiento-color); }
        
        .module-number {
            font-size: 2em;
            font-weight: bold;
            margin: 10px 0;
            color: #2c3e50;
        }
        
        .module-name {
            font-size: 1.1em;
            font-weight: 600;
            margin-bottom: 15px;
        }
        
        .module-action {
            display: inline-block;
            padding: 8px 16px;
            background: #f8f9fa;
            border-radius: 5px;
            text-decoration: none;
            color: #333;
            font-size: 0.9em;
            transition: all 0.3s ease;
        }
        
        .module-action:hover {
            background: var(--primary-color);
            color: white;
        }
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .main-grid {
                grid-template-columns: 1fr;
            }
            
            .charts-grid {
                grid-template-columns: 1fr;
            }
            
            .header h1 {
                font-size: 2em;
            }
            
            .top-navigation {
                justify-content: center;
            }
            
            .modules-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Navegación superior mejorada -->
    <div class="top-navigation">
        <a href="/SISTEMA_OFICIOS/index.php" class="nav-btn active">
            <span>📊</span> Dashboard
        </a>
        <a href="/SISTEMA_OFICIOS/index.php" class="nav-btn">
            <span>🏠</span> Inicio
        </a>
        <a href="/SISTEMA_OFICIOS/historial.php" class="nav-btn">
            <span>📈</span> Historial
        </a>
        <a href="/SISTEMA_OFICIOS/catalogo.php" class="nav-btn">
            <span>👥</span> Catálogo
        </a>
        <a href="/SISTEMA_OFICIOS/busqueda.php" class="nav-btn">
            <span>🔍</span> Búsqueda
        </a>
        <a href="/SISTEMA_OFICIOS/reportes.php" class="nav-btn">
            <span>📄</span> Reportes
        </a>
    </div>

    <div class="header">
        <h1>📊 Dashboard - Control de Oficios</h1>
        <p>Resumen general del sistema • Bienvenido, <strong><?= htmlspecialchars($_SESSION['user']['username']) ?></strong></p>
        
        <?php if ($alertas_pendientes > 0): ?>
        <div style="background: rgba(255,255,255,0.2); padding: 10px; border-radius: 5px; margin-top: 15px;">
            ⚠️ Tienes <strong><?= $alertas_pendientes ?></strong> documentos pendientes de atención
        </div>
        <?php endif; ?>
    </div>

    <div class="main-grid">
        <!-- CONTENIDO PRINCIPAL -->
        <div>
            <!-- Estadísticas principales -->
            <div class="stats-grid">
                <!-- Módulo de Entradas -->
                <div class="stat-card entrada">
                    <div class="stat-label">📥 Entradas</div>
                    <div class="stat-number"><?= $stats['ENTRADA']['total'] ?? 0 ?></div>
                    <div class="stats-details">
                        <div class="stat-detail">✅ Recibidos: <strong><?= $stats['ENTRADA']['recibidos'] ?? 0 ?></strong></div>
                        <div class="stat-detail">🔄 Turnados: <strong><?= $stats['ENTRADA']['turnados'] ?? 0 ?></strong></div>
                        <div class="stat-detail">⏳ Pendientes: <strong><?= $pendientes ?></strong></div>
                        <div class="stat-detail">📤 Respuestas: <strong><?= $stats['ENTRADA']['respuestas'] ?? 0 ?></strong></div>
                    </div>
                </div>

                <!-- Módulo de Salidas -->
                <div class="stat-card salida">
                    <div class="stat-label">📤 Salidas</div>
                    <div class="stat-number"><?= $stats['SALIDA']['total'] ?? 0 ?></div>
                    <div class="stats-details">
                        <div class="stat-detail">📤 Respuestas: <strong><?= $stats['SALIDA']['respuestas'] ?? 0 ?></strong></div>
                        <div class="stat-detail">📨 Acuses: <strong><?= $stats['SALIDA']['acuses'] ?? 0 ?></strong></div>
                        <div class="stat-detail">✅ Finalizados: <strong><?= $stats['SALIDA']['finalizados'] ?? 0 ?></strong></div>
                    </div>
                </div>

                <!-- Módulo de Turnos -->
                <div class="stat-card turnos">
                    <div class="stat-label">🔄 Turnos</div>
                    <div class="stat-number"><?= $turnos_stats['total_turnos'] ?? 0 ?></div>
                    <div class="stats-details">
                        <div class="stat-detail">🔄 Activos: <strong><?= $turnos_stats['turnados_activos'] ?? 0 ?></strong></div>
                        <div class="stat-detail">✅ Atendidos: <strong><?= $turnos_stats['turnados_atendidos'] ?? 0 ?></strong></div>
                        <div class="stat-detail">📊 Total: <strong><?= $turnos_total ?></strong></div>
                    </div>
                </div>

                <!-- Resumen general -->
                <div class="stat-card warning">
                    <div class="stat-label">📈 Resumen General</div>
                    <div class="stat-number"><?= ($stats['ENTRADA']['total'] ?? 0) + ($stats['SALIDA']['total'] ?? 0) ?></div>
                    <div style="margin-top: 15px; font-size: 0.9em;">
                        <div>📊 Total documentos: <strong><?= ($stats['ENTRADA']['total'] ?? 0) + ($stats['SALIDA']['total'] ?? 0) ?></strong></div>
                        <div>👥 Usuarios activos: <strong>3</strong></div>
                        <div>📅 Hoy: <strong><?= date('d/m/Y') ?></strong></div>
                        <div>🕐 Hora: <strong><?= date('H:i:s') ?></strong></div>
                    </div>
                </div>
            </div>

            <!-- GRÁFICAS VISUALES -->
            <div class="charts-grid">
               

                <!-- Gráfica de documentos por estado -->
                <div class="chart-card">
                    <h3>📊 Documentos por Estado</h3>
                    <div class="chart-container">
                        <div class="chart-bar">
                            <?php 
                            $max_estado = 0;
                            foreach ($datos_grafica_estados as $dato) {
                                if ($dato['cantidad'] > $max_estado) $max_estado = $dato['cantidad'];
                            }
                            $colors = ['#3498db', '#2ecc71', '#ffc107', '#e74c3c', '#9b59b6', '#1abc9c'];
                            $color_index = 0;
                            foreach ($datos_grafica_estados as $dato): 
                                $height = $max_estado > 0 ? ($dato['cantidad'] / $max_estado) * 100 : 0;
                                $color = $colors[$color_index % count($colors)];
                                $color_index++;
                            ?>
                            <div class="bar" style="height: <?= $height ?>%; background: linear-gradient(to top, <?= $color ?>, <?= $color ?>dd);" 
                                 title="<?= $dato['estado'] ?>: <?= $dato['cantidad'] ?>">
                                <div class="bar-value"><?= $dato['cantidad'] ?></div>
                                <div class="bar-label"><?= substr($dato['estado'], 0, 8) ?></div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="chart-legend">
                        <?php 
                        $color_index = 0;
                        foreach ($datos_grafica_estados as $dato): 
                            $color = $colors[$color_index % count($colors)];
                            $color_index++;
                        ?>
                        <div class="legend-item">
                            <div class="legend-color" style="background: <?= $color ?>;"></div>
                            <span><?= $dato['estado'] ?> (<?= $dato['cantidad'] ?>)</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Módulos especializados -->
            <div class="recent-activity">
                <h2>🛠️ Módulos Especializados</h2>
                <div class="modules-grid">
                    <div class="module-card notas">
                        <div class="module-number"><?= $notas_informativas ?></div>
                        <div class="module-name">📋 Notas Informativas</div>
                        <a href="modulos/notas_informativas/index.php" class="module-action">
                            Ver documentos →
                        </a>
                    </div>
                    
                    <div class="module-card turnos">
                        <div class="module-number"><?= $turnos_total ?></div>
                        <div class="module-name">🔄 Turnos</div>
                        <a href="modulos/turnos/index.php" class="module-action">
                            Gestionar turnos →
                        </a>
                    </div>
                    
                    <div class="module-card circulares">
                        <div class="module-number"><?= $circulares ?></div>
                        <div class="module-name">📢 Circulares</div>
                        <a href="modulos/circulares/index.php" class="module-action">
                            Ver circulares →
                        </a>
                    </div>
                    
                    <div class="module-card conocimiento">
                        <div class="module-number"><?= $notas_conocimiento ?></div>
                        <div class="module-name">📖 Conocimiento</div>
                        <a href="modulos/conocimiento/index.php" class="module-action">
                            Ver documentos →
                        </a>
                    </div>
                </div>
            </div>

            <!-- Actividad reciente -->
            <div class="recent-activity">
                <h2>🕐 Actividad Reciente</h2>
                <div class="activity-list">
                    <?php if ($recientes->num_rows > 0): ?>
                        <?php while ($doc = mysqli_fetch_assoc($recientes)): 
                            $modulo_class = strtolower($doc['modulo']);
                            if ($doc['estatus'] === 'TURNADO') {
                                $modulo_class = 'turnos';
                            }
                        ?>
                        <div class="activity-item <?= $modulo_class ?>">
                            <div class="activity-icon">
                                <?= $modulo_class == 'entrada' ? '📥' : ($modulo_class == 'salida' ? '📤' : '🔄') ?>
                            </div>
                            <div class="activity-content">
                                <div class="activity-title">
                                    <?= htmlspecialchars($doc['numero_mostrar']) ?>
                                </div>
                                <div class="activity-meta">
                                    <?= htmlspecialchars(substr($doc['asunto'], 0, 80)) ?>...
                                    <br>
                                    <small>
                                        <?= date('d/m/Y H:i', strtotime($doc['fecha_creacion'])) ?> • 
                                        <span class="activity-badge">
                                            <?= $doc['estatus'] === 'TURNADO' ? '🔄 TURNADO' : $doc['etapa'] ?>
                                        </span>
                                    </small>
                                </div>
                            </div>
                            <a href="modulos/<?= strtolower($doc['modulo']) ?>/detalle.php?id=<?= $doc['id'] ?>" 
                               style="color: #3498db; text-decoration: none; font-size: 1.5em; padding: 0 10px;">→</a>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <p style="text-align: center; color: #666; padding: 40px;">
                            No hay actividad reciente para mostrar.
                        </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- SIDEBAR CON ACCIONES RÁPIDAS -->
        <div class="sidebar">
            <!-- Acciones principales -->
            <div class="sidebar-section">
                <h3>🚀 Acciones Rápidas</h3>
                <div class="quick-action-list">
                    <a href="index.php" class="quick-action" style="border-left-color: #28a745;">
                        <div class="quick-action-icon">✏️</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Nuevo Documento</div>
                            <div class="quick-action-desc">Crear oficio entrante</div>
                        </div>
                    </a>
                    
                    <a href="modulos/salidas/crear.php" class="quick-action salida">
                        <div class="quick-action-icon">📤</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Nueva Salida</div>
                            <div class="quick-action-desc">Crear respuesta o acuse</div>
                        </div>
                    </a>
                    
                    <a href="modulos/turnos/index.php" class="quick-action turnos">
                        <div class="quick-action-icon">🔄</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Gestionar Turnos</div>
                            <div class="quick-action-desc">Ver y asignar turnos</div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Navegación por módulos -->
            <div class="sidebar-section">
                <h3>📂 Navegar Módulos</h3>
                <div class="quick-action-list">
                    <a href="modulos/entradas/index.php" class="quick-action entrada">
                        <div class="quick-action-icon">📥</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Entradas</div>
                            <div class="quick-action-desc">Oficios recibidos</div>
                        </div>
                    </a>
                    
                    <a href="modulos/salidas/index.php" class="quick-action salida">
                        <div class="quick-action-icon">📤</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Salidas</div>
                            <div class="quick-action-desc">Respuestas y acuses</div>
                        </div>
                    </a>
                    
                    <a href="modulos/notas_informativas/index.php" class="quick-action notas">
                        <div class="quick-action-icon">📋</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Notas Informativas</div>
                            <div class="quick-action-desc">Comunicados internos</div>
                        </div>
                    </a>
                    
                    <a href="modulos/circulares/index.php" class="quick-action circulares">
                        <div class="quick-action-icon">📢</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Circulares</div>
                            <div class="quick-action-desc">Comunicados generales</div>
                        </div>
                    </a>
                    
                    <a href="modulos/conocimiento/index.php" class="quick-action conocimiento">
                        <div class="quick-action-icon">📖</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Conocimiento</div>
                            <div class="quick-action-desc">Notas de conocimiento</div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- Herramientas del sistema -->
            <div class="sidebar-section">
                <h3>⚙️ Herramientas</h3>
                <div class="quick-action-list">
                    <a href="busqueda.php" class="quick-action">
                        <div class="quick-action-icon">🔍</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Búsqueda Avanzada</div>
                            <div class="quick-action-desc">Buscar documentos</div>
                        </div>
                    </a>
                    
                    <a href="reportes.php" class="quick-action">
                        <div class="quick-action-icon">📄</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Reportes</div>
                            <div class="quick-action-desc">Generar reportes</div>
                        </div>
                    </a>
                    
                    <?php if ($_SESSION['user']['rol'] === 'SISTEMAS'): ?>
                    <a href="admin.php" class="quick-action" style="border-left-color: #e74c3c;">
                        <div class="quick-action-icon">⚙️</div>
                        <div class="quick-action-text">
                            <div class="quick-action-title">Administración</div>
                            <div class="quick-action-desc">Configuración del sistema</div>
                        </div>
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <footer style="text-align: center; margin-top: 50px; color: #666; font-size: 0.9em; padding: 20px; border-top: 1px solid #e0e0e0;">
        <p>Sistema de Control de Oficios • Alcaldía Tlalpan • <?= date('Y') ?></p>
        <p>Última actualización: <?= date('d/m/Y H:i:s') ?></p>
    </footer>
</body>
</html>