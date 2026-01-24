# 🔧 SOLUCIÓN: Fotos de Perfil en Render

## Problema Original
En Render, al intentar subir una foto de perfil, aparecía el error:
```
"No se puede guardar la foto de perfil. Verifica que la carpeta tiene permisos de escritura. 
Por favor, contacta al administrador."
```

Esto ocurría porque **Render no permite escritura persistente en el sistema de archivos** del contenedor.

---

## ✅ Solución Implementada

Se ha modificado completamente el sistema de almacenamiento de fotos para usar **base64 en la base de datos** en lugar de archivos en disco.

### Beneficios
✅ **Funciona en Render** sin cambios adicionales
✅ **Funciona en local** sin cambios
✅ Las fotos se sirven directamente desde la BD
✅ No requiere servicios externos (como AWS S3)
✅ Las fotos se respaldan automáticamente con la BD

---

## 📋 Archivos Modificados

### Core
- `configuraciónInicial.php` - Nueva función `getProfileImageUrl()`
- `configurar_perfil.php` - Cambio a base64 en subida de fotos
- `hrmls_db.sql` - Cambio de `VARCHAR(255)` a `LONGTEXT` en foto_perfil

### Vistas (mostrando fotos)
- `navbar.php`
- `configurar_perfil.php`
- `chat_oferta.php`
- `perfiles_candidatos.php`
- `estado_postulacion.php`
- `mi_equipo.php`
- `gestion_usuarios_empresa.php`
- `mis_chats.php`
- `ver_postulante.php`
- `detalle_oferta.php`
- `gesrionar_postulaciones.php`

### Scripts de migración (opcionales)
- `migrate_profile_images.php` - Migración interactiva
- `migration_profile_images.sql` - Script SQL de migración

---

## 🚀 Próximos Pasos

### Paso 1: Ejecutar migración en BD (si tienes fotos antiguas)

**Opción A: Interfaz gráfica (recomendado)**
1. Accede a: `https://tu-dominio-render.com/proyectoFinal/src/migrate_profile_images.php?key=cambiar_esto`
2. Cambia `cambiar_esto` por una contraseña segura
3. Sigue las instrucciones en pantalla

**Opción B: Línea de comandos**
```bash
mysql -h DB_HOST -u DB_USER -p DB_NAME < migration_profile_images.sql
```

### Paso 2: Limpieza (opcional)

Si migraste todas tus fotos, puedes eliminar:
- La carpeta: `/proyectoFinal/src/uploads/profile_pictures/`
- El script: `/proyectoFinal/src/migrate_profile_images.php`

---

## ✨ Prueba Rápida

1. **En local:**
   - Carga `http://localhost/proyectoFinal/src/configurar_perfil.php?step=personal`
   - Sube una foto de perfil
   - Debería guardarse sin errores

2. **En Render:**
   - Accede a tu app en Render
   - Ve a "Mi Perfil" → "Configurar Mi Perfil"
   - Pestaña "Personal"
   - Sube una foto
   - ✅ Debería funcionar

---

## 🔍 Verificación Técnica

### En la Base de Datos

Para verificar que todo está correcto, ejecuta:

```sql
SELECT 
    COUNT(*) as total_usuarios, 
    COUNT(CASE WHEN foto_perfil LIKE 'data:%' THEN 1 END) as fotos_base64,
    COUNT(CASE WHEN foto_perfil IS NOT NULL AND foto_perfil NOT LIKE 'data:%' THEN 1 END) as fotos_archivo
FROM USUARIO;
```

**Resultado esperado después de migración:**
```
total_usuarios = X, fotos_base64 = Y, fotos_archivo = 0
```

### Ver una foto en BD

```sql
SELECT id, nombre, 
       SUBSTR(foto_perfil, 1, 50) as preview 
FROM USUARIO 
WHERE foto_perfil IS NOT NULL 
LIMIT 5;
```

Si ves algo como `data:image/jpeg;base64,/9j/4AAQSkZJRg...` ✅

---

## ⚙️ Especificaciones Técnicas

### Formato de almacenamiento
```
data:image/jpeg;base64,/9j/4AAQSkZJRgABAgAAZQBl...
^       ^            ^   ^
|       |            |   +-- Datos en base64
|       |            +------ Base64 encoding
|       +------------------ Tipo MIME
+--------------------------- Data URI scheme
```

### Tipos MIME soportados
- `image/jpeg` (JPG, JPEG)
- `image/png` (PNG)
- `image/gif` (GIF)
- `image/webp` (WEBP - futuro)

### Límites
- **Tamaño máximo:** 5 MB por foto
- **Límite BD:** LONGTEXT soporta ~4 GB por columna
- **Práctica:** ~3-5 MB por foto en base64

---

## 🆘 Troubleshooting

### Error: "No se puede guardar la foto"
```php
// En configurar_perfil.php línea ~115
// Verifica que el código tenga:
if (in_array($fileExtension, $allowedFileExtensions)) {
    if ($fileSize <= $maxFileSize) {
        $imageData = file_get_contents($fileTmpPath);
        $fotoPerfilPath = 'data:' . $fileType . ';base64,' . base64_encode($imageData);
```

### Las fotos no se muestran
```php
// En cualquier template, usar:
<img src="<?= getProfileImageUrl($foto) ?>" alt="Foto">

// NO usar:
<img src="<?= BASE_URL . 'uploads/profile_pictures/' . $foto ?>">
```

### Foto cargada pero desaparece después de reinicio en Render
✅ Esto es normal. Las fotos en base64 se guardan en la BD (Aiven), no en el filesystem.
La imagen persiste entre reinicios.

---

## 📚 Referencias

- [Data URI Scheme](https://tools.ietf.org/html/rfc2379)
- [Base64 Encoding](https://en.wikipedia.org/wiki/Base64)
- [LONGTEXT MySQL](https://dev.mysql.com/doc/refman/8.0/en/string-type-overview.html)

---

## 📞 Soporte

Si encuentras problemas:
1. Revisa los logs de Render: `Dashboard → Logs`
2. Verifica permisos en la BD: `SHOW GRANTS FOR tu_usuario;`
3. Ejecuta verification query (arriba) para verificar datos

---

**Versión:** 2.1.0
**Fecha:** 23 de Enero de 2026
**Ambiente:** Render + Local
