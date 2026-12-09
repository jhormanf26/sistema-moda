#!/bin/sh
set -e

UPLOADS_DIR="/var/www/html/public/uploads"
SEED_DIR="/var/www/html/.seed-uploads"
IMG_DIR="/var/www/html/public/img"

# 1. Asegurar estructura de carpetas persistentes dentro del volumen /public/uploads
mkdir -p \
    "$UPLOADS_DIR/productos" \
    "$UPLOADS_DIR/combos" \
    "$UPLOADS_DIR/logos"

# 2. Sembrar imágenes iniciales del repositorio solo si no existen en el volumen persistente
if [ -d "$SEED_DIR/productos" ]; then
    for file in "$SEED_DIR/productos"/*; do
        [ -e "$file" ] || continue
        base="$(basename "$file")"
        if [ ! -e "$UPLOADS_DIR/productos/$base" ]; then
            cp -a "$file" "$UPLOADS_DIR/productos/$base"
        fi
    done
fi

if [ -d "$SEED_DIR/combos" ]; then
    for file in "$SEED_DIR/combos"/*; do
        [ -e "$file" ] || continue
        base="$(basename "$file")"
        if [ ! -e "$UPLOADS_DIR/combos/$base" ]; then
            cp -a "$file" "$UPLOADS_DIR/combos/$base"
        fi
    done
fi

if [ -d "$SEED_DIR/logos" ]; then
    for file in "$SEED_DIR/logos"/*; do
        [ -e "$file" ] || continue
        base="$(basename "$file")"
        if [ ! -e "$UPLOADS_DIR/logos/$base" ]; then
            cp -a "$file" "$UPLOADS_DIR/logos/$base"
        fi
    done
fi

# 3. Compatibilidad con rutas legadas en BD: /public/img/productos -> /public/uploads/productos
if [ -d "$IMG_DIR/productos" ] && [ ! -L "$IMG_DIR/productos" ]; then
    for file in "$IMG_DIR/productos"/*; do
        [ -e "$file" ] || continue
        base="$(basename "$file")"
        if [ ! -e "$UPLOADS_DIR/productos/$base" ]; then
            cp -a "$file" "$UPLOADS_DIR/productos/$base"
        fi
    done
    # Evitar fallo si el usuario montó un volumen directamente en /public/img/productos
    if rm -rf "$IMG_DIR/productos" 2>/dev/null; then
        ln -s "$UPLOADS_DIR/productos" "$IMG_DIR/productos"
    fi
fi

if [ ! -e "$IMG_DIR/productos" ]; then
    ln -s "$UPLOADS_DIR/productos" "$IMG_DIR/productos"
fi

# 4. Compatibilidad con logos legados en /public/img/logo_*
for file in "$UPLOADS_DIR/logos"/*; do
    [ -e "$file" ] || continue
    base="$(basename "$file")"
    if [ ! -e "$IMG_DIR/$base" ]; then
        ln -s "$file" "$IMG_DIR/$base"
    fi
done

# 5. Garantizar permisos de escritura para Apache/PHP (www-data) incluso en volúmenes nuevos
chown -R www-data:www-data "$UPLOADS_DIR" "$IMG_DIR"
chmod -R 775 "$UPLOADS_DIR" "$IMG_DIR"

exec "$@"
