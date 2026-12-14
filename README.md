# PG Project Hub

![Panel principal de PG Project Hub](screenshots/main.png)

Panel de control local con interfaz web de escritorio para organizar, documentar y acelerar el desarrollo de proyectos de software en Linux.

## Características

- **Detección automática:** Reconoce proyectos Python, PHP, Node/JS, Docker, Joomla y repositorios generales.
- **Estado Git:** Muestra rama activa, cambios pendientes y último commit en cada tarjeta.
- **Gestor de tareas con capturas:** Editor amplio con pegado directo de imágenes con Ctrl + V.
- **Integración IA (OpenCode Web y CLI):** Lanza sesiones enfocadas en la carpeta del proyecto con el contexto y capturas ya cargadas.

## Instalación

```bash
sudo apt install ./pg-project-hub_1.3.0_all.deb
pg-project-hub
```

## Licencia

Desarrollado por **Paco Guio**. Licencia MIT.

## Instalación en Linux

Descarga el instalador para tu distribución desde la [página oficial de Releases (v1.3.0)](https://github.com/pacoguio/pg-project-hub/releases/tag/v1.3.0):

### 1. Debian, Ubuntu y Linux Mint (`.deb`)
```bash
sudo apt install ./pg-project-hub_1.3.0_all.deb
```

### 2. Cualquier distribución Linux (`.flatpak`)
```bash
flatpak install --user pg-project-hub-1.3.0.flatpak
flatpak run io.github.pacoguio.PGProjectHub
```

### 3. Tienda Snap (Ubuntu)
```bash
sudo snap install pg-project-hub
```
