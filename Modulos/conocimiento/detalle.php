<?php
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));
require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

$documento_id = $_GET['id'] ?? 0;

$query = "SELECT d.*, dp.numero_oficio as origen_numero 
          FROM documentos d 
          LEFT JOIN documentos dp ON d.documento_padre_id = dp.id
          WHERE d.id = ? AND d.tipo = 'CONOCIMIENTO'";
$stmt = $conn->prepare($query);
$stmt->bind_param('i', $documento_id);
$stmt->execute();
$documento = $stmt->get_result()->fetch_assoc();

if (!$documento) die("Nota de conocimiento no encontrada");
?>

<!DOCTYPE html>
<html>
<head>
    <title>Detalle Nota de Conocimiento</title>
    <style>
        body { font-family: Arial; margin: 20px; background: #f5f5f5; }
        .container { max-width: 800px; margin: 0 auto; background: white; padding: 20px; border-radius: 5px; }
        .header { background: #fd7e14; color: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .info-section { background: #f8f9fa; padding: 15px; margin: 10px 0; border-radius: 5px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📖 Nota de Conocimiento</h1>
            <a href="index.php" style="color: white;">← Volver</a>
        </div>
        
        <div class="info-section">
            <h3>📄 <?= htmlspecialchars($documento['numero_oficio_usuario'] ?? $documento['numero_oficio']) ?></h3>
            <p><strong>Asunto:</strong> <?= htmlspecialchars($documento['asunto']) ?></p>
            <p><strong>Destino:</strong> <?= htmlspecialchars($documento['jud_destino']) ?></p>
            
            <?php if ($documento['origen_numero']): ?>
            <p><strong>Vinculado a:</strong> <?= htmlspecialchars($documento['origen_numero']) ?></p>
            <?php endif; ?>
            
            <?php if ($documento['comentarios']): ?>
            <p><strong>Áreas en copia:</strong> <?= htmlspecialchars($documento['comentarios']) ?></p>
            <?php endif; ?>
            
            <p><strong>Fecha creación:</strong> <?= date('d/m/Y H:i', strtotime($documento['fecha_creacion'])) ?></p>
            <p><strong>Estado:</strong> <span style="background: #e0e0e0; padding: 3px 8px; border-radius: 10px;">
                <?= $documento['estatus'] ?>
            </span></p>
        </div>
        
        <?php if ($documento['pdf_url']): ?>
        <div style="text-align: center; margin: 20px 0;">
            <a href="<?= htmlspecialchars($documento['pdf_url']) ?>" target="_blank" 
               style="background: #fd7e14; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;">
               📄 Ver Documento PDF
            </a>
        </div>
        <?php endif; ?>
    </div>
</body>
</html>