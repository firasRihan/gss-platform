import type { APIRoute } from 'astro';
import { contentHeaders, getContent, imageExtensions, imageSlots, type CmsImage } from '../../content/site';

const maxBytes = 12 * 1024 * 1024;

export async function getStaticPaths() {
  const content = await getContent();
  return Object.entries(content).flatMap(([key, entry]) => imageSlots.flatMap(slot => {
    const image = entry.images?.[slot];
    return image ? [{ params: { placement: `${key}-${slot}`, extension: imageExtensions[image.mime] }, props: { image } }] : [];
  }));
}

export const GET: APIRoute = async ({ props, params }) => {
  const match = /^(?<key>[a-z0-9]+(?:-[a-z0-9]+)*)-(?<slot>main|detail)$/.exec(params.placement ?? '');
  if (!match?.groups) return new Response(null, { status: 404 });
  const { key, slot } = match.groups;
  const image: CmsImage | undefined = import.meta.env.DEV
    ? (await getContent())[key]?.images?.[slot as (typeof imageSlots)[number]]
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
