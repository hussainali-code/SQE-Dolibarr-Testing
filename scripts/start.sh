#!/bin/bash
# ============================================================
#  start.sh — Start the full Docker stack (non-destructive)
#  Keeps existing data volumes intact
#  Usage: bash scripts/start.sh
# ============================================================

cd "$(dirname "$0")/.."

echo "Starting SQE Dolibarr stack..."
docker compose up -d dolibarr_db dolibarr_web

echo ""
echo "Waiting for Dolibarr..."
for i in $(seq 1 20); do
    STATUS=$(curl -s -o /dev/null -w "%{http_code}" http://localhost:8080/index.php 2>/dev/null || echo "000")
    if [ "$STATUS" = "200" ] || [ "$STATUS" = "302" ]; then
        echo "✅  Dolibarr ready at http://localhost:8080"
        echo "✅  SonarQube: run 'docker compose up -d sonarqube sonarqube_db' separately"
        exit 0
    fi
    echo "  Attempt $i/20 — HTTP $STATUS..."
    sleep 5
done

echo "❌  Dolibarr didn't start in time. Check: docker compose logs dolibarr_web"
