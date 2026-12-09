# Bilingual DUSK samples

The [public demo portal](https://demo.duskcms.org/) offers a populated bilingual DUSK product website and a separate empty site. Compatibility samples and existing installation theme IDs remain available for upgrade and recovery tests. Personal leases already in progress keep their stored deadlines. The confirmation page offers the same visitor's website and native sign-in. The portal checks a host-only creator cookie and an independent confirmation reference before issuing a 30-second single-use transfer. The tenant binds that transfer to a second host-only cookie. Only an explicit click on native sign-in redeems the grant, within five minutes of provisioning. Manual sign-in remains available. Gateway restart clears unused in-memory grants while the operator still owns the lease. A separate two-hour host-only portal cookie lets the same browser resume its existing instance after a return visit or gateway restart. The operator stores only a keyed fingerprint of that cookie. A resume click refreshes the idle deadline and opens the existing site or native dashboard. Active native sign-in survives closing the browser for the remaining lease, subject to normal DUSK session revocation and expiry. The resume cookie does not authenticate the dashboard. Keep the optional sign-in details if you intend to sign in again after ending your session.

To configure a Business showcase, select the layout in Default 2027 and order the published pages in Menus. The first page supplies the introductory text, its first heading supplies the homepage headline and its first image supplies the hero. The second page supplies the capability section using heading and paragraph blocks. Posts in the `work` category appear as projects, and the other posts appear in the journal section. Existing Grid and List selections keep their original page composition.

The separate flagship route lets the operator warm the current example before switching the portal. Run `DUSK_DEMO_REVIEW_EVIDENCE=/path/to/private/evidence node tools/demo/runtime/check-showcase-browser.mjs` against a disposable loopback HTTPS deployment of the demo gateway and operator. The fixture domain defaults to `review-dusk.test` and may be overridden with `DUSK_DEMO_REVIEW_DOMAIN`. Bind the fixture and its subdomains to loopback HTTPS without a client-certificate challenge. This browser fixture tests the application, whereas check-ingress.py tests private origin mTLS separately. Never change the actual ingress client-certificate requirement to run the fixture. This fixture uses real CMS pages and sign-in and saves full-page PNGs without revealing credentials.

The optional sample profiles use the same bundled themes and publishing code as the standard
installation. Each profile includes three standalone pages, four published posts, paired English
and German revisions, a working native menu, localized alternative text, three local photographs
and a native site logo.

| Profile | Fictional site |
| --- | --- |
| Default 2027 | The Common Room, a neighbourhood reading space and general-interest journal |
| Horizon | Alder Landscape, a landscape design and retrofit practice |
| Studio | Offset Practice, an independent design studio and its portfolio |
| Journal | Quayline, a magazine about a working waterfront |

## Download and import on ordinary hosting

Generate an optional ZIP in a development checkout using
`php tools/demo/export-sample.php default dist/dusk-sample-default.zip`.
Other profile keys are `horizon`, `studio` and `journal`. The output contains regular DUSK transfer
JSON and image data for each document, plus the optional `branding/logo.webp`. Open **Native content transfer** under the corresponding
Pages or Posts admin section, choose the content language and import each selected JSON as a
draft. Review the text and search settings before publishing. The ordinary import creates an
independent document. To link translations on a standard site, use DUSK's **Add translation**
workflow. Upload the logo to the Media Library and select it under **Website appearance**. The installation owner
chooses the navigation and appearance.

The standard developer ZIP does not ship these seed files and starts without sample content. Fresh installations offer Default 2027. The package retains legacy rendering for upgrades, recovery and existing configured or active profiles.

## Public rollout and recovery

The public portal and [read-only flagship](https://preview-dusk.demo.duskcms.org/) activated on December 9, 2026 at revision `544611752fbf`. The public edge serves both without visitor credentials, and origin-to-edge mutual TLS remains enabled. The flagship serves public content and assets, including when all personal slots are occupied. It denies administration, setup and writes. The capacity response links to the read-only example and the portal resume screen. Six retired preview hostnames redirect their read-only public URLs to the flagship. Their administrative paths and writes stay closed.

The public browser checks exercised both provisioning modes, creator-bound sign-in, normal sign-in, site and dashboard links, a draft and published edit, visitor isolation, a reopened browser session and the responsive appearance controls. After each controlled deadline advance, the normal worker reclaimed the test leases. The [release acceptance record](https://github.com/Brinkhagen/dusk-cms/issues/112#issuecomment-7554961675) and [browser captures](../../assets/branding/README.md#live-product-screenshots) document the result.

The portal names the populated product demo and the empty installation on the confirmation page. Each browser can keep one active demo. On return, the portal names the existing instance and offers to resume it. New demo choices reappear when it expires. The public example is available throughout the lease.

On December 9, 2026, the protected operator moved from eight to ten concurrent leases after a dedicated-guest test. Eight pre-existing leases were retained. Two newly provisioned test tenants filled the remaining slots in 14.69 seconds. The operator refused extra allocations yet still served the anonymous, read-only preview at its internal ingress. A mix of 100 real homepage, preview and authenticated database-backed overview requests with ten workers passed. Median latency was 24 ms and p95 was 152 ms at the internal ingress. The 3-vCPU guest had at least 3,472 MiB available RAM during the test, with a peak sampled CPU utilization of 85.1%. This workload is a bounded preflight, not a public traffic guarantee. The normal worker removed the test tenants and left the pre-existing leases available.

The measured public profile uses `DUSK_DEMO_CAPACITY=10`. Keep the memory admission floor, per-instance isolation and rate limits. Monitor memory, provisioning latency and cleanup before adjusting capacity. Each operator reclaims retired previews only from its own container pool.

For a rollout, stage the verified image and matching runtime, record the previous image, preview catalog and runtime configuration, and warm the flagship before switching. Smoke-test public HTTPS, closed privileged routes and existing leases immediately after the switch.

On an unsuccessful check, pause the dedicated operator and remove the replacement read-only preview from its own pool. Restore the previous runtime and image configuration, then restart the dedicated services. The restored operator can rebuild its previous previews. Confirm each preview's running image ID, public response and access rules, then verify the prior public portal and surviving leases. Preserve the lease database and visitor containers throughout the rollback.

## Initialize an isolated demo installation

The demo operator runs `DUSK_DEMO_PROVISION=1 php tools/demo/seed.php PROFILE PRIVATE_PROJECT` after
native setup and before admitting web traffic. Pass the new installation owner's email and password
as a small JSON object through stdin. The operation requires a dedicated database named `dusk_demo`,
with the per-instance `dusk_demo_<16 hex digits>_` table prefix, the real DUSK owner and unused content,
media, navigation, identity and theme settings. It validates content with the native domain types,
uses the existing recoverable media import transaction, writes paired translations and publishes them
through the native publishing services. Image alt text is assigned per language. The demo profiles keep
search indexing disabled at the revision level.

Each instance must use its own database service and private filesystem. The table prefix is an
additional provisioning guard. Keep routes closed until initialization succeeds. If setup or
publication stops partway, discard the private instance before retrying. The seeder intentionally
rejects an initialized or populated site. It does not configure TLS, routing or demo access.

See [sample provenance](content/PROVENANCE.md) for the locally generated imagery.

## Dedicated interactive runtime

The runtime is an operator profile for a dedicated Linux demo host. The ordinary CMS ZIP and the
development site do not depend on it. It installs no DNS records, certificates, public listener or
services. The independent public preview sites are read-only through the gateway. A visitor can
request a private instance from the bilingual portal and use the credentials shown once to sign in
through the standard DUSK administration.

Build the current reviewed developer ZIP, verify it, and pass it to
`bash tools/demo/runtime/build-image.sh dist/dusk-developer-REVISION.zip`. The image builds on the
pinned [PHP Apache image](https://hub.docker.com/_/php), a dated Debian package snapshot and an
[upstream MariaDB 11.4.14 archive](https://archive.mariadb.org/mariadb-11.4.14/bintar-linux-systemd-x86_64/)
with its checked SHA-256. The demo operator uses only the resulting local image ID. The private
operator has container and mount privileges on the dedicated host. Start it with explicit
`--private`, `--run`, `--image`, `--domain`, `--gateway-gid` and `--previews` arguments.
Start the gateway as its own unprivileged user with `--socket`, `--run` and `--domain`. Use a private
socket directory owned by the gateway user for traffic from the ingress.

An instance has its own MariaDB, sessions, application cache, media and backup vault. Containers have
a read-only code image, no network, no added capabilities and only a unique bounded Unix-socket mount
connecting them to the host. Database and CMS runtime mounts have separate size limits. CPU, memory
and process limits apply per container. The operator drops schema privileges after provisioning.
Site files and database state live in bounded temporary filesystems. Account passwords and instance
creation responses are kept out of operator logs. Sample previews use separate containers.

Private routes are issued only after setup, sample publication and an HTTP health check. A one-time
browser form and exact portal origin gate provisioning. Rate limits count a keyed network bucket,
with a global creation cap and a configurable concurrency limit of eight by default. Up to three
requests may provision simultaneously. The worker refuses new allocations if the guest has less
than 512 MiB above its configured memory floor (1024 MiB minimum). Failed allocations also consume
the network budget once reserved. Secure cookies remain host-specific. Visitors cannot use one instance's session
on another instance. The examples expose public content only. The installer is blocked at the edge.
An instance owner can use its native scheduled backup endpoint with its own configured bearer
credential. Scheduling ends when the instance expires.

The operator stores lease deadlines in private SQLite state. The default policy for a new instance is
two hours from issuance with a 30-minute inactivity deadline. Configure it through
`--lifetime-seconds`, `--idle-seconds`, and `--capacity` on the operator. Maximum lifetime is bounded
at 7200 seconds and the idle deadline must be shorter than the maximum. Existing instances keep
their stored deadlines. The gateway counts owner-authorized page navigations, explicit resume
actions and trusted interactions in a visible dashboard. Static assets, polling, previews and
anonymous requests do not extend a lease. Countdown and warning messages reflect the earlier
deadline. The previous operator can read the effective deadline from the original table during rollback. An expired host stops routing immediately. The worker repeatedly attempts to remove its
container and socket mount, including after interrupted provisioning or failed cleanup. Capacity is
released only after successful removal. Use the operator log's fixed events to detect persistent
reclamation errors, then investigate using the private container and mount inventory. Keep all
visitor data synthetic.

An operator or gateway service restart preserves live visitor data. A full demo host reboot clears
the volatile instance filesystems and closes those sessions early. Before reopening the portal,
the operator reclaims those lost leases and the previews provision again. A new visitor can then
start a fresh lease. Use a separate demo guest so this recovery can be exercised independently of
the main site and the development host services.

Run `python3 -m unittest discover -s tools/demo/runtime -v` for the state and gateway checks.
Run `python3 tools/demo/runtime/check-ingress.py` with nginx, OpenSSL and curl for a private TLS
test of the example configuration, header overwrite, request size, rate limit and form replay.
On a disposable Docker host, use `bash tools/demo/runtime/check-container.sh IMAGE_ID` for the
actual container, native login, owner-only apps, edits across two tenants and expiry tests.
That fixture uses Unix sockets and the virtual name `demo.test`. It never exposes a public port.

The [ingress configuration](runtime/nginx.conf.example) requires a dedicated TLS edge that
overwrites the gateway's client-address header. Before switching releases, verify the certificate,
wildcard routing, request limits, filesystem quotas, recovery and operator off switch. Stopping ingress
immediately withdraws the portal and tenant access. Keep the operator running to reclaim expired instances.

The private staging ingress requires its configured review authentication. Distribute reviewer credentials
out of band. The demo administration displays the operator's real expiry deadline and blocks bundled
trusted PHP and reviewed PHP approval on both API and screen. Restricted declarative packages use the
usual native validation and lifecycle.

The portal uses one [first-party flagship capture](runtime/portal-media/dusk.jpg), the original logo and
shared appearance tokens. The [retired portal thumbnails](../../references/demo-launch) remain archived
outside the gateway runtime for the launch record.

After issuance, the portal sends a short-lived handoff in an HTTPS form body to the exact leased
instance. The gateway binds it to a host-only HttpOnly cookie and removes that cookie before
forwarding tenant traffic. A matching browser can consume the grant once. The gateway then uses
the native DUSK login endpoint to obtain an ordinary authenticated session, including its normal
CSRF check, session rotation and audit trail. The grant expires within five minutes and is discarded
on gateway restart. The manual credentials are shown only on request in the issuance response.
Neither passwords nor grants travel in URLs. The security boundary is independent of the portal UI.
