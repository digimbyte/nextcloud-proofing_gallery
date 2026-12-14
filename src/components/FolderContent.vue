<script setup lang="ts">
import { mediaSortOptions, sortDirectionLabel } from '../domain/mediaSorting.ts'
import { fileNameParts } from '../domain/fileNameParts.ts'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { n, t } from '../l10n.ts'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, toRef, watch } from 'vue'
import type { ObjectDirective } from 'vue'
import OwnerSortControl from './OwnerSortControl.vue'
import GalleryActionsMenu from './GalleryActionsMenu.vue'
import CheckCircleOutlineIcon from 'vue-material-design-icons/CheckCircleOutline.vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import CommentOutlineIcon from 'vue-material-design-icons/CommentOutline.vue'
import CommentBadge from './CommentBadge.vue'
import { commentBadgeActionLabel } from '../domain/commentBadges.ts'
import DotsHorizontalIcon from 'vue-material-design-icons/DotsHorizontal.vue'
import FolderIcon from 'vue-material-design-icons/Folder.vue'
import HeartOutlineIcon from 'vue-material-design-icons/HeartOutline.vue'
import PlayIcon from 'vue-material-design-icons/Play.vue'

import { bulkGalleryMedia, createGalleryFolder, deleteGalleryMedia, fetchGalleryMedia, indexGalleryMetadata, ownerMediaDownloadUrl, ownerPreviewUrl, renameGalleryMedia } from '../services/galleryApi.ts'
import { useOwnerMediaFeedback } from '../composables/useOwnerMediaFeedback.ts'
import { useOwnerMediaMetadata } from '../composables/useOwnerMediaMetadata.ts'
import { useOwnerMediaVersions } from '../composables/useOwnerMediaVersions.ts'
import WorkspaceSkeleton from './WorkspaceSkeleton.vue'
import { useOwnerUploadQueue } from '../composables/useOwnerUploadQueue.ts'
import { usePhotoTileSize } from '../composables/usePhotoTileSize.ts'
import { useClientVisibility } from '../composables/useClientVisibility.ts'
import OwnerPhotoViewer from './OwnerPhotoViewer.vue'
import { useOwnerCommentReview } from '../composables/useOwnerCommentReview.ts'
import type { Gallery, MediaItem } from '../types.ts'
import ProgressiveImage from './ProgressiveImage.vue'
import VirtualMediaGrid from './VirtualMediaGrid.vue'
import { formatDateTime } from '../domain/dateFormat.ts'
import { confirmAction, promptText } from '../services/confirmAction.ts'
import { pickGalleryFolder } from '../services/galleryFolderPicker.ts'
const OwnerCommentLightbox = defineAsyncComponent(() => import('./OwnerCommentLightbox.vue'))

const props = defineProps<{ gallery: Gallery }>()
const emit = defineEmits<{ changed: []; 'guest-order': [] }>()

