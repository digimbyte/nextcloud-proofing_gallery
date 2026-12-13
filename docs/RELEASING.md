# Releasing Proofing Gallery

This runbook covers the one-time GitHub setup, the App Store signing setup and
every stable release. Day-to-day contribution steps are in
[CONTRIBUTING.md](../CONTRIBUTING.md).

## Repository settings

1. Set the description to “Branded client galleries and collaborative photo
   proofing for Nextcloud”, the website to
   `https://soerennb.github.io/nextcloud-proofing_gallery/`, and add topics
   `nextcloud`, `gallery`, `photography`, `proofing`, and `vue`.
2. Enable Issues and Discussions and disable the wiki.
3. Under Pages, select **GitHub Actions** as the build and deployment source.
4. Under Actions → General, set the default workflow token to read-only. Allow
   only selected actions, permit GitHub-owned and verified actions plus the
   explicitly listed third-party actions used by the workflows, and require
   every action to be pinned to a full-length commit SHA. The repository script
   configures this policy and the workflow-policy check audits workflow changes.
5. Enable Dependabot alerts and security updates, secret scanning, push
   protection, code scanning, and private vulnerability reporting.
6. Create a `release` environment with `soerennb` as required reviewer. Allow
   only tags matching `v*.*.*`; do not enable “prevent self-review” for this
   single-maintainer repository. Add `APP_PRIVATE_KEY`, `APP_PUBLIC_CRT`, and
   `APPSTORE_TOKEN` as environment secrets only after completing the
   [App Store certificate bootstrap](#one-time-certificate-bootstrap).

## Rulesets

Protect `main` with an active branch ruleset that blocks deletion and force
pushes and requires the `CI Gate` and `Workflow policy` status checks. Every
change, including dependency updates, goes through a pull request. The
`Workflow policy` check inspects changed workflow and action files as data and
runs with read-only permissions; review workflow changes before merging them
because both checks run the workflow definition from the pull request.

Create a second active tag ruleset for `refs/tags/v*` that blocks update and
deletion. Create release tags only after the version commit is on `main`.

## App Store signing

Proofing Gallery uses two related signatures for App Store releases:

1. Nextcloud code signing writes `appinfo/signature.json` into the staged app
   before the archive is created.
2. The App Store upload signs the final `tar.gz` with SHA-512 to prove ownership
   of the download submitted to the store.

The private key is release infrastructure. Never commit it, paste it into an
issue, print it in CI logs, or share it between maintainers. Designate one
release manager and keep an encrypted recovery copy outside GitHub.

### One-time certificate bootstrap

The App Store account must exist, and the email address of the GitHub account
submitting the request must be visible in its public profile. The public source
repository must also be available before requesting the certificate.

Create the key and certificate signing request outside the repository:

```bash
umask 077
install -d -m 700 ~/.nextcloud/certificates
openssl req -nodes -newkey rsa:4096 \
  -keyout ~/.nextcloud/certificates/proofing_gallery.key \
  -out ~/.nextcloud/certificates/proofing_gallery.csr \
  -subj "/CN=proofing_gallery"
chmod 600 ~/.nextcloud/certificates/proofing_gallery.key
```

Submit only `proofing_gallery/proofing_gallery.csr` to the
[Nextcloud certificate request repository](https://github.com/nextcloud/app-certificate-requests)
and include a link to the public Proofing Gallery repository. Never submit the
`.key` file.

After Nextcloud returns `proofing_gallery.crt`, inspect it and verify that its
public key matches the private key:

```bash
openssl x509 -in ~/.nextcloud/certificates/proofing_gallery.crt \
  -noout -subject -issuer -dates
diff \
  <(openssl pkey -in ~/.nextcloud/certificates/proofing_gallery.key -pubout) \
  <(openssl x509 -in ~/.nextcloud/certificates/proofing_gallery.crt -pubkey -noout)
```

Back up the key and certificate in encrypted offline storage before continuing.
GitHub environment secrets cannot be exported later and are not a recovery
backup.

### Register the app ID

Create the ownership signature without a trailing newline:

```bash
printf %s proofing_gallery \
  | openssl dgst -sha512 \
      -sign ~/.nextcloud/certificates/proofing_gallery.key \
  | openssl base64 -A
```

In the App Store registration form, submit the public certificate and this
signature. Registering a replacement certificate later invalidates and removes
the releases signed with the old certificate, so certificate rotation is a
manual recovery operation rather than a regular release step.

### Protected GitHub environment

Keep the existing `release` environment restricted to a required reviewer and
stable tags matching `v*.*.*`. Add these environment secrets through GitHub's
web interface or `gh secret set --env release`:

- `APP_PRIVATE_KEY`: contents of `proofing_gallery.key`
- `APP_PUBLIC_CRT`: contents of `proofing_gallery.crt`
- `APPSTORE_TOKEN`: value of the ignored local
  `NEXTCLOUD_APPSTORE_API_KEY` variable

Do not add these values to `.env.example`. The release workflow checks that all
three secrets exist without printing them and removes temporary credential files
even when publishing fails.

## App Store metadata

`appinfo/info.xml` is the single source for the App Store name, summary, and
description. Keep the English and German summaries and descriptions aligned
with the current user guide and UI whenever a user-visible feature changes.

The summary is a short value proposition and must remain within the App Store
schema limit of 128 characters. The description should explain the main
photographer workflows and the capabilities that distinguish the app: branded
presentations, proofing and selections, downloads, moderated uploads, and
private event delivery. Mention optional integrations or media services only
as optional, and describe policy intersections and source-file handling
precisely.

Do not put version numbers, release dates, private project metadata, or
temporary implementation details in the App Store copy. Do not claim that
original files are never changed: the app does not copy source media into its
own storage, but it can manage XMP sidecars and accepted uploads. Run
`npm run check:docs` to verify localized metadata, release-safe wording, and
the required evergreen topics before committing.

The App Store reads this metadata from the uploaded release archive. Changes
to `info.xml` become visible there only after a new release is published; they
do not rewrite the description of an already published release.

## Local package checks

Run `npm run audit:dependencies` for the full npm dependency audit. It retains
the high-severity release threshold and reports lower-severity findings. The
audit has no advisory exemptions. The development-only Braces implementation is
replaced by a reviewed, vendored depth-guard implementation; `npm run preflight`
checks its artifact integrity, actual consumer resolution and regression cases.
See [the dependency maintenance record](DEPENDENCY-MAINTENANCE.md) for provenance,
remaining limitations and the criteria for returning to the official package.

The scoped `@nextcloud/vite-config` override pins `vite-plugin-dts` to 5.1.2.
Version 5 makes API Extractor optional, removing its vulnerable `sprintf-js`
dependency ([GHSA-hp3w-g68c-fv3c](https://github.com/advisories/GHSA-hp3w-g68c-fv3c)).
This app uses `createAppConfig`, without declaration generation or type bundling.
Reassess the override when the upstream Vite configuration adopts version 5;
library builds would require reviewing its declaration-plugin migration.

The normal target remains unsigned and requires no credentials:

```bash
make appstore
make verify-package
```

The signed target requires Docker and the official matching certificate:

```bash
APP_PRIVATE_KEY_FILE="$HOME/.nextcloud/certificates/proofing_gallery.key" \
APP_PUBLIC_CRT_FILE="$HOME/.nextcloud/certificates/proofing_gallery.crt" \
make verify-signed-package
```

Signing runs in an isolated Nextcloud 35/SQLite Compose project, writes only the
generated `signature.json` back to the staging directory, verifies the installed
package, and removes its own containers and volumes. The resulting archive must
contain one `proofing_gallery` directory, remain below 20 MiB, and contain both
`appinfo/info.xml` and `appinfo/signature.json`.

## Stable release

1. Confirm the App Store registration and all three environment secrets before
   creating a tag.
2. Review the App Store metadata against the current UI and guides, then align
   `appinfo/info.xml`, `package.json`, and `package-lock.json`; update the
   changelog and run all release gates. A new major.minor line also needs an
   entry in `src/domain/releaseHighlights.ts` for the “What's new” dialog shown
   after the update; `npm run check:docs` fails without one unless
   `scripts/lib/release-highlights.mjs` exempts the line with a reason.
3. Wait for `CI Gate` on the release commit on `main` and for a green weekly
   scheduled CI run (or start one manually), which covers the nine-target
   compatibility matrix. Then create the annotated tag from `main` and push it.
4. The release workflow refuses tags whose commit has no green `CI Gate`.
   Approve the protected environment after the package, latest-stable upgrades
   on all three databases with absent/disabled/enabled administrative rating
   choices, and recovery pass.
5. The workflow builds the signed archive twice, checks reproducibility,
   installs it on Nextcloud 35, creates its checksum, SBOM and attestation,
   publishes the GitHub release, then submits the same HTTPS asset to the App
   Store as a stable release.
6. Verify the version, supported Nextcloud releases, metadata, screenshots, and
   install/update behavior in the App Store and on a clean Nextcloud instance.

### Screenshot review

Screenshots are generated only from the isolated loopback Studio seeded with
fictional media and recipient data. The reproducible capture matrix covers the
owner dashboard and workspaces, the culling/darkroom focus, administrator
settings, standard public galleries, proofing controls, downloads, uploads,
and event delivery. It exercises representative behavioral and visual
equivalence classes rather than every possible boolean setting, with desktop
and mobile checks for the public workflows.

After seeding an isolated Studio and completing its background media counts,
run `node scripts/capture-studio-screenshots.mjs --appstore` to capture only
the listing views. Receiving galleries do not need demo feedback mutations.

Run `make studio-screenshots` to rebuild the complete local candidate matrix
under `.local/screenshot-candidates/`. The reviewed App Store selection is
maintained as eight full-size/thumbnail pairs under `docs/public/screenshots/`,
listed once in `scripts/lib/appstore-screenshots.mjs`:

- `owner-dashboard-desktop`
- `public-showcase-desktop`
- `public-collaboration-desktop`
- `public-event-albums-desktop`
- `event-release-desktop`
- `public-compact-mobile`, `public-centered-mobile`, `public-minimal-mobile`:
  the compact, centred and minimal openings at phone width

Run `make studio-screenshot-pairs` to recreate that selection, or pass an
explicit `SCREENSHOT_NAMES="..."` list for another reviewed subset. Review
both the candidate matrix and the selected pairs before publishing them.

Each App Store image is stored with a full-size file and a matching thumbnail
under `docs/public/screenshots/`. Check the rendered result for clipped content,
horizontal overflow, missing media, browser errors, visible credentials, and
real personal data. Update the corresponding `<screenshot>` entries in
`appinfo/info.xml` only after this review; the public documentation and release
metadata must refer to the same filenames.

Rerunning a release is safe only when the existing GitHub archive and checksum
match the newly built files. A mismatch aborts publication; never overwrite an
already published stable artifact.

## Immutable screenshot URLs

Run `node scripts/version-screenshot-urls.mjs` after reviewing the listed
image/thumbnail pairs. It copies the exact bytes to filenames prefixed by the
first 12 hexadecimal SHA-256 digits of the full image followed by its thumbnail,
then updates source `info.xml`. Existing asset URLs remain available. Repeating
it is idempotent, and documentation checks reject changed bytes under an
existing content hash. Publish the copied files through the documentation site
and verify their downloaded bytes before a release.

The current App Store proxy caches successful source URLs. New source URLs only
reach the listing after metadata from a separately authorized new release is
submitted. Updating main or GitHub Pages does not refresh the existing listing;
never amend the published 0.12.0 archive or tag to change its images.
