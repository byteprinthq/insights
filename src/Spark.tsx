import { at, type Row } from './api';

/** A line without an axis. The words beside it say what it comes to. */
export function Spark({ from, to, step, rows, field, name, value }: { from: number; to: number; step: number; rows: Row[]; field: keyof typeof at; name: string; value: string }) {
    const known = rows.filter((row) => typeof row[at[field]] === 'number');
    const most = Math.max(1e-9, ...known.map((row) => row[at[field]] as number));
    let last = -Infinity;
    const path = known
        .map((row) => {
            const start = row[0] - last > step * 1.5;
            last = row[0];
            return `${start ? 'M' : 'L'}${(((row[0] + step / 2 - from) / (to - from)) * 160).toFixed(1)} ${(30 - ((row[at[field]] as number) / most) * 27).toFixed(1)}`;
        })
        .join('');
    return (
        <div className='insix-spark'>
            <svg viewBox='0 0 160 32' preserveAspectRatio='none' aria-hidden='true'>
                <path className='insix-line' d={path} vectorEffect='non-scaling-stroke' />
            </svg>
            <p>
                <span>{name}</span> <bdi>{value}</bdi>
            </p>
        </div>
    );
}
