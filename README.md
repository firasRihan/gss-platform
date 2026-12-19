# GSS website

The public site is a static Astro and TypeScript build. WordPress is the content-management backend and uses Oracle MySQL 8.4 LTS. [AGENTS.md](AGENTS.md) governs the stack, security and release. [DESIGN.md](DESIGN.md) records the visual direction and design tools.

## Release updates through cPanel

**Content only** — Publish in [WordPress](https://gss.websitelb.com/cms/). The server checks for edits every two minutes. You can skip Git and cPanel.

**Code changes** — Use these steps for routine website and visual editor updates on the current shared host.

1. Open PowerShell in the project folder. Confirm you are on `main`, review the changed files and make sure the build passes.

   ```powershell
   git status --short --branch
   git diff
   npm run build
   ```

2. If all changes belong in the release, run the commands below. Otherwise, replace `git add .` with `git add -- path/to/file` for each intended file. Check the staged changes for secrets and private files before committing.

   ```powershell
   git add .
   git diff --cached
   git commit -m "Describe your changes"
   git push origin main
   ```

3. Open **cPanel → Terminal** and run the release script installed on this account.

   ```bash
   bash ~/gss-deploy/release-main.sh
   ```

4. Wait for `Released` and the commit ID. Refresh the [live site](https://gss.websitelb.com/) and check the changed pages. If the script reports `Manual review required`, stop and review the listed files. Dependency, infrastructure and some CMS changes need separate deployment steps.

## Local preview

Use Node.js 22.23.4 or newer. The current build was checked with Node.js 24.

```sh
npm ci
npm run dev
npm run build
```

With the CMS environment unset, Astro previews the draft profile copy in `src/content/site.json`. This mode sets a noindex meta tag and blocks crawlers in `robots.txt`. Keep the preview private.

## WordPress staging and editorial workflow

1. Provision a private WordPress host on supported PHP 8.5 and a private MySQL 8.4 LTS database. Apply the access, patching, backup and monitoring requirements in [AGENTS.md](AGENTS.md).
2. Install `cms/gss-content.php`, `cms/gss-locations.json`, the three `cms/gss-visual-editor.*` files, and `cms/gss-branding.php` in `wp-content/mu-plugins/`. Copy the `cms/gss-branding/` asset directory alongside the PHP file to brand the sign-in screen, admin toolbar and site icon. From the WordPress installation, run `wp eval-file /path/to/checkout/cms/seed.php /path/to/checkout/src/content/site.json`. Import creates drafts and skips already imported slugs. Run it as one operator.
3. In **Website Pages** and **Projects**, editors can change the title, Excerpt and body. Every body section starts with a Heading block followed by one or more Paragraph blocks. The Services page sections also populate the homepage service list. Keep the seeded slugs stable. Case-study routes, media and displayed project figures are reviewed in source control in this phase.
4. Review the copy and verify the draft profile’s claims and photo permissions before publishing. Create a dedicated Subscriber account for the build and issue a WordPress application password. Restrict its network access to the CI runner and protect editor and administrator sessions with MFA.
5. Configure the following variables in the build runner. Keep the application password in the CI secret store.

   | Variable | Value |
   | --- | --- |
   | `GSS_REQUIRE_CMS` | `1` |
   | `GSS_SITE_URL` | Approved public HTTPS origin, without a trailing slash |
   | `GSS_CMS_URL` | Private HTTPS endpoint ending in `/wp-json/gss/v1/content` |
   | `GSS_CMS_USER` | Dedicated Subscriber username |
   | `GSS_CMS_APP_PASSWORD` | Application password for that account |

6. Run `npm run build` and publish only a successful `dist/` artifact. Once an editor publishes a change, run the build and deploy job to update the public site. Keep the prior deploy available for rollback.

The build feed accepts authenticated requests and reads published, non-password-protected entries. A missing or malformed required entry fails the build. HTTPS serves both origins. On the public static host, configure a tested Content Security Policy restricted to same-origin styles, fonts and images, plus HSTS, `X-Content-Type-Options: nosniff` and a referrer policy. Confirm the deployed headers and check the canonical URLs, sitemap, CMS access and rollback in staging.

## Visual editing and photos

- Open **Visual Editor** in WordPress and choose a website page or project. The page picker uses the navigation names. Use the pencils to edit text or select a photo from the Media Library. For projects, **Add text section** beside the supporting photo adds a heading and a rich-text paragraph. Edit a paragraph to format text, create lists or add links. Use **Add figure** beside Location and Scope to enter an optional figure with a unit, caption and count-up setting. Save keeps the entry’s publishing status. Discard restores the last saved version on the canvas.
- **Projects → Add New Project** opens a blank case study in the Visual Editor. Add the title, summary, location and scope, and choose a portfolio category. Add photos and sections as needed, then choose **Save draft**. The draft gets a case-study URL in the CMS-connected preview. Editors with publishing permission can choose **Publish project** after review. The next successful public build adds the project to the portfolio and sitemap.
- Choose JPEG, PNG or WebP photos up to 12 MiB with alternative text. If the site's WordPress upload limit is lower, it also applies. Use photos from the correct project. The public build copies selected photos from the private WordPress uploads location into `dist/gss-media/` and serves them from the public site. Sitewide branding, editorial page routes and sourced profile figures are maintained in the repository.
- For a private editor preview, set `GSS_VISUAL_PREVIEW_ORIGIN` on WordPress to the preview's HTTPS origin and `GSS_EDITOR_ORIGIN` on Astro to the WordPress HTTPS origin. Limit editor-preview access to authorised editors and set its `frame-ancestors` header to the WordPress origin. Give a dedicated preview reader the `gss_read_preview` capability and set `GSS_CMS_PREVIEW=1` and `GSS_CMS_URL` to the private `/wp-json/gss/v1/preview` endpoint. Use that reader's credentials only for the private preview. The loopback development setup uses ports 8086 for WordPress and 4321 for Astro.
- In a CMS-connected development preview, a refresh reads saved WordPress changes. The production build uses the published content feed and updates when a new build is deployed. Keep the draft feed and editor origin variables out of the production build environment.

## Editing website content

- Use the pencils to edit copy and replace photographs. Shared project cards, portfolio images and map entries use their source project. The navigation and its logo stay fixed. Edit the shared closing message, button and footer branding on Home. Edit the public email and social profiles on Contact Us.
- **More text and labels** at the bottom of the editor includes form responses, project card labels, featured project notes and existing project figures. Preserve approved values, units and capacity qualifiers. For a formatted case-study paragraph, select text and choose **Font**. Murecho is bundled, and the other fonts use local system fonts with generic fallbacks.
- **Supporting photos** on a project lets you add, reorder and remove extra images after its first supporting photo. You can also choose several photos from the supporting photo pencil. Supply alternative text in the Media Library. Each additional slide has an editable caption that defaults to the alternative text. One photo displays without carousel controls.
- **Map locations** on each project accepts location names and decimal latitude and longitude. Add, edit, reorder or remove locations and save. An explicitly empty list removes that project from both maps. Rebuild to see changes on Home and Projects. Only published projects enter the public maps.
- **ESG → Certifications** accepts a name, explanatory text and an optional A4 scan in JPEG, PNG or WebP. The longer edge determines orientation. The site copies the scan into the public build, so only attach approved public documents. When there are no entries, the section offers a contact link.
- Deploy the Astro and CMS changes together. Include gss-locations.json alongside gss-content.php on the private host. Stage and verify the copy, images, editor saves and form submissions before releasing the static build.

### Location data

The initial map uses the project localities in the company profile, rounded city or area positions, and the GeoNames entries for [Haret el Aamroussiyé](https://www.geonames.org/280511/) and [Nahr el Ghadir](https://www.geonames.org/6273712/). These are approximate. Confirm exact coordinates before using the map for directions. The interactive MapLibre map loads vector tiles from [OpenFreeMap](https://openfreemap.org/quick_start/). The custom Positron style removes non-country symbol layers. Keep the attribution visible and allow HTTPS connections and images from tiles.openfreemap.org in the content security policy, with same-origin workers. In the Projects visual editor, More text and labels contains Map country labels (Show or Hide) and Map country overrides (one exact English country name followed by = and the replacement per line, or =- to hide). Both public maps share these settings.

## Careers and CVs

CV intake is enabled by default for connected builds. Before release, verify the applicant notice, retention and backup handling, protected upload route and scanning. The previous GSS_ACCEPT_APPLICATIONS setting is retired. To pause intake, set `GSS_PAUSE_APPLICATIONS=1` in WordPress first, then set it in the build environment and rebuild. To resume, unset the new variable in both and rebuild. Disconnected previews and the Visual Editor disable submissions.

1. Upgrade the content, visual editor and requests plugins together. Rerun the seed command above to add Careers as a draft. Review the text and team photo and publish Careers in Website Pages before the first production build that includes this route.
2. Run the requests schema upgrade below to create the private applications table. Enable PHP Fileinfo, allow 2 MiB uploads and set the POST body limit above 2 MiB for multipart overhead. Configure the applications gateway route described below. Keep upload bodies and queries containing applicant data out of logs.
3. In **Visual Editor → Careers → Manage jobs**, choose **Add job** and enter the title, location, description and requirements. Check **Open for applications**, choose **Update preview**, then **Save changes**. Publishing permission is required. Leave the box unchecked to save a hidden listing. Uncheck it and save to stop accepting applications immediately. The next successful build updates the public listing. General applications stay available when there are no openings.
4. In **Applications**, authorized staff can download a PDF or permanently delete the submission and its CV. Administrators receive the gss_read_applications capability during installation. Grant it only to designated recruiting staff. Applications stay in private MySQL, outside the media library and build feed. No email notification or automatic expiry is configured.
5. Before opening recruitment, agree on applicant notice, retention and backup handling with GSS. Configure private malware scanning before staff open downloaded files. Test both application types in staging, including access denial, file download, deletion, closed roles and oversized files. A disconnected static preview disables submissions.

## Contact requests

For local testing, run WordPress on `127.0.0.1:8086` with the requests plugin active. Set its `GSS_CONTACT_ORIGIN` to `http://gss.localhost:4321`. Give WordPress `GSS_CONTACT_SHARED_KEY` and the Astro development process `GSS_LOCAL_CONTACT_KEY` with the same local-only secret of at least 32 characters. Start the site with `npm run dev`, then open [Contact Us](http://gss.localhost:4321/contact/). Test submissions appear in the local WordPress **Requests** menu.

1. Copy `cms/gss-requests.php` to `wp-content/plugins/gss-requests/gss-requests.php` on the existing private WordPress host and activate it with `wp plugin activate gss-requests`. Activation creates the requests table in the WordPress MySQL database and grants access to Administrators. When updating an active plugin, run `wp eval 'if ( ! gss_requests_install() ) WP_CLI::error( "Could not upgrade the requests table." );'` before deploying the public form. Grant `gss_read_requests` to other named staff only when they are authorised to read enquiries.
2. Give the WordPress PHP process `GSS_CONTACT_ORIGIN` (the exact public HTTPS origin used for `GSS_SITE_URL`) and `GSS_CONTACT_SHARED_KEY` (a random secret of at least 32 characters, kept in the host secret store).
3. Proxy `POST /api/contact/` and `POST /api/applications/` on the public domain to `/wp-json/gss/v1/contact` and `/wp-json/gss/v1/applications` respectively on the private WordPress origin. Use the rate-limited [Nginx example](cms/contact-nginx.conf.example) or equivalent rules in the existing gateway. Replace the example upstream and CA bundle path. Mount a protected include containing `proxy_set_header X-GSS-Contact-Key "<shared key>";`, where the key matches the PHP environment. The public client has no credentials. Allow the gateway to access only these two WordPress endpoints, and keep the rest of WordPress under the existing private access policy.
4. Allow same-origin connections in the public site's CSP. Test a staging submission, retry its request ID to confirm it produces one stored entry, and verify it appears under **Requests** in WordPress. Check that users without the Requests permission cannot see it. The local static preview displays the form in preview mode and does not transmit submissions.

The gateway limits request size and frequency, and WordPress verifies the origin and gateway key before reading or writing data. Open **Requests** in the WordPress sidebar and select a name to see the enquiry, including its phone number when provided. The form stores the submitted fields, receipt timestamp and request identifier. Grant access and set the retention period with GSS before launch. Saving a request currently queues no email and sends no notification.

## Draft profile sources

| Website material | Draft PDF pages |
| --- | --- |
| Company, approach, mission and partnership | 3–5, 35–36 |
| Services | 6–9, 35 |
| Sustainability and contact | 34, 37 |
| Al Ghadir landfill | 11–13 |
| Saida rehabilitation | 14–17 |
| Beirut and Mount Lebanon waste treatment, including the Karantina and Amroussieh portfolio reference | 10, 18–22 |
| Amroussieh sorting plant | 23–26 |
| Coral composting plant | 27–29 |
| Baalbek sorting plant | 30–31 |
| Ghadir composting plant | 32–33 |

The project images are from those case-study sections. The additional case-study photographs use pages 12 (Al Ghadir), 15 (Saida), 21 (Beirut and Mount Lebanon), 26 (Amroussieh), 28 (Coral), 31 (Baalbek) and 33 (Ghadir composting). The operations team photo is from page 37. Contact uses the profile’s supplied email. Draft contract values and placeholder contact fields are omitted pending approval.

Project photographs use the embedded originals from the PDF, resampled to 1,400 or 1,800 pixels wide with light sharpening. The site serves high-quality WebP with 900-pixel variants for smaller displays.

The six reconstructed WebP files retain the `-ai-reconstruction` suffix for provenance. The source photographs and visual comparisons are available in `output/photo-restoration-review/`.
