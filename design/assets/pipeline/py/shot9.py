"""Screenshot an HTML file with the box Chrome.  usage: shot.py page.html out.png [width=1440] [scale=1]
Fonts/blender assets resolve relative to the HTML file (build/html/fonts, build/html/blender)."""
import sys,time,os
CHROME=os.environ.get('HW_CHROME','/usr/bin/google-chrome')
from playwright.sync_api import sync_playwright
src,out=os.path.abspath(sys.argv[1]),sys.argv[2]; W=int(sys.argv[3]) if len(sys.argv)>3 else 1440; S=float(sys.argv[4]) if len(sys.argv)>4 else 1
with sync_playwright() as p:
    b=p.chromium.launch(executable_path=CHROME,args=['--no-sandbox'])
    pg=b.new_page(viewport={'width':W,'height':900},device_scale_factor=S)
    pg.on('console',lambda m: print('console:',m.text) if m.type in('error','warning') else None)
    t=time.time(); pg.goto('file://'+src); pg.wait_for_timeout(1200)
    print('fonts ok:',pg.evaluate("document.fonts.check('600 20px \"HW Head\"')"))
    pg.screenshot(path=out,full_page=True); print('shot',round(time.time()-t,1),'s ->',out)
    b.close()
