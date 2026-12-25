// "The node has not answered since …" needs a moment: a server moved to a node that never answered must not say 1970.
import { silentSince } from '../src/silent.ts';

let wrong = 0;
for (const [what, want, silent, looked] of [
    ['answering', null, false, 1_800_000_000],
    ['silent for a while', 1_800_000_000, true, 1_800_000_000],
    ['never answered', null, true, null],
]) {
    if (silentSince(silent, looked) !== want) {
        wrong++;
        console.error(`WRONG ${what}: wanted ${want}, got ${silentSince(silent, looked)}`);
    }
}
console.log(`silent: 3 asked, ${wrong} wrong`);
process.exitCode = wrong ? 1 : 0;
