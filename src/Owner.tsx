import { Button, httpErrorToHuman, PageContentBlock, PageHeading, PanelLink } from '@pterodactyl/sdk';
import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { busiest, download, nodes, ofNode, sizes, type Asked, type Busy, type NodeRow } from './api';
import { Chart, type Line } from './Chart';
import { MIB, useFormat } from './format';
import { nothing } from './nothing';
import { Range } from './Range';
import { Panel, Pending, Picks } from './ui';

type View = 'nodes' | 'sizes' | 'busiest';

/** For administrators: nodes over time, servers that do not fit, and the busiest. */
export default function Owner() {
    const { t, dir, waits } = useFormat();
    const [view, setView] = useState<View>('nodes');
    const [days, setDays] = useState(7);
    const file = useMutation({ mutationFn: () => download(view === 'busiest' ? 'servers' : view, days) });
    if (waits)
        return (
            <PageContentBlock title=''>
                <Pending error={null} again={() => undefined} />
            </PageContentBlock>
        );
    return (
        <PageContentBlock title={t('title')}>
            <div dir={dir} className='insix-root'>
                <PageHeading title={t('title')} />
                <div className='insix-bar'>
                    <Picks label={t('view.name')} options={(['nodes', 'sizes', 'busiest'] as const).map((value) => ({ value, label: t(`view.${value}`) }))} picked={view} onPick={setView} />
                    <Button isSecondary color='grey' disabled={file.isPending} onClick={() => file.mutate()}>
                        {t('download')}
                    </Button>
                </div>
                {file.isError && (
                    <p role='alert' className='insix-wrong'>
                        {httpErrorToHuman(file.error)}
                    </p>
                )}
                {view === 'nodes' ? <Nodes /> : view === 'sizes' ? <Sizes /> : <Busiest days={days} onDays={setDays} />}
            </div>
        </PageContentBlock>
    );
}

function Nodes() {
    const { t } = useFormat();
    const { data, error, refetch } = useQuery({ queryKey: ['insights', 'nodes'], queryFn: nodes, refetchInterval: 60_000, retry: 1 });
    const [open, setOpen] = useState<number | null | undefined>(undefined);
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    if (!data.nodes.length)
        return (
            <Panel>
                <p className='insix-lead'>{t('nodes.none')}</p>
            </Panel>
        );
    // The first is open until somebody chooses.
    const shown = open === undefined ? data.nodes[0]!.id : open;
    return (
        <div className='insix-body'>
            {data.nodes.map((node) => (
                <One key={node.id} node={node} open={node.id === shown} onOpen={(on) => setOpen(on ? node.id : null)} />
            ))}
        </div>
    );
}

function One({ node, open, onOpen }: { node: NodeRow; open: boolean; onOpen: (open: boolean) => void }) {
    const format = useFormat();
    const { t, many, bytes, percent, moment, forecast } = format;
    const sizes = (['cpu', 'memory', 'disk'] as const).map((what) => ({ what, show: what === 'cpu' ? percent : bytes, size: node.size[what], used: node.used?.[what] ?? null, promised: node.promised[what], free: node.free[what], may: what === 'cpu' ? node.size.cpu : node.may[what] }));
    return (
        <section className='insix-panel insix-node' aria-label={node.name}>
            <header className='insix-top'>
                <h2>
                    <span aria-hidden className='insix-state' data-silent={node.silent || undefined} />
                    <bdi>{node.name}</bdi>
                </h2>
                <p className='insix-quiet'>{node.silent ? (node.seen === null ? t('nodes.never') : t('silent', { time: moment(node.seen) })) : many('servers', { count: node.servers })}</p>
            </header>
            <ul className='insix-meters'>
                {sizes.map(({ what, show, size, used, promised, free, may }) => {
                    const top = Math.max(size ?? 0, promised, used ?? 0, 1);
                    const over = what !== 'cpu' && may !== null && promised > may;
                    return (
                        <li key={what}>
                            <h3>{t(what)}</h3>
                            <div className='insix-meter' aria-hidden='true'>
                                <i style={{ inlineSize: `${((size ?? top) / top) * 100}%` }} />
                                <i data-used style={{ inlineSize: `${((used ?? 0) / top) * 100}%` }} />
                                <i data-promised style={{ insetInlineStart: `calc(${(promised / top) * 100}% - 2px)` }} />
                            </div>
                            <p>
                                <strong>{used === null ? t('unknown') : t('nodes.used', { value: show(used) })}</strong>{' '}
                                {size ? t('nodes.promised', { value: show(promised), size: show(size) }) : t('nodes.promised_only', { value: show(promised) })} {free > 0 && many('nodes.free', { count: free })}
                            </p>
                            {over && <p className='insix-wrong'>{t('nodes.over')}</p>}
                            {what !== 'cpu' && <p className='insix-quiet'>{forecast(node.full[what], what)}</p>}
                        </li>
                    );
                })}
            </ul>
            <button type='button' className='insix-link' aria-expanded={open} onClick={() => onOpen(!open)}>
                {t(open ? 'nodes.close' : 'nodes.open')}
            </button>
            {open && <Time node={node} />}
        </section>
    );
}

