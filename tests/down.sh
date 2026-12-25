#!/usr/bin/env bash
# down.sh <panel>: takes the database of up.sh away.
export MSYS_NO_PATHCONV=1; panel=${1:?which panel}
docker rm -f -v "$panel-insights-db" >/dev/null 2>&1; docker exec "$panel-panel-1" rm -f /tmp/insights-db.php
