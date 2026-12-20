import { closeSync, copyFileSync, existsSync, openSync, readFileSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

const server = fileURLToPath(new URL('../server/', import.meta.url));
const envPath = fileURLToPath(new URL('../server/.env', import.meta.url));
const examplePath = fileURLToPath(new URL('../server/.env.example', import.meta.url));
const databasePath = fileURLToPath(new URL('../server/database/database.sqlite', import.meta.url));

if (!existsSync(fileURLToPath(new URL('../server/vendor/autoload.php', import.meta.url)))) {
  throw new Error('Install server dependencies first: cd server && composer install --no-interaction');
}
if (!existsSync(envPath)) copyFileSync(examplePath, envPath);

const env = readFileSync(envPath, 'utf8');
if (!/^APP_ENV=local\s*$/m.test(env) || !/^DB_CONNECTION=sqlite\s*$/m.test(env)) {
  throw new Error('setup:server only supports a local SQLite .env; review your existing settings manually');
}

function artisan(...args) {
  const result = spawnSync('php', ['artisan', ...args], { cwd: server, stdio: 'inherit' });
  if (result.error) throw result.error;
  if (result.status !== 0) throw new Error(`php artisan ${args[0]} failed with exit code ${result.status}`);
}

if (!/^APP_KEY=\S+\s*$/m.test(env)) artisan('key:generate', '--no-interaction');
if (!existsSync(databasePath)) closeSync(openSync(databasePath, 'a'));
artisan('migrate', '--no-interaction');
console.log('Local TerraVerse API database is ready. No production service was changed.');
