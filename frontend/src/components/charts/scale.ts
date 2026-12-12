/** A round number at or above the largest value, so the top gridline is a clean one. */
export function niceMax(max: number, integer = false): number {
    if (max <= 0) {
        return integer ? 4 : 1;
    }

    if (integer && max <= 4) {
        return 4;
    }

    const power = 10 ** Math.floor(Math.log10(max));

    for (const step of [1, 2, 2.5, 4, 5, 10]) {
        if (step * power >= max) {
            return step * power;
        }
    }

    return 10 * power;
}

/** Four even steps from zero to the top, which is why 2.5 and 4 are allowed steps. */
export const ticks = (top: number): number[] =>
    [0, 1, 2, 3, 4].map((i) => (top / 4) * i);
