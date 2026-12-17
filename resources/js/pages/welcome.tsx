import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    Brain,
    HeartHandshake,
    Menu,
    ShieldCheck,
    X,
} from 'lucide-react';
import { motion, useReducedMotion } from 'motion/react';
import { lazy, Suspense, useEffect, useRef, useState } from 'react';
import { BrandLockup } from '@/components/editorial/brand-lockup';
import { HeroVisualSlot } from '@/components/editorial/visual-slots';
import { ThemeToggle } from '@/components/theme-toggle';
import {
    MenuAimNav,
    MorphButton,
    ScrimOverlay,
    SkeletonBlock,
    type NavLinkItem,
} from '@/components/ux';
import { BRAND_CONFIG, resolveBrandName } from '@/config/brand';
import { useEditorialLightChrome } from '@/hooks/use-editorial-light-chrome';
import { scrollToPageTopFromAnchor } from '@/lib/editorial-scroll';
import { cn } from '@/lib/utils';
import { dashboard, login, register } from '@/routes';
import { SiteFooter } from '@/components/site-footer';

const RecommendationShowcase = lazy(
    () => import('@/components/editorial/recommendation-showcase'),
);

type WellbeingPillar = {
    step: string;
    aspect: string;
    metric: string;
    title: string;
    description: string;
    basis: string;
    basisUrl: string;
    icon: typeof Brain;
};

const WELLBEING_PILLARS: WellbeingPillar[] = [
    {
        step: '01',
        aspect: 'Psikologi Berpakaian',
        metric: '40 Studi · 3.789 Partisipan',
        title: 'Busana Memengaruhi Rasa Percaya Diri',
        description:
            'Pakaian yang pas dengan aktivitas membantu kamu melangkah lebih tenang, mantap, dan siap berinteraksi.',
        basis: 'Horton, Adam, & Galinsky (2023)',
        basisUrl: 'https://journals.sagepub.com/doi/full/10.1177/01461672231182478',
        icon: Brain,
    },
    {
        step: '02',
        aspect: 'Kenyamanan Fisik',
        metric: '3.050 Responden Dewasa',
        title: 'Bebas Distraksi Gerah & Gesekan',
        description:
            'Menyesuaikan karakter kain dengan profil kulit dan cuaca BMKG menjaga fokusmu sepanjang hari.',
        basis: 'Fawkes et al. (2021)',
        basisUrl: 'https://pubmed.ncbi.nlm.nih.gov/34526797/',
        icon: ShieldCheck,
    },
    {
        step: '03',
        aspect: 'Inklusif & Kendali Penuh',
        metric: '0 Standar Kecantikan Tunggal',
        title: 'Tanpa Tekanan Standar Penampilan',
        description:
            'Tidak ada peringkat penampilan atau label warna kulit ideal—setiap keputusan tetap berada di tanganmu.',
        basis: 'Prinsip SDG 3 & Do-No-Harm',
        basisUrl: 'https://sdgs.un.org/goals/goal3',
        icon: HeartHandshake,
    },
];

function ShowcaseSkeleton() {
    return (
        <section
            id="fitur"
            className="flex min-h-[85svh] scroll-mt-24 items-center border-t border-[#E6E1D6] bg-[#F4F0E8] py-24 lg:py-32 dark:border-[#273752] dark:bg-[#131D2E]"
        >
            <div className="mx-auto w-full max-w-[1440px] px-6 sm:px-10 lg:px-14 xl:px-20">
                <SkeletonBlock className="h-10 w-80 max-w-full" />
                <SkeletonBlock className="mt-4 h-5 w-96 max-w-full" />
                <div className="mt-12 grid grid-cols-1 gap-6 md:grid-cols-3 lg:gap-8">
                    <SkeletonBlock className="h-[460px] rounded-3xl" />
                    <SkeletonBlock className="h-[460px] rounded-3xl" />
                    <SkeletonBlock className="h-[460px] rounded-3xl" />
                </div>
            </div>
        </section>
    );
}