const items = ref<MediaItem[]>([])
const { size: tileSize, minItemWidth } = usePhotoTileSize()
// A click on a photo opens it large; the viewer steps through the files loaded in this folder.
const viewerIndex = ref<number | null>(null)
const viewerPhotos = computed(() => items.value.filter(item => !item.folder).map(item => ({ id: item.id, name: item.name, etag: item.etag, video: !item.mimeType.startsWith('image/') })))
function openPhoto(item: MediaItem) {
	if (review.enabled.value && item.mimeType.startsWith('image/')) {
		viewerIndex.value = null
		void review.openImage(item)
	} else viewerIndex.value = viewerPhotos.value.findIndex(photo => photo.id === item.id)
}
const visibility = useClientVisibility(() => props.gallery.id)
const { feedback, loadFeedback } = useOwnerMediaFeedback(() => props.gallery.id)
const review = useOwnerCommentReview(toRef(props, 'gallery'), items, fileId => {
	void loadFeedback([fileId], false, true)
})
const badgeOffsets = new WeakMap<HTMLElement, { observer: ResizeObserver; place(): void }>()
const vCommentBadgeOffset: ObjectDirective<HTMLElement> = {
	mounted(chips) {
		const card = chips.closest<HTMLElement>('.file-card')
		if (!card) return
		const place = () => {
			const badge = card.querySelector<HTMLElement>('.comment-badge')?.getBoundingClientRect()
			const bar = chips.getBoundingClientRect()
			const overlaps = badge && bar.left < badge.right && bar.right > badge.left
			card.style.setProperty('--comment-badge-bottom', `${overlaps ? chips.offsetHeight + 12 : 8}px`)
		}
		const observer = new ResizeObserver(place)
		observer.observe(card); observer.observe(chips)
		badgeOffsets.set(chips, { observer, place })
		place()
	},
	updated(chips) { badgeOffsets.get(chips)?.place() },
	beforeUnmount(chips) {
		badgeOffsets.get(chips)?.observer.disconnect()
		badgeOffsets.delete(chips)
		chips.closest<HTMLElement>('.file-card')?.style.removeProperty('--comment-badge-bottom')
	},
}
const total = ref(0)
const path = ref('')
const search = ref('')
const sortBy = ref(props.gallery.settings.navigation.sortBy)
const sortDirection = ref(props.gallery.settings.navigation.sortDirection)
// Starts as loading so the empty state never flashes before the first page arrives.
const loading = ref(true)
const loadingMore = ref(false)
const { uploadQueue, uploading, uploadFiles, retryUpload } = useOwnerUploadQueue({ gallery: () => props.gallery, path: () => path.value, changed: () => emit('changed'), reload: () => load() })
const fileInput = ref<HTMLInputElement | null>(null)
const replacementInput = ref<HTMLInputElement | null>(null)
const { versionItem, versions, versionsLoading, showVersions, replaceVersion, restoreVersion } = useOwnerMediaVersions({ galleryId: () => props.gallery.id, reload: () => load(), changed: () => emit('changed') })
const selectedIds = ref<number[]>([])
const bulkWorking = ref(false)
const { metadataItem, metadataDraft, metadataLoading, metadataSaving, showMetadata, saveMetadata } = useOwnerMediaMetadata({ galleryId: () => props.gallery.id, reload: () => load() })
const metadataIndexing = ref(false)
const metadataFiltersOpen = ref(false)
const folderToolsOpen = ref(false)
const capturedFrom = ref('')
const capturedTo = ref('')
const camera = ref('')
const lens = ref('')
const keyword = ref('')
const ratingMin = ref(0)
let searchTimer: ReturnType<typeof setTimeout> | undefined
let loadController: AbortController | undefined
let scrollTimer: ReturnType<typeof setTimeout> | undefined

const crumbs = computed(() => path.value.split('/').filter(Boolean))
const hasMore = computed(() => items.value.length < total.value)

function isCancelledRequest(error: unknown): boolean {
	return (error instanceof DOMException && error.name === 'AbortError')
		|| (typeof error === 'object' && error !== null && 'code' in error && error.code === 'ERR_CANCELED')
}

async function load(offset = 0) {
	if (offset > 0 && loadingMore.value) return
	if (offset === 0) loadController?.abort()
	const controller = new AbortController()
	loadController = controller
	offset === 0 ? loading.value = true : loadingMore.value = true
	try {
		const page = await fetchGalleryMedia(props.gallery.id, 200, offset, path.value, search.value, sortBy.value, sortDirection.value, {
			capturedFrom: capturedFrom.value,
			capturedTo: capturedTo.value,
			camera: camera.value,
			lens: lens.value,
			keyword: keyword.value,
			ratingMin: ratingMin.value,
		}, controller.signal)
		if (loadController !== controller) return
		items.value = offset === 0 ? page.items : [...items.value, ...page.items]
		total.value = page.total
		void loadFeedback(page.items.filter(item => !item.folder).map(item => item.id), offset === 0)
		selectedIds.value = selectedIds.value.filter(id => items.value.some(item => item.id === id))
		if (offset === 0) await nextTick(restoreScroll)
	} catch (error) {
		if (isCancelledRequest(error)) return
		showError(t('proofing_gallery', 'Gallery files could not be loaded.'))
	} finally {
		if (loadController === controller) {
			loading.value = false
			loadingMore.value = false
		}
	}
}

function scrollStorageKey(): string {
	return `proofing-gallery-owner-scroll:${props.gallery.id}:${path.value}`
}

function rememberScroll() {
	clearTimeout(scrollTimer)
	scrollTimer = setTimeout(() => sessionStorage.setItem(scrollStorageKey(), String(window.scrollY)), 80)
}

function restoreScroll() {
	const saved = Number(sessionStorage.getItem(scrollStorageKey()) ?? 0)
	if (Number.isFinite(saved) && saved > 0) requestAnimationFrame(() => window.scrollTo({ top: saved }))
}

