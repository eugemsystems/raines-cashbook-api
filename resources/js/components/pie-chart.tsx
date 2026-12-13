export type PieSegment = {
    label: string;
    value: number;
    color: string;
};

/**
 * A minimal pie chart built with a CSS conic-gradient — no charting library
 * needed for a couple of segments. `color` is any valid CSS color.
 */
export function PieChart({ segments, size = 140 }: { segments: PieSegment[]; size?: number }) {
    const total = segments.reduce((sum, segment) => sum + segment.value, 0) || 1;

    let cursor = 0;
    const stops = segments.map((segment) => {
        const start = (cursor / total) * 360;
        cursor += segment.value;
        const end = (cursor / total) * 360;

        return `${segment.color} ${start}deg ${end}deg`;
    });

    return (
        <div className="flex items-center gap-4">
            <div
                className="dark:ring-dark-500 shrink-0 rounded-full ring-1 ring-gray-200"
                style={{ width: size, height: size, background: `conic-gradient(${stops.join(', ')})` }}
                role="img"
                aria-label={segments.map((s) => `${s.label}: ${s.value}`).join(', ')}
            />
            <ul className="space-y-1.5">
                {segments.map((segment) => (
                    <li key={segment.label} className="flex items-center gap-2 text-sm">
                        <span className="size-2.5 shrink-0 rounded-full" style={{ backgroundColor: segment.color }} />
                        <span className="dark:text-dark-300 text-gray-600">{segment.label}</span>
                        <span className="dark:text-dark-100 font-medium text-gray-800">{segment.value}%</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}
