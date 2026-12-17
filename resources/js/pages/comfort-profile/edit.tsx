import { useMemo, useState } from 'react';
import { Head, Link, useForm, router } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { toast } from 'sonner';
import {
    deduplicateRegionsByCity,
    detectNearestRegion,
    type NearestRegionMatch,
} from '@/lib/region-geolocation';
import AppLayout from '@/layouts/app-layout';
import { MorphButton } from '@/components/ux/MorphButton';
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
import {
    ShieldCheck,
    RotateCcw,
    Save,
    Sparkles,
    Info,
    X,
    AlertTriangle,
    MapPin,
    LocateFixed,
    Loader2,
    SlidersHorizontal,
    CheckCircle2,
} from 'lucide-react';
import {
    ComfortProfile,
    TriggerPreference,
    FitPreference,
    Region,
} from '@/types/skin-aware';

type AvoidedFit = 'fitted' | 'regular' | 'loose';

interface Props {
    profile: ComfortProfile | null;
    regions?: Region[];
}

export default function ComfortProfileEdit({ profile, regions = [] }: Props) {
    const shouldReduceMotion = useReducedMotion();
    const [preferredInput, setPreferredInput] = useState('');
    const [avoidedInput, setAvoidedInput] = useState('');
    const [colorInput, setColorInput] = useState('');
    const [showResetDialog, setShowResetDialog] = useState(false);
    const [isResetting, setIsResetting] = useState(false);
    const [savedFeedbackVisible, setSavedFeedbackVisible] = useState(false);
    const [isDetectingLocation, setIsDetectingLocation] = useState(false);
    const [detectedRegionInfo, setDetectedRegionInfo] =
        useState<NearestRegionMatch | null>(null);
    const [locationDetectError, setLocationDetectError] = useState<
        string | null
    >(null);

    const { data, setData, put, processing, errors, recentlySuccessful } =
        useForm({
            trigger_preferences: (profile?.trigger_preferences ??
                []) as TriggerPreference[],
            other_trigger_note: profile?.other_trigger_note ?? '',
            fit_preferences: (profile?.fit_preferences ?? [
                'loose',
                'breathable_cut',
            ]) as FitPreference[],
            avoided_fits: (profile?.avoided_fits ?? []) as AvoidedFit[],
            breathability_preference: (profile?.breathability_preference ??
                '') as '' | 'high' | 'standard',
            preferred_materials: (profile?.preferred_materials ?? []) as string[],
            avoided_materials: (profile?.avoided_materials ?? []) as string[],
            preferred_colors: (profile?.preferred_colors ?? []) as string[],
            max_price:
                profile?.max_price !== null &&
                profile?.max_price !== undefined
                    ? String(profile.max_price)
                    : '',
            strict_price_filter: Boolean(profile?.strict_price_filter ?? false),
            strict_exclude_all_layers: Boolean(
                profile?.strict_exclude_all_layers ?? false,
            ),
            notes: profile?.notes ?? '',
            default_region_code: profile?.default_region_code ?? '',
            catalog_scope: (profile?.catalog_scope ?? 'all') as 'all' | 'unisex',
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

    const avoidedFitOptions: { id: AvoidedFit; title: string; desc: string }[] =
        [
            {
                id: 'fitted',
                title: 'Potongan Ketat (Fitted / Slim)',
                desc: 'Hindari busana yang menempel rapat di kulit dan mengurangi sirkulasi.',
            },
            {
                id: 'regular',
                title: 'Potongan Standar (Regular)',
                desc: 'Hindari potongan standar jika kamu lebih nyaman dengan siluet longgar.',
            },
            {
                id: 'loose',
                title: 'Potongan Terlalu Longgar (Loose)',
                desc: 'Hindari potongan sangat longgar bila kain berlebih terasa mengganggu.',
            },
        ];

    const toggleArrayField = <
        K extends 'trigger_preferences' | 'fit_preferences' | 'avoided_fits',
    >(
        field: K,
        value: (typeof data)[K][number],
    ) => {
        const current = data[field] as string[];
        const next = current.includes(value)
            ? current.filter((item) => item !== value)
            : [...current, value];
        (setData as (key: K, val: string[]) => void)(field, next);
    };

    const addTagTerm = (
        field: 'preferred_materials' | 'avoided_materials' | 'preferred_colors',
        rawValue: string,
        clearInput: () => void,
    ) => {
        const term = rawValue.trim().toLowerCase();
        if (term && !data[field].includes(term)) {
            setData(field, [...data[field], term]);
        }
        clearInput();
    };

    const cityRegions = useMemo(
        () => deduplicateRegionsByCity(regions, data.default_region_code),
        [regions, data.default_region_code],
    );

    const handleDetectLocation = async () => {
        if (isDetectingLocation || cityRegions.length === 0) {
            return;
        }

        setIsDetectingLocation(true);
        setLocationDetectError(null);

        try {
            const match = await detectNearestRegion(cityRegions);
            setData('default_region_code', match.region.adm4_code);
            setDetectedRegionInfo(match);
            toast.success(
                `Wilayah terdekat: ${match.region.city_name} (±${match.distanceKm} km)`,
            );
        } catch (error) {
            const message =
                error instanceof Error
                    ? error.message
                    : 'Gagal mendeteksi lokasi perangkat.';
            setDetectedRegionInfo(null);
            setLocationDetectError(message);
            toast.error(message);
        } finally {
            setIsDetectingLocation(false);
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put('/profile/comfort', {
            preserveScroll: true,
            onSuccess: () => {
                router.flushAll();
                setSavedFeedbackVisible(true);
                setDetectedRegionInfo(null);
                setLocationDetectError(null);
            },
        });
    };

    const handleReset = () => {
        if (isResetting) return;
        setIsResetting(true);
        router.delete('/profile/comfort', {
            onSuccess: () => {
                router.flushAll();
                setSavedFeedbackVisible(false);
                setDetectedRegionInfo(null);
                setLocationDetectError(null);
                setData({
                    trigger_preferences: [],
                    other_trigger_note: '',
                    fit_preferences: [],
                    avoided_fits: [],
                    breathability_preference: '',
                    preferred_materials: [],
                    avoided_materials: [],
                    preferred_colors: [],
                    max_price: '',
                    strict_price_filter: false,
                    strict_exclude_all_layers: false,
                    notes: '',
                    default_region_code: '',
                    catalog_scope: 'all',
                });
                setPreferredInput('');
                setAvoidedInput('');
                setColorInput('');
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
                { title: 'Profil Kenyamanan', href: '/profile/comfort' },
            ]}
        >
            <Head title="Profil Kenyamanan Berpakaian" />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                <div>
                    <div className="mb-1 flex flex-wrap items-center justify-end gap-2">
                        <Link
                            href="/onboarding"
                            className="text-xs font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        >
                            Isi ulang lewat kuis cepat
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
                                    const checkboxId = `trigger-${opt.id}`;
                                    return (
                                        <label
                                            key={opt.id}
                                            htmlFor={checkboxId}
                                            className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-all ${
                                                isChecked
                                                    ? 'border-primary bg-primary/5 shadow-xs'
                                                    : 'border-border/80 hover:border-border hover:bg-muted/30'
                                            }`}
                                        >
                                            <Checkbox
                                                id={checkboxId}
                                                checked={isChecked}
                                                onCheckedChange={() =>
                                                    toggleArrayField(
                                                        'trigger_preferences',
                                                        opt.id,
                                                    )
                                                }
                                                className="mt-0.5"
                                            />
                                            <div>
                                                <span className="block text-sm font-semibold text-foreground">
                                                    {opt.title}
                                                </span>
                                                <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">
                                                    {opt.desc}
                                                </p>
                                            </div>
                                        </label>
                                    );
                                })}
                            </div>

                            {data.trigger_preferences.includes('other') && (
                                <div className="pt-2">
                                    <Label
                                        htmlFor="other_trigger_note"
                                        className="block text-xs font-medium"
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
                        <CardContent className="space-y-6">
                            <div className="grid gap-3 sm:grid-cols-2">
                                {fitOptions.map((opt) => {
                                    const isChecked =
                                        data.fit_preferences.includes(opt.id);
                                    const checkboxId = `fit-${opt.id}`;
                                    return (
                                        <label
                                            key={opt.id}
                                            htmlFor={checkboxId}
                                            className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-all ${
                                                isChecked
                                                    ? 'border-primary bg-primary/5 shadow-xs'
                                                    : 'border-border/80 hover:border-border hover:bg-muted/30'
                                            }`}
                                        >
                                            <Checkbox
                                                id={checkboxId}
                                                checked={isChecked}
                                                onCheckedChange={() =>
                                                    toggleArrayField(
                                                        'fit_preferences',
                                                        opt.id,
                                                    )
                                                }
                                                className="mt-0.5"
                                            />
                                            <div>
                                                <span className="block text-sm font-semibold text-foreground">
                                                    {opt.title}
                                                </span>
                                                <p className="mt-0.5 text-xs leading-relaxed text-muted-foreground">
                                                    {opt.desc}
                                                </p>
                                            </div>
                                        </label>
                                    );
                                })}
                            </div>

                            <div className="space-y-2.5 border-t pt-4">
                                <Label className="block text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                    Potongan yang Ingin Dihindari (Opsional)
                                </Label>
                                <div className="grid gap-3 sm:grid-cols-3">
                                    {avoidedFitOptions.map((opt) => {
                                        const isChecked =
                                            data.avoided_fits.includes(opt.id);
                                        const checkboxId = `avoided-fit-${opt.id}`;
                                        return (
                                            <label
                                                key={opt.id}
                                                htmlFor={checkboxId}
                                                className={`flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition-all ${
                                                    isChecked
                                                        ? 'border-amber-500 bg-amber-50/40 dark:bg-amber-950/20'
                                                        : 'border-border/80 hover:border-border hover:bg-muted/30'
                                                }`}
                                            >
                                                <Checkbox
                                                    id={checkboxId}
                                                    checked={isChecked}
                                                    onCheckedChange={() =>
                                                        toggleArrayField(
                                                            'avoided_fits',
                                                            opt.id,
                                                        )
                                                    }
                                                    className="mt-0.5"
                                                />
                                                <div>
                                                    <span className="block text-xs font-semibold text-foreground">
                                                        {opt.title}
                                                    </span>
                                                    <p className="mt-0.5 text-[11px] leading-relaxed text-muted-foreground">
                                                        {opt.desc}
                                                    </p>
                                                </div>
                                            </label>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="space-y-2 border-t pt-4">
                                <Label
                                    htmlFor="breathability_preference"
                                    className="block text-xs font-semibold uppercase tracking-wide text-muted-foreground"
                                >
                                    Preferensi Sirkulasi Udara Kain
                                </Label>
                                <select
                                    id="breathability_preference"
                                    value={data.breathability_preference}
                                    onChange={(e) =>
                                        setData(
                                            'breathability_preference',
                                            e.target.value as
                                                | ''
                                                | 'high'
                                                | 'standard',
                                        )
                                    }
                                    className="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-hidden sm:max-w-sm"
                                >
                                    <option value="">
                                        Otomatis / Tidak Ada Preferensi Khusus
                                    </option>
                                    <option value="high">
                                        Prioritaskan Sirkulasi Tinggi (Mudah Menyerap Hawa)
                                    </option>
                                    <option value="standard">
                                        Sirkulasi Standar (Seimbang)
                                    </option>
                                </select>
                            </div>

                            <div className="space-y-2 border-t pt-4">
                                <Label
                                    htmlFor="catalog_scope"
                                    className="block text-xs font-semibold uppercase tracking-wide text-muted-foreground"
                                >
                                    Katalog pakaian yang ditampilkan
                                </Label>
                                <select
                                    id="catalog_scope"
                                    value={data.catalog_scope}
                                    onChange={(e) =>
                                        setData(
                                            'catalog_scope',
                                            e.target.value as 'all' | 'unisex',
                                        )
                                    }
                                    className="block w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-hidden sm:max-w-sm"
                                >
                                    <option value="all">
                                        Semua (wanita dan unisex)
                                    </option>
                                    <option value="unisex">
                                        Unisex saja
                                    </option>
                                </select>
                                <p className="text-xs text-muted-foreground">
                                    Katalog pria khusus belum tersedia.
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Preferred Materials Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Sparkles className="h-5 w-5 text-emerald-600" />{' '}
                                Bahan yang Disukai
                            </CardTitle>
                            <CardDescription>
                                Tambahkan kain yang paling nyaman di kulitmu (contoh: katun, linen, tencel, bambu).
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex items-center gap-2">
                                <Input
                                    value={preferredInput}
                                    onChange={(e) =>
                                        setPreferredInput(e.target.value)
                                    }
                                    onKeyDown={(e) => {
                                        if (e.key === 'Enter') {
                                            e.preventDefault();
                                            addTagTerm(
                                                'preferred_materials',
                                                preferredInput,
                                                () => setPreferredInput(''),
                                            );
                                        }
                                    }}
                                    placeholder="Ketik bahan favorit lalu tekan Enter atau Tambah"
                                    className="flex-1"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        addTagTerm(
                                            'preferred_materials',
                                            preferredInput,
                                            () => setPreferredInput(''),
                                        )
                                    }
                                >
                                    Tambah
                                </Button>
                            </div>
                            <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                <span className="text-muted-foreground">
                                    Saran cepat:
                                </span>
                                {['katun', 'linen', 'tencel', 'bambu', 'rayon'].map(
                                    (preset) => (
                                        <button
                                            key={preset}
                                            type="button"
                                            onClick={() =>
                                                addTagTerm(
                                                    'preferred_materials',
                                                    preset,
                                                    () => {},
                                                )
                                            }
                                            className="rounded-full border border-border px-2.5 py-0.5 text-xs text-muted-foreground transition-colors hover:border-primary hover:text-foreground"
                                        >
                                            + {preset}
                                        </button>
                                    ),
                                )}
                            </div>
                            {data.preferred_materials.length > 0 && (
                                <div className="flex flex-wrap gap-1.5">
                                    <AnimatePresence initial={false}>
                                        {data.preferred_materials.map((mat) => (
                                            <motion.span
                                                key={mat}
                                                initial={shouldReduceMotion ? false : { opacity: 0, scale: 0.9 }}
                                                animate={{ opacity: 1, scale: 1 }}
                                                exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, scale: 0.9 }}
                                                transition={{ duration: shouldReduceMotion ? 0 : 0.16 }}
                                            >
                                                <Badge
                                                    variant="outline"
                                                    className="gap-1 border-emerald-300 bg-emerald-50/50 text-emerald-800 dark:border-emerald-700 dark:bg-emerald-950/20 dark:text-emerald-200"
                                                >
                                                    {mat}
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            setData(
                                                                'preferred_materials',
                                                                data.preferred_materials.filter(
                                                                    (m) => m !== mat,
                                                                ),
                                                            )
                                                        }
                                                        className="ml-0.5 rounded-full hover:text-destructive"
                                                        aria-label={`Hapus ${mat}`}
                                                    >
                                                        <X className="h-3 w-3" />
                                                    </button>
                                                </Badge>
                                            </motion.span>
                                        ))}
                                    </AnimatePresence>
                                </div>
                            )}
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
                                    <AnimatePresence initial={false}>
                                        {data.avoided_materials.map((mat) => (
                                            <motion.span
                                                key={mat}
                                                initial={shouldReduceMotion ? false : { opacity: 0, scale: 0.9 }}
                                                animate={{ opacity: 1, scale: 1 }}
                                                exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, scale: 0.9 }}
                                                transition={{ duration: shouldReduceMotion ? 0 : 0.16 }}
                                            >
                                                <Badge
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
                                            </motion.span>
                                        ))}
                                    </AnimatePresence>
                                </div>
                            )}

                            <div className="flex items-start gap-1.5 rounded-lg border border-amber-200 bg-amber-50/40 p-2.5 text-[11px] text-amber-900 dark:border-amber-800 dark:bg-amber-950/20 dark:text-amber-200">
                                <AlertTriangle className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                <span>
                                    Istilah yang belum ada di kamus bahan mungkin tidak tersaring sempurna.
                                    Pakai nama bahan umum seperti wol, nilon, poliester, atau akrilik.
                                </span>
                            </div>

                            <label
                                htmlFor="strict_exclude_all_layers"
                                className="flex cursor-pointer items-start gap-2.5 rounded-lg border border-border/80 p-3 text-xs transition-colors hover:bg-muted/30"
                            >
                                <Checkbox
                                    id="strict_exclude_all_layers"
                                    checked={data.strict_exclude_all_layers}
                                    onCheckedChange={(checked) =>
                                        setData(
                                            'strict_exclude_all_layers',
                                            Boolean(checked),
                                        )
                                    }
                                    className="mt-0.5"
                                />
                                <div>
                                    <span className="font-semibold text-foreground">
                                        Terapkan penghindaran pada seluruh lapisan busana (termasuk luaran/outer)
                                    </span>
                                    <p className="mt-0.5 text-muted-foreground">
                                        Aktifkan jika bahan pemicu juga harus disingkirkan dari lapisan luar yang tidak selalu menempel langsung di kulit.
                                    </p>
                                </div>
                            </label>
                        </CardContent>
                    </Card>

                    {/* Region, Color & Budget Preferences Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <SlidersHorizontal className="h-5 w-5 text-primary" />{' '}
                                Wilayah Cuaca Default, Warna & Anggaran
                            </CardTitle>
                            <CardDescription>
                                Sesuaikan wilayah prakiraan BMKG bawaan, warna favorit, dan batas harga untuk perencana busana.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            {regions.length > 0 && (
                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="default_region_code"
                                        className="flex items-center gap-1.5 text-xs font-medium"
                                    >
                                        <MapPin className="h-3.5 w-3.5 text-primary" />{' '}
                                        Wilayah Cuaca BMKG Default
                                    </Label>
                                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
                                        <select
                                            id="default_region_code"
                                            value={data.default_region_code}
                                            onChange={(e) => {
                                                setData(
                                                    'default_region_code',
                                                    e.target.value,
                                                );
                                                setDetectedRegionInfo(null);
                                                setLocationDetectError(null);
                                            }}
                                            className="w-full min-w-0 flex-1 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-hidden"
                                        >
                                            <option value="">
                                                Pilih di perencana nanti (tanpa default)
                                            </option>
                                            {cityRegions.map((reg) => (
                                                <option
                                                    key={reg.adm4_code}
                                                    value={reg.adm4_code}
                                                >
                                                    {reg.city_name} ·{' '}
                                                    {reg.province_name}
                                                </option>
                                            ))}
                                        </select>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={() =>
                                                void handleDetectLocation()
                                            }
                                            disabled={isDetectingLocation}
                                            aria-busy={isDetectingLocation}
                                            className="shrink-0 gap-1.5 whitespace-nowrap"
                                        >
                                            {isDetectingLocation ? (
                                                <Loader2 className="h-4 w-4 animate-spin" />
                                            ) : (
                                                <LocateFixed className="h-4 w-4" />
                                            )}
                                            {isDetectingLocation
                                                ? 'Mendeteksi...'
                                                : 'Deteksi Lokasi'}
                                        </Button>
                                    </div>
                                    {detectedRegionInfo && (
                                        <p
                                            role="status"
                                            aria-live="polite"
                                            className="text-xs text-emerald-700 dark:text-emerald-400"
                                        >
                                            Wilayah terdekat terdeteksi:{' '}
                                            {detectedRegionInfo.region.city_name}{' '}
                                            ·{' '}
                                            {
                                                detectedRegionInfo.region
                                                    .province_name
                                            }{' '}
                                            (±{detectedRegionInfo.distanceKm}{' '}
                                            km). Klik Simpan untuk menerapkan.
                                        </p>
                                    )}
                                    {locationDetectError && (
                                        <p
                                            role="alert"
                                            className="text-xs text-destructive"
                                        >
                                            {locationDetectError}
                                        </p>
                                    )}
                                    {errors.default_region_code && (
                                        <p className="text-xs text-destructive">
                                            {errors.default_region_code}
                                        </p>
                                    )}
                                </div>
                            )}

                            <div className="space-y-2">
                                <Label className="block text-xs font-medium">
                                    Warna Favorit (Opsional)
                                </Label>
                                <div className="flex items-center gap-2">
                                    <Input
                                        value={colorInput}
                                        onChange={(e) =>
                                            setColorInput(e.target.value)
                                        }
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                e.preventDefault();
                                                addTagTerm(
                                                    'preferred_colors',
                                                    colorInput,
                                                    () => setColorInput(''),
                                                );
                                            }
                                        }}
                                        placeholder="Contoh: krem, navy, putih, sage"
                                        className="flex-1"
                                    />
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            addTagTerm(
                                                'preferred_colors',
                                                colorInput,
                                                () => setColorInput(''),
                                            )
                                        }
                                    >
                                        Tambah
                                    </Button>
                                </div>
                                {data.preferred_colors.length > 0 && (
                                    <div className="flex flex-wrap gap-1.5">
                                        <AnimatePresence initial={false}>
                                            {data.preferred_colors.map((color) => (
                                                <motion.span
                                                    key={color}
                                                    initial={shouldReduceMotion ? false : { opacity: 0, scale: 0.9 }}
                                                    animate={{ opacity: 1, scale: 1 }}
                                                    exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, scale: 0.9 }}
                                                    transition={{ duration: shouldReduceMotion ? 0 : 0.16 }}
                                                >
                                                    <Badge
                                                        variant="secondary"
                                                        className="gap-1"
                                                    >
                                                        {color}
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setData(
                                                                    'preferred_colors',
                                                                    data.preferred_colors.filter(
                                                                        (c) =>
                                                                            c !== color,
                                                                    ),
                                                                )
                                                            }
                                                            className="ml-0.5 rounded-full hover:text-destructive"
                                                            aria-label={`Hapus ${color}`}
                                                        >
                                                            <X className="h-3 w-3" />
                                                        </button>
                                                    </Badge>
                                                </motion.span>
                                            ))}
                                        </AnimatePresence>
                                    </div>
                                )}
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
                            <MorphButton
                                type="submit"
                                status={
                                    processing
                                        ? 'loading'
                                        : recentlySuccessful
                                          ? 'success'
                                          : 'idle'
                                }
                                loadingLabel="Menyimpan..."
                                successLabel="Tersimpan"
                                disabled={processing}
                                className="w-full sm:w-auto"
                            >
                                <Save className="h-4 w-4" />
                                <span>Simpan Preferensi Kenyamanan</span>
                            </MorphButton>
                        </div>
                    </div>

                    <AnimatePresence initial={false}>
                        {(savedFeedbackVisible || recentlySuccessful) && (
                            <motion.div
                                key="profile-saved-cta"
                                initial={shouldReduceMotion ? false : { opacity: 0, y: 6 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0, y: 4 }}
                                transition={{ duration: shouldReduceMotion ? 0.05 : 0.2, ease: [0.22, 1, 0.36, 1] }}
                                className="flex flex-col justify-between gap-3 rounded-2xl border border-emerald-300 bg-emerald-50/70 p-4 text-xs sm:flex-row sm:items-center dark:border-emerald-800/70 dark:bg-emerald-950/30"
                            >
                                <div className="flex items-start gap-2.5">
                                    <CheckCircle2 className="mt-0.5 h-4 w-4 shrink-0 text-emerald-600 dark:text-emerald-400" />
                                    <div>
                                        <p className="font-semibold text-foreground">
                                            Profil kenyamananmu sudah diperbarui
                                        </p>
                                        <p className="mt-0.5 text-muted-foreground">
                                            Rekomendasi di Dashboard dan Perencana Outfit kini otomatis menyesuaikan preferensi barumu.
                                        </p>
                                    </div>
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <Link href="/dashboard">
                                        <Button type="button" variant="outline" size="sm" className="rounded-xl bg-card">
                                            Lihat Rekomendasi di Dashboard
                                        </Button>
                                    </Link>
                                    <Link href="/planner/v2">
                                        <Button type="button" size="sm" className="rounded-xl">
                                            Atur Outfit di Planner
                                        </Button>
                                    </Link>
                                </div>
                            </motion.div>
                        )}
                    </AnimatePresence>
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
