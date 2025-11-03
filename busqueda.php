<?php
define('ROOT_PATH', dirname(__FILE__));
require 'session_config.php';
require 'auth_middleware.php';
requireAuth();
require 'database.php';

$termino = $_GET['q'] ?? '';
$resultados = [];

if (!empty($termino)) {
    // Consulta corregida sin FULLTEXT - usando LIKE tradicional
    $query = "SELECT 
        d.id,
        d.numero_oficio,
        COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_mostrar,
        d.remitente,
        d.asunto,
        d.tipo,
        d.estatus,
        d.fecha_creacion,
        d.jud_destino,
        d.email_institucional,
        CONCAT('/SISTEMA_OFICIOS/pdfs/', SUBSTRING_INDEX(d.pdf_url, '/', -1)) AS pdf_url_completo
    FROM documentos d
    WHERE (d.remitente LIKE ? OR d.asunto LIKE ? OR d.numero_oficio_usuario LIKE ? 
           OR d.email_institucional LIKE ? OR d.jud_destino LIKE ?)
    ORDER BY d.fecha_creacion DESC, d.id DESC
    LIMIT 50";
    
    $stmt = mysqli_prepare($conn, $query);
    $search_term = "%$termino%";
    mysqli_stmt_bind_param($stmt, 'sssss', $search_term, $search_term, $search_term, $search_term, $search_term);
    
    if (mysqli_stmt_execute($stmt)) {
        $resultados = mysqli_stmt_get_result($stmt);
    } else {
        die("Error en la búsqueda: " . mysqli_error($conn));
    }
}