export default function Welcome() {
    useEditorialLightChrome();
    const page = usePage();
    const { auth, name } = page.props as {
        auth?: { user?: unknown };
        name?: unknown;
    };
    const isAuthenticated = Boolean(auth?.user);
    const brandName = resolveBrandName(name);
    const shouldReduceMotion = useReducedMotion();

    const [scrolled, setScrolled] = useState(false);
    const [activeSection, setActiveSection] = useState<string>('beranda');
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const navLockRef = useRef<{ id: string; until: number } | null>(null);

    const handleAnchorNavigate = (href: string) => {
        const targetId = href.replace(/^#/, '');
        if (targetId === 'beranda' || targetId === 'dampak' || targetId === 'fitur') {
            navLockRef.current = {
                id: targetId,
                until: Date.now() + (shouldReduceMotion ? 80 : 650),
            };
            setActiveSection(targetId);
        }
    };

    useEffect(() => {
        const HEADER_OFFSET = 84;
        let rafId: number | null = null;

        const resolveActiveSection = (): string => {
            const scrollY = window.scrollY;
            if (scrollY < 90) {
                return 'beranda';
            }

            const docHeight = document.documentElement.scrollHeight;
            if (scrollY + window.innerHeight >= docHeight - 24) {
                return 'fitur';
            }

            const anchorLine =
                scrollY + HEADER_OFFSET + Math.min(window.innerHeight * 0.28, 220);
            const sectionIds = ['beranda', 'dampak', 'fitur'] as const;
            let current: string = 'beranda';

            for (const id of sectionIds) {
                const el = document.getElementById(id);
                if (!el) continue;
                const topDoc = el.getBoundingClientRect().top + scrollY;
                if (topDoc <= anchorLine) {
                    current = id;
                }
            }

            return current;
        };

        const syncScrollState = () => {
            rafId = null;
            setScrolled(window.scrollY > 12);

            const lock = navLockRef.current;
            if (lock) {
                if (Date.now() < lock.until) {
                    return;
                }
                navLockRef.current = null;
            }

            setActiveSection(resolveActiveSection());
        };

        const scheduleSync = () => {
            if (rafId === null) {
                rafId = window.requestAnimationFrame(syncScrollState);
            }
        };

        const releaseNavLock = () => {
            navLockRef.current = null;
        };

        syncScrollState();
        window.addEventListener('scroll', scheduleSync, { passive: true });
        window.addEventListener('resize', scheduleSync, { passive: true });
        window.addEventListener('wheel', releaseNavLock, { passive: true });
        window.addEventListener('touchstart', releaseNavLock, { passive: true });

        return () => {
            if (rafId !== null) {
                window.cancelAnimationFrame(rafId);
            }
            window.removeEventListener('scroll', scheduleSync);
            window.removeEventListener('resize', scheduleSync);
            window.removeEventListener('wheel', releaseNavLock);
            window.removeEventListener('touchstart', releaseNavLock);
        };
    }, []);

    const navItems: NavLinkItem[] = [
        { id: 'beranda', label: 'Beranda', href: '#beranda' },
        { id: 'dampak', label: 'Mengapa SkinFit', href: '#dampak' },
        { id: 'fitur', label: 'Contoh Outfit', href: '#fitur' },
    ];

    const fadeUpVariants = {
        hidden: { opacity: 0, y: shouldReduceMotion ? 0 : 14 },
        visible: {
            opacity: 1,
            y: 0,
            transition: {
                duration: shouldReduceMotion ? 0.05 : 0.45,
                ease: [0.22, 1, 0.36, 1] as const,
            },
        },
    };

    const gridContainerVariants = {
        hidden: { opacity: 0 },
        visible: {
            opacity: 1,
            transition: {
                staggerChildren: shouldReduceMotion ? 0 : 0.08,
            },
        },
    };

    return (
        <>
            <Head
                title={`${brandName} — ${BRAND_CONFIG.subLabel} Ramah Kenyamanan Kulit`}
            />

            <div className="editorial-surface font-editorial-sans min-h-screen bg-white text-[#1C2940] antialiased dark:bg-[#0F1725] dark:text-[#EBF0F7]">
                <a
                    href="#main-content"
                    className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-4 focus:z-50 focus:rounded-xl focus:bg-[#1C2940] focus:px-4 focus:py-2.5 focus:text-sm focus:font-semibold focus:text-white focus:shadow-lg focus:outline-none"
                >
                    Lewati ke konten utama
                </a>

                <header
                    className={cn(
                        'sticky top-0 z-30 border-b border-[#E6E1D6] bg-white/95 backdrop-blur-md transition-shadow duration-300 dark:border-[#273752] dark:bg-[#0F1725]/95',
                        scrolled && 'editorial-nav-elevation',
                    )}
                >
                    <div className="mx-auto flex h-20 w-full max-w-[1440px] items-center justify-between px-6 sm:px-10 lg:px-14 xl:px-20">
                        <BrandLockup
                            href="#beranda"
                            useViewTransition={!mobileMenuOpen}
                            onClick={() => handleAnchorNavigate('#beranda')}
                        />

                        <div className="hidden items-center gap-6 md:flex">
                            <MenuAimNav
                                items={navItems}
                                activeId={activeSection}
                                onNavigate={handleAnchorNavigate}
                            />

                            <ThemeToggle />

                            {isAuthenticated ? (
                                <Link
                                    href={dashboard().url}
                                    prefetch="hover"
                                    viewTransition
                                >
                                    <MorphButton
                                        variant="secondary"
                                        className="min-h-11 px-5"
                                    >
                                        Dashboard
                                    </MorphButton>
                                </Link>
                            ) : (
                                <Link
                                    href={login().url}
                                    prefetch="hover"
                                    viewTransition
                                >
                                    <MorphButton
                                        variant="secondary"
                                        className="min-h-11 px-5"
                                    >
                                        Masuk
                                    </MorphButton>
                                </Link>
                            )}
                        </div>

                        <div className="flex items-center gap-2 md:hidden">
                            <ThemeToggle />
                            <button
                                type="button"
                                onClick={() => setMobileMenuOpen(true)}
                                aria-label="Buka menu navigasi"
                                aria-expanded={mobileMenuOpen}
                                className="inline-flex size-11 items-center justify-center rounded-xl border border-[#D8DEE6] text-[#1C2940] transition-colors hover:bg-[#F4F0E8] focus-visible:ring-2 focus-visible:ring-[#1C2940] focus-visible:outline-none dark:border-[#273752] dark:text-[#EBF0F7] dark:hover:bg-[#162133]"
                            >
                                <Menu className="size-5" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </header>

                <ScrimOverlay
                    open={mobileMenuOpen}
                    onClose={() => setMobileMenuOpen(false)}
                />
                {mobileMenuOpen && (
                    <aside
                        aria-label="Navigasi seluler"
                        className="editorial-float-elevation fixed top-0 right-0 z-50 flex h-full w-72 flex-col justify-between border-l border-[#E6E1D6] bg-white p-6 md:hidden dark:border-[#273752] dark:bg-[#0F1725]"
                    >
                        <div>
                            <div className="flex items-center justify-between border-b border-[#E6E1D6] pb-4 dark:border-[#273752]">
                                <BrandLockup
                                    compact
                                    useViewTransition={false}
                                    href="#beranda"
                                    onClick={() => {
                                        setActiveSection('beranda');
                                        setMobileMenuOpen(false);
                                    }}
                                />
                                <button
                                    type="button"
                                    onClick={() => setMobileMenuOpen(false)}
                                    aria-label="Tutup menu navigasi"
                                    className="inline-flex size-11 items-center justify-center rounded-xl text-[#5C6B80] hover:bg-[#F4F0E8] hover:text-[#1C2940] dark:text-[#9FB0C7] dark:hover:bg-[#162133] dark:hover:text-[#EBF0F7]"
                                >
                                    <X className="size-5" aria-hidden="true" />
                                </button>
                            </div>

                            <nav className="mt-6 flex flex-col gap-2">
                                <a
                                    href="#beranda"
                                    onClick={(event) => {
                                        scrollToPageTopFromAnchor(
                                            event,
                                            '#beranda',
                                            Boolean(shouldReduceMotion),
                                        );
                                        setActiveSection('beranda');
                                        setMobileMenuOpen(false);
                                    }}
                                    className={cn(
                                        'flex min-h-11 items-center rounded-xl px-3.5 py-2.5 text-sm font-medium hover:bg-[#F4F0E8] dark:hover:bg-[#162133]',
                                        activeSection === 'beranda'
                                            ? 'bg-[#F4F0E8] font-semibold text-[#1C2940] dark:bg-[#162133] dark:text-[#EBF0F7]'
                                            : 'text-[#5C6B80] dark:text-[#9FB0C7]',
                                    )}
                                >
                                    Beranda
                                </a>
                                <a
                                    href="#dampak"
                                    onClick={() => {
                                        handleAnchorNavigate('#dampak');
                                        setMobileMenuOpen(false);
                                    }}
                                    className={cn(
                                        'flex min-h-11 items-center rounded-xl px-3.5 py-2.5 text-sm font-medium hover:bg-[#F4F0E8] dark:hover:bg-[#162133]',
                                        activeSection === 'dampak'
                                            ? 'bg-[#F4F0E8] font-semibold text-[#1C2940] dark:bg-[#162133] dark:text-[#EBF0F7]'
                                            : 'text-[#5C6B80] dark:text-[#9FB0C7]',
                                    )}
                                >
                                    Mengapa SkinFit
                                </a>
                                <a
                                    href="#fitur"
                                    onClick={() => {
                                        handleAnchorNavigate('#fitur');
                                        setMobileMenuOpen(false);
                                    }}
                                    className={cn(
                                        'flex min-h-11 items-center rounded-xl px-3.5 py-2.5 text-sm font-medium hover:bg-[#F4F0E8] dark:hover:bg-[#162133]',
                                        activeSection === 'fitur'
                                            ? 'bg-[#F4F0E8] font-semibold text-[#1C2940] dark:bg-[#162133] dark:text-[#EBF0F7]'
                                            : 'text-[#5C6B80] dark:text-[#9FB0C7]',
                                    )}
                                >
                                    Contoh Outfit
                                </a>
                            </nav>
                        </div>

                        <div className="space-y-3 border-t border-[#E6E1D6] pt-4 dark:border-[#273752]">
                            {isAuthenticated ? (
                                <Link
                                    href={dashboard().url}
                                    prefetch="hover"
                                    viewTransition
                                    onClick={() => setMobileMenuOpen(false)}
                                    className="block"
                                >
                                    <MorphButton className="w-full">
                                        Dashboard
                                    </MorphButton>
                                </Link>
                            ) : (
                                <>
                                    <Link
                                        href={register().url}
                                        prefetch="hover"
                                        viewTransition
                                        onClick={() => setMobileMenuOpen(false)}
                                        className="block"
                                    >
                                        <MorphButton className="w-full">
                                            Mulai Sekarang
                                        </MorphButton>
                                    </Link>
                                    <Link
                                        href={login().url}
                                        prefetch="hover"
                                        viewTransition
                                        onClick={() => setMobileMenuOpen(false)}
                                        className="block"
                                    >
                                        <MorphButton
                                            variant="secondary"
                                            className="w-full"
                                        >
                                            Masuk
                                        </MorphButton>
                                    </Link>
                                </>
                            )}
                        </div>
                    </aside>
                )}

                <main id="main-content">
                    <section
                        id="beranda"
                        className="flex min-h-[calc(100svh-80px)] scroll-mt-20 flex-col justify-center bg-[#F4F0E8] py-8 lg:py-10 dark:bg-[#131D2E]"
                    >
                        <div className="mx-auto grid w-full max-w-[1440px] grid-cols-1 items-center gap-8 px-5 sm:px-10 lg:grid-cols-12 lg:gap-12 xl:px-20">
                            <motion.div
                                initial="hidden"
                                animate="visible"
                                variants={gridContainerVariants}
                                className="lg:col-span-5"
                            >
                                <motion.h1
                                    variants={fadeUpVariants}
                                    className="font-editorial-serif text-[clamp(2.35rem,4.1vw,4.35rem)] leading-[1.06] font-semibold tracking-[-0.02em] text-[#1C2940] dark:text-[#EBF0F7]"
                                >
                                    Nyaman Dipakai,
                                    <br />
                                    Yakin Melangkah.
                                </motion.h1>

                                <motion.p
                                    variants={fadeUpVariants}
                                    className="mt-4 max-w-lg text-sm leading-relaxed text-[#5C6B80] sm:text-base lg:text-lg dark:text-[#9FB0C7]"
                                >
                                    Asisten busana harian yang memadukan
                                    kenyamanan kulitmu, karakter kain, dan cuaca
                                    BMKG—agar kamu memilih baju lebih cepat dan
                                    melangkah tanpa ragu.
                                </motion.p>

                                <motion.div
                                    variants={fadeUpVariants}
                                    className="mt-4 flex flex-wrap gap-2"
                                >
                                    {[
                                        'Profil Kenyamanan',
                                        'Panduan & Pencocokan Bahan',
                                        'Prakiraan Cuaca BMKG',
                                        'Perencana Outfit + Alasan Jelas',
                                    ].map((pill) => (
                                        <span
                                            key={pill}
                                            className="rounded-full border border-[#D8DEE6] bg-white/85 px-3 py-1 text-xs font-medium text-[#1C2940] dark:border-[#273752] dark:bg-[#1B283D] dark:text-[#EBF0F7]"
                                        >
                                            {pill}
                                        </span>
                                    ))}
                                </motion.div>

                                <motion.div
                                    variants={fadeUpVariants}
                                    className="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center"
                                >
                                    <Link
                                        href={
                                            isAuthenticated
                                                ? dashboard().url
                                                : register().url
                                        }
                                        prefetch="hover"
                                        viewTransition
                                    >
                                        <MorphButton className="min-h-12 w-full px-7 text-[15px] sm:w-auto lg:min-h-[52px]">
                                            {isAuthenticated
                                                ? 'Buka Dashboard'
                                                : 'Mulai Sekarang'}
                                        </MorphButton>
                                    </Link>

                                    <a
                                        href="#dampak"
                                        onClick={() => handleAnchorNavigate('#dampak')}
                                    >
                                        <MorphButton
                                            variant="secondary"
                                            className="min-h-12 w-full px-7 text-[15px] sm:w-auto lg:min-h-[52px]"
                                        >
                                            Kenapa Ini Penting?
                                        </MorphButton>
                                    </a>
                                </motion.div>
                            </motion.div>

                            <motion.div
                                initial={{
                                    opacity: 0,
                                    y: shouldReduceMotion ? 0 : 16,
                                }}
                                animate={{ opacity: 1, y: 0 }}
                                transition={{
                                    duration: shouldReduceMotion ? 0.05 : 0.5,
                                    delay: shouldReduceMotion ? 0 : 0.1,
                                    ease: [0.22, 1, 0.36, 1],
                                }}
                                className="lg:col-span-7"
                            >
                                <HeroVisualSlot />
                            </motion.div>
                        </div>

                        <div
                            className={cn(
                                'mt-10 hidden justify-center transition-opacity duration-300 lg:flex',
                                scrolled
                                    ? 'pointer-events-none opacity-0'
                                    : 'opacity-100',
                            )}
                        >
                            <a
                                href="#dampak"
                                onClick={() => handleAnchorNavigate('#dampak')}
                                className="inline-flex min-h-11 items-center gap-2 rounded-full px-4 py-2 text-xs font-medium text-[#5C6B80] transition-colors hover:text-[#1C2940] focus-visible:ring-2 focus-visible:ring-[#1C2940] focus-visible:outline-none dark:text-[#9FB0C7] dark:hover:text-[#EBF0F7]"
                            >
                                <span>Gulir untuk melihat dampaknya pada keseharianmu</span>
                                <ArrowDown
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            </a>
                        </div>
                    </section>

                    {/* Section: Hook + Visual Flow Vertikal + 3 Pilar Riset Ringkas */}
                    <section
                        id="dampak"
                        className="scroll-mt-24 border-t border-[#E6E1D6] bg-white py-14 sm:py-20 lg:py-24 dark:border-[#273752] dark:bg-[#0F1725]"
                    >
                        <div className="mx-auto w-full max-w-[1440px] px-5 sm:px-10 lg:px-14 xl:px-20">
                            {/* Clear Visual Hook */}
                            <div className="max-w-2xl">
                                <h2 className="font-editorial-serif text-[clamp(1.75rem,2.75vw,2.75rem)] leading-[1.15] font-semibold tracking-tight text-[#1C2940] dark:text-[#EBF0F7]">
                                    Nyaman di Kulit,
                                    <br className="hidden sm:block" />{' '}
                                    Lebih Yakin Menjalani Hari
                                </h2>
                                <p className="mt-2.5 text-sm leading-relaxed text-[#5C6B80] sm:text-base dark:text-[#9FB0C7]">
                                    Satu tempat untuk mengecek karakter kain,
                                    mencocokkan cuaca setempat, dan menyusun
                                    outfit harian tanpa salah pilih.
                                </p>
                            </div>

                            {/* Visual Split: Gambar & Kain (Kiri) + Alur Vertikal Langkah 1-3 (Kanan) */}
                            <div className="mt-8 grid grid-cols-1 items-center gap-8 lg:grid-cols-12 lg:gap-12">
                                <div className="lg:col-span-5">
                                    <div className="overflow-hidden rounded-3xl border border-[#E6E1D6] bg-[#F4F0E8] p-2.5 shadow-xs dark:border-[#273752] dark:bg-[#162133]">
                                        <div className="aspect-[16/10] max-h-[260px] overflow-hidden rounded-2xl bg-muted sm:max-h-[300px]">
                                            <img
                                                src="/images/auth-showcase.webp"
                                                alt="Ilustrasi pemilihan busana nyaman harian"
                                                className="h-full w-full object-cover"
                                                loading="lazy"
                                            />
                                        </div>
                                    </div>
                                </div>

                                {/* Vertical 3-Step Flow (never cramped horizontally on mobile/desktop) */}
                                <motion.div
                                    variants={gridContainerVariants}
                                    initial="hidden"
                                    whileInView="visible"
                                    viewport={{ once: true, amount: 0.2 }}
                                    className="space-y-4 lg:col-span-7"
                                >
                                    {[
                                        {
                                            num: '1',
                                            title: 'Atur Profil Nyaman & Cuaca',
                                            text: 'Tandai bahan yang membuatmu gerah atau gatal, lalu padukan dengan cuaca BMKG wilayahmu.',
                                        },
                                        {
                                            num: '2',
                                            title: 'Cek Karakter Kain Secara Jujur',
                                            text: 'Lihat kehalusan serat, bobot, dan sirkulasi udara kain tanpa menebak data yang kosong.',
                                        },
                                        {
                                            num: '3',
                                            title: 'Pilih Outfit dengan Alasan Jelas',
                                            text: 'Bandingkan opsi sesuai kegiatanmu, lalu simpan, ganti, atau tolak sesuai kendalimu.',
                                        },
                                    ].map((step) => (
                                        <motion.div
                                            variants={fadeUpVariants}
                                            key={step.num}
                                            className="flex items-start gap-4 rounded-2xl border border-[#E6E1D6] bg-[#FFFEFA] p-5 transition-colors hover:border-[#1C2940]/30 dark:border-[#273752] dark:bg-[#131D2E]"
                                        >
                                            <div className="flex size-9 shrink-0 items-center justify-center rounded-full bg-[#1C2940] text-sm font-semibold text-white dark:bg-[#EBF0F7] dark:text-[#0F1725]">
                                                {step.num}
                                            </div>
                                            <div>
                                                <h3 className="font-editorial-serif text-lg font-semibold text-[#1C2940] dark:text-[#EBF0F7]">
                                                    {step.title}
                                                </h3>
                                                <p className="mt-1 text-sm leading-relaxed text-[#5C6B80] dark:text-[#9FB0C7]">
                                                    {step.text}
                                                </p>
                                            </div>
                                        </motion.div>
                                    ))}
                                </motion.div>
                            </div>

                            {/* 3 Concise Research-Backed Cards */}
                            <motion.div
                                variants={gridContainerVariants}
                                initial="hidden"
                                whileInView="visible"
                                viewport={{ once: true, amount: 0.2 }}
                                className="mt-12 grid grid-cols-1 gap-5 md:grid-cols-3 lg:gap-7"
                            >
                                {WELLBEING_PILLARS.map((pillar) => {
                                    const Icon = pillar.icon;
                                    return (
                                        <motion.article
                                            key={pillar.step}
                                            variants={fadeUpVariants}
                                            className="editorial-card-elevation-hover flex flex-col justify-between rounded-2xl border border-[#E6E1D6] bg-[#F4F0E8]/60 p-6 transition-all duration-300 dark:border-[#273752] dark:bg-[#162133]"
                                        >
                                            <div>
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="rounded-full bg-white px-3 py-1 text-[11px] font-semibold text-[#1C2940] shadow-2xs dark:bg-[#1E2C42] dark:text-[#EBF0F7]">
                                                        {pillar.metric}
                                                    </span>
                                                    <Icon
                                                        className="size-4 text-[#5C6B80] dark:text-[#9FB0C7]"
                                                        aria-hidden="true"
                                                    />
                                                </div>

                                                <h3 className="font-editorial-serif mt-4 text-lg font-semibold leading-snug text-[#1C2940] dark:text-[#EBF0F7]">
                                                    {pillar.title}
                                                </h3>
                                                <p className="mt-2 text-sm leading-relaxed text-[#5C6B80] dark:text-[#9FB0C7]">
                                                    {pillar.description}
                                                </p>
                                            </div>

                                            <p className="mt-4 border-t border-[#E6E1D6] pt-3 text-[11px] text-[#5C6B80] dark:border-[#273752] dark:text-[#9FB0C7]">
                                                Sumber:{' '}
                                                <a
                                                    href={pillar.basisUrl}
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    className="font-medium text-[#1C2940] underline underline-offset-4 hover:opacity-80 dark:text-[#EBF0F7]"
                                                >
                                                    {pillar.basis}
                                                </a>
                                            </p>
                                        </motion.article>
                                    );
                                })}
                            </motion.div>

                            <p className="mt-8 text-xs leading-relaxed text-[#5C6B80] dark:text-[#9FB0C7]">
                                Bukan alat medis, bukan penentu kondisi kulit, dan tidak menjamin keamanan universal bahan — seluruh saran berbasis preferensi kenyamanan yang kamu pilih.
                            </p>
                        </div>
                    </section>

                    <Suspense fallback={<ShowcaseSkeleton />}>
                        <RecommendationShowcase />
                    </Suspense>

                    {/* Closing Editorial CTA Band */}
                    <section className="border-t border-[#E6E1D6] bg-white py-20 lg:py-24 dark:border-[#273752] dark:bg-[#0F1725]">
                        <div className="mx-auto w-full max-w-[1440px] px-6 sm:px-10 lg:px-14 xl:px-20">
                            <motion.div
                                variants={fadeUpVariants}
                                initial="hidden"
                                whileInView="visible"
                                viewport={{ once: true, amount: 0.2 }}
                                className="relative overflow-hidden rounded-3xl bg-[#1C2940] px-7 py-12 text-white shadow-sm sm:px-12 sm:py-16 dark:border dark:border-[#273752] dark:bg-[#162133]"
                            >
                                <div className="grid grid-cols-1 gap-8 lg:grid-cols-12 lg:items-center">
                                    <div className="lg:col-span-8">
                                        <span className="inline-flex items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3.5 py-1 text-[11px] font-semibold uppercase tracking-wider text-white/90">
                                            Smart Lifestyle &amp; Digital Wellbeing
                                        </span>
                                        <h2 className="font-editorial-serif mt-4 text-[clamp(1.85rem,3vw,2.85rem)] leading-[1.12] font-semibold tracking-tight text-white">
                                            Mulai Hari Lebih Tenang,
                                            <br className="hidden sm:block" />{' '}
                                            Mulai dari Apa yang Kamu Kenakan.
                                        </h2>
                                        <p className="mt-3 max-w-2xl text-sm leading-relaxed text-white/80 sm:text-base">
                                            Susun profil kenyamananmu dalam hitungan
                                            menit, bandingkan atribut kain secara
                                            terbuka, dan temukan kombinasi pakaian
                                            yang sesuai dengan cuacamu hari ini.
                                        </p>
                                    </div>

                                    <div className="flex flex-col gap-3 sm:flex-row lg:col-span-4 lg:justify-end">
                                        <Link
                                            href={
                                                isAuthenticated
                                                    ? dashboard().url
                                                    : register().url
                                            }
                                            prefetch="hover"
                                            viewTransition
                                        >
                                            <MorphButton
                                                variant="secondary"
                                                className="min-h-12 w-full border-white bg-white px-7 text-[15px] text-[#1C2940] hover:bg-[#F4F0E8] sm:w-auto"
                                            >
                                                {isAuthenticated
                                                    ? 'Buka Dashboard'
                                                    : 'Susun Profil Sekarang'}
                                            </MorphButton>
                                        </Link>
                                    </div>
                                </div>
                            </motion.div>
                        </div>
                    </section>
                </main>

                <SiteFooter />
            </div>
        </>
    );
}
