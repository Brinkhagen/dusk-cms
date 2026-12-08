# Native site backups

The installation owner opens **Site backups** from the administration. **Create backup** captures one
installation's native publishing data, theme and navigation settings, declarative extension settings,
and the images referenced by the media library. Download the encrypted archive and the separately
protected recovery key. Store them in different private locations. Access to the key and restore requires
the currently authenticated owner to confirm their owner credentials. The vault is under `var/backups`,
outside the public directory.

The restore boundary preserves the target installation's accounts, password verifiers, sessions, audit
history, database connection, scheduler credential, PHP approvals and deployed code. Performance tuning
and rate-limit data are also installation-local. For recovery from complete hosting loss, preserve those
operational assets and the private installation identity through a provider or operator backup as well.
A regular upload can be read by the matching installation and database migration history. For a replacement
hosting account, install the same DUSK database schema first. Choose **Prepare recovery from an offline
backup** and supply the encrypted archive and the separately downloaded original key. DUSK verifies and
re-encrypts the site data with the destination vault key. The archive is then available for review and explicit
owner-confirmed restore. The original owner account, PHP approvals and deployment credentials stay outside
the portable snapshot.

## Verify and restore

1. Upload a downloaded `.dusk` archive if necessary. The upload is authenticated and verified against
   the current installation before it enters the private vault.
2. Select **Verify backup** to see how many database rows and media files passed validation. A valid
   archive is still checked again at restore.
3. Choose **Restore backup**, authenticate as the owner and confirm replacement of the current native
   content. The operation acquires an exclusive request lease. If the lease is busy, retry.
4. The vault saves and verifies a recovery point for the current site before site data can change. Restore
   stages verified missing image bytes with their immutable existing IDs. Then it replaces the allowlisted
   InnoDB rows in one foreign-key-checked transaction and records an audit event. It advances optimistic
   configuration revisions so open pre-restore forms cannot overwrite those settings silently.
5. The public route resumes when the request lease releases. Restore the separately listed recovery point
   if needed. If a database write or verification fails, the transaction rolls back. Staged media can
   remain private and unreferenced. Existing media with a conflicting digest is never overwritten.

A missing current image can be recovered when the selected archive supplies its exact expected bytes. A
recovery point requires valid bytes for all current references. If neither source can supply a file,
recover that object from a separate verified copy before attempting replacement.

Backups use authenticated encryption through PHP sodium. The format is a bounded encrypted JSON envelope
with no SQL scripts or archive paths. File names are derived from validated native identifiers. Database
columns are matched to the installed table structure, byte sizes and image digests are checked, and restore
uses ordinary parameterized InnoDB writes. The feature supports at most 12 MiB of snapshot JSON and
12,000 rows per archive. Larger sites need a provider-managed backup until a streaming profile is available.
Use a provider upload limit and PHP memory allocation appropriate to this profile.

## Retention and scheduling

The default is three regular archives, configurable from one to eight. Retention runs after a newly
verified archive is available. The two latest recovery points are retained separately. The owner can
delete individual archives after confirmation.

Scheduling is optional. For a provider that can issue scheduled HTTPS POST requests with an Authorization
header, choose a daily or weekly interval and save it. Import the generated request configuration into
the provider scheduler and keep its bearer credential private. Use the same HTTPS origin as the
administration. DUSK checks the interval even if the scheduler sends repeated requests. The dashboard
shows the most recent attempt and its outcome. Saving a schedule creates a new credential. Select **Off**
to revoke it. Manual backup management requires only the dashboard and the ordinary installed runtime.
