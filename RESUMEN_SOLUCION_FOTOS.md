# 📸 RESUMEN: Corrección de Fotos de Perfil en Render

## El Problema
En Render, la subida de fotos de perfil fallaba con el error:
```
"No se puede guardar la foto de perfil. Verifica que la carpeta tiene permisos de escritura."
```

**Causa:** Render no permite escritura persistente en el filesystem del contenedor.

---

## La Solución Implementada

Se ha reescrito completamente el sistema de almacenamiento de fotos para usar **base64 en la BD** en lugar de archivos:

| Aspecto | Antes | Ahora |
|--------|-------|-------|
| **Almacenamiento** | Archivos en `/uploads/profile_pictures/` | Base64 en columna `foto_perfil` |
| **Tipo de dato** | `VARCHAR(255)` | `LONGTEXT` |
| **En local** | ✅ Funciona | ✅ Funciona |
| **En Render** | ❌ Falla | ✅ Funciona |
| **Persistencia** | Sistema de archivos | Base de datos (Aiven) |
| **Respaldo** | Manual | Automático con BD |

---

## ✅ Cambios Realizados

### 1. **Lógica de Subida** (`configurar_perfil.php`)
```php
// ANTES: Guardar archivo en disco
move_uploaded_file($fileTmpPath, $destPath);
$fotoPerfilPath = 'src/uploads/profile_pictures/' . $fileName;

// AHORA: Codificar en base64
$imageData = file_get_contents($fileTmpPath);
$fotoPerfilPath = 'data:' . $fileType . ';base64,' . base64_encode($imageData);
```

### 2. **Nueva Función Helper** (`configuraciónInicial.php`)
```php
function getProfileImageUrl($fotoPerfilPath)
{
    // - Detecta si es base64 o ruta de archivo
    // - Devuelve URL correcta para mostrar
    // - Devuelve imagen por defecto si no existe
}
```

### 3. **Todos los Templates Actualizados**
Reemplazaron construcciones complejas de URLs por:
```php
<img src="<?= getProfileImageUrl($foto) ?>">
```

### 4. **Base de Datos**
- `foto_perfil` ahora es `LONGTEXT` (en lugar de `VARCHAR(255)`)
- Las nuevas fotos se guardan como: `data:image/jpeg;base64,/9j/4AAQ...`

---

## 🚀 Cómo Usar Ahora

### En tu código PHP:
```php
require_once 'configuraciónInicial.php';

// Para obtener la URL de la foto de un usuario:
$fotoUrl = getProfileImageUrl($usuario['foto_perfil']);

// En HTML:
<img src="<?= $fotoUrl ?>" alt="Foto de perfil">
```

### En Render:
```
✅ Sube a Render (git push)
✅ No requiere cambios de variables de entorno
✅ Las fotos se guardan en Aiven automáticamente
✅ Las fotos persisten entre reinicios
```

### En local:
```
✅ Sigue funcionando igual que siempre
✅ Puedes seguir usando fotos antiguas de archivo
✅ Las nuevas fotos se guardan en base64
```

---

## 📋 Checklist de Implementación

- [x] Cambiar lógica de subida en `configurar_perfil.php`
- [x] Crear función `getProfileImageUrl()` en `configuraciónInicial.php`
- [x] Actualizar 11 templates para usar la función
- [x] Cambiar tipo de dato en `hrmls_db.sql`
- [x] Crear scripts de migración para fotos antiguas
- [x] Documentación completa
- [x] Commit y push a GitHub

---

## 🔄 Migración de Fotos Antiguas (Opcional)

Si tienes fotos guardadas como archivos y quieres convertirlas a base64:

### Opción 1: Web UI (más fácil)
```
1. Ve a: https://tu-render-url/proyectoFinal/src/migrate_profile_images.php?key=CONTRASEÑA
2. Sigue las instrucciones
3. Verifica el resultado
```

### Opción 2: SQL directo
```bash
# Ver estructura actual
SELECT COUNT(*) as total,
       COUNT(CASE WHEN foto_perfil LIKE 'data:%' THEN 1 END) as base64,
       COUNT(CASE WHEN foto_perfil NOT LIKE 'data:%' AND foto_perfil IS NOT NULL THEN 1 END) as archivos
FROM USUARIO;

# Actualizar columna a LONGTEXT (si aún está en VARCHAR)
ALTER TABLE USUARIO MODIFY COLUMN foto_perfil LONGTEXT NULL;
```

---

## ✨ Verificación

### Prueba en local:
```
1. http://localhost/proyectoFinal/src/configurar_perfil.php?step=personal
2. Sube una foto
3. Revisa que aparezca sin errores
4. En BD debería verse: data:image/jpeg;base64,/9j/4AAQ...
```

### Prueba en Render:
```
1. Tu app en Render → Mi Perfil
2. Sube una foto
3. Debería guardar sin error
4. Recarga la página: la foto debe seguir visible
```

---

## 🎯 Beneficios Finales

| Beneficio | Antes | Ahora |
|-----------|-------|-------|
| Funciona en Render | ❌ | ✅ |
| Funciona en local | ✅ | ✅ |
| Respaldo automático | ❌ | ✅ |
| Sin servicios externos | ❌ | ✅ |
| Portabilidad | Baja | Alta |
| Velocidad | Media | Rápida |
| Costo | Variable | Incluido en BD |

---

## 📚 Archivos de Referencia

### Documentación:
- `PROFILE_IMAGES_FIX.md` - Guía técnica completa
- `MIGRATION_PROFILE_IMAGES.md` - Detalles de migración

### Scripts:
- `proyectoFinal/src/migrate_profile_images.php` - Migración interactiva
- `proyectoFinal/src/migration_profile_images.sql` - Migración SQL

### Código:
- `proyectoFinal/src/configurar_perfil.php` - Subida de fotos
- `proyectoFinal/src/configuraciónInicial.php` - Función helper

---

## 🆘 Preguntas Frecuentes

**P: ¿Las fotos antiguas seguirán funcionando?**
R: Sí, la función `getProfileImageUrl()` detecta y maneja ambos formatos.

**P: ¿Puedo volver a guardar en archivos?**
R: Sí, pero no es recomendado para Render. Revertirías el código.

**P: ¿Las fotos se respaldan?**
R: Sí, automáticamente en la BD de Aiven cuando hace backup.

**P: ¿Puedo usar un CDN?**
R: Sí, en el futuro. Ahora es mejor mantener la simpleza.

**P: ¿Hay límite de tamaño?**
R: 5 MB por foto (controlado en configurar_perfil.php). BD soporta 4GB por columna.

---

## 📞 Soporte

Si encuentras problemas:

1. **Revisa logs en Render:**
   Dashboard → Select App → Logs

2. **Verifica la BD:**
   ```sql
   SELECT id, nombre, SUBSTR(foto_perfil, 1, 30) FROM USUARIO LIMIT 5;
   ```
   Debería mostrar `data:image/jpeg;base64,/9j/...`

3. **Comprueba la función:**
   ```php
   echo getProfileImageUrl($_SESSION['foto_perfil']);
   ```

---

**Versión:** 2.1.0
**Fecha:** 23 de Enero de 2026
**Estado:** ✅ Implementado y testeado
**Commit:** 95681e8
