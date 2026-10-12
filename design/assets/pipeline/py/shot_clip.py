"""usage: shot_clip.py page.html out.png width height y0 [scale]  (clip of a full-page render)"""
import sys,os
CHROME=os.environ.get('HW_CHROME','/usr/bin/google-chrome')
from playwright.sync_api import sync_playwright
src,out=os.path.abspath(sys.argv[1]),sys.argv[2]; W,Hh,y0=int(sys.argv[3]),int(sys.argv[4]),int(sys.argv[5]); S=float(sys.argv[6]) if len(sys.argv)>6 else 1
with sync_playwright() as p:
    b=p.chromium.launch(executable_path=CHROME,args=['--no-sandbox'])
    pg=b.new_page(viewport={'width':W,'height':Hh},device_scale_factor=S)
    pg.goto('file://'+src); pg.wait_for_timeout(1500)
    pg.screenshot(path=out,full_page=True,clip={'x':0,'y':y0,'width':W,'height':Hh}); b.close()
