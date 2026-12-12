import { type ReactNode, useState } from 'react';
import { NavLink } from 'react-router';
import { ExportMenu } from '@/components/data/ExportMenu';
import {
    dateIn,
    type DateRange,
    RangeFilter,
} from '@/components/data/RangeFilter';
import { PageHeader } from '@/components/ui/PageHeader';
import { ErrorState, FormSkeleton } from '@/components/ui/States';
import { useSelectedBranch } from '@/stores/branch';

const tabs: [string, string][] = [
    ['/analytics', 'Produk'],
    ['/analytics/categories', 'Kategori'],
    ['/analytics/branches', 'Cabang'],
];

/** A share or margin from the API ("71.2") as it is written here ("71,2%"). */
export const percent = (value: string | null) =>
    value === null ? '-' : `${value.replace('.', ',')}%`;

/**
 * The page every analytics tab sits in: title, tabs, the date range and the
 * export, and the loading and error states of the one query behind the tab.
 */
export function AnalyticsFrame<T>({
    report,
    label,
    query,
    children,
}: {
    /** The export type this tab produces. */
    report: string;
    label: string;
    query: (
        branchId: number | null,
        range: DateRange,
    ) => {
        data: T | undefined;
        error: Error | null;
        refetch: () => unknown;
        isFetching: boolean;
    };
    children: (data: T, busy: boolean) => ReactNode;
}) {
    const branch = useSelectedBranch();
    const [range, setRange] = useState<DateRange>(() => ({
        from: dateIn(29),
        to: dateIn(0),
    }));
    const result = query(branch?.id ?? null, range);

    return (
        <>
            <PageHeader title="Analitik" />
            <nav
                className="tabs tabs-border mb-4 flex-nowrap overflow-x-auto"
                aria-label="Analitik"
            >
                {tabs.map(([to, name]) => (
                    <NavLink
                        key={to}
                        to={to}
                        end
                        className={({ isActive }) =>
                            `tab text-base-content whitespace-nowrap ${isActive ? 'tab-active font-semibold' : ''}`
                        }
                    >
                        {name}
                    </NavLink>
                ))}
            </nav>
            <RangeFilter
                range={range}
                onChange={setRange}
                actions={
                    <ExportMenu
                        reports={[{ type: report, label }]}
                        range={range}
                        branchId={branch?.id ?? null}
                    />
                }
            />

            {result.error && !result.data ? (
                <ErrorState
                    error={result.error}
                    onRetry={() => result.refetch()}
                />
            ) : !result.data ? (
                <FormSkeleton />
            ) : (
                children(result.data, result.isFetching)
            )}
        </>
    );
}
