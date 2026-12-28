#!/bin/sh
# Cloudflare Tunnel connector entrypoint.
# The tunnel token is read by cloudflared itself from the TUNNEL_TOKEN
# environment variable (balena dashboard variable scoped to this service);
# it is never passed on the command line, committed, or printed.
set -eu

if [ -z "${TUNNEL_TOKEN:-}" ]; then
    echo "cloudflared: TUNNEL_TOKEN not set, tunnel disabled; waiting idle."
    echo "cloudflared: set TUNNEL_TOKEN as a balena dashboard variable scoped to the cloudflared service to enable the tunnel."
    while true; do
        sleep 3600
    done
fi

exec cloudflared tunnel --no-autoupdate run
