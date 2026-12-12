# Domain contracts and permissions
Every mutation checks actor, capability, object scope and expected version in the use case. Deny by default.
| Operation | Atomic state changes | Failure |
|---|---|---|
| Create draft | item, locale, revision, pointer, audit | idempotent request |
| Save draft | lock version, validate, append revision, advance pointer, invalidate approval | stale => 412, retain UI input |
| Approve | exact revision + layout/schema version | later edit invalidates |
| Publish | lock, authorize, validate, reserve route, live pointer, generation, outbox/audit | all or nothing; prior live remains |
| Schedule | exact approved revision, UTC due, unique job | leased retries, stale approval stops |
| Template | immutable version, slot validation, explicit activation | incompatible blocked |
| Media | immutable object, variant, explicit refs | bounded orphan reconciliation |
| Import | staged records, mapping, checkpoint, draft | duplicate safe, conflicts reported |
| Restore | verify key/manifest, stage media, lock writes, pre-restore snapshot, DB/config switch | durable recovery marker; no DDL rollback claim |
| Extension | verify trust, stage fingerprint, lock activation | recovery plan, no broader privileges |

| Capability | Owner | Admin | Designer | Publisher | Author | Reviewer |
|---|---|---|---|---|---|---|
| Draft | yes | granted | separate grant | granted | granted | separate grant |
| Review | yes | granted | no default | granted | no | granted |
| Publish | yes | granted | no default | granted | no | no default |
| Layout | yes | granted | granted | no | no | no |
| Media | yes | granted | granted | granted | granted | no default |
| Users | yes | delegated subset | no | no | no | no |
| Secrets/trust/restore | yes | no default | no | no | no | no |

No delegation beyond own ceiling; external scope intersects user grant, defaults to draft operations. Queued work rechecks authorization. Content document: schemaVersion, ordered blocks with stable ID/type/version/validated props/child IDs, fields by stable ID. Reject unknown executable content, duplicate IDs, cycles and excessive depth/count/bytes. Initial paragraph, heading, image, link, list and container; version expansion. Template allowed slots independent of content revisions. Export manifest formatVersion, site ID, locale/type/revision IDs, hashes, sizes, unsupported features and license, no secrets. Physical DDL and measured limits at implementation.
