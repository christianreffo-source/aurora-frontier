import os,shutil,re,json,zipfile,subprocess
import os as _o
ROOT=_o.path.dirname(_o.path.dirname(_o.path.abspath(__file__)))
SRC=ROOT+'/game/index.html'; SRV=ROOT+'/server'; LIB=ROOT+'/lib'; ICON=ROOT+'/assets/icon.png'
OUT=ROOT+'/dist'; D=OUT+'/af'
shutil.rmtree(OUT,ignore_errors=True); os.makedirs(D+'/lib'); os.makedirs(D+'/data')
import sys;sys.path.insert(0,os.path.dirname(os.path.abspath(__file__)));import i18n;i18n.embed()
s=open(SRC,encoding='utf-8').read()
s=s.replace('https://cdnjs.cloudflare.com/ajax/libs/three.js/r128/three.min.js','lib/three.min.js')
s=re.sub(r'https://cdn\.jsdelivr\.net/npm/three@0\.128\.0/examples/js/(?:loaders|shaders|postprocessing)/','lib/',s)
assert 'http' not in ''.join(re.findall(r'<script src="[^"]*"',s)), 'CDN residuo'
s=s.replace('</head>','<link rel="manifest" href="manifest.webmanifest">\n<link rel="icon" href="icon-192.png">\n<link rel="apple-touch-icon" href="icon-192.png">\n</head>',1)
s=s.replace('</body>','<script>if("serviceWorker" in navigator&&/^https?:$/.test(location.protocol))navigator.serviceWorker.register("sw.js").catch(function(){});</script>\n</body>',1)
open(D+'/index.html','w',encoding='utf-8').write(s)
for f in ['api.php','config.php','account.html']: shutil.copy(f'{SRV}/{f}',f'{D}/{f}')
SECRET=open(ROOT+'/ws_secret.txt').read().strip()
_c=open(D+'/config.php').read().replace("const AF_WS_SECRET = '';","const AF_WS_SECRET = '%s';"%SECRET)
open(D+'/config.php','w').write(_c)
for f in os.listdir(LIB): shutil.copy(f'{LIB}/{f}',f'{D}/lib/{f}')
# icone
for n in (192,512): subprocess.run(['convert',ICON,'-resize',f'{n}x{n}',f'{D}/icon-{n}.png'],check=True)
json.dump({"name":"Aurora Frontier","short_name":"Aurora","start_url":"./","scope":"./","display":"fullscreen","display_override":["fullscreen","standalone"],"orientation":"landscape","background_color":"#02040a","theme_color":"#02040a","icons":[{"src":"icon-192.png","sizes":"192x192","type":"image/png"},{"src":"icon-512.png","sizes":"512x512","type":"image/png","purpose":"any"}]},open(D+'/manifest.webmanifest','w'),indent=1)
open(D+'/sw.js','w').write("self.addEventListener('install',function(){self.skipWaiting()});\nself.addEventListener('activate',function(e){e.waitUntil(self.clients.claim())});\nself.addEventListener('fetch',function(){});\n")
DENY="<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n"
open(D+'/.htaccess','w').write("""# Aurora Frontier - cartella indipendente dal CMS Grav del sito.
# Disattiva le regole di riscrittura ereditate da Grav (altrimenti /af/ finirebbe nel CMS).
<IfModule mod_rewrite.c>
RewriteEngine Off
</IfModule>
Options -Indexes
AddType application/manifest+json .webmanifest

<Files "config.php">
"""+DENY+"""</Files>

<IfModule mod_headers.c>
  Header set X-Content-Type-Options "nosniff"
  Header set Referrer-Policy "same-origin"
  <FilesMatch "\\.(html|php|webmanifest)$">
    Header set Cache-Control "no-cache"
  </FilesMatch>
</IfModule>
""")
open(D+'/data/.htaccess','w').write(DENY)
open(D+'/data/index.html','w').write("")
open(OUT+'/LEGGIMI.txt','w',encoding='utf-8').write("""AURORA FRONTIER - installazione sul sito
=========================================

1) Con il client FTP carica la cartella "af" dentro la cartella pubblica del sito
   (quella dove c'è l'installazione di Grav), in modo che diventi:
       www.kungfulainate.it/af/
   Carica TUTTO, compresi i file che iniziano con il punto (.htaccess).

2) Permessi: la cartella "af/data" deve essere scrivibile dal server (di solito 755;
   se il gioco dice "Cartella dati non scrivibile" metti 775 o 777 su "af/data").

3) Apri https://www.kungfulainate.it/af/  (con la barra finale)
   - "Account" in basso nel menu: registrazione, accesso, backup, cambio password.
   - Dopo l'accesso la partita si salva da sola sul server e la ritrovi da ogni dispositivo.

4) Impostazioni (opzionali) in af/config.php:
   - AF_INVITE_CODE: codice d'invito per registrarsi (utile per giocare solo con gli amici)
   - AF_ALLOW_REGISTER: false per chiudere le registrazioni
   - AF_DATA_DIR: cartella dati fuori dalla parte pubblica del sito (consigliato, se possibile)

UNIVERSO CONDIVISO (spento in questa versione: in config.php AF_SHARED = false)
   Per attivarlo in futuro metti AF_SHARED = true (se config.php esiste gia' sul server, aggiungi la riga a mano).
   Chi ha fatto l'accesso può scegliere "Universo condiviso" nella scheda Galassia:
   stessa mappa per tutti, prezzi di mercato che cambiano con gli scambi di tutti,
   taglie che vince chi arriva prima, classifica e bacheca messaggi alle stazioni.
   - I dati condivisi stanno in af/data/universe.php (e board.php, che è solo una cache).
   - Per ricominciare da zero l'universo (nuova mappa e mercato): cancella af/data/universe.php.
     I piloti vedranno "universo rinnovato" e potranno rientrare (tengono crediti e navi).
   - Nella classifica e nella bacheca compaiono i nomi utente: usa nomi che i giocatori
     siano contenti di mostrare.

TEMPO REALE (piloti degli altri giocatori nello stesso sistema)
   Serve il piccolo server Node del pacchetto "aurora-frontier-render.zip" (gratis su Render).
   Segui la guida: dopo aver creato il servizio su Render copia l'indirizzo wss://... in
   af/config.php -> AF_WS_URL. AF_WS_SECRET e' gia' compilato e deve essere IDENTICO al
   WS_SECRET impostato su Render. Non condividere config.php con nessuno.
   Se AF_WS_URL e' vuoto il gioco funziona normalmente, solo senza i piloti in tempo reale.

Requisiti: PHP 7.4 o superiore, HTTPS attivo. Nessun database.

Se un giocatore dimentica la password: cancella il suo file in af/data/u/ e potrà
ricreare l'account (perde la partita salvata online).

Aggiornare il gioco in futuro: sostituisci solo af/index.html (e gli altri file modificati).
Gli account e i salvataggi stanno in af/data e non vengono toccati.
""")
# zip
z=OUT+'/aurora-frontier-af.zip'
with zipfile.ZipFile(z,'w',zipfile.ZIP_DEFLATED) as zf:
    for root,_,files in os.walk(OUT):
        for f in files:
            full=os.path.join(root,f)
            if full==z: continue
            zf.write(full,os.path.relpath(full,OUT))
print('OK',os.path.getsize(z))

# pacchetto render
RZ=OUT+'/aurora-frontier-render.zip'
W=ROOT+'/ws'
with zipfile.ZipFile(RZ,'w',zipfile.ZIP_DEFLATED) as zf:
    for f in ['server.js','package.json','render.yaml']: zf.write(f'{W}/{f}',f)
    zf.writestr('.gitignore','node_modules\n')
print('RENDER',os.path.getsize(RZ))
