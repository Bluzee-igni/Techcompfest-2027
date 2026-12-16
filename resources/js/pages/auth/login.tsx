import { Form, Head, router } from '@inertiajs/react';
import { Lock, Mail } from 'lucide-react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { useState } from 'react';
import PasswordInput from '@/components/password-input';
import { MorphButton } from '@/components/ux/MorphButton';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    authValidators,
    useInlineValidation,
} from '@/hooks/use-inline-validation';
import { useSharedAuthEmail } from '@/layouts/auth/auth-editorial-layout';
/* @chisel-registration */
import { register } from '@/routes';
/* @end-chisel-registration */
import { store } from '@/routes/login';
import { request } from '@/routes/password';
import TextLink from '@/components/text-link';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    const shouldReduceMotion = useReducedMotion();
    const { sharedEmail, setSharedEmail } = useSharedAuthEmail();
    const [passwordValue, setPasswordValue] = useState('');
    const [generalError, setGeneralError] = useState<string | null>(null);

    const { handleBlur, handleChange, getFieldError } = useInlineValidation({
        email: authValidators.email,
        password: authValidators.passwordLogin,
    });

    return (
        <>
            <Head title="Masuk" />

            <AnimatePresence initial={false}>
                {status && (
                    <motion.div
                        key="login-status"
                        initial={shouldReduceMotion ? false : { opacity: 0, y: -4 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -4 }}
                        transition={{ duration: shouldReduceMotion ? 0.05 : 0.18 }}
                        className="mb-5 rounded-xl border border-[#CBE5D4] bg-[#ECF6EF] px-4 py-3 text-sm font-medium text-[#1E5B3A]"
                    >
                        {status}
                    </motion.div>
                )}
            </AnimatePresence>

            <Form
                {...store.form()}
                transform={(data) => ({
                    ...data,
                    email:
                        typeof data.email === 'string'
                            ? data.email.trim()
                            : data.email,
                })}
                resetOnSuccess={['password']}
                disableWhileProcessing
                onStart={() => setGeneralError(null)}
                onSuccess={() => router.flushAll()}
                onError={(formErrors) => {
                    const extra = Object.entries(formErrors)
                        .filter(([key]) => !['email', 'password'].includes(key))
                        .map(([, message]) => message)
                        .filter(Boolean);
                    if (extra.length > 0) {
                        setGeneralError(extra.join(' '));
                    }
                }}
                className="flex flex-col gap-5"
            >
                {({ processing, errors }) => {
                    const emailError = getFieldError('email', errors.email);
                    const passwordError = getFieldError(
                        'password',
                        errors.password,
                    );
                    const nonFieldErrors = Object.entries(errors)
                        .filter(([key]) => !['email', 'password'].includes(key))
                        .map(([, message]) => message)
                        .filter(Boolean);
                    const alertMessage =
                        generalError ??
                        (nonFieldErrors.length > 0
                            ? nonFieldErrors.join(' ')
                            : null);

                    return (
                        <>
                            <AnimatePresence initial={false}>
                                {alertMessage && (
                                    <motion.div
                                        key="login-alert"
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
                            <div className="grid gap-4">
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
                                            autoFocus
                                            tabIndex={1}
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
                                    <div className="flex items-center justify-between">
                                        <Label
                                            htmlFor="password"
                                            className="text-sm font-medium text-[#1C2940] dark:text-[#EBF0F7]"
                                        >
                                            Kata Sandi
                                        </Label>
                                        {canResetPassword && (
                                            <TextLink
                                                href={request()}
                                                prefetch="hover"
                                                preserveScroll
                                                preserveState
                                                className="text-xs font-medium text-[#5C6B80] decoration-[#D8DEE6] hover:text-[#1C2940] dark:text-[#9FB0C7] dark:hover:text-[#EBF0F7]"
                                                tabIndex={5}
                                            >
                                                Lupa kata sandi?
                                            </TextLink>
                                        )}
                                    </div>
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
                                                setPasswordValue(
                                                    e.target.value,
                                                );
                                                handleChange(
                                                    'password',
                                                    e.target.value,
                                                );
                                            }}
                                            onBlur={() =>
                                                handleBlur(
                                                    'password',
                                                    passwordValue,
                                                )
                                            }
                                            required
                                            tabIndex={2}
                                            autoComplete="current-password"
                                            placeholder="Masukkan kata sandi"
                                            aria-invalid={Boolean(
                                                passwordError,
                                            )}
                                            className="h-11 rounded-xl border-[#D8DEE6] bg-white pl-10 text-sm text-[#1C2940] placeholder:text-[#5C6B80]/70 focus-visible:border-[#1C2940] focus-visible:ring-[#1C2940]/15 dark:border-[#273752] dark:bg-[#162133] dark:text-[#EBF0F7] dark:placeholder:text-[#9FB0C7]/70 dark:focus-visible:border-[#8FA8C8]"
                                        />
                                    </div>
                                    <div className="min-h-[20px]">
                                        {passwordError && (
                                            <p
                                                role="alert"
                                                className="text-xs font-medium text-[#8C2D28]"
                                            >
                                                {passwordError}
                                            </p>
                                        )}
                                    </div>
                                </div>

                                <div className="flex items-center gap-2.5">
                                    <Checkbox
                                        id="remember"
                                        name="remember"
                                        tabIndex={3}
                                    />
                                    <Label
                                        htmlFor="remember"
                                        className="cursor-pointer text-sm font-normal text-[#5C6B80] dark:text-[#9FB0C7]"
                                    >
                                        Ingat sesi saya di perangkat ini
                                    </Label>
                                </div>

                                <MorphButton
                                    type="submit"
                                    status={processing ? 'loading' : 'idle'}
                                    loadingLabel="Memasukkan..."
                                    className="mt-2 w-full"
                                    tabIndex={4}
                                    disabled={processing}
                                    data-test="login-button"
                                >
                                    Masuk ke Akun
                                </MorphButton>
                            </div>

                            {/* @chisel-registration */}
                            <div className="pt-2 text-center text-sm text-[#5C6B80] dark:text-[#9FB0C7]">
                                Belum punya akun?{' '}
                                <TextLink
                                    href={register()}
                                    prefetch="hover"
                                    preserveScroll
                                    preserveState
                                    tabIndex={6}
                                    className="font-semibold text-[#1C2940] dark:text-[#EBF0F7]"
                                >
                                    Daftar sekarang
                                </TextLink>
                            </div>
                            {/* @end-chisel-registration */}
                        </>
                    );
                }}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Selamat Datang Kembali',
    description: 'Masuk untuk melihat rekomendasi outfit dan cuaca hari ini.',
};
