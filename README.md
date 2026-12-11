# Aurora Frontier

Gioco spaziale da browser in un solo file HTML: esplora una galassia procedurale, commercia tra le stazioni, incassa taglie e combatti contro i Corsari di Kharn. Universo originale con quattro fazioni: Lega Stellare, Velari, Corsari di Kharn e Indipendenti.

**▶ Gioca:** https://christianreffo-source.github.io/aurora-frontier/
(versione giocatore singolo; il salvataggio resta nel browser)

Funziona su PC (mouse e tastiera) e su telefono in orizzontale (comandi touch). Il menu permette di scegliere la qualità grafica.

## Caratteristiche
- Galassia procedurale con salti a curvatura, carburante, scansione dei pianeti
- Mercato dinamico, reputazione con le fazioni, bacheca delle taglie
- 10 navi acquistabili, moduli, phaser e siluri a ricerca
- Grafica "Aurora": cielo con aurore animate, cel-shading con contorni, bloom HDR, musica procedurale
- Facoltativi, con un server: account, salvataggi online, universo condiviso e piloti in tempo reale

## Struttura
| Cartella | Contenuto |
|---|---|
| `game/index.html` | il gioco (HTML + CSS + JS, Three.js r128) |
| `docs/` | build per GitHub Pages (librerie incluse, funziona offline) |
| `server/` | backend PHP 8 senza database: account, salvataggi, universo condiviso |
| `ws/` | server Node.js WebSocket per il tempo reale (es. Render free) |
| `lib/` | copie locali di Three.js e post-processing |
| `tools/` | `build.py` (pacchetto per hosting PHP via FTP), `build_solo.py` (file singolo + `docs/`) |

## Comandi
```bash
python3 tools/build_solo.py          # dist/aurora-frontier-solo.html e docs/index.html
python3 tools/build.py               # dist/af/ e zip per il sito PHP
cd dist/af && php -S 127.0.0.1:8000  # prova locale con account
```

Il segreto per il tempo reale (`ws_secret.txt`, `AF_WS_SECRET` in `config.php`) non va mai pubblicato: è escluso da git.
