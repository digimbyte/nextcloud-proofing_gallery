# Changelog

## Unreleased

## 0.15.0 — 2026-12-13

Upgrade note: instances on 0.14.0 apply the share-audit migration when they
update to this version.

- Studio: **Duplicate…** in the gallery list and **Settings → General** starts
  a new draft from an existing gallery with the same source, settings and
  design. Client links are copied with their configuration but inactive: no
  address, no password and no expiry until you choose **Activate link** after
  publishing, which gives each one a new address. Selections, comments,
  ratings, guests and event recipients are not copied.
- Public gallery: an options sheet or other overlay that Ionic has not finished
  rendering stays hidden, so it can no longer cover the page invisibly and
  swallow every tap after a viewport change.
- Public event pages: once a round with email invitations is released, the
  event's main link offers **Send my personal link again**. Every address gets
  the same answer, so the page never reveals who was invited; a background job
  resends the existing link only to an invited address, at most once per
  address and hour (five requests per network and hour, no resend within 15
  minutes of an invitation). The scheduled release time shows the guest's own
  clock time without an offset code.
- Studio: sorting in Photos explains under the field that the order is only
  yours and points to **Order for guests**, and uses the same direction words
  as the client order; **Saved** appears only
  briefly after a real save, and a failed culling change offers **Not saved ·
  Try again**; culling progress counts the whole gallery while a filter is
  active; the filmstrip selects with an empty box instead of a plus, and the
  cull back button stays dark; gallery list dates say **Changed** or
  **Created**; the admin page explains which settings save with the bar.
- Studio: the **Review** tab is now **Client results**, with **Review rounds**
  as its first section; selections sent under the default name show the guest
  (“Selection by …”); activity is grouped by visit; **Needs attention** groups
  offer **Select all**; every gallery tab uses one content width and long
  titles wrap to two lines on phones; **Settings** links to downloads and the
  watermark; choosing **Cinematic** without a title image opens the image
  picker. Culling on phones gets 44 px targets, and “no stars” and “no color”
  look like the resting state.
- Studio: status words follow one scheme (muted while in progress, accent with
  the client, green only when complete); the gallery list filter is **Photos
  from**, the meaningless **Custom setup** chip is gone, dates no longer wrap,
  and galleries without photos get a tinted placeholder with a solid count.
  Cull undo is an icon whose tooltip names the change it takes back; photo
  tiles show their checkbox and menu on hover or focus (always on touch);
  **Review rounds** and **Client selections** refresh on their own instead of
  through a refresh button; the overview and **Share** show the client link
  the same way.
- Studio: the client link's QR code opens from the gallery list (**Show QR
  code**) and from **Overview**, with copy and PNG/SVG download, in one dialog
  shared with **Share**; after publishing, **Overview** shows how far sharp
  previews for guests are prepared; thumbnails of a client selection show
  their file names and open the photo.
- Fixes: the photo booth setup and new galleries no longer offer a default
  parent folder that was deleted; the public options sheet no longer throws a
  console error after the window changes between phone and desktop width.
- Performance: public folder tiles remember whether they lead to photos until
  the folder changes, and a video tile reads its transcode state once instead
  of three times. Operations notes explain Memcached's 1 MB item limit for very
  large folders.
- Public gallery: the **Display** menu is now **View and order**; empty
  selection circles are white rings and the count appears once, in the bottom
  bar; deleting your review data asks in the gallery's own dialog; a soft
  shade keeps the header icons readable over a bright title image; photos and
  text share one edge on phones and desktops.
- Public gallery: small galleries show larger rows on wide screens, story
  photos keep their own shape, and a video without a poster shows a dark
  **Video** tile. Publishing readiness warns when clients would see no studio
  name or logo.
- Public gallery: the automatic preview and title image prefer a photo you
  picked or rated three stars or more; a portrait title image keeps faces in
  view until you set a focus; the download sheet groups the size choice under
  **Single photos**; the desktop options sheet no longer throws a console error.
- Public gallery: a single photo downloaded in a screen size now saves as a
  file instead of opening in the browser.
- Public gallery: a scheduled event names the time zone of the release and the
  studio that sends the links.
- Public gallery: the download sheet shows the whole gallery's file count and
  size first, names sizes **For screens** instead of "Web JPEG", starts with
  the large screen size on phones and drops the word ZIP.
- Studio: clicking a photo in the Photos tab or a submitted photo of a review
  round opens it large, with arrow keys to step through; a photo's ⋯ menu can
  **Hide from clients** when rejected photos stay hidden; the gallery list's
  **Status** filter uses the phases of the status chips; a submitted review
  round reads **Submitted for decision** everywhere, and loading photos says
  so.
- Studio: the Photos tab leads with the photos (square tiles, a three-step
  **Thumbnail size** control, names on hover or focus, two or three columns on
  phones) and its select and action buttons are 44 px targets; the overview
  shows one **Next step** card instead of repeating the phase; the header's
  main action follows the gallery's state instead of the open tab; text fields
  carry their label above the field; settings say **Studio default** instead
  of "instance"; on phones the navigation toggle is a 44 px target on the
  content edge
- Feedback rules: **Likes** shows as off while saved selections replace the
  heart, an empty **Maximum photos** means no limit, the due date is repeated
  in the Nextcloud date format, and guest uploads have their own part
- sending a selection is one step: the send form asks a new guest for their
  name next to the message, and the selection is named after its sender
  instead of asking for a **Selection name**
- the page for an ended or withdrawn link uses the gallery's typefaces; a
  video without a poster opens inside the lightbox instead of running past
  its bottom edge; the sticky gallery title on phones uses the room beside the
  icons and wraps once instead of stopping after a few letters
