#!/usr/bin/env bash
# run.sh <panel> [part ...]: every test of Insights on a test panel with the extension installed (byteprint-all, byteprint-cloud ...). One line for each part.
# Parts: units words game panel collect figures many. The last three run on an empty database of their own beside the panel, which goes away afterwards.
# Takes away only what it made. Never point it at a panel people use.
set -u; cd "$(dirname "$0")"; export MSYS_NO_PATHCONV=1
panel=${1:?which panel, e.g. byteprint-all}; shift; box=$panel-panel-1
parts=${*:-units words game panel collect figures many}
dir=/tmp/insights-run$$-$RANDOM; bad=0; made=
docker exec "$box" php -v >/dev/null 2>&1 || { echo "setup: the panel $box does not answer"; exit 1; }
tidy() { [ -n "$made" ] && bash down.sh "$panel" >/dev/null 2>&1; docker exec "$box" rm -rf "$dir"; }
trap 'tidy; exit 143' INT TERM HUP
docker exec "$box" mkdir -p "$dir" && tar -C .. --exclude=./node_modules --exclude=./.git --exclude=./art --exclude=./dist --exclude=./.dev -cf - . 2>/dev/null | docker exec -i "$box" tar -C "$dir" -xf - 2>/dev/null
for part in $parts; do
    case $part in
        words) out=$(cd .. && node tests/sure.mjs 2>&1 && node tests/own.mjs 2>&1 && node tests/nothing.mjs 2>&1 && node tests/silent.mjs 2>&1 && node tests/arrows.mjs 2>&1 && node tests/shape.mjs 2>&1 && node scripts/words.mjs 2>&1); code=$? ;;
        units | game | panel) out=$(docker exec -w "$dir" "$box" timeout 300 php "tests/$part.php" 2>&1); code=$? ;;
        collect | figures | many)
            made=1
            if up=$(bash up.sh "$panel" 2>&1); then out=$(docker exec -w "$dir" "$box" timeout 1200 php "tests/$part.php" 2>&1); code=$?; else out="up.sh: $up"; code=1; fi ;;
        *) echo "$part: there is no such part"; bad=1; continue ;;
    esac
    if [ "$code" = 0 ]; then echo "$part: $(echo "$out" | tail -n 1)"; else echo "$part: WRONG (code $code)"; echo "$out" | grep -E '^WRONG' | head -n 8; echo "$out" | tail -n 4; bad=1; fi
done
tidy
exit $bad