function Time({ node }: { node: NodeRow }) {
    const { t, bytes, percent, number } = useFormat();
    const [asked, setAsked] = useState<Asked>({ range: 'week' });
    const [cursor, setCursor] = useState<number | null>(null);
    const { data, error, refetch, isPlaceholderData } = useQuery({ queryKey: ['insights', 'node', node.id, asked], queryFn: () => ofNode(node.id, asked), placeholderData: keepPreviousData, refetchInterval: 300_000, retry: 1 });
    const line = (field: Line['field'], name = ''): Line[] => [{ field, name }];
    const most = (field: number) => Math.max(0, ...(data?.rows ?? []).map((row) => row[field] ?? 0));
    return (
        <div className='insix-time'>
            <Range asked={asked} onAsk={setAsked} year />
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : !data.rows.length ? (
                <p className='insix-quiet'>{t('empty.time')}</p>
            ) : (
                <div className='insix-charts' data-pale={isPlaceholderData || undefined}>
                    <Chart {...data} title={t('cpu')} measure='percent' lines={line('cpu')} most='cpu_most' limit={node.size.cpu ?? 0} limitName={node.size.cpu ? t('nodes.size', { value: percent(node.size.cpu) }) : undefined} cursor={cursor} onCursor={setCursor} whole={t('at_most', { value: percent(most(4)) })} />
                    <Chart {...data} title={t('memory')} measure='bytes' lines={line('memory')} most='memory_most' limit={node.size.memory ?? 0} limitName={t('nodes.size', { value: bytes(node.size.memory ?? 0) })} cursor={cursor} onCursor={setCursor} whole={t('at_most', { value: bytes(most(6)) })} />
                    <Chart {...data} title={t('disk')} measure='bytes' lines={line('disk')} limit={node.size.disk ?? 0} limitName={t('nodes.size', { value: bytes(node.size.disk ?? 0) })} cursor={cursor} onCursor={setCursor} whole={t('at_most', { value: bytes(most(7)) })} />
                    <Chart {...data} title={t('network')} measure='rate' lines={[{ field: 'rx', name: t('received') }, { field: 'tx', name: t('sent') }]} cursor={cursor} onCursor={setCursor} whole={t('all_servers')} />
                    {most(11) > 0 && <Chart {...data} title={t('players')} measure='count' lines={line('players')} most='players_most' cursor={cursor} onCursor={setCursor} whole={t('at_most', { value: number(most(11)) })} />}
                </div>
            )}
        </div>
    );
}

const Name = ({ id, name, node }: { id: string; name: string; node: string }) => (
    <p className='insix-name'>
        <PanelLink destination={{ extension: 'insights', screen: 'main', params: { id } }}>
            <bdi>{name}</bdi>
        </PanelLink>
        <bdi className='insix-quiet'>{node}</bdi>
    </p>
);

