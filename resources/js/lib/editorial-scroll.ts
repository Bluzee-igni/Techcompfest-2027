import type { MouseEvent } from 'react';

/**
 * Scrolls to page top for top-page hash anchors (`#beranda`) and removes the
 * fragment from browser history so Inertia or native anchor jumps never push below sticky headers.
 */
export function scrollToPageTopFromAnchor(
    event: MouseEvent<HTMLElement>,
    href: string,
    reducedMotion: boolean,
): boolean {
    if (href !== '#beranda') {
        return false;
    }

    event.preventDefault();

    if (typeof window !== 'undefined') {
        window.scrollTo({
            top: 0,
            behavior: reducedMotion ? 'auto' : 'smooth',
        });

        if (window.location.hash) {
            window.history.replaceState(
                window.history.state,
                '',
                window.location.pathname + window.location.search,
            );
        }
    }

    return true;
}
