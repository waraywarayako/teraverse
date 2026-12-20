import { integer } from './config.js';

// Signed zero-sum journal. Only the named issuer may go negative; all other accounts are finite.
export class Ledger {
  #balances = new Map([['issuer', 0]]);
  #journal = [];
  #keys = new Map();
  #reversed = new Map();
  #issuanceCapTG;

  constructor(issuanceCapTG = 0) { this.#issuanceCapTG = integer(issuanceCapTG, 'issuanceCapTG'); }

  balance(account) { return this.#balances.get(account) ?? 0; }
  entries() { return this.#journal.slice(); }
  balances() { return Object.fromEntries(this.#balances); }
  circulation() { return [...this.#balances].filter(([name]) => name !== 'issuer').reduce((sum, [, value]) => sum + value, 0); }

  post(key, reason, postings) { return this.#post(key, reason, postings, false); }

  #post(key, reason, postings, allowIssuance) {
    if (typeof key !== 'string' || !key || typeof reason !== 'string' || !reason) throw new TypeError('key and reason required');
    const existing = this.#keys.get(key);
    if (existing) {
      if (existing.reason === reason && JSON.stringify(existing.postings) === JSON.stringify(postings)) return false;
      throw new Error(`conflicting idempotency key: ${key}`);
    }
    if (!Array.isArray(postings) || postings.length < 2) throw new TypeError('at least two postings required');
    const changes = new Map();
    for (const p of postings) {
      if (typeof p.account !== 'string' || !p.account || !Number.isSafeInteger(p.delta)) throw new TypeError('invalid posting');
      if (p.account === 'issuer' && p.delta < 0 && !allowIssuance) throw new Error('issuer debit requires capped issue operation');
      const nextDelta = (changes.get(p.account) ?? 0) + p.delta;
      if (!Number.isSafeInteger(nextDelta)) throw new RangeError('posting overflow');
      changes.set(p.account, nextDelta);
    }
    if ([...changes.values()].reduce((sum, delta) => sum + delta, 0) !== 0) throw new Error('unbalanced journal entry');
    for (const [account, delta] of changes) {
      const next = this.balance(account) + delta;
      if (!Number.isSafeInteger(next) || (account !== 'issuer' && next < 0) || (account === 'issuer' && next < -this.#issuanceCapTG)) throw new RangeError(`insufficient funds, issuance cap or overflow: ${account}`);
    }
    for (const [account, delta] of changes) this.#balances.set(account, this.balance(account) + delta);
    const entry = Object.freeze({ key, reason, postings: Object.freeze(postings.map(p => Object.freeze({ ...p }))) });
    this.#keys.set(key, entry);
    this.#journal.push(entry);
    return true;
  }

  issue(key, to, amount) {
    integer(amount, 'amount', 1);
    if (typeof to !== 'string' || !to || to === 'issuer') throw new Error('invalid issuance destination');
    if (this.#keys.has(key)) return this.#post(key, 'capped issuance', [{ account: 'issuer', delta: -amount }, { account: to, delta: amount }], true);
    if (-this.balance('issuer') + amount > this.#issuanceCapTG) throw new RangeError('issuance cap exceeded');
    return this.#post(key, 'capped issuance', [{ account: 'issuer', delta: -amount }, { account: to, delta: amount }], true);
  }

  transfer(key, from, to, amount, reason) {
    integer(amount, 'amount', 1);
    if (from === to || from === 'issuer' || to === 'issuer') throw new Error('invalid transfer accounts');
    return this.post(key, reason, [{ account: from, delta: -amount }, { account: to, delta: amount }]);
  }

  reverse(key, originalKey) {
    const original = this.#keys.get(originalKey);
    if (!original) throw new Error('unknown original transaction');
    if (this.#reversed.has(originalKey)) {
      if (this.#reversed.get(originalKey) === key) return false;
      throw new Error('transaction already reversed');
    }
    const posted = this.post(key, `reversal:${originalKey}`, original.postings.map(p => ({ account: p.account, delta: -p.delta })));
    if (posted) this.#reversed.set(originalKey, key);
    return posted;
  }

  reconcile() {
    const sum = [...this.#balances.values()].reduce((a, b) => a + b, 0);
    if (sum !== 0 || this.circulation() !== -this.balance('issuer')) throw new Error('ledger reconciliation failed');
    return true;
  }
}
