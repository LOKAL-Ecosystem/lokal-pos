import { NavLink } from 'react-router';

const tabs = [
    ['/products', 'Produk'],
    ['/categories', 'Kategori'],
    ['/modifiers', 'Tambahan'],
] as const;

export function CatalogTabs() {
    return (
        <nav className="tabs tabs-border mb-4" aria-label="Katalog">
            {tabs.map(([to, label]) => (
                <NavLink
                    key={to}
                    to={to}
                    className={({ isActive }) =>
                        `tab text-base-content ${isActive ? 'tab-active font-semibold' : ''}`
                    }
                >
                    {label}
                </NavLink>
            ))}
        </nav>
    );
}
