#!/usr/bin/env bash
# Install / update the Google Cloud Ops Agent with YMO's log + metric config.
# Run on the VM from the repo root:  sudo bash deploy/scripts/setup-monitoring.sh
# Safe to re-run. Sends CPU / memory / disk metrics and nginx, app, cron and
# container logs to Cloud Monitoring / Logging (project of this VM).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
if [ "$(id -u)" -ne 0 ]; then
  echo "Run with sudo: sudo bash deploy/scripts/setup-monitoring.sh"; exit 1
fi

if ! systemctl list-unit-files | grep -q '^google-cloud-ops-agent'; then
  echo "==> Installing Google Cloud Ops Agent..."
  curl -sSO https://dl.google.com/cloudagents/add-google-cloud-ops-agent-repo.sh
  bash add-google-cloud-ops-agent-repo.sh --also-install
  rm -f add-google-cloud-ops-agent-repo.sh
else
  echo "==> Ops Agent already installed."
fi

echo "==> nginx status page for metrics (127.0.0.1 only)..."
cat > /etc/nginx/conf.d/ymo-nginx-status.conf <<'NGX'
server {
    listen 127.0.0.1:80;
    server_name 127.0.0.1;
    location = /nginx_status {
        stub_status;
        allow 127.0.0.1;
        deny all;
    }
}
NGX
nginx -t && systemctl reload nginx

echo "==> Writing /etc/google-cloud-ops-agent/config.yaml (repo: $ROOT)..."
[ -f /etc/google-cloud-ops-agent/config.yaml ] && cp /etc/google-cloud-ops-agent/config.yaml /etc/google-cloud-ops-agent/config.yaml.bak
sed "s#REPLACE_ROOT#${ROOT}#g" "$ROOT/deploy/monitoring/ops-agent-config.yaml" > /etc/google-cloud-ops-agent/config.yaml
systemctl restart google-cloud-ops-agent

sleep 5
echo "==> Agent status:"
systemctl --no-pager --lines=0 status google-cloud-ops-agent"*" | grep -E "●|Active:" || true
echo "==> Health page:"
curl -s -H "Host: admin.yourmechaniconline.com" http://127.0.0.1:8080/healthz; echo
echo "Done. Metrics appear in Cloud Monitoring within ~5 minutes, logs in Logs Explorer."
