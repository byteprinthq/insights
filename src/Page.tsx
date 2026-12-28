import { PageHeading, ServerContentBlock, useCurrentServerRequired } from '@pterodactyl/sdk';
import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { ofServer, type Asked, type Own, type Shown, type Whole } from './api';
import { Chart, Sign, type Line, type Measure } from './Chart';
import { useFormat } from './format';
import { HeatMap } from './Heat';
import { Range } from './Range';
import { silentSince } from './silent';
import { Table } from './Table';
import { TicksPanel } from './Ticks';
import { Panel, Pending, Toggle } from './ui';

export default function Page() {
    const { uuid } = useCurrentServerRequired().attributes;
    const { t, dir, waits } = useFormat();
    const [asked, setAsked] = useState<Asked>({ range: 'day' });
    const { data, error, refetch, isPlaceholderData } = useQuery({
        queryKey: ['insights', uuid, asked],
        queryFn: () => ofServer(uuid, asked),
        // What is there stays there, a little paler, until the new comes: nothing jumps.
        placeholderData: keepPreviousData,
        refetchInterval: asked.range === 'hour' || asked.range === 'day' ? 60_000 : 300_000,
        retry: 1,
    });
    return (
        <ServerContentBlock title={t('title')}>
            <div dir={dir} className='insix-root'>
                {waits ? (
                    <Pending error={null} again={() => undefined} />
                ) : (
                    <>
                        <PageHeading title={t('title')} />
                        <Range asked={asked} onAsk={setAsked} />
                        {data ? <Server uuid={uuid} shown={data} pale={isPlaceholderData && !error} /> : <Pending error={error} again={() => void refetch()} />}
                        {data && error ? <Pending error={error} again={() => void refetch()} /> : null}
                    </>
                )}
            </div>
        </ServerContentBlock>
    );
}

