import type { APIRoute } from 'astro';
import { contentHeaders, getContent, imageExtensions, imageSlots, type CmsImage } from '../../content/site';

const maxBytes = 12 * 1024 * 1024;

export async function getStaticPaths() {
  const content = await getContent();
  return Object.entries(content).flatMap(([key, entry]) => [
    ...imageSlots.map(slot => ({ slot, image: entry.images?.[slot] })),
    ...(entry.certifications ?? []).map(({ image }, index) => ({ slot: 'certificate-' + index, image })),
    ...(entry.gallery ?? []).map(image => ({ slot: 'gallery-' + image.id, image })),
  ].flatMap(({ slot, image }) => {
    return image ? [{ params: { placement: `${key}-${slot}`, extension: imageExtensions[image.mime] }, props: { image } }] : [];
  }));
}

export const GET: APIRoute = async ({ props, params }) => {
  const match = /^(?<key>[a-z0-9]+(?:-[a-z0-9]+)*)-(?<slot>main|detail|direction|sorting|materials|(?:gallery|certificate)-[0-9]+)$/.exec(params.placement ?? '');
  if (!match?.groups) return new Response(null, { status: 404 });
  const { key, slot } = match.groups;
  const entry = import.meta.env.DEV ? (await getContent())[key] : undefined;
  const image: CmsImage | undefined = entry
    ? slot.startsWith('certificate-') ? entry.certifications?.[Number(slot.slice(12))]?.image
      : slot.startsWith('gallery-') ? entry.gallery?.find(item => 'gallery-' + item.id === slot)
      : entry.images?.[slot as (typeof imageSlots)[number]]
    : props.image;
  if (!image || imageExtensions[image.mime] !== params.extension) return new Response(null, { status: 404 });
  const response = await fetch(image.url, {
    headers: contentHeaders(),
    redirect: 'error',
    signal: AbortSignal.timeout(20_000),
  });
  if (!response.ok || response.headers.get('Content-Type')?.split(';')[0] !== image.mime || !response.body) {
    throw new Error(`WordPress image ${image.id} could not be copied.`);
  }
  const chunks: Uint8Array[] = [];
  let length = 0;
  const reader = response.body.getReader();
  try {
    while (true) {
      const { value, done } = await reader.read();
      if (done) break;
      length += value.byteLength;
      if (length > maxBytes) {
        await reader.cancel();
        throw new Error(`WordPress image ${image.id} exceeds 12 MiB.`);
      }
      chunks.push(value);
    }
  } finally {
    reader.releaseLock();
  }
  if (!length) throw new Error(`WordPress image ${image.id} is empty.`);
  return new Response(Buffer.concat(chunks), { headers: { 'Content-Type': image.mime } });
};
