import type { ResolvedComponent as ReactComponent } from '@inertiajs/react';

type PageModule = { default: ReactComponent };

const pages = import.meta.glob<PageModule>('../pages/**/*.tsx');

export async function resolvePage(name: string): Promise<ReactComponent> {
    const loader = pages[`../pages/${name}.tsx`];

    if (!loader) {
        throw new Error(`Page not found: ${name}`);
    }

    return (await loader()).default;
}
