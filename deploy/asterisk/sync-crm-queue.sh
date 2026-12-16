#!/bin/sh
set -eu
cd /home/forge/karossytravels.online
queue_tmp=$(mktemp /etc/asterisk/.karossy-queue.XXXXXX)
trap 'rm -f "$queue_tmp"' EXIT
sudo -u forge /usr/bin/php artisan telephony:queue-config --no-ansi > "$queue_tmp"
if ! cmp -s "$queue_tmp" /etc/asterisk/queues_karossy_staff.conf; then
    chown asterisk:asterisk "$queue_tmp"
    chmod 640 "$queue_tmp"
    mv "$queue_tmp" /etc/asterisk/queues_karossy_staff.conf
    /usr/sbin/asterisk -rx 'queue reload all'
fi
