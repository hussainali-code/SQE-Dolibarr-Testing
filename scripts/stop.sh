#!/bin/bash
# stop.sh — Stop all containers but KEEP data volumes
# Usage: bash scripts/stop.sh
cd "$(dirname "$0")/.."
echo "Stopping containers (data preserved)..."
docker compose stop
echo "✅  Stopped. Run 'bash scripts/start.sh' to restart."
