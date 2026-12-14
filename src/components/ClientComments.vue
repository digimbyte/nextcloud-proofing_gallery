<script setup lang="ts">
import MapMarkerOutlineIcon from 'vue-material-design-icons/MapMarkerOutline.vue'
import { n, t } from '../l10n.ts'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import { computed, onMounted, ref } from 'vue'

import { formatDateTime } from '../domain/dateFormat.ts'
import { fetchOwnerComments, ownerPreviewUrl, setOwnerPinResolution } from '../services/galleryApi.ts'
import type { OwnerComment } from '../services/galleryApi.ts'

const props = defineProps<{ galleryId: number }>()

const items = ref<OwnerComment[]>([])
const total = ref(0)
const nextCursor = ref<string | null>(null)
const loading = ref(true)
const loadingMore = ref(false)
const loadFailed = ref(false)
const pendingThread = ref<number | null>(null)
const resolutionError = ref('')

/** Comments arrive newest first; each photo appears once, at the position of its newest comment, with its thread oldest first. */
const photos = computed(() => {
	const groups = new Map<number, { fileId: number; fileName: string | null; comments: OwnerComment[] }>()
	for (const comment of items.value) {
		const group = groups.get(comment.fileId) ?? { fileId: comment.fileId, fileName: comment.fileName, comments: [] }
		group.comments.unshift(comment)
		groups.set(comment.fileId, group)
	}
	return [...groups.values()]
})

async function load(more = false) {
	if (pendingThread.value !== null || loadingMore.value) return
	if (more) loadingMore.value = true
	else loading.value = true
	try {
		const page = await fetchOwnerComments(props.galleryId, more ? nextCursor.value : null)
		items.value = more ? [...items.value, ...page.items] : page.items
		total.value = page.total
		nextCursor.value = page.nextCursor
		loadFailed.value = false
	} catch {
		if (!more) loadFailed.value = true
	} finally {
		loading.value = false
		loadingMore.value = false
	}
}

async function toggleResolution(comment: OwnerComment) {
	if (!comment.canResolve || pendingThread.value !== null || loadingMore.value) return
	const galleryId = props.galleryId
	pendingThread.value = comment.threadId
	resolutionError.value = ''
	try {
		const result = await setOwnerPinResolution(galleryId, comment.fileId, comment.threadId, typeof comment.resolvedAt !== 'number')
		if (galleryId === props.galleryId) items.value = items.value.map(item => item.threadId === result.threadId ? { ...item, resolvedAt: result.resolvedAt } : item)
	} catch {
		if (galleryId === props.galleryId) resolutionError.value = t('proofing_gallery', 'The conversation could not be updated. Try again.')
	} finally { pendingThread.value = null }
}

onMounted(() => load())
</script>

