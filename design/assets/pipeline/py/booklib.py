from covers import cover
LIB=[
 ('lantern','The Lantern|Road','M. Ashgrove',{}),
 ('sunburst','Ash &amp;|Ember','J. Veloso',{}),
 ('deco','THE|GILDED|HOUR','R. Okafor',{}),
 ('monogram','A Quiet|Kingdom','E. Marlowe',{'m':'Q'}),
 ('constellation','Stars Over|Ninefold','T. Lindqvist',{}),
 ('split','Half|Light','C. Dray',{}),
 ('bauhaus','Paper|Cities','N. Haas',{}),
 ('moonwave','The Tide|Keeper','S. Imani',{}),
 ('skyline','Neon|Parish','V. Corbin',{}),
 ('leaf',"The Herbalist's|Daughter",'I. Fenn',{}),
 ('arch','The|Open Door','L. Marchetti',{}),
 ('tri','Fault|Lines','D. Aoki',{}),
 ('sunburst','Salt &amp;|Saffron','P. Rahim',{'c0':'#10222a','c1':'#1d6a6c','c2':'#2e8a86','c3':'#e8a24a'}),
 ('deco','NINE|LANTERNS','H. Sato',{'bg':'#2a1220','bg2':'#5a2038','gold':'#f2b45a'}),
 ('monogram','The Last|Cartographer','O. Vance',{'bg':'#1d3a46','m':'C','gold':'#e8c47a'}),
 ('constellation','Midwinter|Almanac','B. Quill',{'bg':'#2a1230','bg2':'#6a2a5a','ac':'#ffd0a0'}),
 ('split','Glass|Orchard','K. Delmar',{'c1':'#274a3e','c2':'#f3e8d2','ac':'#e8a24a'}),
 ('bauhaus','Small|Hours','F. Idris',{'bg':'#10222a','c1':'#e8a24a','c2':'#c8643c','c3':'#f3e8d2','c4':'#1d6a6c'}),
 ('moonwave','Harbor of|Second Chances','A. Noor',{'bg':'#0f2a3a','bg2':'#1d6a6c','w':'#2e8a86','ac':'#ffe2a8'}),
 ('skyline','Cinder|Avenue','G. Moreau',{'bg':'#10222a','bg2':'#1d6a6c','bd':'#06100f'}),
 ('leaf','The Fox in|Winter Wheat','Y. Brandt',{'bg':'#5a2a2a','lf':'#f3e8d2','lf2':'#e8a24a','ring':'#3d1a1a'}),
 ('arch','Where the|Doors Go','U. Lang',{'bg':'#10222a','cs':['#1d6a6c','#2e8a86','#e8a24a','#fff0cf']}),
 ('tri','Paper|Wolves','W. Tamsin',{'cs':['#c8643c','#e8a24a','#7a2e3a','#1c1410']}),
 ('lantern','Embers in|the Orchard','M. Ashgrove',{}),
 ('sunburst',"The Cartwright's|Oath",'J. Veloso',{'c0':'#1a1830','c1':'#3a2a6a','c2':'#7a4a9a','c3':'#f2b45a'}),
 ('deco','HOLLOW|CROWN','R. Okafor',{'bg':'#10201a','bg2':'#2a4a3a','gold':'#e6c27a'}),
 ('monogram','Thirteen|Stairs','J. Pell',{'bg':'#2a2a3a','m':'T','gold':'#d8d0c0'}),
]
def book_html(i,w,h,cid,lean=0,style='',cls=''):
    k,t,a,p=LIB[i%len(LIB)]
    return (f'<div class="bk {cls}" style="width:{w}px;height:{h}px;{style}"><div class="binner" style="transform:rotate({lean}deg)">'
            f'<div class="bsh"></div><div class="bpg"></div><div class="bcv">{cover(k,cid,t,a,p)}</div><div class="bsp"></div><div class="btp"></div><div class="bev"></div></div></div>')
