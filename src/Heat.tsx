import { useQuery } from '@tanstack/react-query';
import { useState, type CSSProperties, type KeyboardEvent, type PointerEvent } from 'react';
import { heat, type Heat } from './api';
import { say } from './Chart';
import { useFormat } from './format';
import { peaks } from './shape';
import { Panel, Picks } from './ui';

/** Monday, 1 January 2024: only its name is used. */
const MONDAY = Date.UTC(2024, 0, 1);

/** The hours of the week, averaged over the last four: when it is full, when it is empty, and so when a restart is in nobody's way. */
export function HeatMap({ uuid, people }: { uuid: string; people: boolean }) {
    const format = useFormat();
    const { t, dir, locale } = format;
    const [picked, setPicked] = useState<Heat['what'] | null>(null);
    const what = picked ?? (people ? 'people' : 'processor');
    const { data } = useQuery({ queryKey: ['insights', uuid, 'heat', what], queryFn: () => heat(uuid, what), staleTime: 600_000, retry: 1 });
    const [at, setAt] = useState<number | null>(null);
    if (!data) return null;
    const day = (index: number, long = false) => new Intl.DateTimeFormat(locale, { weekday: long ? 'long' : 'short', timeZone: 'UTC' }).format(MONDAY + index * 86_400_000);
    const hour = (index: number) => new Intl.DateTimeFormat(locale, { hour: '2-digit', minute: '2-digit', timeZone: 'UTC' }).format(MONDAY + index * 3_600_000);
    const value = (one: number | null) => (one === null ? t('unknown') : say(format, what === 'people' ? 'count' : 'percent', one));
    const { busy, quiet } = peaks(data.cells);
    const sum = data.hours < 24 ? t('heat.early') : [busy && t('heat.busy', { day: day(busy[0], true), time: hour(busy[1]) }), quiet !== null && t('heat.quiet', { time: hour(quiet) })].filter(Boolean).join(' ') || t('heat.zero');
    const point = (event: PointerEvent) => {
        const cell = (document.elementFromPoint(event.clientX, event.clientY) as HTMLElement | null)?.dataset.cell;
        setAt(cell === undefined ? null : Number(cell));
    };
    const key = (event: KeyboardEvent) => {
        const step = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: 24, ArrowUp: -24 }[event.key];
        if (event.key === 'Escape') setAt(null);
        if (!step) return;
        event.preventDefault();
        setAt((old) => (old === null ? 0 : old + step < 0 || old + step > 167 ? old : old + step));
    };
    return (
        <Panel
            title={t('heat.title')}
            side={people ? <Picks label={t('figures.which')} options={(['people', 'processor'] as const).map((value) => ({ value, label: t(`figure.${value}`) }))} picked={what} onPick={(what) => { setAt(null); setPicked(what); }} /> : undefined}
        >
            <p className='insix-read insix-quiet' dir={dir} aria-live='polite'>
                {at === null ? sum : t('heat.cell', { day: day(Math.floor(at / 24), true), time: hour(at % 24), value: value(data.cells[at] ?? null) })}
            </p>
            <div className='insix-heat' dir='ltr' tabIndex={0} role='group' aria-label={t('heat.keys')} onKeyDown={key} onPointerMove={point} onPointerDown={point} onPointerLeave={() => setAt(null)} onBlur={() => setAt(null)}>
                <table>
                    <thead>
                        <tr>
                            <td />
                            {Array.from({ length: 24 }, (_, index) => (
                                <th key={index} scope='col'>
                                    <span aria-hidden={index % 6 > 0 || undefined}>{index % 6 === 0 ? hour(index) : ''}</span>
                                    {index % 6 > 0 && <span className='insix-hidden'>{hour(index)}</span>}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {Array.from({ length: 7 }, (_, row) => (
                            <tr key={row}>
                                <th scope='row'>{day(row)}</th>
                                {data.cells.slice(row * 24, row * 24 + 24).map((one, index) => (
                                    <td key={index} data-cell={row * 24 + index} data-none={one === null || undefined} data-on={at === row * 24 + index || undefined} style={{ '--insix-part': one === null || !data.most ? '0%' : `${Math.min(100, Math.round((one / data.most) * 100))}%` } as CSSProperties}>
                                        <span className='insix-hidden'>{value(one)}</span>
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className='insix-heat-key'>
                {/* From left to right in every language, like the picture above. */}
                <span dir='ltr'>
                    {value(0)}
                    <i aria-hidden='true' />
                    {value(data.most)}
                </span>
                <span className='insix-quiet'>{t('heat.about', { count: data.weeks })}</span>
            </p>
        </Panel>
    );
}
