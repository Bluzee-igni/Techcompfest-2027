// Components
import { Form, Head, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Verifikasi Email" />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-green-600">
                    Tautan verifikasi baru sudah dikirim ke alamat email yang kamu daftarkan.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button disabled={processing} variant="secondary">
                            {processing && <Spinner />}
                            Kirim Ulang Email Verifikasi
                        </Button>

                        <button
                            type="button"
                            onClick={() =>
                                router.post(
                                    logout().url,
                                    {},
                                    { onFinish: () => router.flushAll() },
                                )
                            }
                            className="mx-auto block cursor-pointer text-sm text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current"
                        >
                            Keluar
                        </button>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verifikasi Email',
    description:
        'Klik tautan yang sudah kami kirim ke emailmu untuk mengaktifkan akun.',
};
