import { NavLink } from 'react-router';
import { useCan } from '@/lib/permissions';

export function CustomerTabs() {
    const can = useCan();
    const tabs: [string, string][] = [
        ['/customers', 'Pelanggan'],
        ...(can('customers.manage')
            ? ([['/customers/levels', 'Tingkat']] as [string, string][])
            : []),
    ];

    if (tabs.length < 2) {
        return null;
    }

    return (
        <nav
            className="tabs tabs-border mb-4 flex-nowrap overflow-x-auto"
            aria-label="Pelanggan"
        >
            {tabs.map(([to, label]) => (
                <NavLink
                    key={to}
                    to={to}
                    end
                    className={({ isActive }) =>
                        `tab text-base-content whitespace-nowrap ${isActive ? 'tab-active font-semibold' : ''}`
                    }
                >
                    {label}
                </NavLink>
            ))}
        </nav>
    );
}
