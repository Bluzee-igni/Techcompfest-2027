import { Head, Link, usePage } from '@inertiajs/react';
import {
    ArrowDown,
    CalendarCheck2,
    CloudSun,
    Leaf,
    Menu,
    SlidersHorizontal,
    Sparkles,
    X,
} from 'lucide-react';
import { motion, useReducedMotion } from 'motion/react';
import { lazy, Suspense, useEffect, useState } from 'react';
import { BrandLockup } from '@/components/editorial/brand-lockup';
import { HeroVisualSlot } from '@/components/editorial/visual-slots';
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

const RecommendationShowcase = lazy(
    () => import('@/components/editorial/recommendation-showcase'),
);

type ApproachFeature = {
    title: string;
    description: string;
    icon: typeof SlidersHorizontal;
};

const APPROACH_FEATURES: ApproachFeature[] = [
    {
        title: 'Kenali Preferensi Kenyamanan',
        description:
            'Catat sensitivitas terhadap rasa gerah, tekstur kasar, atau gesekan pakaian tanpa istilah medis yang rumit.',
        icon: SlidersHorizontal,
    },
    {
        title: 'Temukan Bahan yang Sesuai',
        description:
            'Telusuri katalog bahan dengan atribut ketebalan, kehalusan serat, dan status kecocokan yang transparan.',
        icon: Sparkles,
    },
    {
        title: 'Rekomendasi Berdasarkan Cuaca',
        description:
            'Menyesuaikan saran busana dengan suhu, kelembapan, dan prakiraan cuaca lokal dari data BMKG.',
        icon: CloudSun,
    },
    {
        title: 'Rencanakan Outfit Harian',
        description:
            'Bandingkan 2–3 alternatif outfit sesuai agenda harimu, lalu pilih, ganti, atau simpan dengan kendali penuh.',
        icon: CalendarCheck2,
    },
];

