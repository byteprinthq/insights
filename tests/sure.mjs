// Which sentence says how sure a forecast is. "It may also never happen" only where there is no latest time.
import { sureKey } from '../src/sure.ts';

let wrong = 0;
for (const [what, want, ...asked] of [
    ['no latest time', 'open', 'poor', '3 weeks', null],
    ['few days, even growth', 'plain', 'poor', '3 weeks', '3 weeks'],
    ['long known, even growth', 'plain', 'good', '3 weeks', '3 weeks'],
    ['a spread, poor', 'poor', 'poor', '2 weeks', '5 weeks'],
    ['a spread, good', 'good', 'good', '2 weeks', '3 weeks'],
]) {
    const got = sureKey(...asked);
    if (got !== want) {
        wrong++;
        console.error(`WRONG ${what}: wanted ${want}, got ${got}`);
    }
}
console.log(`sure: 5 asked, ${wrong} wrong`);
process.exitCode = wrong ? 1 : 0;
