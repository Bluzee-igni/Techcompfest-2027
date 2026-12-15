import { useState } from 'react';
import { Head, Link, useForm, router } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { Badge } from '@/components/ui/badge';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { ShieldCheck, RotateCcw, Save, Sparkles, Info, X, AlertTriangle } from 'lucide-react';
import {
    ComfortProfile,
    TriggerPreference,
    FitPreference,
} from '@/types/skin-aware';

interface Props {
    profile: ComfortProfile | null;
}

export default function ComfortProfileEdit({ profile }: Props) {
    const [avoidedInput, setAvoidedInput] = useState('');
    const [showResetDialog, setShowResetDialog] = useState(false);
    const [isResetting, setIsResetting] = useState(false);

    const { data, setData, put, processing, errors, recentlySuccessful } =
        useForm({
            trigger_preferences: (profile?.trigger_preferences ??
                []) as TriggerPreference[],
            other_trigger_note: profile?.other_trigger_note ?? '',
            fit_preferences: (profile?.fit_preferences ?? [
                'loose',
                'breathable_cut',
            ]) as FitPreference[],
            notes: profile?.notes ?? '',
            preferred_materials: (profile?.preferred_materials ?? []) as string[],
            avoided_materials: (profile?.avoided_materials ?? []) as string[],
        });

    const triggerOptions: {
        id: TriggerPreference;
        title: string;
        desc: string;
    }[] = [
        {
            id: 'heat_sensitive',
            title: 'Peka Suhu Hangat / Gerah',
            desc: 'Cenderung mudah gerah, mengutamakan kain dengan sirkulasi udara tinggi dan bobot ringan.',
        },
        {
            id: 'rough_texture',
            title: 'Sensitif Tekstur Kasar',
            desc: 'Kurang nyaman dengan jalinan kain berserat kasar atau wol berbulu tebal di kulit.',
        },
        {
            id: 'friction_sensitive',
            title: 'Sensitif Gesekan Pakaian',
            desc: 'Menghindari pakaian yang terlalu menekan atau bergesekan kuat saat tubuh banyak bergerak.',
        },
        {
            id: 'stiff_fabric',
            title: 'Sensitif Bahan Kaku',
            desc: 'Lebih menyukai bahan yang jatuh lemas mengikuti tubuh dibanding kain kaku berstruktur.',
        },
        {
            id: 'heavy_fabric',
            title: 'Sensitif Bobot Berat',
            desc: 'Menghindari kain berbobot tebal yang membebani bahu dan tubuh saat beraktivitas seharian.',
        },
        {
            id: 'other',
            title: 'Preferensi Khusus Lainnya',
            desc: 'Catatan personal tambahan mengenai kebiasaan atau preferensi busana Anda.',
        },
    ];

    const fitOptions: { id: FitPreference; title: string; desc: string }[] = [
        {
            id: 'loose',
            title: 'Potongan Longgar (Loose Fit)',
            desc: 'Memberi ruang sirkulasi udara luas antara kain dan kulit.',
        },
        {
            id: 'regular',
            title: 'Potongan Standar (Regular Fit)',
            desc: 'Siluet pas tanpa terlalu ketat maupun terlalu longgar.',
        },
        {
            id: 'breathable_cut',
            title: 'Pola Sirkulasi Udara Baik',
            desc: 'Bukaan leher atau lengan yang mendukung pertukaran hawa alami.',
        },
        {
            id: 'minimal_seams',
            title: 'Jahitan Halus / Minimal',
            desc: 'Mengurangi gesekan keliman jahitan tebal di area persendian.',
        },
    ];

    const toggleTrigger = (id: TriggerPreference) => {
        if (data.trigger_preferences.includes(id)) {
            setData(
                'trigger_preferences',
                data.trigger_preferences.filter((item) => item !== id),
            );
        } else {
            setData('trigger_preferences', [...data.trigger_preferences, id]);
        }
    };

    const toggleFit = (id: FitPreference) => {
        if (data.fit_preferences.includes(id)) {
            setData(
                'fit_preferences',
                data.fit_preferences.filter((item) => item !== id),
            );
        } else {
            setData('fit_preferences', [...data.fit_preferences, id]);
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/profile/comfort');
    };

    const handleReset = () => {
        if (isResetting) return;
        setIsResetting(true);
        router.delete('/profile/comfort', {
            onSuccess: () => {
                setShowResetDialog(false);
            },
            onFinish: () => {
                setIsResetting(false);
            },
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Profil Kenyamanan', href: '/comfort-profile' },
            ]}
        >
            <Head title="Profil Kenyamanan Berpakaian" />

            <div className="mx-auto max-w-4xl space-y-6">
                <div>
                    <div className="mb-1 flex flex-wrap items-center justify-between gap-2">
                        <Badge
                            variant="outline"
                            className="border-primary/30 text-primary"
                        >
                            Preferensi Kenyamanan Pribadi
                        </Badge>
                        <Link href="/onboarding">
                            <Badge variant="secondary" className="cursor-pointer hover:bg-secondary/80">
                                Isi Ulang via Kuis Cepat (Ya/Tidak) &rarr;
                            </Badge>
                        </Link>
                    </div>
                    <h1 className="font-editorial-serif text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                        Profil Preferensi Kenyamanan
                    </h1>
                    <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                        Atur pemicu ketidaknyamanan dan potongan baju favoritmu agar SkinFit bisa menyaring pilihan yang kurang pas.
                    </p>
                </div>

                <div className="flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50/60 p-4 text-xs text-sky-900 dark:border-sky-900 dark:bg-sky-950/20 dark:text-sky-200">
                    <Info className="mt-0.5 h-5 w-5 shrink-0 text-sky-600 dark:text-sky-400" />
                    <div>
                        <span className="mb-0.5 block font-semibold">
                            Prinsip Keselamatan & Transparansi (Do-No-Harm):
                        </span>
                        Bukan alat medis, bukan penentu kondisi kulit, dan tidak menjamin keamanan universal bahan — seluruh saran berbasis preferensi kenyamanan yang kamu pilih.
                    </div>
                </div>

                <form onSubmit={handleSubmit} className="space-y-6">
                    {/* Trigger Preferences Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <ShieldCheck className="h-5 w-5 text-primary" />{' '}
                                Pemicu Kenyamanan Kulit & Kain
                            </CardTitle>
                            <CardDescription>
                                Pilih hal yang sering bikin kulitmu tidak nyaman saat berpakaian:
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                {triggerOptions.map((opt) => {
                                    const isChecked =
                                        data.trigger_preferences.includes(
                                            opt.id,
                                        );
                                    return (
                                        <div
                                            key={opt.id}
                                            onClick={() =>
                                                toggleTrigger(opt.id)
                                            }
                                            className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-all ${
                                                isChecked
                                                    ? 'border-primary bg-primary/5 shadow-xs'
                                                    : 'border-border/80 hover:border-border hover:bg-muted/30'
                                            }`}
                                        >
                                            <Checkbox
                                                checked={isChecked}
                                                onCheckedChange={() =>
                                                    toggleTrigger(opt.id)
                                                }
                                                className="mt-0.5"
                                            />
                                            <div>
                                                <Label className="block cursor-pointer text-sm font-semibold text-foreground">
                                                    {opt.title}
                                                </Label>
                                                <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">
                                                    {opt.desc}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>

                            {data.trigger_preferences.includes('other') && (
                                <div className="pt-2">
                                    <Label
                                        htmlFor="other_trigger_note"
                                        className="text-xs font-medium"
                                    >
                                        Catatan Pemicu Khusus:
                                    </Label>
                                    <Input
                                        id="other_trigger_note"
                                        value={data.other_trigger_note}
                                        onChange={(e) =>
                                            setData(
                                                'other_trigger_note',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Contoh: Mudah gatal saat memakai label pakaian berbahan plastik keras"
                                        className="mt-1"
                                    />
                                    {errors.other_trigger_note && (
                                        <p className="mt-1 text-xs text-destructive">
                                            {errors.other_trigger_note}
                                        </p>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Fit Preferences Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Sparkles className="h-5 w-5 text-primary" />{' '}
                                Preferensi Potongan & Siluet Busana
                            </CardTitle>
                            <CardDescription>
                                Pilih potongan pakaian yang paling terasa lega dan bebas bergerak:
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {fitOptions.map((opt) => {
                                    const isChecked =
                                        data.fit_preferences.includes(opt.id);
                                    return (
                                        <div
                                            key={opt.id}
                                            onClick={() => toggleFit(opt.id)}
                                            className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-all ${
                                                isChecked
                                                    ? 'border-primary bg-primary/5 shadow-xs'
                                                    : 'border-border/80 hover:border-border hover:bg-muted/30'
                                            }`}
                                        >
                                            <Checkbox
                                                checked={isChecked}
                                                onCheckedChange={() =>
                                                    toggleFit(opt.id)
                                                }
                                                className="mt-0.5"
                                            />
                                            <div>
                                                <Label className="block cursor-pointer text-sm font-semibold text-foreground">
                                                    {opt.title}
                                                </Label>
                                                <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">
                                                    {opt.desc}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Avoided Materials Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <AlertTriangle className="h-5 w-5 text-amber-500" />{' '}
                                Bahan yang Ingin Dihindari
                            </CardTitle>
                            <CardDescription>
                                Tambahkan nama bahan yang ingin dihindari (contoh: wol, nilon, akrilik).
                                Sistem akan menolak produk yang mengandung bahan tersebut dari rekomendasi.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex items-center gap-2">
                                <Input
                                    value={avoidedInput}
                                    onChange={(e) => setAvoidedInput(e.target.value)}
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') {
                                            e.preventDefault();
                                            const term = avoidedInput.trim().toLowerCase();
                                            if (term && !data.avoided_materials.includes(term)) {
                                                setData('avoided_materials', [...data.avoided_materials, term]);
                                            }
                                            setAvoidedInput('');
                                        }
                                    }}
                                    placeholder="Ketik nama bahan lalu tekan Enter atau Tambah"
                                    className="flex-1"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        const term = avoidedInput.trim().toLowerCase();
                                        if (term && !data.avoided_materials.includes(term)) {
                                            setData('avoided_materials', [...data.avoided_materials, term]);
                                        }
                                        setAvoidedInput('');
                                    }}
                                >
                                    Tambah
                                </Button>
                            </div>

                            {data.avoided_materials.length > 0 && (
                                <div className="flex flex-wrap gap-1.5">
                                    {data.avoided_materials.map((mat) => (
                                        <Badge
                                            key={mat}
                                            variant="outline"
                                            className="gap-1 border-amber-300 bg-amber-50/50 text-amber-800 dark:border-amber-700 dark:bg-amber-950/20 dark:text-amber-200"
                                        >
                                            {mat}
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setData(
                                                        'avoided_materials',
                                                        data.avoided_materials.filter((m) => m !== mat),
                                                    )
                                                }
                                                className="ml-0.5 rounded-full hover:text-destructive"
                                                aria-label={`Hapus ${mat}`}
                                            >
                                                <X className="h-3 w-3" />
                                            </button>
                                        </Badge>
                                    ))}
                                </div>
                            )}

                            <div className="flex items-start gap-1.5 rounded-lg border border-amber-200 bg-amber-50/40 p-2.5 text-[11px] text-amber-900 dark:border-amber-800 dark:bg-amber-950/20 dark:text-amber-200">
                                <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                <span>
                                    Istilah yang belum ada di kamus bahan mungkin tidak tersaring sempurna.
                                    Pakai nama bahan umum seperti wol, nilon, poliester, atau akrilik.
                                </span>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Additional Notes Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">
                                Catatan Tambahan Pengalaman Berpakaian
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <textarea
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                                rows={3}
                                placeholder="Tulis preferensi tambahanmu di sini, misalnya lebih suka katun tipis untuk cuaca panas..."
                                className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-hidden"
                            />
                            {errors.notes && (
                                <p className="mt-1 text-xs text-destructive">
                                    {errors.notes}
                                </p>
                            )}
                        </CardContent>
                    </Card>

                    {/* Action Buttons */}
                    <div className="flex flex-col items-center justify-between gap-3 pt-2 sm:flex-row">
                        {profile?.id && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setShowResetDialog(true)}
                                disabled={isResetting}
                                className="w-full text-muted-foreground hover:text-destructive sm:w-auto"
                            >
                                <RotateCcw className="mr-2 h-4 w-4" /> Reset
                                Profil Kenyamanan
                            </Button>
                        )}

                        <div className="flex w-full items-center gap-3 sm:ml-auto sm:w-auto">
                            {recentlySuccessful && (
                                <span className="text-xs font-medium text-emerald-600">
                                    Berhasil disimpan!
                                </span>
                            )}
                            <Button
                                type="submit"
                                disabled={processing}
                                className="w-full sm:w-auto"
                            >
                                <Save className="mr-2 h-4 w-4" /> Simpan
                                Preferensi Kenyamanan
                            </Button>
                        </div>
                    </div>
                </form>
            </div>

            <Dialog open={showResetDialog} onOpenChange={(open) => { if (!isResetting) setShowResetDialog(open); }}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reset seluruh profil kenyamanan?</DialogTitle>
                        <DialogDescription>
                            Semua preferensi yang kamu simpan — termasuk pemicu kenyamanan, potongan busana, dan bahan yang dihindari — akan dihapus. Kamu bisa mengisinya kembali kapan saja.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="secondary" onClick={() => setShowResetDialog(false)} disabled={isResetting}>
                            Batal
                        </Button>
                        <Button variant="destructive" onClick={handleReset} disabled={isResetting}>
                            {isResetting ? 'Mereset...' : 'Reset'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
