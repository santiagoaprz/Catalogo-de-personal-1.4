<?php
// Configurar la ruta base del proyecto
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));

require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

// Obtener parámetros de filtrado
$filtro_tipo = $_GET['tipo'] ?? '';
$filtro_estado = $_GET['estado'] ?? '';

// CONSULTA CORREGIDA - Mostrar TODOS los documentos de salida, INCLUYENDO finalizados
$query = "SELECT 
    d.id,
    d.numero_oficio,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    d.remitente,
    d.email_institucional,
    d.jud_destino,
    d.asunto,
    d.tipo,
    d.estatus,
    d.etapa,
    d.fecha_creacion,
    d.fecha_respuesta,
    d.fecha_acuse,
    d.fecha_recepcion,
    d.sello_recibido,
    d.usuario_recibe,
    d.pdf_url,
    d.documento_padre_id,
    u.username AS registrado_por,
    ur.username AS usuario_responde,
    ua.username AS usuario_acusa,
    -- Información del documento original si existe
    (SELECT dp.numero_oficio FROM documentos dp WHERE dp.id = d.documento_padre_id) as oficio_origen,
    (SELECT dp.remitente FROM documentos dp WHERE dp.id = d.documento_padre_id) as remitente_origen,
    (SELECT dp.pdf_url FROM documentos dp WHERE dp.id = d.documento_padre_id) as pdf_origen,
    -- Contar respuestas vinculadas
    (SELECT COUNT(*) FROM documentos dr WHERE dr.documento_padre_id = d.id) as total_respuestas
FROM documentos d
LEFT JOIN usuarios u ON d.usuario_registra = u.id
LEFT JOIN usuarios ur ON d.usuario_responde = ur.id
LEFT JOIN usuarios ua ON d.usuario_acusa = ua.id
WHERE d.modulo = 'SALIDA'";  // ← CAMBIO CLAVE: Solo filtrar por módulo, no por estatus

$params = [];
$types = '';

if (!empty($filtro_tipo)) {
    $query .= " AND d.tipo = ?";
    $params[] = $filtro_tipo;
    $types .= 's';
}

if (!empty($filtro_estado)) {
    if ($filtro_estado === 'FINALIZADO') {
        $query .= " AND d.estatus = 'ATENDIDO'";
    } else {
        $query .= " AND d.etapa = ?";
        $params[] = $filtro_estado;
        $types .= 's';
    }
} else {
    // Por defecto, mostrar todos excepto finalizados, pero permitir verlos con filtro
    $query .= " AND d.estatus != 'ATENDIDO'";
}

$query .= " ORDER BY d.fecha_creacion DESC";

$stmt = $conn->prepare($query);
if ($stmt) {
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $result = $stmt->get_result();
} else {
    die("Error en la consulta: " . $conn->error);
}

// Procesar subida de PDF si se solicita
if (isset($_POST['subir_pdf']) && isset($_FILES['pdf_file']) && isset($_POST['documento_id'])) {
    $documento_id = intval($_POST['documento_id']);
    
   // Procesar subida de PDF si se solicita
if (isset($_POST['subir_pdf']) && isset($_FILES['pdf_file']) && isset($_POST['documento_id'])) {
    $documento_id = intval($_POST['documento_id']);
    
    // Procesar archivo PDF - RUTA CORREGIDA
    $upload_dir = $_SERVER['DOCUMENT_ROOT'] . '/SISTEMA_OFICIOS/pdfs/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    // Solo el nombre del archivo, no la ruta completa
    $pdf_nombre = 'respuesta_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
    $pdf_destino_completo = $upload_dir . $pdf_nombre;
    
    if (move_uploaded_file($_FILES['pdf_file']['tmp_name'], $pdf_destino_completo)) {
        // Guardar solo el nombre del archivo en la base de datos
        $pdf_url_db = $pdf_nombre; // Solo el nombre del archivo
        
        $update_query = "UPDATE documentos SET pdf_url = ? WHERE id = ?";
        $update_stmt = $conn->prepare($update_query);
        $update_stmt->bind_param('si', $pdf_url_db, $documento_id);
        
        if ($update_stmt->execute()) {
            header("Location: index.php?success=3");
            exit;
        } else {
            // Debug: ver error
            error_log("Error al actualizar BD: " . $update_stmt->error);
        }
    } else {
        // Debug: ver error de subida
        error_log("Error al mover archivo: " . $_FILES['pdf_file']['error']);
    }
}
}

