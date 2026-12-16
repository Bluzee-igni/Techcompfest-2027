import { LazyImage } from '@/components/ux/LazyImage';
import { cn } from '@/lib/utils';

type SlotProps = {
    className?: string;
};

/**
 * Drop-in hero illustration slot.
 * Replace fallback by placing final asset at: public/images/hero-showcase.webp
 */
export function HeroVisualSlot({ className }: SlotProps) {
    return (
        <div
            className={cn(
                'editorial-card-elevation overflow-hidden rounded-3xl border border-[#E6E1D6] bg-white dark:border-[#273752] dark:bg-[#162133]',
                className,
            )}
        >
            <LazyImage
                src="/images/hero-showcase.webp"
                alt="Pratinjau kombinasi busana katun dan linen lembut"
                aspectClass="aspect-[16/11] max-h-[250px] sm:max-h-[320px] lg:max-h-[390px] xl:max-h-[420px]"
                priority
                className="rounded-3xl bg-white dark:bg-[#162133]"
                fallback={
                    <div
                        className="flex h-full w-full items-center justify-center bg-[#FFFFFF] dark:bg-[#162133]"
                        aria-hidden="true"
                    />
                }
            />
        </div>
    );
}

/**
 * Drop-in auth editorial showcase slot.
 * Replace fallback by placing final asset at: public/images/auth-showcase.webp
 */
export function AuthVisualSlot({ className }: SlotProps) {
    return (
        <div
            className={cn(
                'editorial-card-elevation overflow-hidden rounded-3xl border border-[#E6E1D6] bg-[#FFFEFA] dark:border-[#273752] dark:bg-[#162133]',
                className,
            )}
        >
            <LazyImage
                src="/images/auth-showcase.webp"
                alt="Ilustrasi tekstil lembut dan kombinasi pakaian nyaman"
                aspectClass="aspect-[4/3]"
                priority
                className="rounded-3xl bg-[#FFFEFA] dark:bg-[#162133]"
                fallback={
                    <div
                        className="flex h-full w-full items-center justify-center bg-[#FFFEFA] dark:bg-[#162133]"
                        aria-hidden="true"
                    />
                }
            />
        </div>
    );
}

type RecommendationVariant = 'linen' | 'poplin' | 'tencel';

const variantVisualMeta: Record<
    RecommendationVariant,
    { src: string; alt: string }
> = {
    linen: {
        src: '/images/rec-linen.webp',
        alt: 'Ilustrasi kombinasi Linen Relaxed Set berwarna krem alami',
    },
    poplin: {
        src: '/images/rec-poplin.webp',
        alt: 'Ilustrasi kombinasi Poplin Breeze Dress bernuansa biru lembut',
    },
    tencel: {
        src: '/images/rec-tencel.webp',
        alt: 'Ilustrasi kombinasi Tencel Fluid Layers dengan serat lembut',
    },
};

/**
 * Drop-in recommendation preview slot.
 * Replace fallback by placing final asset at: public/images/rec-{variant}.webp
 */
export function RecommendationVisualSlot({
    variant,
    className,
}: {
    variant: RecommendationVariant;
    className?: string;
}) {
    const meta = variantVisualMeta[variant];

    return (
        <LazyImage
            src={meta.src}
            alt={meta.alt}
            aspectClass="aspect-[4/3]"
            className={cn(
                'rounded-2xl border border-[#E6E1D6]/70 bg-[#FFFEFA] dark:border-[#273752] dark:bg-[#131D2E]',
                className,
            )}
            fallback={
                <div
                    className="h-full w-full bg-[#FFFEFA] dark:bg-[#131D2E]"
                    aria-hidden="true"
                />
            }
        />
    );
}
