import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { col, type Field, type Kind, type Mark, type Row } from './api';
import { unitOf, useFormat, type Format } from './format';

export type Measure = 'percent' | 'bytes' | 'rate' | 'count';
export interface Line {
    field: Field;
    name: string;
}

const TOP = 16;
const BELOW = 24;
const SIDE = 62;
const BAD = new Set<Kind>(['crash', 'node', 'backup_failed', 'install_failed']);

/** A round top for the axis, in the unit people read: 4, 8 or 16 GiB, not 4,000,000,000. */
export function roof(most: number, measure: Measure): number {
    if (most <= 0) return measure === 'percent' ? 10 : measure === 'count' ? 4 : 1024;
    const unit = measure === 'bytes' || measure === 'rate' ? 1024 ** unitOf(most) : 1;
    const value = most / unit;
    const ten = 10 ** Math.floor(Math.log10(value));
    const nice = [1, 2, 4, 5, 8, 10].map((step) => step * ten).find((step) => step >= value * 0.999) ?? 10 * ten;
    // There is no half byte: with a top of 1 the line in the middle would read 1 as well.
    return (measure === 'count' || (measure !== 'percent' && unit === 1) ? Math.max(4, nice) : nice) * unit;
}

export const say = (format: Format, measure: Measure, value: number) =>
    measure === 'percent' ? format.percent(value) : measure === 'bytes' ? format.bytes(value) : measure === 'rate' ? format.rate(value) : format.number(value, value < 100 ? 1 : 0);

/** Round moments of the reader's clock: hours, midnights, firsts of a month. Counted by the calendar, so they are right when the clocks change. */
export function ticks(from: number, to: number, most: number): { at: number; whole: boolean }[] {
    const hours = (to - from) / 3600;
    const steps: [number, 'minute' | 'hour' | 'day' | 'month'][] = [[5, 'minute'], [10, 'minute'], [20, 'minute'], [30, 'minute'], [1, 'hour'], [2, 'hour'], [3, 'hour'], [6, 'hour'], [12, 'hour'], [1, 'day'], [2, 'day'], [7, 'day'], [14, 'day'], [1, 'month'], [2, 'month'], [3, 'month']];
    const size = { minute: 1 / 60, hour: 1, day: 24, month: 730 };
    const [step, unit] = steps.find(([step, unit]) => hours / (step * size[unit]) <= most) ?? [6, 'month' as const];
    const time = new Date(from * 1000);
    time.setSeconds(0, 0);
    if (unit === 'minute') time.setMinutes(Math.floor(time.getMinutes() / step) * step);
    else time.setMinutes(0);
    if (unit === 'hour') time.setHours(Math.floor(time.getHours() / step) * step);
    if (unit === 'day' || unit === 'month') time.setHours(0);
    if (unit === 'month') time.setDate(1);
    const found = [];
    for (let i = 0; i < 100 && time.getTime() / 1000 < to; i++) {
        const seconds = time.getTime() / 1000;
        if (seconds >= from) found.push({ at: seconds, whole: unit === 'day' || unit === 'month' || time.getHours() === 0 && time.getMinutes() === 0 });
        if (unit === 'minute') time.setMinutes(time.getMinutes() + step);
        else if (unit === 'hour') {
            const next = time.getHours() + step;
            // Through midnight by the calendar: a day has 23 or 25 hours twice a year.
            if (next >= 24) time.setHours(24, 0);
            else time.setHours(next);
        } else if (unit === 'day') time.setDate(time.getDate() + step);
        else time.setMonth(time.getMonth() + step);
    }
    return found;
}

