# Isolated demo guest profile

These operator templates sit outside the ordinary CMS distribution. The host QEMU service needs a
signed Ubuntu guest image on a dedicated, bounded disk. Run it as the separate `dusk-demovm`
account in `kvm`. The app and its root-scoped Docker operator run inside that guest. There are no
shared project files, physical devices, bridged interfaces or guest egress routes. Bootstrap the
reviewed image and operating-system dependencies privately, then start the normal service with the
restricted QEMU network. Both forwarded ports are bound to loopback on the host.

Install the guest operator and gateway as distinct systemd services. Set `DUSK_DEMO_IMAGE` to a
verified local image ID and `DUSK_DEMO_GATEWAY_GID` to the guest's dedicated `dusk-gateway` group ID
in the root-only `/etc/dusk-demo/runtime.env`. The guest nginx worker needs membership in that group
to open the gateway socket. The address and port in the edge configuration are dedicated to this
guest. Use a private CA to authenticate both directions across the forwarded port and a separate
private CA for human staging access. Never copy keys or the certificate renewal account to the guest
except for its own server key. The public edge certificate covers the apex and wildcard demo names.

Keep the review-client rule active while testing over real DNS and HTTPS. Check that the public edge
overwrites the visitor address and that the origin rejects unauthenticated requests. Inspect the
guest's parent systemd limits and the per-container limits before load tests. Test simultaneous
issuance from distinct fixture networks, native sign-in and backup, cross-tenant session denial,
expiry cleanup, service restart and a guest reboot. Visitor data is volatile across guest reboots.
Prior-boot leases must be reclaimed and all previews must return without host intervention.

Apply changes by validating nginx configuration before reloading. The off switch is a
demo-host-only 503 response at the edge, with the TLS certificate retained. The encrypted edge
stays separate from the permanently reachable DEV and every other virtual host. Renew the public
certificate with DNS-01 and use a deployment hook that reloads only after nginx validation.
