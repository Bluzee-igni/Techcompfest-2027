import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ChevronDown,
    Clock,
    Compass,
    Gauge,
    GitCompare,
    Home,
    RefreshCw,
    ServerCrash,
    ShieldAlert,
    Wrench,
} from 'lucide-react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import type { LucideIcon } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BrandLockup } from '@/components/editorial/brand-lockup';
import { MorphButton, OdometerNumber } from '@/components/ux';
import { BRAND_CONFIG } from '@/config/brand';
import { useEditorialLightChrome } from '@/hooks/use-editorial-light-chrome';
import { cn } from '@/lib/utils';
import { dashboard, home } from '@/routes';

type ErrorPageProps = {
    status: number;
    message?: string | null;
    requestPath?: string;
    timestamp?: string;
    retryAfter?: number | null;
};

type ErrorCopy = {
    title: string;
    subtitle: string;
    description: string;
    icon: LucideIcon;
    badgeColor: string;
};

const ERROR_CONTENT_MAP: Record<number, ErrorCopy> = {
    403: {
        title: 'Akses Dibatasi',
        subtitle: 'Kamu tidak memiliki izin untuk melihat halaman ini.',
        description:
            'Halaman atau data yang diminta hanya dapat diakses oleh pemilik akun yang bersangkutan.',
        icon: ShieldAlert,
        badgeColor: 'border-[#EED8AE] bg-[#FDF5E6] text-[#7A5114]',
    },
    404: {
        title: 'Halaman Tidak Ditemukan',
        subtitle:
            'Tautan yang kamu tuju mungkin telah berpindah atau tidak tersedia.',
        description:
            'Pastikan alamat halaman sudah benar, atau kembali ke beranda untuk melanjutkan perencanaan busanamu.',
        icon: Compass,
        badgeColor: 'border-[#CFDBE8] bg-[#EEF3F8] text-[#244B73]',
    },
    409: {
        title: 'Konflik Perubahan Data',
        subtitle:
            'Data telah diperbarui di sesi lain sebelum perubahanmu tersimpan.',
        description:
            'Muat ulang halaman agar kamu melihat kondisi data paling baru sebelum menyimpan kembali.',
        icon: GitCompare,
        badgeColor: 'border-[#EED8AE] bg-[#FDF5E6] text-[#7A5114]',
    },
    419: {
        title: 'Sesi Halaman Kedaluwarsa',
        subtitle: 'Token keamanan halaman sudah melewati batas waktu.',
        description:
            'Segarkan halaman ini untuk mengambil sesi keamanan terbaru sebelum melanjutkan aktivitasmu.',
        icon: Clock,
        badgeColor: 'border-[#EED8AE] bg-[#FDF5E6] text-[#7A5114]',
    },
    429: {
        title: 'Terlalu Banyak Permintaan',
        subtitle:
            'Sistem sedang membatasi permintaan sementara demi menjaga stabilitas.',
        description:
            'Silakan tunggu sejenak hingga penghitung waktu selesai sebelum mencoba lagi.',
        icon: Gauge,
        badgeColor: 'border-[#F0C6C3] bg-[#FBECEB] text-[#8C2D28]',
    },
    500: {
        title: 'Gangguan Sementara di Server',
        subtitle:
            'Terjadi kendala internal yang tidak terduga pada sistem kami.',
        description:
            'Data preferensi dan profil kenyamananmu tetap aman. Coba beberapa saat lagi atau kembali ke beranda.',
        icon: ServerCrash,
        badgeColor: 'border-[#F0C6C3] bg-[#FBECEB] text-[#8C2D28]',
    },
    503: {
        title: 'Sistem Sedang Pemeliharaan',
        subtitle:
            'Kami sedang melakukan pembaruan singkat agar layanan semakin baik.',
        description:
            'Layanan akan segera kembali normal. Kamu dapat memeriksa ulang status halaman dalam beberapa saat.',
        icon: Wrench,
        badgeColor: 'border-[#CFDBE8] bg-[#EEF3F8] text-[#244B73]',
    },
};

