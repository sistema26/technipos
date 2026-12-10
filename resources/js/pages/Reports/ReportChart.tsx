import {
    Area,
    Bar,
    BarChart,
    CartesianGrid,
    ComposedChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { formatCurrency } from '@/services/format';

export type ReportChartKind = 'period_daily' | 'top_products' | 'estimated_profit';

interface ReportChartProps {
    kind: ReportChartKind;
    data: Array<Record<string, string | number>>;
    symbol: string;
}

export default function ReportChart({ kind, data, symbol }: ReportChartProps) {
    if (kind === 'period_daily') {
        return (
            <div className="h-64 w-full">
                <ResponsiveContainer width="100%" height="100%">
                    <ComposedChart data={data} margin={{ top: 8, right: 12, left: 4, bottom: 0 }}>
                        <CartesianGrid
                            strokeDasharray="3 3"
                            vertical={false}
                            stroke="var(--color-border)"
                        />
                        <XAxis
                            dataKey="label"
                            tick={{ fontSize: 11, fill: 'var(--color-ink-muted)' }}
                            axisLine={{ stroke: 'var(--color-border)' }}
                            tickLine={false}
                        />
                        <YAxis
                            tick={{ fontSize: 11, fill: 'var(--color-ink-muted)' }}
                            axisLine={false}
                            tickLine={false}
                            width={76}
                            tickFormatter={(v: number) => `${symbol} ${v.toLocaleString('es-NI')}`}
                        />
                        <Tooltip
                            cursor={{ fill: 'rgba(25, 59, 50, 0.06)' }}
                            contentStyle={{
                                backgroundColor: 'var(--color-surface)',
                                borderColor: 'var(--color-border)',
                                borderRadius: '8px',
                                fontSize: '12px',
                            }}
                            formatter={(value: unknown) => [
                                formatCurrency(value as string | number, symbol),
                                'Ventas del día',
                            ]}
                        />
                        <Area
                            type="monotone"
                            dataKey="totalNum"
                            fill="#D9E5DA"
                            fillOpacity={0.35}
                            stroke="none"
                            tooltipType="none"
                        />
                        <Bar
                            dataKey="totalNum"
                            fill="#193B32"
                            radius={[4, 4, 0, 0]}
                            maxBarSize={42}
                        />
                    </ComposedChart>
                </ResponsiveContainer>
            </div>
        );
    }

    return (
        <div className="h-72 w-full">
            <ResponsiveContainer width="100%" height="100%">
                <BarChart
                    data={data}
                    layout="vertical"
                    margin={{ top: 4, right: 16, left: 16, bottom: 4 }}
                >
                    <CartesianGrid
                        strokeDasharray="3 3"
                        horizontal={false}
                        stroke="var(--color-border)"
                    />
                    <XAxis
                        type="number"
                        tick={{ fontSize: 11, fill: 'var(--color-ink-muted)' }}
                        axisLine={{ stroke: 'var(--color-border)' }}
                        tickLine={false}
                        tickFormatter={(v: number) => `${symbol} ${v.toLocaleString('es-NI')}`}
                    />
                    <YAxis
                        type="category"
                        dataKey="name"
                        width={160}
                        tick={{ fontSize: 11, fill: 'var(--color-ink)' }}
                        axisLine={false}
                        tickLine={false}
                    />
                    <Tooltip
                        cursor={{ fill: 'rgba(25, 59, 50, 0.06)' }}
                        contentStyle={{
                            backgroundColor: 'var(--color-surface)',
                            borderColor: 'var(--color-border)',
                            borderRadius: '8px',
                            fontSize: '12px',
                        }}
                        formatter={(value: unknown, name: unknown) => [
                            formatCurrency(value as string | number, symbol),
                            name === 'profitNum' ? 'Utilidad estimada' : 'Ventas netas',
                        ]}
                    />
                    <Bar
                        dataKey="totalNum"
                        name="totalNum"
                        fill="#193B32"
                        radius={[0, 4, 4, 0]}
                        maxBarSize={18}
                    />
                    {kind === 'estimated_profit' && (
                        <Bar
                            dataKey="profitNum"
                            name="profitNum"
                            fill="#D17B57"
                            radius={[0, 4, 4, 0]}
                            maxBarSize={18}
                        />
                    )}
                </BarChart>
            </ResponsiveContainer>
        </div>
    );
}
