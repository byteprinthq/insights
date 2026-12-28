import { http } from '@pterodactyl/sdk';

/** time, minutes known, minutes on, cpu, cpu_most, memory, memory_most, disk, received and sent in bytes a second, players, players_most */
export type Row = [number, number, number, ...(number | null)[]];
export const at = { cpu: 3, cpu_most: 4, memory: 5, memory_most: 6, disk: 7, rx: 8, tx: 9, players: 10, players_most: 11 } as const;
/** A column by its name, or by its number for figures that are not in the list above. */
export type Field = keyof typeof at | number;
export const col = (field: Field) => (typeof field === 'number' ? field : at[field]);

export type Kind = 'start' | 'stop' | 'restart' | 'crash' | 'node' | 'version' | 'game' | 'backup' | 'backup_failed' | 'install' | 'install_failed' | 'moved';
export interface Mark {
    at: number;
    kind: Kind;
    text: string | null;
}
export interface Said {
    what: string;
    count?: number;
    part?: string;
    percent?: number;
    minutes?: number;
}
export interface Whole {
    n: number;
    on: number;
    cpu: number | null;
    cpu_most: number | null;
    memory: number | null;
    memory_most: number | null;
    disk: number | null;
    rx: number | null;
    tx: number | null;
    players: number | null;
    players_most: number | null;
}
export interface Limits {
    cpu: number;
    memory: number;
    disk: number;
}
export interface Forecast {
    state: 'unknown' | 'full' | 'steady' | 'far' | 'soon';
    known: number;
    days?: number;
    early?: number;
    late?: number | null;
    sure?: 'good' | 'fair' | 'poor';
}
export interface Stretch {
    from: number;
    to: number;
    step: number;
    rows: Row[];
}
export interface Shown extends Stretch {
    limits: Limits;
    weeks: number;
    before: { step: number; rows: Row[] } | null;
    marks: Mark[];
    whole: Whole | null;
    then: Whole | null;
    unusual: Said[];
    disk: Forecast | null;
    own: Own[];
    ticks: Ticks | null;
    looked: number | null;
    silent: boolean;
}
/** Handed in by other extensions, or said by the game. Rows: time, 1, 1, average, lowest, highest. */
export interface Own {
    name: string;
    label: string | null;
    step: number;
    rows: Row[];
}
export interface Ticks {
    on: boolean;
    state: 'off' | 'searching' | 'silent' | 'asked';
    told: number | null;
}
/** The answer to the question "insights.figures" of the panel, docs/for-extensions.md. */
export interface Figure {
    unit: 'percent' | 'bytes' | 'rate' | 'count';
    limit: number | null;
    now: number | null;
    average: number | null;
    least: number | null;
    most: number | null;
    points: (number | null)[];
    label?: string | null;
}
export type Range3 = 'day' | 'week' | 'month';
export interface Figures {
    range: Range3;
    from: number;
    to: number;
    step: number;
    state: string | null;
    seen: number | null;
    figures: Record<string, Figure>;
    marks: Mark[];
}
export interface Heat {
    what: 'people' | 'processor';
    from: number;
    weeks: number;
    most: number;
    cells: (number | null)[];
    hours: number;
}
export interface Small extends Stretch {
    limits: Limits;
    whole: Whole | null;
    unusual: Said[];
}
type Three<T> = { cpu: T; memory: T; disk: T };
export interface NodeRow {
    id: number;
    name: string;
    servers: number;
    seen: number | null;
    silent: boolean;
    size: Three<number | null>;
    may: { memory: number | null; disk: number | null };
    promised: Three<number>;
    free: Three<number>;
    used: (Three<number | null> & { players: number | null }) | null;
    full: { disk: Forecast; memory: Forecast };
}
export interface Busy {
    id: string;
    name: string;
    node: string;
    cpu: number | null;
    cpu_most: number | null;
    memory: number | null;
    memory_most: number | null;
    disk: number | null;
    rx: number | null;
    tx: number | null;
    players_most: number | null;
    crashes: number;
    cpu_limit: number;
    memory_limit: number;
    disk_limit: number;
    ran: number;
}
export interface Advice {
    what: 'cpu' | 'memory' | 'disk';
    way: 'large' | 'small';
    now: number;
    then: number;
    used: number;
    days: number;
}
export interface Advised {
    id: string;
    name: string;
    node: string;
    advice: Advice[];
}

export type Asked = { range: 'hour' | 'day' | 'week' | 'month' | 'year' } | { range: 'own'; from: number; to: number };

const zone = Intl.DateTimeFormat().resolvedOptions().timeZone || undefined;
const get = async <T>(url: string, params: object = {}) => (await http.get<T>(url, { params })).data;

export const ofServer = (uuid: string, asked: Asked) => get<Shown>(`/api/client/servers/${uuid}/extensions/insights`, { ...asked, zone });
export const small = (uuid: string) => get<Small>(`/api/client/servers/${uuid}/extensions/insights/box`, { zone });

const server = (uuid: string) => `/api/client/servers/${uuid}/extensions/insights`;
export const figures = (uuid: string, range: Range3) => get<Figures>(`${server(uuid)}/figures`, { range });
export const heat = (uuid: string, what: Heat['what']) => get<Heat>(`${server(uuid)}/heat`, { what, zone });
export const setTicks = async (uuid: string, on: boolean) => (await http.put<Ticks>(`${server(uuid)}/ticks`, { on })).data;

const admin = '/api/admin/extensions/insights';
export const nodes = () => get<{ nodes: NodeRow[]; kept: number }>(admin);
export const ofNode = (id: number, asked: Asked) => get<Stretch>(`${admin}/nodes/${id}`, { ...asked, zone });
export const busiest = (by: string, days: number) => get<{ servers: Busy[] }>(`${admin}/busiest`, { by, days });
export const sizes = () => get<{ servers: Advised[]; all: number; days: number }>(`${admin}/sizes`);
/** A plain link would come without the headers the panel asks for, so the file is fetched and handed to the browser. */
export async function download(what: 'servers' | 'nodes' | 'sizes', days: number): Promise<void> {
    const { data } = await http.get<Blob>(`${admin}/download/${what}`, { params: { days }, responseType: 'blob' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(data);
    link.download = `insights-${what}.csv`;
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 10_000);
}
