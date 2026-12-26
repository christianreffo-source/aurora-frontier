# Aurora Frontier

Gioco spaziale da browser stile Star Trek Online, universo originale (Lega Stellare, Velari, Corsari di Kharn, Indipendenti): esplorazione, commercio, taglie, combattimento.
Autore: Chris. Rispondi in italiano, in modo conciso. Gioca su PC Linux Mint (NVIDIA) e su telefono in orizzontale: ogni modifica deve restare fluida su mobile.

## Struttura
- `game/index.html` — TUTTO il gioco in un solo file (HTML+CSS+JS, ~3500 righe). Three.js **r128** da CDN (script tag in testa).
- `lib/` — copie locali di Three r128 + EffectComposer, RenderPass, ShaderPass, UnrealBloomPass, CopyShader, LuminosityHighPassShader, GLTFLoader (usate dai pacchetti).
- `server/` — backend PHP 8 senza database (file JSON in `data/`): `api.php` (account, salvataggi, universo condiviso, token WebSocket), `config.php`, `account.html`.
- `ws/` — server Node `ws` per il tempo reale (da pubblicare su Render free): `server.js`, `package.json`, `render.yaml`.
- `tools/build.py` — crea `dist/af/` + `dist/aurora-frontier-af.zip` (sito, cartella `af` via FTP) e `dist/aurora-frontier-render.zip`.
- `tools/build_solo.py` — crea `dist/aurora-frontier-solo.html` e `docs/index.html` (singolo file offline per GitHub Pages, librerie incorporate).
- `docs/` — build pubblicata da GitHub Pages (non modificare a mano).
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
`ACC` = array colori accento · `AFA` = stato account · `SH` = universo condiviso (`SH.mp` cache mercato, `SH.nick` nome pilota) · `FDB` Realtime Database · `MUS` musica · `MPX` tempo reale · `G` salvataggio (localStorage `aurora_frontier_v1`) · `F` stato esplorazione · `P` nave giocatore · `MAT` materiali · `QUAL`/`QI` preset qualità.

## Grafica attuale (stile "Aurora", completato)
Cielo procedurale `SKY_F` con nastri di aurora animati (`SKYT` = tempo), nebulose con polvere, stelle scintillanti, corona solare. Cel-shading globale patchando `THREE.ShaderLib.standard` (bande di luce + rim teal/viola). Contorni a inchiostro `inkify()`/`INK_MAT` (inverted hull, spenti in qualità Bassa) su navi, stazione, ghost multiplayer e rocce. Pianeti `PLANET_F` con luce a bande, luci città, tramonto. FinalShader: ACES + split toning viola/caldo + vignetta viola. Effetti: `boom` + onda d'urto + detriti, bolla scudo, tunnel `WARP`, luci di navigazione. HUD: font Orbitron/Exo 2 in base64, pannelli vetro con bordo gradiente aurora, bottoni smussati, barre a segmenti, aurora CSS nel menu. In qualità Bassa: niente contorni, un solo nastro di aurora.

## Prestazioni
- Telefono/tablet (`TOUCH`): i preset `QUAL` vengono limitati all'avvio (pixel ratio ≤1.5, niente MSAA, ombre ≤1024, nebulose OCT ≤4, meno particelle).
- Risoluzione dinamica `DRS` + `effPR()`: sotto 45 fps riduce i pixel (fino al 55%), sopra 57 fps per 3 s li ripristina. Poi interviene il vecchio adattamento che scala di un livello sotto 28 fps.
- Cielo: 3 nastri di aurora solo con OCT>4 (Alto/Ultra su PC), altrimenti 1.

## Interfaccia
- Tema "bianco" (blocco CSS `stile Aurora "bianco"`): argento/ghiaccio, bottoni primari bianchi con testo scuro, tocchi di verde acqua; niente fucsia.

## Lingue
- Italiano, inglese, francese, tedesco. Il codice resta scritto in italiano: `tr()` + MutationObserver (`I18`, spento in italiano) traducono i testi a schermo dalla tabella `i18n/strings.txt` (`IT ¦ EN ¦ FR ¦ DE`, `#` = numero, `{}` = testo variabile), inserita in `game/index.html` da `tools/i18n.py` (lo chiamano i build).
- **Ogni testo nuovo o modificato va aggiunto alla tabella nelle 4 lingue.** Le frasi separate da " · " si traducono pezzo per pezzo. Testi mancanti: `I18.miss=new Set()` in console.
- Testi scritti dai giocatori (nomi, chat, privati): dentro un elemento `data-nt`, `fsToast(t,true)`. Canvas e `confirm()`: chiamare `tr()` a mano.
- Lingua in localStorage `aurora_lang`; al primo avvio quella del browser, altrimenti inglese. Diario salvato sempre in italiano.

