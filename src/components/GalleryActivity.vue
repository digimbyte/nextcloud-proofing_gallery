<script setup lang="ts">
import { confirmAction } from '../services/confirmAction.ts'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '../l10n.ts'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { computed, onMounted, ref } from 'vue'

import {
	acceptUpload,
	fetchActivityPage,
	fetchInboxPage,
	rejectUpload} from '../services/galleryApi.ts'
import type {GalleryActivity, InboxUpload} from '../services/galleryApi.ts'
import { formatDateTime, formatTime } from '../domain/dateFormat.ts'
import { groupActivity } from '../domain/activityGroups.ts'

const props = withDefaults(defineProps<{
	galleryId: number
	mode?: 'inbox' | 'activity' | 'both'
	editable?: boolean
	linkId?: number | null
	canManageAccess?: boolean
}>(), { mode: 'both', editable: false, linkId: null })
const emit = defineEmits<{ 'clear-link': []; 'open-link-settings': [linkId: number] }>()
const loadFailed = ref(false)
const uploads = ref<InboxUpload[]>([])
const events = ref<GalleryActivity[]>([])
const loading = ref(true)
const loadingMore = ref(false)
const uploadCursor = ref<string | null>(null)
const eventCursor = ref<string | null>(null)
const uploadTotal = ref(0)
const eventTotal = ref(0)
const filter = ref('')
const busyUpload = ref('')
const loadErrorMessage = computed(() => props.mode === 'inbox'
	? t('proofing_gallery', 'Guest uploads could not be loaded.')
	: t('proofing_gallery', 'Gallery activity could not be loaded.'))
const pending = computed(() => uploads.value.filter(upload => upload.status === 'awaiting_review'))

async function load() {
	loading.value = true
	loadFailed.value = false
	try {
		const result = await Promise.all([
			props.mode === 'activity' ? null : fetchInboxPage(props.galleryId, null, props.linkId),
			props.mode === 'inbox' ? null : fetchActivityPage(props.galleryId, filter.value),
		])
		uploads.value = result[0]?.items ?? []
		events.value = result[1]?.items ?? []
		uploadCursor.value = result[0]?.nextCursor ?? null
		eventCursor.value = result[1]?.nextCursor ?? null
		uploadTotal.value = result[0]?.total ?? 0
		eventTotal.value = result[1]?.total ?? 0
	} catch {
		loadFailed.value = true
	} finally {
		loading.value = false
	}
}

async function loadMore(kind: 'uploads' | 'events') {
	if (loadingMore.value) return
	const cursor = kind === 'uploads' ? uploadCursor.value : eventCursor.value
	if (!cursor) return
	loadingMore.value = true
	try {
		if (kind === 'uploads') {
			const page = await fetchInboxPage(props.galleryId, cursor, props.linkId)
			uploads.value.push(...page.items); uploadCursor.value = page.nextCursor; uploadTotal.value = page.total
		} else {
			const page = await fetchActivityPage(props.galleryId, filter.value, cursor)
			events.value.push(...page.items); eventCursor.value = page.nextCursor; eventTotal.value = page.total
		}
	} catch { showError(kind === 'uploads' ? t('proofing_gallery', 'Guest uploads could not be loaded.') : t('proofing_gallery', 'Gallery activity could not be loaded.')) } finally { loadingMore.value = false }
}

async function accept(upload: InboxUpload) {
	busyUpload.value = upload.upload_id
	try {
		await acceptUpload(props.galleryId, upload.upload_id)
		showSuccess(t('proofing_gallery', 'Upload accepted into the gallery.'))
		await load()
	} catch {
		showError(t('proofing_gallery', 'Upload could not be accepted.'))
	} finally {
		busyUpload.value = ''
	}
}

async function reject(upload: InboxUpload) {
	if (!await confirmAction({
		name: t('proofing_gallery', 'Reject “{filename}”?', { filename: upload.filename }),
		message: t('proofing_gallery', 'The guest upload is deleted permanently and never appears in the gallery. This cannot be undone.'),
		confirmLabel: t('proofing_gallery', 'Reject and delete'),
		destructive: true,
	})) return
	busyUpload.value = upload.upload_id
	try {
		await rejectUpload(props.galleryId, upload.upload_id)
		showSuccess(t('proofing_gallery', 'Upload permanently deleted.'))
		await load()
	} catch {
		showError(t('proofing_gallery', 'Upload could not be deleted.'))
	} finally {
		busyUpload.value = ''
	}
}

function formatBytes(size: number): string {
	if (size < 1024 * 1024) return `${Math.ceil(size / 1024)} KB`
	return `${(size / 1024 / 1024).toFixed(1)} MB`
}

