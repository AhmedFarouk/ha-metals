#!/usr/bin/env python3
"""Rebuild the light counterpart from existing CSS. Keeps layouts, media queries,
specificity and semantic roles; limits transformed colors to a reviewed palette."""
from pathlib import Path
import re, colorsys
ROOT=Path(__file__).resolve().parents[1]
CSS=ROOT/'public/assets/css'
FILES=['app.css','market-chart-clean-553.css','price-export.css','enhancements.css','admin-api.css']
PREFIX='html[data-theme="light"]'
COLORS=re.compile(r'(?<![\w-])(?:rgba?\(\s*\d{1,3}(?:\s*,\s*|\s+)\d{1,3}(?:\s*,\s*|\s+)\d{1,3}(?:(?:\s*,\s*|\s*/\s*)[\d.]+%?)?\s*\)|#[\da-fA-F]{3,8}(?![\da-fA-F\w-])|white\b|black\b)', re.I)
def split_top(s, delim):
    parts=[]; start=0; depth=0; quote=None; escape=False
    for i,ch in enumerate(s):
        if quote:
            if escape:escape=False
            elif ch=='\\':escape=True
            elif ch==quote:quote=None
            continue
        if ch in "'\"":quote=ch
        elif ch in '([':depth+=1
        elif ch in ')]':depth-=1
        elif ch==delim and depth==0:parts.append(s[start:i]);start=i+1
    parts.append(s[start:]);return parts
def parse_color(v):
    if v.lower() in ('white','black'):return ((255,255,255) if v.lower()=='white' else (0,0,0),None)
    if v.startswith('#'):
        h=v[1:]
        if len(h) in (3,4):h=''.join(x*2 for x in h)
        if len(h) not in (6,8):return None
        return tuple(int(h[i:i+2],16) for i in (0,2,4)),(int(h[6:8],16)/255 if len(h)==8 else None)
    nums=re.findall(r'[\d.]+%?',v)
    if len(nums) not in (3,4):return None
    return tuple(int(x) for x in nums[:3]),(float(nums[3].rstrip('%'))/(100 if nums[3].endswith('%') else 1) if len(nums)==4 else None)
def hue_family(rgb):
    h,l,s=colorsys.rgb_to_hls(*(v/255 for v in rgb));h*=360
    if s<.22 or max(rgb)-min(rgb)<27:return 'neutral',l
    if h<15 or h>342:return 'red',l
    if 15<=h<68:return 'gold',l
    if 68<=h<177:return 'green',l
    if 177<=h<210:return 'cyan',l
    if 250<h<342:return 'violet',l
    return 'blue',l
def replacement(v,role):
    c=parse_color(v)
    if c is None:return v
    rgb,a=c; family,l=hue_family(rgb)
    if role=='shadow':
        if a is not None:return f'rgba(27,45,69,{min(a,.11):.3g})'
        return '#dbe3ec'
    if role=='text':
        palette={'red':'#a91f36','gold':'#825410','green':'#08764a','cyan':'#136e78','violet':'#6542a6','blue':'#38536f','neutral':'#1b2b40'}
        if l<.28 and family in ('neutral','blue'):return '#1b2b40'
        if l>.85 and family=='blue':return '#263b54'
        return palette[family]
    if role=='border':
        palette={'red':'#d4939d','gold':'#c7a15d','green':'#87bca4','cyan':'#8bbfc6','violet':'#bca9dd','blue':'#c6d4e2','neutral':'#d1dbe5'}
        return palette[family]
    # Pale surfaces, preserving hue distinctions used by gold and status cards.
    if role=='bg':
        if l>.85 and family=='neutral':return '#ffffff' if l>.94 else '#f5f7fa'
        palette={'red':'#fce9ed','gold':'#fff3da','green':'#e9f7ef','cyan':'#e9f7f9','violet':'#f0ebfa','blue':'#f1f5fa','neutral':'#f4f6f9'}
        return palette[family]
    return v
def role_for(prop):
    if prop.startswith('--'):
        if re.search(r'shadow',prop):return 'shadow'
        if re.search(r'line|border',prop):return 'border'
        if re.search(r'bg|panel|card|nav|soft$',prop):return 'bg'
        if re.search(r'ink|text|muted|dim|gold|cyan|green|red|violet|metal',prop):return 'text'
        return None
    if prop in ('color','fill','stroke','caret-color','accent-color','stop-color'):return 'text'
    if prop.startswith('background'):return 'bg'
    if prop.startswith(('border','outline')):return 'border'
    if prop in ('box-shadow','text-shadow'):return 'shadow'
    return None
def scoped(sel):
    sel=sel.strip()
    if sel.startswith(':root'):return PREFIX+sel[5:]
    if sel.startswith('html'):return PREFIX+sel[4:]
    return PREFIX+' '+sel
def rules(src):
    # CSS sources have no escaped curly braces in strings; nested media/supports are retained.
    src=re.sub(r'/\*.*?\*/','',src,flags=re.S)
    out=[];i=0
    while i<len(src):
        op=src.find('{',i)
        if op<0:break
        sel=src[i:op].strip();depth=1;j=op+1
        while depth and j<len(src):
            depth+=(src[j]=='{')-(src[j]=='}');j+=1
        if depth:raise ValueError('Unbalanced CSS block: '+sel[:80])
        body=src[op+1:j-1];i=j
        if sel.startswith(('@media','@supports','@layer','@container')):
            nested=rules(body)
            if nested:out.append(sel+'{\n'+nested+'\n}')
        elif sel.startswith('@'):continue
        else:
            decl=[]
            for part in split_top(body,';'):
                if ':' not in part:continue
                prop,val=part.split(':',1);prop=prop.strip();val=val.strip()
                role=role_for(prop)
                if prop=='color-scheme':decl.append('color-scheme:light');continue
                if not role:continue
                changed=COLORS.sub(lambda m:replacement(m.group(),role),val)
                if changed!=val:decl.append(prop+':'+changed)
            if decl:
                out.append(','.join(scoped(s) for s in split_top(sel,',') if s.strip())+'{'+ ';'.join(decl)+'}')
    return '\n'.join(out)
manual=(CSS/'theme-components.css').read_text()
content='/* HA Metals R11: generated light palette. Rebuild via tools/build-light-theme.py. */\n'
for f in FILES:content+='\n/* '+f+' */\n'+rules((CSS/f).read_text())+'\n'
content+='\n/* Manually reviewed semantic and interaction overrides. */\n'+manual+'\n'
(CSS/'themes.css').write_text(content)
