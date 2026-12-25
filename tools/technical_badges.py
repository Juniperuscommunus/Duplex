from pathlib import Path
import json
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]/'plugin'/'a2'
labels={'4k-outline':'4K','mkv':'MKV','mp4':'MP4','m2ts':'M2TS','ts':'TS','avi':'AVI','iso':'ISO','2k':'2K'}
labels.update({'dv-p'+str(n):'Dolby Vision · P'+str(n) for n in range(1,11)})
css="""<style>*{box-sizing:border-box}body{margin:0;background:transparent}span{border:2px solid #ccdaeba6;border-radius:7px;color:#ebeff7;background:#101b28d9;height:42px;padding:0 12px;display:inline-flex;align-items:center;justify-content:center;gap:8px;white-space:nowrap;font:650 23px/1 'Segoe UI';letter-spacing:.3px}</style>"""
# Same badge typography, border, palette and 2x raster scale as Mediateka graphics10.py.
with sync_playwright() as pw:
    browser=pw.chromium.launch(channel='chrome')
    page=browser.new_page(viewport={'width':1920,'height':1080},device_scale_factor=2)
    widths=json.loads((root/'tech.json').read_text(encoding='utf-8'))
    for key,label in labels.items():
        page.set_content(css+'<span>'+label+'</span>')
        badge=page.locator('span');widths[key]=round(badge.bounding_box()['width'])
        badge.screenshot(path=str(root/('tech-'+key+'.png')),omit_background=True)
    browser.close()
widths['4k']=widths['4k-outline']
(root/'tech.json').write_text(json.dumps(widths),encoding='utf-8')
print('Rendered',len(labels),'technical badges using Mediateka typography')
