---
name: probar
description: Usar antes de dar por terminado un cambio de CFlow. Qué probar según su tamaño, sin tocar la base de datos real.
---

# Probar un cambio

- Siempre: `vendor/bin/phpunit` y `node --test tests/js/*.test.js`.
- **Cambio simple: con eso basta.** No montar servidores ni sacar capturas; tarda demasiado para lo que aporta.
- Cambio grande o de interfaz: copia de la app en una carpeta temporal, base `test_…` propia y navegador a
  390×844 y 1280×800. Revisar consola sin errores, nada desbordado y que funcione **sin las migraciones nuevas**.
  Al terminar, cerrar lo que se abrió y borrar la base y la copia.
- Nunca probar contra la base real ni mostrar el contenido de `.env`.
