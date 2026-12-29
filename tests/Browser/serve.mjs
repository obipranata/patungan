import { randomBytes } from 'node:crypto';
import { execFileSync, spawn } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const dir = mkdtempSync(join(tmpdir(), 'patungan-browser-'));
process.on('exit', () => rmSync(dir, { recursive: true, force: true }));

const env = {
    ...process.env,
    APP_CONFIG_CACHE: join(dir, 'config.php'),
    APP_ENV: 'local',
    APP_DEBUG: 'false',
    APP_URL: 'http://127.0.0.1:8731',
    APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: join(dir, 'test.sqlite'),
    DB_URL: '',
    SESSION_DRIVER: 'database',
    SESSION_DOMAIN: 'null',
    SESSION_SECURE_COOKIE: 'false',
    CACHE_STORE: 'database',
    GEMINI_API_KEY: '',
};

writeFileSync(env.DB_DATABASE, '');
execFileSync('php', ['artisan', 'migrate', '--no-interaction', '--seed', '--seeder=Tests\\Browser\\ExpiredBillSeeder'], { env, stdio: 'inherit' });
const server = spawn('php', [
    '-S', '127.0.0.1:8731', '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
], { env, cwd: 'public', stdio: ['ignore', 'ignore', 'inherit'] });
process.on('SIGTERM', () => server.kill());
server.on('exit', code => { process.exitCode = code ?? 0; });
