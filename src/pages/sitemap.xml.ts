import type { APIRoute } from 'astro';
import { getPaths } from '../content/site';

export const GET: APIRoute = async ({ site }) => {
  if (!site) return new Response('', { status: 404 });

  const urls = (await getPaths()).map(path => `<url><loc>${new URL(path, site)}</loc></url>`).join('');
  return new Response(`<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${urls}</urlset>`, {
    headers: { 'Content-Type': 'application/xml; charset=utf-8' },
  });
};
