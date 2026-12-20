import { integer } from './config.js';

export function basisPoints(amount, rate) {
  integer(amount, 'amount'); integer(rate, 'rate');
  if (rate > 10_000) throw new RangeError('rate cannot exceed 100%');
  const result = (BigInt(amount) * BigInt(rate) + 5_000n) / 10_000n;
  if (result > BigInt(Number.MAX_SAFE_INTEGER)) throw new RangeError('amount overflow');
  return Number(result);
}

// Marginal bands: 0–100k: 0%, 100k–1M: 2%, 1M–5M: 5%, 5M–10M: 8%, above: 12%.
export function incomeTax(taxableProfitTG) {
  integer(taxableProfitTG, 'taxableProfitTG');
  let remaining = taxableProfitTG;
  let previous = 0;
  let tax = 0;
  for (const [ceiling, rate] of [[100_000, 0], [1_000_000, 200], [5_000_000, 500], [10_000_000, 800], [Number.MAX_SAFE_INTEGER, 1_200]]) {
    const slice = Math.min(remaining, ceiling - previous);
    tax += basisPoints(slice, rate);
    remaining -= slice;
    previous = ceiling;
    if (remaining === 0) break;
  }
  return tax;
}

export function marketReference({ base, demand, supply, floor, ceiling, exponent = 0.8, previous, maxChangeFraction = 0.2 }) {
  for (const [name, value] of Object.entries({ base, demand, supply, floor, ceiling })) integer(value, name);
  if (floor > base || base > ceiling) throw new RangeError('invalid price bounds');
  if (typeof exponent !== 'number' || exponent < 0 || exponent > 1 || !Number.isFinite(exponent)) throw new RangeError('invalid exponent');
  const raw = Math.max(floor, Math.min(ceiling, base * Math.pow(demand / Math.max(supply, 1), exponent)));
  let limited = raw;
  if (previous !== undefined) {
    integer(previous, 'previous');
    if (maxChangeFraction < 0 || maxChangeFraction > 1) throw new RangeError('invalid change bound');
    limited = Math.max(previous * (1 - maxChangeFraction), Math.min(previous * (1 + maxChangeFraction), raw));
  }
  return { raw: Number(raw.toFixed(2)), priceTG: Math.max(floor, Math.min(ceiling, Math.round(limited))) };
}

export function requiredOperatingReserve(parts, balanceTG, eligibleTG = 0) {
  integer(balanceTG, 'balanceTG'); integer(eligibleTG, 'eligibleTG');
  if (eligibleTG > balanceTG) throw new RangeError('eligible balance exceeds total');
  const requiredTG = Object.entries(parts).reduce((sum, [name, amount]) => sum + integer(amount, name), 0);
  integer(requiredTG, 'requiredTG');
  const freeTG = Math.max(0, balanceTG - requiredTG);
  return { parts: { ...parts }, requiredTG, freeTG, candidateTG: Math.min(freeTG, eligibleTG) };
}

// Sandbox-only price-time priority. The buyer pays the resting sell price.
export function matchOrders(buys, sells) {
  const validate = (order) => {
    if (typeof order.id !== 'string' || !order.id || typeof order.owner !== 'string' || !order.owner) throw new TypeError('order ID and owner required');
    integer(order.quantity, 'quantity', 1); integer(order.priceTG, 'priceTG', 1);
  };
  buys.forEach(validate); sells.forEach(validate);
  const ids = [...buys, ...sells].map(order => order.id);
  if (new Set(ids).size !== ids.length) throw new Error('duplicate order ID');
  for (const buy of buys) if (buy.budgetTG !== undefined) integer(buy.budgetTG, 'budgetTG');
  const bid = buys.map(o => ({ ...o, remaining: o.quantity })).sort((a, b) => b.priceTG - a.priceTG || a.id.localeCompare(b.id));
  const ask = sells.map(o => ({ ...o, remaining: o.quantity })).sort((a, b) => a.priceTG - b.priceTG || a.id.localeCompare(b.id));
  const fills = [];
  for (const b of bid) {
    for (const s of ask) {
      if (!b.remaining || s.priceTG > b.priceTG) break;
      if (!s.remaining || b.owner === s.owner) continue;
      const quantity = Math.min(b.remaining, s.remaining, Math.floor((b.budgetTG ?? Number.MAX_SAFE_INTEGER) / s.priceTG));
      if (quantity <= 0) break;
      const totalTG = quantity * s.priceTG;
      integer(totalTG, 'trade total');
      fills.push({ buyId: b.id, sellId: s.id, buyer: b.owner, seller: s.owner, quantity, priceTG: s.priceTG, totalTG });
      b.remaining -= quantity; s.remaining -= quantity;
      if (b.budgetTG !== undefined) b.budgetTG -= totalTG;
    }
  }
  return { fills, unfilledBuy: bid.filter(o => o.remaining), unfilledSell: ask.filter(o => o.remaining) };
}