// Procesar finalización si se solicita
if (isset($_GET['finalizar']) && is_numeric($_GET['finalizar'])) {
    $documento_id = intval($_GET['finalizar']);
    
    $update_query = "UPDATE documentos SET estatus = 'ATENDIDO', etapa = 'FINALIZADO' WHERE id = ?";
    $update_stmt = $conn->prepare($update_query);
    $update_stmt->bind_param('i', $documento_id);
    
    if ($update_stmt->execute()) {
        header("Location: index.php?success=1");
        exit;
    }
}

// Procesar acuse si se solicita
if (isset($_GET['acusar']) && is_numeric($_GET['acusar'])) {
    $documento_id = intval($_GET['acusar']);
    $usuario_id = $_SESSION['user']['id'];
    
    $update_query = "UPDATE documentos SET etapa = 'ACUSE', fecha_acuse = CURDATE(), usuario_acusa = ? WHERE id = ?";
    $update_stmt = $conn->prepare($update_query);
    $update_stmt->bind_param('ii', $usuario_id, $documento_id);
    
    if ($update_stmt->execute()) {
        header("Location: index.php?success=2");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Módulo de Salidas - Respuestas y Comunicados</title>
    <style>
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            margin: 0; 
            padding: 20px; 
            background-color: #f5f5f5; 
        }
        .header { 
            background: #28a745; 
            color: white; 
            padding: 25px; 
            border-radius: 8px; 
            margin-bottom: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        .filtros { 
            background: #f8f9fa; 
            padding: 20px; 
            margin: 10px 0; 
            border-radius: 8px; 
            border: 1px solid #dee2e6; 
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-top: 10px; 
            background: white; 
            box-shadow: 0 1px 3px rgba(0,0,0,0.1); 
            border-radius: 8px;
            overflow: hidden;
        }
        th, td { 
            padding: 12px 15px; 
            border: 1px solid #ddd; 
            text-align: left; 
        }
        th { 
            background: #28a745; 
            color: white; 
            font-weight: 600; 
            position: sticky;
            top: 0;
        }
        tr:nth-child(even) { background: #f9f9f9; }
        tr:hover { background: #f1f1f1; }
        .btn { 
            padding: 8px 12px; 
            text-decoration: none; 
            border-radius: 4px; 
            margin: 2px; 
            font-size: 0.85em; 
            display: inline-block;
            transition: all 0.3s ease;
        }
        .btn-crear { background: #007bff; color: white; }
        .btn-crear:hover { background: #0056b3; }
        .btn-ver { background: #17a2b8; color: white; }
        .btn-ver:hover { background: #138496; }
        .btn-acusar { background: #ffc107; color: black; }
        .btn-acusar:hover { background: #e0a800; }
        .btn-finalizar { background: #28a745; color: white; }
        .btn-finalizar:hover { background: #218838; }
        .btn-pdf { background: #6f42c1; color: white; }
        .btn-pdf:hover { background: #5a359c; }
        .btn-subir { background: #fd7e14; color: white; }
        .btn-subir:hover { background: #e96a00; }
        .btn-historial { background: #20c997; color: white; }
        .btn-historial:hover { background: #199d76; }
        .btn-respuesta { background: #6610f2; color: white; }
        .btn-respuesta:hover { background: #520dc2; }
        
        .estado-badge { 
            padding: 6px 12px; 
            border-radius: 12px; 
            font-size: 0.8em; 
            font-weight: 600;
            display: inline-block;
            min-width: 90px;
            text-align: center;
        }
        .respuesta { background: #cce7ff; color: #004085; }
        .acuse { background: #fff3cd; color: #856404; }
        .finalizado { background: #d4edda; color: #155724; }
        .nuevo { background: #f8d7da; color: #721c24; }
        
        .nav-buttons {
            margin-bottom: 20px;
        }
        .nav-btn {
            display: inline-block;
            background: #5D2E36;
            color: white;
            padding: 10px 15px;
            text-decoration: none;
            border-radius: 4px;
            margin-right: 10px;
            font-weight: 600;
        }
        .nav-btn:hover {
            background: #722F37;
        }
        
        .action-links {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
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
        
        .info-box {
            background: #e7f3ff;
            padding: 15px;
            border-radius: 5px;
            border-left: 4px solid #28a745;
            margin-top: 20px;
        }
        
        .alert {
            padding: 12px 15px;
            border-radius: 5px;
            margin-bottom: 20px;
            border-left: 4px solid;
        }
        
        .alert-success {
            background: #d4edda;
            border-color: #28a745;
            color: #155724;
        }
        
        .badge-count {
            background: #dc3545;
            color: white;
            border-radius: 50%;
            padding: 2px 6px;
            font-size: 0.7em;
            margin-left: 5px;
        }
        
        .vinculo-info {
            background: #f8f9fa;
            padding: 8px;
            border-radius: 4px;
            margin: 5px 0;
            border-left: 3px solid #28a745;
        }
        
        /* Modal para subir PDF */
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 10% auto;
            padding: 20px;
            border-radius: 8px;
            width: 50%;
            max-width: 500px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        
        .close {
            color: #aaa;
            float: right;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        
        .close:hover {
            color: black;
        }
    </style>
</head>
<body>
    <!-- Botones de navegación -->
    <div class="nav-buttons">
        <a href="/SISTEMA_OFICIOS/index.php" class="nav-btn">🏠 Inicio</a>
        <a href="/SISTEMA_OFICIOS/dashboard.php" class="nav-btn">📊 Dashboard</a>
        <a href="/SISTEMA_OFICIOS/modulos/entradas/index.php" class="nav-btn">📥 Ver Entradas</a>
    </div>

    <!-- Mensajes de éxito -->
    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">
            <?php if ($_GET['success'] == 1): ?>
                ✅ Documento finalizado correctamente.
            <?php elseif ($_GET['success'] == 2): ?>
                ✅ Acuse registrado correctamente.
            <?php elseif ($_GET['success'] == 3): ?>
                ✅ PDF subido correctamente.
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="header">
        <h1>📤 Módulo de Salidas - Respuestas y Comunicados</h1>
        <p>Gestión de documentos de salida, respuestas y comunicados internos</p>
        <div style="margin-top: 15px;">
            <a href="crear.php" class="btn btn-crear">➕ Crear Nueva Salida</a>
        </div>
    </div>

    <!-- Filtros mejorados -->
    <div class="filtros">
        <form method="GET" class="filtros-form">
            <div class="filtro-group">
                <label><strong>Filtrar por tipo:</strong></label>
                <select name="tipo" style="padding: 8px; width: 100%; border-radius: 4px; border: 1px solid #ddd;">
                    <option value="">Todos los tipos</option>
                    <option value="OFICIO" <?= $filtro_tipo == 'OFICIO' ? 'selected' : '' ?>>Oficio Respuesta</option>
                    <option value="NOTA_INFORMATIVA" <?= $filtro_tipo == 'NOTA_INFORMATIVA' ? 'selected' : '' ?>>Nota Informativa</option>
                    <option value="CONOCIMIENTO" <?= $filtro_tipo == 'CONOCIMIENTO' ? 'selected' : '' ?>>Conocimiento</option>
                </select>
            </div>
            
            <div class="filtro-group">
                <label><strong>Filtrar por estado:</strong></label>
                <select name="estado" style="padding: 8px; width: 100%; border-radius: 4px; border: 1px solid #ddd;">
                    <option value="">Todos los estados</option>
                    <option value="RESPUESTA" <?= $filtro_estado == 'RESPUESTA' ? 'selected' : '' ?>>📤 En Respuesta</option>
                    <option value="ACUSE" <?= $filtro_estado == 'ACUSE' ? 'selected' : '' ?>>📨 Con Acuse</option>
                </select>
            </div>
            
            <div class="filtro-group">
                <button type="submit" class="btn" style="background: #28a745; color: white; padding: 8px 15px; width: 100%;">
                    🔍 Aplicar Filtros
                </button>
            </div>
            
            <div class="filtro-group">
                <a href="index.php" class="btn" style="background: #6c757d; color: white; padding: 8px 15px; width: 100%; text-align: center; display: block;">
                    🔄 Limpiar Filtros
                </a>
            </div>
        </form>
    </div>

    <!-- Modal para subir PDF -->
    <div id="pdfModal" class="modal">
        <div class="modal-content">
            <span class="close">&times;</span>
            <h3>📎 Subir PDF de Respuesta</h3>
            <form method="POST" enctype="multipart/form-data" id="pdfForm">
                <input type="hidden" name="documento_id" id="modalDocumentoId">
                <div style="margin: 15px 0;">
                    <label><strong>Seleccionar archivo PDF:</strong></label>
                    <input type="file" name="pdf_file" accept=".pdf" required style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>
                <div style="text-align: right; margin-top: 20px;">
                    <button type="button" class="btn" style="background: #6c757d; color: white;" onclick="cerrarModal()">Cancelar</button>
                    <button type="submit" name="subir_pdf" class="btn btn-subir">📎 Subir PDF</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabla de salidas mejorada -->
    <table>
        <thead>
            <tr>
                <th>N° Oficio</th>
                <th>Remitente</th>
                <th>Oficio Origen</th>
                <th>Asunto</th>
                <th>Tipo</th>
                <th>Estado</th>
                <th>Fecha Recepción</th>
                <th>Historial</th>
                <th>PDF</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result->num_rows > 0): ?>
                <?php while ($row = $result->fetch_assoc()): 
                    // Consultar respuestas vinculadas
                    $respuestas_query = "SELECT id, numero_oficio, numero_oficio_usuario, fecha_creacion, tipo 
                                       FROM documentos 
                                       WHERE documento_padre_id = ? 
                                       ORDER BY fecha_creacion DESC 
                                       LIMIT 3";
                    $respuestas_stmt = $conn->prepare($respuestas_query);
                    $respuestas_stmt->bind_param('i', $row['id']);
                    $respuestas_stmt->execute();
                    $respuestas_result = $respuestas_stmt->get_result();
                    $respuestas = [];
                    while ($respuesta = $respuestas_result->fetch_assoc()) {
                        $respuestas[] = $respuesta;
                    }
                ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($row['numero_oficio_mostrar']) ?></strong>
                    </td>
                    <td><?= htmlspecialchars($row['remitente']) ?></td>
                    <td>
                        <?php if ($row['oficio_origen']): ?>
                            <small>
                                <strong><?= htmlspecialchars($row['oficio_origen']) ?></strong><br>
                                <em><?= htmlspecialchars($row['remitente_origen'] ?? '') ?></em>
                            </small>
                        <?php else: ?>
                            <span style="color: #666;">Documento nuevo</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?= htmlspecialchars(substr($row['asunto'], 0, 50)) ?>
                        <?= strlen($row['asunto']) > 50 ? '...' : '' ?>
                    </td>
                    <td><?= htmlspecialchars($row['tipo']) ?></td>
                    <td>
                        <span class="estado-badge <?= strtolower($row['etapa']) ?>">
                            <?= $row['etapa'] ?>
                        </span>
                    </td>
                    <td>
                        <?php if ($row['fecha_recepcion']): ?>
                            <?= date('d/m/Y H:i', strtotime($row['fecha_recepcion'])) ?><br>
                            <small style="color: #666;">
                                <?= $row['sello_recibido'] ?: ($row['usuario_recibe'] ? 'Recibido por: ' . $row['usuario_recibe'] : 'Recibido') ?>
                            </small>
                        <?php else: ?>
                            <span style="color: #dc3545;">Pendiente</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="action-links">
                            <!-- Botón para ver historial completo -->
                            <a href="historial.php?id=<?= $row['id'] ?>" 
                               class="btn btn-historial" 
                               title="Ver historial completo">
                                📊 Historial
                                <?php if ($row['total_respuestas'] > 0): ?>
                                    <span class="badge-count"><?= $row['total_respuestas'] ?></span>
                                <?php endif; ?>
                            </a>
                            
                            <!-- Botón para crear nueva respuesta vinculada -->
                            <a href="crear.php?padre=<?= $row['id'] ?>" 
                               class="btn btn-respuesta" 
                               title="Crear respuesta vinculada">
                                ➕ Respuesta
                            </a>
                        </div>
                        
                        <!-- Mostrar últimas respuestas -->
                        <?php if (!empty($respuestas)): ?>
                            <div style="margin-top: 5px;">
                                <?php foreach ($respuestas as $respuesta): ?>
                                    <div class="vinculo-info">
                                        <small>
                                            <strong><?= htmlspecialchars($respuesta['numero_oficio_usuario'] ?? $respuesta['numero_oficio']) ?></strong><br>
                                            <?= $respuesta['tipo'] ?> - <?= date('d/m/Y', strtotime($respuesta['fecha_creacion'])) ?>
                                        </small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="action-links">
                            <?php if (!empty($row['pdf_url'])): ?>
                                <a href="/SISTEMA_OFICIOS/pdfs/<?= basename($row['pdf_url']) ?>" 
                                   target="_blank" class="btn btn-pdf" title="Ver PDF actual">
                                    📄 Actual
                                </a>
                            <?php endif; ?>
                            
                            <?php if (!empty($row['pdf_origen'])): ?>
                                <a href="/SISTEMA_OFICIOS/pdfs/<?= basename($row['pdf_origen']) ?>" 
                                   target="_blank" class="btn" style="background: #a0bed4; color: white;" title="Ver PDF original">
                                    📥 Original
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td>
                        <div class="action-links">
                            <a href="detalle.php?id=<?= $row['id'] ?>" class="btn btn-ver" title="Ver detalles">
                                👁️ Ver
                            </a>
                            
                            <!-- Botón para subir PDF - Ahora abre modal -->
                            <button type="button" 
                                    class="btn btn-subir" 
                                    title="Subir o actualizar PDF"
                                    onclick="abrirModal(<?= $row['id'] ?>)">
                                📎 Subir PDF
                            </button>
                            
                            <?php if ($row['etapa'] == 'RESPUESTA'): ?>
                                <a href="index.php?acusar=<?= $row['id'] ?>" 
                                   class="btn btn-acusar" 
                                   title="Marcar como con acuse de recibo"
                                   onclick="return confirm('¿Marcar este documento como con acuse de recibo?')">
                                    📨 Acuse
                                </a>
                            <?php elseif ($row['etapa'] == 'ACUSE'): ?>
                                <a href="index.php?finalizar=<?= $row['id'] ?>" 
                                   class="btn btn-finalizar" 
                                   title="Finalizar documento"
                                   onclick="return confirm('¿Estás seguro de finalizar este documento?')">
                                    ✅ Finalizar
                                </a>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; ?>
            <?php else: ?>
                <tr>
                    <td colspan="10" style="text-align: center; padding: 40px; color: #666;">
                        <h3>📭 No hay salidas registradas</h3>
                        <p>Las salidas son respuestas, comunicados internos o documentos generados.</p>
                        <div style="margin-top: 20px;">
                            <a href="crear.php" class="btn btn-crear">➕ Crear primera salida</a>
                            <a href="/SISTEMA_OFICIOS/modulos/entradas/index.php" class="btn" style="background: #a0bed4; color: white;">
                                📥 Ver documentos para responder
                            </a>
                        </div>
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>
    
    <!-- Información del módulo -->
    <div class="info-box">
        <strong>💡 Información del módulo de Salidas:</strong>
        <ul style="margin: 10px 0; padding-left: 20px;">
            <li><strong>Respuestas:</strong> Documentos de respuesta a oficios entrantes</li>
            <li><strong>Con Acuse:</strong> Documentos que ya tienen confirmación de recepción</li>
            <li><strong>Notas informativas:</strong> Comunicados internos</li>
            <li><strong>Conocimiento:</strong> Documentos para dar a conocer información</li>
        </ul>
        <p><strong>Flujo del documento:</strong> 
            <span style="color: #007bff;">Respuesta</span> → 
            <span style="color: #ffc107;">Con Acuse</span> → 
            <span style="color: #28a745;">Finalizado</span>
        </p>
        <p><strong>Sistema de Historial:</strong> Cada documento puede tener múltiples respuestas vinculadas que forman un historial completo.</p>
    </div>
</body>
</html>
<script>
// Funciones para el modal de PDF
function abrirModal(documentoId) {
    document.getElementById('modalDocumentoId').value = documentoId;
    document.getElementById('pdfModal').style.display = 'block';
}

function cerrarModal() {
    document.getElementById('pdfModal').style.display = 'none';
    document.getElementById('pdfForm').reset();
}

// Cerrar modal al hacer clic en la X
document.querySelector('.close').addEventListener('click', cerrarModal);

// Cerrar modal al hacer clic fuera
window.addEventListener('click', function(event) {
    const modal = document.getElementById('pdfModal');
    if (event.target === modal) {
        cerrarModal();
    }
});

// Validar formulario PDF
document.getElementById('pdfForm').addEventListener('submit', function(e) {
    const fileInput = this.querySelector('input[type="file"]');
    if (!fileInput.files.length) {
        alert('Por favor selecciona un archivo PDF');
        e.preventDefault();
        return false;
    }
    
    const file = fileInput.files[0];
    if (file.type !== 'application/pdf') {
        alert('Solo se permiten archivos PDF');
        e.preventDefault();
        return false;
    }
    
    return true;
});
</script>