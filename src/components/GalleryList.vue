<script setup lang="ts">
import { defineAsyncComponent, ref } from 'vue'
import { n, t } from '../l10n.ts'
import { generateUrl } from '@nextcloud/router'
import { galleryMediaCountLabel } from '../domain/galleryMediaCounts.ts'
import { galleryKind } from '../domain/galleryKind.ts'
import { galleryKindIcons } from './galleryKindIcons.ts'
import { galleryHasCoverPreview, ownerCoverPreviewUrl } from '../services/galleryCoverPreview.ts'
import type { Gallery, GalleryListItem } from '../types.ts'
import GalleryActionsMenu from './GalleryActionsMenu.vue'
import GalleryKindChip from './GalleryKindChip.vue'
import { formatDate, toDate } from '../domain/dateFormat.ts'
import type { AttentionItem } from '../domain/galleryPhase.ts'
import { attentionItems, clientActivityLabel, galleryPhase, galleryPhaseLabel } from '../domain/galleryPhase.ts'

// The QR code library loads only when a QR code is opened.
const ClientLinkQrDialog = defineAsyncComponent(() => import('./ClientLinkQrDialog.vue'))
const props = defineProps<{ galleries: GalleryListItem[]; archived: boolean; view: 'list' | 'grid'; selected?: number[]; sort?: 'updated' | 'created' | 'title' }>()
const emit = defineEmits<{
	select: [gallery: GalleryListItem]
	task: [gallery: GalleryListItem, item: AttentionItem]
	share: [gallery: GalleryListItem]
	archive: [gallery: GalleryListItem]
	restore: [gallery: GalleryListItem]
	delete: [gallery: GalleryListItem]
	cover: [gallery: GalleryListItem]
	duplicated: [gallery: Gallery]
	open: [gallery: GalleryListItem, workspace: string]
	'toggle-select': [gallery: GalleryListItem, selected: boolean]
	'copy-link': [url: string]
	'cancel-deletion': [gallery: GalleryListItem]
}>()

const DuplicateGalleryDialog = defineAsyncComponent(() => import('./DuplicateGalleryDialog.vue'))
const duplicating = ref<GalleryListItem | null>(null)

function isSelected(gallery: GalleryListItem): boolean {
	return props.selected?.includes(gallery.id) ?? false
}

// The QR code of a gallery's main client link opens straight from the list.
const qrGallery = ref<GalleryListItem | null>(null)

const failedPreviews = ref<Record<number, string>>({})
const retries = ref<Record<number, number>>({})

// The card is a real link: a plain click opens the gallery here, Ctrl/Cmd, Shift or middle click
// leave it to the browser to open a new tab or window.
function openFromCard(event: MouseEvent, gallery: GalleryListItem) {
	if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
	event.preventDefault()
	emit('select', gallery)
}

function formattedDate(timestamp: number): string {
	return formatDate(timestamp)
}

function clientUrl(gallery: GalleryListItem): string {
	return gallery.shareToken ? `${window.location.origin}${generateUrl('/s/{token}', { token: gallery.shareToken })}` : ''
}

function linkExpiry(gallery: GalleryListItem): { label: string, tone: 'expired' | 'soon' | 'normal' } | null {
	const date = toDate(gallery.linkExpiresAt)
	if (!date || !gallery.linkExpiresAt) return null
	const days = (date.getTime() - Date.now()) / 86_400_000
	if (days < 0) return { label: t('proofing_gallery', 'Link expired {date}', { date: formatDate(gallery.linkExpiresAt) }), tone: 'expired' }
	return { label: t('proofing_gallery', 'Link until {date}', { date: formatDate(gallery.linkExpiresAt) }), tone: days <= 7 ? 'soon' : 'normal' }
}

function previewUrl(gallery: GalleryListItem): string {
	const stamp = gallery.revision ?? gallery.updatedAt
	return ownerCoverPreviewUrl(gallery.id, stamp) + `&count=${gallery.mediaSummary.countedAt ?? 0}&retry=${retries.value[gallery.id] ?? 0}`
}

