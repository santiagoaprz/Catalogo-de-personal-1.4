<?php
// Configurar la ruta base del proyecto
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));

// CORREGIR ZONA HORARIA - Agregar esto al inicio
date_default_timezone_set('America/Mexico_City');

// Incluir archivos con rutas absolutas
require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

// Obtener parámetros de filtrado
$filtro_estado = $_GET['estado'] ?? '';

// CONSULTA CORREGIDA - Usando solo tablas existentes
$query = "SELECT 
    d.id,
    d.numero_oficio,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    d.remitente,
    d.email_institucional,
    d.jud_destino,
    d.asunto,
    d.tipo,
    d.estatus,
    d.etapa,
    d.fecha_creacion,
    d.fecha_recepcion,
    d.sello_recibido,
    d.usuario_recibe,
    d.pdf_url,
    u.username AS registrado_por
FROM documentos d
LEFT JOIN usuarios u ON d.usuario_registra = u.id
WHERE d.tipo IN ('OFICIO', 'TURNO', 'NOTA_INFORMATIVA', 'CONOCIMIENTO') 
AND d.estatus != 'ATENDIDO'";

$params = [];
$types = '';

if (!empty($filtro_estado)) {
    if ($filtro_estado === 'TURNADO') {
        // Para documentos turnados, usar el campo estatus
        $query .= " AND d.estatus = 'TURNADO'";
    } else {
        $query .= " AND d.etapa = ?";
        $params[] = $filtro_estado;
        $types .= 's';
    }
}

$query .= " ORDER BY d.fecha_creacion DESC";

$stmt = $conn->prepare($query);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    die("Error en la consulta: " . $conn->error);
}

