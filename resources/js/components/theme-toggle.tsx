import { Monitor, Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { type Appearance, useAppearance } from '@/hooks/use-appearance';

const order: Appearance[] = ['light', 'dark', 'system'];
const labels: Record<Appearance, string> = {
    light: 'Light appearance',
    dark: 'Dark appearance',
    system: 'Follow system appearance',
};

export function ThemeToggle({ className }: { className?: string }) {
    const { appearance, updateAppearance } = useAppearance();
    const Icon =
        appearance === 'dark' ? Moon : appearance === 'light' ? Sun : Monitor;
    const next = order[(order.indexOf(appearance) + 1) % order.length];

    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    aria-label={`${labels[appearance]}. Switch to ${labels[next].toLowerCase()}`}
                    className={className}
                    onClick={() => updateAppearance(next)}
                >
                    <Icon className="size-4" />
                </Button>
            </TooltipTrigger>
            <TooltipContent side="bottom">{labels[appearance]}</TooltipContent>
        </Tooltip>
    );
}
