-- Script SQL para adaptar la BD a almacenar fotos en base64
-- Ejecutar UNA SOLA VEZ después de hacer backup de la BD

-- ANTES de ejecutar esto, hacer un BACKUP de tu base de datos:
-- mysqldump -h DB_HOST -u DB_USER -p DB_NAME > backup.sql

-- ============================================
-- 1. Cambiar tipo de datos para foto_perfil
-- ============================================
ALTER TABLE USUARIO MODIFY COLUMN foto_perfil LONGTEXT NULL;

-- ============================================
-- 2. (Opcional) Script para migrar fotos existentes
-- ============================================
-- Si tienes fotos guardadas como rutas de archivo en local,
-- puedes ejecutar este script PHP una sola vez para convertirlas a base64:

/*
<?php
require_once 'src/configuraciónInicial.php';
$pdo = getDbConnection();

try {
    $stmt = $pdo->query("SELECT id, foto_perfil FROM USUARIO WHERE foto_perfil IS NOT NULL AND foto_perfil NOT LIKE 'data:%'");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($users as $user) {
        $filePath = ROOT_PATH . str_replace('src/', '', $user['foto_perfil']);
        if (file_exists($filePath)) {
            $imageData = file_get_contents($filePath);
            $ext = pathinfo($filePath, PATHINFO_EXTENSION);
            $mimeTypes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif'];
            $mimeType = $mimeTypes[$ext] ?? 'image/jpeg';
            $base64 = 'data:' . $mimeType . ';base64,' . base64_encode($imageData);
            
            $updateStmt = $pdo->prepare("UPDATE USUARIO SET foto_perfil = ? WHERE id = ?");
            $updateStmt->execute([$base64, $user['id']]);
            echo "✓ Usuario {$user['id']}: Migrado\n";
        }
    }
    echo "Migración completada\n";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
*/

-- ============================================
-- 3. (Opcional) Limpiar carpeta uploads
-- ============================================
-- Después de migrar todas las fotos, puedes eliminar:
-- /proyectoFinal/src/uploads/profile_pictures/*

-- ============================================
-- Verificación
-- ============================================
-- Para verificar que todo está correcto:
SELECT COUNT(*) as total_usuarios, 
       COUNT(CASE WHEN foto_perfil LIKE 'data:%' THEN 1 END) as fotos_base64,
       COUNT(CASE WHEN foto_perfil NOT LIKE 'data:%' AND foto_perfil IS NOT NULL THEN 1 END) as fotos_archivos
FROM USUARIO;

-- Resultado esperado después de migración:
-- total_usuarios = X, fotos_base64 = Y, fotos_archivos = 0
