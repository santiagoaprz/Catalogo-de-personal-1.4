<?php
function obtenerFiltrosActivos() {
    return [
        'tipo' => $_GET['tipo'] ?? '',
        'estatus' => $_GET['estatus'] ?? '',
        'busqueda' => $_GET['busqueda'] ?? ''
    ];
}

function aplicarFiltrosConsulta($query_base) {
    $filtros = obtenerFiltrosActivos();
    $where_conditions = [];
    $params = [];
    
    if (!empty($filtros['tipo'])) {
        $where_conditions[] = "d.tipo = ?";
        $params[] = $filtros['tipo'];
    }
    
    if (!empty($filtros['estatus'])) {
        $where_conditions[] = "d.estatus = ?";
        $params[] = $filtros['estatus'];
    }
    
    if (!empty($filtros['busqueda'])) {
        $where_conditions[] = "(d.remitente LIKE ? OR d.asunto LIKE ? OR d.numero_oficio_usuario LIKE ? OR d.email_institucional LIKE ?)";
        $search_term = "%{$filtros['busqueda']}%";
        array_push($params, $search_term, $search_term, $search_term, $search_term);
    }
    
    if (!empty($where_conditions)) {
        $query_base .= " AND " . implode(" AND ", $where_conditions);
    }
    
    return ['query' => $query_base, 'params' => $params];
}