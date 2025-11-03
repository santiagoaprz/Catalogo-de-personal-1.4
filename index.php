<?php
// Evitar que la conexión se cierre prematuramente
register_shutdown_function(function() {
    global $conn;
    if (isset($conn)) {
        $conn = null;
    }
});

// Iniciar sesión si no está iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('ROOT_PATH', dirname(__FILE__));

require 'session_config.php';
require 'auth_middleware.php';
requireAuth();
require 'database.php';

if (!$conn) {
    die("Error de conexión: " . mysqli_connect_error());
}

/**
 * Función para generar el menú
 */
function generarMenu() {

    echo '<a href="/SISTEMA_OFICIOS/index.php" class="nav-link">🏠 Inicio</a>';
    echo '<a href="dashboard.php" class="nav-link">📊 Dashboard</a>';
    echo '<a href="busqueda.php" class="nav-link">🔍 Búsqueda</a>';
    echo '<a href="modulos/entradas/index.php" class="nav-link">📥 Entradas</a>';
    echo '<a href="modulos/salidas/index.php" class="nav-link">📤 Salidas/Acuses</a>';
    echo '<a href="modulos/notas_informativas/index.php" class="nav-link">📋 Notas Informativas</a>';
    echo '<a href="modulos/turnos/index.php" class="nav-link">🔄 Turnos</a>';
    echo '<a href="modulos/circulares/index.php" class="nav-link">📢 Circulares</a>';
    echo '<a href="modulos/conocimiento/index.php" class="nav-link">📖 Conocimiento</a>';
    echo '<a href="reportes.php" class="nav-link">🗄️  Reportes</a>';
    echo '<a href="historial.php" class="nav-link">📈 Historial</a>';
    echo '<a href="catalogo.php" class="nav-link">👥 Catálogo</a>';
    
    if ($_SESSION['user']['rol'] === 'SISTEMAS') {
        echo '<a href="admin.php" class="nav-link">💻 Admin</a>';
    }
}

// Obtener el próximo número de oficio desde la secuencia
$numero_oficio = "OF-00001";
$secuencia_query = "SELECT ultimo_numero FROM secuencia_oficios LIMIT 1";
$secuencia_result = mysqli_query($conn, $secuencia_query);
if ($secuencia_result && ($secuencia_row = mysqli_fetch_assoc($secuencia_result))) {
    $proximo_numero = intval($secuencia_row['ultimo_numero']) + 1;
    $numero_oficio = "OF-" . str_pad($proximo_numero, 5, '0', STR_PAD_LEFT);
}

// Captura segura del campo enviado
$numero_oficio_usuario = mysqli_real_escape_string($conn, $_POST['numero_oficio_usuario'] ?? '');

// Obtener parámetros de filtrado
$filtro_tipo = $_GET['tipo'] ?? '';
$filtro_estatus = $_GET['estatus'] ?? '';
$filtro_busqueda = $_GET['busqueda'] ?? '';

// Construir consulta base con filtros
$query = "SELECT 
    d.id,
    d.numero_oficio AS numero_automatico,
    d.numero_oficio_usuario AS numero_manual,
    COALESCE(d.numero_oficio_usuario, d.numero_oficio) AS numero_oficio_mostrar,
    DATE_FORMAT(d.fecha_creacion, '%d/%m/%Y %H:%i') AS fecha_creacion_format,
    DATE_FORMAT(d.fecha_entrega, '%d/%m/%Y') AS fecha_entrega_format,
    IFNULL(cp.nombre, d.remitente) AS remitente,
    cp.numero_empleado,
    COALESCE(d.email_institucional, 'No especificado') AS email_institucional,
    d.jud_destino,
    d.asunto,
    d.tipo,
    d.estatus,
    CONCAT('/SISTEMA_OFICIOS/pdfs/', SUBSTRING_INDEX(d.pdf_url, '/', -1)) AS pdf_url_completo,
    u.username AS registrado_por
