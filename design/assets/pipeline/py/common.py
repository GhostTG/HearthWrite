FLAME='<svg viewBox="0 0 18 22" fill="none"><path d="M9 1c.6 3.6 5.6 6 5.6 11.2A5.6 5.6 0 0 1 9 18a5.6 5.6 0 0 1-5.6-5.8c0-2.6 1.5-3.8 2.6-5.3.3 1.6 1 2.4 1.8 2.8C7.4 7 7.6 3.8 9 1Z" fill="#f2b45a"/><path d="M9 11c.3 1.5 2.2 2.4 2.2 4.2A2.2 2.2 0 0 1 9 17.4a2.2 2.2 0 0 1-2.2-2.2C6.8 13.5 8.6 12.7 9 11Z" fill="#fff0cf"/></svg>'
SEARCH='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"><circle cx="11" cy="11" r="6.5"/><path d="m16 16 4.5 4.5"/></svg>'
GEAR='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M12 2.8v2.4M12 18.8v2.4M2.8 12h2.4M18.8 12h2.4M5.5 5.5l1.7 1.7M16.8 16.8l1.7 1.7M5.5 18.5l1.7-1.7M16.8 7.2l1.7-1.7"/></svg>'
def nav(active=''):
    links=['Discover','Collections','Challenges','Community']
    l=''.join(f'<span class="{"on" if x==active else ""}">{x}</span>' for x in links)
    return f'''<div class="nav"><div class="wordmark">{FLAME}Hearthwrite</div><div class="links">{l}</div>
<div class="right"><span class="write">Write</span><div class="icon-btn">{SEARCH}</div><div class="avatar">T</div></div></div>'''
def page(title,body,css,w,h,extra_head='',js=''):
    return f'''<!doctype html><html><head><meta charset="utf-8"><title>{title}</title>
<link rel="stylesheet" href="base.css"><style>html,body{{width:{w}px;height:{h}px}}{css}</style>{extra_head}</head><body>
{body}<div class="grain"></div><div class="concept">Concept mockup · placeholder content</div>{js}</body></html>'''

ORN='<svg viewBox="0 0 40 14" width="40" height="14" fill="#f2b45a"><path d="M20 0l3 7-3 7-3-7z"/><circle cx="8" cy="7" r="1.6"/><circle cx="32" cy="7" r="1.6"/><circle cx="1.5" cy="7" r="1"/><circle cx="38.5" cy="7" r="1"/></svg>'
