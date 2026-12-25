// What the page asks the panel for when somebody chooses a time of their own.
import { own } from '../src/own.ts';

const now = 1_800_000_000;
let wrong = 0;
for (const [what, want, start, end] of [
    ['an ordinary stretch', { from: now - 7200, to: now - 3600 }, now - 7200, now - 3600],
    ['an end years ahead is now', { from: now - 7200, to: now }, now - 7200, now + 4 * 31_536_000],
    ['a start before 1970 is the first second', { from: 1, to: now - 3600 }, -315_619_200, now - 3600],
    ['backwards', null, now - 3600, now - 7200],
    ['in the future', null, now + 3600, now + 7200],
    ['an empty field', null, NaN, now],
]) {
    const got = own(start, end, now);
    if (JSON.stringify(got) !== JSON.stringify(want)) {
        wrong++;
        console.error(`WRONG ${what}: wanted ${JSON.stringify(want)}, got ${JSON.stringify(got)}`);
    }
}
console.log(`own: 6 asked, ${wrong} wrong`);
process.exitCode = wrong ? 1 : 0;
