import { Form, Head, router } from '@inertiajs/react';
import { Lock, Mail, User } from 'lucide-react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { useState } from 'react';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { MorphButton } from '@/components/ux/MorphButton';
import {
    authValidators,
    useInlineValidation,
} from '@/hooks/use-inline-validation';
import { useSharedAuthEmail } from '@/layouts/auth/auth-editorial-layout';
import { login } from '@/routes';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
};

export default function Register({ passwordRules }: Props) {
    const shouldReduceMotion = useReducedMotion();
    const [nameValue, setNameValue] = useState('');
    const { sharedEmail, setSharedEmail } = useSharedAuthEmail();
    const [passwordValue, setPasswordValue] = useState('');
    const [confirmValue, setConfirmValue] = useState('');
    const [generalError, setGeneralError] = useState<string | null>(null);

    const { handleBlur, handleChange, getFieldError } = useInlineValidation({
        name: authValidators.name,
        email: authValidators.email,
        password: authValidators.password,
        password_confirmation: authValidators.passwordConfirmation,
    });

    return (
        <>
            <Head title="Daftar Akun" />
            <Form
                {...store.form()}
                transform={(data) => ({
                    ...data,
                    name:
                        typeof data.name === 'string'
                            ? data.name.trim()
                            : data.name,
                    email:
                        typeof data.email === 'string'
                            ? data.email.trim()
                            : data.email,
                })}
                resetOnSuccess={['password', 'password_confirmation']}
                disableWhileProcessing
                onStart={() => setGeneralError(null)}
                onSuccess={() => router.flushAll()}
                onError={(formErrors) => {
                    const extra = Object.entries(formErrors)
                        .filter(
                            ([key]) =>
                                ![
                                    'name',
                                    'email',
                                    'password',
                                    'password_confirmation',
                                ].includes(key),
                        )
                        .map(([, message]) => message)
                        .filter(Boolean);
                    if (extra.length > 0) {
                        setGeneralError(extra.join(' '));
                    }
                }}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => {
                    const nameError = getFieldError('name', errors.name);
                    const emailError = getFieldError('email', errors.email);
                    const passwordError = getFieldError(
                        'password',
                        errors.password,
                    );
                    const confirmError = getFieldError(
                        'password_confirmation',
                        errors.password_confirmation,
                    );
                    const nonFieldErrors = Object.entries(errors)
                        .filter(
                            ([key]) =>
                                ![
                                    'name',
                                    'email',
                                    'password',
                                    'password_confirmation',
                                ].includes(key),
                        )
                        .map(([, message]) => message)
                        .filter(Boolean);
                    const alertMessage =
                        generalError ??
                        (nonFieldErrors.length > 0
                            ? nonFieldErrors.join(' ')
                            : null);

                    const currentValues = {
                        password: passwordValue,
                    };

                    return (
                        <>
                            <AnimatePresence initial={false}>
                                {alertMessage && (
                                    <motion.div
                                        key="register-alert"
                                        initial={shouldReduceMotion ? false : { opacity: 0, y: -4 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: -4 }}
                                        transition={{ duration: shouldReduceMotion ? 0.05 : 0.18 }}
                                        role="alert"
                                        className="rounded-xl border border-[#E5B8B5] bg-[#FDF3F2] px-4 py-3 text-sm font-medium text-[#8C2D28]"
                                    >
                                        {alertMessage}
                                    </motion.div>
                                )}
                            </AnimatePresence>
                            <div className="grid gap-3.5">
                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="name"
                                        className="text-sm font-medium text-[#1C2940] dark:text-[#EBF0F7]"
                                    >
                                        Nama Lengkap
                                    </Label>
                                    <div className="relative">
                                        <User
                                            className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[#5C6B80] dark:text-[#9FB0C7]"
                                            aria-hidden="true"
                                        />
                                        <Input
                                            id="name"
                                            type="text"
                                            name="name"
                                            value={nameValue}
                                            onChange={(e) => {
                                                setNameValue(e.target.value);
                                                handleChange(
                                                    'name',
                                                    e.target.value,
                                                );
                                            }}
                                            onBlur={() => {
                                                const trimmed =
                                                    nameValue.trim();
                                                if (trimmed !== nameValue) {
                                                    setNameValue(trimmed);
                                                }
                                                handleBlur('name', trimmed);
                                            }}
                                            required
                                            autoFocus
                                            tabIndex={1}
                                            autoComplete="name"
                                            placeholder="Nama lengkap kamu"
                                            aria-invalid={Boolean(nameError)}
                                            className="h-11 rounded-xl border-[#D8DEE6] bg-white pl-10 text-sm text-[#1C2940] placeholder:text-[#5C6B80]/70 focus-visible:border-[#1C2940] focus-visible:ring-[#1C2940]/15 dark:border-[#273752] dark:bg-[#162133] dark:text-[#EBF0F7] dark:placeholder:text-[#9FB0C7]/70 dark:focus-visible:border-[#8FA8C8]"
                                        />
                                    </div>
                                    <div className="min-h-[20px]">
                                        {nameError && (
                                            <p
                                                role="alert"
                                                className="text-xs font-medium text-[#8C2D28]"
                                            >
                                                {nameError}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="email"
                                        className="text-sm font-medium text-[#1C2940] dark:text-[#EBF0F7]"
                                    >
                                        Email
                                    </Label>
                                    <div className="relative">
                                        <Mail
                                            className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[#5C6B80] dark:text-[#9FB0C7]"
                                            aria-hidden="true"
                                        />
                                        <Input
                                            id="email"
                                            type="email"
                                            name="email"
                                            value={sharedEmail}
                                            onChange={(e) => {
                                                setSharedEmail(e.target.value);
                                                handleChange(
                                                    'email',
                                                    e.target.value,
                                                );
                                            }}
                                            onBlur={() => {
                                                const trimmed =
                                                    sharedEmail.trim();
                                                if (trimmed !== sharedEmail) {
                                                    setSharedEmail(trimmed);
                                                }
                                                handleBlur('email', trimmed);
                                            }}
                                            required
                                            tabIndex={2}
                                            autoComplete="email"
                                            placeholder="user@email.com"
                                            aria-invalid={Boolean(emailError)}
                                            className="h-11 rounded-xl border-[#D8DEE6] bg-white pl-10 text-sm text-[#1C2940] placeholder:text-[#5C6B80]/70 focus-visible:border-[#1C2940] focus-visible:ring-[#1C2940]/15 dark:border-[#273752] dark:bg-[#162133] dark:text-[#EBF0F7] dark:placeholder:text-[#9FB0C7]/70 dark:focus-visible:border-[#8FA8C8]"
                                        />
                                    </div>
                                    <div className="min-h-[20px]">
                                        {emailError && (
                                            <p
                                                role="alert"
                                                className="text-xs font-medium text-[#8C2D28]"
                                            >
                                                {emailError}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="password"
                                        className="text-sm font-medium text-[#1C2940] dark:text-[#EBF0F7]"
                                    >
                                        Kata Sandi
                                    </Label>
                                    <div className="relative">
                                        <Lock
                                            className="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-[#5C6B80] dark:text-[#9FB0C7]"
                                            aria-hidden="true"
                                        />
                                        <PasswordInput
                                            id="password"
                                            name="password"
                                            value={passwordValue}
                                            onChange={(e) => {
                                                const next = e.target.value;
                                                setPasswordValue(next);
                                                handleChange('password', next);
                                                if (confirmValue) {
                                                    handleChange(
                                                        'password_confirmation',
                                                        confirmValue,
                                                        { password: next },
                                                    );
                                                }
                                            }}
                                            onBlur={() =>
                                                handleBlur(
                                                    'password',
                                                    passwordValue,
                                                )
                                            }
                                            required
                                            tabIndex={3}
                                            autoComplete="new-password"
                                            placeholder="Minimal 8 karakter"
                                            passwordrules={passwordRules}
                                            aria-invalid={Boolean(
                                                passwordError,
                                            )}
                                            className="h-11 rounded-xl border-[#D8DEE6] bg-white pl-10 text-sm text-[#1C2940] placeholder:text-[#5C6B80]/70 focus-visible:border-[#1C2940] focus-visible:ring-[#1C2940]/15 dark:border-[#273752] dark:bg-[#162133] dark:text-[#EBF0F7] dark:placeholder:text-[#9FB0C7]/70 dark:focus-visible:border-[#8FA8C8]"
                                        />
                                    </div>
                                    <div className="min-h-[20px]">
                                        {passwordError ? (
                                            <p
                                                role="alert"
                                                className="text-xs font-medium text-[#8C2D28]"
                                            >
                                                {passwordError}
                                            </p>
                                        ) : (
                                            <p className="text-xs text-[#5C6B80] dark:text-[#9FB0C7]">
                                                Minimal 8 karakter, tanpa wajib simbol.
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="password_confirmation"
                                        className="text-sm font-medium text-[#1C2940] dark:text-[#EBF0F7]"
                                    >
                                        Konfirmasi Kata Sandi
                                    </Label>
                                    <div className="relative">
                                        <Lock
                                            className="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-[#5C6B80] dark:text-[#9FB0C7]"
                                            aria-hidden="true"
                                        />
                                        <PasswordInput
                                            id="password_confirmation"
                                            name="password_confirmation"
                                            value={confirmValue}
                                            onChange={(e) => {
                                                setConfirmValue(e.target.value);
                                                handleChange(
                                                    'password_confirmation',
                                                    e.target.value,
                                                    currentValues,
                                                );
                                            }}
                                            onBlur={() =>
                                                handleBlur(
                                                    'password_confirmation',
                                                    confirmValue,
                                                    currentValues,
                                                )
                                            }
                                            required
                                            tabIndex={4}
                                            autoComplete="new-password"
                                            placeholder="Ulangi kata sandi"
                                            passwordrules={passwordRules}
                                            aria-invalid={Boolean(confirmError)}
                                            className="h-11 rounded-xl border-[#D8DEE6] bg-white pl-10 text-sm text-[#1C2940] placeholder:text-[#5C6B80]/70 focus-visible:border-[#1C2940] focus-visible:ring-[#1C2940]/15 dark:border-[#273752] dark:bg-[#162133] dark:text-[#EBF0F7] dark:placeholder:text-[#9FB0C7]/70 dark:focus-visible:border-[#8FA8C8]"
                                        />
                                    </div>
                                    <div className="min-h-[20px]">
                                        {confirmError && (
                                            <p
                                                role="alert"
                                                className="text-xs font-medium text-[#8C2D28]"
                                            >
                                                {confirmError}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <MorphButton
                                    type="submit"
                                    status={processing ? 'loading' : 'idle'}
                                    loadingLabel="Membuat akun..."
                                    className="mt-2 w-full"
                                    tabIndex={5}
                                    disabled={processing}
                                    data-test="register-user-button"
                                >
                                    Buat Akun
                                </MorphButton>
                            </div>

                            <div className="pt-2 text-center text-sm text-[#5C6B80] dark:text-[#9FB0C7]">
                                Sudah punya akun?{' '}
                                <TextLink
                                    href={login()}
                                    prefetch="hover"
                                    preserveScroll
                                    preserveState
                                    tabIndex={6}
                                    className="font-semibold text-[#1C2940] dark:text-[#EBF0F7]"
                                >
                                    Masuk di sini
                                </TextLink>
                            </div>
                        </>
                    );
                }}
            </Form>
        </>
    );
}

Register.layout = {
    title: 'Mulai Perjalanan Nyamanmu',
    description:
        'Buat akun gratis untuk menyimpan preferensi bahan dan rencana outfit harian.',
};
