import { queryClient, resolvePanelDestination } from '@pterodactyl/sdk';
import { keepPreviousData, QueryClientProvider, useQuery } from '@tanstack/react-query';
import { useEffect, useMemo, useState, type KeyboardEvent, type MouseEvent } from 'react';
import { createRoot } from 'react-dom/client';
import { figures, type Figure, type Figures, type Range3 } from './api';
import { arrow } from './arrows';
import { Chart, say } from './Chart';
import { useFormat, type Format } from './format';
import type { Piece } from './piece';
import { chosen, parse, rows } from './shape';
import { Picks } from './ui';

const KNOWN = ['people', 'processor', 'memory', 'disk', 'network', 'ticks', 'frames', 'chunks', 'entities'];
const RANGES: Range3[] = ['day', 'week', 'month'];

/** Into the element somebody placed. It has a root of its own: whatever goes wrong in here stays in here. */
export function draw(element: Piece, shown: boolean) {
    element.root ??= createRoot(element);
    element.root.render(
        shown ? (
            <QueryClientProvider client={queryClient}>
                <Shown place={element} server={element.getAttribute('server')!} show={element.getAttribute('show')} day={element.getAttribute('day')} />
            </QueryClientProvider>
        ) : null
    );
}

const nameOf = (format: Format, name: string, one: Figure) => (KNOWN.includes(name) ? format.t(`figure.${name}`) : one.label!);

function Shown({ place, server, show, day }: { place: HTMLElement; server: string; show: string | null; day: string | null }) {
    const format = useFormat();
    const { t, dir, waits, moment } = format;
    const [range, setRange] = useState<Range3>('day');
    const [open, setOpen] = useState('');
    const [cursor, setCursor] = useState<number | null>(null);
    const given = useMemo(() => parse(day), [day]);
    const asks = range !== 'day' || day === null;
    const { data, error, isPlaceholderData } = useQuery({
        queryKey: ['insights', server, 'figures', range],
        queryFn: () => figures(server, range),
        enabled: asks,
        placeholderData: keepPreviousData,
        refetchInterval: range === 'day' ? 60_000 : 300_000,
        retry: false,
    });
    const said: Figures | null | undefined = asks ? (data ?? given) : given;
    const names = said ? chosen(said, show, (name) => KNOWN.includes(name)) : [];
    const stands = !waits && (!!said || !!error);
    // The room kept for it is no longer needed.
    useEffect(() => void (stands && (place.style.minHeight = '')), [stands, place]);
    if (!stands) return null;
    // Asked for by the browser and refused, or nothing known yet: a place without anything in it would only be a riddle.
    if (!said || !names.length)
        return said ? (
            <section dir={dir} className='insix-root insix-figures' aria-label={t('figures.title')}>
                <p className='insix-quiet'>{t('empty.never')}</p>
            </section>
        ) : null;
    const name = names.includes(open) ? open : names[0]!;
    const one = said.figures[name]!;
    const measure = one.unit;
    const value = (given: number | null) => (given === null ? t('unknown') : say(format, measure, given));
    const whole = t(one.least !== null && (name === 'ticks' || name === 'frames') ? 'figures.low' : 'figures.sum', { average: value(one.average), most: value(one.most), least: value(one.least) });
    const crashes = said.marks.filter((mark) => mark.kind === 'crash').length;
    return (
        <section dir={dir} className='insix-root insix-figures' aria-label={t('figures.title')}>
            <header className='insix-figures-top'>
                <p className='insix-figures-state'>
                    <i className='insix-state' data-state={said.state ?? 'unknown'} />
                    <strong>{t(`state.${['running', 'offline', 'starting', 'stopping'].includes(said.state ?? '') ? said.state : 'unknown'}`)}</strong>
                    {crashes > 0 && <span className='insix-wrong'>{format.many('said.crash', { count: crashes })}</span>}
                </p>
                <Picks label={t('range.name')} options={RANGES.map((value) => ({ value, label: t(`figures.${value}`) }))} picked={range} onPick={(range) => { setCursor(null); setRange(range); }} />
            </header>
            <Tiles names={names} said={said} picked={name} onPick={(name) => { setCursor(null); setOpen(name); }} format={format} />
            {error && asks && range !== 'day' ? <p role='alert' className='insix-wrong'>{t('figures.trouble')}</p> : null}
            <div data-pale={isPlaceholderData || undefined} className='insix-figures-chart' aria-busy={isPlaceholderData}>
                <Chart
                    title={nameOf(format, name, one)}
                    from={said.from}
                    to={said.to}
                    step={said.step}
                    rows={rows(said, name)}
                    lines={[{ field: 3, name: nameOf(format, name, one) }]}
                    measure={measure}
                    limit={one.limit ?? 0}
                    limitName={one.limit === null ? undefined : t('limit', { value: value(one.limit) })}
                    marks={said.marks}
                    cursor={cursor}
                    onCursor={setCursor}
                    whole={whole}
                    high={120}
                />
            </div>
            {said.seen !== null && said.state === null && <p className='insix-quiet'>{t('silent', { time: moment(said.seen) })}</p>}
            <Words names={names} said={said} format={format} />
            <More server={server}>{t('box.open')}</More>
        </section>
    );
}

