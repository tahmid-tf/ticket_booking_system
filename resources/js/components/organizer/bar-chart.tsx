import { useId } from 'react';

export interface Bar {
    key: string;
    value: number;
    label: string;
    /** Shown on hover and to screen readers. */
    title: string;
}

/**
 * A plain SVG bar chart with an accessible table behind it. No chart library.
 */
export function BarChart({ bars, caption, height = 176, labelEvery = 5 }: { bars: Bar[]; caption: string; height?: number; labelEvery?: number }) {
    const id = useId();
    const width = 720;
    const gap = 3;
    const max = Math.max(...bars.map((bar) => bar.value), 1);
    const barWidth = width / Math.max(bars.length, 1) - gap;

    return (
        <figure aria-labelledby={id}>
            <svg viewBox={`0 0 ${width} ${height + 20}`} className="w-full" role="img" aria-labelledby={id}>
                <line x1={0} x2={width} y1={height} y2={height} className="stroke-border" />
                {bars.map((bar, index) => {
                    const barHeight = bar.value === 0 ? 0 : Math.max(2, (bar.value / max) * (height - 8));
                    const x = index * (barWidth + gap);

                    return (
                        <g key={bar.key}>
                            <rect x={x} y={height - barHeight} width={barWidth} height={barHeight} rx={3} className="fill-primary/80 hover:fill-primary">
                                <title>{bar.title}</title>
                            </rect>
                            {(index % labelEvery === 0 || index === bars.length - 1) && (
                                <text x={x + barWidth / 2} y={height + 15} textAnchor="middle" className="fill-muted-foreground text-[11px]">
                                    {bar.label}
                                </text>
                            )}
                        </g>
                    );
                })}
            </svg>
            <figcaption id={id} className="sr-only">
                {caption}
            </figcaption>
            <table className="sr-only">
                <tbody>
                    {bars.map((bar) => (
                        <tr key={bar.key}>
                            <td>{bar.title}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </figure>
    );
}
