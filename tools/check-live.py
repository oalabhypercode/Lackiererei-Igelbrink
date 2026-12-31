#!/usr/bin/env python3
"""Prüft die hochgeladene Website: Seiten, Weiterleitungen, Sicherheits-Header, 404, gesperrte Dateien und den Nachweis
des geprüften Stands (.well-known/notetree-business.json, für „Live schalten“ in service.oalab.de).

Aufruf im Projektordner, zuerst mit der Testadresse von Netcup, nach der DNS-Umstellung mit der echten Domain:
    python tools/check-live.py https://lackiertechnik-igelbrink.de
Optional mit fester IP, bevor die DNS-Einträge umgestellt sind (nur HTTP, weil das Zertifikat noch fehlt):
    python tools/check-live.py http://lackiertechnik-igelbrink.de --ip 1.2.3.4

Rückgabewert 0 = alles in Ordnung, 1 = Abweichungen. Das Skript ändert nichts."""
import http.client, os, re, ssl, sys
from urllib.parse import urljoin, urlsplit

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
UMLEITUNGEN = {
    '/services/': '/service', '/leistungen/': '/service',
    '/leistungen/unfallinstandsetzung/': '/unfallinstandsetzung', '/leistungen/wohnmobil-service/': '/wohnmobil-service',
    '/leistungen/unterbodenschutz/': '/unterbodenschutz', '/leistungen/oldtimerlackierung/': '/oldtimerlackierung',
    '/karmann-chia-cabriolet/': '/karmann-ghia-cabriolet', '/kopie-datenschutz/': '/vertrag-widerrufen',
    '/porsche-356/': '/projekte', '/2025/03/10/porsche-356/': '/projekte', '/startseite/': '/',
    '/sitemap_index.xml': '/sitemap.xml', '/index.html': '/', '/kontakt.html': '/kontakt', '/kontakt/': '/kontakt',
}
GESPERRT = ['/gibtsnicht', '/gibtsnicht.html', '/tools/check-live.py', '/bilder-uebersicht.html', '/bilder-uebersicht',
            '/_redirects', '/_headers', '/DESIGN.md', '/.htaccess', '/.git/config', '/assets/', '/assets/img/', '/404.html', '/igelbrink-formular.php']
HEADER = {'content-security-policy': "default-src 'self'", 'x-content-type-options': 'nosniff', 'x-frame-options': 'DENY',
          'referrer-policy': 'strict-origin-when-cross-origin', 'permissions-policy': 'camera=()'}


def holen(basis, pfad, ip=None):
    u = urlsplit(basis)
    port = u.port or (443 if u.scheme == 'https' else 80)
    if u.scheme == 'https':
        c = http.client.HTTPSConnection(u.hostname, port, timeout=20, context=ssl.create_default_context())
    else:
        c = http.client.HTTPConnection(ip or u.hostname, port, timeout=20)
    try:
        c.request('GET', pfad, headers={'Host': u.netloc, 'User-Agent': 'check-live', 'Accept-Encoding': 'identity'})
        r = c.getresponse()
        kopf = {}
        for k, v in r.getheaders():
            kopf.setdefault(k.lower(), []).append(v)
        return r.status, kopf, r.read()
    finally:
        c.close()


def main():
    args = [a for a in sys.argv[1:] if a != '--ip']
    ip = sys.argv[sys.argv.index('--ip') + 1] if '--ip' in sys.argv else None
    args = [a for a in args if a != ip]
    if len(args) != 1 or not args[0].startswith('http') or (ip and args[0].startswith('https')):
        sys.exit(__doc__)
    basis, fehler, anzahl = args[0].rstrip('/'), [], 0

    def pruefe(ok, text):
        nonlocal anzahl
        anzahl += 1
        if not ok:
            fehler.append(text)

    seiten = [urlsplit(x).path or '/' for x in re.findall(r'<loc>([^<]+)', open(os.path.join(ROOT, 'sitemap.xml'), encoding='utf-8').read())]
    dateien = set()
    for p in seiten:
        s, k, inhalt = holen(basis, p, ip)
        pruefe(s == 200 and 'text/html' in k.get('content-type', [''])[0], f'{p}: Status {s} statt 200')
        if s == 200:
            dateien |= set(re.findall(r'(?:src|href)="/?((?:assets|css|js)/[^"?#]+(?:\?v=\d+)?)"', inhalt.decode('utf-8', 'replace')))
    for p in sorted(dateien):
        s, k, _ = holen(basis, '/' + p, ip)
        pruefe(s == 200, f'/{p}: Status {s} statt 200')
    for von, nach in UMLEITUNGEN.items():
        s, k, _ = holen(basis, von, ip)
        ziel = urlsplit(urljoin(basis + von, k.get('location', [''])[0])).path
        pruefe(s == 301 and ziel == nach, f'{von}: {s} nach {ziel or "–"} statt 301 nach {nach}')
    for p in GESPERRT:
        s, k, inhalt = holen(basis, p, ip)
        pruefe(s == 404, f'{p}: Status {s} statt 404')
    s, k, inhalt = holen(basis, '/gibtsnicht', ip)
    pruefe(b'Lackiertechnik Igelbrink' in inhalt, '/gibtsnicht: eigene 404-Seite fehlt')
    for p in ('/', '/kontakt', '/css/components.css'):
        s, k, _ = holen(basis, p, ip)
        for h, soll in HEADER.items():
            w = k.get(h, [])
            pruefe(len(w) == 1 and soll in w[0], f'{p}: Header {h} ' + ('fehlt' if not w else 'doppelt' if len(w) > 1 else f'falsch ({w[0][:60]})'))
        if basis.startswith('https'):
            w = k.get('strict-transport-security', [])
            pruefe(len(w) == 1, f'{p}: Header strict-transport-security ' + ('fehlt' if not w else 'doppelt'))
    nachweis = os.path.join(ROOT, '.well-known', 'notetree-business.json')
    if os.path.isfile(nachweis):
        s, k, inhalt = holen(basis, '/.well-known/notetree-business.json', ip)
        pruefe(s == 200 and inhalt == open(nachweis, 'rb').read(), f'Nachweisdatei: Status {s} oder anderer Stand als im Projektordner')
    s, k, inhalt = holen(basis, '/formular.php', ip)
    pruefe(s == 405 and b'<?php' not in inhalt, f'/formular.php: Status {s} statt 405, PHP läuft nicht richtig')
    s, k, _ = holen(basis, '/llms.txt', ip)
    pruefe('utf-8' in k.get('content-type', [''])[0].lower(), '/llms.txt: Zeichensatz UTF-8 fehlt')

    for f in fehler:
        print('FEHLER  ' + f)
    print(f'{anzahl} Prüfungen, {len(fehler)} Fehler – {basis}')
    sys.exit(1 if fehler else 0)


if __name__ == '__main__':
    main()
