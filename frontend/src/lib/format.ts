const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

/** "2026-05-01" becomes "May 2026". Month precision is all the site shows. */
export function monthYear(date: string | null): string {
  if (!date) return '';
  const [year, month] = date.split('-');
  return `${MONTHS[Number(month) - 1] ?? ''} ${year}`.trim();
}

/** "May 2024 to Aug 2024", or "Dec 2025 to Present" for a current role. */
export function period(start: string, end: string | null, current: boolean): string {
  return `${monthYear(start)} to ${current || !end ? 'Present' : monthYear(end)}`;
}

export const initials = (name: string): string => name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('');

/** "Denis Kombe Karisa" becomes "Denis Kombe" for compact spaces. */
export const shortName = (name: string): string => name.split(/\s+/).slice(0, 2).join(' ');
