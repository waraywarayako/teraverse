import { integer } from './config.js';
import { basisPoints } from './economy.js';

// Simulated cash is held separately from TG. No provider endpoints exist in this build.
export class SandboxTreasury {
  collectedCentavos = 0;
  spentCentavos = 0;
  retainedCentavos = 0;
  uncommittedCentavos = 0;
  committedCentavos = 0;
  unpaidExpensesCentavos = 0;
  #keys = new Map();

  settleMonth(key, collected, expense, allocationBasisPoints) {
    if (this.#keys.has(key)) {
      if (this.#keys.get(key) === JSON.stringify([collected, expense, allocationBasisPoints])) return false;
      throw new Error(`conflicting idempotency key: ${key}`);
    }
    integer(collected, 'collected'); integer(expense, 'expense'); integer(allocationBasisPoints, 'allocationBasisPoints');
    if (allocationBasisPoints > 10_000) throw new RangeError('invalid allocation');
    const due = integer(expense + this.unpaidExpensesCentavos, 'total expenses due');
    const expensePaid = Math.min(due, integer(collected + this.retainedCentavos, 'cash available'));
    const fromRetained = Math.max(0, expensePaid - collected);
    const surplus = Math.max(0, collected - expensePaid);
    const allocated = basisPoints(surplus, allocationBasisPoints);
    const nextCollected = integer(this.collectedCentavos + collected, 'collected');
    const nextSpent = integer(this.spentCentavos + expensePaid, 'spent');
    const nextRetained = integer(this.retainedCentavos - fromRetained + surplus - allocated, 'retained');
    const nextUncommitted = integer(this.uncommittedCentavos + allocated, 'uncommitted');
    this.collectedCentavos = nextCollected;
    this.spentCentavos = nextSpent;
    this.retainedCentavos = nextRetained;
    this.uncommittedCentavos = nextUncommitted;
    this.unpaidExpensesCentavos = due - expensePaid;
    this.#keys.set(key, JSON.stringify([collected, expense, allocationBasisPoints]));
    return true;
  }

  quoteRate(eligibleCirculationTG, pressureFraction, capCentavosPerMillionTG) {
    integer(eligibleCirculationTG, 'eligibleCirculationTG'); integer(capCentavosPerMillionTG, 'capCentavosPerMillionTG');
    if (!Number.isFinite(pressureFraction) || pressureFraction < 0) throw new RangeError('invalid pressure');
    if (!eligibleCirculationTG || !this.uncommittedCentavos) return null;
    const raw = this.uncommittedCentavos * 1_000_000 / eligibleCirculationTG / (1 + pressureFraction);
    const rate = Math.min(capCentavosPerMillionTG, Math.floor(raw));
    return rate > 0 ? rate : null;
  }

  commit(key, amountCentavos) {
    if (this.#keys.has(key)) {
      if (this.#keys.get(key) === JSON.stringify([amountCentavos])) return false;
      throw new Error(`conflicting idempotency key: ${key}`);
    }
    integer(amountCentavos, 'amountCentavos', 1);
    if (amountCentavos > this.uncommittedCentavos) throw new RangeError('unfunded commitment');
    const nextCommitted = integer(this.committedCentavos + amountCentavos, 'committed');
    this.uncommittedCentavos -= amountCentavos;
    this.committedCentavos = nextCommitted;
    this.#keys.set(key, JSON.stringify([amountCentavos]));
    return true;
  }

  reconcile() {
    if (this.collectedCentavos !== this.spentCentavos + this.retainedCentavos + this.uncommittedCentavos + this.committedCentavos) throw new Error('treasury reconciliation failed');
    return true;
  }
}
