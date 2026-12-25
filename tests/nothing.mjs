// The sentence of an empty list of the busiest: no crash at all is not the same as nothing known.
import { nothing } from '../src/nothing.ts';

let wrong = 0;
for (const [what, want, known] of [
    ['no server', 'busiest.none', []],
    ['nothing is known of any', 'busiest.none', [null, null]],
    ['no server crashed', 'busiest.zero', [0, 0, 0]],
    ['one known and zero', 'busiest.zero', [null, 0]],
]) {
    if (nothing(known) !== want) {
        wrong++;
        console.error(`WRONG ${what}: wanted ${want}, got ${nothing(known)}`);
    }
}
console.log(`nothing: 4 asked, ${wrong} wrong`);
process.exitCode = wrong ? 1 : 0;
