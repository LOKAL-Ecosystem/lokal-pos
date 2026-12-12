import { useEffect, useRef, useState } from 'react';

/** The width an element has been given, so a chart draws at the size it is shown. */
export function useWidth<T extends HTMLElement>() {
    const ref = useRef<T>(null);
    const [width, setWidth] = useState(0);

    useEffect(() => {
        const node = ref.current;

        if (!node) {
            return;
        }

        setWidth(node.clientWidth);
        const watcher = new ResizeObserver(([entry]) => {
            if (entry) {
                setWidth(Math.round(entry.contentRect.width));
            }
        });
        watcher.observe(node);

        return () => watcher.disconnect();
    }, []);

    return [ref, width] as const;
}
