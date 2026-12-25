// The arrow keys on a row of choices: forward and back, round the ends, mirrored where one reads from the right.
import { arrow } from '../src/arrows.ts';

let wrong = 0;
for (const [what, want, key, at, rtl] of [
    ['right', 2, 'ArrowRight', 1, false],
    ['left', 0, 'ArrowLeft', 1, false],
    ['down is forward', 2, 'ArrowDown', 1, true],
    ['up is back', 0, 'ArrowUp', 1, true],
    ['left in Arabic', 2, 'ArrowLeft', 1, true],
    ['right in Arabic', 0, 'ArrowRight', 1, true],
    ['round the end', 0, 'ArrowRight', 3, false],
    ['round the start', 3, 'ArrowLeft', 0, false],
    ['home', 0, 'Home', 2, true],
    ['end', 3, 'End', 1, false],
    ['another key', null, 'Tab', 1, false],
]) {
    const got = arrow(key, at, 4, rtl);
    if (got !== want) {
        wrong++;
        console.error(`WRONG ${what}: wanted ${want}, got ${got}`);
    }
}
console.log(`arrows: 11 asked, ${wrong} wrong`);
process.exitCode = wrong ? 1 : 0;
