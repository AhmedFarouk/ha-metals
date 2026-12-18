#!/usr/bin/env python3
"""External worker example, Python standard library only. No WhatsApp credentials included.
Set PRICE_API_URL, optional PRICE_WEBHOOK_URL, PRICE_WEBHOOK_TOKEN, PRICE_REVISION_FIELD.
The receiving authorized integration must handle Idempotency-Key and channel permissions.
"""
import json
import os
import time
import urllib.request
from pathlib import Path
from urllib.parse import urlparse


def https_url(name, default=''):
    url = os.getenv(name, default)
    if url and urlparse(url).scheme != 'https':
        raise ValueError(f'{name} must use HTTPS')
    return url


def message(data):
    lines = [data['country']['name']]
    for metal in data['metals'].values():
        lines.append(f"{metal['label']} · {metal['purity']} · {metal['currency']}/g")
        for key, value in metal['prices'].items():
            detail = metal.get('metric_details', {}).get(key, {})
            basis = data['labels'].get(detail.get('basis'), '')
            freshness = data['labels'].get(detail.get('freshness_state'), '')
            lines.append(f"{data['labels'][key]}: {value if value is not None else '—'} · {basis} · {freshness}")
        lines.append(f"{data['labels']['updated']}: {metal['updated_at'] or '—'} · {data['labels'][metal['freshness_state']]}")
    if data['official_fx'] is not None:
        fx = data['official_fx']
        lines.append(f"{data['labels']['official_fx']}: {fx['mid']} {fx['quote']}/USD · {fx['updated_at'] or '—'}")
    return '\n'.join(lines)


def run():
    api = https_url('PRICE_API_URL', 'https://example.com/metals/api/v5/export/prices?country=EG&assets=gold,silver&lang=ar')
    webhook = https_url('PRICE_WEBHOOK_URL')
    token = os.getenv('PRICE_WEBHOOK_TOKEN', '')
    field = os.getenv('PRICE_REVISION_FIELD', 'data_revision')
    if field not in ('price_revision', 'data_revision'):
        raise ValueError('Invalid revision field')
    state = Path(os.getenv('PRICE_STATE_FILE', 'ha-metals-price-state.json'))
    while True:
        try:
            with urllib.request.urlopen(urllib.request.Request(api, headers={'Accept':'application/json'}), timeout=45) as response:
                data = json.load(response)
            if not data['ok']:
                raise RuntimeError('API not ready')
            key = data[field]
            last = json.loads(state.read_text()) if state.exists() else {}
            if last.get('api') != api or last.get('field') != field or last.get('revision') != key:
                if not any(v is not None for metal in data['metals'].values() for v in metal['prices'].values()) and data['official_fx'] is None:
                    print('No valid data; skipping delivery', flush=True)
                else:
                    payload = {'event':'prices.updated','revision':key,'message':message(data),'data':data}
                    if webhook:
                        headers = {'Content-Type':'application/json','Idempotency-Key':key}
                        if token:
                            headers['Authorization'] = 'Bearer ' + token
                        req = urllib.request.Request(webhook, data=json.dumps(payload,ensure_ascii=False).encode(), headers=headers, method='POST')
                        with urllib.request.urlopen(req,timeout=15) as result:
                            if not 200 <= result.status < 300:
                                raise RuntimeError('Delivery rejected')
                    else:
                        print(payload['message'], flush=True)
                    # Persist only after successful delivery. Run one process per state file.
                    tmp = state.with_suffix(state.suffix+'.tmp')
                    tmp.write_text(json.dumps({'api':api,'field':field,'revision':key}))
                    tmp.replace(state)
        except Exception as exc:
            # Do not log URLs or credentials from exception messages.
            print('Retryable error:',type(exc).__name__,flush=True)
        time.sleep(60)

if __name__ == '__main__':
    run()
