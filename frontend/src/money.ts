const formatter = (digits: number) =>
  new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', minimumFractionDigits: digits, maximumFractionDigits: digits });
const whole = formatter(0);
const exact = formatter(2);

/** $50 o $25.50, nunca $25.5. */
export const money = (cents: number) => (cents % 100 === 0 ? whole : exact).format(cents / 100);
export const toCents = (amount: string) => Math.round(Number(amount) * 100);
