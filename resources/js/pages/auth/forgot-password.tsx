import { Form, Head } from '@inertiajs/react';
import { Mail } from 'lucide-react';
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
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    const { sharedEmail, setSharedEmail } = useSharedAuthEmail();
    const { handleBlur, handleChange, getFieldError } = useInlineValidation({
        email: authValidators.email,
    });

    return (
        <>
            <Head title="Lupa Kata Sandi" />

            {status && (
                <div className="mb-5 rounded-xl border border-[#CBE5D4] bg-[#ECF6EF] px-4 py-3 text-sm font-medium text-[#1E5B3A]">
                    {status}
                </div>
            )}

            <div className="space-y-6">
                <Form
                    {...email.form()}
                    transform={(data) => ({
                        ...data,
                        email:
                            typeof data.email === 'string'
                                ? data.email.trim()
                                : data.email,
                    })}
                >
                    {({ processing, errors }) => {
                        const emailError = getFieldError('email', errors.email);

                        return (
                            <>
                                <div className="grid gap-1.5">
                                    <Label
                                        htmlFor="email"
                                        className="text-sm font-medium text-[#1B2436]"
                                    >
                                        Email Terdaftar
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
                                            autoComplete="off"
                                            autoFocus
                                            placeholder="user@email.com"
                                            aria-invalid={Boolean(emailError)}
                                            className="h-11 rounded-xl border-[#D8DEE6] bg-white pl-10 text-sm text-[#1B2436] placeholder:text-[#5B6577]/70 focus-visible:border-[#1B2436] focus-visible:ring-[#1B2436]/15"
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

                                <div className="mt-4">
                                    <MorphButton
                                        type="submit"
                                        status={processing ? 'loading' : 'idle'}
                                        loadingLabel="Mengirim tautan..."
                                        className="w-full"
                                        disabled={processing}
                                        data-test="email-password-reset-link-button"
                                    >
                                        Kirim Tautan Atur Ulang
                                    </MorphButton>
                                </div>
                            </>
                        );
                    }}
                </Form>

                <div className="text-center text-sm text-[#5B6577]">
                    Ingat kata sandimu?{' '}
                    <TextLink
                        href={login()}
                        prefetch="hover"
                        preserveScroll
                        preserveState
                        className="font-semibold text-[#1B2436]"
                    >
                        Kembali ke halaman masuk
                    </TextLink>
                </div>
            </div>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Lupa Kata Sandi',
    description:
        'Masukkan alamat email yang terdaftar dan kami akan mengirimkan tautan untuk mengatur ulang kata sandimu.',
};
