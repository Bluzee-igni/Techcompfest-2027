type Props = {
    className?: string;
};

/**
 * Logo icon SkinFit — tampil terang/gelap sesuai mode.
 * Versi terang (teks gelap) untuk light mode,
 * versi gelap (teks pucat) untuk dark mode.
 */
export default function AppLogoIcon({ className }: Props) {
    return (
        <>
            <img
                src="/images/skinfit_mode-terang.png"
                alt="SkinFit"
                className={`block dark:hidden ${className ?? ''}`}
                draggable={false}
            />
            <img
                src="/images/skinfit_mode-gelap.png"
                alt="SkinFit"
                className={`hidden dark:block ${className ?? ''}`}
                draggable={false}
            />
        </>
    );
}
