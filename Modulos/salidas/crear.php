<?php
// Configurar la ruta base del proyecto
define('ROOT_PATH', dirname(dirname(dirname(__FILE__))));

require ROOT_PATH . '/session_config.php';
require ROOT_PATH . '/auth_middleware.php';
requireAuth();
require ROOT_PATH . '/database.php';

// CONSULTA CORREGIDA - Mostrar TODOS los oficios entrantes SIN filtros restrictivos
$query_entradas = "SELECT 
    id, 
    numero_oficio, 
    numero_oficio_usuario,
    remitente, 
    asunto,
    tipo,
    estatus,
    etapa,
    fecha_creacion
FROM documentos 
WHERE modulo = 'ENTRADA' 
ORDER BY fecha_creacion DESC 
LIMIT 200";

$result_entradas = mysqli_query($conn, $query_entradas);

// DEBUG: Ver cuántos oficios se obtienen
$debug_count = 0;
if ($result_entradas) {
    $debug_count = mysqli_num_rows($result_entradas);
    error_log("DEBUG - Ofícios encontrados para vincular: " . $debug_count);
} else {
    error_log("ERROR en consulta de entradas: " . mysqli_error($conn));
}

// Obtener departamentos JUD
$jud_query = "SELECT nombre FROM jud_departamentos WHERE activo = TRUE ORDER BY nombre";
$jud_result = mysqli_query($conn, $jud_query);
$departamentos_jud = [];
while ($row = mysqli_fetch_assoc($jud_result)) {
    $departamentos_jud[] = $row['nombre'];
}

// Si viene parámetro padre por GET, establecerlo como seleccionado
$documento_padre_pre_seleccionado = $_GET['padre'] ?? null;

// Procesar creación de salida
if ($_POST) {
    $documento_padre_id = $_POST['documento_padre_id'] ?? null;
    $numero_oficio_usuario = $_POST['numero_oficio_usuario'] ?? '';
    $asunto = $_POST['asunto'] ?? '';
    $tipo = $_POST['tipo'] ?? '';
    $jud_destino = $_POST['jud_destino'] ?? '';
    
    // Validaciones básicas
    if (empty($numero_oficio_usuario) || empty($asunto) || empty($tipo) || empty($jud_destino)) {
        $error = "Todos los campos marcados con * son obligatorios";
    } else {
        // Obtener próximo número de oficio automático
        $secuencia = mysqli_query($conn, "SELECT ultimo_numero FROM secuencia_oficios LIMIT 1 FOR UPDATE");
        if (!$secuencia) {
            $error = "Error al obtener secuencia: " . mysqli_error($conn);
        } else {
            $row_seq = mysqli_fetch_assoc($secuencia);
            $proximo_numero = $row_seq['ultimo_numero'] + 1;
            $numero_oficio = "OF-" . str_pad($proximo_numero, 5, '0', STR_PAD_LEFT);
            
            // Procesar archivo PDF si se subió
            $pdf_url = '';
            if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = $_SERVER['DOCUMENT_ROOT'] . '/SISTEMA_OFICIOS/pdfs/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }
                
                $pdf_nombre = 'salida_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
                $pdf_destino_completo = $upload_dir . $pdf_nombre;
                
                if (move_uploaded_file($_FILES['pdf_file']['tmp_name'], $pdf_destino_completo)) {
                    $pdf_url = $pdf_nombre;
                } else {
                    $error = "Error al subir el archivo PDF";
                }
            }
            
            if (!isset($error)) {
                // Insertar nueva salida
                $query = "INSERT INTO documentos (
                    fecha_creacion, 
                    fecha_entrega, 
                    numero_oficio, 
                    numero_oficio_usuario,
                    remitente, 
                    asunto, 
                    tipo, 
                    estatus, 
                    modulo, 
                    documento_padre_id,
                    jud_destino, 
                    usuario_registra, 
                    etapa,
                    pdf_url
                ) VALUES (
                    NOW(), 
                    CURDATE(), 
                    ?, 
                    ?, 
                    'SISTEMA JUD', 
                    ?, 
                    ?, 
                    'SEGUIMIENTO', 
                    'SALIDA', 
                    ?,
                    ?, 
                    ?, 
                    'RESPUESTA',
                    ?
                )";
                
                $stmt = $conn->prepare($query);
                if ($stmt) {
                    $remitente = "SISTEMA JUD - " . ($_SESSION['user']['username'] ?? 'Usuario');
                    $stmt->bind_param('ssssisss', 
                        $numero_oficio, 
                        $numero_oficio_usuario, 
                        $asunto, 
                        $tipo, 
                        $documento_padre_id,
                        $jud_destino, 
                        $_SESSION['user']['id'],
                        $pdf_url
                    );
                    
                    if ($stmt->execute()) {
                        $nuevo_id = $conn->insert_id;
                        
                        // Actualizar secuencia
                        mysqli_query($conn, "UPDATE secuencia_oficios SET ultimo_numero = $proximo_numero");
                        
                        // Si está vinculado a un documento padre, actualizar su estado
                        if ($documento_padre_id && $documento_padre_id > 0) {
                            $update_padre = "UPDATE documentos SET etapa = 'RESPUESTA' WHERE id = ?";
                            $stmt_padre = $conn->prepare($update_padre);
                            $stmt_padre->bind_param('i', $documento_padre_id);
                            $stmt_padre->execute();
                            
                            // Registrar en seguimiento del documento padre
                            registrarSeguimiento($conn, $documento_padre_id, 'RESPUESTA', $_SESSION['user']['id'], 
                                                "Generada respuesta: $numero_oficio_usuario");
                        }
                        
                        $_SESSION['success'] = "Salida creada correctamente. N°: $numero_oficio_usuario";
                        header("Location: index.php");
                        exit;
                    } else {
                        $error = "Error al crear la salida: " . $stmt->error;
                    }
                } else {
                    $error = "Error al preparar consulta: " . $conn->error;
                }
            }
        }
    }
}

