/**
 * A flat, uniformly-truncated preview of a note's rich-text body — stripped
 * of markup so a bulleted list and a plain paragraph clip the same way,
 * with a trailing ellipsis whenever it was cut short.
 */
export function previewText(html: string | null, maxLength = 140): string {
    if (!html) {
        return '';
    }

    const flat = html
        .replace(/<\/(p|li|h[1-6])>/gi, '$& ')
        .replace(/<[^>]+>/g, '')
        .replace(/\s+/g, ' ')
        .trim();

    return flat.length > maxLength ? `${flat.slice(0, maxLength).trimEnd()}…` : flat;
}
