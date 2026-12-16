"""Add a stable call identity to queue offers. Run as root after checking no calls."""
from pathlib import Path
from datetime import datetime
import shutil
p = Path('/etc/asterisk/extensions.conf')
s = p.read_text()
context = '[karossy-call-identity]'
handler = '\n\n' + context + '\nexten => s,1,Set(PJSIP_HEADER(add,X-Karossy-Call-ID)=${CHANNEL(linkedid)})\n same => n,Return()\n'
updated = s.replace('Queue(karossy-staff,tT,,,120)', 'Queue(karossy-staff,tTb(karossy-call-identity^s^1),,,120)')
updated = updated.replace('Dial(PJSIP/1001,25,tT)', 'Dial(PJSIP/1001,25,tTb(karossy-call-identity^s^1))')
if context not in updated:
    updated += handler
if updated != s:
    shutil.copy2(p, str(p) + '.before-call-identity-' + datetime.now().strftime('%Y%m%d%H%M%S'))
    p.write_text(updated)
print('Call identity handler installed; reload dialplan separately.')
