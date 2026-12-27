import { createContext, useContext, useEffect, useState, type ReactNode } from 'react';
import { metaApi } from '../api';
import type { Currency } from '../types/domain';
import { formatMoney } from '../utils/format';

interface CurrencyCtx {
  currencies: Currency[];
  currency: Currency;
  setCurrencyCode: (code: string) => void;
  format: (cents: number | null | undefined) => string;
}

const FALLBACK: Currency = {
  code: 'EUR',
  name: 'Euro',
  symbol: '€',
  rate_from_eur: 1,
  decimal_places: 2,
  is_default: true,
};

const CurrencyContext = createContext<CurrencyCtx>({
  currencies: [FALLBACK],
  currency: FALLBACK,
  setCurrencyCode: () => {},
  format: (cents) => formatMoney(cents, FALLBACK),
});

export function CurrencyProvider({ children }: { children: ReactNode }) {
  const [currencies, setCurrencies] = useState<Currency[]>([FALLBACK]);
  const [code, setCode] = useState<string>(() => localStorage.getItem('eneb_currency') || 'EUR');

  useEffect(() => {
    metaApi
      .getCurrencies()
      .then((res) => {
        if (res.currencies.length > 0) setCurrencies(res.currencies);
      })
      .catch(() => {});
  }, []);

  const currency = currencies.find((c) => c.code === code) || currencies[0] || FALLBACK;

  const setCurrencyCode = (next: string) => {
    setCode(next);
    localStorage.setItem('eneb_currency', next);
  };

  const format = (cents: number | null | undefined) => formatMoney(cents, currency);

  return (
    <CurrencyContext.Provider value={{ currencies, currency, setCurrencyCode, format }}>
      {children}
    </CurrencyContext.Provider>
  );
}

export function useCurrency() {
  return useContext(CurrencyContext);
}
