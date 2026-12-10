import { useRef, useState, type ChangeEvent, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { z } from 'zod';
import { Building2, ImagePlus, Save, Trash2, Upload } from 'lucide-react';
import { Alert, Button, FormSection, Input, Select, Textarea } from '@/components';
import type { BusinessSettingsData } from '../types';

const businessSchema = z.object({
    name: z.string().trim().min(1, 'El nombre comercial es obligatorio.').max(150),
    legal_name: z.string().trim().max(180).optional(),
    tax_id: z.string().trim().max(60).optional(),
    currency_code: z
        .string()
        .trim()
        .length(3, 'Use un código ISO de 3 letras (ej. NIO).'),
    currency_symbol: z
        .string()
        .trim()
        .min(1, 'Ingrese el símbolo de moneda (ej. C$).')
        .max(10),
    secondary_currency_code: z
        .string()
        .trim()
        .refine((v) => v === '' || v.length === 3, 'Use 3 letras (ej. USD) o déjelo vacío.'),
    exchange_rate: z
        .string()
        .trim()
        .refine((v) => Number(v) > 0, 'La tasa de cambio debe ser mayor que cero.'),
    tax_rate: z
        .string()
        .trim()
        .refine((v) => {
            const num = Number(v);
            return Number.isFinite(num) && num >= 0 && num <= 100;
        }, 'Ingrese una tasa entre 0 y 100%.'),
});

interface BusinessTabProps {
    business: BusinessSettingsData;
    serverErrors?: Record<string, string>;
}

export function BusinessTab({ business, serverErrors = {} }: BusinessTabProps) {
    const fileInputRef = useRef<HTMLInputElement>(null);

    const [name, setName] = useState(business.name ?? '');
    const [legalName, setLegalName] = useState(business.legal_name ?? '');
    const [taxId, setTaxId] = useState(business.tax_id ?? '');
    const [currencyCode, setCurrencyCode] = useState(business.currency_code ?? 'NIO');
    const [currencySymbol, setCurrencySymbol] = useState(business.currency_symbol ?? 'C$');
    const [secondaryCurrencyCode, setSecondaryCurrencyCode] = useState(
        business.secondary_currency_code ?? 'USD',
    );
    const [exchangeRate, setExchangeRate] = useState(String(business.exchange_rate ?? '36.6243'));
    const [taxRate, setTaxRate] = useState(String(business.tax_rate ?? '0.00'));
    const [allowNegativeStock, setAllowNegativeStock] = useState(
        Boolean(business.allow_negative_stock),
    );

    const [receiptWidth, setReceiptWidth] = useState<'58mm' | '80mm'>(
        business.settings?.receipt_width === '58mm' ? '58mm' : '80mm',
    );
    const [receiptHeader, setReceiptHeader] = useState(
        String(business.settings?.receipt_header ?? ''),
    );
    const [receiptFooter, setReceiptFooter] = useState(
        String(business.settings?.receipt_footer ?? ''),
    );
    const [requireOpenCashSession, setRequireOpenCashSession] = useState(
        business.settings?.require_open_cash_session !== false,
    );

    const [logoFile, setLogoFile] = useState<File | null>(null);
    const [logoPreview, setLogoPreview] = useState<string | null>(business.logo_url ?? null);
    const [removeLogo, setRemoveLogo] = useState(false);

    const [clientErrors, setClientErrors] = useState<Record<string, string>>({});
    const [submitting, setSubmitting] = useState(false);

    const handleLogoSelect = (event: ChangeEvent<HTMLInputElement>) => {
        const file = event.target.files?.[0];
        if (!file) {
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            setClientErrors((prev) => ({
                ...prev,
                logo: 'El logotipo no puede exceder los 2 MB.',
            }));
            return;
        }

        setClientErrors((prev) => {
            const next = { ...prev };
            delete next.logo;
            return next;
        });

        setLogoFile(file);
        setRemoveLogo(false);

        const reader = new FileReader();
        reader.onload = () => {
            if (typeof reader.result === 'string') {
                setLogoPreview(reader.result);
            }
        };
        reader.readAsDataURL(file);
    };

    const handleRemoveLogo = () => {
        setLogoFile(null);
        setLogoPreview(null);
        setRemoveLogo(true);
        if (fileInputRef.current) {
            fileInputRef.current.value = '';
        }
    };

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setClientErrors({});

        const parsed = businessSchema.safeParse({
            name,
            legal_name: legalName,
            tax_id: taxId,
            currency_code: currencyCode.toUpperCase(),
            currency_symbol: currencySymbol,
            secondary_currency_code: secondaryCurrencyCode.toUpperCase(),
            exchange_rate: exchangeRate,
            tax_rate: taxRate,
        });

        if (!parsed.success) {
            const nextErrors: Record<string, string> = {};
            for (const issue of parsed.error.issues) {
                const field = String(issue.path[0] ?? 'form');
                if (!nextErrors[field]) {
                    nextErrors[field] = issue.message;
                }
            }
            setClientErrors(nextErrors);
            return;
        }

        const formData = new FormData();
        formData.append('_method', 'PATCH');
        formData.append('name', name.trim());
        formData.append('legal_name', legalName.trim());
        formData.append('tax_id', taxId.trim());
        formData.append('currency_code', currencyCode.trim().toUpperCase());
        formData.append('currency_symbol', currencySymbol.trim());
        formData.append('secondary_currency_code', secondaryCurrencyCode.trim().toUpperCase());
        formData.append('exchange_rate', exchangeRate.trim());
        formData.append('tax_rate', taxRate.trim() || '0');
        formData.append('allow_negative_stock', allowNegativeStock ? '1' : '0');
        formData.append('remove_logo', removeLogo ? '1' : '0');

        formData.append('settings[receipt_width]', receiptWidth);
        formData.append('settings[receipt_header]', receiptHeader.trim());
        formData.append('settings[receipt_footer]', receiptFooter.trim());
        formData.append(
            'settings[require_open_cash_session]',
            requireOpenCashSession ? '1' : '0',
        );

        if (logoFile) {
            formData.append('logo', logoFile);
        }

        setSubmitting(true);
        router.post('/settings/business', formData, {
            preserveScroll: true,
            onFinish: () => setSubmitting(false),
            onSuccess: () => {
                setLogoFile(null);
                setRemoveLogo(false);
            },
        });
    };

    const fieldError = (key: string) => clientErrors[key] ?? serverErrors[key];

    return (
        <form onSubmit={handleSubmit} className="space-y-2" noValidate>
            <FormSection
                title="Identidad del negocio"
                description="Nombre comercial, razón social, RUC y logotipo mostrados en el encabezado del sistema y comprobantes térmicos."
            >
                <div className="md:col-span-2 flex flex-col gap-4 sm:flex-row sm:items-center rounded-lg border border-border bg-surface-subtle p-4">
                    <div className="flex h-20 w-20 shrink-0 items-center justify-center overflow-hidden rounded-lg border border-border bg-surface">
                        {logoPreview ? (
                            <img
                                src={logoPreview}
                                alt="Vista previa del logotipo"
                                className="h-full w-full object-contain p-1.5"
                            />
                        ) : (
                            <Building2 className="h-8 w-8 text-ink-subtle" strokeWidth={1.5} />
                        )}
                    </div>

                    <div className="flex-1 min-w-0 space-y-2">
                        <div>
                            <p className="text-sm font-semibold text-ink">Logotipo comercial</p>
                            <p className="text-xs text-ink-muted">
                                Formatos PNG, JPG o WEBP (máximo 2 MB). Se guarda en{' '}
                                <span className="font-mono-num">storage/logos</span>.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <input
                                ref={fileInputRef}
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                onChange={handleLogoSelect}
                                className="hidden"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                leftIcon={
                                    logoPreview ? (
                                        <Upload className="h-3.5 w-3.5" strokeWidth={1.75} />
                                    ) : (
                                        <ImagePlus className="h-3.5 w-3.5" strokeWidth={1.75} />
                                    )
                                }
                                onClick={() => fileInputRef.current?.click()}
                            >
                                {logoPreview ? 'Cambiar logotipo' : 'Subir logotipo'}
                            </Button>

                            {logoPreview && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    leftIcon={<Trash2 className="h-3.5 w-3.5" strokeWidth={1.75} />}
                                    onClick={handleRemoveLogo}
                                >
                                    Quitar
                                </Button>
                            )}
                        </div>

                        {fieldError('logo') && (
                            <p className="text-xs text-danger">{fieldError('logo')}</p>
                        )}
                    </div>
                </div>

                <Input
                    label="Nombre comercial"
                    required
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    error={fieldError('name')}
                    placeholder="Kiosco TechNiPos Central"
                />

                <Input
                    label="RUC / Identificación tributaria"
                    mono
                    value={taxId}
                    onChange={(e) => setTaxId(e.target.value)}
                    error={fieldError('tax_id')}
                    placeholder="J0310000482910"
                />

                <Input
                    label="Razón social"
                    wrapperClassName="md:col-span-2"
                    value={legalName}
                    onChange={(e) => setLegalName(e.target.value)}
                    error={fieldError('legal_name')}
                    placeholder="Inversiones Comerciales S.A."
                />
            </FormSection>

            <FormSection
                title="Moneda, tipo de cambio e impuestos"
                description="Configuración monetaria base en córdobas (NIO / C$) con referencia secundaria en dólares estadounidenses (USD)."
            >
                <Input
                    label="Moneda principal (ISO)"
                    mono
                    required
                    maxLength={3}
                    value={currencyCode}
                    onChange={(e) => setCurrencyCode(e.target.value.toUpperCase())}
                    error={fieldError('currency_code')}
                    placeholder="NIO"
                />

                <Input
                    label="Símbolo principal"
                    mono
                    required
                    maxLength={10}
                    value={currencySymbol}
                    onChange={(e) => setCurrencySymbol(e.target.value)}
                    error={fieldError('currency_symbol')}
                    placeholder="C$"
                />

                <Input
                    label="Moneda secundaria (ISO)"
                    mono
                    maxLength={3}
                    value={secondaryCurrencyCode}
                    onChange={(e) => setSecondaryCurrencyCode(e.target.value.toUpperCase())}
                    error={fieldError('secondary_currency_code')}
                    placeholder="USD"
                />

                <Input
                    label="Tipo de cambio referencial"
                    mono
                    required
                    type="number"
                    step="0.0001"
                    min="0.0001"
                    prefix={`1 ${secondaryCurrencyCode || 'USD'} =`}
                    suffix={currencyCode || 'NIO'}
                    value={exchangeRate}
                    onChange={(e) => setExchangeRate(e.target.value)}
                    error={fieldError('exchange_rate')}
                />

                <Input
                    label="Tasa de impuesto por defecto"
                    mono
                    type="number"
                    step="0.01"
                    min="0"
                    max="100"
                    suffix="%"
                    value={taxRate}
                    onChange={(e) => setTaxRate(e.target.value)}
                    error={fieldError('tax_rate')}
                    hint="Use 0.00 si los precios ya incluyen impuestos o régimen simplificado."
                />
            </FormSection>

            <FormSection
                title="Política de inventario y comprobantes"
                description="Reglas operativas aplicadas en caja, ventas POS y formato de tickets térmicos."
            >
                <div className="md:col-span-2 space-y-3">
                    <label className="flex cursor-pointer items-start justify-between gap-4 rounded-lg border border-border bg-surface p-3.5 transition-colors hover:border-border-strong">
                        <div className="space-y-0.5">
                            <p className="text-sm font-medium text-ink">
                                Permitir inventario negativo en ventas
                            </p>
                            <p className="text-xs text-ink-muted">
                                Si está desactivado (recomendado), el POS bloqueará ventas cuando el
                                stock disponible sea insuficiente.
                            </p>
                        </div>
                        <input
                            type="checkbox"
                            checked={allowNegativeStock}
                            onChange={(e) => setAllowNegativeStock(e.target.checked)}
                            className="mt-1 h-4 w-4 shrink-0 rounded border-border text-primary focus:ring-primary/30"
                        />
                    </label>

                    {allowNegativeStock && (
                        <Alert variant="warning" title="Stock negativo habilitado">
                            Las ventas podrán descontar existencias por debajo de cero. Recuerde
                            conciliar el Kardex al recibir mercadería.
                        </Alert>
                    )}

                    <label className="flex cursor-pointer items-start justify-between gap-4 rounded-lg border border-border bg-surface p-3.5 transition-colors hover:border-border-strong">
                        <div className="space-y-0.5">
                            <p className="text-sm font-medium text-ink">
                                Exigir sesión de caja abierta para vender
                            </p>
                            <p className="text-xs text-ink-muted">
                                Garantiza que cada cobro en efectivo quede vinculado a un arqueo de
                                turno auditable.
                            </p>
                        </div>
                        <input
                            type="checkbox"
                            checked={requireOpenCashSession}
                            onChange={(e) => setRequireOpenCashSession(e.target.checked)}
                            className="mt-1 h-4 w-4 shrink-0 rounded border-border text-primary focus:ring-primary/30"
                        />
                    </label>
                </div>

                <Select
                    label="Ancho de impresora térmica"
                    value={receiptWidth}
                    onChange={(e) =>
                        setReceiptWidth(e.target.value === '58mm' ? '58mm' : '80mm')
                    }
                    options={[
                        { value: '80mm', label: '80 mm (Estándar comercial)' },
                        { value: '58mm', label: '58 mm (Compacta / portátil)' },
                    ]}
                />

                <Input
                    label="Encabezado del comprobante"
                    value={receiptHeader}
                    onChange={(e) => setReceiptHeader(e.target.value)}
                    placeholder="KIOSCO TECHNIPOS CENTRAL — Managua"
                />

                <Textarea
                    label="Pie de comprobante"
                    wrapperClassName="md:col-span-2"
                    rows={2}
                    value={receiptFooter}
                    onChange={(e) => setReceiptFooter(e.target.value)}
                    placeholder="¡Gracias por su preferencia! Revise su vuelto antes de retirarse."
                />
            </FormSection>

            <div className="flex items-center justify-end gap-3 border-t border-border pt-5">
                <Button
                    type="submit"
                    variant="primary"
                    loading={submitting}
                    leftIcon={<Save className="h-4 w-4" strokeWidth={1.75} />}
                >
                    Guardar configuración del negocio
                </Button>
            </div>
        </form>
    );
}
