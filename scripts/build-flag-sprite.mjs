import { readdir, readFile, mkdir, writeFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = dirname(fileURLToPath(import.meta.url));
const flagsDirectory = join(root, '..', 'node_modules', 'flag-icons', 'flags', '4x3');
const output = join(root, '..', 'public', 'assets', 'flags.svg');
const names = (await readdir(flagsDirectory)).filter(name => name.endsWith('.svg')).sort();
const symbols = [];

for (const name of names) {
  const source = await readFile(join(flagsDirectory, name), 'utf8');
  const rootTag = source.match(/<svg\b([^>]*)>/s)?.[1];
  const viewBox = rootTag?.match(/\bviewBox="([^"]+)"/)?.[1];
  const body = source.match(/<svg\b[^>]*>([\s\S]*)<\/svg>/)?.[1];
  if (!viewBox || body === undefined) continue;

  const id = name.slice(0, -4);
  symbols.push(`<symbol id="flag-${id}" viewBox="${viewBox}">${body}</symbol>`);
}

await mkdir(dirname(output), { recursive: true });
await writeFile(output, `<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">${symbols.join('')}</svg>\n`);