/**
 * Says what happened in the client's terms; the photo and actor are shown beside it.
 *
 * @param event The activity entry.
 */
function eventLabel(event: GalleryActivity): string {
	const { type, payload } = event
	if (type === 'like.changed') return payload.liked === false ? t('proofing_gallery', 'Removed a like') : t('proofing_gallery', 'Liked a photo')
	if (type === 'color.changed') return payload.value ? t('proofing_gallery', 'Set a colour label') : t('proofing_gallery', 'Cleared a colour label')
	if (type === 'selection.created' && typeof payload.count === 'number') return n('proofing_gallery', 'Sent a selection of %n photo', 'Sent a selection of %n photos', payload.count)
	const labels: Record<string, string> = {
		'upload.received': t('proofing_gallery', 'Guest upload received'),
		'upload.accepted': t('proofing_gallery', 'Guest upload accepted'),
		'upload.rejected': t('proofing_gallery', 'Guest upload deleted'),
		'live_push.uploaded': t('proofing_gallery', 'Camera upload received'),
		'comment.created': t('proofing_gallery', 'Comment added'),
		'comment.updated': t('proofing_gallery', 'Comment edited'),
		'comment.deleted': t('proofing_gallery', 'Comment deleted'),
		'comment.resolved': t('proofing_gallery', 'Conversation resolved'),
		'comment.restored': t('proofing_gallery', 'Conversation restored'),
		'rating.changed': t('proofing_gallery', 'Rated a photo'),
		'review.submitted': t('proofing_gallery', 'Review submitted'),
		'selection.updated': t('proofing_gallery', 'Selection changed'),
		'selection.deleted': t('proofing_gallery', 'Selection deleted'),
		'review.approved': t('proofing_gallery', 'Review approved'),
		'review.changes_requested': t('proofing_gallery', 'Changes requested'),
		'review.reopened': t('proofing_gallery', 'Review reopened'),
		'selection.created': t('proofing_gallery', 'Selection saved'),
	}
	return labels[type] ?? t('proofing_gallery', 'Gallery updated')
}
const visits = computed(() => groupActivity(events.value, eventLabel))

onMounted(load)
</script>

