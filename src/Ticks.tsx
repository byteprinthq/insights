import { httpErrorToHuman } from '@pterodactyl/sdk';
import { useMutation, useQueryClient } from '@tanstack/react-query';
import { setTicks, type Ticks } from './api';
import { useFormat } from './format';
import { Panel, Toggle } from './ui';

/** Whether the game is asked how smoothly it runs. Off until somebody wants it, because each question leaves lines in the console. */
export function TicksPanel({ uuid, ticks }: { uuid: string; ticks: Ticks }) {
    const { t, moment } = useFormat();
    const queries = useQueryClient();
    const change = useMutation({ mutationFn: (on: boolean) => setTicks(uuid, on), onSuccess: () => queries.invalidateQueries({ queryKey: ['insights', uuid], predicate: ({ queryKey }) => typeof queryKey[2] === 'object' }) });
    const now = change.data ?? ticks;
    return (
        <Panel className='insix-first'>
            <div>
                <h2>{t('ticks.title')}</h2>
                <p className='insix-also'>{t('ticks.about')}</p>
                <p role='status' className='insix-also'>
                    {now.on && (now.state === 'asked' && now.told ? t('ticks.told', { time: moment(now.told) }) : t(now.state === 'silent' ? 'ticks.silent' : 'ticks.searching'))}
                </p>
                {!!change.error && <p role='alert' className='insix-wrong'>{httpErrorToHuman(change.error)}</p>}
            </div>
            <Toggle on={now.on} onChange={(on) => !change.isPending && change.mutate(on)}>
                {t('ticks.switch')}
            </Toggle>
        </Panel>
    );
}
