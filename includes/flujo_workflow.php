<?php
// includes/flujo_workflow.php - VERSIÓN CORREGIDA

function marcarComoRecibido($conn, $documento_id, $usuario_id, $comentarios = '') {
    $fecha_actual = date('d/m/Y H:i:s');
    
    // Usar la función que ya existe en database.php
    $nombre_usuario = obtenerNombreUsuario($usuario_id);
    
    $sello = "Recibido por: $nombre_usuario - $fecha_actual";
    
    // Actualizar documento
    $query = "UPDATE documentos SET 
              fecha_recepcion = CURDATE(), 
              usuario_recibe = ?, 
              sello_recibido = ?,
              etapa = 'RECIBIDO'
              WHERE id = ?";
    
    $stmt = $conn->prepare($query);
    $stmt->bind_param('isi', $usuario_id, $sello, $documento_id);
    
    if ($stmt->execute()) {
        // Registrar en seguimiento
        registrarSeguimiento($conn, $documento_id, 'RECIBIDO', $usuario_id, $comentarios);
        return true;
    }
    return false;
}

function registrarSeguimiento($conn, $documento_id, $etapa, $usuario_id, $comentarios = '') {
    $query = "INSERT INTO seguimiento_documentos (documento_id, etapa, usuario_id, comentarios) 
              VALUES (?, ?, ?, ?)";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('isis', $documento_id, $etapa, $usuario_id, $comentarios);
    return $stmt->execute();
}

function obtenerSeguimientoDocumento($conn, $documento_id) {
    $query = "SELECT s.*, u.nombre_completo 
              FROM seguimiento_documentos s 
              LEFT JOIN usuarios u ON s.usuario_id = u.id 
              WHERE s.documento_id = ? 
              ORDER BY s.fecha DESC";
    $stmt = $conn->prepare($query);
    $stmt->bind_param('i', $documento_id);
    $stmt->execute();
    return $stmt->get_result();
}