<template>
	<section class="client-comments" aria-labelledby="client-comments-title">
		<header>
			<h2 id="client-comments-title" tabindex="-1">
				{{ t('proofing_gallery', 'Client comments') }}
			</h2>
			<p v-if="!loading && !loadFailed && total > 0">
				{{ n('proofing_gallery', '%n comment, newest photo first', '%n comments, newest photo first', total) }}
			</p>
		</header>
		<p v-if="resolutionError" class="client-comments__status" role="alert">
			{{ resolutionError }}
		</p>
		<div v-if="loading" class="client-comments__status">
			<NcLoadingIcon :size="24" :name="t('proofing_gallery', 'Loading comments')" />
		</div>
		<p v-else-if="loadFailed" class="client-comments__status" role="alert">
			{{ t('proofing_gallery', 'Comments could not be loaded.') }}
			<NcButton variant="tertiary" @click="load()">
				{{ t('proofing_gallery', 'Try again') }}
			</NcButton>
		</p>
		<p v-else-if="photos.length === 0" class="client-comments__status">
			{{ t('proofing_gallery', 'Clients have not commented yet.') }}
		</p>
		<ul v-else class="client-comments__photos">
			<li v-for="photo in photos" :key="photo.fileId">
				<a class="client-comments__thumb"
					:href="ownerPreviewUrl(galleryId, photo.fileId, 1600, 1600, 'fit')"
					target="_blank"
					rel="noopener"
					:aria-label="t('proofing_gallery', 'Open {name} large', { name: photo.fileName ?? t('proofing_gallery', 'photo') })">
					<img :src="ownerPreviewUrl(galleryId, photo.fileId, 160, 160)" alt="" loading="lazy">
				</a>
				<div class="client-comments__thread">
					<h3>{{ photo.fileName ?? t('proofing_gallery', 'Photo') }}</h3>
					<ol>
						<li v-for="comment in photo.comments" :key="comment.id" :class="{ 'client-comments__reply': comment.reply }">
							<p class="client-comments__meta">
								<strong>{{ comment.author }}</strong>
								<span>{{ formatDateTime(comment.createdAt) }}</span>
								<span v-if="comment.annotated" class="client-comments__spot">
									<MapMarkerOutlineIcon :size="14" aria-hidden="true" />{{ t('proofing_gallery', 'Marked spot') }}
								</span>
								<span v-if="typeof comment.resolvedAt === 'number'">{{ t('proofing_gallery', 'Resolved') }}</span>
								<NcButton v-if="comment.canResolve && photo.comments.find(item => item.threadId === comment.threadId)?.id === comment.id"
									variant="tertiary"
									:disabled="pendingThread !== null || loadingMore"
									@click="toggleResolution(comment)">
									{{ typeof comment.resolvedAt === 'number' ? t('proofing_gallery', 'Restore') : t('proofing_gallery', 'Resolve') }}
								</NcButton>
							</p>
							<p class="client-comments__body">
								{{ comment.body }}
							</p>
						</li>
					</ol>
				</div>
			</li>
		</ul>
		<NcButton v-if="nextCursor && !loading" :disabled="loadingMore || pendingThread !== null" @click="load(true)">
			{{ t('proofing_gallery', 'Show older comments') }}
		</NcButton>
	</section>
</template>

<style scoped>
.client-comments { display: grid; gap: 18px; }

.client-comments header { display: grid; gap: 4px; }

.client-comments h2, .client-comments header p { margin: 0; }

.client-comments h2 { font-size: 20px; letter-spacing: -0.035em; }

.client-comments header p, .client-comments__status, .client-comments__meta span { color: var(--studio-muted, var(--color-text-maxcontrast)); }

.client-comments__status { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; margin: 0; }

.client-comments__photos { display: grid; gap: 22px; margin: 0; padding: 0; list-style: none; }

.client-comments__photos > li { display: grid; grid-template-columns: 72px minmax(0, 1fr); align-items: start; gap: 16px; }

.client-comments__thumb { display: block; overflow: hidden; width: 72px; height: 72px; border-radius: 8px; background: var(--studio-surface-raised, var(--color-background-dark)); }

.client-comments__thumb img { display: block; width: 100%; height: 100%; object-fit: cover; }

.client-comments__thumb:focus-visible { outline: 2px solid var(--studio-accent, var(--color-primary-element)); outline-offset: 2px; }

.client-comments__thread { display: grid; gap: 8px; min-width: 0; }

.client-comments__thread h3 { overflow: hidden; margin: 0; font-size: 14px; font-weight: 650; text-overflow: ellipsis; white-space: nowrap; }

.client-comments__thread ol { display: grid; gap: 12px; margin: 0; padding: 0; list-style: none; }

.client-comments__reply { padding-inline-start: 16px; border-inline-start: 2px solid var(--studio-line, var(--color-border)); }

.client-comments__meta { display: flex; align-items: center; flex-wrap: wrap; gap: 4px 10px; margin: 0; font-size: 13px; }

.client-comments__meta strong { color: var(--studio-ink, var(--color-main-text)); }

.client-comments__spot { display: inline-flex; align-items: center; gap: 3px; }

.client-comments__body { max-width: 70ch; margin: 2px 0 0; line-height: 1.5; white-space: pre-line; overflow-wrap: anywhere; text-wrap: pretty; }

@media (max-width: 600px) {
	.client-comments__photos > li { grid-template-columns: 56px minmax(0, 1fr); gap: 12px; }

	.client-comments__thumb { width: 56px; height: 56px; }
}
</style>
