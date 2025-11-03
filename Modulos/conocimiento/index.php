<?php
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));
require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

// Consulta para notas de conocimiento
$query = "SELECT 
    d.id,
    d.numero_oficio,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    d.remitente,
    d.jud_destino,
    d.asunto,
    d.estatus,
    d.etapa,
    d.fecha_creacion,
    u.username AS registrado_por,
    dp.numero_oficio AS oficio_origen
FROM documentos d
LEFT JOIN usuarios u ON d.usuario_registra = u.id
LEFT JOIN documentos dp ON d.documento_padre_id = dp.id
WHERE d.tipo = 'CONOCIMIENTO'
ORDER BY d.fecha_creacion DESC";

$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Notas de Conocimiento</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .header { background: #fd7e14; color: white; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        th, td { padding: 12px 15px; border: 1px solid #ddd; text-align: left; }
        th { background: #fd7e14; color: white; }
        .btn { padding: 6px 12px; text-decoration: none; border-radius: 4px; margin: 2px; }
        .btn-crear { background: #28a745; color: white; }
        .btn-ver { background: #17a2b8; color: white; }
        .badge { background: #fd7e14; color: white; padding: 2px 6px; border-radius: 10px; font-size: 0.8em; }
    </style>
</head>
<body>
    <div class="header">
        <h1>📖 Notas de Conocimiento</h1>
        <a href="<?= ROOT_PATH ?>/dashboard.php" style="color: white;">← Dashboard</a>
        <a href="crear.php" style="color: white; margin-left: 20px;">➕ Nueva Nota</a>
    </div>

    <table>
        <thead>
            <tr>
                <th>N° Documento</th>
                <th>Remitente</th>
                <th>Origen</th>
                <th>Asunto</th>
                <th>Destino</th>
                <th>Fecha</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if (mysqli_num_rows($result) > 0): ?>
                <?php while ($row = mysqli_fetch_assoc($result)): ?>
                <tr>
                    <td><strong><?= htmlspecialchars($row['numero_oficio_mostrar']) ?></strong></td>
                    <td><?= htmlspecialchars($row['remitente']) ?></td>
                    <td>
                        <?php if ($row['oficio_origen']): ?>
                            <span class="badge"><?= htmlspecialchars($row['oficio_origen']) ?></span>
                        <?php else: ?>
                            <span style="color: #666;">Directo</span>
                        <?php endif; ?>
                    </td>
                    <td><?= htmlspecialchars(substr($row['asunto'], 0, 50)) ?>...</td>
                    <td><?= htmlspecialchars($row['jud_destino']) ?></td>
                    <td><?= date('d/m/Y', strtotime($row['fecha_creacion'])) ?></td>
                    <td>
                        <a href="detalle.php?id=<?= $row['id'] ?>" class="btn btn-ver">👁️ Ver</a>
                        <a href="compartir.php?id=<?= $row['id'] ?>" class="btn" style="background: #6f42c1; color: white;">📤 Compartir</a>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="7" style="text-align: center; padding: 30px; color: #666;">
                        <h3>📖 No hay notas de conocimiento</h3>
                        <p>Las notas de conocimiento son para boletines de conocimiento de solicitudes externas, con copia a áreas relacionadas.</p>
                        <a href="crear.php" class="btn btn-crear">➕ Crear primera nota</a>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
</body>
</html>