# User guide

This guide describes Proofing Gallery for gallery owners and managers.
The controls available to you can be restricted by your Nextcloud administrator.

After an update, the Studio shows the most noticeable changes once. Turn this
off in the dialog or under **Studio settings → Updates**; the
[What's new](https://soerennb.github.io/nextcloud-proofing_gallery/en/whats-new/)
page, also under **Help → What's new**, lists every release.

## Glossary

Each gallery has one **purpose**, shown as a labelled chip in the gallery list,
its filter and the workspace header:

| Purpose | Meaning |
| --- | --- |
| **Deliver finished photos** | Clients view and download the final photos. |
| **Present photos** | An image-first presentation without feedback tools. |
| **Collect a selection** | Clients choose photos and send one selection. |
| **Review together** | Clients comment, label, rate and choose photos. |
| **Receive files** | Clients upload files into a moderated inbox. |
| **Event delivery** | Each recipient gets a private link to shared and personal photos. |
| **Photo booth** | A live gallery that a kiosk fills during an event. |
| **Custom setup** | Settings changed beyond one of the purposes above. |

A new gallery starts from one of the first five purposes or from **Photo booth**.
**Event delivery** is the **Separate client deliveries** choice of **Deliver
finished photos**, and **Custom setup** is what a gallery becomes when you
change its settings, so neither is offered as a starting point or as your
preferred purpose.

**Client interaction** is a technical detail under **Settings → General**: **View only**
hides all feedback tools, **With feedback** turns on the feedback features the
gallery allows. **Client** means the people who open a shared link; **client
language** is the language of the public gallery and its emails, and **Follow
device** uses the visitor's browser language or colour scheme.

## Create a gallery

1. Open **Proofing Gallery** and choose **New gallery**.
2. Choose the purpose that matches the job: **Present photos**, **Deliver
   finished photos**, **Collect a selection**, **Review together**, or
   **Receive files**.
3. Enter a title, then choose from the audiences and sources that fit that job.
   Existing folders, new folders, and curated collections remain available
   where they make sense. Delivery, presentation, selection, and proofing jobs
   can also create private links from event folders.
4. Review the source and media count before configuring delivery. A receive-files
   gallery starts with one moderated upload inbox and cannot use collections or
   event delivery.

For a photo booth event, choose **Photo booth** instead. Enter an event title, parent
folder and design, then choose **Create and publish**. This shared gallery is
public immediately, even before the first upload. Copy its gallery link and
copy or download the kiosk connection configuration. Later, **Kiosk & Live
Push** shows the same configuration with a QR code and the kiosk's upload status.
Account and app password are configured separately in the kiosk. The guide
[Running a photo booth event](https://soerennb.github.io/nextcloud-proofing_gallery/en/photo-booth-guide/), also under **Help → Photo
booth events**, walks through an event from setup to clean-up; the
[photo booth integration](https://soerennb.github.io/nextcloud-proofing_gallery/en/kiosk-integration/) reference describes the kiosk API
and the QR workflow.

A folder gallery references one existing folder. A collection combines files
from several folder galleries without copying them. Collection sources must
belong to the same owner, and collections cannot accept guest uploads.

The wizard keeps three choices separate: the gallery purpose describes the
workflow, the gallery mode is **Presentation** or **Proofing**, and the delivery
mode is **Standard** or **Event**. Event delivery is available for the delivery,
showcase, selection, and proofing purposes; receive-files galleries use one
moderated upload inbox and do not support collections or event delivery.

### Duplicate a gallery

To start a new job from an existing gallery, open its actions in the gallery
list and choose **Duplicate…**, or use **Settings → General → Duplicate
gallery…**. Only the owner can duplicate a gallery. The copy is a draft with
the same source folder or collection files, settings and design. Its client
links are copied with their permissions, folders and language, but inactive:
they have no address and no password yet. After you publish the copy, open
**Share** and choose **Activate link** on each link you need; activation gives
it a new address and lets you set a password and an expiry date. **Remove
link** drops a copied link you do not need. Selections, comments, ratings,
guests and event recipients stay with the original.

## Image sorting

New galleries copy the studio default sort. In **Photos → What clients see →
Order for guests**, choose
filename, capture date, last modified date or file size and the direction. **Use
the studio default** copies the current administrator setting; later changes
to that setting do not change existing galleries. Collections can also use their
original stored membership order. Existing collections retain that order on upgrade.
Sorting in **Photos** and **Cull photos** changes only your own view, marked
**Only your view**, and uses the same direction words (A to Z, Oldest first,
Smallest first).

Visitors choose an order under **More options → Display**, saved in their browser
for that link. **Use gallery default** clears only their sort override. Explicit
`sort` and `order` URL parameters take priority over the saved visitor choice.
Filename order is natural and case insensitive (`img2` precedes `img10`), across
subfolders, with file ID as the final tie breaker. Story sections retain their
authored order.

Capture dates come from XMP `exif:DateTimeOriginal`, then embedded EXIF, then cached
Nextcloud Photos metadata. EXIF offsets are normalized to UTC; missing offsets
are interpreted as UTC. Files without a date remain visible at the end in both
directions. Modification time is never substituted for a capture date. Dates are
indexed in bounded background batches. Pending dates may move into their final
position as indexing completes. Sorting remains available when capture dates are
hidden by the public metadata policy; capture-date cursors are encrypted.

## Deliver a volume event privately

For schools, sports events, and other jobs with many recipients, keep shared
photos and each participant's photos in separate subfolders of one gallery
folder. Choose **Private links from event folders** when creating the gallery.
The gallery opens directly in Event delivery; there is no separate publish step.

Work through **Photos**, **Access**, **Recipients**, and **Release**. Use an
existing Nextcloud folder, or choose or drop a local event folder while
retaining its subfolders. Assign each folder exactly one role: everyone, group,
private, or not delivered. The recipient ledger combines contact editing, exact
shared/group/private scope, current link, and link history in one row per
recipient. The final action publishes the hidden technical base when needed and
creates the client links.

In **Release**, choose the download access for the delivery round: disabled,
individual files, saved selections, or files plus the entire gallery. The
setting applies to every shared, group, and private folder in the round, while
each recipient remains restricted to their assigned folders. Existing released
links are not broadened automatically when a later round uses a wider policy.

Folder names provide initial recipient names. For large lists, expand the CSV
import in the recipient step and use `folder`, `name`, `email`, `locale`, `pin`,
and optional `groups` columns. Drafts, schedules, individual links, exports,
retries, repairs, and link rotation remain in the recipient and release areas.
Email addresses are encrypted at rest.

The final **Release** step creates one scoped link per recipient. The link only
contains the shared folders, any assigned group folders, and that recipient's
private folder. A successful release can be inspected in the ledger; failed
recipients can be retried without recreating successful links.

Guests who open the event's main link instead of their personal link see when
the links were sent. Once a round with email invitations is released, the page
also offers **Send my personal link again**: a guest enters the address their
invitation went to, and if that address belongs to an invited recipient, the
same personal link is emailed again in the background. The page answers every
address the same way, so it never reveals who is on the guest list; each
address can ask once an hour, each network five times an hour, and a recipient
invited in the last 15 minutes is not emailed again. The ledger records these
resends like any other invitation.

## Work through a gallery

The gallery workspace separates the common tasks:

- **Overview** is the gallery's cockpit: the gallery phase, the client link,
  the client work waiting for you, source and media summary, and the activity
  feed. Activity is grouped by visit: each guest's actions within half an hour
  form one block, and repeated actions show as one line with their files.
  **QR code** next to the client link shows it ready to scan, with copy and
  PNG/SVG download; the gallery list offers the same as **Show QR code** in a
  gallery's menu (for the main client link). Right after publishing, the card
  shows how far sharp previews for guests are prepared.
- **Photos** manages folder content, uploads, metadata, and collections.
  Click a photo to see it large and step through the folder with the arrow
  keys. When rejected photos stay hidden for clients, a photo's ⋯ menu offers
  **Hide from clients** and **Show to clients**; this is the same reject as in
  culling.
  **Cull photos**, at the right end of the section bar (in the section menu
  on a phone), switches to the culling mode with ratings, picks, rejects,
  color labels, saved views, and explicit XMP synchronization. **What clients
  see** sets the order for guests, folders and grouping, and whether rejected
  photos stay hidden.
- **Design** shows a live preview next to its controls, on a desktop or a
  390-pixel phone frame: opening style and title image, title display,
  typeface and size, layout, spacing, corners, theme, logo, accent, welcome
  text, photo viewer, image information, and the gallery preview image.
- **Share** lists the client links compactly: name, the end of the link
  address, a lock, calendar, download, or upload icon when that protection or
  permission is on, the status, and copy, edit, and more actions. Revoked and
  expired secondary links fold away under **Inactive links**. Password, expiry,
  and downloads are changed per link. **Preview watermark** marks previews in
  every client link; originals are never watermarked. Event deliveries show **Event
  delivery** here; a photo booth shows **Kiosk & Live Push** with the QR code,
  the connection configuration, the kiosk's live upload status, and camera
  uploads.
- **Settings** links to **Downloads and watermark**, which live under
  **Share** with the client links.
- **Client results** contains review rounds, client selections, client comments (by photo,
  newest first), exports, and upload moderation. Selections are filtered by
  **Open** (sent by a client and not yet marked completed by you; selections
  submitted in a review round are labelled **Submitted for decision** and come
  first), **Completed** and **All**. It appears for galleries that collect decisions (choose photos,
  review together, collect uploads, custom) and for any gallery whose clients
  are waiting for an answer.
- **Settings** is divided into **General** (title, client interaction, client
  language, presets), **Feedback rules**, **Team & notifications**,
  **Automation**, **Integrations** (review follow-up and camera uploads),
  **Privacy**, and **Danger
  zone** (archive). Data deletion under Privacy becomes available once the
  gallery is archived. Older links to Team, Automation, Privacy, or History
  open their new place.

Gallery cards show the gallery phase (Draft, Preparing, With client, Client
responded, Completed) and what waits for you: open selections, uploads to
approve, submitted or overdue review rounds, and links that expire within a
week. The **Status** filter of the gallery list uses the same phases. **Needs
attention** in the navigation lists exactly these galleries; its
badge counts them. Completed and archived galleries never appear there. A group
with several galleries offers **Select all**, so the same task, such as archiving
galleries whose folder is gone, is done once from the selection bar.

Clients see the same phase: a completed gallery shows **Your photos are
ready** with a download button when downloads are allowed, otherwise **This
gallery is complete**, and it no longer invites them to choose photos.

Gallery cards and **Overview → Gallery content** show separate image and video
counts across all subfolders. Only supported, readable media counts; folders,
hidden files, and unavailable collection entries do not. Counting runs in the
background, including beyond the media-index limit. While it updates, the last
complete numbers remain visible with a status message. A gallery can be published
as soon as at least one available image or video has been confirmed.

The overview cards choose an image automatically, including images in subfolders:
a photo you picked or rated three stars or more comes first, otherwise the first
image.
Use **Change preview image** in a card's action menu or in **Gallery details** to
select an image or return to **Choose automatically**. The picker lets you browse
folders, search filenames in the current folder, and load further images.

Under **Design → Public title image**, **Use preview image** follows your manually
selected preview image. **Choose a different image** keeps a separate title image;
**No title image** disables it. Without a manually selected preview image, **Use
preview image** shows the automatically chosen one. A portrait title image is
shown from its upper part until you move the cover focus. Inherited images are only shown within a link's permitted
folders. Existing title images remain separate on upgrade.

Changes to gallery settings use revision checks. If another browser changed the
same gallery, reload the current state instead of overwriting it blindly.

Settings are intentionally layered. Administrators define instance policies and
defaults, owners configure the gallery, each public link can further restrict
access, and an event release wave can restrict its own recipient links again.
The most restrictive applicable policy wins; a client cannot use a capability
that is disabled at an earlier layer.

Under **Studio branding**, administrators can set a **Studio contact**: an email
address or a web address starting with `https://`. Clients see it as a contact
button on the page of a link that no longer works and on an event's main link,
where guests need their personal link. Without a contact, these pages only name
the studio.

The search in a client gallery looks at file names only; its field says so.

When an owner uploads files whose names already exist, Proofing Gallery opens
the standard Nextcloud conflict dialog before transferring them. Each incoming
file can replace the existing file, be kept under a numbered name, or be
skipped. Replacing creates a new file and clears the old file's gallery review
data; use **Upload new version** when comments and selections must stay attached.

A new version of a file, or a file changed in Nextcloud under the same name,
shows its new image on the next visit: preview addresses carry the file's
version, so browsers neither keep the old picture nor download unchanged
previews again. A running photo booth also updates replaced photos that are
already on screen.

## Cull and organize photographs

The culling view is keyboard friendly. Arrow keys move between images, number
keys 0–5 set ratings, **P** toggles pick, **X** toggles reject, **U** clears the
decision, 6–9 toggle the red, yellow, green and blue labels (purple has no
key; click its swatch), Space selects, and Ctrl/Command+Z undoes the most
recent batch. **?** or **Shortcuts** lists every key; Pick, Reject and the
color swatches show their key, the other buttons name it in their tooltip, and
Escape closes the topmost panel. The header counts how many photos of the whole
gallery are reviewed, also while a filter shows only some of them. **Saved**
appears briefly after each change; a change that could not be saved offers **Not
saved · Try again**.

**Tools** groups **Filter**, **View** and **Sync**. While a filter is active,
the Tools button shows how many, and **Clear** beside it shows everything
again. Named views store filters and sort order in your Nextcloud account. The virtualized filmstrip remains in the
workspace viewport and can be placed automatically, on the right, or below;
the choice follows your Nextcloud account across devices.

Client feedback appears next to your own decisions: on a filmstrip photo a
heart means a client liked it, a check mark that it is in a client selection,
and a speech bubble that they commented. Beside the focused photo, **Client**
lists the likes, selections and comments; select the comment count to read
what the client wrote. The **Client** filter under **Tools** narrows the
whole gallery, not just the loaded photos, to **Chosen or liked** or
**Commented**.

App culling values remain separate from XMP until you explicitly preview and
apply an XMP synchronization. Concurrent changes to the source or sidecar stop
the write and are reported for review.

## Publish and share

The readiness list next to a draft's status shows what still blocks publishing.
It also warns, without blocking, when clients would see neither a studio name
nor a logo; the arrow opens **Design**.

Small galleries of up to twelve photos show larger rows on wide screens. Story
sections show each photograph in its own shape without a grey panel beside
portraits. A video without a poster appears as a dark tile labelled **Video**.

Under **Design → Gallery layout → Gallery browsing**, choose **Pages** or
**Continuous scrolling** for each gallery. In scroll mode the gallery loads
more files as visitors scroll. If a batch fails to load, use **Try again**
below the loaded files. The setting also applies to existing public links.

In scroll mode the photo viewer counts the media matching the current folder
and filters and loads more when guests browse past a batch. **Pages** remains
the default for galleries without a saved browsing preference.

In both modes the public gallery scrolls like a normal web page: on phones the
browser hides its address bar while guests scroll down, and the gallery header
stays at the top.

Open **Share**, create a public link, and configure its audience. Each link
can have its own start folder, folder depth, language, presentation, password,
expiry, download scope, metadata fields, feedback, upload permission, and
minimum owner rating. Proofing Gallery uses native Nextcloud public-link rules
and can make instance policy stricter, never weaker.

Copy the link or send an invitation through the configured Nextcloud mail
server. Leaving an existing password field empty preserves the password; use
the explicit removal action to remove it. Revoking one link immediately blocks
that audience without affecting other links or source files.

The standard primary link follows the gallery's feedback permissions by default.
In its editor, choose **Configure this link separately** to keep its own feedback
permissions, or **Use gallery feedback permissions** to resume inheritance.
The editor also offers **Link permissions** and **Navigation settings** as
independent inheritance choices. Link permissions include photo downloads,
uploads, selection exports and metadata. Navigation includes the view mode and
folder grouping depth. Switching to separate settings copies the current values;
changing the gallery title or design preserves those choices. Photo download
restrictions also apply to the native Nextcloud share. Start folders and shared
folder scopes always belong to the link. Links sharing several folders use their
own folder navigation. Changing the primary link freezes inherited settings of
the previous primary link. Additional links retain their own permissions. Restrictions from the
administrator and gallery still apply to every link.

### Access audit

**Share → Access audit** lists what happened on the gallery's links: logins,
downloads, exports, uploads, feedback and revocations, each with its own entry.
Gallery visits are counted per link and hour, so one entry can stand for
several visits; it then shows how many. Passwords and link tokens are never
recorded.

### Client link expiration

Set an expiry date on the client link under **Share**. Once it expires, clients cannot use that URL. Other links keep their own expiration dates. Rules under **Automation** control link revocation and gallery archiving.

## Client proofing and selections

New **Review together** galleries start with client feedback and star ratings and
pick/reject enabled. Under **Settings → Feedback rules**, configure each
feedback feature. While **Saved selections** is on, **Likes** shows as off:
clients choose photos instead of liking them. Leave **Maximum photos** empty for
no limit. **Guest uploads** has its own part below the feedback switches. A
disabled switch explains the administrative restriction;
request **Client star ratings and pick or reject** in the administrator's
Proofing Gallery settings when those features are blocked. In **Share**, check
the link's feedback permissions as well. Existing galleries keep their settings;
choose **With feedback** under **Settings → General → Client interaction** when needed.

CSV exports offer only permitted rating fields. Filename exports continue to
work when client ratings are disabled.

Proofing mode lets guests identify themselves and, when enabled, like, rate,
pick, reject, label, comment, annotate, and save named selections. A bar at the
bottom of the gallery offers **Choose photos**; while selecting, it shows the
count, the selection rules and the due date, and **Send selection** opens one
form: an optional message and, for a guest who has not given a name yet, the
name and an optional email address. The selection is saved as “Selection by”
followed by the guest’s name; the studio can rename it. Guests do
not need Nextcloud accounts. Their identity and mutation token are stored in a
private browser session; clearing site data ends access to private feedback.

Guests see customer wording instead of photographer vocabulary:

| Studio | Guest view |
| --- | --- |
| Like | **Like** (heart) – a personal reaction, only in galleries without a selection |
| Selection | **Choose photos** and **Send selection** – photos for the album |
| Pick / Reject | **Keep** / **Set aside** in **Your private rating** |
| Pins | **Marked spots**, with numbered **Notes** |
| Review round | **Review round**, **Send feedback**, **Your feedback** |

In the viewer, a bar at the bottom offers the choices the gallery allows for the
open photo: **Choose** (add it to the selection, with the count and the round's
limits) where the gallery collects a selection, otherwise **Like**, and, with
pick/reject enabled, **Keep** or **Set aside**. Clients get one way to say they
want a photo, so a gallery with selections hides the heart.
On phones it sits in the thumb zone above the thumbnails. The keys **L**, **P**
and **X** like, choose (or keep) and set aside; screen readers announce the
new state. Colour labels are a photographer tool and do not appear in the
client view. **Feedback** names the photo by its position, such as
**Photo 3 of 8**, unless the gallery shows file names.

A started selection survives a reload in the same browser. **Done choosing**
(the X) leaves selection mode and keeps the chosen photos; the bar then offers
**Continue choosing**. **Clear selection** (the bin) empties it and offers
**Undo** for a few seconds. Keyboard users reach the bar with **Skip to
selection**, the first link on the page. The send
dialog shows the chosen photos before they go out.

The guest view lists only the guest's own sent selections that contain the open
photo. Other guests' selections, CSV, list and search exports stay in the Studio.

If you are signed in to Nextcloud, new feedback uses your account identity.
Earlier guest comments remain linked to their original guest identity; signing
in does not claim them. Account identity does not bypass gallery or link rules.
Uploads still require a guest session; signed-in reviewers can open the link
in a private browser window when they need to upload files.

**Feedback** opens **Whole photo**, newest first beneath the input.
The **Marked spots** tab groups notes on a spot into expandable rows. Expand a row
to read its replies, or use its separate open button to show the conversation
beside the pin. These panels do not dim the image.
Each pin has its own conversation, even when two pins share the same position.

Use **Resolve** to finish a pin conversation without deleting its messages or
changing an approval, rejection, rating, or review decision. The marker is hidden
and its conversation moves into the collapsed **Resolved** section below active
pins. Opening it keeps the marker hidden; **Restore** brings the original pin and
number back. Restore before replying, editing, or deleting messages. Gallery
owners, Editor managers, and the original pin author can resolve or restore when
annotations and their existing visibility permissions allow it. Owners can also
use these actions in **Client results → Client comments** in the Studio.
Resolved conversations and their replies do not contribute to active comment
counts. Restoring a conversation includes them again.

In the Studio's **Photos** area, open an image to read its comments and marked
spots beside the image. Owners can resolve and restore pin conversations there;
the messages remain read-only. Saved collection images offer the same lightbox.
This view is available while collaboration comments are enabled. Choose **Load more**
to read further messages in a long history. If loading fails, **Try again** retries
without closing the image.

In collaboration galleries, image badges count active comments; folder badges
count distinct descendant images with active comments. A highlighted badge
means another participant's comment is unread for your current identity. Counts
above nine display as **9+**. Reading requires the message to be visible in an
open conversation; opening an image alone leaves unseen messages unread.
Anonymous viewers see counts without personal unread state. Updates follow
existing collaboration events and page or conversation actions.

Replies remain available when the original comment is deleted; its text is
replaced with a deletion notice.

In the mobile viewer, swipe the photo or tap a thumbnail to browse. **Close**
returns to the gallery overview from a direct photo link. In presentation
galleries with auto-hide enabled, zooming hides the toolbar and filmstrip.
Tap the photo to restore both without changing the zoom. Swiping to another
photo keeps hidden controls hidden.

Zoom with the viewer controls, mouse wheel, or a touch pinch. On desktop, drag
the zoomed image with the left or right mouse button to pan. A right-click
without dragging opens the browser context menu. Pins retain their image-relative
positions while zooming and panning. On touchscreens, drag with one finger
after zooming to reach the image edges. Dragging does not create a new pin.

Click or tap an image to place a numbered point and open its comment editor.
For keyboard placement, choose **Mark a spot**, move the point with the
arrow keys, press Enter to write, or Escape to cancel. Unpinned comments remain
available in **Feedback**. Review controls stay visible in proofing mode; the
lightbox auto-hide preference applies only to presentation viewing. Explicit
filmstrip visibility settings are still respected.

Client ratings and decisions stay separate from owner culling. Authorized
owners can inspect aggregates and individual responses, then preview an
explicit promotion. Client signals never update XMP automatically.

Selection exports can include paths, owner culling values, client aggregates,
selection names, or comments. The guest view offers no exports; the public
export endpoint still limits guests to filenames and their own rating or
decision. Review the UTF-8 CSV preview before downloading or copying it.

## Review rounds and Nextcloud follow-up

Each active client link can inherit or override the gallery's minimum, maximum,
and due date for selections. Guests may save incomplete drafts, but submission
enforces those rules and locks the submitted selection. The gallery owner can
approve it, request changes, or reopen an approved result in the same round.
This is a workflow decision, not an electronic
signature or a frozen legal snapshot.

Under **Client results → Review rounds**, each round shows its client, status and due date, the
submitted photos (click one to see it large), with
**Approve** and **Request changes** when the client has submitted. Follow-up
actions sit in the round's ⋯ menu: when the corresponding apps are available, a
due date can be added to a writable Nextcloud Calendar, the review can be
created as a Deck card, and a private Talk room can be opened. Choose the
calendar and the Deck board and stack once under **Settings → Integrations →
Review follow-up**; this browser remembers the choice. **Mark gallery as
complete** is the main action at the top of the Review tab. These resources run with the current user's permissions; Proofing Gallery stores no
credentials or public link token. Context Agent can read this status and offers
an experimental read-only integration for listing galleries, inspecting their
details and readiness, and searching gallery filenames. Publishing and owner
decisions remain in the Proofing Gallery interface.

## Downloads and guest uploads

Depending on link policy, guests can have **no downloads**, download individual
files, download a ZIP of a saved selection, or download the complete gallery.
The complete-gallery option also includes individual and selection downloads.
Individual and selection downloads offer the original or metadata-free 2048 px
and 1600 px JPEGs (**For screens**), optionally with the gallery watermark;
smaller images are never enlarged. On a phone the download sheet starts with
the large screen size; the complete gallery always comes as original files and
shows its file count and size before the download starts. A printable contact
sheet contains previews, not originals.
Administrator limits bound file counts and delivery size.

Event delivery applies this policy to the whole release wave. It still keeps
each recipient inside their assigned folder scope, and a later wave with a more
generous policy does not change already released links.

Guest uploads are resumable and enter a private moderation inbox. Owners or
authorized managers accept an upload with a conflict-free filename or reject
it. An upload does not appear publicly before acceptance.

## Metadata and XMP

Folder galleries can index a bounded set of EXIF/IPTC fields. Owners can filter
by capture date, camera, lens, keywords, or rating and edit descriptive values
in an Adobe-compatible `<basename>.xmp` sidecar. The original is never changed.

Public metadata starts disabled. Owners may expose selected safe fields such as
capture date, camera, lens, exposure, title, or copyright. GPS, private
keywords, owner ratings, and workflow labels are never disclosed publicly.

## Managers, archive, and recovery

Owners may grant Nextcloud users or groups scoped gallery roles. Viewers inspect
overview and activity, editors also change permitted gallery settings, and
owner-level managers can publish, revoke, manage access, archive, and restore.
These roles do not grant unrelated access to the owner's Files.

Archiving disables active delivery but does not delete source files or feedback.
Restore the gallery from **Archive**. If a source folder is missing, select a
replacement owned folder; the existing link and review history are retained
only after the server validates the new source.

### Delete a gallery permanently

Only the owner can delete an archived gallery permanently. In **Archive**, open
the gallery's actions and select **Delete permanently…**; the same dialog opens
from **Privacy** inside the gallery. Choose when the gallery is deleted:

- **In 30 days** keeps the gallery in the archive until then; its card shows
  the date. Until the deletion starts, select **Cancel deletion** in the
  gallery's actions or under **Privacy**.
- **Now** deletes it at once and cannot be cancelled. Large galleries finish in
  the background within a few minutes.

Deletion removes client feedback, selections, links, upload records and the
cached previews of the gallery. The original photos and videos stay in
Nextcloud unless you also select **Also move the folder … to the Nextcloud
trash**. The folder then stays restorable from the Nextcloud trash until
Nextcloud empties it. The option is offered only for a folder you own that no
other gallery or collection uses, and only while the Nextcloud trash is enabled;
the dialog explains why it is unavailable otherwise. Deleting now or deleting
the folder asks you to type the gallery title first.

To delete several galleries at once, select them in **Archive** and choose
**Delete permanently…** in the selection bar. The same choices apply to all of
them; folders move to the trash only where that is allowed, and you confirm by
typing the number of galleries.

## Privacy and troubleshooting

After identifying for collaboration, use **Export my data** to download your
own review records or **Delete my data** to erase them and end the guest
session. Owners can export complete app records and delete archived galleries
permanently, see [Delete a gallery permanently](#delete-a-gallery-permanently).

### Export gallery data

Open an archived gallery and select **Export gallery data** under **Privacy**. The file is machine-readable (NDJSON). The download includes records such as client feedback, shares, deliveries, and uploads. Original photos and videos stay in Nextcloud. You can cancel a scheduled deletion within the period shown.

### Troubleshoot access

If a link may have leaked, revoke it first and create a new one. Do not send
passwords in the same channel as links. Report unexpected access behavior to
your administrator and security defects through the repository's private
security-reporting form, not a public issue.

When content is missing, verify the source still exists, you can read it, the
link starts in the intended folder, media matches its rating/type filters, and
background jobs have completed. Administrators can inspect the system-status
section without exposing guest credentials or private paths.
