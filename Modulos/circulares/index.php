<?php
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));
require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

// Consulta para circulares
$query = "SELECT 
    d.id,
    d.numero_oficio,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    d.remitente,
    d.asunto,
    d.estatus,
    d.fecha_creacion,
    d.fecha_entrega,
    u.username AS registrado_por,
    (SELECT COUNT(*) FROM documentos d2 WHERE d2.documento_padre_id = d.id) as destinatarios
FROM documentos d
LEFT JOIN usuarios u ON d.usuario_registra = u.id
WHERE d.tipo = 'CIRCULAR'
ORDER BY d.fecha_creacion DESC";

$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Circulares Internas</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .header { background: #6f42c1; color: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        th, td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        th { background: #6f42c1; color: white; }
        .btn { padding: 6px 12px; text-decoration: none; border-radius: 4px; margin: 2px; }
        .btn-crear { background: #28a745; color: white; }
        .btn-ver { background: #17a2b8; color: white; }
        .badge { background: #6f42c1; color: white; padding: 2px 6px; border-radius: 10px; font-size: 0.8em; }
    </style>
</head>
<body>
    <div class="header">
        <h1>📢 Circulares Internas</h1>
        <a href="<?= ROOT_PATH ?>/dashboard.php" style="color: white;">← Dashboard</a>
        <a href="crear.php" style="color: white; margin-left: 20px;">➕ Nueva Circular</a>
    </div>

    <table>
        <thead>
            <tr>
                <th>N° Circular</th>
                <th>Asunto</th>
                <th>Destinatarios</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (mysqli_num_rows($result) > 0): ?>
                <?php while ($row = mysqli_fetch_assoc($result)): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($row['numero_oficio_mostrar']) ?></strong></td>
                    <td>
                        <?= htmlspecialchars(substr($row['asunto'], 0, 60)) ?>...
                        <br><small>Por: <?= htmlspecialchars($row['remitente']) ?></small>
                    </td>
                    <td>
                        <span class="badge"><?= $row['destinatarios'] ?> dest.</span>
                    </td>
                    <td><?= date('d/m/Y', strtotime($row['fecha_creacion'])) ?></td>
                    <td>
                        <span style="background: #e0e0e0; padding: 3px 8px; border-radius: 10px;">
                            <?= $row['estatus'] ?>
                        </span>
                    </td>
                    <td>
                        <a href="detalle.php?id=<?= $row['id'] ?>" class="btn btn-ver">👁️ Ver</a>
                        <a href="distribuir.php?id=<?= $row['id'] ?>" class="btn" style="background: #fd7e14; color: white;">📤 Distribuir</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="6" style="text-align: center; padding: 30px; color: #666;">
                        <h3>📢 No hay circulares registradas</h3>
                        <p>Las circulares son para comunicados internos, cursos, festividades y mensajes generales.</p>
                        <a href="crear.php" class="btn btn-crear">➕ Crear primera circular</a>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>