function hasCover(gallery: GalleryListItem): boolean {
	return galleryHasCoverPreview(gallery)
}

function galleryAttention(gallery: GalleryListItem): AttentionItem[] {
	return attentionItems(gallery.attention?.needsAttention ? gallery.attention : null)
}

function canOpenTask(gallery: GalleryListItem, item: AttentionItem): boolean {
	if (item.workspace === 'share') return gallery.permissions.canManageAccess
	if (item.key === 'source') return gallery.permissions.role === 'owner'
	return gallery.mode === 'collaboration'
		&& (item.key === 'uploads'
			? gallery.permissions.canEdit || ['selection', 'proofing', 'uploads'].includes(gallery.purpose)
			: gallery.permissions.role === 'owner')
}
</script>

<template>
	<div class="gallery-list" :class="[`gallery-list--${view}`, { 'gallery-list--selecting': selected?.length }]">
		<article v-for="gallery in galleries"
			:key="gallery.id"
			class="gallery-row"
			:class="{ 'gallery-row--selected': isSelected(gallery) }">
			<label v-if="gallery.permissions.canArchive" class="gallery-row__select">
				<input type="checkbox"
					:checked="isSelected(gallery)"
					:aria-label="t('proofing_gallery', 'Select {title}', { title: gallery.title })"
					@change="emit('toggle-select', gallery, ($event.target as HTMLInputElement).checked)">
			</label>
			<span v-else class="gallery-row__select" aria-hidden="true" />
			<a class="gallery-row__main" :href="`#gallery/${gallery.id}`" @click="openFromCard($event, gallery)">
				<span class="gallery-row__cover">
					<img v-if="hasCover(gallery) && failedPreviews[gallery.id] !== previewUrl(gallery)"
						:key="previewUrl(gallery)"
						:src="previewUrl(gallery)"
						alt=""
						loading="lazy"
						@error="failedPreviews[gallery.id] = previewUrl(gallery)">
					<span v-else
						class="gallery-row__fallback"
						:data-kind="galleryKind(gallery)"
						aria-hidden="true">
						<component :is="galleryKindIcons[galleryKind(gallery)]" :size="28" />
					</span>
					<!-- A missing source already has its warning chip; the frame only counts media. -->
					<span v-if="!galleryAttention(gallery).some(item => item.key === 'source')" class="gallery-row__frame">{{ galleryMediaCountLabel(gallery.mediaSummary) }}</span>
				</span>
				<span class="gallery-row__identity">
					<strong>{{ gallery.title }}</strong>
					<small class="gallery-row__meta">
						<!-- "Custom setup" says nothing a photographer can act on; only a named purpose earns a chip. -->
						<GalleryKindChip v-if="galleryKind(gallery) !== 'custom'" :gallery="gallery" />
						<!-- Archived galleries only appear in the archive, which already says so. -->
						<span v-if="galleryPhase(gallery) !== 'archived'" class="gallery-row__phase" :data-phase="galleryPhase(gallery)">{{ galleryPhaseLabel(galleryPhase(gallery)) }}</span>
						<span v-if="gallery.sourceType === 'collection'">· {{ t('proofing_gallery', 'Collection') }}</span>
					</small>
					<small v-if="gallery.permissions.role !== 'owner'" class="gallery-row__role">{{ gallery.permissions.role === 'editor' ? t('proofing_gallery', 'Shared with you · Can edit') : t('proofing_gallery', 'Shared with you · View only') }}</small>
					<small v-if="!gallery.attention?.needsAttention && clientActivityLabel(gallery.attention)" class="gallery-row__activity">{{ clientActivityLabel(gallery.attention) }}</small>
					<small v-if="gallery.deletion" class="gallery-row__expiry gallery-row__deletion" data-tone="soon">
						{{ gallery.deletion.status === 'running' ? t('proofing_gallery', 'Being deleted') : t('proofing_gallery', 'Will be deleted on {date}', { date: formatDate(gallery.deletion.executeAfter) }) }}
					</small>
					<small v-if="linkExpiry(gallery) && !(gallery.attention?.needsAttention && linkExpiry(gallery)?.tone !== 'normal')" class="gallery-row__expiry" :data-tone="linkExpiry(gallery)?.tone">{{ linkExpiry(gallery)?.label }}</small>
				</span>
				<!-- A bare date says nothing; it names what happened, matching the list's sort. -->
				<span class="gallery-row__date">{{ sort === 'created' ? t('proofing_gallery', 'Created {date}', { date: formattedDate(gallery.createdAt) }) : t('proofing_gallery', 'Changed {date}', { date: formattedDate(gallery.updatedAt) }) }}</span>
			</a>
			<GalleryActionsMenu
				class="gallery-row__actions"
				:label="t('proofing_gallery', 'Actions for {title}', { title: gallery.title })">
				<button v-if="gallery.shareToken"
					role="menuitem"
					type="button"
					@click="emit('copy-link', clientUrl(gallery))">
					{{ t('proofing_gallery', 'Copy client link') }}
				</button>
				<a v-if="gallery.shareToken"
					role="menuitem"
					:href="clientUrl(gallery)"
					target="_blank"
					rel="noopener noreferrer">
					{{ t('proofing_gallery', 'Open as client') }}
				</a>
				<button v-if="gallery.shareToken && gallery.deliveryMode !== 'event'"
					role="menuitem"
					type="button"
					@click="qrGallery = gallery">
					{{ t('proofing_gallery', 'Show QR code') }}
				</button>
				<button v-if="!archived && gallery.mode === 'collaboration' && gallery.status === 'published' && gallery.permissions.role === 'owner'"
					role="menuitem"
					type="button"
					@click="emit('open', gallery, 'review')">
					{{ t('proofing_gallery', 'Review client results') }}
				</button>
				<button v-if="!archived && gallery.permissions.canEdit"
					role="menuitem"
					type="button"
					@click="emit('open', gallery, 'design')">
					{{ t('proofing_gallery', 'Edit design') }}
				</button>
				<button v-if="gallery.permissions.canEdit"
					role="menuitem"
					type="button"
					@click="emit('cover', gallery)">
					{{ t('proofing_gallery', 'Change preview image') }}
				</button>
				<button
					v-if="!archived && gallery.permissions.canManageAccess"
					role="menuitem"
					type="button"
					@click="emit('share', gallery)">
					{{ gallery.deliveryMode === 'event' ? t('proofing_gallery', 'Event delivery') : t('proofing_gallery', 'Share') }}
				</button>
				<button v-if="gallery.permissions.role === 'owner'"
					role="menuitem"
					type="button"
					@click="duplicating = gallery">
					{{ t('proofing_gallery', 'Duplicate…') }}
				</button>
				<button
					v-if="archived && gallery.permissions.canArchive"
					role="menuitem"
					type="button"
					@click="emit('restore', gallery)">
					{{ t('proofing_gallery', 'Restore') }}
				</button>
				<button
					v-if="archived && gallery.permissions.role === 'owner'"
					role="menuitem"
					type="button"
					@click="emit('open', gallery, 'privacy')">
					{{ t('proofing_gallery', 'Export data') }}
				</button>
				<button
					v-if="archived && gallery.permissions.role === 'owner' && gallery.deletion?.status === 'scheduled'"
					role="menuitem"
					type="button"
					@click="emit('cancel-deletion', gallery)">
					{{ t('proofing_gallery', 'Cancel deletion') }}
				</button>
				<button
					v-else-if="archived && gallery.permissions.role === 'owner' && !gallery.deletion"
					data-tone="danger"
					role="menuitem"
					type="button"
					@click="emit('delete', gallery)">
					{{ t('proofing_gallery', 'Delete permanently…') }}
				</button>
				<button
					v-else-if="!archived && gallery.permissions.canArchive"
					role="menuitem"
					type="button"
					@click="emit('archive', gallery)">
					{{ t('proofing_gallery', 'Archive') }}
				</button>
			</GalleryActionsMenu>
			<div v-if="gallery.attention?.needsAttention || failedPreviews[gallery.id] === previewUrl(gallery)" class="gallery-row__attention">
				<component :is="canOpenTask(gallery, item) ? 'button' : 'span'"
					v-for="item in galleryAttention(gallery).slice(0, 1)"
					:key="item.key"
					:type="canOpenTask(gallery, item) ? 'button' : undefined"
					:data-tone="item.tone"
					@click="canOpenTask(gallery, item) && emit('task', gallery, item)">
					{{ item.label }}<template v-if="item.due">
						· {{ formatDate(item.due) }}
					</template>
				</component>
				<span v-if="galleryAttention(gallery).length > 1" class="gallery-row__attention-more" :title="galleryAttention(gallery).slice(1).map(item => item.label).join(' · ')">
					{{ n('proofing_gallery', '+%n more', '+%n more', galleryAttention(gallery).length - 1) }}
				</span>
				<button v-if="failedPreviews[gallery.id] === previewUrl(gallery)"
					type="button"
					@click="retries[gallery.id] = (retries[gallery.id] ?? 0) + 1">
					{{ t('proofing_gallery', 'Retry preview') }}
				</button>
			</div>
		</article>
		<DuplicateGalleryDialog v-if="duplicating"
			:gallery="duplicating"
			@close="duplicating = null"
			@duplicated="copy => { duplicating = null; emit('duplicated', copy) }" />
		<ClientLinkQrDialog v-if="qrGallery"
			:url="clientUrl(qrGallery)"
			:title="qrGallery?.title ?? ''"
			:basename="qrGallery ? `gallery-${qrGallery.id}` : ''"
			@close="qrGallery = null" />
	</div>
