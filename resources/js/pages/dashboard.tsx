import { Head, Link, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AppLayout from '@/layouts/app-layout';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    ArrowRight,
    X,
    CloudSun,
    MapPin,
    CalendarCheck2,
    Gamepad2,
    CheckCircle2,
    Info,
} from 'lucide-react';
import type { Auth } from '@/types';
import type { Region } from '@/types/skin-aware';

type ProfileSummary = {
    trigger_preferences: string[];
    fit_preferences: string[];
    breathability_preference?: string | null;
    default_region_code?: string | null;
};

type DashboardWeatherPayload = {
    weather?: {
        temperature?: number | null;
        humidity?: number | null;
        weather_desc?: string | null;
        wind_speed?: number | null;
    };
};

type DashboardProps = {
    hasComfortProfile?: boolean;
    profileSummary?: ProfileSummary | null;
    defaultRegion?: Region | null;
};

const TRIGGER_LABELS: Record<string, string> = {
    heat_sensitive: 'Mudah merasa gerah',
    rough_texture: 'Hindari tekstur kasar',
    friction_sensitive: 'Sensitif gesekan',
    stiff_fabric: 'Hindari bahan kaku',
    heavy_fabric: 'Hindari bahan berat',
    other: 'Preferensi khusus',
};

const FIT_LABELS: Record<string, string> = {
    loose: 'Potongan: Longgar & Santai',
    regular: 'Potongan: Reguler',
    breathable_cut: 'Potongan: Sirkulasi Baik',
    minimal_seams: 'Jahitan Minimal',
};

const ACTIVITY_CHIPS = [
    { id: 'casual_outdoor', label: 'Kasual' },
    { id: 'campus_work', label: 'Kerja / Kampus' },
    { id: 'indoor_ac', label: 'Ruangan AC' },
    { id: 'light_exercise', label: 'Olahraga' },
    { id: 'formal', label: 'Formal' },
];

const CURATED_INSPIRATIONS = [
    {
        id: 'linen',
        title: 'Set Kemeja Linen',
        subtitle: 'Kemeja Linen Alami · Celana Katun Longgar',
        reason: 'Tenunan linen cepat melepas panas saat udara lembap, sementara potongannya yang longgar terasa lega di kulit.',
        image: '/images/rec-linen.webp',
        status: 'Adem & Ringan',
        isPartial: false,
    },
    {
        id: 'tencel',
        title: 'Atasan Rajut Tencel',
        subtitle: 'Atasan Tencel Lyocell · Celana Lebar Katun',
        reason: 'Permukaan kainnya licin dan lembut, lebih nyaman dipakai seharian di ruangan ber-AC.',
        image: '/images/rec-tencel.webp',
        status: 'Cocok untuk AC',
        isPartial: true,
    },
];

