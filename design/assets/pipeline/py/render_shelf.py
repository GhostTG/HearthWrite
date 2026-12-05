import subprocess,os,sys
from PIL import Image
HERE=os.path.dirname(os.path.abspath(__file__)); OUT=os.environ.get('HW_OUT',os.path.join(HERE,'..','build','out'))+'/'; HTML=os.environ.get('HW_HTML',os.path.join(HERE,'..','build','html'))
for t in ('dusk','day'):
    for o in 'ABC':
        subprocess.run(['python3','build_shelf_detail.py',o,t],check=True,cwd=HERE)
        png=OUT+(f'shelf-detail-{o}.png' if t=='dusk' else f'_sd-{o}-day.png')
        subprocess.run(['python3','shot9.py',f'{HTML}/shelf-detail-{o}-{t}.html',png,'1440'],check=True,cwd=HERE)
        Image.open(png).convert('RGB').crop((0,0,1440,760)).save(png)
# compare day
ims=[Image.open(OUT+f'_sd-{o}-day.png').convert('RGB') for o in 'ABC']
w=1200; sc=[im.resize((w,round(im.height*w/im.width)),Image.LANCZOS) for im in ims]
c=Image.new('RGB',(w,sum(i.height for i in sc)+20*2),(20,16,14)); y=0
for i in sc: c.paste(i,(0,y)); y+=i.height+20
c.save(OUT+'shelf-detail-compare-day.png')
for o in 'ABC': os.remove(OUT+f'_sd-{o}-day.png')
print('ok')