</template>

<style scoped>
.gallery-list {
	box-sizing: border-box;
	width: 100%;
	max-width: 100%;
	min-width: 0;
	border-top: 1px solid var(--studio-line, var(--color-border));
}

.gallery-list--grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
	gap: 14px;
	border-top: 0;
}

.gallery-row {
	display: grid;
	grid-template-columns: 36px minmax(0, 1fr) auto;
	align-items: center;
	gap: 12px;
	border-bottom: 1px solid var(--studio-line, var(--color-border));
}

.gallery-row__main {
	box-sizing: border-box;
	display: grid;
	min-width: 0;
	grid-template-columns: 112px minmax(160px, 1fr) max-content;
	align-items: center;
	gap: 18px;
	padding: 12px 8px;
	border: 0;
	background: transparent;
	color: var(--studio-ink, var(--color-main-text));
	text-align: start;
	text-decoration: none;
	font: inherit;
	font-weight: 400;
	cursor: pointer;
}

.gallery-row:hover,
.gallery-row:focus-within {
	background: var(--studio-surface-raised, var(--color-background-hover));
}

.gallery-row > .gallery-row__main:is(:hover, :focus, :active) {
	background: transparent;
}

.gallery-row__main:focus-visible {
	outline: 2px solid var(--studio-accent);
	outline-offset: -2px;
}

