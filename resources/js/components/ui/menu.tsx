import { DropdownMenu as MenuPrimitive } from 'radix-ui';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

export const Menu = MenuPrimitive.Root;
export const MenuTrigger = MenuPrimitive.Trigger;

/**
 * Render the dropdown outside its parent so a scrolling container cannot clip the menu.
 */
export function MenuContent({ className, align = 'end', sideOffset = 8, ...props }: ComponentProps<typeof MenuPrimitive.Content>) {
    return (
        <MenuPrimitive.Portal>
            <MenuPrimitive.Content
                align={align}
                sideOffset={sideOffset}
                className={cn(
                    'z-50 min-w-56 rounded-xl border bg-popover p-1.5 text-popover-foreground shadow-lg data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0 data-[state=open]:zoom-in-95',
                    className,
                )}
                {...props}
            />
        </MenuPrimitive.Portal>
    );
}

export function MenuItem({ className, ...props }: ComponentProps<typeof MenuPrimitive.Item>) {
    return (
        <MenuPrimitive.Item
            className={cn(
                'flex cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-2 text-sm outline-none select-none data-[highlighted]:bg-muted [&_svg]:size-4 [&_svg]:text-muted-foreground',
                className,
            )}
            {...props}
        />
    );
}

export function MenuLabel({ className, ...props }: ComponentProps<typeof MenuPrimitive.Label>) {
    return <MenuPrimitive.Label className={cn('px-2.5 py-2 text-sm', className)} {...props} />;
}

export function MenuSeparator({ className }: { className?: string }) {
    return <MenuPrimitive.Separator className={cn('-mx-1.5 my-1.5 h-px bg-border', className)} />;
}