async function indexMetadata() {
	metadataIndexing.value = true
	try {
		const result = await indexGalleryMetadata(props.gallery.id, path.value)
		showSuccess(t('proofing_gallery', 'Updated photo details for {count} files.', { count: result.indexed }))
		await load()
	} catch {
		showError(t('proofing_gallery', 'Photo details could not be updated. Try again in a moment.'))
	} finally {
		metadataIndexing.value = false
	}
}

function metadataKeywords(value: string) {
	metadataDraft.value.keywords = value.split(',').map(item => item.trim()).filter(Boolean)
}

function onMetadataKeywords(event: Event) {
	metadataKeywords((event.target as HTMLInputElement).value)
}

function formatCapture(timestamp?: number): string {
	return formatDateTime(timestamp)
}

function clearMetadataFilters() {
	capturedFrom.value = ''
	capturedTo.value = ''
	camera.value = ''
	lens.value = ''
	keyword.value = ''
	ratingMin.value = 0
	load()
}

const selectableItems = computed(() => items.value.filter(item => !item.folder))
const allVisibleSelected = computed(() => selectableItems.value.length > 0 && selectableItems.value.every(item => selectedIds.value.includes(item.id)))

function toggleAllVisible() {
	selectedIds.value = allVisibleSelected.value ? [] : selectableItems.value.map(item => item.id)
}

async function bulkDelete() {
	if (!await confirmAction({
		name: n('proofing_gallery', 'Delete %n file from Nextcloud?', 'Delete %n files from Nextcloud?', selectedIds.value.length),
		message: t('proofing_gallery', 'The originals are removed from the gallery folder in Nextcloud, together with their client feedback. Nextcloud may keep them in its trash bin for a while.'),
		confirmLabel: t('proofing_gallery', 'Delete files'),
		destructive: true,
	})) return
	bulkWorking.value = true
	try {
		const count = await bulkGalleryMedia(props.gallery.id, 'delete', selectedIds.value)
		selectedIds.value = []
		await load()
		emit('changed')
		showSuccess(n('proofing_gallery', '%n file deleted.', '%n files deleted.', count))
	} catch {
		showError(t('proofing_gallery', 'The selected files could not be deleted. Reload the folder to verify its current state.'))
	} finally {
		bulkWorking.value = false
	}
}

async function chooseDestination(): Promise<string | null> {
	const pick = await pickGalleryFolder(props.gallery, t('proofing_gallery', 'Move to folder'), path.value)
	if (pick.status === 'picked') return pick.path
	if (pick.status === 'cancelled') return null
	if (pick.status === 'outside') {
		showError(t('proofing_gallery', 'Choose a folder inside this gallery.'))
		return null
	}
	return await promptText({
		name: t('proofing_gallery', 'Move to folder'),
		message: t('proofing_gallery', 'Enter a folder inside this gallery, for example “Finals/Edited”. Leave it empty to move the files to the gallery’s main folder.'),
		inputLabel: t('proofing_gallery', 'Folder inside this gallery'),
		inputValue: path.value,
		confirmLabel: t('proofing_gallery', 'Move files'),
		allowEmpty: true,
	})
}

async function bulkMove() {
	const destination = await chooseDestination()
	if (destination === null) return
	bulkWorking.value = true
	try {
		const count = await bulkGalleryMedia(props.gallery.id, 'move', selectedIds.value, destination.trim())
		selectedIds.value = []
		await load()
		emit('changed')
		showSuccess(n('proofing_gallery', '%n file moved.', '%n files moved.', count))
	} catch {
		showError(t('proofing_gallery', 'The selected files could not be moved. Check the destination and duplicate names.'))
	} finally {
		bulkWorking.value = false
	}
}

function openFolder(item: MediaItem) {
	path.value = [path.value, item.name].filter(Boolean).join('/')
	search.value = ''
	load()
}

function openCrumb(index: number) {
	path.value = crumbs.value.slice(0, index + 1).join('/')
	load()
}

async function upload(event: Event) {
	const input = event.target as HTMLInputElement
	try { await uploadFiles(Array.from(input.files ?? [])) } finally { input.value = '' }
}

async function addFolder() {
	const name = await promptText({
		name: t('proofing_gallery', 'New folder'),
		inputLabel: t('proofing_gallery', 'Folder name'),
		confirmLabel: t('proofing_gallery', 'Create folder'),
	})
	if (!name) return
	try {
		await createGalleryFolder(props.gallery.id, name, path.value)
		await load()
		emit('changed')
	} catch {
		showError(t('proofing_gallery', 'The folder could not be created.'))
	}
}