FROM documentos d
LEFT JOIN usuarios u ON d.usuario_registra = u.id
LEFT JOIN catalogo_personal cp ON cp.id = d.personal_id
WHERE d.remitente IS NOT NULL";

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
    $where_conditions[] = "(d.remitente LIKE ? OR d.asunto LIKE ? OR d.numero_oficio_usuario LIKE ? OR d.email_institucional LIKE ?)";
    $search_term = "%$filtro_busqueda%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

if (!empty($where_conditions)) {
    $query .= " AND " . implode(" AND ", $where_conditions);
}

$query .= " ORDER BY d.fecha_creacion DESC, d.id DESC LIMIT 200";

// Preparar y ejecutar consulta con manejo de fallback
$result = false;
$stmt = mysqli_prepare($conn, $query);
if ($stmt) {
    if (!empty($params)) {
        $types = str_repeat('s', count($params));
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    if (mysqli_stmt_execute($stmt)) {
        $res = mysqli_stmt_get_result($stmt);
        if ($res !== false) {
            $result = $res;
        } else {
            $result = mysqli_query($conn, $query);
        }
    } else {
        $result = mysqli_query($conn, $query);
    }
} else {
    $result = mysqli_query($conn, $query);
}

if ($result === false) {
    die("Error en la consulta: " . mysqli_error($conn));
}

// Obtener lista de departamentos JUD
$jud_query = "SELECT nombre FROM jud_departamentos WHERE activo = TRUE ORDER BY nombre";
$jud_result = mysqli_query($conn, $jud_query);
$departamentos_jud = [];
if ($jud_result) {
    while ($row = mysqli_fetch_assoc($jud_result)) {
        $departamentos_jud[] = $row['nombre'];
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Control de Oficios - Alcaldía</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --primary-color: #a0bed4;
            --secondary-color: #2ecc71;
            --danger-color: #e74c3c;
            --dark-color: #a0bed4;
            --light-color: #f9f9f9;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
            line-height: 1.6;
            color: #333;
            padding-top: 180px;
        }
        
        .header-container {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            z-index: 1000;
            background-color: white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }
        
        .header {
            background-color: var(--dark-color);
            color: white;
            padding: 15px 0;
        }
        
        .header-content {
            width: 90%;
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .header-text h1 {
            margin: 0;
            font-size: 1.5em;
        }
        
        .header-text p {
            margin: 5px 0 0;
            font-size: 1em;
            font-weight: 500;
        }
        
        .menu {
            background-color: var(--dark-color);
            padding: 10px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .container {
            width: 90%;
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px 0;
        }
        
        .nav-link {
            color: white;
            text-decoration: none;
            font-weight: 600;
            padding: 8px 15px;
            border-radius: 4px;
            transition: background-color 0.3s;
        }
        
        .nav-link:hover {
            background-color: rgba(255, 255, 255, 0.2);
        }
        
        .welcome-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }
        
        .welcome-msg {
            font-size: 1.2em;
            color: var(--dark-color);
        }
        
        .role-badge {
            background-color: var(--danger-color);
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8em;
            font-weight: bold;
        }
        
        .card {
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            padding: 25px;
            margin-bottom: 30px;
        }
        
        .card-title {
            color: var(--dark-color);
            margin-top: 0;
            border-bottom: 2px solid var(--primary-color);
            padding-bottom: 10px;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .form-group {
            margin-bottom: 15px;
            position: relative;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--dark-color);
        }
        
        input, select, textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-family: inherit;
            font-size: 1em;
            box-sizing: border-box;
        }
        
        textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .btn {
            display: inline-block;
            background-color: var(--secondary-color);
            color: white;
            padding: 12px 25px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 1em;
            font-weight: 600;
            transition: background-color 0.3s;
        }
        
        .btn:hover {
            background-color: #27ae60;
        }
        
        .table-container {
            width: 100%;
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 20px;
            table-layout: fixed;
        }
        
        th, td {
            padding: 10px 12px;
            text-align: left;
            border-bottom: 1px solid #ddd;
            vertical-align: top;
            word-wrap: break-word;
        }
        
        th {
            background-color: var(--primary-color);
            color: white;
            font-weight: 600;
            position: sticky;
            top: 0;
        }
        
        tr:hover {
            background-color: #f5f5f5;
        }
        
        /* Estilos para autocompletado */
        .autocomplete-container {
            position: relative;
        }
        
        .autocomplete-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid #ddd;
            border-top: none;
            border-radius: 0 0 4px 4px;
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        
        .autocomplete-result {
            padding: 10px;
            cursor: pointer;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .autocomplete-result:hover {
            background-color: #f5f5f5;
        }
        
        .autocomplete-result:last-child {
            border-bottom: none;
        }
        
        .empleado-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .empleado-nombre {
            font-weight: 600;
            color: #333;
        }
        
        .empleado-detalles {
            font-size: 0.9em;
            color: #666;
        }
        
        .empleado-email {
            color: #007bff;
            font-weight: 500;
        }
        
        .email-field {
            background-color: #f8f9fa;
            border: 1px solid #ced4da;
        }
        
        .search-icon {
            position: absolute;
            right: 10px;
            top: 35px;
            color: #666;
        }
        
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
        
        .estado-filtros {
            margin-top: 10px;
            font-style: italic;
            color: #6c757d;
        }
        
        @media (max-width: 768px) {
            body {
                padding-top: 220px;
            }
            
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .menu {
                flex-direction: column;
                gap: 10px;
            }
            
            .header-content {
                flex-direction: column;
                text-align: center;
                gap: 10px;
            }
            
            table {
                font-size: 0.9em;
            }
            
            th, td {
                padding: 8px 6px;
            }
        }
    </style>
</head>
<body>
   
    
    <!-- Encabezado fijo -->
    <div class="header-container">
        <header class="header">
            <div class="header-content">
                <div class="header-text">
                    <h1>JUD SISTEMAS</h1>
                    <p>4.7 C1-MÓDULO DE INFORMES</p>
                </div>
            </div>
        </header>
        
        <nav class="menu">
            <?php generarMenu(); ?>
        </nav>
    </div>
    
    <!-- Contenido principal -->
    <main class="container">
        <div class="welcome-container">
            <div class="welcome-msg">
                Bienvenido, <strong><?= htmlspecialchars($_SESSION['user']['username'] ?? 'Usuario') ?></strong>
                <span class="role-badge"><?= htmlspecialchars($_SESSION['user']['rol'] ?? '') ?></span>
            </div>
            <a href="dashboard.php" class="btn" style="background-color: var(--primary-color); margin-right: 10px;">📊 Dashboard</a>
            <a href="logout.php" class="btn" style="background-color: var(--danger-color);">Cerrar Sesión</a>
        </div>

        <?php if (in_array($_SESSION['user']['rol'] ?? '', ['SISTEMAS', 'ADMIN', 'CAPTURISTA'])): ?>
        <section class="card" id="nuevo-oficio-section">
            <h2 class="card-title">➕ Nuevo Documento</h2>
            <form action="guardar.php" method="post" enctype="multipart/form-data" id="oficioForm">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="fecha_creacion">Fecha de creación del oficio</label>
                        <input type="date" id="fecha_creacion" name="fecha_creacion" required value="<?= date('Y-m-d') ?>">
                    </div>    
                
                    <div class="form-group">
                        <label for="fecha_entrega">Fecha del sello de Entrega</label>
                        <input type="date" id="fecha_entrega" name="fecha_entrega" required value="<?= date('Y-m-d') ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="numero_oficio_usuario">Número de Oficio:</label>
                        <input type="text" id="numero_oficio_usuario" name="numero_oficio_usuario" required 
                               placeholder="Ej: OF-2024-001">
                    </div>
                    
                    <!-- SISTEMA DE AUTOCOMPLETADO SOLO PARA CORREO -->
                    <div class="form-group">
                        <label for="remitente">Nombre del Remitente *</label>
                        <input type="text" id="remitente" name="remitente" required 
                               placeholder="Escriba el nombre completo del remitente">
                    </div>

                    <div class="form-group">
                        <label for="buscar_correo">Buscar Correo Institucional</label>
                        <div class="autocomplete-container">
                            <input type="text" id="buscar_correo" name="buscar_correo" 
                                   placeholder="Escriba el nombre para buscar correo..." 
                                   autocomplete="off">
                            <i class="fas fa-search search-icon"></i>
                            <div class="autocomplete-results" id="autocomplete-results"></div>
                        </div>
                        <small class="text-muted">Escriba el nombre y seleccione el correo correcto</small>
                    </div>

                    <div class="form-group">
                        <label for="email_institucional">Correo Institucional (se autocompleta)</label>
                        <input type="email" id="email_institucional" name="email_institucional" 
                               class="email-field" readonly required>
                    </div>

                    <div class="form-group">
                        <label for="cargo_remitente">Cargo *</label>
                        <input type="text" id="cargo_remitente" name="cargo_remitente" required 
                               placeholder="Cargo del remitente">
                    </div>
                    
                    <div class="form-group">
                        <label for="depto_remitente">Departamento del Remitente *</label>
                        <input type="text" id="depto_remitente" name="depto_remitente" required 
                               placeholder="Departamento del remitente">
                    </div>
                    
                    <div class="form-group">
                        <label for="dire_fisica">Dirección Física</label>
                        <input type="text" id="dire_fisica" name="dire_fisica" required 
                               placeholder="Ej: Av. Principal #123">
                    </div>

                    <div class="form-group">
                        <label for="jud_destino">Departamento Destinatario</label>
                        <select id="jud_destino" name="jud_destino" required>
                            <option value="">Seleccione un Departamento</option>
                            <?php foreach ($departamentos_jud as $jud): ?>
                                <option value="<?= htmlspecialchars($jud) ?>"><?= htmlspecialchars($jud) ?></option>
                            <?php endforeach; ?>
                            <option value="OTRO">Otro (especificar)</option>
                        </select>
                        <input type="text" id="jud_destino_otro" name="jud_destino_otro" 
                                style="margin-top: 5px; display: none;" placeholder="Especifique el Departamento">
                    </div>
                
                    <div class="form-group">
                        <label for="trabajador_destino">Nombre del Trabajador Destino (Opcional)</label>
                        <input type="text" id="trabajador_destino" name="trabajador_destino" 
                                placeholder="Nombre completo del destinatario específico">
                    </div>
                    
                    <div class="form-group">
                        <label for="asunto">Asunto *</label>
                        <textarea id="asunto" name="asunto" required placeholder="Describa brevemente el asunto del oficio"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="tipo">Tipo de Documento *</label>
                        <select id="tipo" name="tipo" required>
                            <option value="">Seleccione el tipo</option>
                            <option value="OFICIO">Oficio</option>
                            <option value="TURNO">Turno</option>
                            <option value="CIRCULAR">Circular</option>
                            <option value="NOTA_INFORMATIVA">Nota Informativa</option>
                            <option value="CONOCIMIENTO">Conocimiento</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="estatus">Estatus *</label>
                        <select id="estatus" name="estatus" required>
                            <option value="">Seleccione el estatus</option>
                            <option value="SEGUIMIENTO">Seguimiento</option>
                            <option value="ATENDIDO">Atendido</option>
                            <option value="TURNADO">Turnado</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="telefono">Teléfono *</label>
                        <input type="tel" id="telefono" name="telefono" required 
                               placeholder="Número de teléfono">
                    </div>

                    <div class="form-group">
                        <label for="extension">Extensión</label>
                        <input type="text" id="extension" name="extension" 
                               placeholder="Número de extensión (opcional)">
                    </div>
                    
                    <div class="form-group">
                        <label for="pdf_file">Subir PDF *</label>
                        <input type="file" id="pdf_file" name="pdf_file" accept=".pdf" required>
                        <small class="text-muted">Solo se permiten archivos PDF (máx 10 MB)</small>
                    </div>
                </div>
                
                <!-- Campos ocultos -->
                <input type="hidden" id="personal_id" name="personal_id">
                <input type="hidden" id="numero_empleado" name="numero_empleado">
                
                <button type="submit" class="btn">💾 Guardar Documento</button>
            </form>
        </section>
        <?php endif; ?>

        <section class="card">
            <h2 class="card-title">📋 Documentos Registrados</h2>
            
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
                               placeholder="Remitente, asunto, número..." value="<?= htmlspecialchars($filtro_busqueda) ?>">
                    </div>
                    
                    <div class="filtro-group">
                        <button type="submit" class="btn-filtrar">🔍 Aplicar Filtros</button>
                    </div>
                    
                    <div class="filtro-group">
                        <a href="index.php" class="btn-limpiar">🔄 Limpiar Filtros</a>
                    </div>
                </form>
                
                <?php if (!empty($filtro_tipo) || !empty($filtro_estatus) || !empty($filtro_busqueda)): ?>
                <div class="estado-filtros">
                    Filtros aplicados: 
                    <?php
                    $filtros_activos = [];
                    if (!empty($filtro_tipo)) $filtros_activos[] = "Tipo: " . htmlspecialchars($filtro_tipo);
                    if (!empty($filtro_estatus)) $filtros_activos[] = "Estatus: " . htmlspecialchars($filtro_estatus);
                    if (!empty($filtro_busqueda)) $filtros_activos[] = "Búsqueda: \"" . htmlspecialchars($filtro_busqueda) . "\"";
                    echo implode(', ', $filtros_activos);
                    ?>
                </div>
                <?php endif; ?>
            </div>
            
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>N° Oficio</th>   
                            <th>Remitente</th>
                            <th>Correo Institucional</th>
                            <th>Depto Destino</th>
                            <th>Asunto</th>
                            <th>Tipo</th>
                            <th>Estatus</th>
                            <th>PDF</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['numero_oficio_mostrar'] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($row['remitente']) ?></td>
                                <td><?= htmlspecialchars($row['email_institucional']) ?></td>
                                <td><?= htmlspecialchars($row['jud_destino']) ?></td>
                                <td><?= htmlspecialchars($row['asunto']) ?></td>
                                <td>
                                    <span class="tipo-badge" style="background-color: <?= 
                                        $row['tipo'] === 'OFICIO' ? '#3498db' : 
                                        ($row['tipo'] === 'TURNO' ? '#9b59b6' : 
                                        ($row['tipo'] === 'CIRCULAR' ? '#e67e22' : 
                                        ($row['tipo'] === 'NOTA_INFORMATIVA' ? '#2ecc71' : '#95a5a6'))) 
                                    ?>;">
                                        <?= htmlspecialchars($row['tipo']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="estatus-badge" style="background-color: <?= 
                                        $row['estatus'] === 'ATENDIDO' ? '#2ecc71' : 
                                        ($row['estatus'] === 'TURNADO' ? '#3498db' : '#f39c12') 
                                    ?>;">
                                        <?= htmlspecialchars($row['estatus']) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($row['pdf_url_completo'])): ?>
                                        <a href="<?= htmlspecialchars($row['pdf_url_completo']) ?>" 
                                            target="_blank" 
                                            class="action-link"
                                            title="Ver documento PDF">
                                            📄 Ver
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted">No disponible</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (($_SESSION['user']['rol'] ?? '') === 'SISTEMAS'): ?>
                                        <a href="editar.php?id=<?= intval($row['id']) ?>" 
                                            class="action-link"
                                            title="Editar oficio">
                                            ✏️ Editar
                                        </a>
                                        <a href="eliminar.php?id=<?= intval($row['id']) ?>" 
                                            class="action-link delete-link"
                                            title="Eliminar oficio"
                                            onclick="return confirm('¿Estás seguro de eliminar este oficio?')">
                                            🗑️ Eliminar
                                        </a>
                                    <?php else: ?>
                                        <a href="detalle.php?id=<?= intval($row['id']) ?>" 
                                            class="action-link"
                                            title="Ver detalles">
                                            🔍 Ver
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="9" style="text-align: center; padding: 20px;">
                                    No se encontraron documentos con los filtros aplicados.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        // Variables globales
        let empleadosData = [];
        let timeoutId = null;

        // Elementos del DOM
        const buscarCorreoInput = document.getElementById('buscar_correo');
        const emailInput = document.getElementById('email_institucional');
        const remitenteInput = document.getElementById('remitente');
        const autocompleteResults = document.getElementById('autocomplete-results');
        const personalIdHidden = document.getElementById('personal_id');
        const numeroEmpleadoHidden = document.getElementById('numero_empleado');

        // Función para buscar empleados via AJAX
        function buscarEmpleados(termino) {
            if (!termino || termino.length < 2) {
                hideAutocomplete();
                return;
            }

            clearTimeout(timeoutId);
            timeoutId = setTimeout(() => {
                fetch(`buscar_empleados.php?termino=${encodeURIComponent(termino)}`)
                    .then(response => response.json())
                    .then(data => {
                        empleadosData = data;
                        mostrarResultados(data);
                    })
                    .catch(error => {
                        console.error('Error al buscar empleados:', error);
                        hideAutocomplete();
                    });
            }, 300);
        }

        // Función para mostrar resultados del autocompletado
        function mostrarResultados(empleados) {
            if (!empleados || empleados.length === 0) {
                hideAutocomplete();
                return;
            }

            autocompleteResults.innerHTML = '';
            empleados.forEach(empleado => {
                const div = document.createElement('div');
                div.className = 'autocomplete-result';
                div.innerHTML = `
                    <div class="empleado-info">
                        <div>
                            <div class="empleado-nombre">${escapeHtml(empleado.nombre)}</div>
                            <div class="empleado-detalles">
                                ${escapeHtml(empleado.puesto)} - ${escapeHtml(empleado.departamento_jud)}
                            </div>
                        </div>
                        <div class="empleado-email">${escapeHtml(empleado.email_institucional)}</div>
                    </div>
                `;
                
                div.addEventListener('click', () => {
                    seleccionarEmpleado(empleado);
                });
                
                autocompleteResults.appendChild(div);
            });
            
            autocompleteResults.style.display = 'block';
        }

        // Sanitizar texto para insertar en innerHTML
        function escapeHtml(text) {
            if (!text) return '';
            return text.replace(/[&<>"'`=\/]/g, function (s) {
                return ({
                    '&': '&amp;',
                    '<': '&lt;',
                    '>': '&gt;',
                    '"': '&quot;',
                    "'": '&#39;',
                    '`': '&#96;',
                    '=': '&#61;',
                    '/': '&#47;'
                })[s];
            });
        }

        // Función para seleccionar un empleado
        function seleccionarEmpleado(empleado) {
            emailInput.value = empleado.email_institucional || '';
            personalIdHidden.value = empleado.id || '';
            numeroEmpleadoHidden.value = empleado.numero_empleado || '';
            
            // Si el campo remitente está vacío, llenarlo con el nombre
            if (!remitenteInput.value.trim()) {
                remitenteInput.value = empleado.nombre || '';
            }
            
            hideAutocomplete();
            buscarCorreoInput.value = ''; // Limpiar campo de búsqueda
        }

        // Función para ocultar el autocompletado
        function hideAutocomplete() {
            autocompleteResults.style.display = 'none';
        }

        // Event listeners para el campo de búsqueda de correo
        if (buscarCorreoInput) {
            buscarCorreoInput.addEventListener('input', function() {
                buscarEmpleados(this.value.trim());
            });

            buscarCorreoInput.addEventListener('focus', function() {
                if (this.value.trim().length >= 2 && empleadosData.length > 0) {
                    mostrarResultados(empleadosData);
                }
            });

            // Ocultar autocompletado al hacer clic fuera
            document.addEventListener('click', function(e) {
                if (!e.target.closest('.autocomplete-container')) {
                    hideAutocomplete();
                }
            });
        }

        // Mostrar campo "Otro" cuando se seleccione esa opción
        const judDestinoElem = document.getElementById('jud_destino');
        if (judDestinoElem) {
            judDestinoElem.addEventListener('change', function () {
                const otroField = document.getElementById('jud_destino_otro');
                if (otroField) {
                    otroField.style.display = this.value === 'OTRO' ? 'block' : 'none';
                    if (this.value !== 'OTRO') otroField.value = '';
                }
            });
        }

        // Validación del formulario
        const oficioForm = document.getElementById('oficioForm');
        if (oficioForm) {
            oficioForm.addEventListener('submit', function (e) {
                const requiredFields = this.querySelectorAll('[required]');
                for (let field of requiredFields) {
                    // Para inputs tipo file, check de files
                    if (field.type === 'file') {
                        if (field.files.length === 0) {
                            alert(`El campo "${field.previousElementSibling ? field.previousElementSibling.textContent : field.name}" es obligatorio.`);
                            field.focus();
                            e.preventDefault();
                            return false;
                        }
                    } else {
                        if (!field.value || !field.value.toString().trim()) {
                            const label = field.labels && field.labels[0] ? field.labels[0].textContent : field.name;
                            alert(`El campo "${label}" es obligatorio.`);
                            field.focus();
                            e.preventDefault();
                            return false;
                        }
                    }
                }

                // Validar que se haya seleccionado un correo
                if (!emailInput.value.trim()) {
                    alert('Debe buscar y seleccionar un correo institucional');
                    buscarCorreoInput.focus();
                    e.preventDefault();
                    return false;
                }

                // Validar formato del correo (dominio tlalpan.cdmx.gob.mx)
                if (!emailInput.value.match(/@tlalpan\.cdmx\.gob\.mx$/i)) {
                    alert('El correo debe ser del dominio @tlalpan.cdmx.gob.mx');
                    emailInput.focus();
                    e.preventDefault();
                    return false;
                }

                // Validar archivo PDF y tamaño (máx 10 MB)
                const pdfFile = document.getElementById('pdf_file');
                if (pdfFile && pdfFile.files.length > 0) {
                    const file = pdfFile.files[0];
                    // Validar tipo (la propiedad file.type no siempre es confiable en todos los navegadores)
                    const name = (file.name || '').toLowerCase();
                    if (file.type !== 'application/pdf' && !name.endsWith('.pdf')) {
                        alert('Solo se permiten archivos PDF');
                        pdfFile.focus();
                        e.preventDefault();
                        return false;
                    }
                    const maxSize = 10 * 1024 * 1024; // 10 MB
                    if (file.size > maxSize) {
                        alert('El archivo es demasiado grande. Tamaño máximo 10 MB.');
                        pdfFile.focus();
                        e.preventDefault();
                        return false;
                    }
                } else {
                    alert('Debe adjuntar un archivo PDF.');
                    e.preventDefault();
                    return false;
                }

                // Si todo está bien, permitir envío (el servidor debe validar también)
                return true;
            });
        }
    });
    </script>
</body>
</html>
