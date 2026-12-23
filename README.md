# pg_studio

Aplicación de escritorio para Linux (paquete `.deb` y próximamente Snap) que levanta un entorno web local para gestionar, editar, validar y empaquetar proyectos de software, aplicaciones y extensiones (incluidas extensiones de Joomla).

[![Documentación](https://img.shields.io/badge/Documentaci%C3%B3n-pacoguio.com-f97316)](https://pacoguio.com/ayuda/documentacion/documentacion-pg-studio)
[![Tutorial](https://img.shields.io/badge/Tutorial-Paso%20a%20paso-0ea5e9)](https://pacoguio.com/blog/seguridad-y-mantenimiento/tutorial-completo-aprende-a-usar-pg-studio-paso-a-paso-y-desde-cero)
[![Licencia](https://img.shields.io/badge/Licencia-GNU%20GPL%20v2%2B-16a34a)](LICENSE)

## Enlaces oficiales

- **Documentación oficial:** https://pacoguio.com/ayuda/documentacion/documentacion-pg-studio
- **Tutorial paso a paso:** https://pacoguio.com/blog/seguridad-y-mantenimiento/tutorial-completo-aprende-a-usar-pg-studio-paso-a-paso-y-desde-cero
- **Web del autor:** https://pacoguio.com

## Qué incluye pg_studio

- **Gestor de proyectos (Panel):** cataloga tus carpetas de software, aplicaciones y extensiones, detectando automáticamente su versión real (manifiestos XML de Joomla, `VERSION`, `package.json`, `pyproject.toml`, `setup.py`, `DEBIAN/control` y `app.py`).
- **Configurador:** rutas personalizables (`extra_scan_dirs`, `panel_extensions_dir` e `inbox_dir`) guardadas en `catalog/_config.json`, separadas del código fuente.
- **Ayuda contextual y cambio de enlaces:** guías didácticas integradas en cada pantalla y utilidades para actualizar URLs.
- **Editor de código directo al repositorio:** edita los archivos reales de tus proyectos locales, con buscador instantáneo en el desplegable de extensiones/apps y herramienta de buscar y reemplazar.
- **Empaquetador (Packager):** analiza, valida y empaqueta los archivos depositados en el buzón `inbox/`, mostrando su ruta real en tiempo real.

## Capturas de pantalla

### Desktop editor

![Desktop editor](pg-studio/docs/images/desktop-editor.png)

### Desktop packager

![Desktop packager](pg-studio/docs/images/desktop-packager.png)

### Desktop panel

![Desktop panel](pg-studio/docs/images/desktop-panel.png)

## Instalación en Linux (.deb)

```bash
sudo dpkg -i pg-studio.deb
sudo apt-get install -f
```

## Arranque

```bash
pg-studio
```

Una vez arrancado, abre tu navegador en `http://127.0.0.1:8082`.

## Licencia

Distribuido como software libre bajo licencia **GNU GPL v2 o posterior**, «tal cual» y sin garantías de ningún tipo.
