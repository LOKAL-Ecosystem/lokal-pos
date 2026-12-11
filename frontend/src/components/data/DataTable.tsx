import type { ReactNode } from 'react';
import { ErrorState } from '@/components/ui/States';

export type Column<T> = {
    header: string;
    cell: (row: T) => ReactNode;
    /** Extra classes, e.g. "hidden md:table-cell" for secondary columns. */
    className?: string;
};

type Props<T> = {
    columns: Column<T>[];
    rows: T[] | undefined;
    rowKey: (row: T) => number | string;
    /** Left out when the rows come with a page that handles its own errors. */
    error?: Error | null;
    onRetry?: () => void;
    empty: ReactNode;
};

export function DataTable<T>(props: Props<T>) {
    const { columns, rows, error } = props;

    return (
        <div className="border-base-300 rounded-box bg-base-100 overflow-x-auto border">
            {error && !rows && props.onRetry ? (
                <ErrorState error={error} onRetry={props.onRetry} />
            ) : rows?.length === 0 ? (
                props.empty
            ) : (
                <table className="table" aria-busy={!rows}>
                    <thead>
                        <tr>
                            {columns.map((column) => (
                                <th
                                    key={column.header}
                                    className={column.className}
                                >
                                    {column.header}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {rows
                            ? rows.map((row) => (
                                  <tr
                                      key={props.rowKey(row)}
                                      className="hover:bg-base-200"
                                  >
                                      {columns.map((column) => (
                                          <td
                                              key={column.header}
                                              className={column.className}
                                          >
                                              {column.cell(row)}
                                          </td>
                                      ))}
                                  </tr>
                              ))
                            : [0, 1, 2, 3, 4].map((line) => (
                                  <tr key={line}>
                                      {columns.map((column) => (
                                          <td
                                              key={column.header}
                                              className={column.className}
                                          >
                                              <div className="skeleton h-4 w-24" />
                                          </td>
                                      ))}
                                  </tr>
                              ))}
                    </tbody>
                </table>
            )}
        </div>
    );
}
