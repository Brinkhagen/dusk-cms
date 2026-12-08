# Bilingual DUSK samples

The optional sample profiles use the same bundled themes and publishing code as the standard
installation. Each profile includes two standalone pages, three published posts, paired English
and German revisions, a working native menu, localized alternative text and two local photographs.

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
JSON and image data for each document. Open **Native content transfer** under the corresponding
Pages or Posts admin section, choose the content language and import each selected JSON as a
draft. Review the text and search settings before publishing. The ordinary import creates an
independent document. To link translations on a standard site, use DUSK's **Add translation**
workflow. Menu and website appearance remain choices of the installation owner.

The standard developer ZIP does not ship these seed files and starts without sample content.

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
