<?php
// Evitar que la conexión se cierre prematuramente
register_shutdown_function(function() {
    global $conn;
    if (isset($conn)) {
        $conn = null;
    }
});

require 'session_config.php';
require 'auth_middleware.php';
requireAuth();
require 'database.php';

if (!$conn) {
    die("Error de conexión: " . mysqli_connect_error());
}

header("Cache-Control: no-cache, no-store, must-revalidate");
header("Pragma: no-cache");
header("Expires: 0");

// Mostrar errores para depuración
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Obtener parámetros de filtrado
$filtro_tipo = $_GET['tipo'] ?? '';
$filtro_estatus = $_GET['estatus'] ?? '';
$filtro_busqueda = $_GET['busqueda'] ?? '';

// Construir consulta base
$query = "SELECT 
    d.id, 
    d.numero_oficio,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    d.remitente,
    COALESCE(d.email_institucional, cp.email_institucional, 'No especificado') AS email_institucional,
    d.asunto, 
    d.tipo,
    d.jud_destino,
    d.estatus,
    DATE_FORMAT(d.fecha_creacion, '%d/%m/%Y %H:%i') AS fecha_creacion_format,
    DATE_FORMAT(d.fecha_entrega, '%d/%m/%Y') AS fecha_entrega_format,
    d.pdf_url,
    u.username AS usuario_registro,
    cp.numero_empleado
FROM documentos d
LEFT JOIN catalogo_personal cp ON (
    cp.email_institucional = d.email_institucional OR 
    cp.numero_empleado = d.numero_empleado
)
LEFT JOIN usuarios u ON d.usuario_registra = u.id
WHERE d.id IS NOT NULL";

// Aplicar filtros
$where_conditions = [];
$params = [];

if (!empty($filtro_tipo)) {
    $where_conditions[] = "d.tipo = ?";
    $params[] = $filtro_tipo;
}

if (!empty($filtro_estatus)) {
    $where_conditions[] = "d.estatus = ?";
    $params[] = $filtro_estatus;
}

