<?php
// Configurar la ruta base
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));
require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

$documento_id = $_GET['id'] ?? 0;

// Consulta para obtener detalle de salida
$query = "SELECT d.*, dp.numero_oficio as origen_numero, dp.remitente as origen_remitente
          FROM documentos d 
          LEFT JOIN documentos dp ON d.documento_padre_id = dp.id
          WHERE d.id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $documento_id);
$stmt->execute();
$documento = $stmt->get_result()->fetch_assoc();

if (!$documento) die("Documento no encontrado");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Detalle Salida</title>
    <style>body { font-family: Arial; margin: 20px; } .header { background: #28a745; color: white; padding: 15px; }</style>
</head>
<body>
    <div class="header">
        <h1>Detalle de Salida</h1>
        <a href="index.php" style="color: white;">← Volver</a>
    </div>
    
    <h3>📄 <?= htmlspecialchars($documento['numero_oficio_usuario']) ?></h3>
    <p><strong>Asunto:</strong> <?= htmlspecialchars($documento['asunto']) ?></p>
    <p><strong>Estado:</strong> <?= htmlspecialchars($documento['etapa']) ?></p>
    
    <?php if ($documento['origen_numero']): ?>
    <p><strong>Vincualdo a:</strong> <?= htmlspecialchars($documento['origen_numero']) ?></p>
    <?php endif; ?>
</body>
</html>