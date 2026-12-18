import { Head, Link, router, useForm } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { useMemo, useState } from 'react';
import { MorphButton } from '@/components/ux/MorphButton';
import {
    ArrowLeft,
    ArrowRight,
    Check,
    CloudSun,
    Gamepad2,
    Loader2,
    MapPin,
    Sparkles,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLogo from '@/components/app-logo';
import type {
    ComfortProfile,
    FitPreference,
    Region,
    TriggerPreference,
} from '@/types/skin-aware';

interface Props {
    profile: ComfortProfile | null;
    regions: Region[];
    hasComfortProfile: boolean;
}

interface InterpretCandidateResponse {
    raw_input?: string;
    proposed_attributes?: {
        trigger_preferences?: TriggerPreference[];
        fit_preferences?: FitPreference[];
        avoided_fits?: string[];
        breathability_preference?: 'high' | 'standard' | null;
        preferred_materials?: string[];
        avoided_materials?: string[];
        preferred_colors?: string[];
    };
    ambiguous_segments?: string[];
    unknown_segments?: string[];
    interpretation_status?: 'clear' | 'needs_confirmation' | 'unrecognized';
    needs_confirmation?: boolean;
    confirmation_message?: string;
}

interface InterpretFeedbackState {
    status: 'clear' | 'needs_confirmation' | 'unrecognized' | 'error';
    message: string;
    appliedLabels: string[];
    ambiguousSegments: string[];
    unknownSegments: string[];
}

const TOTAL_STEPS = 7;

const FIT_OPTIONS: { id: FitPreference; label: string; hint: string }[] = [
    { id: 'loose', label: 'Longgar & Santai', hint: 'Banyak ruang sirkulasi udara' },
    { id: 'regular', label: 'Pas Normal (Regular)', hint: 'Tidak sempit dan tidak terlalu longgar' },
    { id: 'breathable_cut', label: 'Potongan Adem', hint: 'Lengan/kerah terbuka & nyaman' },
    { id: 'minimal_seams', label: 'Minim Jahitan Kasar', hint: 'Mengurangi gesekan keliman di kulit' },
];

const PREFERRED_MATERIAL_OPTIONS = [
    { value: 'cotton', label: 'Katun' },
    { value: 'linen', label: 'Linen' },
    { value: 'viscose', label: 'Rayon / Viscose' },
    { value: 'lyocell', label: 'Tencel / Lyocell' },
    { value: 'modal', label: 'Modal' },
    { value: 'silk', label: 'Sutra' },
];

const AVOIDED_MATERIAL_OPTIONS = [
    { value: 'wool', label: 'Wol' },
    { value: 'polyester', label: 'Poliester' },
    { value: 'acrylic', label: 'Akrilik' },
    { value: 'nylon', label: 'Nilon' },
    { value: 'faux leather', label: 'Kulit Sintetis' },
];

const COLOR_OPTIONS: { value: string; label: string; swatch: string }[] = [
    { value: 'black', label: 'Hitam', swatch: 'bg-zinc-900' },
    { value: 'white', label: 'Putih', swatch: 'bg-white border border-zinc-300' },
    { value: 'neutral', label: 'Netral / Krem', swatch: 'bg-stone-200 border border-stone-300' },
    { value: 'gray', label: 'Abu-abu', swatch: 'bg-zinc-400' },
    { value: 'brown', label: 'Cokelat', swatch: 'bg-amber-800' },
    { value: 'blue', label: 'Biru', swatch: 'bg-blue-600' },
    { value: 'green', label: 'Hijau', swatch: 'bg-emerald-600' },
    { value: 'pink', label: 'Merah Muda', swatch: 'bg-pink-400' },
    { value: 'red', label: 'Merah', swatch: 'bg-red-600' },
    { value: 'yellow', label: 'Kuning', swatch: 'bg-amber-400' },
    { value: 'purple', label: 'Ungu', swatch: 'bg-purple-600' },
];

export default function ComfortQuestOnboarding({
    profile,
    regions,
    hasComfortProfile,
}: Props) {
    const shouldReduceMotion = useReducedMotion();
    const [step, setStep] = useState(1);
    const [stepDirection, setStepDirection] = useState<1 | -1>(1);
    const [regionQuery, setRegionQuery] = useState('');
    const [quickText, setQuickText] = useState('');
    const [isInterpreting, setIsInterpreting] = useState(false);
    const [interpretFeedback, setInterpretFeedback] = useState<InterpretFeedbackState | null>(null);

    const fallbackRegion =
        profile?.default_region_code ??
        regions.find((r) => r.adm4_code === '33.74.10.1001')?.adm4_code ??
        regions[0]?.adm4_code ??
        '';

    const { data, setData, post, processing, errors } = useForm({
        trigger_preferences: (profile?.trigger_preferences ?? []) as TriggerPreference[],
        other_trigger_note: profile?.other_trigger_note ?? '',
        fit_preferences: (profile?.fit_preferences ?? ['loose', 'breathable_cut']) as FitPreference[],
        avoided_fits: (profile?.avoided_fits ?? []) as string[],
        breathability_preference: (profile?.breathability_preference ?? 'high') as 'high' | 'standard',
        preferred_materials: (profile?.preferred_materials ?? []) as string[],
        avoided_materials: (profile?.avoided_materials ?? []) as string[],
        preferred_colors: (profile?.preferred_colors ?? []) as string[],
        max_price: profile?.max_price ?? null,
        strict_price_filter: Boolean(profile?.strict_price_filter ?? false),
        strict_exclude_all_layers: Boolean(profile?.strict_exclude_all_layers ?? false),
        notes: profile?.notes ?? '',
        default_region_code: fallbackRegion,
    });

    const toggleTrigger = (trigger: TriggerPreference, active: boolean) => {
        const exists = data.trigger_preferences.includes(trigger);
        if (active && !exists) {
            setData('trigger_preferences', [...data.trigger_preferences, trigger]);
        } else if (!active && exists) {
            setData(
                'trigger_preferences',
                data.trigger_preferences.filter((t) => t !== trigger),
            );
        }
    };

    const toggleArrayItem = <K extends 'fit_preferences' | 'avoided_fits' | 'preferred_materials' | 'avoided_materials' | 'preferred_colors'>(
        field: K,
        value: string,
    ) => {
        const list = data[field] as string[];
        if (list.includes(value)) {
            setData(field, list.filter((item) => item !== value) as never);
        } else {
            setData(field, [...list, value] as never);
        }
    };

    const cityRegions = useMemo(() => {
        const byCity = new Map<string, Region>();
        for (const r of regions) {
            const existing = byCity.get(r.city_name);
            if (!existing || r.adm4_code === data.default_region_code) {
                byCity.set(r.city_name, r);
            }
        }
        return Array.from(byCity.values());
    }, [regions, data.default_region_code]);

    const filteredRegions = useMemo(() => {
        const q = regionQuery.trim().toLowerCase();
        if (!q) return cityRegions;
        return cityRegions.filter((r) =>
            `${r.city_name} ${r.province_name}`
                .toLowerCase()
                .includes(q),
        );
    }, [cityRegions, regionQuery]);

    const selectedRegion = regions.find(
        (r) => r.adm4_code === data.default_region_code,
    );

    const handleInterpretQuickText = async () => {
        const text = quickText.trim();
        if (!text || isInterpreting) return;

        setIsInterpreting(true);
        setInterpretFeedback(null);
        try {
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? (csrfMeta as HTMLMetaElement).content : '';
            const res = await fetch('/profile/comfort/interpret', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ text }),
            });
            if (!res.ok) {
                setInterpretFeedback({
                    status: 'error',
                    message: 'Teks belum dapat diinterpretasikan otomatis, kamu tetap bisa klik pilihan di atas.',
                    appliedLabels: [],
                    ambiguousSegments: [],
                    unknownSegments: [],
                });
                return;
            }
            const parsed: InterpretCandidateResponse = await res.json();
            const attrs = parsed.proposed_attributes ?? {};
            const appliedLabels: string[] = [];

            if (attrs.trigger_preferences?.length) {
                setData(
                    'trigger_preferences',
                    Array.from(new Set([...data.trigger_preferences, ...attrs.trigger_preferences])),
                );
                appliedLabels.push(`${attrs.trigger_preferences.length} pemicu kenyamanan`);
            }
            if (attrs.fit_preferences?.length) {
                setData(
                    'fit_preferences',
                    Array.from(new Set([...data.fit_preferences, ...attrs.fit_preferences])),
                );
                appliedLabels.push(`${attrs.fit_preferences.length} potongan disukai`);
            }
            if (attrs.avoided_fits?.length) {
                setData(
                    'avoided_fits',
                    Array.from(new Set([...data.avoided_fits, ...attrs.avoided_fits])),
                );
                appliedLabels.push(`${attrs.avoided_fits.length} potongan dihindari`);
            }
            if (attrs.breathability_preference) {
                setData('breathability_preference', attrs.breathability_preference);
                appliedLabels.push(`sirkulasi ${attrs.breathability_preference === 'high' ? 'tinggi' : 'standar'}`);
            }
            if (attrs.preferred_materials?.length) {
                setData(
                    'preferred_materials',
                    Array.from(new Set([...data.preferred_materials, ...attrs.preferred_materials])),
                );
                appliedLabels.push(`bahan disukai: ${attrs.preferred_materials.join(', ')}`);
            }
            if (attrs.avoided_materials?.length) {
                setData(
                    'avoided_materials',
                    Array.from(new Set([...data.avoided_materials, ...attrs.avoided_materials])),
                );
                appliedLabels.push(`bahan dihindari: ${attrs.avoided_materials.join(', ')}`);
            }
            if (attrs.preferred_colors?.length) {
                setData(
                    'preferred_colors',
                    Array.from(new Set([...data.preferred_colors, ...attrs.preferred_colors])),
                );
                appliedLabels.push(`warna: ${attrs.preferred_colors.join(', ')}`);
            }

            const status = parsed.interpretation_status ?? (appliedLabels.length > 0 ? 'clear' : 'unrecognized');
            if (appliedLabels.length > 0 && status !== 'unrecognized') {
                setData('notes', data.notes ? `${data.notes}; ${text}` : text);
            }

            setInterpretFeedback({
                status,
                message:
                    parsed.confirmation_message ??
                    (appliedLabels.length > 0
                        ? 'Preferensi terdeteksi. Silakan periksa dan konfirmasi sebelum menyimpan.'
                        : 'Sistem belum mengenali preferensi spesifik dari teks tersebut. Silakan pilih langsung di kartu.'),
                appliedLabels,
                ambiguousSegments: parsed.ambiguous_segments ?? [],
                unknownSegments: parsed.unknown_segments ?? [],
            });
        } catch {
            setInterpretFeedback({
                status: 'error',
                message: 'Gagal menghubungi interpreter teks. Gunakan klik kartu langsung.',
                appliedLabels: [],
                ambiguousSegments: [],
                unknownSegments: [],
            });
        } finally {
            setIsInterpreting(false);
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/onboarding', {
            onSuccess: () => {
                router.flushAll();
            },
        });
    };

    const progressPercent = Math.round((step / TOTAL_STEPS) * 100);

    return (
        <div className="min-h-screen bg-background text-foreground">
            <Head title="Kuis Profil — SkinFit" />

            <header className="border-b border-border/60 bg-card/70 backdrop-blur-xs">
                <div className="mx-auto flex w-full max-w-3xl items-center justify-between px-4 py-3.5 sm:px-6">
                    <div className="flex items-center">
                        <AppLogo />
                    </div>
                    {hasComfortProfile && (
                        <Link
                            href="/dashboard"
                            className="text-xs font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        >
                            Kembali ke Dashboard
                        </Link>
                    )}
                </div>
            </header>

            <main className="mx-auto w-full max-w-3xl px-4 py-8 sm:px-6 sm:py-10">
                <form onSubmit={handleSubmit} className="space-y-6">
                {/* Header & Progress */}
                <div className="space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="inline-flex items-center gap-1.5 text-xs font-semibold text-primary">
                            <Gamepad2 className="h-4 w-4" />
                            Kuis Profil SkinFit
                        </span>
                        <span className="text-xs font-medium text-muted-foreground">
                            Langkah {step} dari {TOTAL_STEPS}
                        </span>
                    </div>

                    <div className="h-2.5 w-full overflow-hidden rounded-full bg-muted">
                        <div
                            className="h-full rounded-full bg-primary transition-all duration-300"
                            style={{ width: `${progressPercent}%` }}
                        />
                    </div>

                    <div>
                        <h1 className="font-editorial-serif text-3xl font-semibold tracking-tight text-foreground">
                            {hasComfortProfile ? 'Perbarui Profil Kenyamananmu' : 'Kenali Kenyamanan Berpakaianmu'}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Klik jawaban yang paling sesuai kebiasaanmu. Bisa diubah lagi kapan saja.
                        </p>
                    </div>
                </div>

                <AnimatePresence mode="wait" custom={stepDirection} initial={false}>
                    <motion.div
                        key={`quest-step-${step}`}
                        custom={stepDirection}
                        initial={
                            shouldReduceMotion
                                ? { opacity: 0 }
                                : { opacity: 0, x: stepDirection * 18 }
                        }
                        animate={{ opacity: 1, x: 0 }}
                        exit={
                            shouldReduceMotion
                                ? { opacity: 0 }
                                : { opacity: 0, x: stepDirection * -18 }
                        }
                        transition={{
                            duration: shouldReduceMotion ? 0.05 : 0.22,
                            ease: [0.22, 1, 0.36, 1],
                        }}
                    >
                {/* STEP 1 */}
                {step === 1 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">1. Sensitivitas Panas & Sirkulasi Udara</CardTitle>
                            <CardDescription>
                                Bantu sistem menentukan tingkat kesejukan bahan yang paling pas untukmu.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="space-y-2.5">
                                <p className="text-sm font-medium text-foreground">
                                    Kamu gampang merasa gerah atau tidak nyaman saat cuaca panas / lembap?
                                </p>
                                <div className="grid grid-cols-2 gap-3">
                                    <motion.button
                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                        type="button"
                                        onClick={() => toggleTrigger('heat_sensitive', true)}
                                        className={`rounded-xl border p-4 text-left transition-all ${
                                            data.trigger_preferences.includes('heat_sensitive')
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted/40'
                                        }`}
                                    >
                                        <span className="block font-semibold text-foreground">Ya, Gampang Gerah</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">Prioritaskan bahan ringan & tidak pengap</span>
                                    </motion.button>
                                    <motion.button
                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                        type="button"
                                        onClick={() => toggleTrigger('heat_sensitive', false)}
                                        className={`rounded-xl border p-4 text-left transition-all ${
                                            !data.trigger_preferences.includes('heat_sensitive')
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted/40'
                                        }`}
                                    >
                                        <span className="block font-semibold text-foreground">Tidak Terlalu</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">Cukup fleksibel di cuaca hangat</span>
                                    </motion.button>
                                </div>
                            </div>

                            <div className="space-y-2.5 border-t pt-4">
                                <p className="text-sm font-medium text-foreground">
                                    Saat memilih baju harian, bahan yang adem & bersirkulasi tinggi wajib buatmu?
                                </p>
                                <div className="grid grid-cols-2 gap-3">
                                    <motion.button
                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                        type="button"
                                        onClick={() => setData('breathability_preference', 'high')}
                                        className={`rounded-xl border p-4 text-left transition-all ${
                                            data.breathability_preference === 'high'
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted/40'
                                        }`}
                                    >
                                        <span className="block font-semibold text-foreground">Ya, Wajib Adem</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">Cari breathability tinggi</span>
                                    </motion.button>
                                    <motion.button
                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                        type="button"
                                        onClick={() => setData('breathability_preference', 'standard')}
                                        className={`rounded-xl border p-4 text-left transition-all ${
                                            data.breathability_preference === 'standard'
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted/40'
                                        }`}
                                    >
                                        <span className="block font-semibold text-foreground">Standar Saja</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">Semua sirkulasi wajar oke</span>
                                    </motion.button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* STEP 2 */}
                {step === 2 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">2. Sensitivitas Tekstur & Gesekan</CardTitle>
                            <CardDescription>
                                Beberapa serat kain bisa terasa gatal atau menggesek kulit saat beraktivitas.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="space-y-2.5">
                                <p className="text-sm font-medium text-foreground">
                                    Apakah kain agak kasar atau berbulu (seperti wol rajut) sering terasa gatal di kulitmu?
                                </p>
                                <div className="grid grid-cols-2 gap-3">
                                    <motion.button
                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                        type="button"
                                        onClick={() => toggleTrigger('rough_texture', true)}
                                        className={`rounded-xl border p-4 text-left transition-all ${
                                            data.trigger_preferences.includes('rough_texture')
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted/40'
                                        }`}
                                    >
                                        <span className="block font-semibold">Ya, Hindari Yang Kasar</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">Utamakan serat lembut</span>
                                    </motion.button>
                                    <motion.button
                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                        type="button"
                                        onClick={() => toggleTrigger('rough_texture', false)}
                                        className={`rounded-xl border p-4 text-left transition-all ${
                                            !data.trigger_preferences.includes('rough_texture')
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted/40'
                                        }`}
                                    >
                                        <span className="block font-semibold">Aman Saja</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">Tidak terlalu sensitif tekstur</span>
                                    </motion.button>
                                </div>
                            </div>

                            <div className="space-y-2.5 border-t pt-4">
                                <p className="text-sm font-medium text-foreground">
                                    Kulitmu sering kurang nyaman kalau pakaian terlalu menempel atau bergesekan saat bergerak?
                                </p>
                                <div className="grid grid-cols-2 gap-3">
                                    <motion.button
                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                        type="button"
                                        onClick={() => {
                                            toggleTrigger('friction_sensitive', true);
                                            if (!data.fit_preferences.includes('minimal_seams')) {
                                                setData('fit_preferences', [...data.fit_preferences, 'minimal_seams']);
                                            }
                                        }}
                                        className={`rounded-xl border p-4 text-left transition-all ${
                                            data.trigger_preferences.includes('friction_sensitive')
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted/40'
                                        }`}
                                    >
                                        <span className="block font-semibold">Ya, Sensitif Gesekan</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">Kurangi keliman ketat & friksi</span>
                                    </motion.button>
                                    <motion.button
                                        whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                        type="button"
                                        onClick={() => toggleTrigger('friction_sensitive', false)}
                                        className={`rounded-xl border p-4 text-left transition-all ${
                                            !data.trigger_preferences.includes('friction_sensitive')
                                                ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                : 'border-border hover:bg-muted/40'
                                        }`}
                                    >
                                        <span className="block font-semibold">Tidak Masalah</span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">Nyaman dengan gesekan normal</span>
                                    </motion.button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* STEP 3 */}
                {step === 3 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">3. Kekakuan & Bobot Kain</CardTitle>
                            <CardDescription>
                                Pilih pemicu tambahan jika kamu kurang suka bahan kaku atau terlalu berat (boleh pilih keduanya atau tidak sama sekali).
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <motion.button
                                    whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                    type="button"
                                    onClick={() =>
                                        toggleTrigger('stiff_fabric', !data.trigger_preferences.includes('stiff_fabric'))
                                    }
                                    className={`rounded-xl border p-4 text-left transition-all ${
                                        data.trigger_preferences.includes('stiff_fabric')
                                            ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                            : 'border-border hover:bg-muted/40'
                                    }`}
                                >
                                    <span className="block font-semibold">Ya, Hindari Bahan Kaku</span>
                                    <span className="mt-0.5 block text-xs text-muted-foreground">Seperti kanvas keras atau denim kaku</span>
                                </motion.button>
                                <motion.button
                                    whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                    type="button"
                                    onClick={() =>
                                        toggleTrigger('heavy_fabric', !data.trigger_preferences.includes('heavy_fabric'))
                                    }
                                    className={`rounded-xl border p-4 text-left transition-all ${
                                        data.trigger_preferences.includes('heavy_fabric')
                                            ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                            : 'border-border hover:bg-muted/40'
                                    }`}
                                >
                                    <span className="block font-semibold">Ya, Hindari Bahan Berat</span>
                                    <span className="mt-0.5 block text-xs text-muted-foreground">Seperti jaket tebal yang membebani bahu</span>
                                </motion.button>
                            </div>
                            <Button
                                type="button"
                                variant={
                                    !data.trigger_preferences.includes('stiff_fabric') &&
                                    !data.trigger_preferences.includes('heavy_fabric')
                                        ? 'secondary'
                                        : 'ghost'
                                }
                                size="sm"
                                onClick={() =>
                                    setData(
                                        'trigger_preferences',
                                        data.trigger_preferences.filter(
                                            (t) => t !== 'stiff_fabric' && t !== 'heavy_fabric',
                                        ),
                                    )
                                }
                            >
                                Tidak masalah dengan bahan kaku maupun berat
                            </Button>
                        </CardContent>
                    </Card>
                )}

                {/* STEP 4 */}
                {step === 4 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">4. Potongan Favorit & Pantangan Wajib</CardTitle>
                            <CardDescription>
                                Tap potongan pakaian yang membuatmu paling betah, lalu tandai potongan yang wajib diblokir sistem.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="space-y-2">
                                <p className="text-sm font-medium text-foreground">Potongan yang disukai (boleh lebih dari 1):</p>
                                <div className="grid gap-2.5 sm:grid-cols-2">
                                    {FIT_OPTIONS.map((opt) => {
                                        const active = data.fit_preferences.includes(opt.id);
                                        return (
                                            <motion.button
                                                whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                                key={opt.id}
                                                type="button"
                                                onClick={() => toggleArrayItem('fit_preferences', opt.id)}
                                                className={`flex items-start justify-between rounded-xl border p-3.5 text-left transition-all ${
                                                    active
                                                        ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                        : 'border-border hover:bg-muted/40'
                                                }`}
                                            >
                                                <div>
                                                    <span className="block text-sm font-semibold">{opt.label}</span>
                                                    <span className="block text-xs text-muted-foreground">{opt.hint}</span>
                                                </div>
                                                {active && <Check className="mt-0.5 h-4 w-4 shrink-0 text-primary" />}
                                            </motion.button>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="space-y-2 border-t pt-4">
                                <p className="text-sm font-medium text-foreground">
                                    Ada potongan yang PASTI wajib dihindari (hard filter)?
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {[
                                        { id: 'fitted', label: 'Jangan Yang Ketat (Fitted)' },
                                        { id: 'loose', label: 'Jangan Terlalu Longgar' },
                                        { id: 'regular', label: 'Hindari Potongan Reguler' },
                                    ].map((item) => {
                                        const active = data.avoided_fits.includes(item.id);
                                        return (
                                            <button
                                                key={item.id}
                                                type="button"
                                                onClick={() => toggleArrayItem('avoided_fits', item.id)}
                                                className={`rounded-full border px-3.5 py-2 text-xs font-medium transition-all ${
                                                    active
                                                        ? 'border-destructive bg-destructive/10 text-destructive ring-1 ring-destructive'
                                                        : 'border-border hover:bg-muted/50'
                                                }`}
                                            >
                                                {item.label}
                                            </button>
                                        );
                                    })}
                                    <button
                                        type="button"
                                        onClick={() => setData('avoided_fits', [])}
                                        className={`rounded-full border px-3.5 py-2 text-xs font-medium transition-all ${
                                            data.avoided_fits.length === 0
                                                ? 'border-primary bg-primary/10 text-primary'
                                                : 'border-border text-muted-foreground hover:bg-muted/50'
                                        }`}
                                    >
                                        Tidak Ada Pantangan Potongan
                                    </button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* STEP 5 */}
                {step === 5 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">5. Bahan Favorit & Bahan Pantangan</CardTitle>
                            <CardDescription>
                                Bahan yang ditandai dihindari menjadi syarat keras (hard filter) yang tidak akan dilanggar sistem.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="space-y-2">
                                <p className="text-sm font-medium text-foreground">Bahan yang sering terasa nyaman (opsional):</p>
                                <div className="flex flex-wrap gap-2">
                                    {PREFERRED_MATERIAL_OPTIONS.map((mat) => {
                                        const active = data.preferred_materials.includes(mat.value);
                                        return (
                                            <motion.button
                                                whileTap={shouldReduceMotion ? undefined : { scale: 0.97 }}
                                                key={mat.value}
                                                type="button"
                                                onClick={() => toggleArrayItem('preferred_materials', mat.value)}
                                                className={`rounded-full border px-3.5 py-2 text-xs font-medium transition-all ${
                                                    active
                                                        ? 'border-emerald-600 bg-emerald-50 text-emerald-800 ring-1 ring-emerald-600 dark:bg-emerald-950/40 dark:text-emerald-300'
                                                        : 'border-border hover:bg-muted/50'
                                                }`}
                                            >
                                                {active ? `✓ ${mat.label}` : mat.label}
                                            </motion.button>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="space-y-2 border-t pt-4">
                                <p className="text-sm font-medium text-foreground">Bahan yang WAJIB dihindari (hard filter):</p>
                                <div className="flex flex-wrap gap-2">
                                    {AVOIDED_MATERIAL_OPTIONS.map((mat) => {
                                        const active = data.avoided_materials.includes(mat.value);
                                        return (
                                            <motion.button
                                                whileTap={shouldReduceMotion ? undefined : { scale: 0.97 }}
                                                key={mat.value}
                                                type="button"
                                                onClick={() => toggleArrayItem('avoided_materials', mat.value)}
                                                className={`rounded-full border px-3.5 py-2 text-xs font-medium transition-all ${
                                                    active
                                                        ? 'border-destructive bg-destructive/10 text-destructive ring-1 ring-destructive'
                                                        : 'border-border hover:bg-muted/50'
                                                }`}
                                            >
                                                {active ? `✕ Hindari ${mat.label}` : mat.label}
                                            </motion.button>
                                        );
                                    })}
                                    <button
                                        type="button"
                                        onClick={() => setData('avoided_materials', [])}
                                        className={`rounded-full border px-3.5 py-2 text-xs font-medium transition-all ${
                                            data.avoided_materials.length === 0
                                                ? 'border-primary bg-primary/10 text-primary'
                                                : 'border-border text-muted-foreground hover:bg-muted/50'
                                        }`}
                                    >
                                        Tidak Ada Pantangan Bahan
                                    </button>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* STEP 6 */}
                {step === 6 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">6. Warna Favorit &amp; Catatan Opsional</CardTitle>
                            <CardDescription>
                                Bagian ini opsional. Pilih warna yang sering kamu pakai atau lewati untuk melihat semua pilihan.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-5">
                            <div className="space-y-2">
                                <p className="text-sm font-medium text-foreground">Warna yang sering kamu pilih:</p>
                                <div className="flex flex-wrap gap-2">
                                    {COLOR_OPTIONS.map((color) => {
                                        const active = data.preferred_colors.includes(color.value);
                                        return (
                                            <motion.button
                                                whileTap={shouldReduceMotion ? undefined : { scale: 0.96 }}
                                                key={color.value}
                                                type="button"
                                                onClick={() => toggleArrayItem('preferred_colors', color.value)}
                                                className={`inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium transition-all ${
                                                    active
                                                        ? 'border-primary bg-primary/10 text-primary ring-1 ring-primary'
                                                        : 'border-border hover:bg-muted/50'
                                                }`}
                                            >
                                                <span className={`h-3 w-3 rounded-full ${color.swatch}`} />
                                                {color.label}
                                            </motion.button>
                                        );
                                    })}
                                </div>
                            </div>

                            <div className="space-y-2 border-t pt-4">
                                <p className="text-sm font-medium text-foreground">
                                    Catatan singkat (opsional):
                                </p>
                                <div className="flex flex-col gap-2 sm:flex-row">
                                    <Input
                                        value={quickText}
                                        onChange={(e) => setQuickText(e.target.value)}
                                        placeholder="Contoh: nggak suka gerah, jangan ketat, hindari wol..."
                                    />
                                    <Button
                                        type="button"
                                        variant="secondary"
                                        onClick={handleInterpretQuickText}
                                        disabled={isInterpreting || !quickText.trim()}
                                    >
                                        {isInterpreting ? (
                                            <Loader2 className="mr-1.5 h-4 w-4 animate-spin" />
                                        ) : (
                                            <Sparkles className="mr-1.5 h-4 w-4" />
                                        )}
                                        Terapkan Otomatis
                                    </Button>
                                </div>
                                <AnimatePresence initial={false}>
                                    {interpretFeedback && (
                                        <motion.div
                                            key={`${interpretFeedback.status}-${interpretFeedback.message}`}
                                            initial={shouldReduceMotion ? false : { opacity: 0, y: -4 }}
                                            animate={{ opacity: 1, y: 0 }}
                                            exit={{ opacity: 0, y: -4 }}
                                            transition={{ duration: shouldReduceMotion ? 0.05 : 0.2 }}
                                            role="status"
                                            className={`space-y-1.5 rounded-xl border p-3 text-xs ${
                                                interpretFeedback.status === 'clear'
                                                    ? 'border-emerald-200 bg-emerald-50/70 text-emerald-900 dark:border-emerald-800 dark:bg-emerald-950/30 dark:text-emerald-200'
                                                    : interpretFeedback.status === 'needs_confirmation'
                                                      ? 'border-amber-200 bg-amber-50/70 text-amber-900 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200'
                                                      : 'border-border bg-muted/40 text-muted-foreground'
                                            }`}
                                        >
                                            <p className="font-medium">{interpretFeedback.message}</p>
                                            {interpretFeedback.appliedLabels.length > 0 && (
                                                <p>
                                                    Diterapkan ke kartu untuk dikonfirmasi:{' '}
                                                    <strong>{interpretFeedback.appliedLabels.join(' · ')}</strong>
                                                </p>
                                            )}
                                            {interpretFeedback.ambiguousSegments.length > 0 && (
                                                <p>
                                                    Perlu konfirmasi manual:{' '}
                                                    {interpretFeedback.ambiguousSegments.join('; ')}
                                                </p>
                                            )}
                                            {interpretFeedback.unknownSegments.length > 0 && (
                                                <p>
                                                    Belum terdeteksi otomatis:{' '}
                                                    {interpretFeedback.unknownSegments.join('; ')}
                                                </p>
                                            )}
                                        </motion.div>
                                    )}
                                </AnimatePresence>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* STEP 7 */}
                {step === 7 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <CloudSun className="h-5 w-5 text-primary" />
                                7. Lokasi Utama untuk Cuaca Real-Time BMKG
                            </CardTitle>
                            <CardDescription>
                                Wilayah pilihanmu akan otomatis digunakan saat membuka Perencana Busana untuk mengambil cuaca real-time BMKG (tetap bisa kamu ganti kapan saja saat bepergian).
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <Input
                                value={regionQuery}
                                onChange={(e) => setRegionQuery(e.target.value)}
                                placeholder="Cari kota atau provinsi (contoh: Jakarta, Bandung, Semarang, Surabaya)..."
                            />

                            <div className="grid max-h-64 gap-2 overflow-y-auto pr-1 sm:grid-cols-2">
                                {filteredRegions.map((reg) => {
                                    const active = data.default_region_code === reg.adm4_code;
                                    return (
                                        <motion.button
                                            whileTap={shouldReduceMotion ? undefined : { scale: 0.985 }}
                                            key={reg.adm4_code}
                                            type="button"
                                            onClick={() => setData('default_region_code', reg.adm4_code)}
                                            className={`rounded-xl border p-3 text-left transition-all ${
                                                active
                                                    ? 'border-primary bg-primary/10 ring-1 ring-primary'
                                                    : 'border-border hover:bg-muted/40'
                                            }`}
                                        >
                                            <span className="block text-sm font-semibold text-foreground">
                                                {reg.city_name}
                                            </span>
                                            <span className="block text-xs text-muted-foreground">
                                                {reg.province_name}
                                            </span>
                                        </motion.button>
                                    );
                                })}
                            </div>
                            {errors.default_region_code && (
                                <p className="text-xs text-destructive">{errors.default_region_code}</p>
                            )}
                        </CardContent>
                    </Card>
                )}
                    </motion.div>
                </AnimatePresence>

                {/* Navigation Bar */}
                <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                    <div className="flex items-center gap-2">
                        {step > 1 ? (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setStepDirection(-1);
                                    setStep((s) => Math.max(1, s - 1));
                                }}
                            >
                                <ArrowLeft className="mr-1.5 h-4 w-4" />
                                Kembali
                            </Button>
                        ) : (
                            <Link href="/dashboard">
                                <Button type="button" variant="ghost">
                                    Ke Dashboard
                                </Button>
                            </Link>
                        )}
                    </div>

                    <div className="flex items-center gap-2">
                        {step < TOTAL_STEPS ? (
                            <>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={() => {
                                        setStepDirection(1);
                                        setStep((s) => Math.min(TOTAL_STEPS, s + 1));
                                    }}
                                >
                                    Lewati
                                </Button>
                                <Button
                                    type="button"
                                    onClick={() => {
                                        setStepDirection(1);
                                        setStep((s) => Math.min(TOTAL_STEPS, s + 1));
                                    }}
                                >
                                    Lanjut
                                    <ArrowRight className="ml-1.5 h-4 w-4" />
                                </Button>
                            </>
                        ) : (
                            <MorphButton
                                type="submit"
                                status={processing ? 'loading' : 'idle'}
                                loadingLabel="Menyimpan Profil..."
                                disabled={processing}
                            >
                                <Sparkles className="h-4 w-4" />
                                <span>Selesai &amp; Buka Perencana Busana</span>
                            </MorphButton>
                        )}
                    </div>
                </div>

                <p className="text-xs text-muted-foreground">
                    Jawabanmu dipakai SkinFit untuk menyaring bahan dan menampilkan cuaca kota pilihanmu.
                </p>
                </form>
            </main>
        </div>
    );
}
