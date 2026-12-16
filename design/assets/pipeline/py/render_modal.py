import subprocess,os
HERE=os.path.dirname(os.path.abspath(__file__)); OUT=os.environ.get('HW_OUT',os.path.join(HERE,'..','build','out'))+'/'; HTML=os.environ.get('HW_HTML',os.path.join(HERE,'..','build','html'))
jobs=[('modal','dusk','modal-dusk.png',1440,900,1),('modal','day','modal-day.png',1440,900,1),('hover','dusk','shelf-hover-dusk.png',1440,900,1),('phone','dusk','modal-phone-dusk.png',390,844,2)]
for kind,t,png,w,h,sc in jobs:
    r=subprocess.run(['python3','build_modal.py',kind,t],check=True,cwd=HERE,capture_output=True,text=True).stdout.split()
    y0=r[-1]
    subprocess.run(['python3','shot_clip.py',f'{HTML}/modal-{kind}-{t}.html',OUT+png,str(w),str(h),y0,str(sc)],check=True,cwd=HERE)
print('ok')