function ShowcaseSkeleton() {
    return (
        <section
            id="fitur"
            className="flex min-h-[85svh] scroll-mt-24 items-center border-t border-[#E6E1D6] bg-[#F4F0E7] py-24 lg:py-32"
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

    useEffect(() => {
        const handleScroll = () => {
            setScrolled(window.scrollY > 12);
            if (window.scrollY < 90) {
                setActiveSection('beranda');
            }
        };
        handleScroll();
        window.addEventListener('scroll', handleScroll, { passive: true });
        return () => window.removeEventListener('scroll', handleScroll);
    }, []);

    useEffect(() => {
        const sectionIds = ['beranda', 'cara-kerja', 'fitur'];
        const elements = sectionIds
            .map((id) => document.getElementById(id))
            .filter((el): el is HTMLElement => el !== null);

        if (
            elements.length === 0 ||
            typeof IntersectionObserver === 'undefined'
        ) {
            return;
        }

        const observer = new IntersectionObserver(
            (entries) => {
                for (const entry of entries) {
                    if (entry.isIntersecting) {
                        setActiveSection(entry.target.id);
                    }
                }
            },
            {
                rootMargin: '-35% 0px -45% 0px',
                threshold: 0.05,
            },
        );

        for (const el of elements) {
            observer.observe(el);
        }

        return () => observer.disconnect();
    }, []);

    const navItems: NavLinkItem[] = [
        { id: 'beranda', label: 'Beranda', href: '#beranda' },
        { id: 'cara-kerja', label: 'Cara Kerja', href: '#cara-kerja' },
        { id: 'fitur', label: 'Fitur', href: '#fitur' },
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

            <div className="editorial-surface font-editorial-sans min-h-screen bg-white text-[#1B2436] antialiased">
                <a
                    href="#main-content"
                    className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-4 focus:z-50 focus:rounded-xl focus:bg-[#1B2436] focus:px-4 focus:py-2.5 focus:text-sm focus:font-semibold focus:text-white focus:shadow-lg focus:outline-none"
                >
                    Lewati ke konten utama
                </a>

                <header
                    className={cn(
                        'sticky top-0 z-30 border-b border-[#E6E1D6] bg-white/95 backdrop-blur-md transition-shadow duration-300',
                        scrolled && 'editorial-nav-elevation',
                    )}
                >
                    <div className="mx-auto flex h-20 w-full max-w-[1440px] items-center justify-between px-6 sm:px-10 lg:px-14 xl:px-20">
                        <BrandLockup
                            href="#beranda"
                            useViewTransition={!mobileMenuOpen}
                            onClick={() => setActiveSection('beranda')}
                        />

                        <div className="hidden items-center gap-8 md:flex">
                            <MenuAimNav
                                items={navItems}
                                activeId={activeSection}
                                onNavigate={(href) => {
                                    if (href === '#beranda') {
                                        setActiveSection('beranda');
                                    }
                                }}
                            />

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

                        <button
                            type="button"
                            onClick={() => setMobileMenuOpen(true)}
                            aria-label="Buka menu navigasi"
                            aria-expanded={mobileMenuOpen}
                            className="inline-flex size-11 items-center justify-center rounded-xl border border-[#D8DEE6] text-[#1B2436] transition-colors hover:bg-[#F4F0E7] focus-visible:ring-2 focus-visible:ring-[#1B2436] focus-visible:outline-none md:hidden"
                        >
                            <Menu className="size-5" aria-hidden="true" />
                        </button>
                    </div>
                </header>

                <ScrimOverlay
                    open={mobileMenuOpen}
                    onClose={() => setMobileMenuOpen(false)}
                />
                {mobileMenuOpen && (
                    <aside
                        aria-label="Navigasi seluler"
                        className="editorial-float-elevation fixed top-0 right-0 z-50 flex h-full w-72 flex-col justify-between border-l border-[#E6E1D6] bg-white p-6 md:hidden"
                    >
                        <div>
                            <div className="flex items-center justify-between border-b border-[#E6E1D6] pb-4">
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
                                    className="inline-flex size-11 items-center justify-center rounded-xl text-[#5B6577] hover:bg-[#F4F0E7] hover:text-[#1B2436]"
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
                                        'flex min-h-11 items-center rounded-xl px-3.5 py-2.5 text-sm font-medium hover:bg-[#F4F0E7]',
                                        activeSection === 'beranda'
                                            ? 'bg-[#F4F0E7] font-semibold text-[#1B2436]'
                                            : 'text-[#5B6577]',
                                    )}
                                >
                                    Beranda
                                </a>
                                <a
                                    href="#cara-kerja"
                                    onClick={() => setMobileMenuOpen(false)}
                                    className={cn(
                                        'flex min-h-11 items-center rounded-xl px-3.5 py-2.5 text-sm font-medium hover:bg-[#F4F0E7]',
                                        activeSection === 'cara-kerja'
                                            ? 'bg-[#F4F0E7] font-semibold text-[#1B2436]'
                                            : 'text-[#5B6577]',
                                    )}
                                >
                                    Cara Kerja
                                </a>
                                <a
                                    href="#fitur"
                                    onClick={() => setMobileMenuOpen(false)}
                                    className={cn(
                                        'flex min-h-11 items-center rounded-xl px-3.5 py-2.5 text-sm font-medium hover:bg-[#F4F0E7]',
                                        activeSection === 'fitur'
                                            ? 'bg-[#F4F0E7] font-semibold text-[#1B2436]'
                                            : 'text-[#5B6577]',
                                    )}
                                >
                                    Fitur
                                </a>
                            </nav>
                        </div>

                        <div className="space-y-3 border-t border-[#E6E1D6] pt-4">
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
                        className="flex min-h-[calc(100svh-80px)] scroll-mt-20 flex-col justify-center bg-[#F4F0E7] py-12 lg:py-16"
                    >
                        <div className="mx-auto grid w-full max-w-[1440px] grid-cols-1 items-center gap-10 px-6 sm:px-10 lg:grid-cols-12 lg:gap-14 xl:px-20">
                            <motion.div
                                initial="hidden"
                                animate="visible"
                                variants={gridContainerVariants}
                                className="lg:col-span-5"
                            >
                                <motion.div variants={fadeUpVariants}>
                                    <span className="inline-flex items-center gap-2 rounded-full border border-[#D8DEE6] bg-[#EAEFF4] px-4 py-1.5 text-xs font-semibold tracking-wide text-[#1B2436]">
                                        <Leaf
                                            className="size-3.5 text-[#1B2436]"
                                            aria-hidden="true"
                                        />
                                        Berpakaian Lebih Nyaman, Setiap Hari.
                                    </span>
                                </motion.div>

                                <motion.h1
                                    variants={fadeUpVariants}
                                    className="font-editorial-serif mt-6 text-[clamp(2.75rem,4.6vw,5rem)] leading-[1.05] font-semibold tracking-[-0.02em] text-[#1B2436]"
                                >
                                    Your Comfort,
                                    <br />
                                    Your Style.
                                </motion.h1>

                                <motion.p
                                    variants={fadeUpVariants}
                                    className="mt-6 max-w-xl text-base leading-relaxed text-[#5B6577] lg:text-lg"
                                >
                                    Asisten busana personal yang membantumu
                                    memilih pakaian berdasarkan preferensi
                                    kenyamanan kulit, karakteristik serat bahan,
                                    kondisi cuaca lokal, dan aktivitas
                                    harianmu—tanpa tebak-tebakan.
                                </motion.p>

                                <motion.div
                                    variants={fadeUpVariants}
                                    className="mt-9 flex flex-col gap-3.5 sm:flex-row sm:items-center"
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

                                    <a href="#cara-kerja">
                                        <MorphButton
                                            variant="secondary"
                                            className="min-h-12 w-full px-7 text-[15px] sm:w-auto lg:min-h-[52px]"
                                        >
                                            Pelajari Cara Kerja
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
                                href="#cara-kerja"
                                className="inline-flex min-h-11 items-center gap-2 rounded-full px-4 py-2 text-xs font-medium text-[#5B6577] transition-colors hover:text-[#1B2436] focus-visible:ring-2 focus-visible:ring-[#1B2436] focus-visible:outline-none"
                            >
                                <span>Gulir untuk mempelajari cara kerja</span>
                                <ArrowDown
                                    className="size-3.5"
                                    aria-hidden="true"
                                />
                            </a>
                        </div>
                    </section>

                    <section
                        id="cara-kerja"
                        className="flex min-h-[82svh] scroll-mt-24 items-center bg-white py-24 lg:py-28"
                    >
                        <div className="mx-auto w-full max-w-[1440px] px-6 sm:px-10 lg:px-14 xl:px-20">
                            <div className="max-w-2xl">
                                <h2 className="font-editorial-serif text-[clamp(2rem,3vw,3.125rem)] leading-[1.12] font-semibold tracking-tight text-[#1B2436]">
                                    Pendekatan Personal untuk
                                    <br className="hidden sm:block" />{' '}
                                    Kenyamanan Berbusana
                                </h2>
                                <p className="mt-4 text-base leading-relaxed text-[#5B6577] lg:text-lg">
                                    Setiap rekomendasi selalu menyertakan alasan
                                    yang jelas mengenai bahan, potongan, dan
                                    konteks cuaca—bukan sekadar tren.
                                </p>
                            </div>

                            <motion.div
                                variants={gridContainerVariants}
                                initial="hidden"
                                whileInView="visible"
                                viewport={{ once: true, amount: 0.22 }}
                                className="mt-12 grid grid-cols-1 gap-6 sm:grid-cols-2 lg:gap-8"
                            >
                                {APPROACH_FEATURES.map((feature) => {
                                    const Icon = feature.icon;
                                    return (
                                        <motion.div
                                            key={feature.title}
                                            variants={fadeUpVariants}
                                            className="editorial-card-elevation-hover rounded-2xl border border-[#E6E1D6] bg-[#F4F0E7] p-8 transition-all duration-300 lg:p-10"
                                        >
                                            <div className="flex size-12 items-center justify-center rounded-xl border border-[#E6E1D6] bg-white text-[#1B2436] shadow-xs">
                                                <Icon
                                                    className="size-5"
                                                    aria-hidden="true"
                                                />
                                            </div>
                                            <h3 className="font-editorial-serif mt-6 text-xl font-semibold text-[#1B2436] lg:text-2xl">
                                                {feature.title}
                                            </h3>
                                            <p className="mt-2.5 text-sm leading-relaxed text-[#5B6577] lg:text-base">
                                                {feature.description}
                                            </p>
                                        </motion.div>
                                    );
                                })}
                            </motion.div>
                        </div>
                    </section>

                    <Suspense fallback={<ShowcaseSkeleton />}>
                        <RecommendationShowcase />
                    </Suspense>
                </main>

                <footer className="border-t border-[#E6E1D6] bg-white py-12 lg:py-16">
                    <div className="mx-auto w-full max-w-[1440px] px-6 sm:px-10 lg:px-14 xl:px-20">
                        <div>
                            <p className="font-editorial-serif text-xl font-semibold text-[#1B2436]">
                                {BRAND_CONFIG.fullName}
                            </p>
                            <p className="mt-2.5 max-w-3xl text-xs leading-relaxed text-[#5B6577] sm:text-sm">
                                {
                                    'Bukan alat medis, bukan penentu kondisi kulit, dan tidak menjamin keamanan universal bahan — seluruh saran berbasis preferensi kenyamanan yang kamu pilih.'
                                }
                            </p>
                        </div>

                        <div className="mt-8 flex flex-wrap items-center gap-3 border-t border-[#E6E1D6] pt-6 text-xs text-[#5B6577] sm:text-sm">
                            <span>{BRAND_CONFIG.footerAttributionText}</span>
                            <span aria-hidden="true">•</span>
                            <span>
                                © {BRAND_CONFIG.copyrightYear} {brandName}
                            </span>
                        </div>
                    </div>
                </footer>
            </div>
        </>
    );
}
