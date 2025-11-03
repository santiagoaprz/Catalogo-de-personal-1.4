<?php
// Configurar la ruta base del proyecto
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));

require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php'; // Este debe cargar primero
require ROOT_PATH . '/includes/flujo_workflow.php';

// CORREGIR ZONA HORARIA - Agregar esto al inicio
date_default_timezone_set('America/Mexico_City');

$documento_id = $_GET['id'] ?? 0;

// Obtener información del documento
$query = "SELECT * FROM documentos WHERE id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $documento_id);
$stmt->execute();
$documento = $stmt->get_result()->fetch_assoc();

if (!$documento) {
    die("Documento no encontrado");
}

// Procesar recepción
if ($_POST) {
    $comentarios = $_POST['comentarios'] ?? '';
    
    // CORREGIR: Usar fecha/hora de México
    $fecha_actual = date('d/m/Y H:i:s');
    $nombre_usuario = $_SESSION['user']['username'] ?? 'Usuario';
    $sello = "Recibido por: $nombre_usuario - $fecha_actual";
    
    // Actualizar documento con sello corregido
    $query = "UPDATE documentos SET 
              fecha_recepcion = CURDATE(),
              usuario_recibe = ?,
              sello_recibido = ?,
              etapa = 'RECIBIDO'
              WHERE id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param('isi', $_SESSION['user']['id'], $sello, $documento_id);
    
    if ($stmt->execute()) {
        // Registrar en seguimiento
        $query_seg = "INSERT INTO seguimiento_documentos (documento_id, etapa, usuario_id, comentarios) 
                     VALUES (?, 'RECIBIDO', ?, ?)";
        $stmt_seg = $conn->prepare($query_seg);
        $stmt_seg->bind_param('iis', $documento_id, $_SESSION['user']['id'], $comentarios);
        $stmt_seg->execute();
        
        $_SESSION['success'] = "Documento marcado como recibido correctamente";
        header("Location: index.php");
        exit;
    } else {
        $error = "Error al marcar como recibido";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Marcar como Recibido</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 20px; border-radius: 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .documento-info { background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px; border-left: 4px solid #a0bed4; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; color: #333; }
        textarea { width: 100%; height: 100px; padding: 10px; border: 1px solid #ddd; border-radius: 4px; resize: vertical; }
        .btn { padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; }
        .btn-cancel { background: #6c757d; margin-left: 10px; }
        .alert { padding: 10px; border-radius: 4px; margin: 10px 0; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-info { background: #fff3cd; color: #856404; border: 1px solid #ffeaa7; }
    </style>
</head>
<body>
    <div class="container">
        <h1>✅ Marcar Documento como Recibido</h1>
        <a href="index.php">← Volver a Entradas</a>

        <div class="documento-info">
            <h3>Información del Documento:</h3>
            <p><strong>N° Oficio:</strong> <?= htmlspecialchars($documento['numero_oficio_usuario'] ?? $documento['numero_oficio']) ?></p>
            <p><strong>Remitente:</strong> <?= htmlspecialchars($documento['remitente']) ?></p>
            <p><strong>Asunto:</strong> <?= htmlspecialchars($documento['asunto']) ?></p>
            <p><strong>JUD Destino:</strong> <?= htmlspecialchars($documento['jud_destino']) ?></p>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?= $error ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label for="comentarios">Comentarios (opcional):</label>
                <textarea name="comentarios" placeholder="Observaciones sobre la recepción..."></textarea>
            </div>
            
            <button type="submit" class="btn">✅ Confirmar Recepción</button>
            <a href="index.php" class="btn btn-cancel">Cancelar</a>
        </form>

        <div class="alert alert-info" style="margin-top: 20px;">
            <strong>⚠️ Nota:</strong> Al confirmar, se agregará un sello con fecha, hora y su nombre indicando que recibió el documento.
            <br><strong>Hora actual:</strong> <?= date('d/m/Y H:i:s') ?>
        </div>
    </div>
</body>
</html>