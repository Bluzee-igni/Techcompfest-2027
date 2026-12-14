import * as NavigationMenu from '@radix-ui/react-navigation-menu';
import { ChevronDown } from 'lucide-react';
import { motion, useReducedMotion } from 'motion/react';
import { useRef, useState } from 'react';
import { scrollToPageTopFromAnchor } from '@/lib/editorial-scroll';
import { cn } from '@/lib/utils';

export type NavLinkItem = {
    id?: string;
    label: string;
    href: string;
    active?: boolean;
    children?: {
        label: string;
        description: string;
        href: string;
    }[];
};

type MenuAimNavProps = {
    items: NavLinkItem[];
    activeId?: string;
    underlineLayoutId?: string;
    onNavigate?: (href: string) => void;
    className?: string;
};

// Delay menu close by 160ms so diagonal cursor movement to submenus is not dropped.
export function MenuAimNav({
    items,
    activeId,
    underlineLayoutId = 'nav-active-underline',
    onNavigate,
    className,
}: MenuAimNavProps) {
    const [openValue, setOpenValue] = useState<string>('');
    const closeTimerRef = useRef<number | null>(null);
    const shouldReduceMotion = useReducedMotion();

    const cancelPendingClose = () => {
        if (closeTimerRef.current !== null) {
            window.clearTimeout(closeTimerRef.current);
            closeTimerRef.current = null;
        }
    };

    const scheduleClose = () => {
        cancelPendingClose();
        closeTimerRef.current = window.setTimeout(() => {
            setOpenValue('');
        }, 160);
    };

    return (
        <NavigationMenu.Root
            value={openValue}
            onValueChange={setOpenValue}
            delayDuration={120}
            skipDelayDuration={250}
            className={cn('relative z-20 flex items-center', className)}
        >
            <NavigationMenu.List className="flex items-center gap-7 lg:gap-9">
                {items.map((item) => {
                    const isItemActive =
                        activeId !== undefined
                            ? item.id === activeId
                            : Boolean(item.active);

                    if (item.children && item.children.length > 0) {
                        return (
                            <NavigationMenu.Item
                                key={item.label}
                                value={item.label}
                                onPointerEnter={cancelPendingClose}
                                onPointerLeave={scheduleClose}
                            >
                                <NavigationMenu.Trigger
                                    className={cn(
                                        'group inline-flex min-h-11 items-center gap-1 px-1 py-2 text-[15px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-[#1C2940] focus-visible:outline-none dark:focus-visible:ring-[#8FA8C8]',
                                        isItemActive
                                            ? 'text-[#1C2940] dark:text-[#EBF0F7]'
                                            : 'text-[#5C6B80] hover:text-[#1C2940] dark:text-[#9FB0C7] dark:hover:text-[#EBF0F7]',
                                    )}
                                >
                                    <span>{item.label}</span>
                                    <ChevronDown
                                        className="size-3.5 transition-transform duration-200 group-data-[state=open]:rotate-180"
                                        aria-hidden="true"
                                    />
                                </NavigationMenu.Trigger>
                                <NavigationMenu.Content
                                    onPointerEnter={cancelPendingClose}
                                    onPointerLeave={scheduleClose}
                                    className="editorial-float-elevation absolute top-full left-0 mt-2 w-72 rounded-2xl border border-[#E6E1D6] bg-white p-2 dark:border-[#273752] dark:bg-[#162133]"
                                >
                                    <ul className="space-y-1">
                                        {item.children.map((sub) => (
                                            <li key={sub.href}>
                                                <NavigationMenu.Link
                                                    href={sub.href}
                                                    onClick={() => {
                                                        setOpenValue('');
                                                        onNavigate?.(sub.href);
                                                    }}
                                                    className="block rounded-xl px-3.5 py-2.5 transition-colors hover:bg-[#F4F0E8] focus-visible:ring-2 focus-visible:ring-[#1C2940] focus-visible:outline-none dark:hover:bg-[#1E2C42]"
                                                >
                                                    <div className="text-sm font-semibold text-[#1C2940] dark:text-[#EBF0F7]">
                                                        {sub.label}
                                                    </div>
                                                    <div className="mt-0.5 text-xs leading-relaxed text-[#5C6B80] dark:text-[#9FB0C7]">
                                                        {sub.description}
                                                    </div>
                                                </NavigationMenu.Link>
                                            </li>
                                        ))}
                                    </ul>
                                </NavigationMenu.Content>
                            </NavigationMenu.Item>
                        );
                    }

                    return (
                        <NavigationMenu.Item key={item.label}>
                            <NavigationMenu.Link
                                href={item.href}
                                onClick={(event) => {
                                    scrollToPageTopFromAnchor(
                                        event,
                                        item.href,
                                        Boolean(shouldReduceMotion),
                                    );
                                    onNavigate?.(item.href);
                                }}
                                className={cn(
                                    'relative inline-flex min-h-11 items-center px-1 py-2 text-[15px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-[#1C2940] focus-visible:outline-none dark:focus-visible:ring-[#8FA8C8]',
                                    isItemActive
                                        ? 'font-semibold text-[#1C2940] dark:text-[#EBF0F7]'
                                        : 'text-[#5C6B80] hover:text-[#1C2940] dark:text-[#9FB0C7] dark:hover:text-[#EBF0F7]',
                                )}
                            >
                                <span>{item.label}</span>
                                {isItemActive && (
                                    <motion.span
                                        layoutId={
                                            shouldReduceMotion
                                                ? undefined
                                                : underlineLayoutId
                                        }
                                        transition={
                                            shouldReduceMotion
                                                ? { duration: 0 }
                                                : {
                                                      type: 'spring',
                                                      stiffness: 380,
                                                      damping: 32,
                                                  }
                                        }
                                        className="absolute right-1 bottom-1.5 left-1 h-[2px] rounded-full bg-[#1C2940] dark:bg-[#EBF0F7]"
                                        aria-hidden="true"
                                    />
                                )}
                            </NavigationMenu.Link>
                        </NavigationMenu.Item>
                    );
                })}
            </NavigationMenu.List>
        </NavigationMenu.Root>
    );
}
