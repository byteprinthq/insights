// What the piece makes of an answer, and of one that is none; the busiest and the quietest hour.
import { chosen, parse, peaks, rows } from '../src/shape.ts';

let asked = 0;
let wrong = 0;
const is = (what, want, got) => {
    asked++;
    if (JSON.stringify(want) !== JSON.stringify(got)) {
        wrong++;
        console.error(`WRONG ${what}: wanted ${JSON.stringify(want)}, got ${JSON.stringify(got)}`);
    }
};
const figure = (points, more = {}) => ({ unit: 'count', limit: null, now: 1, average: 1, least: 1, most: 1, points, ...more });
const said = { from: 1000, to: 1300, step: 100, state: 'running', seen: 1, marks: [], figures: { people: figure([1, null, 3]), 'rust:queue': figure([0], { label: 'Waiting' }), 'rust:nameless': figure([0], { label: null }) } };
const known = (name) => ['people', 'memory'].includes(name);
for (const text of [null, 'null', '', 'x', '[object Object]', '5', '[]', '{}', '{"from":1,"step":0,"figures":{}}']) is(`no answer: ${text}`, null, parse(text));
is('an answer', said, parse(JSON.stringify(said)));
is('a gap is no row', [[1000, 1, 1, 1], [1200, 1, 1, 3]], rows(said, 'people'));
is('in the order asked for', ['rust:queue', 'people'], chosen(said, ' rust:queue  people memory people ', known));
is('without a word it is left out', [], chosen(said, 'rust:nameless constructor __proto__', known));
is('what comes without being asked for', ['people'], chosen(said, null, known));
const cells = Array.from({ length: 168 }, (_, i) => (i % 24 === 5 ? 1 : 5));
cells[24 * 5 + 20] = 40;
is('busy on Saturday at 20, quiet at 5', { busy: [5, 20], quiet: 5 }, peaks(cells));
is('one hour unknown: no quiet hour', { busy: [5, 20], quiet: null }, peaks([null, ...cells.slice(1)]));
is('nobody ever', { busy: null, quiet: null }, peaks(cells.map(() => 0)));
is('nothing known', { busy: null, quiet: null }, peaks(cells.map(() => null)));
console.log(`shape: ${asked} asked, ${wrong} wrong`);
process.exitCode = wrong ? 1 : 0;
