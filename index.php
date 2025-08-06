<?php
/**
 * CRUD Completo de Películas de Princesas
 * * Características:
 * - Conexión a base de datos Merelyn, tabla Verenice
 * - Tema rosa/princesas con fondo rosa
 * - Soporte para imágenes de películas (corregido: se pueden agregar links de imagen de cualquier formato o subir archivo)
 * - Reproductor de YouTube integrado (corregido)
 * - Barra de búsqueda
 * - Operaciones CRUD completas
 * - Diseño responsive
 */

// =============================================
// CONFIGURACIÓN Y CONEXIÓN A LA BASE DE DATOS
// =============================================

// Configuración de la base de datos
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'merelyn');
define('DB_TABLE', 'verenice');

// Configuración para imágenes
define('IMG_DIR', 'imagenes/'); // Directorio para guardar imágenes subidas localmente
define('MAX_IMG_SIZE', 5 * 1024 * 1024); // 5MB (aumentado para mayor flexibilidad)

// Crear directorio de imágenes si no existe
if (!file_exists(IMG_DIR)) {
    if (!mkdir(IMG_DIR, 0755, true)) {
        die("Error: No se pudo crear el directorio de imágenes en " . IMG_DIR);
    }
}

// Establecer conexión
try {
    $conexion = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conexion->connect_error) {
        throw new Exception("Error de conexión: " . $conexion->connect_error);
    }
    
    $conexion->set_charset("utf8mb4");
    
    // Verificar si la tabla tiene columna de imagen y url_imagen, y video_url
    $result = $conexion->query("SHOW COLUMNS FROM ".DB_TABLE." LIKE 'imagen'");
    if ($result->num_rows == 0) {
        $conexion->query("ALTER TABLE ".DB_TABLE." ADD COLUMN imagen VARCHAR(255) AFTER descripcion");
    }
    $result = $conexion->query("SHOW COLUMNS FROM ".DB_TABLE." LIKE 'url_imagen'");
    if ($result->num_rows == 0) {
        // Agregamos una nueva columna para guardar la URL de la imagen externa
        $conexion->query("ALTER TABLE ".DB_TABLE." ADD COLUMN url_imagen VARCHAR(500) AFTER imagen");
    }
    // Aseguramos que la columna de descripción pueda ser más larga para URLs de YouTube
    $result = $conexion->query("SHOW COLUMNS FROM ".DB_TABLE." LIKE 'descripcion'");
    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        if (strpos($row['Type'], 'varchar') !== false && (int)filter_var($row['Type'], FILTER_SANITIZE_NUMBER_INT) < 500) {
            $conexion->query("ALTER TABLE ".DB_TABLE." MODIFY COLUMN descripcion VARCHAR(500)");
        } elseif (strpos($row['Type'], 'text') === false) {
             $conexion->query("ALTER TABLE ".DB_TABLE." MODIFY COLUMN descripcion VARCHAR(500)");
        }
    } else {
         $conexion->query("ALTER TABLE ".DB_TABLE." ADD COLUMN descripcion VARCHAR(500)");
    }

} catch (Exception $e) {
    die("Error crítico: " . $e->getMessage());
}

// =============================================
// FUNCIONES AUXILIARES (CORREGIDAS)
// =============================================

/**
 * Extrae el ID de un video de YouTube desde una URL
 */
function obtenerIdYouTube($url) {
    if (empty($url)) return '';
    
    $patrones = [
        '/^(?:https?:\/\/)?(?:www\.)?(?:m\.)?(?:youtube\.com|youtu\.be)\/(?:watch\?v=|embed\/|v\/|)([\w-]{11})(?:\S+)?$/i', // Más robusto para varias URLs de YouTube
        '/^([\w-]{11})$/' // Para IDs directos de 11 caracteres
    ];
    
    foreach ($patrones as $patron) {
        if (preg_match($patron, $url, $matches)) {
            return $matches[1];
        }
    }
    return '';
}

/**
 * Genera un color rosa aleatorio para las tarjetas
 */
