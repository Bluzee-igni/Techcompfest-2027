import { useLayoutEffect } from 'react';
import {
    acquireEditorialLightChrome,
    releaseEditorialLightChrome,
} from '@/hooks/use-appearance';

/** Locks root HTML theme and browser chrome (scrollbars, form autofill) to light mode on editorial pages. */
export function useEditorialLightChrome(): void {
    useLayoutEffect(() => {
        acquireEditorialLightChrome();

        return () => {
            releaseEditorialLightChrome();
        };
    }, []);
}