- the public gallery uses one verb for choosing photos (**Choose photos**,
  **Done choosing**; uploads say **Add photos**), the layout option reads
  **Mosaic**, and the selection header names **Compare** in words
- with file names hidden, screen readers hear "Open photo 3 of 40" instead of
  the camera file name; in selection mode a tile says it chooses the photo and
  reports whether it is chosen; selection circles have a 44 px touch target
- the undo toast keeps the number of discarded photos while it fades and
  closes when a sheet or the lightbox opens; the feedback sheet explains what
  it shows; field focus is ink instead of the accent colour
- public state pages share one Live badge and serif titles; the guest dialog
  shows errors under the field; feedback tabs read **Whole photo** and
  **Marked spots**
- Studio: a missing source shows one warning, archive cards drop the redundant
  phase, Back returns to the list you came from, delete dialogs no longer count
  database rows, the bulk bar takes two rows on phones, file names keep their
  extension visible, settings sections wrap on small screens, the camera form
  uses the label-above field, and small labels grow from 11 to 12 px
- fix public sheets and dialogs that opened outside the viewport after
  scrolling, and return the focus to the button that opened a dialog
- show a replaced or changed file's new image instead of the browser's cached
  one: preview addresses carry the file's version, previews of the current
  version stay cached, older addresses revalidate, and a running photo booth
  updates replaced photos already on screen (based on #234 by @digimbyte)
- the public search says it looks at file names only, a delivered gallery
  shows its download once, and a gallery's empty state, an ended link or a
  closed gallery can offer a studio contact set in the admin settings
  (**Studio contact**, an email address or web address)
- a running photo booth opens on its newest photos with a Live badge instead
  of a hero image, and its update banner reads **Show new photos**
- public dialogs and sheets use one field style; the compare view opens at
  Fit, shows names and actions under each photo, lets the client keep one
  photo and stacks the photos on phones
- the Studio gallery header takes less room on phones, and the culling
  toolbar stays on one row with Focus, Fullscreen and Shortcuts in a menu and
  the colour labels available on touch screens
- archive cards show a scheduled permanent deletion and can cancel it; bulk
  actions only touch galleries the list shows
- culling shows its keys on Pick, Reject and the colour labels, and keeps its
  shortcuts after a button was clicked; Cull photos sits in the workspace bar
- the photo booth guide is reachable from the Studio help, and the help no
  longer overflows at 390 px
- the public gallery: a search without results says so and offers to clear
  it, the search field takes the focus and closes with Esc, the lightbox moves
  the keyboard focus with Tab and lists only its own keys, buttons offer at
  least 44 px, and a completed gallery no longer offers a selection
- gallery cards are real links, the gallery count waits for the list, the
  archive filter bar matches the gallery list, purposes match across the
  wizard, filters and personal settings, and Live Push hides protocol details
  behind Technical details
- delete an archived gallery permanently from **Archive → Delete
  permanently…** or under **Privacy**: after 30 days (cancellable) or now, and
  optionally move its source folder to the Nextcloud trash. The folder option is
  offered only for an owned folder no other gallery or collection uses and only
  with the trash enabled. Deletion also removes the gallery's cached previews,
  and deleting a file in Nextcloud removes its cached previews
- delete several archived galleries at once from the selection bar, and let
  administrators delete galleries with
  `occ proofing_gallery:gallery:delete <id>... [--now] [--with-folder] [--archive] --force`
- add a step-by-step guide for running a photo booth event (English and
  German) and a local photo booth test path to the development guide
- show gallery titles, names and paths with `&` or `<` as typed instead of
  `&amp;` and `&lt;` in the Studio and the public gallery
- count public gallery visits per link and hour in the access audit instead of
  writing one row per visit; an entry shows how many visits it stands for, and
  an audit write error no longer stops the gallery from loading
- answer a repeated preview request with `304 Not Modified` when the browser
  still has the image; previews stay `private` so CDNs never serve images of a
  revoked link (see `docs/OPERATIONS.md`)
- stop reading and hashing the watermark image for every thumbnail
- guard the public gallery page with an SQL budget test in CI
- render an uncached preview once when several guests request it at the same
  time; the others wait for it (24 MP photo, eight requests: eight renders in
  3.6 s before, one in 2.0 s after)
- keep watermarked previews and web JPEG downloads in 256 subfolders with an
  index of size and last use; cleanup no longer lists the cache, removes what
  was not used within the retention period, and drops the flat cache folders of
  earlier versions on its first run
- limit anonymous visitors per link and address to 3,000 gallery pages and
  3,000 newly rendered previews an hour; cached previews are free, and guests
  of different links behind one venue address do not share the limit. Refused
  previews are retried, and a refused page asks the visitor to wait a minute
- document the 1.0 capacity target (300 simultaneous guests on 4 vCPU with
  PHP-FPM and Redis, p95 below one second once previews exist) with
  measurements and sizing rules, and add the measurement stack in `tests/load/`
- run at most three ZIP downloads (selections and whole galleries) at once per
  gallery, because each keeps a PHP worker busy; the gallery checks first and
  asks visitors to try again in a minute instead of starting a fourth
- render the grid previews of every photo in the background after publishing,
  then the lightbox and filmstrip sizes, so guests of a freshly shared gallery
  no longer wait for previews; new photos in a published gallery are rendered
  the same way
- read the metadata of a public gallery page in one query and look up its XMP
  sidecars together, and resolve the page's photos from one folder listing
  instead of one lookup each: a page of 48 photos needs 36 SQL queries instead
  of 412 once its metadata is indexed, and 300 guests see a 95th-percentile
  response time below 300 ms instead of up to 2.3 s on the entry page
- scroll the public gallery as a normal web page, so phone browsers hide their
  address bar while guests scroll; the header stays at the top and the
  selection bar at the bottom

## 0.14.0 — 2026-12-11

Operations note: instances that serve public galleries need a distributed
memory cache (`memcache.distributed`, Redis recommended); see
`docs/OPERATIONS.md`.

Upgrade note: instances on 0.13.2 apply the new guest-upload link migration
when they update to this version.

Live Push note: cameras now authenticate with `Authorization: Bearer <token>`.
HTTP Basic never reached the app, because Nextcloud treats Basic credentials as
an account login and answered 401. Create or rotate each camera credential and
enter the token shown once in the camera or gateway.

- cull faster from the keyboard: 6–9 toggle colour labels, U clears the
  decision, ? lists every shortcut, buttons name their key, and Escape closes
  the topmost panel; Shortcuts, XMP sync and Client signal no longer stack
- split culling Tools into Filter, View and Sync, count active filters on the
  Tools button with a Clear beside it, and label progress as "6 of 8 reviewed",
  also on phones
- count submitted client selections in Review: a Submitted filter lists them
  first, and Open, Completed and All add up
- let clients leave selection mode with Done and keep their photos; Clear
  selection empties it with Undo, and Skip to selection reaches the bar from
  the keyboard
- show one chevron on every Studio select and give the navigation badge
  readable text in the dark theme
- show the highlights of a new release once after an update, with a switch in
  the dialog and under Studio settings, Updates; a What's new page in English
  and German lists the changes in plain words and is part of the in-app help
- read what clients wrote without leaving the Studio: Review lists client
  comments by photo, the comment count in the culling loupe opens the photo's
  comments, and the activity feed names the photo and says what happened
  ("Liked a photo", "Set a colour label") instead of "Like changed"
- mark client selections with a check mark in the culling filmstrip; the heart
  now means likes only, as in the loupe and on Photos
- show the previous and next arrows in the culling loupe on phones again
- keep a client's unsent selection after a reload, and offer Undo when they
  cancel a selection instead of discarding it silently
- open the client cover from the whole photograph: portrait photos are no
  longer cropped to landscape on the server and cropped again on phones, so
  the focus point decides what a tall screen shows, at up to 2400 pixels
- say "Your photos are ready" and offer the download on the cover of a
  completed gallery instead of below it
- show Feedback in the client lightbox only when the gallery collects
  comments, ratings or picks, instead of opening an empty sheet
- tell event guests on the main link when personal links were emailed and by
  which studio, and stop promising an email when links are shared directly
- keep the guest name dialog intact when it closes while its purpose changes
- give clients one gesture per gallery: galleries that collect a selection
  offer only Choose, all others only the heart; colour labels and file names no
  longer appear in the client view, and point comments are called notes on a
  spot
- show the chosen photos in the send dialog, centre it on wide screens, draw
  each field with a single outline and give the guest and send dialogs
  accessible names
- order the Review tab as decisions, selections and guest uploads on one
  surface, show the photos of a submitted round and keep Approve as its only
  primary action
- show client feedback while culling: likes, selections and comments mark the
  filmstrip and the focused photo, and a Client filter narrows the whole
  gallery to chosen or commented photos
- announce culling toggles and client counters properly: rating, colour and
  decision buttons report their pressed state in named groups, and the like,
  selection and comment counts on photo tiles are read with their meaning
- tidy the Share tab: the help button follows the sentence it explains, the
  client links are a flat list instead of a card within the card, one line
  separates them from Downloads, and a link named "Primary link" shows only
  the pin
- on a verified custom domain, show the gallery's own "no longer available"
  page for unknown links instead of Nextcloud's "Share not found"
- follow the Studio's Completed phase on the public page: without downloads it
  says the gallery is complete instead of inviting clients to choose photos
- show event guests only their own hearts instead of other guests' counts
- format comment dates like every other date, with the browser's region when
  Nextcloud only knows the language (no more US dates for British guests)
- give the personal Proofing Gallery settings their own page in Nextcloud's
  settings navigation, which the Studio links to directly
- Studio polish: the readiness chip appears only for drafts or when something
  blocks, the folder path keeps its Change button beside it, title alignment
  no longer overflows at 390 px, the Photos tab shows its skeleton instead of
  flashing the empty state, and empty group fields in the administration say
  "Choose groups…"
- hide folders from clients when none of their photos are visible through the
  link (for example below a link's minimum rating), and count only photos in
  the gallery total; a folder address without photos says so instead of
  calling the gallery empty
- align story text with the cover title, step long cover titles down a size,
  and frame new covers on the upper third so faces are not cut off
- make Live Push uploads work: camera credentials are a single access token
  sent as a Bearer header instead of HTTP Basic credentials
- hide photos rejected while culling from clients by default, with a switch in
  Design; existing galleries switch to hiding them on upgrade. A link's minimum
  owner rating and the rejection now bound listings in folder mode, previews,
  streams, downloads, contact sheets and feedback, not only the recursive list
- keep a public link's expiration date when the link is edited, and show the
  permission preset that matches the link instead of always "Presentation"
- make delete, revoke and other destructive buttons readable again and use
  Nextcloud's status colors for success, warning and error states
- name guest uploads, not gallery activity, when the upload inbox fails to load
- show password, expiry, downloads and uploads on each share link card, with
  copy, QR code, email and revoke actions in one menu
- give every gallery at most six tabs: an Overview with the activity feed,
  Photos, Design, Share (event delivery, or kiosk and Live Push for photo
  booths), Review when it applies, and Settings with General, Feedback rules,
  Team and notifications, Automation, Integrations, Privacy and Danger zone;
  culling opens from Photos and old deep links redirect
- reorganize the administration into access, defaults and branding, media,
  limits and sharing, status and domains, and documentation
- select several galleries to archive or restore them together, and open
  review, design or data export directly from a gallery's menu
- copy or open a gallery's client link from the gallery list and see when
  the link expires
- load the studio typefaces reliably and focus the title when setting up a
  new gallery
- close gallery menus on navigation, keep the layout steady when a scrollbar
  appears, and widen the team search field
- say "gallery" throughout instead of mixing it with "project", and replace
  technical labels such as "Index metadata" and "Recursive" with plain wording
- edit client links in a dialog with sections for the link, protection,
  visible photos, review round, feedback, permissions and navigation
- ask for confirmation in Nextcloud dialogs that name the consequence, instead
  of browser pop-ups; archiving a gallery acts at once and offers Undo
- choose folders with the Nextcloud file picker and administrator groups from
  a searchable list
- show a client link's name, password and expiry first and summarize the
  inherited feedback, download and navigation settings; switches turned off
  by the administrator are named once instead of shown disabled
- follow the Nextcloud theme, dark mode, high contrast and instance colour;
  the studio's own colour remains only for instances with the default colour
- move "Stop sharing" out of the share dialog's main actions and explain what
  it does
- start the gallery overview with its content and warn before changing the
  mode of a gallery clients already have; keep Upload and Cull in the Photos
  toolbar and move the other file actions to a menu
- describe every workflow feature in the administration and keep the active
  category visible on small screens
- count recipients, links and files with correct singular and plural forms,
  and replace jargon such as "Gallery root" and "HTTPS Live Push"
- speak the client's language in the public gallery ("Your feedback", "Choose
  your photos", "Keep" and "Set aside") and name each gallery by its purpose in
  the Studio, with a purpose filter that includes event deliveries and photo
  booths
- let guests like, choose, keep or set aside the photo in the lightbox by touch
  or with L, P and X
- give the public gallery an editorial look: a full-screen cover with the title
  on the photograph, warm neutral colours, square tiles, a floating selection
  pill, menus as popovers on desktop and action sheets on phones, and larger
  tiles on phones
- show guests where their selection stands (deadline, overdue, sent, changes
  requested, approved), thank them after sending, and offer one large download
  once the gallery is complete
- show the gallery's own page for archived, withdrawn and expired links and for
  links whose folder or share was deleted, instead of Nextcloud's "Share not
  found"
- add a kiosk area for photo booths with a QR code and live upload status,
  backed by `GET /api/v1/kiosk/galleries/{galleryId}`; the gallery API accepts
  `purpose=event|photobooth` and returns a `photoBooth` flag
- carry the Studio look into the administration and personal settings
- turn the Design tab into a live preview beside its controls, with a phone
  frame at real 390 px width; client order, grouping and hidden photos move to
  Photos and the watermark to Share
- show review rounds as cards with their status and due date, Approve and
  Request changes up front and the rest in a menu; choose Calendar and Deck
  targets once under Settings, Integrations
- list client links compactly with their active protections and status, and
  fold away revoked and expired links
- jump from a readiness warning to the place that fixes it, undo the last
  autosave, search the help, and group Needs attention by task
- keep focus in the new-gallery dialog when you click or type before its second
  step has faded in; the title was selected and overwritten before
- document which interfaces stay compatible from 1.0 and how deprecations are
  announced, in English and German

## 0.13.2 — 2026-11-27

Upgrade note: this release adds a per-folder table for media counts. The first
count after the update walks each gallery once; later changes recount only the
folders that changed.

- choose pages or continuous scrolling for each gallery's public links
- request the next file block earlier and show decoded tiles immediately in
  continuous galleries
- browse across gallery batches in the guest lightbox while keeping the photo
  counter tied to the current folder and filters
- use swipe and full-width thumbnails in the mobile lightbox, and hide the
  toolbar and filmstrip together when zooming with auto-hide enabled
- keep the lightbox controls hidden while swiping and reveal them with a tap
- allow left-button dragging to pan a zoomed photo without closing the viewer
- return to the gallery with one tap, including after swiping or opening a
  direct photo link
- keep Previous and Next photo reachable by keyboard and screen reader when
  the mobile lightbox hides its controls, and show the controls when one of
  them receives focus
- count photos and videos in the owner gallery list much faster, and after a
  change recount only the folders that changed
- load public folder and collection pages with far fewer database queries,
  and keep large folders cached when the server uses Memcached
- archive and purge galleries whose shared folder or file was deleted
- record one share-audit view per visit in continuous galleries instead of
  one per loaded batch

## 0.13.1 — 2026-11-25

Upgrade note: installations on PHP 8.2.35 must upgrade to PHP 8.2.36 or newer
before updating the app. Nextcloud 33–35 remain supported.

- improve photo selection in shared galleries with stable selection controls,
  visible keyboard focus, and selection outlines in high-contrast mode
- keep the final grid row consistent for equal-format photos and preserve the
  target size for mixed formats; improve foreground contrast on gallery accents
- update runtime and development dependencies, including security fixes for
  follow-redirects and minimatch
- integrate Nextcloud Dialogs 8 and verify upload feedback and file conflict
  handling on desktop and mobile

## 0.13.0 — 2026-10-30

- support Nextcloud 33–35; Nextcloud 31/32 no longer receive app updates
- use the modern Files integration throughout; new local instances use Nextcloud 35

- update frontend libraries and browser test tools; fix security findings in
  markdown-it, follow-redirects, DOMPurify, and fast-uri
- modernize the frontend toolchain with jsdom 30 and TypeScript 6
- include displayed ratings and comment counts in review button labels for
  assistive technologies and voice control
- require PHP 8.2.35 or newer and update the PHP test tooling to PHPUnit 11;
  upgrade PHP before updating the app on installations running an older version

- let Fotobox kiosks show and print a photo's QR code before uploading it:
  galleries return a `photoLink`, and the guest page waits for the photo and
  opens it once it arrives

- show each project's phase and the client work waiting for the photographer
  (open selections, uploads to approve, submitted or overdue review rounds,
  links expiring within a week) on gallery cards, in a new "Needs attention"
  view and in an Overview status panel with the client link
- show selections as cards with photo thumbnails, an open/completed filter and
  one primary action; show client likes, selections and comments per photo and
  keep portrait thumbnails uncropped in the Photos workspace
- flag overdue review rounds, use one locale-aware date format, open Share with
  the client links and keep the guest sort order in Design
- show a separate error state with retry when galleries cannot be loaded
- give proofing clients a visible "Select photos" bar with the selection count,
  rules and due date, and a prefilled "Send selection" step
- render shared galleries without Nextcloud page chrome: link previews for
  messengers, a gallery-specific home-screen manifest and theme color, and no
  Nextcloud app banner
- show the cached grid image while the full lightbox image loads, use an opaque
  lightbox backdrop and hide file names there unless the gallery shows them
- fix invisible like badges and solid button labels, missing Ionic spacing,
  clipped titles on phones and inconsistent selected-tile states

Upgrade note: Nextcloud 33–35 is required; installations on 31/32 must upgrade
Nextcloud before updating the app. PHP 8.2.35 remains the app minimum; Nextcloud
35 requires PHP 8.3 or newer. Back up the database, configuration and data before
upgrading. Existing gallery covers, link restrictions and feedback are preserved;
media counts continue rebuilding through background jobs after the upgrade.

- fix recursive media counts, cover previews and favicons; preserve custom heroes
- harden access checks, private guest uploads, recoverable review delivery and
  event publication; retain original media and scoped links during recovery
- add bounded orphan metadata maintenance and reliably release database cursors

## 0.12.0 — 2026-10-09

- preserve separately configured primary-link download, upload, export, metadata
  and navigation settings; offer independent permission and navigation inheritance
- synchronize native download restrictions with effective gallery and link rules

- honor the chosen project purpose when applying gallery defaults; start new
  proofing projects with private star ratings and pick/reject feedback
- explain administrative, gallery and link feedback restrictions; let primary
  links explicitly inherit feedback permissions or retain their own choices
- enable client ratings by default on new installations while preserving
  existing administrative settings and restrictions during upgrades
- apply feedback permissions consistently to public viewing and mutations,
  and keep filename CSV exports working when client ratings are disabled

- show the white app icon in the header and app menu and the dark one on light
  backgrounds such as the administration settings, notifications and search

- simplify the owner workspace, expose photo sorting on desktop and mobile,
  improve gallery action menus and organize design settings with a reachable
  mobile preview
- preserve cross-gallery deep links and browser history, save pending edits
  before switching galleries, and ignore outdated gallery load responses
- update frontend libraries, development tools and pinned GitHub Actions;
  require upgrades from the latest stable release before publishing

Upgrade note: existing administrator choices and public-link restrictions are
preserved. New installations enable client ratings by default; new proofing
projects enable ratings and pick/reject when permitted by the administrator.
Primary links can inherit feedback, delivery permissions and navigation
independently, while separately configured links retain their settings.
Previously overwritten settings cannot be recovered without historical data.

## 0.11.0 — 2026-10-04

- add administrator defaults, per-gallery image ordering, and personal visitor
  choices with a reset action; sort naturally by filename or by capture date,
  last modified date, or file size in either direction across galleries,
  collections, and culling
- index capture dates privately in bounded background jobs, keep images without
  a capture date at the end, and preserve pagination and the active image when
  changing the sort order
- add a Fotobox project workflow and authenticated gallery provisioning and
  JPEG upload API with repeatable requests and stable photo links for QR codes;
  external photobooth software can integrate with the API and is not included
- preserve each public link's folder restrictions when changing a gallery source;
  report missing folders and disable links without matching folders until repaired
- recover deleted gallery shares explicitly while retaining link identities and
  review history, and keep folder names visible in public galleries
- apply public preview language changes consistently, keep concurrent public
  link listings read-only, and improve action-label contrast
- update frontend, PHP tooling, and GitHub Actions dependencies; strengthen
  browser setup checks and verify published package attestations

Upgrade note: existing collections keep their original order. Capture-date
indexing continues in the background after upgrading; images can move into
their dated position as metadata becomes available. Images without a capture
date remain visible at the end. Gallery and visitor sort choices do not grant
access to additional folders or expose private capture-date metadata.

## 0.10.0 — 2026-09-10

- make collaborative reviews clearer with separate general feedback and image
  discussions, labelled review colors, localized headers, and account
  attribution for signed-in reviewers while retaining guest authorship
- keep ratings, selections, and link restrictions private, and safely refresh
  open viewers after a user or guest is removed
- preserve image discussions across replies and deletions, while keeping
  annotations aligned during zoom and improving touch panning
- make updates safer for existing galleries and event deliveries by completing
  required data updates before the new version becomes active
- update bundled third-party libraries to address known security advisories

## 0.9.1 — 2026-09-06

- fix upgrades for installations left in maintenance mode by 0.9.0: install 0.9.1
  and run the normal Nextcloud upgrade again without deleting galleries, links,
  feedback, or background jobs
- keep cleanup jobs running reliably after an upgrade so existing galleries can
  continue their automatic data maintenance
- add an automated recovery test that reproduces the failed 0.9.0 upgrade and
  verifies recovery with 0.9.1 on SQLite, MariaDB, and PostgreSQL

## 0.9.0 — 2026-09-04

- add guided **New project** workflows for showcases, finished-photo delivery,
  client selections, collaborative review, receiving files, and private event
  folders, with workflow-specific gallery modes and moderated upload inboxes
- add Studio workspaces for overview, photos, culling, design, links, review,
  team, automation, privacy, and history, including reusable artwork assets and
  a live design preview
- improve owner and client review with photo comparison, loupe and filmstrip
  culling, annotations, comments, named selections, and per-link selection
  limits and due dates; submitted selections can be locked for delivery
- add private event delivery for schools, sports, and other volume jobs with a
  recipient ledger, CSV import, encrypted contact data, locales, assigned
  shared/group/private folders, one-time PINs, invitations, scheduled release
  waves, retries, repairs, and link rotation
- keep every event recipient inside their assigned folders and apply layered
  access rules at gallery, public-link, and release-wave level
- let owners choose whether guests can download nothing, individual files,
  saved selections, or the complete gallery; offer original or metadata-free
  JPEGs, optional watermarks, and printable contact sheets
- refresh public galleries with responsive mobile navigation, appearance themes,
  album covers, story layouts, event albums, richer metadata, private client
  identity signals, comparison, annotations, and improved mobile actions
- expand the user and administration guides for project setup, event delivery,
  settings, privacy, downloads, and operational workflows

## 0.8.2 — 2026-08-19

- rebuild public galleries as platform-adaptive Ionic apps with Geist typography,
  coral accents, native headers and sheets, swipe paging, and no fixed bottom bar
- add policy-gated whole-gallery ZIP downloads, reels-style slideshow progress,
  and accessible hover and focus contrast across light and dark Ionic sheets
- speed up multi-file owner uploads with batched session creation, parallel
  direct streaming for small files, capability-aware browser concurrency, and
  destination locks limited to the final conflict-safe commit

## 0.8.1 — 2026-08-18

- allow owner, guest, direct, and Live Push uploads to finalize concurrently by
  coordinating individual sessions and serializing only the shared destination
  commit, including conflict-safe names for simultaneous matching files
- return deterministic HTTP 423 `upload_busy` responses with bounded lock waits
  and retry only owner finalize requests without retransmitting uploaded chunks
- harden the experimental Context Agent integration with four explicit
  read-only tools, privacy-minimized results, deterministic schemas, and a
  reproducible live evaluation workflow
- consolidate risk-aware CI gates, stabilize scheduled scaling and SQLite
  upgrade coverage, and refresh reviewed frontend, PHP, and Actions dependencies

## 0.8.0 — 2026-08-08

- keep large custom-domain histories bounded with status-scoped cursor pages,
  server-side search, responsive incremental loading, and in-place operations
- register periodic maintenance through Nextcloud app metadata so application
  requests no longer reset cron timestamps or trigger daily jobs repeatedly
- make schema-dependent lifecycle and gallery-list backfills resumable after
  upgrades, retry failures from a persisted cursor, and report their state in
  native setup checks and operational health
- harden Calendar, Deck, and Talk review links against duplicate or orphaned
  resources and distinguish the stable agent API from the experimental Context
  Agent module in capabilities
- add a checksummed public-release upgrade baseline, full privacy-purge and cron
  regression coverage, larger scheduled scaling fixtures, and live optional-app
  integration CI
- pin the persistent Studio environment by platform digest while keeping the
  disposable development stack on current image tags; add safe refresh and
  diagnostic workflows that preserve volumes and never migrate implicitly
- resolve release-script CodeQL findings, enforce Node 24.11 before frontend
  gates, and update actionable transitive JavaScript security fixes
- reorganize owner projects into deep-linkable Overview, Photos, Cull, Design,
  Share, Review and secondary workspaces, with client results shown before
  configuration and legacy links normalized automatically
- refine the Editorial Darkroom with a focused loupe/inspector split, deliberate
  tap-to-toggle and swipe navigation, and viewport-safe desktop and mobile chrome
- add deep-linkable administration categories, live operational health refresh,
  and a shared mobile-safe Save/Discard bar for administrator and personal settings

## 0.7.0 — 2026-08-07

- radically modernize public galleries with configurable compact and immersive
  openings, refined glass surfaces, responsive controls, and animated viewing
- preserve complete portrait and landscape photographs in justified grids and
  replace cropped list strips with a useful photographic contact sheet
- make the lightbox touch-safe with tap-to-toggle controls, bidirectional swipe
  navigation, pinch zoom, two visible arrows, and a hideable session filmstrip
- keep culling navigation and virtualized side or bottom filmstrips within the
  viewport across large collections and narrow mobile layouts
- add a reproducible 30-photo local Studio library and six polished desktop and
  mobile screenshots for the Nextcloud App Store

## 0.6.2 — 2026-08-06

- repair legacy gallery share tokens with a new idempotent upgrade migration
  while preserving existing primary public links and archived-gallery safety
- update the transitive build-time `fast-uri` dependency to 3.1.5 to resolve
  GHSA-7p8r-x3mc-p8w7 without unrelated lockfile churn
- stabilize owner-dashboard visual verification and retain Playwright reports,
  traces, screenshots, and videos when browser CI fails
- add reproducible signed packages and protected publication to the Nextcloud
  App Store alongside checksums, an SPDX SBOM, and artifact attestations

## 0.6.1 — 2026-08-02

- keep virtualized public-gallery rows below immersive headers on desktop and
  mobile so every image remains visible and interactive
- preserve guest feedback actions while collaboration updates are delayed or
  temporarily rate-limited, including fast interactions during initialization
- let compact culling controls scroll out of the way while keeping the photo
  and bottom filmstrip together inside the viewport
- cover automatic side and bottom filmstrip placement in the real Nextcloud
  browser flow and reset the Docker gateway during local E2E preparation

## 0.6.0 — 2026-08-02

- redesign public galleries as immersive, mobile-first presentations with
  configurable title visibility, photo count, title sizing, and local modern or
  editorial typefaces
- add minimal, compact, and cinematic openers plus an immediate desktop and
  phone live preview for unpublished design changes
- migrate existing galleries to the new modern presentation defaults while
  retaining validated settings compatibility
- keep every photo reachable in narrow one-column galleries with corrected
  window virtualization, resize measurement, and independent pagination
- reshape owner culling around a viewport-bound, virtualized Lightroom-style
  filmstrip that adapts between the right side and bottom placement
- persist each photographer's filmstrip preference across devices and add
  focused previous/next navigation with automatic active-thumbnail tracking

## 0.5.1 — 2026-08-02

- fix SPDX SBOM generation for release archives
- make release publication independent of a checked-out Git worktree
- migrate existing public links in cursor-free batches for reliable SQLite upgrades

## 0.5.0 — 2026-08-02

- publish the first stable GitHub release with verified Nextcloud 31–34 support
- add bilingual user and administrator guides both offline in the app and on GitHub Pages
- add reproducible release, documentation, dependency, and security automation
- document contribution, support, disclosure, privacy, and release verification workflows
- remove private maintainer contact data and prepare a sanitized public Git history

## 0.5.0-alpha.3 — 2026-08-02

- make archive and restore fail closed while preserving public-link credentials
- stream media and ZIP exports, bound request bodies, and commit uploads atomically
- add retryable video leases plus atomic media and generation-based search indexing
- enforce feature gates, scoped presentation assets, public rate limits, and collaboration quotas
- revalidate custom domains continuously and fail closed when verification becomes stale
- align Live Push with its implemented HTTPS PUT ingress and clarify local metadata search
- split workflow routes out of the gallery controller and expand lifecycle cleanup

## 0.5.0-alpha.2 — 2026-08-02

- Added upload-only Live Push credentials with independent rotation and
  revocation for direct camera-to-gallery delivery.
- Added administrator-approved custom gallery domains with DNS ownership,
  public-address, TLS, and Nextcloud endpoint verification.
- Added optional local semantic search and video derivatives with explicit
  capability reporting and privacy-safe lifecycle cleanup.
- Split growing gallery workflows into focused repositories and services,
  modernized the frontend toolchain, and tightened responsive navigation,
  action-menu layering, accessibility, and reduced-motion behavior.

## 0.5.0-alpha.1 — 2026-08-01

- Added an indexed, cursor-paged media foundation with recursive folder views,
  folder/type grouping, bounded virtual grids, and resilient progressive images.
- Added a keyboard-first owner culling desk with ratings, picks/rejects, color
  labels, undo, saved cross-device views, and conflict-aware Adobe XMP sync.
- Replaced single-link delivery with independently scoped public links and
  per-link locale, view, download, metadata, upload, feedback, expiry, password,
  owner-rating threshold, audit, and native Nextcloud share controls.
- Added private client star ratings and pick/reject signals with owner-only
  aggregation and an explicit, idempotent preview-before-promotion workflow.
- Added configurable slideshows that pause in hidden tabs, accessible shortcut
  help, and privacy-bounded RFC 4180 UTF-8 CSV composers for owners and guests.
- Hardened collection policy serialization, collection media membership,
  scoped comment mutation, and cross-link selection export authorization.
- Refined the bold responsive culling and public interfaces with 44-pixel touch
  targets, sticky mobile action decks, visible keyboard focus, and reduced-motion
  alternatives.

## 0.4.0-alpha.3 — 2026-08-01

- Added grouped, localized Nextcloud notification-center alerts for comments,
  completed selections, client uploads, manager assignments, and automatic
  public-link revocations with deep links and bounded retries.
- Added separate per-gallery and personal defaults for native notifications and
  email digests while preserving existing email subscriptions during upgrades.
- Completed the native Activity integration and exposed notification delivery
  availability, pending work, and failures in the administrator system status.

## 0.4.0-alpha.2 — 2026-07-31

- Added a dedicated global administration area with server-enforced feature,
  publishing, group-access, retention, branding, and gallery-default policies.
- Added personal cross-device defaults for project creation, design, language,
  lifecycle suggestions, folders, and automatic activity subscriptions.
- Surface effective capabilities from Proofing Gallery and inherited Nextcloud
  sharing policies while preserving existing public links until explicit revoke.
- Added conflict-aware APIs to preview and apply selected defaults to existing
  galleries, plus bounded bulk revocation and reusable instance logos.

## 0.4.0-alpha.1 — 2026-07-31

- Added purpose-led project creation with safe in-app Nextcloud folder creation.
- Added optimistic revisions, automatic settings saves, offline retry, and conflict recovery.
- Reshaped gallery administration around Plan, Photos, Style, Delivery, and Results.
- Added concurrent owner upload progress with partial success and per-file retry.
- Added workflow completion plus opt-in automatic link revocation and recoverable archiving.
- Unified download controls in the Delivery workspace and expanded German localization.

## 0.3.0-alpha.1 — 2026-07-31

- Index bounded EXIF and IPTC image metadata into Nextcloud FilesMetadata and
  add owner filters for capture date, camera, lens, keywords, and ratings.
- Keep public metadata private by default and let owners expose only selected,
  privacy-safe fields per gallery; GPS data is never included publicly.
- Add conflict-safe, Adobe-named XMP sidecars for descriptive metadata without
  modifying originals or discarding unrelated third-party XMP properties.
- Export client selections into standard XMP rating, label, keyword, and
  Lightroom hierarchy fields plus a versioned Proofing Gallery namespace.
- Add administrator bounds for metadata file size, batch processing, and XMP
  writes, with responsive owner and public metadata interfaces.

## 0.2.0-beta.4 — 2026-07-31

- Add an expressive, image-led gallery shell, animated lightbox and feedback
  panels, mobile action rails, and clearer content/settings workspaces.
- Add owner-side batch operations, file version replacement and restoration,
  QR sharing, richer selection management, and expanded mobile/a11y coverage.
- Revalidate clean installs, upgrades, packages, bundle budgets, and the full
  Nextcloud 31–34 database compatibility matrix.

## 0.2.0-beta.3 — 2026-07-31

- Add owner-scoped gallery presets with validated design, access, feedback,
  and public-language defaults while preserving source folders and share links.
- Let owners explicitly deliver public galleries and invitation mail in English
  or German, independent of the owner's current interface language.
- Add reusable plain-text invitation templates with bounded, server-rendered
  gallery, owner, and URL placeholders and an editable final message.
- Add opt-in event subscriptions for owners and individual managers with
  immediate or daily delivery, locale controls, deduplicated worker retries,
  and scoped unsubscribe links.
- Cover reusable workflows, mail delivery, accessibility, mobile layout,
  upgrades, packaging, and supported Nextcloud/database combinations.

## 0.2.0-beta.2 — 2026-07-31

- Scale collection assembly with owner-only source filtering, gallery and
  current-folder search, bounded pagination, stable selections, and stale
  response protection.
- Reconcile only empty, unreferenced collection anchors older than 24 hours
  through bounded daily cleanup and an administrator dry-run endpoint.
- Lazy-load public lightbox, feedback, and upload code, defer collaboration
  bootstrap beyond first paint, and enforce a 55 KiB eager public JS budget.
- Add deterministic collection, anchor-safety, browser, accessibility,
  security, bundle, and throttled Chrome DevTools performance regressions.

## 0.2.0-beta.1 — 2026-07-31

- Add ordered virtual collections across the owner's existing galleries
  without copying original media.
- Keep collection delivery behind an empty native Nextcloud link-share anchor
  and revalidate membership and source readability for every media request.
- Add an owner collection builder with optimistic revision protection and
  explicit unavailable-source recovery.

## 0.1.0-beta.4 — 2026-07-31

- Cache gallery media summaries by source-folder ETag so unchanged owner
  lists avoid repeated directory scans while retaining deterministic covers.
- Split notification dialogs from the owner shell and enforce raw-entry and
  eager-gzip bundle budgets during every production build.
- Distinguish never-run, healthy, overdue, and failed cleanup jobs with safe
  operational diagnostics in the Nextcloud administrator settings.
- Extend automated recovery, cache, public-bootstrap, policy, and lifecycle
  regression coverage.

## 0.1.0-beta.3 — 2026-07-31

- Add stable source-folder status and a safe owner-only recovery flow that
  preserves the native public-share token and existing feedback history.
- Return file counts and cover identity with gallery lists, eliminating the
  per-gallery preview request fan-out, and lazy-load settings and modal code.
- Bootstrap the first public media page in the authenticated server response
  and preload the first image to improve first-media rendering.
- Add server-wide administrator policies for uploads, deliveries, and
  retention plus cleanup, queue, and preview-cache health diagnostics.
- Configure Beads Dolt synchronization through the Git remote and verify a
  clean cross-machine bootstrap.

## 0.1.0-beta.2 — 2026-07-30

- Replace the long owner settings page with task-focused Overview, Design,
  Access, Feedback, and Activity workspaces.
- Add real gallery covers and media previews, compact gallery rows, explicit
  archive restoration, and permission-aware owner, editor, and viewer roles.
- Add user and group access management directly to the Access workspace.
- Add compact and cinematic public openers, a mobile feedback sheet, a
  viewport-safe lightbox, and a non-overlapping public footer.
- Clarify password updates so an empty form no longer removes an existing
  gallery password unintentionally.
- Pause background collaboration polling while the public page is hidden and
  improve control names, form metadata, responsive navigation, and empty
  states.

## 0.1.0-beta.1 — 2026-07-30

- Add folder-backed presentation and collaborative proofing galleries.
- Add native Nextcloud public shares, passwords, expiry, invitations, and
  user/group gallery managers.
- Add responsive public gallery, lightbox, video streaming, customizable
  branding, and server-rendered preview watermarks.
- Add likes, colors, comments, annotations, named selections, exports,
  downloads, ZIP delivery, and printable contact sheets.
- Add resumable guest uploads with a hidden moderation inbox.
- Add activity provider, email notifications, and lifecycle cleanup.
- Add English/German localization, accessibility and visual E2E checks, and a
  Nextcloud 31–34 × SQLite/MariaDB/PostgreSQL compatibility matrix.
- Add reproducible App Store packaging and operator, privacy, architecture,
  user, and development documentation.