// Si quieres usar FULLTEXT en el futuro, ejecuta este SQL en phpMyAdmin:
// ALTER TABLE documentos ADD FULLTEXT(remitente, asunto, numero_oficio_usuario);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Búsqueda Global</title>
    <style>
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            margin: 0; 
            padding: 20px; 
            background-color: #f5f5f5; 
        }
        .header { 
            background: #a0bed4; 
            color: white; 
            padding: 20px; 
            border-radius: 5px; 
            margin-bottom: 20px; 
        }
        .search-box { 
            background: white; 
            padding: 20px; 
            border-radius: 5px; 
            margin-bottom: 20px; 
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        input[type="search"] { 
            width: 100%; 
            padding: 12px; 
            font-size: 16px; 
            border: 2px solid #ddd; 
            border-radius: 5px; 
        }
        .search-button {
            background: #5D2E36;
            color: white;
            border: none;
            padding: 12px 25px;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            margin-top: 10px;
            width: 100%;
        }
        .result-item { 
            background: white; 
            padding: 20px; 
            margin: 10px 0; 
            border-radius: 5px; 
            border-left: 4px solid #a0bed4; 
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        .badge { 
            padding: 4px 8px; 
            border-radius: 4px; 
            font-size: 0.8em; 
            color: white; 
            font-weight: bold;
        }
        .tipo-oficio { background-color: #3498db; }
        .tipo-turno { background-color: #9b59b6; }
        .tipo-circular { background-color: #e67e22; }
        .tipo-nota_informativa { background-color: #2ecc71; }
        .tipo-conocimiento { background-color: #95a5a6; }
        
        .estatus-seguimiento { background-color: #f39c12; }
        .estatus-atendido { background-color: #2ecc71; }
        .estatus-turnado { background-color: #3498db; }
        
        .nav-buttons {
            margin-bottom: 20px;
        }
        .nav-btn {
            display: inline-block;
            background: #a0bed4;
            color: white;
            padding: 10px 15px;
            text-decoration: none;
            border-radius: 4px;
            margin-right: 10px;
            font-weight: 600;
        }
        .nav-btn:hover {
            background: #8aa9c5;
        }
        .result-count {
            color: #666;
            font-style: italic;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <!-- Botones de navegación -->
    <div class="nav-buttons">
        <a href="index.php" class="nav-btn">🏠 Inicio</a>
        <a href="dashboard.php" class="nav-btn">📊 Dashboard</a>
    </div>

    <div class="header">
        <h1>🔍 Búsqueda Global</h1>
        <p>Busca documentos por remitente, asunto, número de oficio, JUD destino o correo</p>
    </div>

    <div class="search-box">
        <form method="GET">
            <input type="search" name="q" value="<?= htmlspecialchars($termino) ?>" 
                   placeholder="Buscar por remitente, asunto, número de oficio, JUD destino..." 
                   autocomplete="off">
            <button type="submit" class="search-button">🔍 Buscar</button>
        </form>
    </div>

    <?php if (!empty($termino)): ?>
        <h3>Resultados para "<?= htmlspecialchars($termino) ?>"</h3>
        
        <?php if ($resultados && mysqli_num_rows($resultados) > 0): ?>
            <div class="result-count">
                Se encontraron <?= mysqli_num_rows($resultados) ?> resultado(s)
            </div>
            
            <?php while ($row = mysqli_fetch_assoc($resultados)): ?>
            <div class="result-item">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <div>
                        <strong style="font-size: 1.2em;"><?= htmlspecialchars($row['numero_mostrar']) ?></strong>
                        <span class="badge tipo-<?= strtolower($row['tipo']) ?>">
                            <?= htmlspecialchars($row['tipo']) ?>
                        </span>
                        <span class="badge estatus-<?= strtolower($row['estatus']) ?>">
                            <?= htmlspecialchars($row['estatus']) ?>
                        </span>
                    </div>
                    <small><?= date('d/m/Y H:i', strtotime($row['fecha_creacion'])) ?></small>
                </div>
                
                <p><strong>📧 Remitente:</strong> <?= htmlspecialchars($row['remitente']) ?></p>
                <p><strong>📧 Correo:</strong> <?= htmlspecialchars($row['email_institucional']) ?></p>
                <p><strong>📄 Asunto:</strong> <?= htmlspecialchars(substr($row['asunto'], 0, 150)) ?><?= strlen($row['asunto']) > 150 ? '...' : '' ?></p>
                <p><strong>🎯 Destino:</strong> <?= htmlspecialchars($row['jud_destino']) ?></p>
                
                <div style="margin-top: 15px; display: flex; gap: 10px;">
                    <?php if (!empty($row['pdf_url_completo'])): ?>
                        <a href="<?= htmlspecialchars($row['pdf_url_completo']) ?>" 
                           target="_blank" 
                           style="color: #5D2E36; text-decoration: none; font-weight: bold;">
                            📄 Ver PDF
                        </a>
                    <?php endif; ?>
                    
                    <?php if (($_SESSION['user']['rol'] ?? '') === 'SISTEMAS'): ?>
                        <a href="editar.php?id=<?= intval($row['id']) ?>" 
                           style="color: #3498db; text-decoration: none;">
                            ✏️ Editar
                        </a>
                    <?php else: ?>
                        <a href="detalle.php?id=<?= intval($row['id']) ?>" 
                           style="color: #3498db; text-decoration: none;">
                            🔍 Ver detalles
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endwhile; ?>
        <?php else: ?>
            <div style="text-align: center; padding: 40px; color: #666; background: white; border-radius: 5px;">
                <p style="font-size: 1.2em;">No se encontraron resultados para "<?= htmlspecialchars($termino) ?>"</p>
                <p>Intenta con otros términos de búsqueda.</p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div style="text-align: center; padding: 40px; color: #666;">
            <p>Ingresa un término de búsqueda para encontrar documentos.</p>
        </div>
    <?php endif; ?>
    
    <!-- Botones de navegación al final -->
    <div style="margin-top: 30px; text-align: center;">
        <a href="index.php" class="nav-btn">🏠 Volver al Inicio</a>
        <a href="dashboard.php" class="nav-btn">📊 Ir al Dashboard</a>
    </div>
</body>
</html>