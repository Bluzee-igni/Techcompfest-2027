import { Link, usePage } from '@inertiajs/react';
import { BRAND_CONFIG } from '@/config/brand';

export function SiteFooter({ className }: { className?: string }) {
    const year = new Date().getFullYear();
    const { auth } = usePage<{ auth?: { user?: unknown } }>().props;
    const isAuthenticated = Boolean(auth?.user);

    return (
        <footer
            className={`w-full text-white${className ? ` ${className}` : ''}`}
            style={{ backgroundColor: 'var(--color-navy, #1C2940)' }}
        >
            <div className="mx-auto w-full max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                {/* Top 4-column grid */}
                <div className="grid grid-cols-1 gap-10 sm:grid-cols-2 lg:grid-cols-4">
                    {/* Col 1: Brand */}
                    <div className="space-y-3.5">
                        <img
                            src="/images/skinfit_mode-gelap.png"
                            alt="SkinFit"
                            className="h-12 w-auto object-contain"
                            draggable={false}
                        />
                        <p className="max-w-[240px] text-xs leading-relaxed text-white/75">
                            Asisten pakaian harian dari SkinFit untuk bantu memilih bahan yang ramah di kulit.
                        </p>
                    </div>

                    {/* Col 2: Navigasi */}
                    <div className="space-y-3">
                        <p className="text-[11px] font-semibold uppercase tracking-widest text-white/50">
                            Navigasi
                        </p>
                        <ul className="space-y-2 text-sm">
                            <li>
                                <Link
                                    href="/"
                                    className="text-white/80 transition-opacity hover:opacity-100"
                                >
                                    Beranda
                                </Link>
                            </li>
                            {isAuthenticated ? (
                                <>
                                    <li>
                                        <Link
                                            href="/planner/v2"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Perencana Busana
                                        </Link>
                                    </li>
                                    <li>
                                        <Link
                                            href="/materials"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Panduan Bahan
                                        </Link>
                                    </li>
                                    <li>
                                        <Link
                                            href="/outfits"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Riwayat Busana
                                        </Link>
                                    </li>
                                </>
                            ) : (
                                <>
                                    <li>
                                        <a
                                            href="/#cara-kerja"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Cara Kerja
                                        </a>
                                    </li>
                                    <li>
                                        <a
                                            href="/#fitur"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Fitur
                                        </a>
                                    </li>
                                    <li>
                                        <a
                                            href="/docs"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Dokumentasi API
                                        </a>
                                    </li>
                                </>
                            )}
                        </ul>
                    </div>

                    {/* Col 3: Akun */}
                    <div className="space-y-3">
                        <p className="text-[11px] font-semibold uppercase tracking-widest text-white/50">
                            Akun
                        </p>
                        <ul className="space-y-2 text-sm">
                            {isAuthenticated ? (
                                <>
                                    <li>
                                        <Link
                                            href="/profile/comfort"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Profil Kenyamanan
                                        </Link>
                                    </li>
                                    <li>
                                        <Link
                                            href="/settings/profile"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Pengaturan
                                        </Link>
                                    </li>
                                </>
                            ) : (
                                <>
                                    <li>
                                        <Link
                                            href="/login"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Masuk
                                        </Link>
                                    </li>
                                    <li>
                                        <Link
                                            href="/register"
                                            className="text-white/80 transition-opacity hover:opacity-100"
                                        >
                                            Daftar Akun
                                        </Link>
                                    </li>
                                </>
                            )}
                        </ul>
                    </div>

                    {/* Col 4: Catatan */}
                    <div className="space-y-3">
                        <p className="text-[11px] font-semibold uppercase tracking-widest text-white/50">
                            Tentang SkinFit
                        </p>
                        <p className="text-xs leading-relaxed text-white/65">
                            SkinFit membantu memilih kain yang nyaman dipakai sehari-hari. Bukan alat diagnosis medis.
                        </p>
                    </div>
                </div>

                {/* Divider */}
                <div className="my-8 h-px w-full bg-white/10" />

                {/* Bottom bar */}
                <div className="flex flex-wrap items-center justify-between gap-3 text-xs text-white/50">
                    <span>© {year} {BRAND_CONFIG.shortName}</span>
                    <span>Nyaman dipakai setiap hari.</span>
                </div>
            </div>
        </footer>
    );
}
