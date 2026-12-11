import { Search } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Reports the value after typing pauses. */
export function SearchInput({
    label,
    onSearch,
}: {
    label: string;
    onSearch: (value: string) => void;
}) {
    const [value, setValue] = useState('');

    useEffect(() => {
        const timer = setTimeout(() => onSearch(value.trim()), 300);

        return () => clearTimeout(timer);
    }, [value, onSearch]);

    return (
        <label className="input mb-4 w-full max-w-sm">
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
