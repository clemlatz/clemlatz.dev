#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

REMOTE_HOST="clemlatz.ad"
REMOTE_DIR="~/clemlatz.dev/"

npm run build

rsync -avz --delete dist/ "$REMOTE_HOST:$REMOTE_DIR"
