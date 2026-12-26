import re,os
ROOT=os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
import sys;sys.path.insert(0,os.path.dirname(os.path.abspath(__file__)));import i18n;i18n.embed()
s=open(ROOT+'/game/index.html').read()
def rep(m):
    name=m.group(1).rsplit('/',1)[1]
    js=open(ROOT+'/lib/'+name).read().replace('</script','<\\/script')
    return '<script>/* '+name+' */\n'+js+'\n</script>'
s=re.sub(r'<script src="(https://[^"]+)"></script>',rep,s)
os.makedirs(ROOT+'/dist',exist_ok=True)
open(ROOT+'/dist/aurora-frontier-solo.html','w').write(s)
os.makedirs(ROOT+'/docs',exist_ok=True)
open(ROOT+'/docs/index.html','w').write(s)
open(ROOT+'/docs/privacy.html','w').write(open(ROOT+'/game/privacy.html').read())
print('dist/aurora-frontier-solo.html + docs/index.html',len(s))