export default function Dashboard({
    hasComfortProfile = false,
    profileSummary = null,
    defaultRegion = null,
}: DashboardProps) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const firstName = auth.user?.name?.split(' ')[0] ?? 'Pengguna';

    const DISMISS_KEY = 'skinfit_onboarding_dismissed';
    const [onboardingDismissed, setOnboardingDismissed] = useState(true);
    const [selectedActivity, setSelectedActivity] = useState('campus_work');
    const [weatherData, setWeatherData] = useState<DashboardWeatherPayload['weather'] | null>(null);

    useEffect(() => {
        const dismissed = localStorage.getItem(DISMISS_KEY) === '1';
        setOnboardingDismissed(dismissed || hasComfortProfile);
    }, [hasComfortProfile]);

    useEffect(() => {
        const code = defaultRegion?.adm4_code;
        if (!code) return;

        let cancelled = false;
        fetch(`/internal/weather/${encodeURIComponent(code)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((res) => (res.ok ? res.json() : null))
            .then((json: DashboardWeatherPayload | null) => {
                if (!cancelled && json?.weather) {
                    setWeatherData(json.weather);
                }
            })
            .catch(() => {});

        return () => {
            cancelled = true;
        };
    }, [defaultRegion?.adm4_code]);

    const dismissOnboarding = () => {
        localStorage.setItem(DISMISS_KEY, '1');
        setOnboardingDismissed(true);
    };

    const greeting = (() => {
        const hour = new Date().getHours();
        if (hour < 11) return `Selamat pagi, ${firstName}.`;
        if (hour < 15) return `Selamat siang, ${firstName}.`;
        if (hour < 18) return `Selamat sore, ${firstName}.`;
        return `Selamat malam, ${firstName}.`;
    })();

    const activeTags = [
        ...(profileSummary?.trigger_preferences ?? []).map((t) => TRIGGER_LABELS[t] ?? t),
        ...(profileSummary?.fit_preferences ?? []).slice(0, 1).map((f) => FIT_LABELS[f] ?? f),
    ].slice(0, 4);

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Dashboard',
                    href: '/dashboard',
                },
            ]}
        >
            <Head title="Dashboard — SkinFit" />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                {/* Hero Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="font-editorial-serif text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                            {greeting}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Pilih aktivitasmu, SkinFit sesuaikan bahannya dengan cuaca hari ini.
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2.5">
                        <Link href="/onboarding">
                            <Button variant="outline" size="sm" className="rounded-xl bg-card">
                                <Gamepad2 className="mr-1.5 h-4 w-4" />
                                {hasComfortProfile ? 'Perbarui Profil' : 'Kuis Profil Cepat'}
                            </Button>
                        </Link>
                        <Link href={`/planner/v2?activity=${selectedActivity}`}>
                            <Button size="sm" className="rounded-xl shadow-xs">
                                <CalendarCheck2 className="mr-1.5 h-4 w-4" />
                                Rencanakan Outfit
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* New User Onboarding Banner */}
                {!onboardingDismissed && (
                    <div className="flex flex-col gap-4 rounded-2xl border border-primary/20 bg-card p-5 shadow-xs sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-start gap-3">
                            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-secondary text-secondary-foreground">
                                <Gamepad2 className="h-4 w-4" />
                            </div>
                            <div>
                                <p className="text-sm font-semibold text-foreground">
                                    Kenali bahan nyamanmu lewat Kuis Profil SkinFit
                                </p>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Cukup klik Ya/Tidak dalam 1 menit agar saran outfit langsung menyesuaikan sensitivitas dan lokasi cuacamu.
                                </p>
                            </div>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            <Link href="/onboarding">
                                <Button size="sm" className="w-full rounded-xl sm:w-auto">
                                    Mulai Sekarang <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
                                </Button>
                            </Link>
                            <button
                                type="button"
                                onClick={dismissOnboarding}
                                aria-label="Tutup panduan"
                                className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                )}

                {/* 2-Column Context Summary: BMKG Weather Card & Profil Kenyamananmu */}
                <div className="grid gap-5 md:grid-cols-12">
                    <Card className="rounded-2xl border border-border/90 bg-card shadow-xs md:col-span-6">
                        <CardContent className="flex h-full flex-col justify-between space-y-4 p-5">
                            <div className="flex items-start justify-between gap-3">
                                <div className="space-y-2">
                                    <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                        <MapPin className="h-3.5 w-3.5 shrink-0" />
                                        <span>
                                            Cuaca di lokasimu ·{' '}
                                            <strong className="text-foreground">
                                                {defaultRegion ? defaultRegion.city_name : 'Wilayah Default'}
                                            </strong>
                                        </span>
                                    </div>
                                    <div className="flex items-baseline gap-3">
                                        <span className="font-editorial-serif text-4xl font-semibold tracking-tight text-foreground">
                                            {weatherData?.temperature != null
                                                ? `${Math.round(weatherData.temperature)}°C`
                                                : '--°C'}
                                        </span>
                                        <span className="text-sm font-medium text-foreground">
                                            {weatherData?.weather_desc ?? 'Memuat cuaca lokal...'}
                                        </span>
                                    </div>
                                </div>
                                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-secondary text-secondary-foreground">
                                    <CloudSun className="h-5 w-5" />
                                </div>
                            </div>

                            <div className="grid grid-cols-3 gap-2 rounded-xl border border-border/60 bg-background/70 p-3 text-xs">
                                <div>
                                    <span className="block text-[11px] text-muted-foreground">Kelembapan</span>
                                    <span className="font-semibold text-foreground">
                                        {weatherData?.humidity != null ? `${weatherData.humidity}%` : '--'}
                                    </span>
                                </div>
                                <div>
                                    <span className="block text-[11px] text-muted-foreground">Angin</span>
                                    <span className="font-semibold text-foreground">
                                        {weatherData?.wind_speed != null ? `${weatherData.wind_speed} km/j` : '--'}
                                    </span>
                                </div>
                                <div>
                                    <span className="block text-[11px] text-muted-foreground">Provinsi</span>
                                    <span className="block truncate font-semibold text-foreground">
                                        {defaultRegion?.province_name ?? 'Jawa Tengah'}
                                    </span>
                                </div>
                            </div>

                            <div className="flex items-center justify-between text-[11px] text-muted-foreground">
                                <Link href="/onboarding" className="underline underline-offset-4 hover:text-foreground">
                                    Ganti kota default
                                </Link>
                                <span>Data cuaca BMKG</span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="rounded-2xl border border-border/90 bg-card shadow-xs md:col-span-6">
                        <CardContent className="flex h-full flex-col justify-between space-y-4 p-5">
                            <div className="space-y-3">
                                <div className="flex items-center justify-between gap-2">
                                    <h2 className="font-editorial-serif text-xl font-semibold text-foreground">
                                        Profil Kenyamananmu
                                    </h2>
                                    <Link
                                        href="/profile/comfort"
                                        className="text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                                    >
                                        Edit Detail
                                    </Link>
                                </div>

                                {activeTags.length > 0 ? (
                                    <div className="flex flex-wrap gap-1.5">
                                        {activeTags.map((tag) => (
                                            <Badge
                                                key={tag}
                                                variant="secondary"
                                                className="rounded-full px-3 py-1 text-[11px] font-medium"
                                            >
                                                {tag}
                                            </Badge>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-xs text-muted-foreground">
                                        Belum ada preferensi tersimpan. Mulai Kuis Profil Cepat agar saran SkinFit lebih pas.
                                    </p>
                                )}

                                <p className="text-xs leading-relaxed text-muted-foreground">
                                    {hasComfortProfile
                                        ? profileSummary?.breathability_preference === 'high'
                                            ? 'SkinFit memprioritaskan serat ringan bersirkulasi baik dan potongan yang lega di kulit.'
                                            : 'SkinFit menyesuaikan rekomendasi bahan dengan kenyamananmu serta cuaca setempat.'
                                        : 'Setelah terisi, bahan yang membuatmu tidak nyaman akan otomatis dilewati.'}
                                </p>
                            </div>

                            <div className="border-t border-border/60 pt-3">
                                <Link
                                    href="/materials"
                                    className="inline-flex items-center gap-1.5 text-xs font-semibold text-foreground hover:underline"
                                >
                                    <span>Jelajahi Panduan Bahan</span>
                                    <ArrowRight className="h-3.5 w-3.5" />
                                </Link>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Activity Selector */}
                <div className="space-y-2.5">
                    <h2 className="font-editorial-serif text-xl font-semibold text-foreground">
                        Apa aktivitasmu hari ini?
                    </h2>
                    <div className="flex flex-wrap items-center gap-2">
                        {ACTIVITY_CHIPS.map((act) => {
                            const active = selectedActivity === act.id;
                            return (
                                <button
                                    key={act.id}
                                    type="button"
                                    onClick={() => setSelectedActivity(act.id)}
                                    className={`rounded-full border px-4 py-1.5 text-xs font-medium transition-all ${
                                        active
                                            ? 'border-primary bg-primary text-primary-foreground shadow-2xs'
                                            : 'border-border bg-card text-foreground hover:bg-secondary'
                                    }`}
                                >
                                    {act.label}
                                </button>
                            );
                        })}
                        <Link
                            href={`/planner/v2?activity=${selectedActivity}`}
                            className="ml-1 inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                        >
                            <span>Cari outfit untuk aktivitas ini</span>
                            <ArrowRight className="h-3.5 w-3.5" />
                        </Link>
                    </div>
                </div>

                {/* 2 Clean Editorial Outfit Cards (matching Figma Dashboard Utama.png) */}
                <div className="space-y-3">
                    <div className="flex items-baseline justify-between gap-2">
                        <div>
                            <h2 className="font-editorial-serif text-xl font-semibold text-foreground">
                                Inspirasi Outfit Nyaman
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Contoh padu padan serat alami yang populer untuk iklim tropis.
                            </p>
                        </div>
                        <Link
                            href={`/planner/v2?activity=${selectedActivity}`}
                            className="text-xs font-semibold text-primary underline underline-offset-4 hover:opacity-80"
                        >
                            Buka Rencana Outfit
                        </Link>
                    </div>

                    <div className="grid gap-5 md:grid-cols-2">
                        {CURATED_INSPIRATIONS.map((item) => (
                            <Card key={item.id} className="overflow-hidden rounded-2xl border border-border/90 bg-card shadow-xs">
                                <div className="p-4 pb-0">
                                    <div className="aspect-[16/10] w-full overflow-hidden rounded-xl bg-muted">
                                        <img
                                            src={item.image}
                                            alt={item.title}
                                            className="h-full w-full object-cover"
                                            loading="lazy"
                                        />
                                    </div>
                                </div>
                                <CardContent className="space-y-3 p-5">
                                    <span
                                        className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-[11px] font-semibold ${
                                            item.isPartial
                                                ? 'border-[#EED8AE] bg-[#FDF5E6] text-[#7A5114] dark:border-amber-800/70 dark:bg-amber-950/50 dark:text-amber-300'
                                                : 'border-[#CBE5D4] bg-[#ECF6EF] text-[#1E5B3A] dark:border-emerald-800/70 dark:bg-emerald-950/50 dark:text-emerald-300'
                                        }`}
                                    >
                                        {item.isPartial ? (
                                            <Info className="h-3 w-3" />
                                        ) : (
                                            <CheckCircle2 className="h-3 w-3" />
                                        )}
                                        {item.status}
                                    </span>

                                    <div>
                                        <h3 className="font-editorial-serif text-xl font-semibold text-foreground">
                                            {item.title}
                                        </h3>
                                        <p className="mt-0.5 text-xs font-medium text-muted-foreground">
                                            {item.subtitle}
                                        </p>
                                    </div>

                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                        {item.reason}
                                    </p>

                                    <div className="flex gap-2.5 pt-1">
                                        <Link href="/materials" className="flex-1">
                                            <Button variant="outline" size="sm" className="w-full rounded-xl">
                                                Lihat Bahan
                                            </Button>
                                        </Link>
                                        <Link href={`/planner/v2?activity=${selectedActivity}`} className="flex-1">
                                            <Button size="sm" className="w-full rounded-xl">
                                                Coba di Rencana
                                            </Button>
                                        </Link>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                </div>

                <p className="text-xs text-muted-foreground">
                    SkinFit menyusun saran berpakaian untuk kenyamanan harian, bukan pengganti saran medis.
                </p>
            </div>
        </AppLayout>
    );
}