.gallery-row__cover {
	position: relative;
	display: grid;
	overflow: hidden;
	aspect-ratio: 16 / 9;
	place-items: center;
	border-radius: 6px;
	background: var(--studio-surface-raised, var(--color-background-dark));
	color: var(--studio-muted, var(--color-text-maxcontrast));
	font-size: 22px;
}

.gallery-row__frame {
	position: absolute;
	inset: auto 8px 8px auto;
	padding: 3px 6px;
	max-inline-size: calc(100% - 16px);
	box-sizing: border-box;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	border-radius: 4px;
	background: rgb(10 12 14 / 76%);
	color: #fff;

	font-size: 12px;
	font-weight: 700;

	backdrop-filter: blur(8px);
}

/* A gallery without photos gets a quiet tinted field in its purpose colour instead of a flat grey block. */
.gallery-row__fallback {
	display: grid;
	width: 100%;
	height: 100%;
	place-items: center;
	background:
		radial-gradient(circle at 30% 25%, color-mix(in srgb, var(--fallback-tint) 22%, transparent), transparent 60%),
		linear-gradient(135deg, color-mix(in srgb, var(--fallback-tint) 14%, var(--studio-surface-raised, #eef0f2)), var(--studio-surface-raised, #eef0f2));
	color: color-mix(in srgb, var(--fallback-tint) 70%, var(--studio-ink, #101519));
	--fallback-tint: var(--studio-accent, #086f80);
}

.gallery-row__fallback[data-kind='event'],
.gallery-row__fallback[data-kind='photobooth'] { --fallback-tint: #8a5a12; }

.gallery-row__fallback[data-kind='uploads'],
.gallery-row__fallback[data-kind='custom'] { --fallback-tint: var(--studio-muted, #5b6670); }

/* On the light fallback field the translucent count pill loses its contrast; it becomes solid. */
.gallery-row__fallback + .gallery-row__frame { background: rgb(16 21 25); backdrop-filter: none; }

.gallery-row__cover img {
	width: 100%;
	height: 100%;
	object-fit: cover;
}

.gallery-row__identity strong,
.gallery-row__identity small {
	display: block;
}

.gallery-row__identity {
	min-width: 0;
}

.gallery-row__identity strong {
	overflow: hidden;
	font-size: 15px;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.gallery-row__date { white-space: nowrap; }

.gallery-row__identity small,
.gallery-row__date {
	margin-top: 3px;
	color: var(--studio-muted, var(--color-text-maxcontrast));
	font-size: 13px;
}

.gallery-row__identity .gallery-row__meta {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 4px 8px;
	margin-top: 5px;
}

.gallery-row__actions {
	padding-inline-end: 6px;
}

.gallery-list--grid .gallery-row {
	position: relative;
	display: block;
	min-width: 0;
	overflow: visible;
	border: 1px solid var(--studio-line, var(--color-border));
	border-radius: var(--studio-radius, 14px);
	background: var(--studio-surface, var(--color-main-background));
	box-shadow: 0 1px 0 color-mix(in srgb, var(--studio-ink) 5%, transparent);
	transition: border-color 160ms ease, transform 220ms cubic-bezier(.2,.75,.25,1), box-shadow 220ms ease;
}

.gallery-list--grid .gallery-row:hover,
.gallery-list--grid .gallery-row:focus-within {
	border-color: var(--studio-accent);
	background: var(--studio-surface, var(--color-main-background));
	box-shadow: 0 3px 12px rgb(0 0 0 / 6%);

}

.gallery-list--grid .gallery-row__main {
	display: grid;
	width: 100%;
	grid-template-columns: 1fr;
	gap: 14px;
	padding: 0 0 16px;
}

.gallery-list--grid .gallery-row__cover {
	width: 100%;
	border-radius: calc(var(--studio-radius, 14px) - 1px) calc(var(--studio-radius, 14px) - 1px) 0 0;
	font-size: 38px;
}

.gallery-list--grid .gallery-row__identity,
.gallery-list--grid .gallery-row__date {
	padding-inline: 16px 54px;
}

.gallery-list--grid .gallery-row__identity strong { display: -webkit-box; overflow: hidden; font-size: 17px; font-weight: 700; line-height: 1.3; white-space: normal; -webkit-box-orient: vertical; -webkit-line-clamp: 2; text-wrap: balance; }

.gallery-list--grid .gallery-row__date { margin-top: -8px; }

.gallery-list--grid .gallery-row__actions {
	position: absolute;
	z-index: 3;
	inset: auto 6px 8px auto;
	padding: 0;
}

/* One status scheme: work in progress stays muted, everything with the client is the accent, and
   only a finished gallery turns green. */
.gallery-row__phase { color: var(--studio-muted, var(--color-text-maxcontrast)); font-weight: 650; }

.gallery-row__phase:is([data-phase='shared'], [data-phase='responded']) { color: var(--studio-accent); }

.gallery-row__phase[data-phase='completed'] { color: var(--studio-success); }

.gallery-row__attention { display: flex; grid-column: 2 / -1; flex-wrap: nowrap; overflow: hidden; gap: 6px; padding: 0 54px 12px 8px; min-width: 0; }

.gallery-row__attention :is(button, span) { overflow: hidden; flex: 0 1 auto; min-width: 0; border: 0; max-width: 100%; text-overflow: ellipsis; white-space: nowrap; padding: 2px 8px; border-radius: 999px; background: color-mix(in srgb, var(--studio-accent) 14%, transparent); color: var(--studio-ink, var(--color-main-text)); font-size: 12px; font-weight: 650; line-height: 1.6; }

.gallery-row__attention .gallery-row__attention-more { flex: none; white-space: nowrap; }

/* In the list, the chips sit under the title instead of on a row of their own at the cover's edge. */
.gallery-list--list .gallery-row__attention { margin-top: -14px; padding-inline-start: calc(8px + 112px + 18px); }

.gallery-row__attention [data-tone='warning'] { background: var(--color-warning); color: var(--color-warning-text); }

.gallery-row__activity,
.gallery-row__role { display: block; }
@media (max-width: 760px) {
	.gallery-list--grid { grid-template-columns: 1fr; }
	.gallery-list--grid .gallery-row,
	.gallery-list--grid .gallery-row__main,
	.gallery-list--grid .gallery-row__cover,
	.gallery-list--grid .gallery-row__identity {
		box-sizing: border-box;
		width: 100%;
		max-width: 100%;
	}
	.gallery-row {
		grid-template-columns: 32px minmax(0, 1fr) auto;
		gap: 4px;
		padding: 8px 0;
	}

	.gallery-row__main {
		grid-template-columns: 84px minmax(0, 1fr);
		gap: 12px;
		padding: 6px 8px;
	}

	/* The small cover has room for two short lines, not one long one cut to its first word. */
	.gallery-row__frame { inset: auto 4px 4px auto; max-inline-size: calc(100% - 8px); padding: 2px 5px; font-size: 11px; line-height: 1.25; white-space: normal; }

	.gallery-list--list .gallery-row__attention { margin-top: -6px; padding-inline-start: calc(8px + 84px + 12px); }

	/* Cards keep their cover flush with the top edge; the row padding is for the list view. */
	.gallery-list--grid .gallery-row { padding: 0; }
	.gallery-list--grid .gallery-row__main { margin: 0; }

	.gallery-row__date {
		display: none;
	}

	.gallery-row__actions {
		align-self: center;
		padding-inline-end: 4px;
	}
}

@media (prefers-reduced-motion: reduce) {
	.gallery-list--grid .gallery-row { transition: none; }
	.gallery-list--grid .gallery-row:hover,
	.gallery-list--grid .gallery-row:focus-within { transform: none; }
}

.gallery-row__select {
	display: grid;
	place-items: center;
	align-self: stretch;
	cursor: pointer;
}

.gallery-row__select input {
	width: 18px;
	height: 18px;
	margin: 0;
	accent-color: var(--studio-accent);
	cursor: pointer;
}

.gallery-row--selected {
	background: color-mix(in srgb, var(--studio-accent) 7%, transparent);
}

.gallery-list--grid .gallery-row__select {
	position: absolute;
	z-index: 2;
	top: 10px;
	inset-inline-start: 10px;
	width: 32px;
	height: 32px;
	border-radius: 8px;
	background: color-mix(in srgb, var(--studio-surface, #fff) 88%, transparent);
	box-shadow: 0 1px 3px rgb(0 0 0 / 18%);
	opacity: 0;
	transition: opacity 140ms ease-out;
}

.gallery-list--grid .gallery-row:is(:hover, :focus-within) .gallery-row__select,
.gallery-list--grid.gallery-list--selecting .gallery-row__select,
.gallery-list--grid .gallery-row--selected .gallery-row__select {
	opacity: 1;
}

.gallery-list--grid span.gallery-row__select {
	display: none;
}

.gallery-list--grid .gallery-row--selected {
	border-color: var(--studio-accent);
}

.gallery-row__expiry {
	display: block;
	margin-top: 2px;
	font-size: 12px;
}

.gallery-row__expiry[data-tone='soon'] {
	color: var(--color-text-warning, var(--color-warning-text));
	font-weight: 600;
}

.gallery-row__expiry[data-tone='expired'] {
	color: var(--color-text-error, var(--color-error-text));
	font-weight: 600;
}
</style>
