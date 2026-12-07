# SPDX-License-Identifier: GPL-3.0-or-later
"""Exercise actual PHP export routes with CLI-only Moodle test doubles."""
import base64, html, io, json, os, re, subprocess, sys, zipfile
from pathlib import Path
from urllib.parse import parse_qs, urlparse
php = sys.argv[1:] or ['php']
root = Path(__file__).resolve().parent
results = []
output = Path(os.environ['CUBEREADER_TEST_OUTPUT']) if os.environ.get('CUBEREADER_TEST_OUTPUT') else None
if output: output.mkdir(parents=True, exist_ok=True)
def run(case, download='', batch=''):
    p = subprocess.run(php + [str(root / 'export_preflight_standalone.php'), case, download, batch], text=True, capture_output=True, check=False)
    assert p.returncode == 0, f'Export route failed ({case}): {p.stderr}'
    assert not p.stderr, p.stderr
    return p.stdout

def passed(name): results.append({'name': name, 'status': 'PASS'})
empty = run('empty')
assert 'Подготви речника' in empty and 'download=zip' not in empty
passed('empty dictionary gives preparation link rather than a Moodle exception')
draft = run('draft')
assert 'download=zip' in draft and 'cr-auto-start' in draft
assert 'Карти: 1 · Редакторски проверени: 0 · Автоматични: 1 · TTS записи: 1' in draft
passed('draft-only editorial dictionary can be exported without individual approval')
draft_package = json.loads(run('draft', 'zip'))
assert draft_package['download'].endswith('.zip')
passed('direct export of unreviewed cards downloads a real package')
mixed = run('mixed')
assert 'Карти: 3 · Редакторски проверени: 2 · Автоматични: 1 · TTS записи: 2' in mixed
assert 'Редакторското одобрение не ограничава TTS пакета' in mixed
batch = re.search(r'batch=([a-zA-Z0-9_]+)', mixed).group(1)
passed('mixed dictionary reports exact reviewed, draft and deduplicated recording counts; ignores stale entries')
json_response = json.loads(run('mixed', 'json', batch))
manifest = json.loads(base64.b64decode(json_response['bytes']))
assert len(manifest['items']) == 2 and {item['text'] for item in manifest['items']} == {'shy', 'recently'}
passed('JSON download contains every current card and excludes old source versions')
zip_response = json.loads(run('mixed', 'zip', batch))
with zipfile.ZipFile(io.BytesIO(base64.b64decode(zip_response['bytes']))) as z:
    zipped_manifest = json.loads(z.read('tts-manifest.json'))
    mapping = json.loads(z.read('cubereader-audio-map.json'))
    assert set(z.namelist()) == {'tts-manifest.json', 'cubereader-audio-map.json', 'cubereader-pronunciation-review.json', 'README.txt'}
    assert zipped_manifest == manifest
    assert mapping['items'][0]['filename'] == manifest['items'][0]['filename']
passed('ZIP and JSON from the same preflight use identical versioned filenames and metadata')
changed = run('changed', 'zip', batch)
assert 'Картите или настройките са променени' in changed and 'download=zip' in changed
passed('stale export after card edits requires a fresh package rather than mismatched filenames')
legacy = run('legacy')
assert 'Карти: 1 · Редакторски проверени: 0 · Автоматични: 1 · TTS записи: 1' in legacy and 'download=zip' in legacy
passed('legacy non-editorial mode still permits draft exports')
malformed = run('mixed', 'zip', '../invalid')
assert 'Картите или настройките са променени' in malformed
passed('malformed batch values never enter export filenames')
if output:
    for name, content in [('export-empty', empty), ('export-draft', draft), ('export-mixed', mixed)]:
        (output / (name + '.html')).write_text(content)
print(json.dumps({'type': 'Actual export.php with Moodle page and DB doubles', 'results': results}, ensure_ascii=False, indent=2))