/** The sign of something that happened: a shape for each kind, so that the colour is not needed. */
export function Sign({ kind, x, y }: { kind: Kind; x: number; y: number }) {
    const shape: Record<Kind, string> = {
        start: 'M-3 -4.2 4 0-3 4.2Z',
        restart: 'M-4.6 -4 0 -.4V-4L4.6 0 0 4V.4L-4.6 4Z',
        stop: 'M-2.5 -3.5h5a1 1 0 0 1 1 1v5a1 1 0 0 1-1 1h-5a1 1 0 0 1-1-1v-5a1 1 0 0 1 1-1Z',
        crash: 'M0 -4.6 4.8 3.8h-9.6Z',
        node: 'M0 -4.6 4.8 3.8h-9.6Z',
        version: 'M0 -4.8 4.8 0 0 4.8-4.8 0Z',
        game: 'M0 -4.8 4.8 0 0 4.8-4.8 0Z',
        backup: 'M-4 -3h8v2h-8ZM-4 1h8v2h-8Z',
        backup_failed: 'M0 -4.6 4.8 3.8h-9.6Z',
        install: 'M0 4.4-4.4 0h2.6v-4.4h3.6V0h2.6Z',
        install_failed: 'M0 -4.6 4.8 3.8h-9.6Z',
        moved: 'M-4.6 -1.6H.6v-2.6L4.8 0 .6 4.2V1.6h-5.2Z',
    };
    return <path className='insix-sign' data-bad={BAD.has(kind) || undefined} transform={`translate(${x} ${y})`} d={shape[kind]} />;
}

interface Props {
    title: string;
    from: number;
    to: number;
    step: number;
    rows: Row[];
    lines: Line[];
    /** The highest value of each point, as a light area above the line. */
    most?: Field;
    measure: Measure;
    before?: { step: number; rows: Row[]; name: string } | null;
    /** Where it is full; `limitName` stands at the line. */
    limit?: number;
    limitName?: string;
    marks?: Mark[];
    /** The moment the reader points at, the same in all charts of a page. */
    cursor: number | null;
    onCursor: (time: number | null) => void;
    /** What it comes to, while nobody points at anything. */
    whole: string;
    /** Height of the drawing itself. */
    high?: number;
}

type Dot = [number, number];

