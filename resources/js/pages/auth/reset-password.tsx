import { Form, Head } from '@inertiajs/react';
import { Lock, Mail } from 'lucide-react';
import { useState } from 'react';
import PasswordInput from '@/components/password-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { MorphButton } from '@/components/ux/MorphButton';
import {
    authValidators,
    useInlineValidation,
} from '@/hooks/use-inline-validation';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
};

export default function ResetPassword({ token, email, passwordRules }: Props) {
    const [passwordValue, setPasswordValue] = useState('');
    const [confirmValue, setConfirmValue] = useState('');

    const { handleBlur, handleChange, getFieldError } = useInlineValidation({
        password: authValidators.password,
        password_confirmation: authValidators.passwordConfirmation,
    });

    return (
        <>
            <Head title="Atur Ulang Kata Sandi" />

            <Form
                {...update.form()}
                transform={(data) => ({ ...data, token, email })}
                resetOnSuccess={['password', 'password_confirmation']}
            >
                {({ processing, errors }) => {
                    const passwordError = getFieldError(
                        'password',
                        errors.password,
                    );
                    const confirmError = getFieldError(
                        'password_confirmation',
                        errors.password_confirmation,
                    );
                    const currentValues = { password: passwordValue };

                    return (
                        <div className="grid gap-4">
                            <div className="grid gap-1.5">
                                <Label
                                    htmlFor="email"
                                    className="text-sm font-medium text-[#1B2436]"
                                >
                                    Email
                                </Label>
                                <div className="relative">
                                    <Mail
                                        className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-[#5B6577]"
                                        aria-hidden="true"
                                    />
                                    <Input
                                        id="email"
                                        type="email"
                                        name="email"
                                        autoComplete="email"
                                        value={email}
                                        readOnly
                                        className="h-11 rounded-xl border-[#D8DEE6] bg-[#F4F0E7]/60 pl-10 text-sm text-[#5B6577]"
                                    />
                                </div>
                                <div className="min-h-[20px]">
                                    {errors.email && (
                                        <p
                                            role="alert"
                                            className="text-xs font-medium text-[#8C2D28]"
                                        >
                                            {errors.email}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="grid gap-1.5">
                                <Label
                                    htmlFor="password"
                                    className="text-sm font-medium text-[#1B2436]"
                                >
                                    Kata Sandi Baru
                                </Label>
                                <div className="relative">
                                    <Lock
                                        className="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-[#5B6577]"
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
                                        autoComplete="new-password"
                                        autoFocus
                                        placeholder="Minimal 8 karakter"
                                        passwordrules={passwordRules}
                                        aria-invalid={Boolean(passwordError)}
                                        className="h-11 rounded-xl border-[#D8DEE6] bg-white pl-10 text-sm text-[#1B2436] focus-visible:border-[#1B2436] focus-visible:ring-[#1B2436]/15"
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
                                        <p className="text-xs text-[#5B6577]">
                                            Minimal 8 karakter, tanpa wajib simbol.
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="grid gap-1.5">
                                <Label
                                    htmlFor="password_confirmation"
                                    className="text-sm font-medium text-[#1B2436]"
                                >
                                    Konfirmasi Kata Sandi Baru
                                </Label>
                                <div className="relative">
                                    <Lock
                                        className="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-[#5B6577]"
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
                                        autoComplete="new-password"
                                        placeholder="Ulangi kata sandi baru"
                                        passwordrules={passwordRules}
                                        aria-invalid={Boolean(confirmError)}
                                        className="h-11 rounded-xl border-[#D8DEE6] bg-white pl-10 text-sm text-[#1B2436] focus-visible:border-[#1B2436] focus-visible:ring-[#1B2436]/15"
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
                                loadingLabel="Menyimpan kata sandi..."
                                className="mt-2 w-full"
                                disabled={processing}
                                data-test="reset-password-button"
                            >
                                Simpan Kata Sandi Baru
                            </MorphButton>
                        </div>
                    );
                }}
            </Form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Atur Ulang Kata Sandi',
    description:
        'Buat kata sandi baru yang kuat untuk menjaga keamanan akunmu.',
};