function Sizes() {
    const { t, many, bytes, percent } = useFormat();
    const { data, error, refetch } = useQuery({ queryKey: ['insights', 'sizes'], queryFn: sizes, retry: 1 });
    if (!data) return <Pending error={error} again={() => void refetch()} />;
    return (
        <Panel title={t('sizes.title')}>
            <p className='insix-quiet'>{t('sizes.about')}</p>
            {data.servers.length ? (
                <ul className='insix-list'>
                    {data.servers.map((one) => (
                        <li key={one.id}>
                            <Name {...one} />
                            <ul>
                                {one.advice.map(({ what, way, now, then, used, days }) => {
                                    const show = what === 'cpu' ? percent : (value: number) => bytes(value * MIB);
                                    return (
                                        <li key={what}>
                                            <strong>{t(`sizes.${way}`, { what: t(what), now: show(now), then: show(then) })}</strong>{' '}
                                            <span className='insix-quiet'>{way === 'small' && what !== 'disk' ? many('sizes.full', { count: days }) : t('sizes.used', { used: what === 'cpu' ? percent(used) : bytes(used) })}</span>
                                        </li>
                                    );
                                })}
                            </ul>
                        </li>
                    ))}
                </ul>
            ) : (
                <p className='insix-lead'>{t('sizes.none')}</p>
            )}
            {data.all > data.servers.length && <p className='insix-quiet'>{t('sizes.rest', { shown: data.servers.length, all: data.all })}</p>}
        </Panel>
    );
}

const BY = ['cpu', 'memory', 'disk', 'network', 'players', 'crashes'] as const;

function Busiest({ days, onDays }: { days: number; onDays: (days: number) => void }) {
    const { t, many, bytes, percent, number } = useFormat();
    const [by, setBy] = useState<(typeof BY)[number]>('cpu');
    const { data, error, refetch, isPlaceholderData } = useQuery({ queryKey: ['insights', 'busiest', by, days], queryFn: () => busiest(by, days), placeholderData: keepPreviousData, retry: 1 });
    const known = (one: Busy) => ({ cpu: one.cpu, memory: one.memory, disk: one.disk, network: one.rx === null && one.tx === null ? null : (one.rx ?? 0) + (one.tx ?? 0), players: one.players_most, crashes: one.crashes })[by];
    const value = (one: Busy) => known(one) ?? 0;
    const say = by === 'cpu' ? percent : by === 'players' || by === 'crashes' ? number : bytes;
    const shown = (data?.servers ?? []).filter((one) => value(one) > 0);
    const top = Math.max(1e-9, ...shown.map(value));
    return (
        <Panel title={t('busiest.title')}>
            <div className='insix-bar'>
                <Picks label={t('busiest.by')} options={BY.map((value) => ({ value, label: t(value) }))} picked={by} onPick={setBy} />
                <Picks label={t('range.name')} options={[1, 7, 30, 90].map((value) => ({ value, label: many('busiest.days', { count: value }) }))} picked={days} onPick={onDays} />
            </div>
            <p className='insix-quiet'>{t(`busiest.about_${by}`)}</p>
            {!data ? (
                <Pending error={error} again={() => void refetch()} />
            ) : shown.length ? (
                <ol className='insix-list insix-ranks' data-pale={isPlaceholderData || undefined}>
                    {shown.map((one) => (
                        <li key={one.id}>
                            <Name {...one} />
                            <span className='insix-rank' aria-hidden='true'>
                                <i style={{ inlineSize: `${(value(one) / top) * 100}%` }} />
                            </span>
                            <strong>
                                <bdi>{say(value(one))}</bdi>
                            </strong>
                        </li>
                    ))}
                </ol>
            ) : (
                <p className='insix-lead'>{t(nothing(data.servers.map(known)))}</p>
            )}
        </Panel>
    );
}
