<?php
// Configurar la ruta base del proyecto
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));

require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

// Obtener ID del documento
$documento_id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($documento_id <= 0) {
    die("ID de documento inválido");
}

// Obtener información del documento principal
$query_principal = "SELECT 
    d.id,
    d.numero_oficio,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    d.remitente,
    d.asunto,
    d.tipo,
    d.estatus,
    d.etapa,
    d.fecha_creacion,
    d.pdf_url,
    d.documento_padre_id,
    (SELECT dp.numero_oficio FROM documentos dp WHERE dp.id = d.documento_padre_id) as oficio_origen
FROM documentos d
WHERE d.id = ?";

$stmt_principal = $conn->prepare($query_principal);
$stmt_principal->bind_param('i', $documento_id);
$stmt_principal->execute();
$documento_principal = $stmt_principal->get_result()->fetch_assoc();

if (!$documento_principal) {
    die("Documento no encontrado");
}

// Obtener historial de respuestas vinculadas
$query_historial = "SELECT 
    d.id,
    d.numero_oficio,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    d.remitente,
    d.asunto,
    d.tipo,
    d.estatus,
    d.etapa,
    d.fecha_creacion,
    d.fecha_respuesta,
    d.fecha_acuse,
    d.pdf_url,
    u.username AS registrado_por
FROM documentos d
LEFT JOIN usuarios u ON d.usuario_registra = u.id
WHERE d.documento_padre_id = ? OR d.id = ?
ORDER BY d.fecha_creacion DESC";

$stmt_historial = $conn->prepare($query_historial);
$stmt_historial->bind_param('ii', $documento_id, $documento_id);
$stmt_historial->execute();
$historial = $stmt_historial->get_result();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Historial de Documento</title>
    <style>
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            margin: 0; 
            padding: 20px; 
            background-color: #f5f5f5; 
        }
        .header { 
            background: #28a745; 
            color: white; 
            padding: 25px; 
            border-radius: 8px; 
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .historial-container {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        .documento-item {
            border-left: 4px solid #28a745;
            padding: 15px;
            margin: 10px 0;
            background: #f8f9fa;
            border-radius: 4px;
        }
        .documento-item.principal {
            background: #e7f3ff;
            border-left-color: #007bff;
        }
        .btn { 
            padding: 8px 12px; 
            text-decoration: none; 
            border-radius: 4px; 
            margin: 2px; 
            font-size: 0.85em; 
            display: inline-block;
            transition: all 0.3s ease;
        }
        .btn-volver { background: #6c757d; color: white; }
        .btn-volver:hover { background: #5a6268; }
        .btn-pdf { background: #6f42c1; color: white; }
        .btn-pdf:hover { background: #5a359c; }
        .btn-respuesta { background: #28a745; color: white; }
        .btn-respuesta:hover { background: #218838; }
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
        .estado-badge { 
            padding: 4px 8px; 
            border-radius: 12px; 
            font-size: 0.8em; 
            font-weight: 600;
            display: inline-block;
        }
        .respuesta { background: #cce7ff; color: #004085; }
        .acuse { background: #fff3cd; color: #856404; }
        .finalizado { background: #d4edda; color: #155724; }
    </style>
</head>
<body>
    <!-- Botones de navegación -->
    <div class="nav-buttons">
        <a href="/SISTEMA_OFICIOS/index.php" class="nav-btn">🏠 Inicio</a>
        <a href="/SISTEMA_OFICIOS/modulos/salidas/index.php" class="nav-btn">📤 Volver a Salidas</a>
    </div>

    <div class="header">
        <h1>📊 Historial del Documento</h1>
        <p>Documento: <strong><?= htmlspecialchars($documento_principal['numero_oficio_mostrar']) ?></strong></p>
        <a href="crear.php?padre=<?= $documento_id ?>" class="btn btn-respuesta">➕ Agregar Respuesta</a>
    </div>

    <div class="historial-container">
        <h3>📋 Documentos Vinculados</h3>
        
        <?php if ($historial->num_rows > 0): ?>
            <?php while ($doc = $historial->fetch_assoc()): ?>
                <div class="documento-item <?= $doc['id'] == $documento_id ? 'principal' : '' ?>">
                    <div style="display: flex; justify-content: between; align-items: center;">
                        <div style="flex: 1;">
                            <h4 style="margin: 0 0 5px 0;">
                                <?= htmlspecialchars($doc['numero_oficio_mostrar']) ?>
                                <?php if ($doc['id'] == $documento_id): ?>
                                    <span style="color: #007bff;">(Actual)</span>
                                <?php endif; ?>
                            </h4>
                            <p style="margin: 0 0 5px 0; color: #666;">
                                <strong>Asunto:</strong> <?= htmlspecialchars($doc['asunto']) ?>
                            </p>
                            <p style="margin: 0 0 5px 0; color: #666;">
                                <strong>Tipo:</strong> <?= htmlspecialchars($doc['tipo']) ?> | 
                                <strong>Estado:</strong> 
                                <span class="estado-badge <?= strtolower($doc['etapa']) ?>">
                                    <?= $doc['etapa'] ?>
                                </span> | 
                                <strong>Fecha:</strong> <?= date('d/m/Y H:i', strtotime($doc['fecha_creacion'])) ?>
                            </p>
                            <?php if ($doc['fecha_respuesta']): ?>
                                <p style="margin: 0; color: #666;">
                                    <strong>Respuesta:</strong> <?= date('d/m/Y', strtotime($doc['fecha_respuesta'])) ?>
                                </p>
                            <?php endif; ?>
                        </div>
                        <div style="margin-left: 15px;">
                            <?php if (!empty($doc['pdf_url'])): ?>
                                <a href="/SISTEMA_OFICIOS/pdfs/<?= basename($doc['pdf_url']) ?>" 
                                   target="_blank" class="btn btn-pdf">
                                    📄 PDF
                                </a>
                            <?php endif; ?>
                            <a href="detalle.php?id=<?= $doc['id'] ?>" class="btn" style="background: #17a2b8; color: white;">
                                👁️ Ver
                            </a>
                        </div>
                    </div>
                </div>
            <?php endwhile; ?>
        <?php else: ?>
            <p style="text-align: center; color: #666; padding: 20px;">
                No hay documentos vinculados en el historial.
            </p>
        <?php endif; ?>
    </div>

    <div style="text-align: center; margin-top: 20px;">
        <a href="index.php" class="btn btn-volver">← Volver al listado</a>
    </div>
</body>
</html>