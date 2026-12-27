import type { Currency } from '../types/domain';

export function formatMoney(cents: number | null | undefined, currency?: Currency): string {
  if (cents === null || cents === undefined) {
    return '—';
  }
  const cur = currency ?? { code: 'EUR', symbol: '€', rate_from_eur: 1, decimal_places: 2, name: 'Euro', is_default: true };
  const value = (cents / 100) * cur.rate_from_eur;
  return `${cur.symbol}${value.toFixed(cur.decimal_places)}`;
}

export function formatDate(iso: string | null | undefined): string {
  if (!iso) return 'TBA';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

export function formatDateTime(iso: string | null | undefined): string {
  if (!iso) return '';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return iso;
  return d.toLocaleString('en-US', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function statusLabel(status: string): string {
  return status.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
}
