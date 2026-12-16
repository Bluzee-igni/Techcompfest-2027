import { Form, Head, usePage } from '@inertiajs/react';
/* @chisel-email-verification */
import { Link } from '@inertiajs/react';
/* @end-chisel-email-verification */
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';
/* @chisel-email-verification */
import { send } from '@/routes/verification';
/* @end-chisel-email-verification */

type PageProps = {
    auth: Auth;
};

export default function Profile(
    /* @chisel-email-verification */
    {
        mustVerifyEmail,
        status,
    }: {
        mustVerifyEmail: boolean;
        status?: string;
    },
    /* @end-chisel-email-verification */
) {
    const { auth } = usePage<PageProps>().props;
    const initials = auth.user.name
        .split(' ')
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();

    return (
        <>
            <Head title="Pengaturan Profil" />

            <div className="space-y-6">
                <div className="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-xs">
                    <div className="flex items-center gap-4 border-b border-border/70 bg-secondary/40 px-6 py-5">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground">
                            {initials}
                        </div>
                        <div className="min-w-0">
                            <h2 className="font-editorial-serif truncate text-xl font-semibold text-foreground">
                                {auth.user.name}
                            </h2>
                            <p className="truncate text-xs text-muted-foreground">
                                {auth.user.email}
                            </p>
                        </div>
                    </div>

                    <div className="p-6">
                        <Form
                            {...ProfileController.update.form()}
                            options={{
                                preserveScroll: true,
                            }}
                            className="space-y-5"
                        >
                            {({ processing, errors, recentlySuccessful }) => (
                                <>
                                    <div className="grid gap-2">
                                        <Label htmlFor="name" className="text-xs font-medium text-foreground">
                                            Nama Lengkap
                                        </Label>

                                        <Input
                                            id="name"
                                            className="h-10 rounded-xl bg-background"
                                            defaultValue={auth.user.name}
                                            name="name"
                                            required
                                            autoComplete="name"
                                            placeholder="Nama lengkap"
                                        />

                                        <InputError message={errors.name} />
                                    </div>

                                    <div className="grid gap-2">
                                        <Label htmlFor="email" className="text-xs font-medium text-foreground">
                                            Alamat Email
                                        </Label>

                                        <Input
                                            id="email"
                                            type="email"
                                            className="h-10 rounded-xl bg-background"
                                            defaultValue={auth.user.email}
                                            name="email"
                                            required
                                            autoComplete="username"
                                            placeholder="Alamat email"
                                        />

                                        <InputError message={errors.email} />
                                    </div>

                                    {/* @chisel-email-verification */}
                                    {mustVerifyEmail &&
                                        auth.user.email_verified_at === null && (
                                            <div className="rounded-xl border border-amber-300/70 bg-amber-50/70 p-3.5 text-xs text-amber-900 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-200">
                                                <p>
                                                    Alamat email Anda belum diverifikasi.{' '}
                                                    <Link
                                                        href={send()}
                                                        as="button"
                                                        className="font-medium underline underline-offset-4 hover:opacity-80"
                                                    >
                                                        Kirim ulang email verifikasi
                                                    </Link>
                                                </p>

                                                {status === 'verification-link-sent' && (
                                                    <p className="mt-1.5 font-medium text-emerald-700 dark:text-emerald-300">
                                                        Tautan verifikasi baru telah dikirim ke alamat email Anda.
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    {/* @end-chisel-email-verification */}

                                    <div className="flex items-center gap-3 pt-1">
                                        <Button
                                            disabled={processing}
                                            data-test="update-profile-button"
                                            className="rounded-xl px-5"
                                        >
                                            Simpan Perubahan
                                        </Button>

                                        {recentlySuccessful && (
                                            <span className="text-xs font-medium text-emerald-600 dark:text-emerald-400">
                                                Profil berhasil diperbarui.
                                            </span>
                                        )}
                                    </div>
                                </>
                            )}
                        </Form>
                    </div>
                </div>

                <div className="rounded-2xl border border-border/80 bg-card p-6 shadow-xs">
                    <DeleteUser />
                </div>
            </div>
        </>
    );
}

Profile.layout = {
    breadcrumbs: [
        {
            title: 'Pengaturan Profil',
            href: edit(),
        },
    ],
};