function Server({ uuid, shown, pale }: { uuid: string; shown: Shown; pale: boolean }) {
    const format = useFormat();
    const { t, dir, bytes, rate, percent, number, then, said, moment, forecast } = format;
    const [compare, setCompare] = useState(true);
    const [table, setTable] = useState(false);
    const [cursor, setCursor] = useState<number | null>(null);
    const { from, to, step, rows, limits, marks, whole } = shown;
    const time = { from, to, step, cursor, onCursor: setCursor, marks };
    const before = compare && shown.before?.rows.length ? { ...shown.before, name: then(shown.weeks) } : null;

    if (!rows.length)
        return (
            <Panel>
                <p className='insix-lead'>{shown.looked === null ? t('empty.never') : shown.silent ? t('empty.silent') : t('empty.time')}</p>
                <p className='insix-quiet'>{shown.looked === null ? t('empty.never_about') : t('empty.about')}</p>
            </Panel>
        );

    /** "34 % on average, 20 % more than a week earlier" */
    const sum = (field: keyof Whole, show: (value: number) => string) => {
        const now = whole?.[field] ?? null;
        const old = shown.then?.[field] ?? null;
        if (now === null) return t('unknown');
        const average = t('average', { value: show(now) });
        if (!compare || old === null || shown.then!.n < whole!.n / 2) return average;
        const change = old > 0 ? Math.round((now / old - 1) * 100) : 0;
        return t('both', { one: average, two: Math.abs(change) < 5 || old === 0 ? t('same', { then: then(shown.weeks) }) : t(change > 0 ? 'more' : 'less', { percent: percent(Math.abs(change)), then: then(shown.weeks) }) });
    };
    const disk = whole?.disk ?? null;
    const since = silentSince(shown.silent, shown.looked);
    const single = (field: Line['field'], name: string): Line[] => [{ field, name }];
    const chart = (title: string, measure: Measure, lines: Line[], more: Partial<Parameters<typeof Chart>[0]> & { whole: string }) => <Chart {...time} title={title} measure={measure} rows={rows} lines={lines} before={before} {...more} />;
    return (
        <div className='insix-body' data-pale={pale || undefined} aria-busy={pale}>
            <Panel className='insix-first'>
                <div role='status'>
                    {since !== null && <p className='insix-wrong'>{t('silent', { time: moment(since) })}</p>}
                    <p className='insix-lead'>{shown.unusual.length ? said(shown.unusual[0]!, shown.weeks) : t('said.none')}</p>
                    {shown.unusual.slice(1).map((one) => (
                        <p key={one.what} className='insix-also'>
                            {said(one, shown.weeks)}
                        </p>
                    ))}
                    {shown.disk && <p className='insix-also'>{forecast(shown.disk, 'disk')}</p>}
                </div>
                <div className='insix-acts'>
                    {shown.before && !table && (
                        <Toggle on={compare} onChange={setCompare}>
                            {t('compare', { then: then(shown.weeks) })}
                        </Toggle>
                    )}
                    <Toggle on={table} onChange={setTable}>
                        {t('table.show')}
                    </Toggle>
                </div>
            </Panel>
            {table ? (
                <Table rows={rows} />
            ) : (
                <div className='insix-charts'>
                    {chart(t('cpu'), 'percent', single('cpu', t('now')), { most: 'cpu_most', limit: limits.cpu, limitName: t('limit', { value: percent(limits.cpu) }), whole: sum('cpu', percent) })}
                    {chart(t('memory'), 'bytes', single('memory', t('now')), { most: 'memory_most', limit: limits.memory, limitName: t('limit', { value: bytes(limits.memory) }), whole: sum('memory', bytes) })}
                    {chart(t('disk'), 'bytes', single('disk', t('now')), { limit: limits.disk, limitName: t('limit', { value: bytes(limits.disk) }), whole: disk === null ? t('unknown') : limits.disk > 0 ? t('of', { value: bytes(disk), limit: bytes(limits.disk) }) : bytes(disk) })}
                    {chart(t('network'), 'rate', [{ field: 'rx', name: t('received') }, { field: 'tx', name: t('sent') }], {
                        before: null,
                        whole: whole?.rx == null ? t('unknown') : t('traffic', { received: bytes(whole.rx), sent: bytes(whole.tx ?? 0) }),
                    })}
                    {rows.some((row) => typeof row[10] === 'number' && row[2] > 0) && chart(t('players'), 'count', single('players', t('now')), { most: 'players_most', whole: whole?.players_most == null ? t('unknown') : t('at_most', { value: number(whole.players_most) }) })}
                    {shown.own.map((one) => <OwnChart key={one.name} one={one} {...time} />)}
                </div>
            )}
            <HeatMap uuid={uuid} people={!!whole && whole.players !== null} />
            {shown.ticks && <TicksPanel uuid={uuid} ticks={shown.ticks} />}
            <Panel title={t('marks.title')}>
                {marks.length ? (
                    <ul className='insix-marks'>
                        {marks.slice(-50).reverse().map((one, i) => (
                            <li key={`${one.at}-${i}`}>
                                <svg viewBox='-7 -7 14 14' width='14' height='14' aria-hidden='true'>
                                    <Sign kind={one.kind} x={0} y={0} />
                                </svg>
                                <span>
                                    {t(`marks.${one.kind}`)}
                                    {one.text && <> <bdi className='insix-text' dir='ltr'>{one.text}</bdi></>}
                                </span>
                                <time dateTime={new Date(one.at * 1000).toISOString()}>{moment(one.at)}</time>
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p className='insix-quiet' dir={dir}>{t('marks.none')}</p>
                )}
            </Panel>
        </div>
    );
}

/** Of another extension, or said by the game: the average, and the lowest or the highest of each point as the area behind it. */
function OwnChart({ one, ...time }: { one: Own } & Pick<Parameters<typeof Chart>[0], 'from' | 'to' | 'cursor' | 'onCursor' | 'marks'>) {
    const { t, number } = useFormat();
    const name = one.label ?? t(`figure.${one.name}`);
    const low = one.name === 'ticks' || one.name === 'frames';
    const value = one.rows.reduce((found, row) => (low ? Math.min(found, row[4] as number) : Math.max(found, row[5] as number)), low ? Infinity : 0);
    return <Chart {...time} step={one.step} title={name} measure='count' rows={one.rows} lines={[{ field: 3, name }]} most={low ? undefined : 5} whole={t(low ? 'at_least' : 'at_most', { value: number(value, value < 100 ? 1 : 0) })} />;
}
