import { PanelLink, useCurrentServerRequired } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';
import { small } from './api';
import { Spark } from './Spark';
import { useFormat } from './format';

/** On the first page of a server: the last day in two lines. Says nothing while it loads, when it fails and while nothing is known. */
export default function Box({ uuid }: { uuid: string }) {
    const { t, dir, waits, bytes, percent, said } = useFormat();
    const id = useCurrentServerRequired().attributes.identifier;
    const { data } = useQuery({ queryKey: ['insights', uuid, 'box'], queryFn: () => small(uuid), refetchInterval: 300_000, retry: false });
    if (waits || !data?.whole || !data.rows.length) return null;
    const { whole } = data;
    return (
        <section dir={dir} className='insix-root insix-small' aria-label={t('box.title')}>
            <div className='insix-small-text'>
                <h2>{t('box.title')}</h2>
                <p>{data.unusual[0] ? said(data.unusual[0], 1) : t('said.none')}</p>
            </div>
            <Spark {...data} field='cpu' name={t('cpu')} value={whole.cpu === null ? t('unknown') : t('average', { value: percent(whole.cpu) })} />
            <Spark {...data} field='memory' name={t('memory')} value={whole.memory === null ? t('unknown') : t('average', { value: bytes(whole.memory) })} />
            <PanelLink className='insix-link' destination={{ extension: 'insights', screen: 'main', params: { id } }}>
                {t('box.open')}
            </PanelLink>
        </section>
    );
}
