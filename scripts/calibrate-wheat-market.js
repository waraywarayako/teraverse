import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { calibrateWheatBand } from '../src/market-calibration.js';

try {
  const serverDirectory = fileURLToPath(new URL('../server/', import.meta.url));
  const raw = execFileSync('php', ['artisan', 'market:export-wheat-rules'], {
    cwd: serverDirectory, encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe']
  });
  console.log(JSON.stringify(calibrateWheatBand(JSON.parse(raw)), null, 2));
} catch (error) {
  console.error(`Market calibration failed: ${error.message}`);
  process.exitCode = 1;
}