function generarColorRosa() {
    $rosas = [
        '#ffb6c1', '#ff69b4', '#ff1493', '#db7093', '#ffc0cb',
        '#ff82ab', '#ff34b3', '#ee1289', '#ff6eb4', '#ff3e96'
    ];
    return $rosas[array_rand($rosas)];
}

/**
 * Sanitiza y valida datos de entrada
 */
function limpiarInput($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Sube una imagen al servidor y devuelve el nombre del archivo.
 * Si se recibe una URL, la devuelve directamente.
 */
function manejarImagen($file_upload, $url_input) {
    // Si se proporcionó una URL en el campo, priorizar esa
    if (!empty($url_input)) {
        // Simple validación de URL (podría ser más robusta)
        if (filter_var($url_input, FILTER_VALIDATE_URL)) {
            return ['type' => 'url', 'value' => $url_input];
        } else {
            throw new Exception("La URL de la imagen no es válida.");
        }
    }

    // Si se subió un archivo
    if (isset($file_upload['error']) && $file_upload['error'] === UPLOAD_ERR_OK) {
        if ($file_upload['size'] > MAX_IMG_SIZE) {
            throw new Exception("El archivo de imagen es demasiado grande (máx. " . (MAX_IMG_SIZE / (1024 * 1024)) . "MB).");
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file_upload['tmp_name']);
        
        $allowedTypes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp']; // Agregamos webp
        if (!in_array($mime, $allowedTypes)) {
            throw new Exception("Tipo de archivo no permitido. Solo se permiten JPG, PNG, GIF, WEBP.");
        }

        $extension = pathinfo($file_upload['name'], PATHINFO_EXTENSION);
        $nombreUnico = uniqid('img_') . '.' . strtolower($extension);
        $destino = IMG_DIR . $nombreUnico;
        
        if (move_uploaded_file($file_upload['tmp_name'], $destino)) {
            return ['type' => 'local', 'value' => $nombreUnico];
        } else {
            throw new Exception("Error al mover el archivo de imagen subido.");
        }
    }
    
    return ['type' => 'none', 'value' => null];
}


// =============================================
// LÓGICA PRINCIPAL (CRUD) - CORREGIDA
// =============================================

$accion = isset($_GET['accion']) ? $_GET['accion'] : 'listar';
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$mensaje = '';
$error = '';

// Procesar formularios
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'];
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0; // Asegurarse de tener el ID al editar
    
    try {
        // Sanitizar datos
        $titulo = limpiarInput($_POST['titulo']);
        $director = limpiarInput($_POST['director']);
        $anio = intval($_POST['anio']);
        $genero = limpiarInput($_POST['genero']);
        $video_url = limpiarInput($_POST['video_url']); // Cambiado de 'descripcion' a 'video_url'
        $url_imagen_input = isset($_POST['url_imagen']) ? limpiarInput($_POST['url_imagen']) : '';

        // Validar campos obligatorios
        if (empty($titulo)) {
            throw new Exception("El título es obligatorio.");
        }

        $imagen_resultado = ['type' => 'none', 'value' => null];
        try {
            $imagen_resultado = manejarImagen($_FILES['imagen'], $url_imagen_input);
        } catch (Exception $e) {
            $error = $e->getMessage(); // Capturar el error de imagen pero permitir continuar con otros campos si es edición
        }

        $imagen_local = null;
        $imagen_url = null;

        if ($imagen_resultado['type'] === 'local') {
            $imagen_local = $imagen_resultado['value'];
        } elseif ($imagen_resultado['type'] === 'url') {
            $imagen_url = $imagen_resultado['value'];
        }
        
        if ($accion === 'crear') {
            // Crear nueva película
            $sql = "INSERT INTO " . DB_TABLE . " (titulo, director, año, genero, descripcion, imagen, url_imagen) VALUES (?, ?, ?, ?, ?, ?, ?)";
            $stmt = $conexion->prepare($sql);
            $stmt->bind_param("ssissss", $titulo, $director, $anio, $genero, $video_url, $imagen_local, $imagen_url);
            
            if ($stmt->execute()) {
                header("Location: ?exito=1");
                exit();
            } else {
                throw new Exception("Error al crear la película: " . $stmt->error);
            }
            
        } elseif ($accion === 'editar' && $id > 0) {
            // Obtener información actual de la película para manejar la imagen existente
            $sql = "SELECT imagen, url_imagen FROM " . DB_TABLE . " WHERE id = ?";
            $stmt_select = $conexion->prepare($sql);
            $stmt_select->bind_param("i", $id);
            $stmt_select->execute();
            $result_select = $stmt_select->get_result();
            $peliculaActual = $result_select->fetch_assoc();
            
            $imagenActualLocal = $peliculaActual['imagen'];
            $imagenActualUrl = $peliculaActual['url_imagen'];

            // Determinar qué tipo de imagen se guardará
            if ($imagen_resultado['type'] === 'local') {
                // Se subió una nueva imagen local, eliminar la anterior si existe
                if ($imagenActualLocal && file_exists(IMG_DIR . $imagenActualLocal)) {
                    unlink(IMG_DIR . $imagenActualLocal);
                }
                $imagen_local = $imagen_resultado['value'];
                $imagen_url = null; // Si hay imagen local, no hay URL externa
            } elseif ($imagen_resultado['type'] === 'url') {
                // Se proporcionó una nueva URL, eliminar la imagen local anterior
                if ($imagenActualLocal && file_exists(IMG_DIR . $imagenActualLocal)) {
                    unlink(IMG_DIR . $imagenActualLocal);
                }
                $imagen_local = null; // Si hay URL externa, no hay imagen local
                $imagen_url = $imagen_resultado['value'];
            } else {
                // No se subió archivo ni se dio URL nueva, mantener las existentes
                $imagen_local = $imagenActualLocal;
                $imagen_url = $imagenActualUrl;
            }

            // Actualizar película existente
            $sql = "UPDATE " . DB_TABLE . " SET 
                        titulo = ?, 
                        director = ?, 
                        año = ?, 
                        genero = ?, 
                        descripcion = ?, 
                        imagen = ?,
                        url_imagen = ?
                        WHERE id = ?";
            $stmt = $conexion->prepare($sql);
            $stmt->bind_param("ssissssi", $titulo, $director, $anio, $genero, $video_url, $imagen_local, $imagen_url, $id);
            
            if ($stmt->execute()) {
                header("Location: ?exito=2");
                exit();
            } else {
                throw new Exception("Error al actualizar la película: " . $stmt->error);
            }
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Procesar eliminación
if ($accion === 'eliminar' && $id > 0) {
    try {
        // Obtener información de la película para eliminar su imagen local si existe
        $sql = "SELECT imagen FROM " . DB_TABLE . " WHERE id = ?";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $pelicula = $result->fetch_assoc();
            
            // Eliminar la imagen local si existe
            if ($pelicula['imagen'] && file_exists(IMG_DIR . $pelicula['imagen'])) {
                if (!unlink(IMG_DIR . $pelicula['imagen'])) {
                    // No es un error crítico si no se puede borrar el archivo, se puede loguear.
                    // throw new Exception("Error al eliminar el archivo de imagen local."); 
                }
            }
            
            // Eliminar el registro de la base de datos
            $sql = "DELETE FROM " . DB_TABLE . " WHERE id = ?";
            $stmt = $conexion->prepare($sql);
            $stmt->bind_param("i", $id);
            
            if ($stmt->execute()) {
                header("Location: ?exito=3");
                exit();
            } else {
                throw new Exception("Error al eliminar la película: " . $stmt->error);
            }
        } else {
            throw new Exception("Película no encontrada.");
        }
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Obtener datos para edición
if ($accion === 'editar' && $id > 0) {
    $sql = "SELECT * FROM " . DB_TABLE . " WHERE id = ?";
    $stmt = $conexion->prepare($sql);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $pelicula = $result->fetch_assoc();
    } else {
        header("Location: ?");
        exit();
    }
}

// =============================================
// VISTA (HTML) - CORREGIDA
// =============================================
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Princesa Merelyn</title>
    <style>
        /* Estilos CSS integrados con fondo rosa */
        :root {
            --rosa-principal: #ff69b4;
            --rosa-claro: #ffb6c1;
            --rosa-oscuro: #db7093;
            --rosa-suave: #ffc0cb;
            --rosa-fondo: #fff0f5;
            --blanco: #ffffff;
            --gris-claro: #f8f9fa;
            --gris-medio: #e9ecef;
            --gris-oscuro: #495057;
            --negro: #212529;
            --sombra: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: var(--rosa-fondo);
            color: #333;
            line-height: 1.6;
            background-image: url('data:image/svg+xml;utf8,<svg width="100" height="100" viewBox="0 0 100 100" xmlns="http://www.w3.org/2000/svg"><path fill="%23ffb6c1" fill-opacity="0.2" d="M30,10 Q50,5 70,10 Q95,20 90,40 Q85,60 70,70 Q50,95 30,70 Q15,60 10,40 Q5,20 30,10 Z" /></svg>');
            background-size: 200px;
            padding: 20px;
        }
        
        .container {
            max-width: 1200px;
            margin: 0 auto;
            background-color: rgba(255, 255, 255, 0.9);
            border-radius: 15px;
            box-shadow: var(--sombra);
            overflow: hidden;
        }
        
        /* Encabezado */
        .header {
            background: linear-gradient(135deg, var(--rosa-principal), var(--rosa-oscuro));
            color: var(--blanco);
            padding: 30px;
            text-align: center;
            position: relative;
        }
        
        .header h1 {
            font-size: 2.5rem;
            margin-bottom: 10px;
            text-shadow: 2px 2px 4px rgba(0, 0, 0, 0.2);
        }
        
        /* Barra de búsqueda */
        .search-box {
            display: flex;
            background: var(--blanco);
            border-radius: 50px;
            overflow: hidden;
            box-shadow: var(--sombra);
            margin: 20px;
            max-width: 600px;
            flex-grow: 1; /* Permite que la barra crezca */
        }
        
        .search-box form {
            display: flex;
            width: 100%;
        }

        .search-box input {
            flex-grow: 1;
            padding: 12px 20px;
            border: none;
            font-size: 1rem;
            outline: none;
        }
        
        .search-btn {
            background: var(--rosa-principal);
            color: var(--blanco);
            border: none;
            padding: 0 20px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .search-btn:hover {
            background: var(--rosa-oscuro);
        }
        
        /* Botones */
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 10px 20px;
            border-radius: 50px;
            text-decoration: none;
            font-weight: 600;
            transition: all 0.3s;
            margin: 10px;
            box-shadow: var(--sombra);
            border: none;
            cursor: pointer;
            font-size: 1rem;
        }
        
        .btn-add {
            background: var(--rosa-principal);
            color: var(--blanco);
        }
        
        .btn-add:hover {
            background: var(--rosa-oscuro);
            transform: translateY(-2px);
        }
        
        .btn-save {
            background: #28a745;
            color: var(--blanco);
        }
        
        .btn-save:hover {
            background: #218838;
            transform: translateY(-2px);
        }
        
        .btn-cancel {
            background: #dc3545;
            color: var(--blanco);
        }
        
        .btn-cancel:hover {
            background: #c82333;
            transform: translateY(-2px);
        }
        
        .btn-trailer {
            background: #ff0000;
            color: var(--blanco);
            padding: 8px 15px;
            border-radius: 5px;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-top: 10px;
        }
        
        .btn-trailer:hover {
            background: #cc0000;
            transform: translateY(-2px);
        }
        
        /* Contenedor de películas */
        .movies-container {
            padding: 20px;
        }
        
        .movies-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
            padding: 20px;
        }
        
        /* Tarjeta de película */
        .movie-card {
            background: var(--blanco);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: var(--sombra);
            transition: all 0.3s;
            display: flex;
            flex-direction: column;
        }
        
        .movie-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.15);
        }
        
        .movie-image-container {
            height: 300px;
            overflow: hidden;
            position: relative;
            background-color: var(--rosa-claro);
            display: flex; /* Para centrar el icono */
            align-items: center; /* Para centrar el icono */
            justify-content: center; /* Para centrar el icono */
        }
        
        .movie-image {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s;
        }
        
        .movie-card:hover .movie-image {
            transform: scale(1.05);
        }
        
        .movie-header {
            padding: 15px;
            background-color: var(--rosa-claro);
            color: var(--blanco);
        }
        
        .movie-header h3 {
            font-size: 1.3rem;
            margin-bottom: 5px;
        }
        
        .movie-body {
            padding: 15px;
            flex-grow: 1; /* Permite que el body ocupe el espacio restante */
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        
        .movie-body p {
            margin-bottom: 10px;
            font-size: 0.95rem;
        }
        
        .movie-body i {
            color: var(--rosa-principal);
            width: 20px;
            text-align: center;
            margin-right: 5px;
        }
        
        .movie-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 10px 15px;
            background: var(--gris-claro);
        }
        
        /* Formularios */
        .form-container {
            background: var(--blanco);
            border-radius: 15px;
            padding: 30px;
            margin: 20px auto; /* Centrar el formulario */
            box-shadow: var(--sombra);
            max-width: 800px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--rosa-principal);
        }
        
        .form-group input[type="text"],
        .form-group input[type="number"],
        .form-group textarea,
        .form-group input[type="file"] { /* Aplicar estilos a input[type="file"] */
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--gris-medio);
            border-radius: 8px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .form-group input:focus,
        .form-group textarea:focus {
            border-color: var(--rosa-principal);
            outline: none;
            box-shadow: 0 0 0 3px rgba(255, 105, 180, 0.2);
        }
        
        /* Imagen actual en formulario de edición */
        .current-image-container {
            margin: 15px 0;
            text-align: center; /* Centrar imagen */
        }
        
        .current-image {
            max-width: 100%;
            max-height: 200px;
            display: inline-block; /* Para centrar */
            border: 2px solid var(--rosa-claro);
            border-radius: 8px;
            margin-top: 10px;
            object-fit: contain;
        }
        
        /* Mensajes */
        .alert {
            padding: 15px;
            margin: 20px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .error {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        
        .success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }
        
        /* Modal de YouTube */
        .modal {
            display: none; /* Hidden by default */
            position: fixed; /* Stay in place */
            z-index: 1000; /* Sit on top */
            left: 0;
            top: 0;
            width: 100%; /* Full width */
            height: 100%; /* Full height */
            overflow: auto; /* Enable scroll if needed */
            background-color: rgba(0,0,0,0.8); /* Black w/ opacity */
            align-items: center;
            justify-content: center;
        }
        
        .modal-content {
            background-color: var(--blanco);
            margin: auto;
            padding: 20px;
            border-radius: 10px;
            width: 90%;
            max-width: 900px;
            position: relative;
            box-shadow: 0 5px 15px rgba(0,0,0,0.3);
        }
        
        .close-modal {
            color: var(--rosa-principal);
            font-size: 30px;
            font-weight: bold;
            position: absolute;
            top: 10px;
            right: 20px;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .close-modal:hover,
        .close-modal:focus {
            color: var(--rosa-oscuro);
            text-decoration: none;
            transform: rotate(90deg);
        }
        
        .video-container {
            position: relative;
            padding-bottom: 56.25%; /* 16:9 Aspect Ratio */
            height: 0;
            overflow: hidden;
            max-width: 100%;
            background: #000;
        }
        
        .video-container iframe {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .movies-grid {
                grid-template-columns: 1fr;
            }
            
            .search-box {
                flex-direction: column;
            }

            .search-box input, .search-btn {
                width: 100%;
            }

            .search-btn {
                border-radius: 0 0 50px 50px;
                padding: 12px 20px;
            }

            .search-box form {
                flex-direction: column;
            }

            .btn {
                width: calc(100% - 20px); /* Ajuste para el margen */
            }

            .form-container {
                margin: 20px 10px;
                padding: 20px;
            }

            .header h1 {
                font-size: 2rem;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1><i class="fas fa-crown"></i> Colección de películas para mi amorcito</h1>
            <p>Te amo amor de mi vida</p>
            <p>Merelyn Verenice</p>
        </header>

        <?php if ($error): ?>
            <div class="alert error">
                <i class="fas fa-exclamation-circle"></i> <?= $error ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_GET['exito'])): ?>
            <div class="alert success">
                <i class="fas fa-check-circle"></i>
                <?php
                switch($_GET['exito']) {
                    case '1': echo 'Película creada exitosamente'; break;
                    case '2': echo 'Película actualizada exitosamente'; break;
                    case '3': echo 'Película eliminada exitosamente'; break;
                }
                ?>
            </div>
        <?php endif; ?>

        <?php if ($accion === 'listar' || $accion === 'buscar'): ?>
            <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; padding: 0 20px;">
                <div class="search-box">
                    <form action="?" method="get">
                        <input type="hidden" name="accion" value="buscar">
                        <input type="text" name="q" placeholder="Buscar películas..." 
                               value="<?= isset($_GET['q']) ? htmlspecialchars($_GET['q']) : '' ?>">
                        <button type="submit" class="search-btn"><i class="fas fa-search"></i></button>
                    </form>
                </div>
                
                <a href="?accion=crear" class="btn btn-add"><i class="fas fa-plus"></i> Nueva Película</a>
            </div>
            
            <div class="movies-grid">
                <?php
                // Consulta para obtener películas
                $q = isset($_GET['q']) ? trim($_GET['q']) : '';
                $sql = "SELECT * FROM " . DB_TABLE;
                
                if (!empty($q)) {
                    $sql .= " WHERE titulo LIKE ? OR director LIKE ? OR genero LIKE ?";
                    $param = "%$q%";
                    $stmt = $conexion->prepare($sql);
                    $stmt->bind_param("sss", $param, $param, $param);
                } else {
                    $stmt = $conexion->prepare($sql);
                }
                
                $stmt->execute();
                $resultado = $stmt->get_result();
                
                if ($resultado->num_rows > 0):
                    while($pelicula = $resultado->fetch_assoc()):
                        // Determinar qué imagen usar
                        $imageUrl = '';
                        if (!empty($pelicula['url_imagen'])) {
                            $imageUrl = htmlspecialchars($pelicula['url_imagen']);
                        } elseif (!empty($pelicula['imagen']) && file_exists(IMG_DIR . $pelicula['imagen'])) {
                            $imageUrl = IMG_DIR . htmlspecialchars($pelicula['imagen']);
                        }
                ?>
                        <div class="movie-card">
                            <div class="movie-image-container">
                                <?php if (!empty($imageUrl)): ?>
                                    <img src="<?= $imageUrl ?>" 
                                            alt="<?= htmlspecialchars($pelicula['titulo']) ?>" 
                                            class="movie-image" onerror="this.onerror=null;this.src='data:image/svg+xml;utf8,<svg width=&quot;100%&quot; height=&quot;100%&quot; viewBox=&quot;0 0 24 24&quot; fill=&quot;%23ffb6c1&quot; xmlns=&quot;http://www.w3.org/2000/svg&quot;><path d=&quot;M20 5H4C2.89543 5 2 5.89543 2 7V17C2 18.1046 2.89543 19 4 19H20C21.1046 19 22 18.1046 22 17V7C22 5.89543 21.1046 5 20 5ZM4 7H20V17H4V7ZM15 9C15.5523 9 16 9.44772 16 10C16 10.5523 15.5523 11 15 11C14.4477 11 14 10.5523 14 10C14 9.44772 14.4477 9 15 9ZM18 10C18 11.6569 16.6569 13 15 13C13.3431 13 12 11.6569 12 10C12 8.34315 13.3431 7 15 7C16.6569 7 18 8.34315 18 10ZM10 12L7 16H17L14 11L12 14L10 12Z&quot; fill=&quot;white&quot;/></svg>';">
                                <?php else: ?>
                                    <div style="width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; background: <?= generarColorRosa() ?>;">
                                        <i class="fas fa-film fa-4x" style="color: white;"></i>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <div class="movie-header">
                                <h3><?= htmlspecialchars($pelicula['titulo']) ?></h3>
                                <p><?= htmlspecialchars($pelicula['año']) ?></p>
                            </div>
                            
                            <div class="movie-body">
                                <p><i class="fas fa-user"></i> <strong>Director:</strong> <?= htmlspecialchars($pelicula['director']) ?></p>
                                <p><i class="fas fa-tag"></i> <strong>Género:</strong> <?= htmlspecialchars($pelicula['genero']) ?></p>
                                
                                <?php $youtubeId = obtenerIdYouTube($pelicula['descripcion']); // 'descripcion' ahora es 'video_url' ?>
                                <?php if (!empty($youtubeId)): ?>
                                    <a href="#" onclick="mostrarTrailer('<?= $youtubeId ?>')"
                                       class="btn-trailer">
                                        <i class="fab fa-youtube"></i> Ver Película
                                    </a>
                                <?php endif; ?>
                            </div>
                            
                            <div class="movie-actions">
                                <a href="?accion=editar&id=<?= $pelicula['id'] ?>" 
                                   class="btn" style="background: #17a2b8; color: white;">
                                    <i class="fas fa-edit"></i> Editar
                                </a>
                                <a href="?accion=eliminar&id=<?= $pelicula['id'] ?>" 
                                   class="btn" style="background: #dc3545; color: white;"
                                   onclick="return confirm('¿Estás seguro de eliminar \'<?= addslashes($pelicula['titulo']) ?>\'?')">
                                    <i class="fas fa-trash"></i> Eliminar
                                </a>
                            </div>
                        </div>
                <?php
                    endwhile;
                else:
                ?>
                    <div style="grid-column: 1 / -1; text-align: center; padding: 50px 20px;">
                        <i class="fas fa-film fa-3x" style="color: var(--rosa-claro); margin-bottom: 20px;"></i>
                        <h3>No se encontraron películas</h3>
                        <?php if (!empty($q)): ?>
                            <p>No hay resultados para "<?= htmlspecialchars($q) ?>"</p>
                        <?php else: ?>
                            <p>La base de datos está vacía. ¡Agrega tu primera película!</p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
            
        <?php elseif ($accion === 'crear' || $accion === 'editar'): ?>
            <div class="form-container">
                <h2 style="color: var(--rosa-principal); margin-bottom: 20px;">
                    <i class="fas fa-<?= $accion === 'crear' ? 'plus' : 'edit' ?>"></i> 
                    <?= $accion === 'crear' ? 'Añadir Nueva Película' : 'Editar Película' ?>
                </h2>
                
                <form action="?" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="accion" value="<?= $accion ?>">
                    <?php if ($accion === 'editar'): ?>
                        <input type="hidden" name="id" value="<?= $id ?>">
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="titulo"><i class="fas fa-film"></i> Título *</label>
                        <input type="text" id="titulo" name="titulo" required
                               value="<?= isset($pelicula['titulo']) ? htmlspecialchars($pelicula['titulo']) : '' ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="director"><i class="fas fa-user-tie"></i> Director</label>
                        <input type="text" id="director" name="director"
                               value="<?= isset($pelicula['director']) ? htmlspecialchars($pelicula['director']) : '' ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="anio"><i class="fas fa-calendar-alt"></i> Año</label>
                        <input type="number" id="anio" name="anio" min="1900" max="<?= date('Y') ?>"
                               value="<?= isset($pelicula['año']) ? htmlspecialchars($pelicula['año']) : '' ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="genero"><i class="fas fa-tag"></i> Género</label>
                        <input type="text" id="genero" name="genero"
                               value="<?= isset($pelicula['genero']) ? htmlspecialchars($pelicula['genero']) : '' ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="video_url"><i class="fab fa-youtube"></i> URL del Trailer (YouTube)</label>
                        <textarea id="video_url" name="video_url" 
                                  placeholder="Pega la URL completa del trailer de YouTube (ej. https://www.youtube.com/watch?v=dQw4w9WgXcQ)"><?= isset($pelicula['descripcion']) ? htmlspecialchars($pelicula['descripcion']) : '' ?></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label for="url_imagen"><i class="fas fa-link"></i> URL de la Imagen de la Película (opcional)</label>
                        <input type="text" id="url_imagen" name="url_imagen" 
                               placeholder="Pega una URL de imagen externa (JPG, PNG, GIF, WEBP)"
                               value="<?= isset($pelicula['url_imagen']) ? htmlspecialchars($pelicula['url_imagen']) : '' ?>">
                        <small>Si proporcionas una URL aquí, se usará en lugar de la imagen subida.</small>
                    </div>

                    <div class="form-group">
                        <label for="imagen"><i class="fas fa-upload"></i> O sube una Imagen de la Película (opcional)</label>
                        <input type="file" id="imagen" name="imagen" accept="image/jpeg, image/png, image/gif, image/webp">
                        <small>Formatos aceptados: JPG, PNG, GIF, WEBP (Máx. <?= MAX_IMG_SIZE / (1024 * 1024) ?>MB)</small>
                        
                        <?php if ($accion === 'editar'): ?>
                            <div class="current-image-container">
                                <p style="margin-top: 15px;">Imagen actual:</p>
                                <?php
                                $currentImageUrl = '';
                                if (!empty($pelicula['url_imagen'])) {
                                    $currentImageUrl = htmlspecialchars($pelicula['url_imagen']);
                                } elseif (!empty($pelicula['imagen']) && file_exists(IMG_DIR . $pelicula['imagen'])) {
                                    $currentImageUrl = IMG_DIR . htmlspecialchars($pelicula['imagen']);
                                }
                                ?>
                                <?php if (!empty($currentImageUrl)): ?>
                                    <img src="<?= $currentImageUrl ?>" 
                                         alt="Imagen actual" class="current-image"
                                         onerror="this.onerror=null;this.src='data:image/svg+xml;utf8,<svg width=&quot;100%&quot; height=&quot;100%&quot; viewBox=&quot;0 0 24 24&quot; fill=&quot;%23ffb6c1&quot; xmlns=&quot;http://www.w3.org/2000/svg&quot;><path d=&quot;M20 5H4C2.89543 5 2 5.89543 2 7V17C2 18.1046 2.89543 19 4 19H20C21.1046 19 22 18.1046 22 17V7C22 5.89543 21.1046 5 20 5ZM4 7H20V17H4V7ZM15 9C15.5523 9 16 9.44772 16 10C16 10.5523 15.5523 11 15 11C14.4477 11 14 10.5523 14 10C14 9.44772 14.4477 9 15 9ZM18 10C18 11.6569 16.6569 13 15 13C13.3431 13 12 11.6569 12 10C12 8.34315 13.3431 7 15 7C16.6569 7 18 8.34315 18 10ZM10 12L7 16H17L14 11L12 14L10 12Z&quot; fill=&quot;white&quot;/></svg>';">
                                <?php else: ?>
                                    <p>No hay imagen configurada actualmente.</p>
                                <?php endif; ?>
                                <small>Deja vacío para mantener la imagen actual o si usas la URL de imagen.</small>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div style="display: flex; justify-content: flex-end; gap: 15px; margin-top: 30px;">
                        <button type="submit" class="btn btn-save">
                            <i class="fas fa-save"></i> Guardar
                        </button>
                        <a href="?" class="btn btn-cancel">
                            <i class="fas fa-times"></i> Cancelar
                        </a>
                    </div>
                </form>
            </div>
        <?php endif; ?>
        
        <div id="youtube-modal" class="modal">
            <div class="modal-content">
                <span class="close-modal" onclick="cerrarModal()">&times;</span>
                <div class="video-container">
                    <iframe id="youtube-player" src="" frameborder="0" 
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>
                </div>
            </div>
        </div>

    </div>

    <script>
        function mostrarTrailer(videoId) {
            const modal = document.getElementById('youtube-modal');
            const player = document.getElementById('youtube-player');
            
            if (videoId) {
                player.src = `https://www.youtube.com/embed/${videoId}?autoplay=1&enablejsapi=1`;
                modal.style.display = 'flex'; // Usar flex para centrado con align-items y justify-content
            } else {
                alert('No se pudo encontrar un ID de video de YouTube válido.');
            }
        }

        function cerrarModal() {
            const modal = document.getElementById('youtube-modal');
            const player = document.getElementById('youtube-player');
            player.src = ''; // Detener la reproducción al cerrar
            modal.style.display = 'none';
        }
    </script>
</body>
</html>