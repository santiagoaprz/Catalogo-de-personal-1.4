<?php
// Configurar la ruta base del proyecto
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));

require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';
require ROOT_PATH . '/includes/flujo_workflow.php';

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

// Obtener lista de departamentos JUD
$jud_query = "SELECT nombre FROM jud_departamentos WHERE activo = TRUE ORDER BY nombre";
$jud_result = mysqli_query($conn, $jud_query);
$departamentos_jud = [];
while ($row = mysqli_fetch_assoc($jud_result)) {
    $departamentos_jud[] = $row['nombre'];
}

// Procesar turnado
if ($_POST) {
    $jud_destino = $_POST['jud_destino'] ?? '';
    $comentarios = $_POST['comentarios'] ?? '';
    
    if (empty($jud_destino)) {
        $error = "Debe seleccionar un departamento destino";
    } else {
        // Actualizar documento
        $query = "UPDATE documentos SET 
                  jud_destino = ?,
                  usuario_turna = ?,
                  etapa = 'TURNADO',
                  estatus = 'TURNADO'
                  WHERE id = ?";
        
        $stmt = $conn->prepare($query);
        $stmt->bind_param('sii', $jud_destino, $_SESSION['user']['id'], $documento_id);
        
        if ($stmt->execute()) {
            // Registrar en seguimiento
            registrarSeguimiento($conn, $documento_id, 'TURNADO', $_SESSION['user']['id'], 
                                "Turnado a: $jud_destino. " . $comentarios);
            
            $_SESSION['success'] = "Documento turnado correctamente a $jud_destino";
            header("Location: index.php");
            exit;
        } else {
            $error = "Error al turnar el documento: " . $conn->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Turnar Documento</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .container { max-width: 600px; margin: 0 auto; background: white; padding: 20px; border-radius: 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .documento-info { background: #f8f9fa; padding: 15px; border-radius: 5px; margin-bottom: 20px; border-left: 4px solid #ffc107; }
        .form-group { margin-bottom: 15px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; color: #333; }
        select, textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; }
        textarea { height: 100px; resize: vertical; }
        .btn { padding: 10px 20px; background: #ffc107; color: black; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; font-weight: 600; }
        .btn-cancel { background: #6c757d; color: white; margin-left: 10px; }
        .alert { padding: 10px; border-radius: 4px; margin: 10px 0; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔄 Turnar Documento</h1>
        <a href="index.php">← Volver a Entradas</a>

        <div class="documento-info">
            <h3>Documento a turnar:</h3>
            <p><strong>N° Oficio:</strong> <?= htmlspecialchars($documento['numero_oficio_usuario'] ?? $documento['numero_oficio']) ?></p>
            <p><strong>Remitente:</strong> <?= htmlspecialchars($documento['remitente']) ?></p>
            <p><strong>Asunto:</strong> <?= htmlspecialchars(substr($documento['asunto'], 0, 100)) ?>...</p>
            <p><strong>Destino actual:</strong> <?= htmlspecialchars($documento['jud_destino']) ?></p>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?= $error ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="form-group">
                <label for="jud_destino">Departamento Destino *</label>
                <select id="jud_destino" name="jud_destino" required>
                    <option value="">Seleccione un departamento</option>
                    <?php foreach ($departamentos_jud as $jud): ?>
                        <option value="<?= htmlspecialchars($jud) ?>" 
                            <?= ($jud == $documento['jud_destino']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($jud) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="comentarios">Comentarios (opcional):</label>
                <textarea name="comentarios" placeholder="Instrucciones o observaciones para el turnado..."></textarea>
            </div>
            
            <button type="submit" class="btn">🔄 Confirmar Turnado</button>
            <a href="detalle.php?id=<?= $documento['id'] ?>" class="btn btn-cancel">Cancelar</a>
        </form>

        <div style="margin-top: 20px; padding: 15px; background: #fff3cd; border-radius: 4px;">
            <strong>💡 Información:</strong> Al turnar el documento, se cambiará su estado a "TURNADO" y se registrará en el historial de seguimiento.
        </div>
    </div>
</body>
</html>