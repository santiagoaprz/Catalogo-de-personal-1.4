<?php
// Activar reporte de errores
error_reporting(E_ALL);
ini_set('display_errors', 1);

require 'session_config.php';
require 'funciones.php';
require 'database.php';

if (!$conn) {
    die(json_encode(['error' => "Error de conexión: " . mysqli_connect_error()]));
}

// Iniciar transacción
mysqli_begin_transaction($conn);

try {
    // Validar campos requeridos
    $required_fields = [
        'fecha_creacion', 'fecha_entrega', 'numero_oficio_usuario',
        'personal_id', 'cargo_remitente', 'depto_remitente',
        'asunto', 'tipo', 'estatus', 'telefono', 'jud_destino'
    ];

    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            throw new Exception("El campo $field es requerido");
        }
    }

    // Validar ID de remitente
    $personal_id = (int)$_POST['personal_id'];
    if ($personal_id <= 0) {
        throw new Exception("Debe seleccionar un remitente válido");
    }

    // Obtener datos del empleado
    $query_empleado = "SELECT * FROM catalogo_personal WHERE id = $personal_id";
    $result_empleado = mysqli_query($conn, $query_empleado);
    $empleado = mysqli_fetch_assoc($result_empleado);
    if (!$empleado) {
        throw new Exception("Empleado no encontrado en el catálogo");
    }

    $email = $empleado['email_institucional'];
    $numero_empleado = $empleado['numero_empleado'];

    // Validar dominio del correo
    if (!preg_match('/@tlalpan\.cdmx\.gob\.mx$/i', $email)) {
        throw new Exception("El correo debe ser del dominio @tlalpan.cdmx.gob.mx");
    }

    // 1. Procesar PDF
    $upload_dir = $_SERVER['DOCUMENT_ROOT'] . '/SISTEMA_OFICIOS/pdfs/';
    if (!file_exists($upload_dir)) mkdir($upload_dir, 0755, true);
    if (!is_writable($upload_dir)) throw new Exception("El directorio de uploads no tiene permisos de escritura");

    $pdf_nombre = 'doc_' . time() . '_' . bin2hex(random_bytes(4)) . '.pdf';
    $pdf_destino = $upload_dir . $pdf_nombre;

    if (!move_uploaded_file($_FILES['pdf_file']['tmp_name'], $pdf_destino)) {
        throw new Exception("Error al subir el PDF");
    }

    // 2. Obtener próximo número de oficio
    $secuencia = mysqli_query($conn, "SELECT ultimo_numero FROM secuencia_oficios LIMIT 1 FOR UPDATE");
    $row = mysqli_fetch_assoc($secuencia);
    $proximo_numero = $row['ultimo_numero'] + 1;
    $numero_oficio = "OF-" . str_pad($proximo_numero, 5, '0', STR_PAD_LEFT);

    // 3. Insertar documento
    $query_documento = "INSERT INTO documentos (
        fecha_creacion, fecha_entrega, numero_oficio, numero_oficio_usuario,
        remitente, cargo_remitente, depto_remitente, telefono, extension,
        asunto, tipo, estatus, pdf_url, jud_destino,
        email_institucional, dire_fisica, usuario_registra, personal_id
    ) VALUES (
        NOW(), '" . mysqli_real_escape_string($conn, $_POST['fecha_entrega']) . "',
        '$numero_oficio', '" . mysqli_real_escape_string($conn, $_POST['numero_oficio_usuario']) . "',
        '" . mysqli_real_escape_string($conn, $_POST['remitente']) . "',
        '" . mysqli_real_escape_string($conn, $_POST['cargo_remitente']) . "',
        '" . mysqli_real_escape_string($conn, $_POST['depto_remitente']) . "',
        '" . mysqli_real_escape_string($conn, $_POST['telefono']) . "',
        '" . mysqli_real_escape_string($conn, $_POST['extension'] ?? '')."',
        '" . mysqli_real_escape_string($conn, $_POST['asunto']) . "',
        '" . mysqli_real_escape_string($conn, $_POST['tipo']) . "',
        '" . mysqli_real_escape_string($conn, $_POST['estatus']) . "',
        '" . mysqli_real_escape_string($conn, $pdf_destino) . "',
        '" . mysqli_real_escape_string($conn, $_POST['jud_destino']) . "',
        '$email',
        '" . mysqli_real_escape_string($conn, $_POST['dire_fisica'] ?? '') . "',
        " . (int)$_SESSION['user']['id'] . ",
        $personal_id
    )";

    if (!mysqli_query($conn, $query_documento)) {
        throw new Exception("Error al insertar documento: " . mysqli_error($conn));
    }

    $documento_id = mysqli_insert_id($conn);
    logAction("Documento insertado correctamente con ID: $documento_id", $_POST);

    // 4. Registrar historial departamental
    $depto_anterior = $empleado['departamento_jud'];
    $query_historial = "INSERT INTO historial_departamentos (
        personal_id, numero_empleado, departamento_anterior, departamento_nuevo, 
        fecha_cambio, usuario_registra, documento_id, numero_oficio_usuario, email_institucional
    ) VALUES (
        $personal_id,
        " . (!empty($numero_empleado) ? "'$numero_empleado'" : "NULL") . ",
        " . (!empty($depto_anterior) ? "'$depto_anterior'" : "NULL") . ",
        '" . mysqli_real_escape_string($conn, $_POST['depto_remitente']) . "',
        NOW(),
        " . (int)$_SESSION['user']['id'] . ",
        $documento_id,
        '" . mysqli_real_escape_string($conn, $_POST['numero_oficio_usuario']) . "',
        '$email'
    )";

    if (!mysqli_query($conn, $query_historial)) {
        throw new Exception("Error al registrar historial departamental: " . mysqli_error($conn));
    }

    // 5. Actualizar secuencia
    mysqli_query($conn, "UPDATE secuencia_oficios SET ultimo_numero = $proximo_numero");

    // Confirmar transacción
    mysqli_commit($conn);

    $_SESSION['success'] = "Documento guardado correctamente!";
    header("Location: index.php");
    exit;

} catch (Exception $e) {
    mysqli_rollback($conn);

    // Eliminar PDF si existe
    if (isset($pdf_destino) && file_exists($pdf_destino)) unlink($pdf_destino);

    // Registrar error detallado
    error_log("Error en guardar.php: " . $e->getMessage());
    error_log("Datos: " . print_r($_POST, true));

    $_SESSION['error'] = "Error al guardar: " . $e->getMessage();
    header("Location: index.php");
    exit;
}

// Función de log
function logAction($message, $data = []) {
    $log = date('[Y-m-d H:i:s] ') . $message . PHP_EOL;
    if (!empty($data)) {
        $log .= "Datos: " . print_r($data, true) . PHP_EOL;
    }
    file_put_contents(__DIR__.'/action.log', $log, FILE_APPEND);
}


