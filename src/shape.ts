import type { Figures, Row } from './api';

/** What the attribute says, if it is an answer of insights.figures at all. */
export function parse(text: string | null): Figures | null {
    try {
        const said = JSON.parse(text ?? 'null') as Figures | null;
        return said && typeof said === 'object' && typeof said.from === 'number' && typeof said.step === 'number' && said.step > 0 && said.figures && typeof said.figures === 'object' ? said : null;
    } catch {
        return null;
    }
}

/** The names to show: those asked for, in that order, as far as there is anything about them and a word for them. */
export const chosen = (said: Figures, show: string | null, known: (name: string) => boolean): string[] =>
    [...new Set((show?.trim() || 'people processor memory').split(/\s+/))].filter((name) => Object.hasOwn(said.figures, name) && (known(name) || !!said.figures[name]!.label)).slice(0, 6);

/** Rows as the charts want them. What nobody knows is no row, so the line has a gap there. */
export const rows = (said: Figures, name: string): Row[] =>
    said.figures[name]!.points.flatMap((value, i): Row[] => (typeof value === 'number' ? [[said.from + i * said.step, 1, 1, value]] : []));

/** Busiest and quietest hour of a week from its 168 cells: [day from Monday, hour], and the hour of the day at which the fewest are there on the whole. */
export function peaks(cells: (number | null)[]): { busy: [number, number] | null; quiet: number | null } {
    const known = cells.flatMap((value, i) => (value === null ? [] : [[value, i] as const]));
    const top = known.reduce<readonly [number, number] | null>((best, one) => (!best || one[0] > best[0] ? one : best), null);
    // Said only when every day is known at every hour: otherwise the empty night of one day would speak for all.
    const all = known.length === 168 && top![0] > 0;
    const hours = Array.from({ length: 24 }, (_, hour) => [0, 1, 2, 3, 4, 5, 6].reduce((sum, day) => sum + (cells[day * 24 + hour] ?? 0), 0));
    return { busy: top && top[0] > 0 ? [Math.floor(top[1] / 24), top[1] % 24] : null, quiet: all ? hours.indexOf(Math.min(...hours)) : null };
}
