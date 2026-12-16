"""Trim a transparent Blender PNG to its alpha bbox, write webp (+avif if available) and print sizes.
usage: python3 bl_post.py in.png out_basename [max_width]"""
import sys
from PIL import Image
src,out=sys.argv[1],sys.argv[2]; mw=int(sys.argv[3]) if len(sys.argv)>3 else 0
im=Image.open(src).convert('RGBA'); bb=im.getchannel('A').point(lambda a:255 if a>6 else 0).getbbox(); pad=4
bb=(max(0,bb[0]-pad),max(0,bb[1]-pad),min(im.width,bb[2]+pad),min(im.height,bb[3]+pad)); im=im.crop(bb)
if mw and im.width>mw: im=im.resize((mw,round(im.height*mw/im.width)),Image.LANCZOS)
im.save(out+'.webp','WEBP',quality=84,method=6)
import os
print(out+'.webp',im.size,os.path.getsize(out+'.webp'),'bytes')
try:
    im.save(out+'.avif',quality=60); print(out+'.avif',os.path.getsize(out+'.avif'),'bytes')
except Exception as e: print('avif n/a',e)
