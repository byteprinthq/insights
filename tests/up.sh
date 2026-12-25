#!/usr/bin/env bash
# up.sh <panel>: an empty database of its own beside a test panel, for the tests that turn the clock or need 500 servers. down.sh takes it away.
# The data of the panel is never touched by them: they start the panel's code with this database, a cache of their own in memory and no queue.
set -e; export MSYS_NO_PATHCONV=1
panel=${1:?which panel}; box=$panel-panel-1; me=$panel-insights-db
net=$(docker inspect "$box" --format '{{range $name, $one := .NetworkSettings.Networks}}{{$name}} {{end}}' | tr ' ' '\n' | grep '_default$' | head -n 1)
docker rm -f "$me" >/dev/null 2>&1 || true
word=$(od -An -N12 -tx1 /dev/urandom | tr -d ' \n')
docker run -d --name "$me" --network "$net" --memory 700m -e MARIADB_DATABASE=panel -e MARIADB_USER=panel -e MARIADB_PASSWORD="$word" -e MARIADB_RANDOM_ROOT_PASSWORD=1 mariadb:11.4 --innodb-buffer-pool-size=128M >/dev/null
for i in $(seq 60); do docker exec "$me" mariadb -h127.0.0.1 -upanel -p"$word" -e 'select 1' panel >/dev/null 2>&1 && break; [ "$i" = 60 ] && { echo "the database did not start"; exit 1; }; sleep 1; done
docker exec "$box" sh -c "umask 077; echo '<?php return [\"host\" => \"$me\", \"password\" => \"$word\"];' > /tmp/insights-db.php"
echo "$me is ready"
