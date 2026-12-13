import { useGSAP } from '@gsap/react';
import gsap from 'gsap';
import { type RefObject, useRef } from 'react';

gsap.registerPlugin(useGSAP);

/** Motion is an aid, so it runs only when the visitor has not asked for less. */
const MOTION_OK = '(prefers-reduced-motion: no-preference)';

const EASE = 'power2.out';

/**
 * Lets a page's content settle in when the route changes, so a click on the
 * menu reads as "you moved" instead of a hard swap. Short and small on purpose.
 */
export function useRouteEntrance(
    scope: RefObject<HTMLElement | null>,
    routeKey: string,
) {
    useGSAP(
        () => {
            const mm = gsap.matchMedia();

            mm.add(MOTION_OK, () => {
                gsap.from(scope.current, {
                    opacity: 0,
                    y: 8,
                    duration: 0.2,
                    ease: EASE,
                    clearProps: 'opacity,transform',
                });
            });
        },
        { scope, dependencies: [routeKey], revertOnUpdate: true },
    );
}

/**
 * Draws the eye to tickets that were not on the screen a moment ago, for a
 * kitchen that glances at the display rather than watching it. Tickets already
 * seen stay still, so a refresh every few seconds never makes the board jump.
 */
export function useNewArrivals(
    scope: RefObject<HTMLElement | null>,
    ids: number[] | undefined,
) {
    const seen = useRef<Set<number> | null>(null);
    const key = ids?.join(',') ?? 'loading';

    useGSAP(
        () => {
            // Nothing is known until the first answer arrives; then everything on
            // it is simply "already there".
            if (!ids) return;

            const first = seen.current === null;
            const known = seen.current ?? new Set<number>();
            const fresh = ids.filter((id) => !known.has(id));
            seen.current = new Set(ids);

            if (first || fresh.length === 0) return;

            const mm = gsap.matchMedia();

            mm.add(MOTION_OK, () => {
                for (const id of fresh) {
                    const ticket = `[data-ticket="${id}"]`;

                    gsap.from(ticket, {
                        opacity: 0,
                        y: -12,
                        duration: 0.25,
                        ease: EASE,
                        clearProps: 'opacity,transform',
                    });
                    gsap.fromTo(
                        ticket,
                        { boxShadow: '0 0 0 3px #ff914d' },
                        {
                            boxShadow: '0 0 0 0 rgba(255,145,77,0)',
                            duration: 1.6,
                            ease: 'power1.out',
                            clearProps: 'boxShadow',
                        },
                    );
                }
            });
        },
        { scope, dependencies: [key] },
    );
}

/** Staggers a group in, e.g. the headline tiles when the numbers first land. */
export function useStaggerIn(
    scope: RefObject<HTMLElement | null>,
    selector: string,
    ready: boolean,
) {
    useGSAP(
        () => {
            if (!ready) return;

            const mm = gsap.matchMedia();

            mm.add(MOTION_OK, () => {
                gsap.from(selector, {
                    opacity: 0,
                    y: 10,
                    duration: 0.3,
                    ease: EASE,
                    stagger: 0.05,
                    clearProps: 'opacity,transform',
                });
            });
        },
        { scope, dependencies: [ready] },
    );
}
