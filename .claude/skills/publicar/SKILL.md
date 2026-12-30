---
name: publicar
description: Usar al hacer commit o push en CFlow, y al comprobar un despliegue. Un push a main publica en producción.
---

# Publicar

1. Antes del commit: ¿lleva su novedad? (skill `novedades`). Archivos nuevos con `git add`.
2. Commits lógicos en local.
3. **Preguntar antes de cada `git push`**: cada permiso vale solo para ese push. Sin etiquetas.
4. El push corre las pruebas y sube por FTP lo versionado (`bin/build-deploy.py`; no suben `tests`, `bin`,
   `database`, `docs`, `.claude` ni los `.md`). El FTP no borra archivos.
5. Esperar a que GitHub Actions termine bien y comprobar la web con un navegador (el hosting bloquea `curl`).
6. Decir qué migraciones quedan por correr en phpMyAdmin.

El hosting mete una comprobación anti-robots que pierde el cuerpo de los POST hechos con formularios: cerrar
sesión y las descargas van por GET.
