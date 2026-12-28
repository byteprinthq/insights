import './styles.css';
import { definePterodactylExtension, useCurrentServer, useServerPermission } from '@pterodactyl/sdk';
import { lazy, Suspense } from 'react';
import { place } from './piece';
import { useOpen } from './plans';
import { named } from './named';

const Box = lazy(() => import('./Box'));

export default definePterodactylExtension({
    setup({ config, screens, slots }) {
        place();
        screens.register('main', named(() => import('./Page')), { visible: ({ server }) => useOpen('insights', server) });
        screens.register('owner', named(() => import('./Owner')));
        // Switched off by the owner of the panel: the first page of a server does not even ask.
        if (config.box !== false) {
            slots.register('server.console.after', function OnConsole() {
                const server = useCurrentServer();
                const open = useOpen('insights', server);
                const may = useServerPermission('ext.insights.view');
                return server && open && may ? (
                    <Suspense fallback={null}>
                        <Box uuid={server.attributes.uuid} />
                    </Suspense>
                ) : null;
            });
        }
    },
});
