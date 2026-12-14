import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Reports the value after typing pauses. */
export function SearchInput({
    label,
    onSearch,
    className = 'mb-4',
}: {
    label: string;
    onSearch: (value: string) => void;
    /** Spacing; pass '' in a row that aligns its fields by their bottoms. */
    className?: string;
}) {
    const [value, setValue] = useState('');

    useEffect(() => {
        const timer = setTimeout(() => onSearch(value.trim()), 300);

        return () => clearTimeout(timer);
    }, [value, onSearch]);

    return (
        <label className={`input w-full max-w-sm ${className}`}>
            <Search className="size-4" aria-hidden />
            <input
                type="search"
                aria-label={label}
                placeholder={label}
                value={value}
                onChange={(event) => setValue(event.target.value)}
            />
        </label>
    );
}
