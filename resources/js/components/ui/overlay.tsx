import { X } from 'lucide-react';
import { Dialog as DialogPrimitive, Tabs as TabsPrimitive } from 'radix-ui';
import type { ComponentProps, ReactNode } from 'react';
import { cn } from '@/lib/utils';

export const Dialog = DialogPrimitive.Root;
export const DialogTrigger = DialogPrimitive.Trigger;
export const DialogClose = DialogPrimitive.Close;

interface DialogContentProps extends ComponentProps<typeof DialogPrimitive.Content> {
    title: string;
    description?: string;
    /** "center" dialog on desktop, or a bottom/side sheet. */
    side?: 'center' | 'bottom' | 'right' | 'left';
    children: ReactNode;
}

const sideClasses = {
    center: 'top-1/2 left-1/2 w-[calc(100%-2rem)] max-w-lg -translate-x-1/2 -translate-y-1/2 rounded-2xl data-[state=open]:zoom-in-95 data-[state=closed]:zoom-out-95',
    bottom: 'inset-x-0 bottom-0 max-h-[90dvh] rounded-t-2xl data-[state=open]:slide-in-from-bottom data-[state=closed]:slide-out-to-bottom',
    right: 'inset-y-0 right-0 w-full max-w-md data-[state=open]:slide-in-from-right data-[state=closed]:slide-out-to-right',
    left: 'inset-y-0 left-0 w-full max-w-md data-[state=open]:slide-in-from-left data-[state=closed]:slide-out-to-left',
};

/**
 * Use the same title and description for a centered dialog or a sheet. The side option
 * controls where the panel opens.
 */
export function DialogContent({ title, description, side = 'center', className, children, ...props }: DialogContentProps) {
    return (
        <DialogPrimitive.Portal>
            <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-black/50 backdrop-blur-[2px] data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:animate-in data-[state=open]:fade-in-0" />
            <DialogPrimitive.Content
                className={cn(
                    'fixed z-50 flex flex-col overflow-y-auto border bg-background p-6 shadow-xl duration-200 data-[state=closed]:animate-out data-[state=open]:animate-in',
                    sideClasses[side],
                    className,
                )}
                {...props}
            >
                <div className="mb-4 pr-8">
                    <DialogPrimitive.Title className="text-lg font-semibold">{title}</DialogPrimitive.Title>
                    {description ? (
                        <DialogPrimitive.Description className="mt-1 text-sm text-muted-foreground">{description}</DialogPrimitive.Description>
                    ) : (
                        <DialogPrimitive.Description className="sr-only">{title}</DialogPrimitive.Description>
                    )}
                </div>
                {children}
                <DialogPrimitive.Close className="absolute top-4 right-4 grid size-9 place-items-center rounded-lg text-muted-foreground hover:bg-muted hover:text-foreground" aria-label="Close">
                    <X className="size-5" />
                </DialogPrimitive.Close>
            </DialogPrimitive.Content>
        </DialogPrimitive.Portal>
    );
}

export const Tabs = TabsPrimitive.Root;

export function TabsList({ className, ...props }: ComponentProps<typeof TabsPrimitive.List>) {
    return <TabsPrimitive.List className={cn('inline-flex h-10 items-center gap-1 rounded-lg bg-muted p-1 text-muted-foreground', className)} {...props} />;
}

export function TabsTrigger({ className, ...props }: ComponentProps<typeof TabsPrimitive.Trigger>) {
    return (
        <TabsPrimitive.Trigger
            className={cn(
                'inline-flex h-8 items-center justify-center gap-1.5 rounded-md px-3 text-sm font-medium whitespace-nowrap transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none data-[state=active]:bg-background data-[state=active]:text-foreground data-[state=active]:shadow-sm',
                className,
            )}
            {...props}
        />
    );
}

export const TabsContent = TabsPrimitive.Content;
