<?php
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));
require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

$documento_id = $_GET['id'] ?? 0;

// Obtener documento
$query = "SELECT * FROM documentos WHERE id = ? AND modulo = 'SALIDA'";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $documento_id);
$stmt->execute();
$documento = $stmt->get_result()->fetch_assoc();

if (!$documento) die("Documento no encontrado");

// Procesar acuse
if ($_POST) {
    $comentarios = $_POST['comentarios'] ?? '';
    
    $fecha_actual = date('d/m/Y H:i:s');
    $nombre_usuario = obtenerNombreUsuario($_SESSION['user']['id']);
    $sello = "Acuse por: $nombre_usuario - $fecha_actual";
    
    // Actualizar documento
    $query = "UPDATE documentos SET 
              fecha_acuse = CURDATE(),
              usuario_acusa = ?,
              sello_respuesta = ?,
              etapa = 'ACUSE'
              WHERE id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param('isi', $_SESSION['user']['id'], $sello, $documento_id);
    
    if ($stmt->execute()) {
        // Registrar en seguimiento
        $query_seg = "INSERT INTO seguimiento_documentos (documento_id, etapa, usuario_id, comentarios) 
                     VALUES (?, 'ACUSE', ?, ?)";
        $stmt_seg = $conn->prepare($query_seg);
        $stmt_seg->bind_param('iis', $documento_id, $_SESSION['user']['id'], $comentarios);
        $stmt_seg->execute();
        
        $_SESSION['success'] = "Acuse registrado correctamente";
        header("Location: index.php");
        exit;
    } else {
        $error = "Error al registrar acuse";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Registrar Acuse</title>
    <style>
        body { font-family: Arial; margin: 20px; background: #f5f5f5; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 20px; border-radius: 5px; }
        .header { background: #ffc107; color: black; padding: 15px; border-radius: 5px; }
        .btn { padding: 10px 20px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📨 Registrar Acuse de Recibo</h1>
            <a href="index.php">← Volver</a>
        </div>
        
        <p><strong>Documento:</strong> <?= htmlspecialchars($documento['numero_oficio_usuario']) ?></p>
        <p><strong>Asunto:</strong> <?= htmlspecialchars($documento['asunto']) ?></p>
        
        <?php if (isset($error)): ?>
            <div style="color: red; margin: 10px 0;"><?= $error ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div style="margin: 15px 0;">
                <label><strong>Comentarios:</strong></label><br>
                <textarea name="comentarios" style="width: 100%; height: 100px;" 
                          placeholder="Observaciones sobre el acuse..."></textarea>
            </div>
            
            <button type="submit" class="btn">📨 Registrar Acuse</button>
        </form>
    </div>
</body>
</html>