if (!empty($filtro_busqueda)) {
    $where_conditions[] = "(d.remitente LIKE ? OR d.asunto LIKE ? OR d.numero_oficio_usuario LIKE ? OR d.email_institucional LIKE ? OR d.jud_destino LIKE ?)";
    $search_term = "%$filtro_busqueda%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

if (!empty($where_conditions)) {
    $query .= " AND " . implode(" AND ", $where_conditions);
}

$query .= " ORDER BY d.fecha_creacion DESC, d.id DESC";

// Preparar y ejecutar consulta
$stmt = mysqli_prepare($conn, $query);
if ($stmt && !empty($params)) {
    $types = str_repeat('s', count($params));
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}

if ($stmt && mysqli_stmt_execute($stmt)) {
    $result = mysqli_stmt_get_result($stmt);
    $total_registros = mysqli_num_rows($result);
} else {
    die("Error en la consulta: " . mysqli_error($conn));
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Historial Completo de Documentos</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f9f9f9;
        }
        h1 {
            color: #5D2E36;
            border-bottom: 2px solid #722F37;
            padding-bottom: 10px;
            margin-bottom: 20px;
        }
        .info-box {
            background-color: #f0f0f0;
            padding: 10px;
            margin-bottom: 20px;
            border-left: 4px solid #722F37;
        }
        
        /* Estilos para filtros */
        .filtros-container {
            background-color: #f8f9fa;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border: 1px solid #dee2e6;
        }
        
        .filtros-form {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }
        
        .filtro-group {
            margin-bottom: 0;
        }
        
        .filtro-group label {
            font-weight: 600;
            margin-bottom: 5px;
            display: block;
        }
        
        .btn-filtrar {
            background-color: #5D2E36;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 4px;
            cursor: pointer;
        }
        
        .btn-limpiar {
            background-color: #6c757d;
            color: white;
            border: none;
            padding: 10px 15px;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-volver {
            background-color: #5D2E36;
            color: white;
            padding: 10px 15px;
            border-radius: 4px;
            text-decoration: none;
            display: inline-block;
            margin-bottom: 20px;
        }
        
        .btn-volver:hover {
            background-color: #722F37;
        }
        
        .estado-filtros {
            margin-top: 10px;
            font-style: italic;
            color: #6c757d;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background-color: #a0bed4;
            color: white;
            font-weight: 600;
            position: sticky;
            top: 0;
        }
        tr:nth-child(even) {
            background-color: #f8f8f8;
        }
        tr:hover {
            background-color: #f0f0f0;
        }
        .pdf-link {
            color: #5D2E36;
            font-weight: bold;
            text-decoration: none;
        }
        .pdf-link:hover {
            text-decoration: underline;
        }
        .estatus-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8em;
            font-weight: 600;
            color: white;
        }
        .tipo-badge {
            display: inline-block;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 0.8em;
            font-weight: 600;
            color: white;
        }
        .estatus-seguimiento {
            background-color: #f39c12;
        }
        .estatus-atendido {
            background-color: #2ecc71;
        }
        .estatus-turnado {
            background-color: #3498db;
        }
        .tipo-oficio {
            background-color: #3498db;
        }
        .tipo-turno {
            background-color: #9b59b6;
        }
        .tipo-circular {
            background-color: #e67e22;
        }
        .tipo-nota_informativa {
            background-color: #2ecc71;
        }
        .tipo-conocimiento {
            background-color: #95a5a6;
        }
        .no-data {
            text-align: center;
            padding: 40px;
            color: #666;
            font-style: italic;
            background-color: #f9f9f9;
            border: 1px dashed #ccc;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <!-- Botón para volver al menú principal -->
    <a href="index.php" class="btn-volver">← Volver al Menú Principal</a>
    
    <h1>Historial Completo de Documentos</h1>
    
    <!-- Sistema de Filtros -->
    <div class="filtros-container">
        <form method="GET" class="filtros-form">
            <div class="filtro-group">
                <label for="filtro_tipo">Filtrar por Tipo:</label>
                <select id="filtro_tipo" name="tipo">
                    <option value="">Todos los tipos</option>
                    <option value="OFICIO" <?= $filtro_tipo == 'OFICIO' ? 'selected' : '' ?>>Oficio</option>
                    <option value="TURNO" <?= $filtro_tipo == 'TURNO' ? 'selected' : '' ?>>Turno</option>
                    <option value="CIRCULAR" <?= $filtro_tipo == 'CIRCULAR' ? 'selected' : '' ?>>Circular</option>
                    <option value="NOTA_INFORMATIVA" <?= $filtro_tipo == 'NOTA_INFORMATIVA' ? 'selected' : '' ?>>Nota Informativa</option>
                    <option value="CONOCIMIENTO" <?= $filtro_tipo == 'CONOCIMIENTO' ? 'selected' : '' ?>>Conocimiento</option>
                </select>
            </div>
            
            <div class="filtro-group">
                <label for="filtro_estatus">Filtrar por Estatus:</label>
                <select id="filtro_estatus" name="estatus">
                    <option value="">Todos los estatus</option>
                    <option value="SEGUIMIENTO" <?= $filtro_estatus == 'SEGUIMIENTO' ? 'selected' : '' ?>>Seguimiento</option>
                    <option value="ATENDIDO" <?= $filtro_estatus == 'ATENDIDO' ? 'selected' : '' ?>>Atendido</option>
                    <option value="TURNADO" <?= $filtro_estatus == 'TURNADO' ? 'selected' : '' ?>>Turnado</option>
                </select>
            </div>
            
            <div class="filtro-group">
                <label for="filtro_busqueda">Buscar:</label>
                <input type="text" id="filtro_busqueda" name="busqueda" 
                       placeholder="Remitente, asunto, número, JUD..." value="<?= htmlspecialchars($filtro_busqueda) ?>">
            </div>
            
            <div class="filtro-group">
                <button type="submit" class="btn-filtrar">🔍 Aplicar Filtros</button>
            </div>
            
            <div class="filtro-group">
                <a href="historial.php" class="btn-limpiar">🔄 Limpiar Filtros</a>
            </div>
        </form>
        
        <?php if (!empty($filtro_tipo) || !empty($filtro_estatus) || !empty($filtro_busqueda)): ?>
        <div class="estado-filtros">
            Filtros aplicados: 
            <?php
            $filtros_activos = [];
            if (!empty($filtro_tipo)) $filtros_activos[] = "Tipo: $filtro_tipo";
            if (!empty($filtro_estatus)) $filtros_activos[] = "Estatus: $filtro_estatus";
            if (!empty($filtro_busqueda)) $filtros_activos[] = "Búsqueda: \"$filtro_busqueda\"";
            echo implode(', ', $filtros_activos);
            ?>
        </div>
        <?php endif; ?>
    </div>
    
    <div class="info-box">
        Total de documentos registrados: <?= $total_registros ?>
        <?php if (!empty($filtro_tipo) || !empty($filtro_estatus) || !empty($filtro_busqueda)): ?>
            (filtrados)
        <?php endif; ?>
    </div>

    <?php if ($total_registros === 0): ?>
        <div class="no-data">
            <p>No se encontraron documentos registrados en el sistema.</p>
            <?php if (!empty($filtro_tipo) || !empty($filtro_estatus) || !empty($filtro_busqueda)): ?>
                <p>Intenta con otros criterios de filtrado.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>N° Oficio</th>
                    <th>Remitente</th>
                    <th>Email</th>
                    <th>N° Empleado</th>
                    <th>JUD Destino</th>
                    <th>Asunto</th>
                    <th>Tipo</th>
                    <th>Estatus</th>
                    <th>Fecha Creación</th>
                    <th>Fecha Entrega</th>
                    <th>Registrado por</th>
                    <th>PDF</th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = mysqli_fetch_assoc($result)): 
                    // Preprocesar datos
                    $numero_empleado = $row['numero_empleado'] ?? 'S/N';
                    $pdf_url = isset($row['pdf_url']) ? '/SISTEMA_OFICIOS/pdfs/' . basename($row['pdf_url']) : '';
                ?>
                <tr>
                    <td><?= htmlspecialchars($row['id'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['numero_oficio_mostrar'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['remitente'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['email_institucional'] ?? '') ?></td>
                    <td><?= htmlspecialchars($numero_empleado) ?></td>
                    <td><?= htmlspecialchars($row['jud_destino'] ?? '') ?></td>
                    <td>
                        <?php 
                        $asunto = $row['asunto'] ?? '';
                        echo htmlspecialchars(mb_substr($asunto, 0, 50, 'UTF-8'));
                        echo mb_strlen($asunto, 'UTF-8') > 50 ? '...' : ''; 
                        ?>
                    </td>
                    <td>
                        <span class="tipo-badge tipo-<?= strtolower($row['tipo'] ?? '') ?>">
                            <?= htmlspecialchars($row['tipo'] ?? '') ?>
                        </span>
                    </td>
                    <td>
                        <span class="estatus-badge estatus-<?= strtolower($row['estatus'] ?? '') ?>">
                            <?= htmlspecialchars($row['estatus'] ?? '') ?>
                        </span>
                    </td>
                    <td><?= htmlspecialchars($row['fecha_creacion_format'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['fecha_entrega_format'] ?? '') ?></td>
                    <td><?= htmlspecialchars($row['usuario_registro'] ?? '') ?></td>
                    <td>
                        <?php if (!empty($pdf_url)): ?>
                            <a href="<?= htmlspecialchars($pdf_url) ?>" target="_blank" class="pdf-link">Ver PDF</a>
                        <?php else: ?>
                            <span style="color: #999;">No disponible</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>