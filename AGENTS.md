# GSS website rules

These rules apply across this repository. Change them only with explicit user approval.

## Stack and scope

- Keep the existing Astro and TypeScript public site and generate static HTML. Serve it from a static host or CDN.
- Use headless WordPress as the editorial backend. Its admin and PHP runtime belong on a separate private origin. Use the latest patched stable WordPress release and a supported, compatible PHP branch. Start with PHP 8.5 and verify compatibility before release.
- Use Oracle MySQL 8.4 LTS on a private network as the CMS database. Use a dedicated database and a least-privilege account. Changing the database engine or adding a backend requires explicit approval.
- The public site reads curated, published CMS entries at build time. Keep PHP, CMS credentials, admin routes and database access off the public site. A failed build must leave the last successful deploy in place.
- Launch scope is Home, About Us, Services, Projects and case studies, Sustainability, and Contact Us. Additional pages and business workflows require approval. The public contact is info@gssgreen.com until other details are confirmed.

## Content and design

- Treat the draft company profile and attached media as reference material. Record the source of project claims and retain qualifiers such as designed capacity and reported capacity. Obtain approval before publishing draft material, imagery, contract values or client-sensitive facts. Never substitute unrelated imagery for a named project.
- Preserve the approved GSS mark, deep teal, green, project-led photography and the landing demo’s visual direction.
- Use the installed Impeccable, Unslop and Apple Design skills during interface development, following DESIGN.md for their roles.
- Keep native scrolling, readable content and keyboard navigation throughout. Motion must reverse naturally with scroll where applicable and respect reduced-motion preferences. Use WCAG 2.2 AA as the target and test desktop and mobile.
- Keep a unique title, descriptive metadata and a single canonical URL for each public page. Publish a sitemap for the approved production domain.

## Security and release

- Restrict CMS and API ingress to authorized editors and the build runner through a private network or identity-aware gateway. Require MFA for editor and administrator access, named accounts, separate privileged roles and HTTPS. Apply rate limits and disable unused entry points at the host, including XML-RPC where unused.
- Keep secrets in the host or CI secret store. Keep dependencies and plugins minimal and reviewed. Disable dashboard file editing and deploy CMS code through controlled releases.
- Serve the static output with a restrictive Content Security Policy and standard security headers. Keep the production deploy atomic and serve only the verified static artifact.
- Assign an owner for runtime and dependency updates. Monitor vendor advisories, triage critical advisories immediately, test current patches in staging and deploy them promptly. Log access and publishing events, configure alerts and test restoration of encrypted database and media backups.
- Production must use CMS mode and an approved HTTPS site origin. Verify CMS editing and publishing, draft exclusion, rollback, HTTPS and security headers, access control, responsive layouts, keyboard interaction, reduced motion and public links in staging before launch.
