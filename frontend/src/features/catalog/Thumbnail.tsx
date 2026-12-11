import { Coffee } from 'lucide-react';

/** Decorative: the product name is always written next to it. */
export function Thumbnail({
    url,
    className = 'size-10',
}: {
    url: string | null;
    className?: string;
}) {
    return url ? (
        <img
            src={url}
            alt=""
            loading="lazy"
            className={`rounded-field shrink-0 object-cover ${className}`}
        />
    ) : (
        <span
            className={`rounded-field bg-base-200 grid shrink-0 place-items-center ${className}`}
        >
            <Coffee className="size-4 opacity-60" aria-hidden />
        </span>
    );
}
