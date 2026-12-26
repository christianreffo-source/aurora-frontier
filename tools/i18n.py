"""Inserisce i18n/strings.txt in game/index.html (tra i segnaposto I18N). Chiamato dai build."""
import os,re
ROOT=os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
def embed():
    L=[l.strip() for l in open(ROOT+'/i18n/strings.txt') if l.strip() and not l.startswith('//')]
    for l in L:
        p=l.split(' ¦ ')
        assert len(p)==4,'riga senza 4 lingue: '+l
        assert '`' not in l and '${' not in l,l
        for q in p[1:]: assert q.count('{}')==p[0].count('{}') and q.count('#')==p[0].count('#'),'segnaposto diversi: '+l
    f=ROOT+'/game/index.html';s=open(f).read();a,b='/*I18N-BEGIN*/','/*I18N-END*/'
    i=s.index(a)+len(a);j=s.index(b)
    n=s[:i]+'String.raw`'+'\n'.join(l.replace(' ¦ ','¦') for l in L)+'`'+s[j:]
    if n!=s: open(f,'w').write(n)
    return len(L)
if __name__=='__main__': print(embed(),'frasi')
