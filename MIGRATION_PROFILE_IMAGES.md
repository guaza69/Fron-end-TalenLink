# Migración de Fotos de Perfil a Base64

## Cambio Implementado

Se ha cambiadola forma de almacenar y manejar las fotos de perfil para soportar tanto entornos locales como **Render** (que no permite escritura persistente en el sistema de archivos).

### Antes
- Las fotos se guardaban en `/proyectoFinal/src/uploads/profile_pictures/`
- Se almacenaba solo la ruta en la BD: `src/uploads/profile_pictures/filename.jpg`
- En Render: **Falla porque no hay permisos de escritura**

### Ahora
- Las fotos se codifican en **base64** y se almacenan directamente en la BD
- Formato almacenado: `data:image/jpeg;base64,/9j/4AAQSkZJRg...`
- Funciona en **ambos entornos** (local y Render)
- Las fotos se sirven directamente desde la BD sin acceso al filesystem

---

## Pasos de Implementación

### 1. **Cambios en el Código PHP**

✅ **Completados:**

- `configurar_perfil.php`: Lee el archivo y lo codifica en base64 antes de guardar en BD
- `navbar.php`: Detecta si la foto es base64 o ruta y la muestra correctamente
- `configuraciónInicial.php`: Nueva función `getProfileImageUrl()` que normaliza URLs de fotos
- `chat_oferta.php`: Actualizado para usar la nueva función
- `perfiles_candidatos.php`: Actualizado para usar la nueva función
- `estado_postulacion.php`: Actualizado para usar la nueva función
- `mi_equipo.php`: Actualizado para usar la nueva función
- `gestion_usuarios_empresa.php`: Actualizado para usar la nueva función
- `mis_chats.php`: Actualizado para usar la nueva función
- `ver_postulante.php`: Actualizado para usar la nueva función
- `detalle_oferta.php`: Actualizado para usar la nueva función
- `gesrionar_postulaciones.php`: Actualizado para usar la nueva función

### 2. **Migración de Fotos Existentes (Opcional)**

Si tienes fotos antiguas almacenadas en archivos, puedes migrarlas a base64 con este script PHP:

```php
<?php
// migrate_profile_images.php - Ejecutar una sola vez

require_once 'src/configuraciónInicial.php';

$pdo = getDbConnection();

try {
    // Obtener todos los usuarios con foto
    $stmt = $pdo->query("SELECT id, foto_perfil FROM USUARIO WHERE foto_perfil IS NOT NULL AND foto_perfil NOT LIKE 'data:%'");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $migrated = 0;
    foreach ($users as $user) {
        $filePath = ROOT_PATH . str_replace('src/', '', $user['foto_perfil']);
        
        if (file_exists($filePath)) {
            // Leer archivo y convertir a base64
            $imageData = file_get_contents($filePath);
            $mimeType = mime_content_type($filePath); // O usar fileinfo si no existe
            $base64 = 'data:' . $mimeType . ';base64,' . base64_encode($imageData);
            
            // Guardar en BD
            $updateStmt = $pdo->prepare("UPDATE USUARIO SET foto_perfil = ? WHERE id = ?");
            $updateStmt->execute([$base64, $user['id']]);
            $migrated++;
            
            echo "✓ Usuario {$user['id']}: Migrado<br>";
        } else {
            echo "✗ Usuario {$user['id']}: Archivo no encontrado<br>";
        }
    }
    
    echo "<p>Total migrados: {$migrated}</p>";
    echo "<p><strong>Nota:</strong> Después de la migración, puedes eliminar la carpeta /uploads/profile_pictures/</p>";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>
```

### 3. **Verificación después del Cambio**

**En Local:**
- Las fotos nuevas se guardan como base64 en la BD
- Las fotos antiguas (rutas de archivo) siguen funcionando gracias a `getProfileImageUrl()`
- Ambos tipos coexisten sin problemas

**En Render:**
- Las fotos nuevas se guardan correctamente en la BD
- ✅ Ya no hay error "No se puede guardar la foto de perfil"

---

## Especificaciones Técnicas

### Función Helper
```php
function getProfileImageUrl($fotoPerfilPath)
{
    // Retorna la URL correcta para mostrar la foto
    // - Si es base64: devuelve tal cual
    // - Si es ruta antigua: intenta convertir a URL
    // - Si no existe: devuelve imagen por defecto
}
```

### Limitaciones Conocidas
- **Tamaño máximo**: 5 MB por foto (controlado en `configurar_perfil.php`)
- **Tipos permitidos**: JPG, JPEG, PNG, GIF

### Ventajas
✅ Funciona en ambos entornos (local y Render)
✅ No requiere permisos especiales de filesystem
✅ No requiere servicio externo (como S3)
✅ Imágenes se cargan más rápido (sin I/O)
✅ Backup automático (fotos dentro de BD)

### Consideraciones
⚠️ El tamaño de la BD aumentará (~1-3 MB por 100 fotos)
⚠️ Queries pueden ser un poco más lentas con base64 grande
⚠️ Si necesitas servir muchas imágenes, considera CDN/S3 a futuro

---

## Rollback (si es necesario)

Si necesitas volver a guardar en archivos:

1. Revertir el código PHP a versiones anteriores
2. Ejecutar migración inversa: convertir base64 de BD a archivos
3. Restaurar carpeta `/uploads/profile_pictures/`

---

## Fecha de Implementación
- **Versión**: 2.1.0
- **Fecha**: 23 de Enero de 2026
- **Propósito**: Soporte para Render y otros entornos sin filesystem persistente
