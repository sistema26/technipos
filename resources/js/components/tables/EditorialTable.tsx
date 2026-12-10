import type { ReactNode } from 'react';
import { cn } from '@/services/cn';
import { EmptyState } from '@/components/ui/EmptyState';

export interface EditorialColumn<T> {
    key: string;
    header: ReactNode;
    render: (row: T, index: number) => ReactNode;
    align?: 'left' | 'right' | 'center';
    mono?: boolean;
    width?: string;
    headerClassName?: string;
    cellClassName?: string;
    /** Label used when displaying this field in the mobile stacked row view. */
    mobileLabel?: string;
    /** Marks the main identifier column (e.g. Product name + SKU) for mobile stacked view. */
    isPrimary?: boolean;
    /** Marks the primary right-aligned metric (e.g. Price, Total, Stock) for mobile stacked view. */
    isPrimaryMetric?: boolean;
    /** Omit this column from the compact mobile stacked metadata line. */
    hideOnMobile?: boolean;
}

export interface EditorialTableProps<T> {
    columns: EditorialColumn<T>[];
    data: T[];
    rowKey: (row: T, index: number) => string | number;
    onRowClick?: (row: T) => void;
    rowClassName?: (row: T, index: number) => string | undefined;
    loading?: boolean;
    skeletonRows?: number;
    emptyTitle?: string;
    emptyDescription?: string;
    emptyAction?: ReactNode;
    emptyIcon?: ReactNode;
    /** Optional custom renderer for mobile (< md) stacked rows. */
    renderMobileRow?: (row: T, index: number) => ReactNode;
    /** Keep standard horizontal table on mobile instead of stacked editorial rows. */
    disableMobileStack?: boolean;
    footer?: ReactNode;
    className?: string;
}

const alignClasses = {
    left: 'text-left',
    right: 'text-right',
    center: 'text-center',
};

/**
 * Standard editorial product/entity cell: bold name with monospaced SKU/REF subtitle.
 */
export interface ProductCellProps {
    name: string;
    sku?: string | null;
    subtitle?: ReactNode;
    badge?: ReactNode;
    className?: string;
}

export function ProductCell({ name, sku, subtitle, badge, className }: ProductCellProps) {
    return (
        <div className={cn('min-w-0', className)}>
            <div className="flex items-center gap-2">
                <span className="truncate font-medium text-ink">{name}</span>
                {badge}
            </div>
            {(sku || subtitle) && (
                <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-ink-muted">
                    {sku && <span className="font-mono-num uppercase tracking-tight">REF: {sku}</span>}
                    {subtitle && <span className="truncate">{subtitle}</span>}
                </div>
            )}
        </div>
    );
}

/**
 * Borderless editorial data table with crisp 1px horizontal rules, aligned monospaced numbers,
 * and automatic mobile stacked rows.
 */
