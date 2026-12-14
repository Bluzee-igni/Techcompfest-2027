import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { createContext, useContext, useMemo, useState } from 'react';
import { BrandLockup } from '@/components/editorial/brand-lockup';
import { AuthVisualSlot } from '@/components/editorial/visual-slots';
import { ThemeToggle } from '@/components/theme-toggle';
import { SegmentedToggle } from '@/components/ux/SegmentedToggle';
import { useEditorialLightChrome } from '@/hooks/use-editorial-light-chrome';
import { login, register } from '@/routes';
import type { AuthLayoutProps } from '@/types';

type AuthEmailContextValue = {
    sharedEmail: string;
    setSharedEmail: (email: string) => void;
};

const AuthEmailContext = createContext<AuthEmailContextValue>({
    sharedEmail: '',
    setSharedEmail: () => {},
});

/** Shares typed email state across login, register, and forgot-password forms inside the persistent layout. */
export function useSharedAuthEmail(): AuthEmailContextValue {
    return useContext(AuthEmailContext);
}

type AuthEditorialLayoutProps = AuthLayoutProps & {
    activeAuthMode?: 'login' | 'register';
};

export default function AuthEditorialLayout({
    children,
    title,
    description,
    activeAuthMode,
}: AuthEditorialLayoutProps) {
    useEditorialLightChrome();
    const shouldReduceMotion = useReducedMotion();
    const [sharedEmail, setSharedEmail] = useState('');

    const emailContextValue = useMemo(
        () => ({ sharedEmail, setSharedEmail }),
        [sharedEmail],
    );

    const slideDirection = activeAuthMode === 'login' ? -1 : 1;

    const formVariants = {
        enter: (dir: number) => ({
            opacity: 0,
            x: shouldReduceMotion ? 0 : dir * 14,
        }),
        center: {
            opacity: 1,
            x: 0,
        },
        exit: (dir: number) => ({
            opacity: 0,
            x: shouldReduceMotion ? 0 : dir * -14,
        }),
    };

    return (
        <AuthEmailContext.Provider value={emailContextValue}>
            <div className="editorial-surface font-editorial-sans grid min-h-screen w-full grid-cols-1 bg-white text-[#1C2940] lg:grid-cols-2 dark:bg-[#0F1725] dark:text-[#EBF0F7]">
                <a
                    href="#auth-main-content"
                    className="sr-only fixed top-3 left-3 z-50 rounded-xl bg-[#1C2940] px-4 py-2 text-sm font-semibold text-white focus:not-sr-only focus:ring-2 focus:ring-white focus:outline-none"
                >
                    Lewati ke formulir
                </a>

                <div className="flex flex-col justify-between border-b border-[#D8DEE6] bg-[#EAEFF4] px-6 py-6 sm:px-10 sm:py-8 lg:min-h-screen lg:border-r lg:border-b-0 lg:px-14 lg:py-12 xl:px-20 xl:py-14 dark:border-[#273752] dark:bg-[#131D2E]">
                    <div className="flex items-center justify-between gap-4">
                        <BrandLockup />
                        <ThemeToggle />
                    </div>

                    <div className="my-8 hidden flex-1 items-center justify-center lg:flex">
                        <AuthVisualSlot className="w-full max-w-[540px]" />
                    </div>

                    <div className="mt-5 lg:mt-0">
                        <blockquote className="font-editorial-serif text-2xl font-semibold tracking-tight text-[#1C2940] sm:text-3xl lg:text-[2.125rem] lg:leading-[1.2] dark:text-[#EBF0F7]">
                            &ldquo;Berpakaian Lebih Nyaman, Setiap Hari.&rdquo;
                        </blockquote>
                        <p className="mt-2 text-sm leading-relaxed text-[#5C6B80] sm:text-base dark:text-[#9FB0C7]">
                            Panduan bahan dan outfit yang menghargai kenyamanan
                            kulitmu.
                        </p>
                    </div>
                </div>

                <main
                    id="auth-main-content"
                    tabIndex={-1}
                    className="flex flex-col items-center justify-start bg-white px-6 pt-10 pb-12 focus:outline-none sm:px-10 sm:pt-14 lg:min-h-screen lg:px-16 lg:pt-[11vh] xl:px-20 xl:pt-[12vh] dark:bg-[#0F1725]"
                >
                    <div className="mx-auto w-full max-w-[440px]">
                        {activeAuthMode && (
                            <div className="mb-8">
                                <SegmentedToggle
                                    activeValue={activeAuthMode}
                                    layoutId="auth-mode-pill"
                                    ariaLabel="Pilih masuk atau daftar akun"
                                    options={[
                                        {
                                            value: 'login',
                                            label: 'Masuk',
                                            href: login(),
                                        },
                                        {
                                            value: 'register',
                                            label: 'Daftar',
                                            href: register(),
                                        },
                                    ]}
                                />
                            </div>
                        )}

                        <AnimatePresence
                            mode="wait"
                            initial={false}
                            custom={slideDirection}
                        >
                            <motion.div
                                key={`${activeAuthMode ?? 'auth'}-${title ?? ''}`}
                                custom={slideDirection}
                                variants={formVariants}
                                initial="enter"
                                animate="center"
                                exit="exit"
                                transition={{
                                    duration: shouldReduceMotion ? 0.05 : 0.22,
                                    ease: [0.22, 1, 0.36, 1],
                                }}
                            >
                                {title && (
                                    <div className="mb-7 space-y-2">
                                        <h1 className="font-editorial-serif text-[1.875rem] leading-[1.18] font-semibold tracking-tight text-[#1C2940] sm:text-[2.125rem] dark:text-[#EBF0F7]">
                                            {title}
                                        </h1>
                                        {description && (
                                            <p className="text-[0.9375rem] leading-relaxed text-[#5C6B80] dark:text-[#9FB0C7]">
                                                {description}
                                            </p>
                                        )}
                                    </div>
                                )}
                                {children}
                            </motion.div>
                        </AnimatePresence>
                    </div>
                </main>
            </div>
        </AuthEmailContext.Provider>
    );
}
