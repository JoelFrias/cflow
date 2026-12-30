---
name: interfaz
description: Usar al crear o cambiar pantallas, estilos o componentes de CFlow. Convenciones de diseño de la app (móvil primero, tema claro y oscuro, resúmenes, Inicio personalizable).
---

# Interfaz de CFlow

- **Primero el iPhone (390 px)** y después 1280 px. Nada puede desbordar a lo ancho.
- Colores solo con variables `--cf-*`; todo se revisa en claro y en oscuro.
- Sin `<style>` en las plantillas. Lo de un módulo va en `assets/css/modules/<id>.css` (solo se carga en él);
  lo común, en `assets/css/cflow-ui.css`.
- Título de pantalla: `cf_page_title()`.
- Resumen de un módulo: `.cf-bar` > `.cf-bar-stats` (`.is-three` si son tres cifras cortas) > `.cf-stat`
  (`<small>` con icono + `<b>`; `.is-wide` para la principal) y al lado `.cf-bar-btn` o `.cf-bar-tools`.
- Los montos nunca se parten: columna de monto con `white-space: nowrap`, la otra con `min-width: 0`.
- En el teléfono no hay barra superior: `.mobile-actions` (tema y usuario) flotan arriba a la derecha.
- Bloques nuevos del Inicio: `data-block` + `data-label` dentro de un `data-zone`, y su id en `PREF_DASH_BLOCKS`.
- Lo que la persona cierra u ordena se recuerda con `CFPrefs` (`assets/js/prefs.js`) y `ajax/prefs.php`.
- Gráficas: skill `dataviz` de Claude Code.
