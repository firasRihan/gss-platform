import { defineConfig } from 'astro/config';

const site = process.env.GSS_SITE_URL;
const editorOrigin = process.env.GSS_EDITOR_ORIGIN;
const localContactKey = process.env.GSS_LOCAL_CONTACT_KEY;
if (editorOrigin && (site || !/^(https:\/\/[a-z0-9.-]+(?::\d+)?|http:\/\/127\.0\.0\.1:\d+)$/i.test(editorOrigin))) {
  throw new Error('The visual editor requires a private preview and an exact WordPress origin.');
}
if (site && new URL(site).origin !== site) {
  throw new Error('GSS_SITE_URL must be an origin without a path or trailing slash.');
}
if (site && process.env.GSS_REQUIRE_CMS !== '1') {
  throw new Error('An indexable site build requires GSS_REQUIRE_CMS=1.');
}
if (process.env.GSS_REQUIRE_CMS === '1' && !site?.startsWith('https://')) {
  throw new Error('Production builds require an HTTPS GSS_SITE_URL.');
}

const localContact = {
  name: 'gss-local-contact',
  hooks: {
    'astro:config:setup'({ command, updateConfig }) {
      if (command !== 'dev' || !localContactKey || site) return;
      if (localContactKey.length < 32) throw new Error('GSS_LOCAL_CONTACT_KEY must be at least 32 characters.');
      const contactProxy = {
        target: 'http://127.0.0.1:8086',
        changeOrigin: true,
        proxyTimeout: 10_000,
        rewrite: path => '/?rest_route=/gss/v1/' + (path === '/api/applications/' ? 'applications' : 'contact'),
        bypass(request) {
          const { host, origin, 'content-type': contentType, 'content-length': contentLength } = request.headers;
          if (request.method !== 'POST' || !contentType
            || !['127.0.0.1', '::1', '::ffff:127.0.0.1'].includes(request.socket.remoteAddress)
            || !/^(gss\.localhost|localhost|127\.0\.0\.1):\d+$/.test(host ?? '') || origin !== `http://${host}`) return false;

          // Forward the body and only the headers needed by the local WordPress endpoint.
          request.headers = {
            'content-type': contentType,
            ...(contentLength ? { 'content-length': contentLength } : {}),
            origin: 'http://gss.localhost:4321',
            'x-gss-contact-key': localContactKey,
          };
        },
      };
      updateConfig({ vite: { server: { proxy: { '^/api/(contact|applications)/$': contactProxy } } } });
    },
  },
};

export default defineConfig({
  site,
  integrations: [localContact, ...(editorOrigin ? [{
    name: 'gss-live-editor-preview',
    hooks: {
      'astro:config:setup'({ command, updateConfig }) {
        if (command !== 'dev') return;
        updateConfig({ integrations: [{
          name: 'gss-refresh-cms-routes',
          hooks: {
            'astro:route:setup'({ route }) {
              if (['src/pages/index.astro', 'src/pages/[...slug].astro', 'src/pages/gss-media/[placement].[extension].ts'].includes(route.component)) {
                route.prerender = false;
              }
            },
          },
        }] });
      },
    },
  }] : [])],
  redirects: { '/sustainability/': '/esg/' },
  trailingSlash: 'always',
  build: { inlineStylesheets: 'never' },
  vite: editorOrigin ? { server: { headers: { 'Content-Security-Policy': `frame-ancestors ${editorOrigin}` } } } : undefined,
  devToolbar: { enabled: false },
});
