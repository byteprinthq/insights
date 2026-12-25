import type { Row } from './api';
import { say } from './Chart';
import { useFormat } from './format';
import { Panel } from './ui';

/** The same values as the charts, newest first, for those who read better than they look, with or without a screen reader. */
export function Table({ rows }: { rows: Row[] }) {
    const format = useFormat();
    const { t, moment } = format;
    const columns = [
        [t('cpu'), 3, 'percent'],
        [t('memory'), 5, 'bytes'],
        [t('disk'), 7, 'bytes'],
        [t('received'), 8, 'rate'],
        [t('sent'), 9, 'rate'],
        [t('players'), 11, 'count'],
    ] as const;
    return (
        <Panel className='insix-wide'>
            <div className='insix-scroll' tabIndex={0} role='region' aria-label={t('table.name')}>
                <table className='insix-table'>
                    <caption className='insix-hidden'>{t('table.name')}</caption>
                    <thead>
                        <tr>
                            <th scope='col'>{t('table.time')}</th>
                            {columns.map(([name]) => (
                                <th key={name} scope='col' data-number>
                                    {name}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {[...rows].reverse().map((row) => (
                            <tr key={row[0]}>
                                <th scope='row'>{moment(row[0])}</th>
                                {columns.map(([name, field, measure]) => (
                                    <td key={name} data-number>
                                        {typeof row[field] !== 'number' ? t('unknown') : row[2] === 0 && field !== 7 ? t('off') : say(format, measure, row[field] as number)}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </Panel>
    );
}