/** The page of Insights; nowhere to go where it is not shown. */
function path(server: string): string | null {
    try {
        return resolvePanelDestination({ extension: 'insights', screen: 'main', params: { id: server.slice(0, 8) } }).pathname;
    } catch {
        return null;
    }
}

/** A link of the panel. The root above has no part in the panel's router, but that listens to the history of the browser. */
function More({ server, children }: { server: string; children: string }) {
    const pathname = path(server);
    if (!pathname) return null;
    const open = (event: MouseEvent) => {
        if (event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        history.pushState({}, '', pathname);
    };
    return (
        <a className='insix-link' href={pathname} onClick={open}>
            {children}
        </a>
    );
}

/** The figures now, one beside the other. The chosen one is the chart below: one group of radio buttons, so the arrows move within it. */
function Tiles({ names, said, picked, onPick, format }: { names: string[]; said: Figures; picked: string; onPick: (name: string) => void; format: Format }) {
    const { t, dir } = format;
    const key = (event: KeyboardEvent<HTMLDivElement>) => {
        const next = arrow(event.key, names.indexOf(picked), names.length, dir === 'rtl');
        if (next === null) return;
        event.preventDefault();
        event.currentTarget.querySelectorAll('button')[next]?.focus();
        onPick(names[next]!);
    };
    return (
        <div role='radiogroup' aria-label={t('figures.which')} className='insix-tiles' onKeyDown={key}>
            {names.map((name) => {
                const one = said.figures[name]!;
                const show = (value: number | null) => (value === null ? t('unknown') : say(format, one.unit, value));
                return (
                    <button key={name} type='button' role='radio' aria-checked={name === picked} tabIndex={name === picked ? 0 : -1} data-on={name === picked || undefined} onClick={() => onPick(name)}>
                        <span>{nameOf(format, name, one)}</span>
                        <strong>{one.now === null ? <span aria-label={t('unknown')}>–</span> : show(one.now)}</strong>
                        <small>{one.limit !== null ? t('figures.of', { value: show(one.limit) }) : one.average !== null ? t('average', { value: show(one.average) }) : ''}</small>
                    </button>
                );
            })}
        </div>
    );
}

/** All of it in words, for whoever does not see the chart. */
function Words({ names, said, format }: { names: string[]; said: Figures; format: Format }) {
    const { t, dir } = format;
    return (
        <div className='insix-hidden'>
            <ul>
                {names.map((name) => {
                    const one = said.figures[name]!;
                    const show = (value: number | null) => (value === null ? t('unknown') : say(format, one.unit, value));
                    return <li key={name}>{`${nameOf(format, name, one)}: ${t('figures.now', { value: show(one.now) })}${dir ? '،' : ','} ${t(name === 'ticks' || name === 'frames' ? 'figures.low' : 'figures.sum', { average: show(one.average), most: show(one.most), least: show(one.least) })}`}</li>;
                })}
            </ul>
        </div>
    );
}
