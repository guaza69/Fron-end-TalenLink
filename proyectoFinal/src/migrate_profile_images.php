<?php
/**
 * Script de migración para convertir fotos de archivo a base64
 * 
 * Uso:
 * 1. Sube este archivo a tu servidor
 * 2. Accede a: https://tu-sitio.com/proyectoFinal/src/migrate_profile_images.php
 * 3. Verifica el resultado
 * 4. Elimina este archivo cuando termines
 * 
 * IMPORTANTE: Ejecutar UNA SOLA VEZ
 */

// Seguridad: permitir solo en local o con contraseña
$ADMIN_PASSWORD = 'cambiar_esto'; // CAMBIAR ESTO

if (!isset($_GET['key']) || $_GET['key'] !== $ADMIN_PASSWORD) {
    die('❌ Acceso denegado. Parámetro "key" inválido o no proporcionado.<br>Uso: ?key=' . $ADMIN_PASSWORD);
}

require_once 'configuraciónInicial.php';

// Verificar que no es en producción sin confirmación
$is_render = !empty(getenv('RENDER'));
if ($is_render) {
    echo "<h2 style='color:orange'>⚠️ ADVERTENCIA: Se detectó ambiente Render</h2>";
    echo "<p>En Render, las fotos antiguas de archivo <strong>no serán accesibles</strong> porque el filesystem es efímero.</p>";
    echo "<p>Esta migración solo funciona para fotos nuevas guardadas en BD.</p>";
}

echo "<h1>🔄 Migración de Fotos de Perfil a Base64</h1>";
echo "<p>Iniciando migración...</p>";

try {
    $pdo = getDbConnection();
    
    // PASO 1: Actualizar estructura de BD
    echo "<h3>Paso 1: Actualizar tipo de datos de columna foto_perfil</h3>";
    try {
        $pdo->exec("ALTER TABLE USUARIO MODIFY COLUMN foto_perfil LONGTEXT NULL");
        echo "✅ Columna actualizada a LONGTEXT<br>";
    } catch (Exception $e) {
        echo "⚠️ Columna ya era LONGTEXT o no requería cambio: " . $e->getMessage() . "<br>";
    }
    
    // PASO 2: Obtener usuarios con fotos de archivo (no base64)
    echo "<h3>Paso 2: Obtener usuarios con fotos de archivo</h3>";
    $stmt = $pdo->query("
        SELECT id, nombre, foto_perfil 
        FROM USUARIO 
        WHERE foto_perfil IS NOT NULL 
        AND foto_perfil NOT LIKE 'data:%'
        LIMIT 1000
    ");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "📊 Se encontraron " . count($users) . " usuarios con fotos de archivo<br><br>";
    
    // PASO 3: Migrar cada foto
    echo "<h3>Paso 3: Migrar fotos a base64</h3>";
    echo "<table border='1' cellpadding='5' style='border-collapse:collapse'>";
    echo "<tr><th>ID</th><th>Nombre</th><th>Foto Original</th><th>Estado</th></tr>";
    
    $migrated = 0;
    $failed = 0;
    
    foreach ($users as $user) {
        $filePath = ROOT_PATH . str_replace('src/', '', $user['foto_perfil']);
        $status = "❌ No migrada";
        $icon = "❌";
        
        if (file_exists($filePath)) {
            try {
                $imageData = file_get_contents($filePath);
                if ($imageData === false) {
                    $status = "❌ Error al leer archivo";
                } else {
                    // Detectar tipo MIME
                    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
                    $mimeTypes = [
                        'jpg' => 'image/jpeg',
                        'jpeg' => 'image/jpeg',
                        'png' => 'image/png',
                        'gif' => 'image/gif',
                        'webp' => 'image/webp'
                    ];
                    $mimeType = $mimeTypes[$ext] ?? 'image/jpeg';
                    
                    // Codificar a base64
                    $base64 = 'data:' . $mimeType . ';base64,' . base64_encode($imageData);
                    
                    // Guardar en BD
                    $updateStmt = $pdo->prepare("UPDATE USUARIO SET foto_perfil = ? WHERE id = ?");
                    if ($updateStmt->execute([$base64, $user['id']])) {
                        $status = "✅ Migrada (" . strlen($base64) . " bytes)";
                        $icon = "✅";
                        $migrated++;
                    } else {
                        $status = "❌ Error en BD";
                    }
                }
            } catch (Exception $e) {
                $status = "❌ Error: " . $e->getMessage();
            }
        } else {
            $status = "❌ Archivo no encontrado: " . $filePath;
        }
        
        if (strpos($status, '❌') === 0) {
            $failed++;
        }
        
        echo "<tr>";
        echo "<td>{$user['id']}</td>";
        echo "<td>{$user['nombre']}</td>";
        echo "<td><small>{$user['foto_perfil']}</small></td>";
        echo "<td>{$status}</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    // PASO 4: Resumen
    echo "<h3>Paso 4: Resumen</h3>";
    echo "<div style='background:#f0f0f0; padding:10px; border-radius:5px'>";
    echo "<p><strong>Total procesados:</strong> " . count($users) . "</p>";
    echo "<p><strong>✅ Migrados exitosamente:</strong> " . $migrated . "</p>";
    echo "<p><strong>❌ Fallidos:</strong> " . $failed . "</p>";
    
    if ($failed == 0 && $migrated > 0) {
        echo "<p style='color:green'><strong>✅ ¡Migración completada exitosamente!</strong></p>";
        echo "<p>Ahora puedes:</p>";
        echo "<ol>";
        echo "<li>Eliminar la carpeta: <code>/proyectoFinal/src/uploads/profile_pictures/</code></li>";
        echo "<li>Eliminar este archivo: <code>migrate_profile_images.php</code></li>";
        echo "<li>Probar cargando una nueva foto en el perfil de usuario</li>";
        echo "</ol>";
    } elseif ($migrated == 0) {
        echo "<p style='color:blue'><strong>ℹ️ No hay fotos de archivo para migrar</strong></p>";
        echo "<p>Esto es normal si ya habías usado base64 o si no hay fotos subidas.</p>";
    }
    
    echo "</div>";
    
    // PASO 5: Verificación
    echo "<h3>Paso 5: Verificación de datos en BD</h3>";
    $statsStmt = $pdo->query("
        SELECT 
            COUNT(*) as total,
            COUNT(CASE WHEN foto_perfil LIKE 'data:%' THEN 1 END) as base64,
            COUNT(CASE WHEN foto_perfil NOT LIKE 'data:%' AND foto_perfil IS NOT NULL THEN 1 END) as archivos
        FROM USUARIO
    ");
    $stats = $statsStmt->fetch(PDO::FETCH_ASSOC);
    
    echo "<table border='1' cellpadding='5' style='border-collapse:collapse'>";
    echo "<tr><th>Total usuarios</th><th>Fotos en base64</th><th>Fotos en archivo</th></tr>";
    echo "<tr>";
    echo "<td>{$stats['total']}</td>";
    echo "<td style='color:green'>{$stats['base64']}</td>";
    echo "<td style='color:" . ($stats['archivos'] > 0 ? 'red' : 'green') . "'>{$stats['archivos']}</td>";
    echo "</tr>";
    echo "</table>";
    
} catch (Exception $e) {
    echo "<h2 style='color:red'>❌ Error fatal:</h2>";
    echo "<p><code>" . htmlspecialchars($e->getMessage()) . "</code></p>";
    echo "<p>Revisa los logs del servidor para más detalles.</p>";
}

echo "<hr>";
echo "<p><small>Script de migración - Fecha: " . date('Y-m-d H:i:s') . "</small></p>";
?>