async function rename(item: MediaItem) {
	const name = await promptText({
		name: t('proofing_gallery', 'Rename “{name}”', { name: item.name }),
		inputLabel: t('proofing_gallery', 'New name'),
		inputValue: item.name,
		confirmLabel: t('proofing_gallery', 'Rename'),
	})
	if (!name || name === item.name) return
	try {
		await renameGalleryMedia(props.gallery.id, item.id, name)
		await load()
		emit('changed')
	} catch {
		showError(t('proofing_gallery', 'The item could not be renamed.'))
	}
}

async function remove(item: MediaItem) {
	if (!await confirmAction({
		name: t('proofing_gallery', 'Delete “{name}” from Nextcloud?', { name: item.name }),
		message: item.folder
			? t('proofing_gallery', 'The folder and everything in it are removed from Nextcloud, together with their client feedback. Nextcloud may keep them in its trash bin for a while.')
			: t('proofing_gallery', 'The original is removed from Nextcloud, together with its client feedback. Nextcloud may keep it in its trash bin for a while.'),
		confirmLabel: item.folder ? t('proofing_gallery', 'Delete folder') : t('proofing_gallery', 'Delete file'),
		destructive: true,
	})) return
	try {
		await deleteGalleryMedia(props.gallery.id, item.id)
		await load()
		emit('changed')
		showSuccess(t('proofing_gallery', 'Item deleted.'))
	} catch {
		showError(t('proofing_gallery', 'The item could not be deleted.'))
	}
}

