#!/usr/bin/env python3
"""Build public/assets/css/marketing-v2-hero-critical.css: the hero/header rules of
marketing.css + marketing-v2.css, inlined in <head> on v2 pages so the hero does not
repaint (layout shift) when the async stylesheets arrive. Re-run after editing those files:
  python3 deploy/scripts/build-hero-critical-css.py
"""
import os, sys
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
CSS = os.path.join(ROOT, 'public', 'assets', 'css')
if len(sys.argv) == 1:
    sys.argv += [os.path.join(CSS, 'marketing.css'), os.path.join(CSS, 'marketing-v2.css'), os.path.join(CSS, 'marketing-v2-hero-critical.css')]
import re
src = "\n".join(open(p, encoding="utf-8").read() for p in sys.argv[1:-1])
src = re.sub(r'/\*.*?\*/', '', src, flags=re.S)
TOK = re.compile(r'ymo-hero|ymo-v2-hero|ymo-v2-eyebrow|md-chip|ymo-navbar|ymo-topbar|ymo-offer-strip')
def blocks(s):
    i, n, out = 0, len(s), []
    while i < n:
        j = s.find('{', i)
        if j < 0: break
        head = s[i:j].strip()
        depth, k = 1, j+1
        while k < n and depth:
            if s[k] == '{': depth += 1
            elif s[k] == '}': depth -= 1
            k += 1
        out.append((head, s[j+1:k-1]))
        i = k
    return out
def keep_rule(sel):
    sels = [x.strip() for x in sel.split(',')]
    if any(x == '.ymo-theme-v2' or x == ':root' for x in sels): return True
    return bool(TOK.search(sel))
def mini(s): return re.sub(r'\s+', ' ', s).replace(' {','{').replace('{ ','{').replace('; ',';').replace(': ',':').strip()
out = []
for head, body in blocks(src):
    if head.startswith('@media') or head.startswith('@supports'):
        inner = [ (h,b) for h,b in blocks(body) if keep_rule(h)]
        if inner: out.append(mini(head)+'{'+''.join(mini(h)+'{'+mini(b)+'}' for h,b in inner)+'}')
    elif head.startswith('@'):
        continue
    elif keep_rule(head):
        out.append(mini(head)+'{'+mini(body)+'}')
css = ''.join(out)
# Icon font: until Material Symbols loads, ligature names ("location_on") render as wide text
# and push content around. Material icons are 1em square, so clip to that.
css += '.mi{width:1em;min-width:1em;overflow:hidden;flex-shrink:0}'
# Desktop nav dropdowns are hidden by Bootstrap, which loads async; hide them until then.
css += '.dropdown-menu{display:none}'
# Bootstrap's horizontal desktop nav list (same async reason).
css += '.navbar-nav{display:flex;flex-direction:column;padding-left:0;margin-bottom:0;list-style:none}@media (min-width:992px){.navbar-expand-lg .navbar-nav{flex-direction:row}}'
open(sys.argv[-1],"w",encoding='utf-8').write(css+'\n')
print(len(css), 'bytes,', len(out), 'blocks')
