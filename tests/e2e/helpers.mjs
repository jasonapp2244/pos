import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');

export function env(key) {
  const text = fs.readFileSync(path.join(root, '.env'), 'utf8');
  const m = text.match(new RegExp(`^${key}=(.*)$`, 'm'));
  return m ? m[1].trim().replace(/^"|"$/g, '') : '';
}

export const ADMIN_PATH = '/' + env('ADMIN_PATH');
export const ADMIN_EMAIL = env('ADMIN_EMAIL');
export const ADMIN_PASSWORD = env('ADMIN_PASSWORD');

/** A throwaway address on the admin's mailbox, e.g. name+e2e123@domain (no real address in the repo). */
export function alias(tag) {
  const [local, domain] = ADMIN_EMAIL.split('@');
  return `${local}+${tag}@${domain}`;
}

export function originalUrl(name) {
  return 'file:///' + path.join(root, 'docs', 'original', name).replace(/\\/g, '/');
}

export async function login(page, email, password) {
  await page.goto('/login');
  await page.fill('#email', email);
  await page.fill('#password', password);
  await Promise.all([page.waitForNavigation(), page.click('button[type=submit]')]);
}