## Governi e pericolo dei sistemi
- `GOV` (11 tipi: Federazione pacifica, Repubblica, Protettorato aziendale, Teocrazia, Avamposto di frontiera, Dittatura con ribelli, Guerra civile, Anarchia, Zona in quarantena, Covo di pirati, Spazio selvaggio), scelti in modo deterministico da `sysGov(s)` con pesi per fazione `GOVW` (stream `ihash(...,31)`, non tocca il salvataggio). Alba = Repubblica.
- `sysDanger` = fazione + distanza + reputazione Kharn + `gov.d`; `dangerLv` 0..5 mostrato con pallini (`govLine`) su mappa, scheda Galassia, HUD, attracco e avviso all'arrivo.
- Effetti: `pol` (probabilità e rapidità della polizia, 0 = nessuna), `strict` (contrabbando vietato anche fuori Lega/Velari, multe ×1,6), `black` (niente merci illegali), `rebels` → `spawnRebelBattle` (polizia del regime contro ribelli, +55 cr e reputazione), `swarm` → `spawnSwarm` (Vespe-drone, +25 cr l'una, +120 a sciame finito), `boss` → signore dei pirati nei covi (+600 cr). Frequenza incontri più alta nei sistemi pericolosi.

## Navi
- **Stile navi**: fantascienza militare "vissuta", disegni originali ispirati a mezzi reali (portaerei, jet, sommergibili, cargo). Mai copiare navi riconoscibili di serie/film. Fatte tutte e 10. Egida = corazzata (niente portaerei: il gioco non lancia caccia autonomi). Le forme riflettono le statistiche (stiva, siluri, serbatoio).
- Kit industriale: `loft()`/`hull()` (scafi a sezioni ottagonali), `wornMat()` (pannelli, sporco e colature nello shader), `IM()` materiali `MAT.i*`, `iPaint` colore di reparto, `iBell` ugelli, `iTurret`, `iBig` (torre tripla), `iBox` container, `iTubes` lanciasiluri, `iTruss` traliccio, `IM7()` materiali extra, `iPipe`, `iClutter`, `iDecal` sigle. `m.userData.nav` = posizioni luci. `bakeShip()` unisce i pezzi per materiale (poche draw call).
- Giocatore: 10 modelli (`SHIPS` + `build*`). Kit dettagli condiviso: `kNac` (gondola), `kCockpit`, `kWin`, `kTurret`, `kAnt`, `kRCS`, `kRadiator`, `kGreeble`, materiali `MAT.k*` creati da `KM()`. Helper `pz()`/`finZ()` per scrivere le sagome in coordinate z reali (prua verso -z).
- Cantiere: pulsante 👁 (`ACT.pview`, `UI.pv`) mostra in 3D una nave non posseduta. Visore `INS` + elemento `#spin` (dietro la lista, solo con `#screen.hang`): trascina = ruota con inerzia, pizzico/rotella = zoom, dopo 8 s riparte il giro automatico (`updOrbit`). Il corsaro accanto alla nave compare solo con un GLB nemico personalizzato.
- Nemici (Corsari di Kharn): mezzi civili rubati e corazzati, asimmetrici, ruggine + rosso. `ENEMY_VAR` sceglie tra Dart/Vipera/Vespa (scout) e Raider/Bruto/Mietitore (raider); `buildFlagship` per il boss; `buildPolice` motovedetta. Ogni modello è avvolto in `eBake()` (costruito e unito una volta, poi clonato). Kit: `EM()` materiali `MAT.eH/eH2/eP/eB/pW/pB`, `eBell`, `eBox`, `eGun`, `eTur`, `eJunk`, `eSaw`.
- Mercantili: `buildMerchant` sceglie tra `buildMercBox` (portacontainer), `buildMercTank` (cisterna), `buildMercBulk` (rinfusiera). Motori azzurri = civili/polizia, arancioni = pirati.
- Stazioni: `makeStation(fac,lv)` → `staModel` (cache `_sta`, max 4 modelli, colori della fazione, `wheel` = parte rotante, `lights`). Livello da `sysDev(s)` (governo + distanza + hash 47, non salvato; Alba = 3): 0 covo di relitti, 1 avamposto su asteroide, 2 piattaforma industriale, 3 porto spaziale, 4 metropoli orbitale. Nomi in `STN`, riga UI `devLine`. Tutto entro raggio 48 (collisione). Solo estetica: prezzi e servizi non dipendono dal livello.
- Niente texture a griglia sui materiali scuri (`MAT.dark`, `MAT.eDark`): stonava.

## Audio
- Grafo in `audioGraph()`: compressore master, riverbero a convoluzione (IR generata 5 s), delay ping-pong stereo sincronizzato al tempo, bus `AU.mus` e `AU.fx`.
- Musica adattiva (`MUS`, `MOODS`, `PROGS`, `musicBar`): umori menu / explore / combat / dock scelti in `musicUpdate`; strati pad, coro, basso, arpeggio, lead melodico generativo, campane FM, batteria (cassa, rullante, hi-hat, taiko), stab, riser. Cambi di tonalità e progressione ogni 8/16 battute. Qualità Bassa = meno voci.
- Effetti `sfx.*` stratificati (phaser, siluro, esplosione, colpo, UI, conferma, salto) + rombo motore continuo `engUpdate` legato a velocità/acceleratore/boost.

## Account e salvataggi online (Firebase)
- Progetto Firebase `aurora-frontier-50bb9` (account Google di Chris, piano Spark gratuito). Config in `FB_CFG` dentro `game/index.html` (non è segreta).
- Auth: Email/password + Google. Domini autorizzati: localhost, christianreffo-source.github.io.
- Firestore (eur3): documento `saves/{uid}` con campi `g` (salvataggio JSON come stringa, <400 KB), `rev`, `t`, `v`, `name`. Regole: ogni utente legge/scrive solo il proprio documento, tutto il resto chiuso.
- Nel gioco: `FBX` + `fbCall()` sostituiscono `api.php` per le azioni me/load/save (stessa interfaccia di `afCall`, quindi accPull/accPush invariati). Finestra account interna: `accModal()`.
- SDK Firebase compat 11.10.0 da gstatic (copie in `lib/`, incorporate da `build_solo.py`).
- **Multiplayer (Realtime Database, europe-west1)**: regole in `firebase/database.rules.json` (da incollare nella console a ogni modifica). Codice `FDB`/`MPX`/`rtCall`. Nodi: `pil/{uid}` nome pilota pubblico (`SH.nick`, scelto con `nickAsk`, mai da email/Google), `on/{uid}` = nome (presenza), `room/{sistema}/{uid}` = `n,d,a,p` (posa CSV) `,f` (ultimo colpo CSV), `chat` + `ct` (freno 1,5 s), `mk` mercato, `cl` taglie, `bd` classifica. `pm/{uid}` casella privata (leggibile solo dal proprietario, il mittente ne tiene copia nella propria, ultimi 80), `blk/{uid}` piloti bloccati (fatto valere dalle regole). Finestra messaggi `mpChat(true,tab)` / oggetto `PM`; `[data-pm]` su un nome apre il privato. `fb` suggerimenti (`fbkOpen/fbkSend`, anche senza account, freno globale `fbg`), letti nel gioco dal gestore con `fbkRead` se `adm/{uid}` = true (si imposta solo dalla console). Galassia comune `UNI_SEED`. Posizioni 4/s solo se c'è qualcun altro; a riposo si scollega (piano gratuito: 100 connessioni, 360 MB/giorno). I nemici restano locali a ogni giocatore; i colpi altrui sono solo visivi. `UNI_SEED` diverso = universo nuovo.
- Se il database non risponde `SH.ok` resta false e il gioco è solo giocatore singolo.
- kungfulainate.it verrà dismesso: `server/` e `ws/` restano solo come riferimento.

## Privacy
- `game/privacy.html` (4 lingue, pubblicata in `docs/privacy.html`) si genera con `python3 tools/privacy_gen.py`. **Se cambiano i dati raccolti o i servizi usati, aggiornarla** (testi e data). Contatto provvisorio = Issues di GitHub: sostituirlo con l'email quando Chris crea il sito; valutare allora nome completo del titolare.
- `accDelete()` cancella chat, privati, blocchi, taglie (anonimizzate), classifica, nome, salvataggio e account: ogni nuovo nodo con dati personali va aggiunto lì e nelle regole.

## GitHub
- Repo: https://github.com/christianreffo-source/aurora-frontier (ramo `main`).
- GitHub Pages dalla cartella `/docs` → https://christianreffo-source.github.io/aurora-frontier/ (solo giocatore singolo, salvataggio nel browser).
- Licenza: nessuna (tutti i diritti riservati) finché Chris non decide diversamente.

## Regole
- Backup prima di modifiche grandi; dopo ogni modifica controllo sintassi e prova in browser senza errori in console.
- Non cambiare il formato del salvataggio senza migrazione.
- Dopo le modifiche rigenerare i pacchetti con `tools/build.py` / `tools/build_solo.py` (quest'ultimo aggiorna anche `docs/index.html`).
- Ogni modifica va poi committata e pubblicata su GitHub (`main`), dopo aver verificato che `ws_secret.txt` e segreti in `config.php` non siano inclusi.
