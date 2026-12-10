import type { ReactNode } from 'react';
import { Head } from '@inertiajs/react';
import { Boxes, ReceiptText, ShieldCheck, Store } from 'lucide-react';
import { useAppearance } from '@/hooks/useAppearance';
import { ToastContainer } from '@/components/feedback/ToastContainer';

export interface AuthLayoutProps {
    title?: string;
    heading?: string;
    subheading?: string;
    children: ReactNode;
}

/**
 * Editorial commercial authentication layout in Marfil + Bosque.
 */
export function AuthLayout({
    title = 'Iniciar sesión',
    heading = 'Acceso al punto de venta',
    subheading = 'Ingrese sus credenciales para operar el kiosco.',
    children,
}: AuthLayoutProps) {
    useAppearance();

    return (
        <div className="min-h-dvh bg-canvas text-ink">
            <Head title={title} />
            <ToastContainer />

            <div className="grid min-h-dvh lg:grid-cols-12">
                {/* Institutional Editorial Left Column (Desktop) */}
                <aside className="hidden lg:flex lg:col-span-5 xl:col-span-5 flex-col justify-between bg-primary text-primary-fg p-10 xl:p-14">
                    <div className="flex items-center gap-3">
                        <span className="flex h-10 w-10 items-center justify-center rounded-lg border border-white/20 bg-white/10">
                            <Store className="h-5 w-5" strokeWidth={1.75} />
                        </span>
                        <div>
                            <p className="font-display text-lg font-bold tracking-tight leading-none">
                                TechNiPos
                            </p>
                            <p className="mt-1 text-xs opacity-75">
                                Gestión Comercial para Kioscos
                            </p>
                        </div>
                    </div>

                    <div className="space-y-8">
                        <div className="space-y-3">
                            <p className="font-mono-num text-xs uppercase tracking-[0.14em] text-accent">
                                Control operativo diario
                            </p>
                            <h1 className="font-display text-3xl font-bold leading-tight tracking-tight">
                                Caja, inventario y Kardex con exactitud en cada turno.
                            </h1>
                            <p className="max-w-md text-sm leading-relaxed opacity-80">
                                Diseñado para la operación real en mostrador: cobros ágiles, control
                                de presentaciones y trazabilidad completa por usuario y sucursal.
                            </p>
                        </div>

                        <ul className="space-y-4 border-t border-white/15 pt-6 text-sm">
                            <li className="flex items-start gap-3">
                                <ReceiptText
                                    className="mt-0.5 h-4 w-4 shrink-0 text-accent"
                                    strokeWidth={1.75}
                                />
                                <span className="opacity-90">
                                    Cobro rápido en córdobas y dólares con arqueo de caja por sesión.
                                </span>
                            </li>
                            <li className="flex items-start gap-3">
                                <Boxes
                                    className="mt-0.5 h-4 w-4 shrink-0 text-accent"
                                    strokeWidth={1.75}
                                />
                                <span className="opacity-90">
                                    Existencias sincronizadas con conversiones por unidad, paquete y caja.
                                </span>
                            </li>
                            <li className="flex items-start gap-3">
                                <ShieldCheck
                                    className="mt-0.5 h-4 w-4 shrink-0 text-accent"
                                    strokeWidth={1.75}
                                />
                                <span className="opacity-90">
                                    Kardex inmutable y permisos granulares por rol comercial.
                                </span>
                            </li>
                        </ul>
                    </div>

                    <p className="font-mono-num text-xs opacity-60">
                        TechNiPos · NIO (C$) / USD · v1.0
                    </p>
                </aside>

                {/* Form Panel */}
                <main className="flex flex-col justify-center px-5 py-10 sm:px-8 lg:col-span-7 xl:col-span-7">
                    <div className="mx-auto w-full max-w-md">
                        {/* Mobile / Tablet compact header */}
                        <div className="mb-8 flex items-center gap-3 lg:hidden">
                            <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-primary text-primary-fg">
                                <Store className="h-5 w-5" strokeWidth={1.75} />
                            </span>
                            <div>
                                <p className="font-display text-lg font-bold tracking-tight text-ink leading-none">
                                    TechNiPos
                                </p>
                                <p className="mt-0.5 text-xs text-ink-muted">
                                    Sistema de Gestión Comercial
                                </p>
                            </div>
                        </div>

                        <div className="border-t-2 border-primary bg-surface border-x border-b border-border rounded-b-lg p-6 sm:p-8">
                            <header className="mb-6 space-y-1 border-b border-border pb-4">
                                <h2 className="font-display text-xl font-bold tracking-tight text-ink">
                                    {heading}
                                </h2>
                                {subheading && (
                                    <p className="text-sm text-ink-muted">{subheading}</p>
                                )}
                            </header>

                            {children}
                        </div>
                    </div>
                </main>
            </div>
        </div>
    );
}
