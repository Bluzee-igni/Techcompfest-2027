import { Form, Head, usePage } from '@inertiajs/react';
/* @chisel-email-verification */
import { Link } from '@inertiajs/react';
/* @end-chisel-email-verification */
import { Bookmark, MapPin, ShieldCheck, SlidersHorizontal } from 'lucide-react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatMaterialLabel } from '@/lib/material-links';
import { edit } from '@/routes/profile';
import type { Auth } from '@/types';
/* @chisel-email-verification */
import { send } from '@/routes/verification';
/* @end-chisel-email-verification */

type PageProps = {
    auth: Auth;
};

type ComfortSummary = {
    has_profile: boolean;
    city_name: string | null;
    trigger_preferences: string[];
    fit_preferences: string[];
    preferred_materials: string[];
    avoided_materials: string[];
    catalog_scope: string;
    saved_outfits_count: number;
    checkins_count: number;
};

const TRIGGER_LABELS: Record<string, string> = {
    heat_sensitive: 'Mudah merasa gerah',
    rough_texture: 'Hindari tekstur kasar',
    friction_sensitive: 'Sensitif gesekan',
    heavy_fabric: 'Hindari kain berat',
    stiff_fabric: 'Hindari kain kaku',
    tight_fit: 'Hindari potongan ketat',
    other: 'Preferensi khusus',
};

export default function Profile(
    /* @chisel-email-verification */
    {
        mustVerifyEmail,
        status,
        comfortSummary,
    }: {
        mustVerifyEmail: boolean;
        status?: string;
        comfortSummary?: ComfortSummary;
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

    const triggerLabels = (comfortSummary?.trigger_preferences ?? []).map(
        (t) => TRIGGER_LABELS[t] ?? t.replace(/_/g, ' '),
    );

    return (
        <>
            <Head title="Pengaturan Profil" />

            <div className="space-y-6">
                {/* SkinFit Personal Overview & Comfort Summary */}
                <div className="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-xs">
                    <div className="flex flex-col justify-between gap-4 border-b border-border/70 bg-secondary/40 px-6 py-5 sm:flex-row sm:items-center">
                        <div className="flex items-center gap-4">
                            <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground">
                                {initials}
                            </div>
                            <div className="min-w-0">
                                <h2 className="font-editorial-serif truncate text-xl font-semibold text-foreground">
                                    {auth.user.name}
                                </h2>
                                <div className="mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                    <span className="truncate">{auth.user.email}</span>
                                    {comfortSummary?.city_name && (
                                        <span className="inline-flex items-center gap-1 font-medium text-foreground">
                                            <MapPin className="h-3.5 w-3.5 text-primary" />
                                            {comfortSummary.city_name}
                                        </span>
                                    )}
                                </div>
                            </div>
                        </div>

                        {comfortSummary && (
                            <div className="flex flex-wrap items-center gap-2">
                                <Link
                                    href="/outfits"
                                    className="inline-flex items-center gap-1.5 rounded-xl border border-border/80 bg-card px-3 py-1.5 text-xs font-medium text-foreground transition-colors hover:bg-secondary"
                                >
                                    <Bookmark className="h-3.5 w-3.5 text-primary" />
                                    <span>{comfortSummary.saved_outfits_count} Outfit Tersimpan</span>
                                </Link>
                            </div>
                        )}
                    </div>

                    {comfortSummary && (
                        <div className="space-y-4 px-6 py-5">
                            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div className="flex items-center gap-2">
                                    <ShieldCheck className="h-4 w-4 text-primary" />
                                    <h3 className="text-sm font-semibold text-foreground">
                                        Ringkasan Profil Kenyamananmu
                                    </h3>
                                </div>
                                <div className="flex flex-wrap items-center gap-2">
                                    <Link href="/onboarding">
                                        <Button type="button" variant="outline" size="sm" className="rounded-xl text-xs">
                                            Ulangi Kuis Profil
                                        </Button>
                                    </Link>
                                    <Link href="/profile/comfort">
                                        <Button type="button" size="sm" className="rounded-xl text-xs">
                                            <SlidersHorizontal className="mr-1.5 h-3.5 w-3.5" />
                                            Edit Profil Kenyamanan
                                        </Button>
                                    </Link>
                                </div>
                            </div>

                            {comfortSummary.has_profile ? (
                                <div className="space-y-3 rounded-xl bg-secondary/45 p-4 text-xs">
                                    <div className="flex flex-wrap items-center gap-1.5">
                                        {triggerLabels.length > 0 ? (
                                            triggerLabels.map((label) => (
                                                <Badge key={label} variant="secondary" className="bg-card font-medium">
                                                    {label}
                                                </Badge>
                                            ))
                                        ) : (
                                            <span className="text-muted-foreground">
                                                Belum ada pemicu sensitivitas khusus yang dipilih.
                                            </span>
                                        )}
                                        {comfortSummary.catalog_scope === 'unisex' && (
                                            <Badge variant="outline" className="bg-card font-medium">
                                                Katalog: Unisex saja
                                            </Badge>
                                        )}
                                    </div>

                                    {(comfortSummary.preferred_materials.length > 0 ||
                                        comfortSummary.avoided_materials.length > 0) && (
                                        <div className="flex flex-wrap gap-x-5 gap-y-1.5 border-t border-border/50 pt-2.5 text-muted-foreground">
                                            {comfortSummary.preferred_materials.length > 0 && (
                                                <span>
                                                    Disukai:{' '}
                                                    <strong className="font-medium text-foreground">
                                                        {comfortSummary.preferred_materials
                                                            .slice(0, 4)
                                                            .map(formatMaterialLabel)
                                                            .join(', ')}
                                                    </strong>
                                                </span>
                                            )}
                                            {comfortSummary.avoided_materials.length > 0 && (
                                                <span>
                                                    Dihindari:{' '}
                                                    <strong className="font-medium text-foreground">
                                                        {comfortSummary.avoided_materials
                                                            .slice(0, 4)
                                                            .map(formatMaterialLabel)
                                                            .join(', ')}
                                                    </strong>
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </div>
                            ) : (
                                <div className="rounded-xl border border-dashed border-border p-4 text-xs text-muted-foreground">
                                    Profil kenyamananmu belum diisi. Selesaikan kuis singkat agar rekomendasi outfit dan panduan bahan langsung menyesuaikan kebutuhan kulitmu.
                                </div>
                            )}
                        </div>
                    )}
                </div>

                {/* Account Information Form */}
                <div className="overflow-hidden rounded-2xl border border-border/80 bg-card shadow-xs">
                    <div className="border-b border-border/70 bg-secondary/40 px-6 py-4">
                        <h3 className="text-sm font-semibold text-foreground">
                            Informasi Akun
                        </h3>
                        <p className="mt-0.5 text-xs text-muted-foreground">
                            Perbarui nama tampilan dan alamat email yang terhubung dengan akun SkinFit Anda.
                        </p>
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
