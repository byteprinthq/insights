// Every language has the same words, none is empty, and names in them (:name) are not lost. Every word used in src exists, also those whose name is put together.
import { readdirSync, readFileSync } from 'node:fs';

const read = (path) => {
    const words = new Map();
    const stack = [];
    for (const line of readFileSync(path, 'utf8').split('\n')) {
        const open = line.match(/^\s*'([^']+)'\s*=>\s*\[\s*$/);
        const word = line.match(/^\s*'([^']+)'\s*=>\s*(['"])(.*)\2,\s*$/);
        if (open) stack.push(open[1]);
        else if (word) words.set([...stack, word[1]].join('.'), word[3]);
        else if (/^\s*\],/.test(line)) stack.pop();
    }
    return words;
};
const names = (text) => [...new Set(text.match(/:[a-z_]+/gi) ?? [])].sort().join();
const problems = [];
const base = 'resources/lang';
const languages = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];
const FORMS = /\.(one|two|few|many|other)$/;
/** The forms a number takes in a language, as far as whole numbers below a million have them. */
const forms = (language) => new Set(Array.from({ length: 1000 }, (_, i) => new Intl.PluralRules(language).select(i + 1)));
for (const group of readdirSync(`${base}/en`)) {
    const english = read(`${base}/en/${group}`);
    if (!english.size) problems.push(`en/${group}: no words found, one word per line is needed`);
    for (const language of languages) {
        let words = new Map();
        try {
            words = read(`${base}/${language}/${group}`);
        } catch {}
        const numbered = new Set([...english.keys()].filter((key) => FORMS.test(key)).map((key) => key.replace(FORMS, '')));
        const wanted = new Set([...[...english.keys()].filter((key) => !FORMS.test(key)), ...[...numbered].flatMap((key) => [...forms(language), 'other'].map((form) => `${key}.${form}`))]);
        for (const key of wanted) {
            const text = words.get(key);
            const model = english.get(key) ?? english.get(key.replace(FORMS, '.other'));
            if (!text?.trim()) problems.push(`${language}/${group}: ${key} is missing`);
            // "one" and "two" may say it without the number.
            else if (!/\.(one|two)$/.test(key) && names(text) !== names(model)) problems.push(`${language}/${group}: ${key} has other names in it than English`);
        }
        for (const key of words.keys()) if (!wanted.has(key) && !(FORMS.test(key) && numbered.has(key.replace(FORMS, '')))) problems.push(`${language}/${group}: ${key} is not in English`);
        for (const [key, text] of words) if (/[—→]| · /.test(text)) problems.push(`${language}/${group}: ${key} holds a dash, arrow or dot we do not use`);
    }
    if (readFileSync(`${base}/zh/${group}`, 'utf8') !== readFileSync(`${base}/zh-Hans/${group}`, 'utf8')) problems.push(`zh/${group} differs from zh-Hans`);
}
const english = read(`${base}/en/ui.php`);
const has = (key) => english.has(key) || english.has(`${key}.other`);
for (const file of readdirSync('src', { recursive: true }).filter((name) => /\.tsx?$/.test(name)))
    for (const [, key] of readFileSync(`src/${file}`, 'utf8').matchAll(/\b(?:t|many)\('([\w.]+)'/g)) if (!has(key)) problems.push(`src/${file}: ${key} is in no language`);
const php = readFileSync('php/Unusual.php', 'utf8');
const put = [
    ...[...php.matchAll(/'what' => '(\w+)'/g)].map(([, what]) => `said.${what}`),
    ...['cpu', 'memory'].flatMap((what) => [what, `${what}_minutes`, `${what}_more`, `${what}_less`]).map((what) => `said.${what}`), 'said.players_more', 'said.players_less',
    ...['day', 'night', 'morning', 'afternoon', 'evening'].map((part) => `on.${part}`),
    ...['start', 'stop', 'restart', 'crash', 'node', 'version', 'game', 'backup', 'backup_failed', 'install', 'install_failed', 'moved'].map((kind) => `marks.${kind}`),
    ...['disk', 'memory'].flatMap((what) => ['unknown', 'full', 'steady', 'far', 'soon'].map((state) => `full.${what}.${state}`)),
    ...['good', 'fair', 'poor', 'open', 'plain'].map((how) => `sure.${how}`),
    ...['cpu', 'memory', 'disk', 'network', 'players', 'crashes'].flatMap((by) => [by, `busiest.about_${by}`]), 'busiest.none', 'busiest.zero',
    ...['hour', 'day', 'week', 'month', 'year', 'own'].map((range) => `range.${range}`), ...['nodes', 'sizes', 'busiest'].map((view) => `view.${view}`), 'sizes.large', 'sizes.small',
];
for (const key of new Set(put)) if (!has(key)) problems.push(`${key}, a name put together in the code, is in no language`);
problems.forEach((one) => console.error(one));
console.log(problems.length ? `${problems.length} to fix` : `${english.size} words in ${languages.length} languages`);
process.exitCode = problems.length ? 1 : 0;
