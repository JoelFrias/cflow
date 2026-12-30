#!/usr/bin/env python3
"""Copia a una carpeta limpia solo lo que debe publicarse (archivos versionados en git, sin tests,
dependencias de desarrollo ni docs) y escribe deploy-manifest.json (ruta -> tamaño esperado),
que usa deploy-check.php para comprobar el servidor. Uso: bin/build-deploy.py <carpeta_destino>"""
import json, os, re, shutil, subprocess, sys

dest = sys.argv[1] if len(sys.argv) > 1 else '_deploy'
SKIP = re.compile(
    r'(^|/)\.git'                                   # .git*, .github/
    r'|^\.claude/'                                   # instrucciones para Claude Code
    r'|^(tests|bin|vendor|database|docs)/'
    r'|^config/database\.php$'
    r'|^third_party/fpdf/(doc|tutorial|makefont)/'
    r'|^third_party/fpdf/[^/]*\.(htm|css|txt)$'
    r'|^\.env'
    r'|\.md$'
    r'|^(composer\.(json|lock)|phpunit\.xml(\.dist)?)$'
    r'|^_deploy/'
)

files = [f for f in subprocess.check_output(['git', 'ls-files']).decode().split('\n') if f and not SKIP.search(f)]
shutil.rmtree(dest, ignore_errors=True)
manifest = {}
for f in files:
    target = os.path.join(dest, f)
    os.makedirs(os.path.dirname(target), exist_ok=True)
    shutil.copyfile(f, target)
    manifest[f] = os.path.getsize(f)
manifest.pop('deploy-manifest.json', None)
with open(os.path.join(dest, 'deploy-manifest.json'), 'w') as fh:
    json.dump(manifest, fh, indent=0)
print(f'{len(files)} archivos preparados en {dest}/')
