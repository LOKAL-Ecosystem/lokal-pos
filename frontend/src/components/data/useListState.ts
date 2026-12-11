import { useCallback, useState } from 'react';

/** Search and page for a list; changing the scope returns to page one. */
export function useListState(scope: unknown = null) {
    const [state, setState] = useState({ search: '', page: 1, scope });

    if (state.scope !== scope) {
        setState({ ...state, page: 1, scope });
    }

    const setSearch = useCallback((search: string) => {
        setState((s) => (s.search === search ? s : { ...s, search, page: 1 }));
    }, []);
    const setPage = useCallback((page: number) => {
        setState((s) => ({ ...s, page }));
    }, []);

    return { search: state.search, page: state.page, setSearch, setPage };
}