<template>
	<section class="activity-panel">
		<header>
			<h2 tabindex="-1">
				{{ mode === 'inbox'
					? t('proofing_gallery', 'Guest uploads')
					: mode === 'activity'
						? t('proofing_gallery', 'Activity')
						: t('proofing_gallery', 'Inbox and activity') }}
			</h2>
			<select
				v-if="mode !== 'inbox'"
				v-model="filter"
				name="activityFilter"
				:aria-label="t('proofing_gallery', 'Filter activity')"
				@change="load">
				<option value="">
					{{ t('proofing_gallery', 'All activity') }}
				</option>
				<option value="upload.">
					{{ t('proofing_gallery', 'Uploads') }}
				</option>
				<option value="comment.">
					{{ t('proofing_gallery', 'Comments') }}
				</option>
				<option value="selection.">
					{{ t('proofing_gallery', 'Selections') }}
				</option>
			</select>
		</header>

		<div v-if="linkId" class="inbox-filter">
			<span>{{ t('proofing_gallery', 'Only uploads from this link') }}</span>
			<NcButton variant="tertiary" @click="emit('clear-link')">
				{{ t('proofing_gallery', 'Show all uploads') }}
			</NcButton>
		</div>
		<div v-if="loading" class="activity-loading">
			<NcLoadingIcon :size="24" />
		</div>
		<div v-else-if="loadFailed" role="alert">
			{{ loadErrorMessage }}
			<NcButton variant="tertiary" @click="load">
				{{ t('proofing_gallery', 'Try again') }}
			</NcButton>
		</div>
		<template v-else>
			<div v-if="mode !== 'activity' && pending.length" class="inbox-list">
				<article v-for="upload in pending" :key="upload.upload_id">
					<div>
						<strong>{{ upload.filename }}</strong>
						<span>
							{{ upload.display_name || t('proofing_gallery', 'Guest') }}
							· {{ formatBytes(upload.size) }}
							· {{ formatDateTime(upload.created_at) }}
						</span>
						<NcButton v-if="upload.publicLink && canManageAccess"
							variant="tertiary"
							@click="emit('open-link-settings', upload.publicLink.id)">
							{{ upload.publicLink.name }}
						</NcButton>
					</div>
					<NcButton v-if="editable"
						variant="error"
						:disabled="busyUpload === upload.upload_id"
						@click="reject(upload)">
						{{ t('proofing_gallery', 'Delete') }}
					</NcButton>
					<NcButton v-if="editable"
						variant="primary"
						:disabled="busyUpload === upload.upload_id"
						@click="accept(upload)">
						{{ t('proofing_gallery', 'Accept') }}
					</NcButton>
				</article>
			</div>
			<NcButton v-if="mode !== 'activity' && uploadCursor"
				variant="tertiary"
				:disabled="loadingMore"
				@click="loadMore('uploads')">
				{{ t('proofing_gallery', 'Load older uploads') }} ({{ uploads.length }}/{{ uploadTotal }})
			</NcButton>
			<NcEmptyContent
				v-if="mode !== 'activity' && !pending.length && !uploadCursor"
				:name="linkId ? t('proofing_gallery', 'No uploads from this link to review') : t('proofing_gallery', 'Inbox clear')"
				:description="linkId ? undefined : t('proofing_gallery', 'New guest uploads wait here for review.')" />

			<p v-if="mode !== 'inbox' && events.length === 0" role="status">
				{{ t('proofing_gallery', 'No activity matches this view.') }}
			</p>
			<!-- One block per visit: who, when, then what they did, with repeats folded into one line. -->
			<ol v-if="mode !== 'inbox' && events.length" class="event-list">
				<li v-for="visit in visits" :key="visit.key" class="event-visit">
					<p class="event-visit__who">
						<strong>{{ visit.actor || t('proofing_gallery', 'System') }}</strong>
						<span>{{ formatDateTime(visit.oldest) }}<template v-if="visit.newest - visit.oldest >= 60"> – {{ formatTime(visit.newest) }}</template></span>
					</p>
					<ul>
						<li v-for="line in visit.lines" :key="line.key">
							<span>{{ line.label }}<template v-if="line.count > 1"> · {{ line.count }}×</template></span>
							<small v-if="line.files.length">{{ line.files.slice(0, 3).join(', ') }}<template v-if="line.files.length > 3"> {{ t('proofing_gallery', '+{count} more', { count: line.files.length - 3 }) }}</template></small>
							<small v-else-if="line.round !== null">{{ t('proofing_gallery', 'Round {round}', { round: line.round }) }}</small>
						</li>
					</ul>
				</li>
			</ol>
			<NcButton v-if="mode !== 'inbox' && eventCursor"
				variant="tertiary"
				:disabled="loadingMore"
				@click="loadMore('events')">
				{{ t('proofing_gallery', 'Load older activity') }} ({{ events.length }}/{{ eventTotal }})
			</NcButton>
		</template>
	</section>
</template>

<style scoped>
.activity-panel {
	width: 100%;
}

.activity-panel > header {
	display: flex;
	align-items: end;
	justify-content: space-between;
	gap: 20px;
	margin-bottom: 18px;
}

.activity-panel h2 {
	margin: 0;
	font-size: 20px;
}

.activity-panel select {
	min-height: 36px;
	padding: 0 30px 0 10px;
	border: 1px solid var(--color-border);
	border-radius: 6px;
	background: var(--color-main-background);
	color: var(--color-main-text);
}

.activity-loading {
	display: grid;
	min-height: 120px;
	place-items: center;
}

.inbox-list {
	display: grid;
	gap: 1px;
	margin-bottom: 26px;
	background: var(--color-border);
}

.inbox-list article {
	display: grid;
	grid-template-columns: 1fr auto auto;
	align-items: center;
	gap: 10px;
	padding: 12px;
	background: var(--color-main-background);
}

.inbox-list article > div {
	display: grid;
	min-width: 0;
}

.inbox-list strong {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.inbox-list span,
.event-list span,
.event-list small {
	color: var(--color-text-maxcontrast);
	font-size: 12px;
}

.event-list {
	margin: 0;
	padding: 0;
	border-top: 1px solid var(--color-border);
	list-style: none;
}

.event-visit {
	display: grid;
	gap: 6px;
	padding: 14px 4px;
	border-bottom: 1px solid var(--color-border);
}

.event-visit__who {
	display: flex;
	flex-wrap: wrap;
	align-items: baseline;
	gap: 4px 10px;
	margin: 0;
}

.event-visit__who strong {
	color: var(--color-main-text);
}

.event-visit ul {
	display: grid;
	gap: 4px;
	margin: 0;
	padding: 0;
	list-style: none;
}

.event-visit ul li {
	display: grid;
}

.event-visit ul li > span {
	color: var(--color-main-text);
	font-size: 14px;
}

@media (max-width: 600px) {
	.inbox-list article {
		grid-template-columns: 1fr 1fr;
	}

	.inbox-list article > div {
		grid-column: 1 / -1;
	}
}
</style>
