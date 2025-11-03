<?php
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));
require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

// Obtener oficios entrantes para vincular
$query_entradas = "SELECT id, numero_oficio, remitente, asunto 
                   FROM documentos 
                   WHERE modulo = 'ENTRADA' 
                   ORDER BY fecha_creacion DESC";
$result_entradas = mysqli_query($conn, $query_entradas);

// Obtener departamentos JUD
$jud_query = "SELECT nombre FROM jud_departamentos WHERE activo = TRUE ORDER BY nombre";
$jud_result = mysqli_query($conn, $jud_query);
$departamentos_jud = [];
while ($row = mysqli_fetch_assoc($jud_result)) {
    $departamentos_jud[] = $row['nombre'];
}

// Procesar creación de nota de conocimiento
if ($_POST) {
    $documento_padre_id = $_POST['documento_padre_id'] ?? null;
    $numero_oficio_usuario = $_POST['numero_oficio_usuario'] ?? '';
    $asunto = $_POST['asunto'] ?? '';
    $jud_destino = $_POST['jud_destino'] ?? '';
    $areas_copia = $_POST['areas_copia'] ?? '';
    
    if (empty($numero_oficio_usuario) || empty($asunto) || empty($jud_destino)) {
        $error = "Los campos marcados con * son obligatorios";
    } else {
        // Obtener próximo número de oficio automático
        $secuencia = mysqli_query($conn, "SELECT ultimo_numero FROM secuencia_oficios LIMIT 1 FOR UPDATE");
        $row_seq = mysqli_fetch_assoc($secuencia);
        $proximo_numero = $row_seq['ultimo_numero'] + 1;
        $numero_oficio = "NC-" . str_pad($proximo_numero, 5, '0', STR_PAD_LEFT);
        
        // Insertar nueva nota de conocimiento
        $query = "INSERT INTO documentos (
            fecha_creacion, fecha_entrega, numero_oficio, numero_oficio_usuario,
            remitente, asunto, tipo, estatus, modulo, documento_padre_id,
            jud_destino, usuario_registra, etapa, comentarios
        ) VALUES (
            NOW(), CURDATE(), ?, ?, 
            'SISTEMA JUD', ?, 'CONOCIMIENTO', 'SEGUIMIENTO', 'ENTRADA', ?,
            ?, ?, 'RECIBIDO', ?
        )";
        
        $stmt = $conn->prepare($query);
        $remitente = "SISTEMA JUD - " . $_SESSION['user']['username'];
        $comentarios = "Áreas en copia: " . $areas_copia;
        
        $stmt->bind_param('ssssiss', 
            $numero_oficio, $numero_oficio_usuario, 
            $asunto, $documento_padre_id,
            $jud_destino, $_SESSION['user']['id'], $comentarios
        );
        
        if ($stmt->execute()) {
            $nuevo_id = $conn->insert_id;
            
            // Actualizar secuencia
            mysqli_query($conn, "UPDATE secuencia_oficios SET ultimo_numero = $proximo_numero");
            
            $_SESSION['success'] = "Nota de conocimiento creada correctamente";
            header("Location: index.php");
            exit;
        } else {
            $error = "Error al crear la nota: " . $conn->error;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Crear Nota de Conocimiento</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .container { max-width: 700px; margin: 0 auto; background: white; padding: 20px; border-radius: 5px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .header { background: #fd7e14; color: white; padding: 15px; border-radius: 5px; margin-bottom: 20px; }
        .form-group { margin-bottom: 20px; }
        label { display: block; margin-bottom: 5px; font-weight: bold; color: #333; }
        input, select, textarea { width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 4px; box-sizing: border-box; }
        textarea { height: 120px; resize: vertical; }
        .btn { padding: 12px 25px; background: #28a745; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 16px; font-weight: 600; }
        .btn-cancel { background: #6c757d; margin-left: 10px; }
        .alert { padding: 10px; border-radius: 4px; margin: 10px 0; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .info-box { background: #fff3cd; padding: 15px; border-radius: 5px; margin: 15px 0; border-left: 4px solid #fd7e14; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📖 Crear Nota de Conocimiento</h1>
            <a href="index.php" style="color: white; text-decoration: underline;">← Volver</a>
        </div>

        <div class="info-box">
            <strong>💡 Nota de Conocimiento:</strong> Boletines de conocimiento de solicitudes externas, con copia a áreas relacionadas.
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?= $error ?></div>
        <?php endif; ?>

        <form method="POST">
            <!-- Vinculación con oficio origen -->
            <div class="form-group">
                <label for="documento_padre_id">Vincular a oficio entrante (opcional):</label>
                <select id="documento_padre_id" name="documento_padre_id">
                    <option value="">-- Seleccionar oficio origen --</option>
                    <?php while ($entrada = mysqli_fetch_assoc($result_entradas)): ?>
                        <option value="<?= $entrada['id'] ?>">
                            <?= htmlspecialchars($entrada['numero_oficio']) ?> - 
                            <?= htmlspecialchars(substr($entrada['asunto'], 0, 50)) ?>...
                        </option>
                    <?php endwhile; ?>
                </select>
            </div>

            <!-- Información de la nota -->
            <div class="form-group">
                <label for="numero_oficio_usuario">Número de Nota *</label>
                <input type="text" id="numero_oficio_usuario" name="numero_oficio_usuario" 
                       placeholder="Ej: NC-2024-001" required>
            </div>

            <div class="form-group">
                <label for="jud_destino">Área Principal Destino *</label>
                <select id="jud_destino" name="jud_destino" required>
                    <option value="">Seleccione un departamento</option>
                    <?php foreach ($departamentos_jud as $jud): ?>
                        <option value="<?= htmlspecialchars($jud) ?>"><?= htmlspecialchars($jud) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="areas_copia">Áreas en Copia (opcional):</label>
                <textarea id="areas_copia" name="areas_copia" 
                          placeholder="Lista de áreas que recibirán copia de esta nota..."></textarea>
            </div>

            <div class="form-group">
                <label for="asunto">Asunto *</label>
                <textarea id="asunto" name="asunto" 
                          placeholder="Describa el asunto de esta nota de conocimiento..." required></textarea>
            </div>

            <button type="submit" class="btn">💾 Crear Nota</button>
            <a href="index.php" class="btn btn-cancel">Cancelar</a>
        </form>
    </div>
</body>
</html>