import { useEffect } from 'react';
import { accentVariables } from '@/lib/accent';

/**
 * While a server with its own accent colour is open, replaces the theme's accent variables on <html> with that
 * colour (for whichever theme is active) and puts the defaults back when leaving.
 */
export default (accent: string | null | undefined) => {
    useEffect(() => {
        if (!accent) return;

        const root = document.documentElement;
        let applied: string[] = [];

        const clear = () => {
            applied.forEach((name) => root.style.removeProperty(name));
            applied = [];
        };
        const apply = () => {
            clear();
            const vars = accentVariables(accent, root.getAttribute('data-theme') === 'light' ? 'light' : 'dark');
            Object.entries(vars).forEach(([name, value]) => root.style.setProperty(name, value));
            applied = Object.keys(vars);
        };

        apply();
        // the theme switch changes data-theme: recompute for the other theme
        const observer = new MutationObserver(apply);
        observer.observe(root, { attributes: true, attributeFilter: ['data-theme'] });

        return () => {
            observer.disconnect();
            clear();
        };
    }, [accent]);
};
