"""Sandbox-only API probe. Never prints credentials, tokens or passenger payloads."""
import json
import os
import sys
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
HOST = 'https://test.travel.api.amadeus.com'
env = dict(line.split('=', 1) for line in (ROOT / '.env.amadeus-sandbox').read_text().splitlines() if '=' in line)

def send(path, body, headers=None):
    request = urllib.request.Request(HOST + path, data=body, headers=headers or {})
    try:
        with urllib.request.urlopen(request, timeout=45) as response:
            return json.load(response)
    except urllib.error.HTTPError as error:
        try:
            payload = json.load(error)
            codes = [{k: item.get(k) for k in ('code', 'title', 'detail')} for item in payload.get('errors', [])]
        except Exception:
            codes = []
        raise RuntimeError(f'Amadeus HTTP {error.code}; error codes: {codes}') from None

token = send('/v1/security/oauth2/token', urllib.parse.urlencode({
    'grant_type': 'client_credentials', 'client_id': env['AMADEUS_CLIENT_ID'],
    'client_secret': env['AMADEUS_CLIENT_SECRET'], 'guest_office_id': env['AMADEUS_GUEST_OFFICE_ID'],
}).encode(), {'Content-Type': 'application/x-www-form-urlencoded'})['access_token']
operation = sys.argv[1]
paths = {'search': '/v2/shopping/flight-offers', 'price': '/v1/shopping/flight-offers/pricing', 'create': '/v1/booking/flight-orders'}
if operation == 'issue':
    order = json.loads((ROOT / 'storage/app/amadeus-sandbox/create-response.json').read_text())['data']
    paths['issue'] = '/v1/booking/flight-orders/' + urllib.parse.quote(order['id'], safe='') + '/issuance'
    (ROOT / 'storage/app/amadeus-sandbox/issue-request.json').write_text(json.dumps({'data': {'formOfPayments': [{'other': {'method': 'CASH'}}]}}))
if operation not in paths:
    raise RuntimeError('Unsupported probe operation')
payload = json.loads((ROOT / 'storage/app/amadeus-sandbox' / (operation + '-request.json')).read_text())
headers = {'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json'}
if operation == 'search':
    headers['X-HTTP-Method-Override'] = 'GET'
result = send(paths[operation], json.dumps(payload).encode(), headers)
output = ROOT / 'storage/app/amadeus-sandbox' / (operation + '-response.json')
output.write_text(json.dumps(result))
os.chmod(output, 0o600)
data = result.get('data', [])
print(json.dumps({'operation': operation, 'success': True, 'results': len(data) if isinstance(data, list) else 1}))
