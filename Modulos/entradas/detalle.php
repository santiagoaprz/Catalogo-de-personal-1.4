<?php
// Configurar la ruta base del proyecto
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));

require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';
require ROOT_PATH . '/includes/flujo_workflow.php';

// CORREGIR ZONA HORARIA - Agregar esto al inicio
date_default_timezone_set('America/Mexico_City');

$documento_id = $_GET['id'] ?? 0;

// Obtener información completa del documento
$query = "SELECT d.*, 
          u1.username AS usuario_registra,
          u2.username AS usuario_recibe,
          u3.username AS usuario_turna,
          cp.departamento_jud AS depto_actual
          FROM documentos d
          LEFT JOIN usuarios u1 ON d.usuario_registra = u1.id
          LEFT JOIN usuarios u2 ON d.usuario_recibe = u2.id
          LEFT JOIN usuarios u3 ON d.usuario_turna = u3.id
          LEFT JOIN catalogo_personal cp ON d.personal_id = cp.id
          WHERE d.id = ?";

$stmt = $conn->prepare($query);
$stmt->bind_param('i', $documento_id);
$stmt->execute();
$documento = $stmt->get_result()->fetch_assoc();

if (!$documento) {
    die("Documento no encontrado");
}

// Obtener historial de seguimiento
$seguimiento = obtenerSeguimientoDocumento($conn, $documento_id);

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
    <title>Detalle del Documento</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .container { max-width: 900px; margin: 0 auto; }
        .header { background: #a0bed4; color: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .section { background: white; padding: 20px; margin: 15px 0; border-radius: 5px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .sello { background: #fff3cd; padding: 15px; border-left: 4px solid #ffc107; margin: 10px 0; border-radius: 4px; }
        .historial-item { border-left: 4px solid #a0bed4; padding: 15px; margin: 10px 0; background: #f8f9fa; border-radius: 4px; }
        .badge { padding: 5px 10px; border-radius: 12px; font-size: 0.9em; font-weight: 600; }
        .recibido { background: #d4edda; color: #155724; }
        .respuesta { background: #cce7ff; color: #004085; }
        .acuse { background: #fff3cd; color: #856404; }
        .pendiente { background: #f8d7da; color: #721c24; }
        .btn { padding: 10px 15px; text-decoration: none; border-radius: 4px; margin: 5px; display: inline-block; font-weight: 600; }
        .btn-recibir { background: #28a745; color: white; }
        .btn-turnar { background: #ffc107; color: black; }
        .btn-pdf { background: #17a2b8; color: white; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; }
        @media (max-width: 768px) { .grid-2 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📄 Detalle del Documento #<?= $documento_id ?></h1>
            <a href="index.php" style="color: white; text-decoration: underline;">← Volver a Entradas</a>
        </div>

        <!-- Información básica -->
        <div class="section">
            <h2>📋 Información General</h2>
            <div class="grid-2">
                <div>
                    <p><strong>N° Oficio:</strong> <?= htmlspecialchars($documento['numero_oficio_usuario'] ?? $documento['numero_oficio']) ?></p>
                    <p><strong>Remitente:</strong> <?= htmlspecialchars($documento['remitente']) ?></p>
                    <p><strong>Email:</strong> <?= htmlspecialchars($documento['email_institucional']) ?></p>
                    <p><strong>Cargo:</strong> <?= htmlspecialchars($documento['cargo_remitente']) ?></p>
                    <p><strong>Departamento:</strong> <?= htmlspecialchars($documento['depto_remitente']) ?></p>
                </div>
                <div>
                    <p><strong>Tipo:</strong> <?= htmlspecialchars($documento['tipo']) ?></p>
                    <p><strong>Estado:</strong> <span class="badge <?= strtolower($documento['etapa']) ?>"><?= $documento['etapa'] ?></span></p>
                    <p><strong>JUD Destino:</strong> <?= htmlspecialchars($documento['jud_destino']) ?></p>
                    <p><strong>Teléfono:</strong> <?= htmlspecialchars($documento['telefono']) ?></p>
                    <p><strong>Extensión:</strong> <?= htmlspecialchars($documento['extension']) ?></p>
                </div>
            </div>
        </div>

        <!-- Asunto -->
        <div class="section">
            <h2>📝 Asunto</h2>
            <p style="white-space: pre-wrap; background: #f8f9fa; padding: 15px; border-radius: 4px;"><?= htmlspecialchars($documento['asunto']) ?></p>
        </div>

        <!-- Sellos y fechas importantes -->
        <div class="section">
            <h2>📅 Fechas y Sellos</h2>
            
            <?php if ($documento['fecha_recepcion']): ?>
            <div class="sello">
                <strong>✅ Recibido el:</strong> <?= date('d/m/Y', strtotime($documento['fecha_recepcion'])) ?><br>
                <?php if ($documento['sello_recibido']): ?>
                <strong>Sello:</strong> <?= htmlspecialchars($documento['sello_recibido']) ?><br>
                <?php endif; ?>
                <strong>Por:</strong> <?= htmlspecialchars($documento['usuario_recibe'] ?? 'N/A') ?>
            </div>
            <?php else: ?>
            <p style="color: #856404; background: #fff3cd; padding: 10px; border-radius: 4px;">
                ⚠️ Documento pendiente de recepción
            </p>
            <?php endif; ?>

            <?php if ($documento['fecha_respuesta']): ?>
            <div class="sello">
                <strong>📤 Respondido el:</strong> <?= date('d/m/Y', strtotime($documento['fecha_respuesta'])) ?>
            </div>
            <?php endif; ?>

            <?php if ($documento['fecha_acuse']): ?>
            <div class="sello">
                <strong>📨 Acuse el:</strong> <?= date('d/m/Y', strtotime($documento['fecha_acuse'])) ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Historial de seguimiento -->
        <div class="section">
            <h2>📊 Historial de Seguimiento</h2>
            <?php if ($seguimiento->num_rows > 0): ?>
                <?php while ($item = $seguimiento->fetch_assoc()): ?>
                <div class="historial-item">
                    <strong><?= htmlspecialchars($item['etapa']) ?></strong> - 
                    <small><?= date('d/m/Y H:i', strtotime($item['fecha'])) ?></small><br>
                    <strong>Usuario:</strong> <?= htmlspecialchars($item['nombre_completo'] ?? $item['usuario_id']) ?><br>
                    <?php if ($item['comentarios']): ?>
                    <strong>Comentarios:</strong> <?= htmlspecialchars($item['comentarios']) ?>
                    <?php endif; ?>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p style="text-align: center; color: #666; padding: 20px;">
                    No hay historial de seguimiento registrado.
                </p>
            <?php endif; ?>
        </div>

        <!-- Acciones -->
        <div class="section">
            <h2>⚡ Acciones Disponibles</h2>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <?php if (!$documento['fecha_recepcion']): ?>
                    <a href="recibir.php?id=<?= $documento['id'] ?>" class="btn btn-recibir">✅ Marcar como Recibido</a>
                <?php endif; ?>
                
                <a href="turnar.php?id=<?= $documento['id'] ?>" class="btn btn-turnar">🔄 Turnar Documento</a>
                
                <?php 
                $pdf_url_corregida = obtenerUrlPdf($documento['pdf_url']);
                if (!empty($pdf_url_corregida)): 
                ?>
                    <a href="<?= htmlspecialchars($pdf_url_corregida) ?>" target="_blank" class="btn btn-pdf">📄 Ver PDF Original</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>