// Función auxiliar para registrar seguimiento
function registrarSeguimiento($conn, $doc_id, $etapa, $usuario_id, $comentarios) {
    $query = "INSERT INTO seguimiento_documentos (documento_id, etapa, usuario_id, comentarios) 
              VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    if ($stmt) {
        $stmt->bind_param('isis', $doc_id, $etapa, $usuario_id, $comentarios);
        return $stmt->execute();
    }
    return false;
}

// Función para formatear el número de oficio para mostrar
function formatearNumeroOficio($row) {
    if (!empty($row['numero_oficio_usuario'])) {
        return $row['numero_oficio_usuario'];
    }
    return $row['numero_oficio'];
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Crear Nueva Salida/Acuse</title>
    <style>
        body { 
            font-family: Arial, sans-serif; 
            margin: 20px; 
            background-color: #f5f5f5; 
        }
        .container { 
            max-width: 800px; 
            margin: 0 auto; 
            background: white; 
            padding: 25px; 
            border-radius: 8px; 
            box-shadow: 0 2px 10px rgba(0,0,0,0.1); 
        }
        .header { 
            background: #28a745; 
            color: white; 
            padding: 20px; 
            border-radius: 8px; 
            margin-bottom: 25px; 
        }
        .form-group { 
            margin-bottom: 20px; 
        }
        label { 
            display: block; 
            margin-bottom: 8px; 
            font-weight: bold; 
            color: #333; 
        }
        input, select, textarea { 
            width: 100%; 
            padding: 12px; 
            border: 1px solid #ddd; 
            border-radius: 6px; 
            box-sizing: border-box; 
            font-size: 14px;
        }
        textarea { 
            height: 120px; 
            resize: vertical; 
        }
        .btn { 
            padding: 12px 25px; 
            background: #28a745; 
            color: white; 
            border: none; 
            border-radius: 6px; 
            cursor: pointer; 
            font-size: 16px; 
            font-weight: 600; 
            transition: background 0.3s;
        }
        .btn:hover {
            background: #218838;
        }
        .btn-cancel { 
            background: #6c757d; 
            margin-left: 10px; 
            text-decoration: none;
            display: inline-block;
            padding: 12px 25px;
            border-radius: 6px;
        }
        .btn-cancel:hover {
            background: #5a6268;
        }
        .alert { 
            padding: 15px; 
            border-radius: 6px; 
            margin: 15px 0; 
        }
        .alert-error { 
            background: #f8d7da; 
            color: #721c24; 
            border: 1px solid #f5c6cb; 
        }
        .alert-info { 
            background: #d1ecf1; 
            color: #0c5460; 
            border: 1px solid #bee5eb; 
        }
        .info-box { 
            background: #e7f3ff; 
            padding: 20px; 
            border-radius: 6px; 
            margin: 20px 0; 
            border-left: 4px solid #007bff; 
        }
        .debug-info {
            background: #fff3cd;
            padding: 10px;
            border-radius: 4px;
            margin: 10px 0;
            font-size: 12px;
            color: #856404;
        }
        .required::after {
            content: " *";
            color: #dc3545;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>📤 Crear Nueva Salida/Acuse</h1>
            <a href="index.php" style="color: white; text-decoration: underline;">← Volver a Salidas</a>
        </div>

        <!-- DEBUG: Información temporal -->
        <div class="debug-info">
            <strong>🔍 DEBUG:</strong> Se encontraron <?= $debug_count ?> oficios para vincular.
            <?php if ($documento_padre_pre_seleccionado): ?>
                | Padre pre-seleccionado: <?= $documento_padre_pre_seleccionado ?>
            <?php endif; ?>
        </div>

        <div class="info-box">
            <strong>💡 ¿Qué es una Salida?</strong><br>
            Una salida puede ser: Acuse de recibo, respuesta a un oficio, nota informativa o cualquier documento generado como respuesta.
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?= $error ?></div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <!-- Vinculación con documento origen -->
            <div class="form-group">
                <label for="documento_padre_id">Vincular a oficio entrante (opcional):</label>
                <select id="documento_padre_id" name="documento_padre_id">
                    <option value="">-- Seleccionar oficio origen --</option>
                    <option value="0">-- Crear salida sin vincular --</option>
                    <?php if ($result_entradas && mysqli_num_rows($result_entradas) > 0): ?>
                        <?php while ($entrada = mysqli_fetch_assoc($result_entradas)): 
                            $numero_mostrar = formatearNumeroOficio($entrada);
                            $selected = ($documento_padre_pre_seleccionado == $entrada['id']) ? 'selected' : '';
                        ?>
                            <option value="<?= $entrada['id'] ?>" <?= $selected ?>>
                                <?= htmlspecialchars($numero_mostrar) ?> - 
                                <?= htmlspecialchars($entrada['remitente']) ?> - 
                                <?= htmlspecialchars(substr($entrada['asunto'], 0, 60)) ?>
                                <?= strlen($entrada['asunto']) > 60 ? '...' : '' ?>
                            </option>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <option value="">No hay oficios entrantes disponibles</option>
                    <?php endif; ?>
                </select>
                <small>Seleccione el oficio al que responde esta salida. Si es un documento nuevo, seleccione "Crear salida sin vincular".</small>
            </div>

            <!-- Información de la salida -->
            <div class="form-group">
                <label for="numero_oficio_usuario" class="required">Número de Oficio *</label>
                <input type="text" id="numero_oficio_usuario" name="numero_oficio_usuario" 
                       placeholder="Ej: ACUSE-2024-001, NOTA-2024-001, CIRCULAR-2024-001" 
                       required
                       style="font-weight: bold;">
            </div>

            <div class="form-group">
                <label for="jud_destino" class="required">Destinatario/JUD Destino *</label>
                <select id="jud_destino" name="jud_destino" required>
                    <option value="">Seleccione un departamento</option>
                    <?php foreach ($departamentos_jud as $jud): ?>
                        <option value="<?= htmlspecialchars($jud) ?>"><?= htmlspecialchars($jud) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="tipo" class="required">Tipo de Documento *</label>
                <select id="tipo" name="tipo" required>
                    <option value="">Seleccione el tipo</option>
                    <option value="OFICIO">Oficio Respuesta</option>
                    <option value="NOTA_INFORMATIVA">Nota Informativa</option>
                    <option value="CONOCIMIENTO">Conocimiento</option>
                    <option value="CIRCULAR">Circular</option>
                </select>
            </div>

            <div class="form-group">
                <label for="asunto" class="required">Asunto *</label>
                <textarea id="asunto" name="asunto" 
                          placeholder="Describa detalladamente el asunto de esta salida..." 
                          required></textarea>
            </div>

            <!-- CAMPO NUEVO: Subir PDF -->
            <div class="form-group">
                <label for="pdf_file">Subir PDF (Opcional):</label>
                <input type="file" id="pdf_file" name="pdf_file" accept=".pdf">
                <small>Puede subir el PDF ahora o después desde la lista de salidas. Máx. 10MB</small>
            </div>

            <div style="text-align: center; margin-top: 30px;">
                <button type="submit" class="btn">💾 Crear Salida</button>
                <a href="index.php" class="btn-cancel">Cancelar</a>
            </div>
        </form>

        <div class="alert alert-info" style="margin-top: 25px;">
            <strong>📝 Proceso después de crear la salida:</strong>
            <ol style="margin: 10px 0; padding-left: 20px;">
                <li>Subir el archivo PDF (si no lo hizo ahora)</li>
                <li>Gestionar el acuse de recibo cuando corresponda</li>
                <li>Finalizar el documento cuando esté completo</li>
            </ol>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        // Auto-seleccionar tipo basado en el número de oficio
        const numeroInput = document.getElementById('numero_oficio_usuario');
        const tipoSelect = document.getElementById('tipo');
        
        numeroInput.addEventListener('input', function() {
            const valor = this.value.toUpperCase();
            
            if (valor.includes('ACUSE') || valor.includes('RESPUESTA') || valor.includes('OFICIO')) {
                tipoSelect.value = 'OFICIO';
            } else if (valor.includes('NOTA')) {
                tipoSelect.value = 'NOTA_INFORMATIVA';
            } else if (valor.includes('CONOCIMIENTO') || valor.includes('BOLETIN')) {
                tipoSelect.value = 'CONOCIMIENTO';
            } else if (valor.includes('CIRCULAR')) {
                tipoSelect.value = 'CIRCULAR';
            }
        });

        // Validar archivo PDF
        const pdfFile = document.getElementById('pdf_file');
        pdfFile.addEventListener('change', function() {
            if (this.files.length > 0) {
                const file = this.files[0];
                const maxSize = 10 * 1024 * 1024; // 10MB
                
                if (file.size > maxSize) {
                    alert('El archivo es demasiado grande. Tamaño máximo: 10MB');
                    this.value = '';
                }
                
                if (file.type !== 'application/pdf') {
                    alert('Solo se permiten archivos PDF');
                    this.value = '';
                }
            }
        });
    });
    </script>
</body>
</html>