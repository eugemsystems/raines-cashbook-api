const DIVISIONS: { amount: number; unit: Intl.RelativeTimeFormatUnit }[] = [
  { amount: 60, unit: "seconds" },
  { amount: 60, unit: "minutes" },
  { amount: 24, unit: "hours" },
  { amount: 7, unit: "days" },
  { amount: 4.34524, unit: "weeks" },
  { amount: 12, unit: "months" },
  { amount: Number.POSITIVE_INFINITY, unit: "years" },
];

/**
 * Formats a date/timestamp as a locale-aware relative time string
 * (e.g. "3 hours ago"), using the native Intl.RelativeTimeFormat API.
 */
export function formatRelativeTime(
  time: string | number | Date,
  locale?: string,
): string {
  const date = time instanceof Date ? time : new Date(time);
  let duration = (date.getTime() - Date.now()) / 1000;

  for (const division of DIVISIONS) {
    if (Math.abs(duration) < division.amount) {
      return new Intl.RelativeTimeFormat(locale, { numeric: "auto" }).format(
        Math.round(duration),
        division.unit,
      );
    }
    duration /= division.amount;
  }

  return new Intl.RelativeTimeFormat(locale, { numeric: "auto" }).format(
    Math.round(duration),
    "years",
  );
}
