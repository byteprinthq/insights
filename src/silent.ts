/** Since when the node is silent, to say so above what was collected. Null: nothing to say, also when it never answered: there is no moment to name. */
export const silentSince = (silent: boolean, looked: number | null): number | null => (silent ? looked : null);
