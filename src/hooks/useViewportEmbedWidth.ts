import { useLayoutEffect } from '@wordpress/element';

/** Centre an opt-in embed in the usable viewport, including offset article columns. */
export const useViewportEmbedWidth = (host: HTMLElement | undefined, enabled: boolean) => {
    useLayoutEffect(() => {
        if (!host || !enabled) return undefined;
        const properties = ['width', 'maxWidth', 'marginLeft', 'marginRight'] as const;
        const original = properties.map((property) => ({ property, value: host.style[property] }));
        host.style.maxWidth = 'none';
        host.style.marginLeft = '0px';
        host.style.marginRight = '0px';
        let frame = 0;
        const update = () => {
            const viewport = document.documentElement.clientWidth;
            host.style.width = `${viewport * 0.9}px`;
            const columnLeft =
                host.getBoundingClientRect().left - (parseFloat(host.style.marginLeft) || 0);
            host.style.marginLeft = `${viewport * 0.05 - columnLeft}px`;
        };
        const schedule = () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(update);
        };
        update();
        const observer = new ResizeObserver(schedule);
        observer.observe(document.documentElement);
        if (host.parentElement) observer.observe(host.parentElement);
        window.addEventListener('resize', schedule);
        return () => {
            observer.disconnect();
            window.removeEventListener('resize', schedule);
            cancelAnimationFrame(frame);
            original.forEach(({ property, value }) => {
                host.style[property] = value;
            });
        };
    }, [host, enabled]);
};
