# Proofing Gallery

![Your photos. Your gallery. Your Nextcloud. A wedding portfolio, mobile fashion proofs and a race gallery.](docs/public/marketing/hero.webp)

[![Latest release](https://img.shields.io/github/v/release/soerennb/nextcloud-proofing_gallery)](https://github.com/soerennb/nextcloud-proofing_gallery/releases/latest)
[![Nextcloud 33–35](https://img.shields.io/badge/Nextcloud-33–35-0082c9)](#compatibility)
[![License AGPL-3.0-or-later](https://img.shields.io/badge/license-AGPL--3.0--or--later-blue)](LICENSE)
[![CI](https://github.com/soerennb/nextcloud-proofing_gallery/actions/workflows/ci.yml/badge.svg)](https://github.com/soerennb/nextcloud-proofing_gallery/actions/workflows/ci.yml)
[![Documentation](https://github.com/soerennb/nextcloud-proofing_gallery/actions/workflows/docs.yml/badge.svg)](https://soerennb.github.io/nextcloud-proofing_gallery/)

**Beautiful photo galleries, hosted on your own Nextcloud.**

Turn a folder into a portfolio with your own cover, colors and typography.
Visitors can simply enjoy the photos, with no comments or ratings on screen.
When you need more, collect client selections, review edits together or give
each event participant a private gallery. Your originals stay in Nextcloud Files.

**[Install from the Nextcloud App Store](https://apps.nextcloud.com/apps/proofing_gallery)** ·
[Documentation](https://soerennb.github.io/nextcloud-proofing_gallery/) ·
[Latest release](https://github.com/soerennb/nextcloud-proofing_gallery/releases/latest)

## One app. Eight possibilities.

![Eight gallery uses illustrated with wedding, fashion, product, architecture, workshop, concert and race photography.](docs/public/marketing/gallery-purposes.webp)

| Gallery purpose | What you can do |
| --- | --- |
| Present photos | Share a portfolio or slideshow without feedback tools. |
| Collect a selection | Let clients pick their favorites and send you the selection. |
| Review together | Discuss edits with pinned comments, labels and ratings. |
| Deliver finished photos | Offer individual downloads or a ZIP of selected photos. |
| Receive files | Review guest uploads before they appear in the gallery. |
| Photo booth | Publish new shots from a connected kiosk during an event. |
| Event delivery | Give each participant a private link to shared and personal photos. |
| Custom setup | Combine settings to fit your workflow. |

Choose one of the first six purposes when creating a gallery. For **Event
delivery**, choose **Deliver finished photos** and then **Separate client
deliveries**. **Custom setup** appears when you change settings beyond a preset.

## A closer look

### Make it yours

Choose a cover photo and set its focal point so the subject stays in frame on
mobile. Add your logo, choose a typeface and save the design for your next gallery.

[![Gallery design controls and live preview](docs/public/screenshots/design-studio-desktop-small.png)](docs/public/screenshots/design-studio-desktop.png)

### Review photos together

Clients can pin a comment to the exact detail they want changed. Each pin keeps
its own conversation, separate from general feedback on the photo.

[![Client feedback with a conversation attached to a photo](docs/public/screenshots/public-collaboration-desktop-small.png)](docs/public/screenshots/public-collaboration-desktop.png)

### From selection to Lightroom

Compare client picks with your own ratings and flags. Preview the changes before
syncing them to Lightroom-compatible XMP sidecars. The original files stay intact.

[![Culling workspace with a focused photo and filmstrip](docs/public/screenshots/culling-focus-desktop-small.png)](docs/public/screenshots/culling-focus-desktop.png)

### Deliver at scale

Share the starting line with every runner and keep each finish photo private.
Import participant assignments from CSV and schedule invitations in waves.

[![Event delivery workspace for managing private releases](docs/public/screenshots/event-release-desktop-small.png)](docs/public/screenshots/event-release-desktop.png)

## Key features

Each project in this native Nextcloud app has dedicated workspaces for
Overview, Photos, Cull, Design, Share, Review, Team, Automation, Privacy and History.

<details>
<summary>Gallery design and presentation</summary>

- Presentation and collaborative proofing modes
- Logo, hero image/focal point, accent, typography, welcome copy, filenames,
  and server-rendered preview watermarks
- Responsive image/video gallery with nested folders, previews, lightbox,
  zoom, pan and byte-range video streaming
- Configurable, resource-aware slideshows
- Per-gallery choice of pages or continuous scrolling for public links
- Mobile lightbox with swipe navigation, full-width thumbnails, and
  tap-to-toggle controls in presentation galleries
- Ordered, copy-free collections spanning the owner's folder galleries, with
  unavailable-source diagnostics and conflict-safe editing
- Recursive, cursor-paged galleries with folder/type grouping and bounded
  virtual grids for large photographic deliveries

</details>

<details>
<summary>Client collaboration and proofing</summary>

- Likes, color states, comments, image annotations, named selections, and
  CSV/plain-text exports
- Separate general comments and expandable pin conversations, with panels beside
  the selected detail, color-labelled review states, and account-aware authorship
- Resolve/Restore for pin conversations: hide finished pins while retaining their
  messages and original numbers, then restore them to continue
- Private per-client star ratings and decisions, owner-side aggregates, and an
  explicit preview-before-promotion workflow that never writes XMP implicitly
- A field-selectable, privacy-bounded UTF-8 CSV export composer with preview and
  clipboard support

</details>

<details>
<summary>Downloads and file collection</summary>

- Individual downloads, selected ZIP files, and printable contact sheets
- Resumable guest uploads to a hidden moderation inbox

</details>

<details>
<summary>Photographer workflow and metadata</summary>

- A keyboard-first owner culling desk with ratings, picks/rejects, color labels,
  conflict-aware XMP synchronization, batch undo, and cross-device saved views
- Bounded EXIF/IPTC indexing through Nextcloud FilesMetadata, with owner-side
  capture date, camera, lens, keyword, and rating filters
- Direct Adobe-compatible `<basename>.xmp` editing for titles, descriptions,
  creators, copyright, keywords, ratings, and labels while originals stay intact
- Client-selection round trips into standard XMP/Lightroom fields and a
  versioned Proofing Gallery namespace for workflow fidelity
- Optional owner search over local filenames and metadata, plus scene search
  through an explicitly enabled HTTPS vision provider

</details>

<details>
<summary>Events, photo booth and live uploads</summary>

- Live gallery updates from a connected photo booth kiosk
- Optional HTTPS Live Push ingestion through upload-only, gallery-scoped
  credentials that can be rotated or revoked independently. Camera-protocol
  translation is deliberately left to an operator-managed gateway
- Volume-event deliveries that combine shared folders with exactly one private
  participant folder per link, including CSV assignment, optional PINs and
  encrypted recipient contact data without copying originals

Use the Event delivery workspace to assign shared, group and participant
folders, manage invitations, schedule release waves, retry deliveries and
rotate links. Each wave allows only the downloads permitted by all four
policies (instance, gallery, link and wave). Later waves never expand download
access on existing links automatically.

</details>

<details>
<summary>Video and media processing</summary>

- Bounded FFmpeg background transcoding for camera formats, with browser-ready
  H.264/AAC MP4 derivatives, generated posters, and administrator controls

</details>

<details>
<summary>Privacy, security and access control</summary>

- Standard Nextcloud public-link protection, password, and expiry
- Multiple independently scoped public links per gallery, each with its own
  start folder, presentation mode, language, download and feedback policy
- Per-gallery public metadata disclosure that starts with no shared fields and
  permanently excludes GPS, private keywords, ratings, and workflow labels

</details>

<details>
<summary>Administration and automation</summary>

- User/group gallery managers, activity filters, and opt-in event digests for
  owners and individual managers
- Reusable gallery and invitation templates plus explicit German/English
  public-gallery and mail delivery
- Administrator-approved custom gallery domains with DNS ownership and HTTPS
  verification, immediate revocation, and canonical link generation

</details>

## Installation

### Nextcloud App Store

As a Nextcloud administrator, open **Apps**, search for
[Proofing Gallery](https://apps.nextcloud.com/apps/proofing_gallery) and
select **Download and enable**. See [Compatibility](#compatibility) for
supported server versions.

### Install a GitHub release

Download `proofing_gallery.tar.gz` and `SHA256SUMS` from the matching
[GitHub release](https://github.com/soerennb/nextcloud-proofing_gallery/releases).
Verify the checksum and, when the GitHub CLI is available, the artifact
attestation before extracting the archive:

```bash
sha256sum --check SHA256SUMS
gh attestation verify proofing_gallery.tar.gz --repo soerennb/nextcloud-proofing_gallery
tar -xzf proofing_gallery.tar.gz -C /path/to/nextcloud/custom_apps
sudo -u www-data php /path/to/nextcloud/occ app:enable proofing_gallery
```

The protected release workflow publishes the same reproducible,
Nextcloud-signed package to GitHub and the Nextcloud App Store.

## Documentation

- [Documentation website](https://soerennb.github.io/nextcloud-proofing_gallery/)
- [English user guide](docs/en/user-guide.md)
- [German user guide](docs/de/benutzerhandbuch.md)
- [English administrator guide](docs/en/admin-guide.md)
- [German administrator guide](docs/de/administrationshandbuch.md)
- [Development guide](docs/DEVELOPMENT.md)
- [Releasing](docs/RELEASING.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Operations](docs/OPERATIONS.md)
- [Privacy and security](docs/PRIVACY.md)

The user guide is available through **Help** in the app. The administrator guide
is embedded in the Proofing Gallery administration settings. Both are built
from the same Markdown files as GitHub Pages and work without internet access.

## Compatibility

The automated container matrix covers Nextcloud 33–35 with SQLite, MariaDB, and
PostgreSQL. PHP 8.2.36–8.6 is declared. CI runs the supported baseline and current
PHP versions. Nextcloud 35 requires PHP 8.3 or later; use only PHP versions
supported by the installed server. The PHP 8.6 job is a forward compatibility
check. Routine browser E2E coverage uses Chromium with Axe accessibility
and desktop/mobile interaction and reachability checks. Weekly and explicit
comprehensive runs also check the review viewer in Firefox and WebKit.

## Local development

Requirements: Docker with Compose, Node.js 24.22.1 or newer within 24.x, npm 11,
PHP 8.2.36 or newer, and Composer 2.

```bash
cp .env.example .env
nvm use
npm ci
composer install
make dev-up
```

Nextcloud is available at <http://localhost:8080> and Mailpit at
<http://localhost:8026>. The credentials in `.env.example` are local-only.

```bash
make build
make docs
make lint
make test
npm run test:e2e
make test-compat
make occ CMD="app:list"
make dev-logs
make dev-down
```

`make dev-reset` deletes only this Compose project's containers and volumes,
including all local development data, and requires `CONFIRM_RESET=yes`.

## Packaging

```bash
make appstore
make verify-package
```

The reproducible unsigned artifact is written to
`build/artifacts/appstore/proofing_gallery.tar.gz`. Signing credentials are
deliberately not stored in this repository. Maintainers should follow the
[release runbook](docs/RELEASING.md) for certificate
registration, signed package verification, and protected release automation.

## Contributing and support

Use [GitHub Discussions](https://github.com/soerennb/nextcloud-proofing_gallery/discussions)
for questions and the structured [issue forms](https://github.com/soerennb/nextcloud-proofing_gallery/issues/new/choose)
for bugs and features. Read [CONTRIBUTING.md](CONTRIBUTING.md) before submitting
changes. Suspected vulnerabilities must be reported privately as described in
[SECURITY.md](SECURITY.md), never in a public issue.

## License

AGPL-3.0-or-later. See [LICENSE](LICENSE).
