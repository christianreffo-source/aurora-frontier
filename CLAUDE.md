# Aurora Frontier

Gioco spaziale da browser stile Star Trek Online, universo originale (Lega Stellare, Velari, Corsari di Kharn, Indipendenti): esplorazione, commercio, taglie, combattimento.
Autore: Chris. Rispondi in italiano, in modo conciso. Gioca su PC Linux Mint (NVIDIA) e su telefono in orizzontale: ogni modifica deve restare fluida su mobile.

## Struttura
- `game/index.html` — TUTTO il gioco in un solo file (HTML+CSS+JS, ~3500 righe). Three.js **r128** da CDN (script tag in testa).
- `lib/` — copie locali di Three r128 + EffectComposer, RenderPass, ShaderPass, UnrealBloomPass, CopyShader, LuminosityHighPassShader, GLTFLoader (usate dai pacchetti).
- `server/` — backend PHP 8 senza database (file JSON in `data/`): `api.php` (account, salvataggi, universo condiviso, token WebSocket), `config.php`, `account.html`.
- `ws/` — server Node `ws` per il tempo reale (da pubblicare su Render free): `server.js`, `package.json`, `render.yaml`.
- `tools/build.py` — crea `dist/af/` + `dist/aurora-frontier-af.zip` (sito, cartella `af` via FTP) e `dist/aurora-frontier-render.zip`.
- `tools/build_solo.py` — crea `dist/aurora-frontier-solo.html` (singolo file offline, librerie incorporate).
- `assets/` — icona e font (Orbitron 700, Exo 2 400/600/800, woff2) per il restyling grafico.
- `ws_secret.txt` — segreto HMAC condiviso PHP↔Node. **Non committare, non pubblicare.**

## Comandi
- Prova rapida: `python3 tools/build_solo.py && xdg-open dist/aurora-frontier-solo.html`
- Server locale con account: `python3 tools/build.py && cd dist/af && php -S 127.0.0.1:8000` → http://127.0.0.1:8000/index.html
- Controllo sintassi JS: `awk '/<script>$/{f=1;next}/<\/script>/{f=0}f' game/index.html > /tmp/chk.js && node --check /tmp/chk.js`
- Server tempo reale locale: `cd ws && npm install && WS_SECRET=$(cat ../ws_secret.txt) PORT=8201 ALLOWED_ORIGINS=http://127.0.0.1:8000 node server.js`

## Hosting
- Sito: www.kungfulainate.it/af (CMS Grav nella radice, non toccarlo). Solo FTP, niente SSH.
- `config.php`: `AF_SHARED=false` = giocatore singolo (account e salvataggi attivi). `true` = universo condiviso. `AF_WS_URL` (wss://…onrender.com) + `AF_WS_SECRET` (= WS_SECRET su Render) per i piloti in tempo reale.
- Render free si addormenta dopo 15 min (prima connessione ~1 min). Alternativa valutata: Cloudflare Durable Objects (richiede riscrivere il server).

## Nomi globali da non riusare (collisioni già capitate)
`ACC` = array colori accento · `AFA` = stato account · `SH` = universo condiviso (`SH.rt` flag tempo reale, `SH.mp` cache mercato) · `MUS` musica · `MPX` tempo reale · `G` salvataggio (localStorage `aurora_frontier_v1`) · `F` stato esplorazione · `P` nave giocatore · `MAT` materiali · `QUAL`/`QI` preset qualità.

## Grafica attuale
Bloom HDR (UnrealBloomPass) + FinalShader (CA, vignetta, grana), ombre, MSAA, cielo procedurale (`SKY_F`), pianeti shader (`PLANET_F`, luci città, tramonto), nubi, anelli. Effetti: `boom` + onda d'urto + detriti, bolla scudo, tunnel di salto (`WARP`), scafo con texture procedurale e luci di navigazione, stazione con ruota rotante.

## Lavoro in corso
Rifacimento completo della grafica, stile "Aurora": cielo con nastri di aurora animati e corona solare; cel-shading globale patchando `THREE.ShaderLib.standard` (bande di luce + rim light teal/viola); contorni a inchiostro (inverted hull, spessore costante in pixel, spenti in qualità Bassa) avvolgendo makePlayerShip/makeEnemyShip/makeStation/mpBuild e le rocce; pianeti con luce a bande; color grading ACES + split toning viola/caldo; HUD ridisegnato (font incorporati base64 da `assets/`, pannelli in vetro con bordo a gradiente aurora, bottoni smussati, sfondo menu con aurora CSS animata). Mantenere un'opzione qualità Bassa leggera per il telefono.

## Regole
- Backup prima di modifiche grandi; dopo ogni modifica controllo sintassi e prova in browser senza errori in console.
- Non cambiare il formato del salvataggio senza migrazione.
- Dopo le modifiche rigenerare i pacchetti con `tools/build.py` / `tools/build_solo.py`.
