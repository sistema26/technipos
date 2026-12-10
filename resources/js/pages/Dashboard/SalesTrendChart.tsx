import {
    Area,
    Bar,
    CartesianGrid,
    ComposedChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { formatCurrency, toNumber } from '@/services/format';

export interface DashboardChartDatum {
    date: string;
    label: string;
    sales_total: string;
    transactions: number;
    purchases_total?: string;
    salesNumeric: number;
    purchasesNumeric: number;
}

interface SalesTrendChartProps {
    data: DashboardChartDatum[];
    symbol: string;
    canViewFinancials: boolean;
}

export default function SalesTrendChart({
    data,
    symbol,
    canViewFinancials,
}: SalesTrendChartProps) {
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
                        width={72}
                        tickFormatter={(val: number) => `${symbol} ${val.toLocaleString('es-NI')}`}
                    />
                    <Tooltip
                        cursor={{ fill: 'rgba(25, 59, 50, 0.06)' }}
                        contentStyle={{
                            backgroundColor: 'var(--color-surface)',
                            borderColor: 'var(--color-border)',
                            borderRadius: '8px',
                            fontSize: '12px',
                        }}
                        formatter={(value: unknown, name: unknown) => {
                            const num = toNumber(value as string | number, 0);
                            const label =
                                name === 'salesNumeric'
                                    ? 'Ventas confirmadas'
                                    : 'Compras recibidas';
                            return [formatCurrency(num, symbol), label];
                        }}
                        labelFormatter={(label: unknown) => `Fecha: ${String(label)}`}
                    />
                    <Area
                        type="monotone"
                        dataKey="salesNumeric"
                        fill="#D9E5DA"
                        fillOpacity={0.35}
                        stroke="none"
                        tooltipType="none"
                    />
                    <Bar
                        dataKey="salesNumeric"
                        name="salesNumeric"
                        fill="#193B32"
                        radius={[4, 4, 0, 0]}
                        maxBarSize={42}
                    />
                    {canViewFinancials && (
                        <Bar
                            dataKey="purchasesNumeric"
                            name="purchasesNumeric"
                            fill="#D17B57"
                            radius={[4, 4, 0, 0]}
                            maxBarSize={26}
                        />
                    )}
                </ComposedChart>
            </ResponsiveContainer>
        </div>
    );
}
