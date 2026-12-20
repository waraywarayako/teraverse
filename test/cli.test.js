import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../', import.meta.url));

test('CLI compares configurable scenarios and exports month CSV', () => {
  const output = execFileSync(process.execPath, ['src/cli.js', '--players', '100', '--months', '3', '--seed', '4',
    '--scenario', 'revenue-decline', '--config', 'config/sandbox-quote-demo.json', '--compare', 'baseline', '--format', 'csv'],
  { cwd: root, encoding: 'utf8' });
  const lines = output.trim().split(/\r?\n/);
  assert.equal(lines.length, 4);
  assert.match(lines[0], /delta_uncommittedCashCentavos/);
  assert.ok(lines.slice(1).every(line => line.split(',').length === lines[0].split(',').length));
});