// FUNCIÓN PARA CORREGIR RUTA DEL PDF
function obtenerUrlPdf($pdf_url) {
    if (empty($pdf_url)) {
        return '';
    }
    
    // Si ya es una URL relativa, devolverla tal cual
    if (strpos($pdf_url, '/') === 0 || strpos($pdf_url, 'http') === 0) {
        return $pdf_url;
    }
    
    // Si es solo el nombre del archivo, construir la URL correcta
    $nombre_archivo = basename($pdf_url);
    return '/SISTEMA_OFICIOS/pdfs/' . $nombre_archivo;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Módulo de Entradas - Oficios Recibidos</title>
    <style>
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            margin: 0; 
            padding: 20px; 
            background-color: #f5f5f5; 
        }
        .header { 
            background: #a0bed4; 
            color: white; 
            padding: 20px; 
            border-radius: 8px; 
            margin-bottom: 20px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .filtros { 
            background: #f8f9fa; 
            padding: 20px; 
            margin: 10px 0; 
            border-radius: 8px; 
            border: 1px solid #dee2e6; 
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-top: 10px; 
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
            background: #a0bed4; 
            color: white; 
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
        .btn-recibir { background: #28a745; color: white; }
        .btn-recibir:hover { background: #218838; }
        .btn-ver { background: #17a2b8; color: white; }
        .btn-ver:hover { background: #138496; }
        .btn-turnar { background: #ffc107; color: black; }
        .btn-turnar:hover { background: #e0a800; }
        .btn-turnado { background: #6f42c1; color: white; }
        .btn-turnado:hover { background: #5a359c; }
        .btn-pdf { background: #dc3545; color: white; }
        .btn-pdf:hover { background: #c82333; }
        
        .estado-badge { 
            padding: 6px 12px; 
            border-radius: 12px; 
            font-size: 0.8em; 
            font-weight: 600;
            display: inline-block;
            min-width: 80px;
            text-align: center;
        }
        .recibido { background: #d4edda; color: #155724; }
        .respuesta { background: #cce7ff; color: #004085; }
        .acuse { background: #fff3cd; color: #856404; }
        .pendiente { background: #f8d7da; color: #721c24; }
        .turnado { background: #e0c3f7; color: #4a1e7a; }
        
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
        
        .tipo-badge {
            padding: 3px 8px;
            border-radius: 10px;
            font-size: 0.7em;
            background: #6c757d;
            color: white;
            margin-left: 5px;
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
        <a href="/SISTEMA_OFICIOS/modulos/turnos/index.php" class="nav-btn">🔄 Ver Turnos</a>
    </div>

    <div class="header">
        <h1>📥 Módulo de Entradas - Oficios Recibidos</h1>
        <p>Gestión de documentos entrantes y su flujo de trabajo</p>
    </div>

    <!-- Filtros -->
    <div class="filtros">
        <form method="GET">
            <label><strong>Filtrar por estado:</strong></label>
            <select name="estado" onchange="this.form.submit()" style="padding: 8px; margin: 0 10px; border-radius: 4px; border: 1px solid #ddd;">
                <option value="">Todos los estados</option>
                <option value="RECIBIDO" <?= $filtro_estado == 'RECIBIDO' ? 'selected' : '' ?>>📥 Recibidos</option>
                <option value="TURNADO" <?= $filtro_estado == 'TURNADO' ? 'selected' : '' ?>>🔄 Turnados</option>
                <option value="RESPUESTA" <?= $filtro_estado == 'RESPUESTA' ? 'selected' : '' ?>>📤 En Respuesta</option>
                <option value="ACUSE" <?= $filtro_estado == 'ACUSE' ? 'selected' : '' ?>>📨 Acuse</option>
                <option value="PENDIENTE" <?= $filtro_estado == 'PENDIENTE' ? 'selected' : '' ?>>⏳ Pendientes</option>
            </select>
            <a href="index.php" style="color: #6c757d; text-decoration: none; margin-left: 15px;">🔄 Limpiar filtros</a>
        </form>
    </div>

    <!-- Tabla de documentos -->
    <table>
        <thead>
            <tr>
                <th>N° Oficio</th>
                <th>Remitente</th>
                <th>JUD Destino</th>
                <th>Asunto</th>
                <th>Tipo</th>
                <th>Estado</th>
                <th>Fecha Recepción</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): 
                    // Determinar si está turnado basado en el estatus
                    $esta_turnado = $row['estatus'] === 'TURNADO';
                    $etapa_mostrar = $esta_turnado ? 'TURNADO' : ($row['etapa'] ?: 'PENDIENTE');
                    $pdf_url_corregida = obtenerUrlPdf($row['pdf_url']);
                ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($row['numero_oficio_mostrar']) ?></strong>
                    </td>
                    <td><?= htmlspecialchars($row['remitente']) ?></td>
                    <td><?= htmlspecialchars($row['jud_destino']) ?></td>
                    <td>
                        <?= htmlspecialchars(substr($row['asunto'], 0, 50)) ?>
                        <?= strlen($row['asunto']) > 50 ? '...' : '' ?>
                    </td>
                    <td>
                        <span class="tipo-badge"><?= $row['tipo'] ?></span>
                    </td>
                    <td>
                        <span class="estado-badge <?= strtolower($etapa_mostrar) ?>">
                            <?= $esta_turnado ? '🔄 TURNADO' : $etapa_mostrar ?>
                        </span>
                    </td>
                    <td>
                        <?= $row['fecha_recepcion'] ? date('d/m/Y', strtotime($row['fecha_recepcion'])) : 
                           '<span style="color: #dc3545;">Pendiente</span>' ?>
                    </td>
                    <td>
                        <div class="action-links">
                            <?php if (!$row['fecha_recepcion']): ?>
                                <a href="recibir.php?id=<?= $row['id'] ?>" class="btn btn-recibir" title="Marcar como recibido">
                                    ✅ Recibir
                                </a>
                            <?php endif; ?>
                            
                            <a href="detalle.php?id=<?= $row['id'] ?>" class="btn btn-ver" title="Ver detalles">
                                👁️ Detalle
                            </a>
                            
                            <?php if (!empty($pdf_url_corregida)): ?>
                                <a href="<?= htmlspecialchars($pdf_url_corregida) ?>" target="_blank" class="btn btn-pdf" title="Ver PDF">
                                    📄 PDF
                                </a>
                            <?php endif; ?>
                            
                            <?php if (!$esta_turnado): ?>
                                <a href="turnar.php?id=<?= $row['id'] ?>" class="btn btn-turnar" title="Turnar documento">
                                    🔄 Turnar
                                </a>
                            <?php else: ?>
                                <a href="/SISTEMA_OFICIOS/modulos/turnos/index.php" class="btn btn-turnado" title="Ver en turnos">
                                    📊 Ver Turno
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="8" style="text-align: center; padding: 40px; color: #666;">
                        <h3>📭 No hay documentos en este módulo</h3>
                        <p>No se encontraron documentos con los filtros aplicados.</p>
                        <a href="/SISTEMA_OFICIOS/index.php" class="btn" style="background: #28a745; color: white; padding: 10px 15px;">
                            ➕ Crear nuevo documento
                        </a>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <!-- Información del módulo -->
    <div style="margin-top: 20px; padding: 15px; background: #e7f3ff; border-radius: 5px; border-left: 4px solid #a0bed4;">
        <strong>💡 Información del módulo:</strong>
        <p>Este módulo muestra los documentos entrantes. Puedes recibirlos, turnarlos a otras áreas y darles seguimiento.</p>
    </div>
</body>
</html>