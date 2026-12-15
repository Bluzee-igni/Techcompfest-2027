/**
 * Logo SkinFit untuk sidebar — otomatis berganti antara versi terang dan gelap.
 */
export default function AppLogo() {
    return (
        <div className="flex items-center py-0.5">
            <img
                src="/images/skinfit_mode-terang.png"
                alt="SkinFit"
                className="block h-12 w-auto object-contain dark:hidden"
                draggable={false}
            />
            <img
                src="/images/skinfit_mode-gelap.png"
                alt="SkinFit"
                className="hidden h-12 w-auto object-contain dark:block"
                draggable={false}
            />
        </div>
    );
}