export function Chart({ title, from, to, step, rows, lines, most, measure, before, limit = 0, limitName, marks = [], cursor, onCursor, whole, high: HIGH = 148 }: Props) {
    const format = useFormat();
    const { t, time, moment } = format;
    const about = useId();
    const box = useRef<HTMLDivElement>(null);
    const [wide, setWide] = useState(0);
    useEffect(() => {
        // At once, not with the first message of the observer: that one can stay away while the window changes its size.
        setWide(Math.floor(box.current!.clientWidth));
        const watch = new ResizeObserver(([entry]) => setWide(Math.floor(entry!.contentRect.width)));
        watch.observe(box.current!);
        return () => watch.disconnect();
    }, []);

    const drawn = useMemo(() => {
        const values = (rows: Row[], field: Field) => rows.flatMap((row) => (typeof row[col(field)] === 'number' ? [row[col(field)] as number] : []));
        const highest = Math.max(0, ...lines.flatMap(({ field }) => [...values(rows, field), ...values(before?.rows ?? [], field)]), ...(most ? values(rows, most) : []));
        // The limit is the top as soon as it is anywhere near, otherwise the line would lie on the floor.
        const near = limit > 0 && highest >= limit * 0.35;
        const top = near ? Math.max(limit, highest > limit * 1.02 ? roof(highest, measure) : limit) : roof(highest, measure);
        const right = Math.max(SIDE + 1, wide - 8);
        const x = (time: number) => SIDE + ((time - from) / (to - from)) * (right - SIDE);
        const y = (value: number) => TOP + (1 - Math.min(1, value / top)) * HIGH;
        /** Pieces without a gap. What is missing stays missing: nothing is drawn across it. */
        const pieces = (rows: Row[], field: Field, step: number): Dot[][] => {
            const all: Dot[][] = [];
            let last = -Infinity;
            for (const row of rows) {
                const value = row[col(field)];
                if (typeof value !== 'number') continue;
                if (row[0] - last > step * 1.5) all.push([]);
                all[all.length - 1]!.push([x(Math.min(to, Math.max(from, row[0] + step / 2))), y(value)]);
                last = row[0];
            }
            return all;
        };
        const path = (dots: Dot[]) => dots.map(([x, y], i) => `${i ? 'L' : 'M'}${x.toFixed(1)} ${y.toFixed(1)}`).join('');
        const under = (dots: Dot[]) => `${path(dots)}L${dots.at(-1)![0].toFixed(1)} ${TOP + HIGH}L${dots[0]![0].toFixed(1)} ${TOP + HIGH}Z`;
        return {
            x, y, top, near, right,
            lines: lines.map(({ field }) => pieces(rows, field, step)),
            old: before ? lines.slice(0, 1).map(({ field }) => pieces(before.rows, field, before.step)) : [],
            high: most ? pieces(rows, most, step) : [],
            path, under,
        };
    }, [rows, lines, most, before, limit, measure, from, to, step, wide, HIGH]);

    /** The point below the finger or the mouse. */
    const index = useMemo(() => {
        if (cursor === null || !rows.length) return -1;
        let best = 0;
        for (let i = 1; i < rows.length; i++) if (Math.abs(rows[i]![0] + step / 2 - cursor) <= Math.abs(rows[best]![0] + step / 2 - cursor)) best = i;
        return Math.abs(rows[best]![0] + step / 2 - cursor) <= Math.max(step, (to - from) / 40) ? best : -1;
    }, [cursor, rows, step, from, to]);
    const row = index >= 0 ? rows[index]! : null;
    const old = row && before ? before.rows.find((one) => one[0] <= row[0] && one[0] + before.step > row[0]) : undefined;
    const value = (row: Row, field: Field) => (typeof row[col(field)] === 'number' ? say(format, measure, row[col(field)] as number) : t('unknown'));
    const read = row
        ? [
              moment(row[0]),
              ...lines.map(({ field, name }) => (lines.length > 1 ? `${name} ${value(row, field)}` : row[2] === 0 && measure !== 'bytes' ? t('off') : value(row, field))),
              ...(most && row[2] > 0 && row[col(most)] !== row[col(lines[0]!.field)] ? [t('highest', { value: value(row, most) })] : []),
              ...(old && lines.length === 1 ? [`${before!.name} ${value(old, lines[0]!.field)}`] : []),
          ]
        : [];

    const point = (event: PointerEvent<HTMLDivElement>) => {
        const left = event.currentTarget.getBoundingClientRect().left;
        const part = (event.clientX - left - SIDE) / (drawn.right - SIDE);
        onCursor(from + Math.min(1, Math.max(0, part)) * (to - from));
    };
    const key = (event: KeyboardEvent) => {
        // Time runs from left to right in every language, so the keys do too.
        const jump: Record<string, number> = { ArrowRight: 1, ArrowUp: 1, ArrowLeft: -1, ArrowDown: -1, PageUp: 10, PageDown: -10, Home: -Infinity, End: Infinity };
        if (event.key === 'Escape' && cursor !== null) {
            event.stopPropagation();
            onCursor(null);
        } else if (event.key in jump && rows.length) {
            event.preventDefault();
            const next = Math.min(rows.length - 1, Math.max(0, (index < 0 ? rows.length : index) + jump[event.key]!));
            onCursor(rows[next]![0] + step / 2);
        }
    };

    const few = wide < 420;
    const longest = to - from;
    const lower = [0, 0.5, 1];
    // Where two would lie on each other the one that matters more stays. All of them are in the list below.
    const weight = (one: Mark) => (BAD.has(one.kind) ? 2 : one.kind === 'version' || one.kind === 'game' ? 1 : 0);
    const signs = [...marks].sort((a, b) => weight(b) - weight(a)).reduce<Mark[]>((shown, one) => (shown.some((other) => Math.abs(drawn.x(other.at) - drawn.x(one.at)) < 11) ? shown : [...shown, one]), []);
    return (
        <figure className='insix-chart'>
            <figcaption>
                <h3 id={about}>{title}</h3>
                {/* What is pointed at stands here and not beside the mouse, so nothing covers the line and a finger hides nothing. */}
                <p className='insix-read' data-pointed={row ? true : undefined}>
                    {row ? read.map((one, i) => <bdi key={i}>{one}</bdi>) : whole}
                </p>
            </figcaption>
            <div
                ref={box}
                className='insix-plot'
                dir='ltr'
                tabIndex={0}
                role='slider'
                aria-labelledby={about}
                aria-orientation='horizontal'
                aria-valuemin={0}
                aria-valuemax={Math.max(0, rows.length - 1)}
                aria-valuenow={Math.max(0, index)}
                aria-valuetext={row ? read.join(', ') : whole}
                onKeyDown={key}
                onPointerMove={point}
                onPointerDown={point}
                onPointerLeave={(event) => event.pointerType === 'mouse' && onCursor(null)}
                onBlur={() => onCursor(null)}
            >
                {wide > 0 && (
                    <svg width={wide} height={TOP + HIGH + BELOW} aria-hidden='true'>
                        {lower.map((part) => (
                            <g key={part}>
                                <line className='insix-grid' x1={SIDE} x2={drawn.right} y1={drawn.y(part * drawn.top)} y2={drawn.y(part * drawn.top)} />
                                <text className='insix-tick' x={SIDE - 8} y={drawn.y(part * drawn.top) + 4} textAnchor='end'>
                                    {say(format, measure, part * drawn.top)}
                                </text>
                            </g>
                        ))}
                        {ticks(from, to, few ? 4 : 7).map(({ at, whole }) => {
                            const x = drawn.x(at);
                            return x > SIDE + 12 && x < drawn.right - 12 ? (
                                <text key={at} className='insix-tick' x={x} y={TOP + HIGH + 17} textAnchor='middle'>
                                    {whole ? time(at, longest > 100 * 86_400 ? { month: 'short' } : longest > 86_400 * 8.5 || few ? { day: 'numeric', month: 'short' } : { weekday: 'short', day: 'numeric' }) : time(at, { hour: '2-digit', minute: '2-digit' })}
                                </text>
                            ) : null;
                        })}
                        {marks.filter((one) => ['crash', 'node', 'version', 'game'].includes(one.kind)).map((one, i) => (
                            <line key={i} className='insix-when' data-bad={one.kind === 'crash' || one.kind === 'node' || undefined} x1={drawn.x(one.at)} x2={drawn.x(one.at)} y1={TOP} y2={TOP + HIGH} />
                        ))}
                        {drawn.high.map((dots, i) => <path key={i} className='insix-high' d={drawn.under(dots)} />)}
                        {drawn.old.flat().map((dots, i) => <path key={i} className='insix-old' d={drawn.path(dots)} />)}
                        {lines.length === 1 && drawn.lines[0]!.map((dots, i) => <path key={i} className='insix-under' d={drawn.under(dots)} />)}
                        {drawn.lines.map((pieces, line) =>
                            pieces.map((dots, i) =>
                                dots.length === 1 ? <circle key={`${line}-${i}`} className='insix-dot' data-line={line} cx={dots[0]![0]} cy={dots[0]![1]} r={2} /> : <path key={`${line}-${i}`} className='insix-line' data-line={line} d={drawn.path(dots)} />,
                            ),
                        )}
                        {drawn.near && limitName && (
                            <line className='insix-limit' x1={SIDE} x2={drawn.right} y1={drawn.y(limit)} y2={drawn.y(limit)} />
                        )}
                        {signs.map((one, i) => <Sign key={i} kind={one.kind} x={drawn.x(one.at)} y={7} />)}
                        {row && (
                            <g>
                                <line className='insix-cursor' x1={drawn.x(row[0] + step / 2)} x2={drawn.x(row[0] + step / 2)} y1={TOP} y2={TOP + HIGH} />
                                {lines.map(({ field }, line) => typeof row[col(field)] === 'number' && <circle key={field} className='insix-dot insix-dot-on' data-line={line} cx={drawn.x(row[0] + step / 2)} cy={drawn.y(row[col(field)] as number)} r={4.5} />)}
                            </g>
                        )}
                    </svg>
                )}
            </div>
            {(lines.length > 1 || before || (drawn.near && limitName)) && (
                <ul className='insix-legend'>
                    {(lines.length > 1 || before) && lines.map(({ field, name }, line) => <li key={field}><i data-line={line} />{name}</li>)}
                    {before && <li><i data-old />{before.name}</li>}
                    {drawn.near && limitName && <li><i data-limit />{limitName}</li>}
                </ul>
            )}
        </figure>
    );
}
