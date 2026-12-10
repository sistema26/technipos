import { useState, type FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { z } from 'zod';
import {
    ChevronDown,
    ChevronUp,
    Eye,
    EyeOff,
    KeyRound,
    Lock,
    Mail,
    ShieldCheck,
    Store,
    UserCheck,
    Users,
} from 'lucide-react';
import { AuthLayout } from '@/layouts';
import { Alert, Button, Input } from '@/components';
import type { PageProps } from '@/types';

const loginSchema = z.object({
    email: z
        .string()
        .trim()
        .min(1, 'Ingrese su correo electrónico.')
        .email('Ingrese un correo electrónico válido.'),
    password: z.string().min(1, 'Ingrese su contraseña.'),
    remember: z.boolean(),
});

interface DemoAccount {
    role: string;
    label: string;
    scope: string;
    email: string;
    password: string;
    icon: typeof ShieldCheck;
}

const DEMO_ACCOUNTS: DemoAccount[] = [
    {
        role: 'administrador',
        label: 'Administrador',
        scope: 'Acceso completo · Metrocentro',
        email: 'admin@technipos.ni',
        password: 'password',
        icon: ShieldCheck,
    },
    {
        role: 'encargado',
        label: 'Encargado',
        scope: 'POS, inventario y compras',
        email: 'encargado@technipos.ni',
        password: 'password',
        icon: Store,
    },
    {
        role: 'vendedor',
        label: 'Vendedor',
        scope: 'Mostrador POS y caja',
        email: 'vendedor@technipos.ni',
        password: 'password',
        icon: UserCheck,
    },
    {
        role: 'supervisor',
        label: 'Supervisor',
        scope: 'Auditoría, Kardex y utilidad',
        email: 'supervisor@technipos.ni',
        password: 'password',
        icon: Users,
    },
];

type LoginPageProps = PageProps<{
    status?: string | null;
}>;

export default function Login({ status }: LoginPageProps) {
    const [showPassword, setShowPassword] = useState(false);
    const [showDemoAccounts, setShowDemoAccounts] = useState(false);
    const [clientErrors, setClientErrors] = useState<{ email?: string; password?: string }>({});

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        setClientErrors({});

        const parsed = loginSchema.safeParse(data);
        if (!parsed.success) {
            const fieldErrors: { email?: string; password?: string } = {};
            for (const issue of parsed.error.issues) {
                const key = issue.path[0];
                if (key === 'email' && !fieldErrors.email) {
                    fieldErrors.email = issue.message;
                }
                if (key === 'password' && !fieldErrors.password) {
                    fieldErrors.password = issue.message;
                }
            }
            setClientErrors(fieldErrors);
            return;
        }

        post('/login', {
            onFinish: () => {
                setData('password', '');
            },
        });
    };

    const handleQuickFill = (account: DemoAccount) => {
        setClientErrors({});
        clearErrors();
        setData({
            email: account.email,
            password: account.password,
            remember: true,
        });
    };

    const emailError = clientErrors.email ?? errors.email;
    const passwordError = clientErrors.password ?? errors.password;

    return (
        <AuthLayout
            title="Iniciar sesión — TechNiPos"
            heading="Acceso al punto de venta"
            subheading="Ingrese sus credenciales para operar su kiosco o sucursal."
        >
            {status && (
                <div className="mb-5">
                    <Alert variant="success">{status}</Alert>
                </div>
            )}

            <form onSubmit={handleSubmit} noValidate className="space-y-4">
                <Input
                    type="email"
                    name="email"
                    label="Correo electrónico"
                    placeholder="usuario@technipos.ni"
                    autoComplete="username"
                    autoFocus
                    required
                    value={data.email}
                    onChange={(e) => {
                        setData('email', e.target.value);
                        if (clientErrors.email) {
                            setClientErrors((prev) => ({ ...prev, email: undefined }));
                        }
                    }}
                    error={emailError}
                    leftIcon={<Mail className="h-4 w-4" strokeWidth={1.75} />}
                />

                <Input
                    type={showPassword ? 'text' : 'password'}
                    name="password"
                    label="Contraseña"
                    placeholder="••••••••"
                    autoComplete="current-password"
                    required
                    value={data.password}
                    onChange={(e) => {
                        setData('password', e.target.value);
                        if (clientErrors.password) {
                            setClientErrors((prev) => ({ ...prev, password: undefined }));
                        }
                    }}
                    error={passwordError}
                    leftIcon={<Lock className="h-4 w-4" strokeWidth={1.75} />}
                    rightIcon={
                        <button
                            type="button"
                            onClick={() => setShowPassword((prev) => !prev)}
                            aria-label={showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'}
                            className="text-ink-muted hover:text-ink transition-colors"
                        >
                            {showPassword ? (
                                <EyeOff className="h-4 w-4" strokeWidth={1.75} />
                            ) : (
                                <Eye className="h-4 w-4" strokeWidth={1.75} />
                            )}
                        </button>
                    }
                />

                <div className="flex items-center justify-between pt-1">
                    <label className="inline-flex cursor-pointer items-center gap-2 text-xs text-ink-muted select-none">
                        <input
                            type="checkbox"
                            name="remember"
                            checked={data.remember}
                            onChange={(e) => setData('remember', e.target.checked)}
                            className="h-4 w-4 rounded border-border text-primary focus:ring-primary/30"
                        />
                        Mantener sesión activa en este equipo
                    </label>
                </div>

                <div className="pt-2">
                    <Button
                        type="submit"
                        variant="primary"
                        size="lg"
                        fullWidth
                        loading={processing}
                    >
                        Iniciar sesión
                    </Button>
                </div>
            </form>

            {/* Discreet Demo Accounts Quick-Fill Helper */}
            <div className="mt-6 border-t border-border pt-4">
                <button
                    type="button"
                    onClick={() => setShowDemoAccounts((prev) => !prev)}
                    aria-expanded={showDemoAccounts}
                    className="flex w-full items-center justify-between text-xs font-medium text-ink-muted transition-colors hover:text-ink"
                >
                    <span className="inline-flex items-center gap-1.5">
                        <KeyRound className="h-3.5 w-3.5 text-primary" strokeWidth={1.75} />
                        Cuentas de demostración
                    </span>
                    {showDemoAccounts ? (
                        <ChevronUp className="h-3.5 w-3.5" strokeWidth={1.75} />
                    ) : (
                        <ChevronDown className="h-3.5 w-3.5" strokeWidth={1.75} />
                    )}
                </button>

                {showDemoAccounts && (
                    <div className="mt-3 space-y-2">
                        <p className="text-[11px] text-ink-subtle">
                            Seleccione un perfil para autocompletar las credenciales (clave:{' '}
                            <span className="font-mono-num text-ink-muted">password</span>).
                        </p>
                        <div className="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                            {DEMO_ACCOUNTS.map((account) => {
                                const Icon = account.icon;
                                const isSelected = data.email === account.email;
                                return (
                                    <button
                                        key={account.role}
                                        type="button"
                                        onClick={() => handleQuickFill(account)}
                                        className={`flex items-start gap-2 rounded-md border px-2.5 py-2 text-left transition-colors ${
                                            isSelected
                                                ? 'border-primary bg-primary-soft/60 text-ink'
                                                : 'border-border bg-surface-subtle hover:border-border-strong hover:bg-surface'
                                        }`}
                                    >
                                        <Icon
                                            className="mt-0.5 h-3.5 w-3.5 shrink-0 text-primary"
                                            strokeWidth={1.75}
                                        />
                                        <div className="min-w-0">
                                            <p className="text-xs font-semibold text-ink leading-tight">
                                                {account.label}
                                            </p>
                                            <p className="truncate font-mono-num text-[10px] text-ink-muted">
                                                {account.email}
                                            </p>
                                            <p className="truncate text-[10px] text-ink-subtle">
                                                {account.scope}
                                            </p>
                                        </div>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>
        </AuthLayout>
    );
}
