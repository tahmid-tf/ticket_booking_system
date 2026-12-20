import { Moon, Sun } from 'lucide-react';
import { useEffect, useState } from 'react';
import { useTrans } from '@/hooks/use-trans';
import { cn } from '@/lib/utils';

/**
 * Switch between light and dark themes and remember the choice when browser storage is
 * available.
 */
export function ThemeToggle({ className }: { className?: string }) {
    const { t } = useTrans();
    const [dark, setDark] = useState(false);

    useEffect(() => setDark(document.documentElement.classList.contains('dark')), []);

    const toggle = () => {
        const next = !dark;
        setDark(next);
        document.documentElement.classList.toggle('dark', next);

        try {
            localStorage.setItem('theme', next ? 'dark' : 'light');
        } catch {
            // Storage can be unavailable (private mode); the toggle still works for this visit.
        }
    };

    return (
        <button
            type="button"
            onClick={toggle}
            className={cn('grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground', className)}
            aria-label={dark ? t('Switch to light mode') : t('Switch to dark mode')}
        >
            {dark ? <Sun className="size-4" /> : <Moon className="size-4" />}
        </button>
    );
}