function formatSize(size: number): string {
	if (size < 1024) return `${size} B`
	if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`
	return `${(size / 1024 / 1024).toFixed(1)} MB`
}

watch([sortBy, sortDirection], () => load())
watch([capturedFrom, capturedTo, camera, lens, keyword, ratingMin], () => {
	clearTimeout(searchTimer)
	searchTimer = setTimeout(load, 300)
})
watch(search, () => {
	clearTimeout(searchTimer)
	searchTimer = setTimeout(load, 250)
})
onMounted(() => {
	window.addEventListener('scroll', rememberScroll, { passive: true })
	load()
})
onBeforeUnmount(() => {
	loadController?.abort()
	clearTimeout(searchTimer)
	clearTimeout(scrollTimer)
	window.removeEventListener('scroll', rememberScroll)
})
</script>

<template>
	<section class="folder-workspace" :class="{ 'folder-workspace--tools-open': folderToolsOpen }">
		<header class="folder-workspace__header">
			<h2>{{ t('proofing_gallery', 'Gallery files') }} <small>{{ total }}</small></h2>
			<div class="folder-workspace__actions">
				<input ref="fileInput"
					class="visually-hidden"
					tabindex="-1"
					type="file"
					:aria-label="t('proofing_gallery', 'Choose files to upload')"
					accept="image/*,video/*"
					multiple
					@change="upload">
				<NcButton variant="primary"
					:disabled="uploading"
					:title="t('proofing_gallery', 'Interrupted uploads resume when you select the same files again.')"
					@click="fileInput?.click()">
					{{ uploading ? t('proofing_gallery', 'Uploading…') : t('proofing_gallery', 'Upload files') }}
				</NcButton>
				<NcButton class="folder-tools-toggle"
					variant="tertiary"
					:aria-expanded="folderToolsOpen"
					aria-controls="folder-toolbar"
					@click="folderToolsOpen = !folderToolsOpen">
					{{ t('proofing_gallery', 'File tools') }}
				</NcButton>
				<GalleryActionsMenu :label="t('proofing_gallery', 'More file actions')">
					<button role="menuitem" type="button" @click="addFolder">
						{{ t('proofing_gallery', 'New folder') }}
					</button>
					<button role="menuitem"
						type="button"
						:disabled="metadataIndexing"
						@click="indexMetadata">
						{{ metadataIndexing ? t('proofing_gallery', 'Updating photo details…') : t('proofing_gallery', 'Update photo details') }}
					</button>
					<button role="menuitem" type="button" @click="emit('guest-order')">
						{{ t('proofing_gallery', 'Order for guests…') }}
					</button>
				</GalleryActionsMenu>
			</div>
		</header>

		<ul v-if="uploadQueue.length" class="owner-upload-queue" aria-live="polite">
			<li v-for="item in uploadQueue" :key="item.id">
				<div><strong>{{ item.file.name }}</strong><span>{{ item.state === 'done' ? t('proofing_gallery', 'Uploaded') : item.state === 'skipped' ? t('proofing_gallery', 'Skipped') : item.state === 'failed' ? t('proofing_gallery', 'Upload failed') : `${item.progress}%` }}</span></div>
				<progress :value="item.progress" max="100" />
				<NcButton v-if="item.state === 'failed'" variant="tertiary" @click="retryUpload(item)">
					{{ t('proofing_gallery', 'Try again') }}
				</NcButton>
			</li>
		</ul>

		<div class="folder-toolbar-row">
			<nav class="breadcrumbs" :class="{ 'breadcrumbs--root': !path }" :aria-label="t('proofing_gallery', 'Current folder')">
				<button type="button" @click="path = ''; load()">
					{{ t('proofing_gallery', 'Main folder') }}
				</button>
				<span v-for="(crumb, index) in crumbs" :key="`${crumb}-${index}`" class="breadcrumb-part">
					<span>/</span><button type="button" @click="openCrumb(index)">{{ crumb }}</button>
				</span>
			</nav>
			<div id="folder-toolbar" class="folder-toolbar">
				<NcTextField v-model="search" type="search" :label="t('proofing_gallery', 'Search this folder')" />
				<OwnerSortControl v-model="sortBy"
					v-model:direction="sortDirection"
					:options="mediaSortOptions(gallery.sourceType === 'collection')"
					:label="t('proofing_gallery', 'Sort files')"
					:direction-labels="{ asc: sortDirectionLabel(sortBy, 'asc'), desc: sortDirectionLabel(sortBy, 'desc') }"
					:hint="t('proofing_gallery', 'This order is only for you. Guests see the order chosen under “Order for guests”.')" />
				<NcButton variant="tertiary" :aria-expanded="metadataFiltersOpen" @click="metadataFiltersOpen = !metadataFiltersOpen">
					{{ t('proofing_gallery', 'Metadata filters') }}
				</NcButton>
			</div>
		</div>
		<div v-if="metadataFiltersOpen" class="metadata-filters">
			<label><span>{{ t('proofing_gallery', 'Captured from') }}</span><input v-model="capturedFrom" type="date"></label>
			<label><span>{{ t('proofing_gallery', 'Captured to') }}</span><input v-model="capturedTo" type="date"></label>
			<label><span>{{ t('proofing_gallery', 'Camera') }}</span><input v-model="camera" type="search"></label>
			<label><span>{{ t('proofing_gallery', 'Lens') }}</span><input v-model="lens" type="search"></label>
			<label><span>{{ t('proofing_gallery', 'Keyword') }}</span><input v-model="keyword" type="search"></label>
			<label><span>{{ t('proofing_gallery', 'Minimum rating') }}</span><select v-model.number="ratingMin"><option v-for="rating in 6" :key="rating - 1" :value="rating - 1">{{ rating - 1 }}</option></select></label>
			<NcButton variant="tertiary" @click="clearMetadataFilters">
				{{ t('proofing_gallery', 'Reset') }}
			</NcButton>
		</div>
		<div v-if="selectableItems.length" class="selection-control">
			<label><input type="checkbox" :checked="allVisibleSelected" @change="toggleAllVisible"> {{ t('proofing_gallery', 'Select all visible files') }}</label>
			<span>{{ t('proofing_gallery', '{count} selected', { count: selectedIds.length }) }}</span>
			<label class="tile-size">{{ t('proofing_gallery', 'Thumbnail size') }}<input v-model.number="tileSize"
				type="range"
				min="0"
				max="2"
				step="1"
				:aria-valuetext="[t('proofing_gallery', 'Small'), t('proofing_gallery', 'Medium'), t('proofing_gallery', 'Large')][tileSize]"></label>
		</div>

		<div v-if="selectedIds.length"
			class="selection-rail"
			role="region"
			:aria-label="t('proofing_gallery', 'Selected file actions')">
			<strong>{{ n('proofing_gallery', '%n file selected', '%n files selected', selectedIds.length) }}</strong>
			<div>
				<NcButton :href="ownerMediaDownloadUrl(gallery.id, selectedIds)" :disabled="bulkWorking">
					{{ t('proofing_gallery', 'Download ZIP') }}
				</NcButton>
				<NcButton variant="tertiary" :disabled="bulkWorking" @click="bulkMove">
					{{ t('proofing_gallery', 'Move') }}
				</NcButton>
				<NcButton variant="error" :disabled="bulkWorking" @click="bulkDelete">
					{{ t('proofing_gallery', 'Delete') }}
				</NcButton>
				<NcButton variant="tertiary" :disabled="bulkWorking" @click="selectedIds = []">
					{{ t('proofing_gallery', 'Clear') }}
				</NcButton>
			</div>
		</div>

		<WorkspaceSkeleton v-if="loading && items.length === 0" :aria-label="t('proofing_gallery', 'Loading files…')" />
		<div v-else-if="loading" class="workspace-status">
			<NcLoadingIcon :size="28" /> {{ t('proofing_gallery', 'Loading files…') }}
		</div>
		<NcEmptyContent v-else-if="items.length === 0" :name="t('proofing_gallery', 'This folder is empty')" :description="t('proofing_gallery', 'Upload images or videos to start the gallery.')">
			<template #action>
				<NcButton variant="primary" :disabled="uploading" @click="fileInput?.click()">
					{{ t('proofing_gallery', 'Upload files') }}
				</NcButton>
			</template>
		</NcEmptyContent>
		<VirtualMediaGrid v-else
			class="file-grid"
			:class="{ 'file-grid--selecting': selectedIds.length > 0 }"
			:items="items"
			contained
			:min-item-width="minItemWidth"
			:item-aspect-ratio="1"
			:has-more="hasMore"
			:loading-more="loadingMore"
			:aria-label="t('proofing_gallery', 'Gallery files')"
			@load-more="load(items.length)">
			<template #default="{ item }">
				<article class="file-card" :class="{ 'file-card--comments': (review.badges.value[item.id]?.count ?? 0) > 0 }">
					<label v-if="!item.folder" class="file-card__select" :aria-label="t('proofing_gallery', 'Select {name}', { name: item.name })">
						<input v-model="selectedIds" type="checkbox" :value="item.id">
					</label>
					<button v-if="item.folder"
						class="file-card__preview file-card__folder"
						:aria-label="commentBadgeActionLabel(t('proofing_gallery', 'Open folder'), review.badges.value[item.id], true)"
						type="button"
						@click="openFolder(item)">
						<FolderIcon :size="40" /><span>{{ t('proofing_gallery', 'Open folder') }}</span>
						<CommentBadge :summary="review.badges.value[item.id]" folder />
					</button>
					<button v-else
						class="file-card__open"
						type="button"
						:aria-label="commentBadgeActionLabel(t('proofing_gallery', 'Open {name}', { name: item.name }), review.badges.value[item.id])"
						@click="openPhoto(item)">
						<ProgressiveImage v-if="item.mimeType.startsWith('image/')"
							class="file-card__preview"
							:src="ownerPreviewUrl(gallery.id, item.id, 400, 400, 'fit', item.etag)"
							alt="" />
						<span v-else class="file-card__preview file-card__video">
							<PlayIcon :size="28" /> <span>{{ t('proofing_gallery', 'Video') }}</span>
						</span>
						<CommentBadge :summary="review.badges.value[item.id]" />
					</button>
					<!-- The photo leads; its name shows on hover or focus, feedback stays visible as small badges. -->
					<div class="file-card__meta" :class="{ 'file-card__meta--always': item.folder }">
						<strong :title="item.folder ? item.name : `${item.name} · ${formatSize(item.size)}`"><span class="file-card__stem">{{ fileNameParts(item.name)[0] }}</span>{{ fileNameParts(item.name)[1] }}</strong>
					</div>
					<span v-if="feedback[item.id] && (feedback[item.id]!.likes || feedback[item.id]!.selections || (!review.enabled.value && feedback[item.id]!.comments))" v-comment-badge-offset class="file-card__feedback">
						<!-- The visible numbers stay terse; screen readers hear what each one counts. -->
						<span v-if="feedback[item.id]!.likes" :title="n('proofing_gallery', '%n like', '%n likes', feedback[item.id]!.likes)"><HeartOutlineIcon :size="13" aria-hidden="true" /><span aria-hidden="true">{{ feedback[item.id]!.likes }}</span><span class="hidden-visually">{{ n('proofing_gallery', '%n like', '%n likes', feedback[item.id]!.likes) }}</span></span>
						<span v-if="feedback[item.id]!.selections" :title="n('proofing_gallery', 'In %n selection', 'In %n selections', feedback[item.id]!.selections)"><CheckCircleOutlineIcon :size="13" aria-hidden="true" /><span aria-hidden="true">{{ feedback[item.id]!.selections }}</span><span class="hidden-visually">{{ n('proofing_gallery', 'In %n selection', 'In %n selections', feedback[item.id]!.selections) }}</span></span>
						<span v-if="!review.enabled.value && feedback[item.id]!.comments" :title="n('proofing_gallery', '%n comment', '%n comments', feedback[item.id]!.comments)"><CommentOutlineIcon :size="13" aria-hidden="true" /><span aria-hidden="true">{{ feedback[item.id]!.comments }}</span><span class="hidden-visually">{{ n('proofing_gallery', '%n comment', '%n comments', feedback[item.id]!.comments) }}</span></span>
					</span>
					<details class="file-card__actions" @toggle="($event.target as HTMLDetailsElement).open && !item.folder && gallery.settings.security.hideRejectedInPresentation && visibility.load(item.id)">
						<summary role="button" :aria-label="t('proofing_gallery', 'Actions for {name}', { name: item.name })">
							<DotsHorizontalIcon :size="16" />
						</summary>
						<div>
							<button v-if="!item.folder" type="button" @click="openPhoto(item)">
								{{ t('proofing_gallery', 'Open') }}
							</button>
							<button v-if="!item.folder && gallery.settings.security.hideRejectedInPresentation"
								type="button"
								:disabled="visibility.hidden(item.id) === null"
								@click="visibility.toggle(item.id)">
								{{ visibility.hidden(item.id) ? t('proofing_gallery', 'Show to clients') : t('proofing_gallery', 'Hide from clients') }}
							</button>
							<button v-if="!item.folder && item.mimeType.startsWith('image/')" type="button" @click="showMetadata(item)">
								{{ t('proofing_gallery', 'Metadata') }}
							</button>
							<button v-if="!item.folder" type="button" @click="showVersions(item)">
								{{ t('proofing_gallery', 'Versions') }}
							</button>
							<button type="button" @click="rename(item)">
								{{ t('proofing_gallery', 'Rename') }}
							</button><button type="button" class="danger" @click="remove(item)">
								{{ t('proofing_gallery', 'Delete') }}
							</button>
						</div>
					</details>
				</article>
			</template>
		</VirtualMediaGrid>
		<OwnerCommentLightbox v-if="review.activeIndex.value !== null"
			:gallery="gallery"
			:items="review.images.value"
			:initial-index="review.activeIndex.value"
			:state="review.state.value"
			:loading="review.loading.value"
			:error="review.error.value"
			:has-more="review.hasMore.value"
			:set-thread-resolved="review.setThreadResolved"
			@retry="review.retry"
			@load-more="review.loadMore"
			@active-change="review.openImage"
			@close="review.close" />
		<OwnerPhotoViewer v-model:index="viewerIndex" :gallery-id="gallery.id" :photos="viewerPhotos" />
		<div v-if="loadingMore" class="workspace-status workspace-status--more" role="status">
			<NcLoadingIcon :size="20" /> {{ t('proofing_gallery', 'Loading files…') }}
		</div>

		<aside v-if="metadataItem" class="metadata-panel">
			<header>
				<div><h3>{{ metadataItem.name }}</h3><p>{{ t('proofing_gallery', 'Technical data stays read-only. Descriptive fields are written to an XMP sidecar next to the original.') }}</p></div>
				<button type="button" :aria-label="t('proofing_gallery', 'Close')" @click="metadataItem = null">
					<CloseIcon :size="22" />
				</button>
			</header>
			<div v-if="metadataLoading" class="workspace-status">
				<NcLoadingIcon :size="24" />
			</div>
			<template v-else>
				<dl class="metadata-panel__technical">
					<div><dt>{{ t('proofing_gallery', 'Captured') }}</dt><dd>{{ formatCapture(metadataDraft.capturedAt) || '—' }}</dd></div>
					<div><dt>{{ t('proofing_gallery', 'Camera') }}</dt><dd>{{ metadataDraft.camera || '—' }}</dd></div>
					<div><dt>{{ t('proofing_gallery', 'Lens') }}</dt><dd>{{ metadataDraft.lens || '—' }}</dd></div>
					<div><dt>{{ t('proofing_gallery', 'Exposure') }}</dt><dd>{{ [metadataDraft.focalLength ? `${metadataDraft.focalLength} mm` : '', metadataDraft.aperture ? `ƒ/${metadataDraft.aperture}` : '', metadataDraft.exposureTime, metadataDraft.iso ? `ISO ${metadataDraft.iso}` : ''].filter(Boolean).join(' · ') || '—' }}</dd></div>
					<div><dt>{{ t('proofing_gallery', 'Dimensions') }}</dt><dd>{{ metadataDraft.width && metadataDraft.height ? `${metadataDraft.width} × ${metadataDraft.height}` : '—' }}</dd></div>
					<div v-if="metadataDraft.gps">
						<dt>{{ t('proofing_gallery', 'Location (private)') }}</dt><dd>{{ metadataDraft.gps.latitude.toFixed(5) }}, {{ metadataDraft.gps.longitude.toFixed(5) }}</dd>
					</div>
					<div><dt>{{ t('proofing_gallery', 'Sidecar') }}</dt><dd>{{ metadataDraft.sidecar?.name || t('proofing_gallery', 'Not created') }}</dd></div>
				</dl>
				<form class="metadata-panel__form" @submit.prevent="saveMetadata">
					<label><span>{{ t('proofing_gallery', 'Title') }}</span><input v-model="metadataDraft.title" maxlength="500"></label>
					<label><span>{{ t('proofing_gallery', 'Description') }}</span><textarea v-model="metadataDraft.description" maxlength="4000" rows="3" /></label>
					<label><span>{{ t('proofing_gallery', 'Creator') }}</span><input v-model="metadataDraft.creator" maxlength="500"></label>
					<label><span>{{ t('proofing_gallery', 'Copyright') }}</span><input v-model="metadataDraft.copyright" maxlength="500"></label>
					<label><span>{{ t('proofing_gallery', 'Keywords, comma separated') }}</span><input :value="metadataDraft.keywords?.join(', ')" @input="onMetadataKeywords"></label>
					<div class="metadata-panel__short-fields">
						<label><span>{{ t('proofing_gallery', 'Rating') }}</span><select v-model.number="metadataDraft.rating"><option :value="undefined">—</option><option v-for="rating in 6" :key="rating - 1" :value="rating - 1">{{ rating - 1 }}</option></select></label>
						<label><span>{{ t('proofing_gallery', 'Label') }}</span><input v-model="metadataDraft.label" maxlength="500"></label>
					</div>
					<button v-if="gallery.permissions.role === 'owner'"
						class="metadata-panel__save"
						type="submit"
						:disabled="metadataSaving">
						{{ metadataSaving ? t('proofing_gallery', 'Saving…') : t('proofing_gallery', 'Save XMP sidecar') }}
					</button>
					<p v-else>
						{{ t('proofing_gallery', 'Only the gallery owner can write sidecars.') }}
					</p>
				</form>
			</template>
		</aside>

		<aside v-if="versionItem" class="version-panel">
			<header>
				<div>
					<h3>{{ t('proofing_gallery', 'Versions of {name}', { name: versionItem.name }) }}</h3>
					<p>{{ t('proofing_gallery', 'Replacing a file keeps its gallery feedback and selections.') }}</p>
				</div>
				<button type="button" :aria-label="t('proofing_gallery', 'Close')" @click="versionItem = null">
					<CloseIcon :size="22" />
				</button>
			</header>
			<input ref="replacementInput"
				class="visually-hidden"
				tabindex="-1"
				type="file"
				:aria-label="t('proofing_gallery', 'Choose a new file version')"
				accept="image/*,video/*"
				@change="replaceVersion">
			<NcButton :disabled="versionsLoading" @click="replacementInput?.click()">
				{{ t('proofing_gallery', 'Upload new version') }}
			</NcButton>
			<div v-if="versionsLoading" class="workspace-status">
				<NcLoadingIcon :size="24" />
			</div>
			<p v-else-if="versions.length === 0" class="version-panel__empty">
				{{ t('proofing_gallery', 'No archived versions yet.') }}
			</p>
			<ul v-else>
				<li v-for="version in versions" :key="version.id">
					<span>
						<strong>{{ formatDateTime(version.createdAt) }}</strong>
						<small>{{ formatSize(version.size) }} · {{ version.createdBy }}</small>
					</span>
					<NcButton variant="tertiary" :disabled="versionsLoading" @click="restoreVersion(version)">
						{{ t('proofing_gallery', 'Restore') }}
					</NcButton>
				</li>
			</ul>
		</aside>
	</section>
</template>

<style scoped src="./styles/FolderContent.css"></style>
