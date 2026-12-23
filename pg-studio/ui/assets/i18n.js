(function () {
  const TRANSLATIONS = {
    es: {
      // Navegación / comunes
      "nav.panel": "Panel",
      "nav.packager": "Empaquetador",
      "nav.editor": "Editor",
      "nav.help": "Ayuda",
      "nav.settings": "Configuración",
      "common.save": "Guardar",
      "common.cancel": "Cancelar",
      "common.search": "Buscar...",
      "common.refresh": "Actualizar",

      // Panel
      "panel.title": "Gestor de proyectos",
      "panel.scan": "Escanear proyectos",
      "panel.empty": "No se encontraron extensiones o proyectos.",

      // Packager
      "packager.title": "Empaquetador",
      "packager.inbox_label": "Ruta actual de inbox/",
      "packager.build": "Empaquetar",

      // Editor
      "editor.title": "Editor de código",
      "editor.find_replace": "Buscar y reemplazar"
    },
    en: {
      // Navigation / common
      "nav.panel": "Panel",
      "nav.packager": "Packager",
      "nav.editor": "Editor",
      "nav.help": "Help",
      "nav.settings": "Settings",
      "common.save": "Save",
      "common.cancel": "Cancel",
      "common.search": "Search...",
      "common.refresh": "Refresh",

      // Panel
      "panel.title": "Project Manager",
      "panel.scan": "Scan projects",
      "panel.empty": "No extensions or projects found.",

      // Packager
      "packager.title": "Packager",
      "packager.inbox_label": "Current inbox/ path",
      "packager.build": "Build package",

      // Editor
      "editor.title": "Code Editor",
      "editor.find_replace": "Find & Replace"
    }
  };

  function getLang() {
    const saved = localStorage.getItem("pg_studio_lang");
    if (saved === "es" || saved === "en") return saved;
    const browser = (navigator.language || "es").slice(0, 2);
    return browser === "en" ? "en" : "es";
  }

  function applyLang(lang) {
    const dict = TRANSLATIONS[lang] || TRANSLATIONS.es;
    document.documentElement.lang = lang;

    // Textos normales
    document.querySelectorAll("[data-i18n]").forEach((el) => {
      const key = el.getAttribute("data-i18n");
      if (dict[key]) el.textContent = dict[key];
    });

    // Placeholders de inputs
    document.querySelectorAll("[data-i18n-placeholder]").forEach((el) => {
      const key = el.getAttribute("data-i18n-placeholder");
      if (dict[key]) el.setAttribute("placeholder", dict[key]);
    });

    // Sincronizar selector si existe
    const select = document.getElementById("lang-selector");
    if (select) select.value = lang;
  }

  function setLang(lang) {
    if (lang !== "es" && lang !== "en") return;
    localStorage.setItem("pg_studio_lang", lang);
    applyLang(lang);
  }

  window.PG_I18N = { getLang, setLang, applyLang };

  document.addEventListener("DOMContentLoaded", () => {
    const current = getLang();
    applyLang(current);

    const select = document.getElementById("lang-selector");
    if (select) {
      select.addEventListener("change", (e) => setLang(e.target.value));
    }
  });
})();