export function EditorialTable<T>({
    columns,
    data,
    rowKey,
    onRowClick,
    rowClassName,
    loading = false,
    skeletonRows = 6,
    emptyTitle = 'Sin registros para mostrar',
    emptyDescription,
    emptyAction,
    emptyIcon,
    renderMobileRow,
    disableMobileStack = false,
    footer,
    className,
}: EditorialTableProps<T>) {
    const primaryCol = columns.find((col) => col.isPrimary) ?? columns[0];
    const metricCol =
        columns.find((col) => col.isPrimaryMetric) ??
        columns.find((col) => col.align === 'right' && col.key !== primaryCol?.key);
    const secondaryCols = columns.filter(
        (col) =>
            !col.hideOnMobile &&
            col.key !== primaryCol?.key &&
            col.key !== metricCol?.key,
    );

    if (!loading && data.length === 0) {
        return (
            <div className={cn('border-y border-border bg-surface', className)}>
                <EmptyState
                    icon={emptyIcon}
                    title={emptyTitle}
                    description={emptyDescription}
                    action={emptyAction}
                />
            </div>
        );
    }

    return (
        <div className={cn('border-y border-border bg-surface', className)}>
            {/* Mobile Compact Stacked Editorial Rows (< md) */}
            {!disableMobileStack && (
                <div className="divide-y divide-border md:hidden">
                    {loading
                        ? Array.from({ length: skeletonRows }).map((_, idx) => (
                              <div key={`m-skel-${idx}`} className="space-y-2 px-4 py-3.5 animate-pulse">
                                  <div className="flex items-center justify-between gap-4">
                                      <div className="h-4 w-44 rounded bg-surface-subtle" />
                                      <div className="h-4 w-20 rounded bg-surface-subtle" />
                                  </div>
                                  <div className="h-3 w-32 rounded bg-surface-subtle" />
                              </div>
                          ))
                        : data.map((row, idx) => {
                              const key = rowKey(row, idx);
                              if (renderMobileRow) {
                                  return (
                                      <div
                                          key={key}
                                          onClick={onRowClick ? () => onRowClick(row) : undefined}
                                          className={cn(
                                              onRowClick && 'cursor-pointer active:bg-surface-subtle',
                                              rowClassName?.(row, idx),
                                          )}
                                      >
                                          {renderMobileRow(row, idx)}
                                      </div>
                                  );
                              }

                              return (
                                  <div
                                      key={key}
                                      onClick={onRowClick ? () => onRowClick(row) : undefined}
                                      className={cn(
                                          'px-4 py-3 transition-colors',
                                          onRowClick && 'cursor-pointer hover:bg-surface-subtle active:bg-surface-hover',
                                          rowClassName?.(row, idx),
                                      )}
                                  >
                                      <div className="flex items-start justify-between gap-3">
                                          <div className="min-w-0 flex-1 text-sm text-ink">
                                              {primaryCol?.render(row, idx)}
                                          </div>
                                          {metricCol && (
                                              <div
                                                  className={cn(
                                                      'shrink-0 text-right text-sm font-medium text-ink',
                                                      metricCol.mono && 'font-mono-num',
                                                  )}
                                              >
                                                  {metricCol.render(row, idx)}
                                              </div>
                                          )}
                                      </div>

                                      {secondaryCols.length > 0 && (
                                          <div className="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-xs text-ink-muted">
                                              {secondaryCols.map((col) => (
                                                  <div
                                                      key={col.key}
                                                      className="inline-flex items-center gap-1.5"
                                                  >
                                                      {(col.mobileLabel || typeof col.header === 'string') && (
                                                          <span className="text-ink-subtle">
                                                              {col.mobileLabel ?? col.header}:
                                                          </span>
                                                      )}
                                                      <span
                                                          className={cn(
                                                              'text-ink',
                                                              col.mono && 'font-mono-num',
                                                          )}
                                                      >
                                                          {col.render(row, idx)}
                                                      </span>
                                                  </div>
                                              ))}
                                          </div>
                                      )}
                                  </div>
                              );
                          })}
                </div>
            )}

            {/* Desktop & Tablet Editorial Table (>= md, or always when disableMobileStack) */}
            <div className={cn('overflow-x-auto', !disableMobileStack && 'hidden md:block')}>
                <table className="w-full border-collapse text-left">
                    <thead>
                        <tr className="border-b border-border bg-surface-subtle">
                            {columns.map((col) => (
                                <th
                                    key={col.key}
                                    scope="col"
                                    style={col.width ? { width: col.width } : undefined}
                                    className={cn(
                                        'px-[var(--cell-px)] py-2.5 text-[11px] font-semibold uppercase tracking-[0.06em] text-ink-muted whitespace-nowrap',
                                        alignClasses[col.align ?? 'left'],
                                        col.headerClassName,
                                    )}
                                >
                                    {col.header}
                                </th>
                            ))}
                        </tr>
                    </thead>

                    <tbody className="divide-y divide-border text-sm">
                        {loading
                            ? Array.from({ length: skeletonRows }).map((_, rowIdx) => (
                                  <tr key={`skel-${rowIdx}`} className="animate-pulse">
                                      {columns.map((col) => (
                                          <td
                                              key={col.key}
                                              className="px-[var(--cell-px)] py-[var(--cell-py)]"
                                          >
                                              <div
                                                  className={cn(
                                                      'h-4 rounded bg-surface-subtle',
                                                      col.align === 'right' ? 'ml-auto w-20' : 'w-32',
                                                  )}
                                              />
                                          </td>
                                      ))}
                                  </tr>
                              ))
                            : data.map((row, idx) => (
                                  <tr
                                      key={rowKey(row, idx)}
                                      onClick={onRowClick ? () => onRowClick(row) : undefined}
                                      className={cn(
                                          'transition-colors hover:bg-surface-subtle/80',
                                          onRowClick && 'cursor-pointer',
                                          rowClassName?.(row, idx),
                                      )}
                                  >
                                      {columns.map((col) => (
                                          <td
                                              key={col.key}
                                              className={cn(
                                                  'px-[var(--cell-px)] py-[var(--cell-py)] align-middle text-ink',
                                                  alignClasses[col.align ?? 'left'],
                                                  col.mono && 'font-mono-num',
                                                  col.cellClassName,
                                              )}
                                          >
                                              {col.render(row, idx)}
                                          </td>
                                      ))}
                                  </tr>
                              ))}
                    </tbody>
                </table>
            </div>

            {footer && (
                <div className="border-t border-border bg-surface-subtle px-4 py-3">{footer}</div>
            )}
        </div>
    );
}
