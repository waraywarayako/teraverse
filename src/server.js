import http from 'node:http';
import { readFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { runSimulation } from './simulation.js';
import { compareSimulation } from './comparison.js';

const htmlPath = fileURLToPath(new URL('../public/index.html', import.meta.url));

export function createSandboxServer() {
  return http.createServer(async (req, res) => {
    try {
      if (req.method === 'GET' && req.url === '/') {
        const html = await readFile(htmlPath);
        res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store', 'X-Content-Type-Options': 'nosniff' });
        res.end(html);
      } else if (req.method === 'POST' && ['/api/simulate', '/api/compare'].includes(req.url ?? '')) {
        if (req.headers['content-type'] !== 'application/json') throw new Error('Content-Type must be application/json');
        const chunks = [];
        let size = 0;
        for await (const chunk of req) {
          size += chunk.length;
          if (size > 16_384) throw new Error('Request too large');
          chunks.push(chunk);
        }
        const body = JSON.parse(Buffer.concat(chunks).toString('utf8'));
        if (!body || typeof body !== 'object' || Array.isArray(body)) throw new Error('JSON object required');
        for (const key of Object.keys(body)) if (!['players', 'months', 'seed', 'scenario', 'config'].includes(key)) throw new Error(`Unknown option: ${key}`);
        const result = req.url === '/api/compare' ? compareSimulation(body) : runSimulation(body);
        res.writeHead(200, { 'Content-Type': 'application/json; charset=utf-8', 'Cache-Control': 'no-store', 'X-Content-Type-Options': 'nosniff' });
        res.end(JSON.stringify(result));
      } else {
        res.writeHead(404, { 'Content-Type': 'application/json' });
        res.end(JSON.stringify({ error: 'Not found' }));
      }
    } catch (error) {
      if (!res.headersSent) res.writeHead(400, { 'Content-Type': 'application/json; charset=utf-8' });
      res.end(JSON.stringify({ error: error.message }));
    }
  });
}

if (process.argv[1] && fileURLToPath(import.meta.url) === fileURLToPath(new URL(`file:///${process.argv[1].replaceAll('\\', '/')}`))) {
  const port = Number(process.env.TERRAVERSE_SANDBOX_PORT ?? 4173);
  if (!Number.isInteger(port) || port < 1 || port > 65535) throw new Error('Invalid sandbox port');
  createSandboxServer().listen(port, '127.0.0.1', () => console.log(`TerraVerse sandbox: http://127.0.0.1:${port}`));
}