export default function ErrorPage({
    status,
    message,
    requestPath,
    timestamp,
    retryAfter,
}: ErrorPageProps) {
    useEditorialLightChrome();
    const page = usePage();
    const authUser = (page.props as { auth?: { user?: unknown } })?.auth?.user;
    const isAuthenticated = Boolean(authUser);
    const shouldReduceMotion = useReducedMotion();

    const [detailsOpen, setDetailsOpen] = useState(false);
    const initialCooldown = status === 429 ? Math.max(1, retryAfter ?? 60) : 0;
    const [cooldownLeft, setCooldownLeft] = useState<number>(initialCooldown);

    useEffect(() => {
        setCooldownLeft(status === 429 ? Math.max(1, retryAfter ?? 60) : 0);
    }, [status, retryAfter]);

    useEffect(() => {
        if (status !== 429 || cooldownLeft <= 0) {
            return;
        }

        const timer = window.setInterval(() => {
            setCooldownLeft((prev) => (prev > 0 ? prev - 1 : 0));
        }, 1000);

        return () => window.clearInterval(timer);
    }, [status, cooldownLeft]);

    const content: ErrorCopy = ERROR_CONTENT_MAP[status] ?? {
        title: 'Terjadi Kendala',
        subtitle: 'Permintaan tidak dapat diproses saat ini.',
        description:
            'Silakan muat ulang halaman atau kembali ke halaman utama.',
        icon: AlertTriangle,
        badgeColor: 'border-[#CFDBE8] bg-[#EEF3F8] text-[#244B73]',
    };

    const Icon = content.icon;
    const currentPath =
        requestPath ??
        (typeof window !== 'undefined' ? window.location.pathname : '/');
    const eventTime = timestamp ?? new Date().toISOString();

    const handleHardReload = () => {
        if (typeof window !== 'undefined') {
            window.location.reload();
        }
    };

    const handleGoBack = () => {
        if (typeof window !== 'undefined') {
            if (window.history.length > 1) {
                window.history.back();
            } else {
                window.location.href = home().url;
            }
        }
    };

    return (
        <>
            <Head title={`${status} — ${content.title}`} />

            <div className="editorial-surface font-editorial-sans flex min-h-screen flex-col justify-between bg-[#F4F0E7] px-5 py-8 text-[#1B2436] antialiased sm:px-8">
                <header className="mx-auto flex w-full max-w-2xl items-center justify-between">
                    <BrandLockup compact />
                    <span className="rounded-full border border-[#E6E1D6] bg-white px-3.5 py-1 text-xs font-semibold text-[#5B6577] tabular-nums">
                        Status {status}
                    </span>
                </header>

                <main className="mx-auto my-10 w-full max-w-2xl">
                    <motion.section
                        initial={{ opacity: 0, y: shouldReduceMotion ? 0 : 14 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{
                            duration: shouldReduceMotion ? 0.05 : 0.35,
                            ease: [0.22, 1, 0.36, 1],
                        }}
                        className="editorial-card-elevation rounded-3xl border border-[#E6E1D6] bg-white p-7 sm:p-10"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-4">
                            <span
                                className={cn(
                                    'inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold',
                                    content.badgeColor,
                                )}
                            >
                                <Icon className="size-4" aria-hidden="true" />
                                Kode {status}
                            </span>

                            <span className="font-editorial-serif text-4xl font-semibold tracking-tight text-[#1B2436]/20 tabular-nums sm:text-5xl">
                                <OdometerNumber value={status} />
                            </span>
                        </div>

                        <h1 className="font-editorial-serif mt-6 text-3xl font-semibold tracking-tight text-[#1B2436] sm:text-4xl">
                            {content.title}
                        </h1>

                        <p className="mt-3 text-base leading-relaxed font-medium text-[#1B2436]">
                            {content.subtitle}
                        </p>

                        <p className="mt-2 text-sm leading-relaxed text-[#5B6577]">
                            {content.description}
                        </p>

                        {status === 429 && (
                            <div
                                role="status"
                                aria-live="polite"
                                className="mt-5 flex items-center justify-between rounded-2xl border border-[#F0C6C3] bg-[#FBECEB] px-4 py-3 text-sm text-[#8C2D28]"
                            >
                                <span className="font-medium">
                                    {cooldownLeft > 0
                                        ? 'Jeda pemulihan aktif:'
                                        : 'Jeda selesai, kamu dapat mencoba kembali.'}
                                </span>
                                <span className="font-semibold tabular-nums">
                                    {cooldownLeft > 0
                                        ? `${cooldownLeft} detik`
                                        : 'Siap'}
                                </span>
                            </div>
                        )}

                        <div className="mt-8 flex flex-col gap-3 sm:flex-row sm:flex-wrap">
                            {status === 403 && (
                                <Link
                                    href={
                                        isAuthenticated
                                            ? dashboard().url
                                            : home().url
                                    }
                                >
                                    <MorphButton className="w-full sm:w-auto">
                                        <Home
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            {isAuthenticated
                                                ? 'Kembali ke Dashboard'
                                                : 'Kembali ke Beranda'}
                                        </span>
                                    </MorphButton>
                                </Link>
                            )}

                            {status === 404 && (
                                <>
                                    <Link href={home().url}>
                                        <MorphButton className="w-full sm:w-auto">
                                            <Home
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            <span>Kembali ke Beranda</span>
                                        </MorphButton>
                                    </Link>
                                    <MorphButton
                                        variant="secondary"
                                        onClick={handleGoBack}
                                        className="w-full sm:w-auto"
                                    >
                                        <ArrowLeft
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            Kembali ke Halaman Sebelumnya
                                        </span>
                                    </MorphButton>
                                </>
                            )}

                            {status === 409 && (
                                <>
                                    <MorphButton
                                        onClick={handleHardReload}
                                        className="w-full sm:w-auto"
                                    >
                                        <RefreshCw
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Muat Ulang Data Terbaru</span>
                                    </MorphButton>
                                    <MorphButton
                                        variant="secondary"
                                        onClick={handleGoBack}
                                        className="w-full sm:w-auto"
                                    >
                                        <ArrowLeft
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Kembali</span>
                                    </MorphButton>
                                </>
                            )}

                            {status === 419 && (
                                <MorphButton
                                    onClick={handleHardReload}
                                    className="w-full sm:w-auto"
                                >
                                    <RefreshCw
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>Segarkan Halaman</span>
                                </MorphButton>
                            )}

                            {status === 429 && (
                                <>
                                    <MorphButton
                                        onClick={handleHardReload}
                                        disabled={cooldownLeft > 0}
                                        className="w-full sm:w-auto"
                                    >
                                        <RefreshCw
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>
                                            {cooldownLeft > 0
                                                ? `Coba Lagi (${cooldownLeft}d)`
                                                : 'Coba Lagi'}
                                        </span>
                                    </MorphButton>
                                    <Link href={home().url}>
                                        <MorphButton
                                            variant="secondary"
                                            className="w-full sm:w-auto"
                                        >
                                            <Home
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            <span>Kembali ke Beranda</span>
                                        </MorphButton>
                                    </Link>
                                </>
                            )}

                            {status === 500 && (
                                <>
                                    <MorphButton
                                        onClick={handleHardReload}
                                        className="w-full sm:w-auto"
                                    >
                                        <RefreshCw
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Coba Lagi</span>
                                    </MorphButton>
                                    <Link href={home().url}>
                                        <MorphButton
                                            variant="secondary"
                                            className="w-full sm:w-auto"
                                        >
                                            <Home
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                            <span>Kembali ke Beranda</span>
                                        </MorphButton>
                                    </Link>
                                </>
                            )}

                            {status === 503 && (
                                <MorphButton
                                    onClick={handleHardReload}
                                    className="w-full sm:w-auto"
                                >
                                    <RefreshCw
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>Periksa Status Ulang</span>
                                </MorphButton>
                            )}

                            {!(status in ERROR_CONTENT_MAP) && (
                                <Link href={home().url}>
                                    <MorphButton className="w-full sm:w-auto">
                                        <Home
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                        <span>Kembali ke Beranda</span>
                                    </MorphButton>
                                </Link>
                            )}
                        </div>

                        <div className="mt-8 border-t border-[#E6E1D6] pt-5">
                            <button
                                type="button"
                                aria-expanded={detailsOpen}
                                onClick={() => setDetailsOpen((prev) => !prev)}
                                className="inline-flex items-center gap-1.5 text-xs font-semibold text-[#5B6577] transition-colors hover:text-[#1B2436] focus-visible:ring-2 focus-visible:ring-[#1B2436] focus-visible:outline-none"
                            >
                                <span>
                                    {detailsOpen
                                        ? 'Sembunyikan detail teknis'
                                        : 'Lihat detail teknis'}
                                </span>
                                <ChevronDown
                                    className={cn(
                                        'size-3.5 transition-transform duration-200',
                                        detailsOpen && 'rotate-180',
                                    )}
                                    aria-hidden="true"
                                />
                            </button>

                            <AnimatePresence initial={false}>
                                {detailsOpen && (
                                    <motion.div
                                        initial={{ opacity: 0, height: 0 }}
                                        animate={{ opacity: 1, height: 'auto' }}
                                        exit={{ opacity: 0, height: 0 }}
                                        transition={{
                                            duration: shouldReduceMotion
                                                ? 0.05
                                                : 0.2,
                                            ease: 'easeOut',
                                        }}
                                        className="overflow-hidden"
                                    >
                                        <dl className="mt-3 grid grid-cols-1 gap-2 rounded-2xl border border-[#E6E1D6] bg-[#FFFEFA] p-4 text-xs sm:grid-cols-2">
                                            <div>
                                                <dt className="font-semibold text-[#1B2436]">
                                                    Kode HTTP
                                                </dt>
                                                <dd className="mt-0.5 font-mono text-[#5B6577] tabular-nums">
                                                    {status}
                                                </dd>
                                            </div>
                                            <div>
                                                <dt className="font-semibold text-[#1B2436]">
                                                    Jalur Permintaan
                                                </dt>
                                                <dd className="mt-0.5 truncate font-mono text-[#5B6577]">
                                                    {currentPath}
                                                </dd>
                                            </div>
                                            <div className="sm:col-span-2">
                                                <dt className="font-semibold text-[#1B2436]">
                                                    Waktu Kejadian
                                                </dt>
                                                <dd className="mt-0.5 font-mono text-[#5B6577] tabular-nums">
                                                    {eventTime}
                                                </dd>
                                            </div>
                                            {message && (
                                                <div className="sm:col-span-2">
                                                    <dt className="font-semibold text-[#1B2436]">
                                                        Keterangan
                                                    </dt>
                                                    <dd className="mt-0.5 text-[#5B6577]">
                                                        {message}
                                                    </dd>
                                                </div>
                                            )}
                                        </dl>
                                    </motion.div>
                                )}
                            </AnimatePresence>
                        </div>
                    </motion.section>
                </main>

                <footer className="mx-auto flex w-full max-w-2xl items-center justify-between text-xs text-[#5B6577]">
                    <span>{BRAND_CONFIG.fullName}</span>
                    <span>© {BRAND_CONFIG.copyrightYear}</span>
                </footer>
            </div>
        </>
    );
}
