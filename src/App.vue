<script setup lang="ts">
import AlertCircleOutlineIcon from 'vue-material-design-icons/AlertCircleOutline.vue'
import ArchiveOutlineIcon from 'vue-material-design-icons/ArchiveOutline.vue'
import HelpCircleOutlineIcon from 'vue-material-design-icons/HelpCircleOutline.vue'
import ImageMultipleOutlineIcon from 'vue-material-design-icons/ImageMultipleOutline.vue'
import { emit } from '@nextcloud/event-bus'
import { n, t } from './l10n.ts'
import NcAppContent from '@nextcloud/vue/components/NcAppContent'
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcContent from '@nextcloud/vue/components/NcContent'
import NcEmptyContent from '@nextcloud/vue/components/NcEmptyContent'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcTextField from '@nextcloud/vue/components/NcTextField'
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import GalleryBulkBar from './components/GalleryBulkBar.vue'
import GalleryList from './components/GalleryList.vue'
import StudioSettingsLink from './components/StudioSettingsLink.vue'
import { useStudioTheme } from './composables/useStudioTheme.ts'
import { useGalleryMediaCounts } from './composables/useGalleryMediaCounts.ts'
import { requestLifetime } from './services/requestLifetime.ts'
import type { AttentionItem } from './domain/galleryPhase.ts'
import { galleryPhaseLabel } from './domain/galleryPhase.ts'
import { toGalleryListItem } from './domain/galleryListItem.ts'
import { attentionGroups } from './domain/attentionGroups.ts'
import { galleryTaskFromHash, galleryWorkspacePath, normalizeGalleryWorkspace } from './domain/gallerySettingsOptions.ts'
import { galleryKindLabels } from './domain/galleryKind.ts'
import { helpDocumentFor, helpDocuments } from './domain/helpDocuments.ts'
import { archiveGallery, fetchGallery, fetchGalleryPage, restoreGallery } from './services/galleryOverviewApi.ts'
import { useArchiveDeletion } from './composables/useArchiveDeletion.ts'
import { useReleaseHighlights } from './composables/useReleaseHighlights.ts'
import type { Gallery, GalleryKind, GalleryListItem } from './types.ts'

const OwnerSortControl = defineAsyncComponent(() => import('./components/OwnerSortControl.vue'))
const CreateGalleryModal = defineAsyncComponent(() => import('./components/CreateGalleryModal.vue'))
const GallerySettings = defineAsyncComponent(() => import('./components/GallerySettings.vue'))
const HelpView = defineAsyncComponent(() => import('./components/HelpView.vue'))
const GalleryCoverDialog = defineAsyncComponent(() => import('./components/GalleryCoverDialog.vue'))
const SharingModal = defineAsyncComponent(() => import('./components/SharingModal.vue'))
const ReleaseHighlightsDialog = defineAsyncComponent(() => import('./components/ReleaseHighlightsDialog.vue'))
const GalleryArchiveDeletion = defineAsyncComponent(() => import('./components/GalleryArchiveDeletion.vue'))
useStudioTheme()

const galleries = ref<GalleryListItem[]>([])
const loading = ref(true)
const loadFailed = ref(false)
const loadingMore = ref(false)
const galleryTotal = ref(0)
const nextCursor = ref<string | null>(null)
const archived = ref(false)
const helpRoutes = new Set(Object.keys(helpDocuments))
const helpOpen = ref(helpRoutes.has(window.location.hash))
const helpDocument = ref(helpDocumentFor(window.location.hash) ?? 'user')
const search = ref('')
const kindFilter = ref<'all' | GalleryKind>('all')
const sourceFilter = ref<'all' | 'folder' | 'collection'>('all')
const listPhases = ['draft', 'preparing', 'shared', 'responded', 'completed'] as const
const statusFilter = ref<'all' | 'draft' | 'preparing' | 'shared' | 'responded' | 'completed' | 'attention'>(window.location.hash === '#attention' ? 'attention' : 'all')
const attentionTotal = ref(0)
const gallerySort = ref<'updated' | 'title' | 'created'>('updated')
const savedDashboardView = localStorage.getItem('proofing-gallery-dashboard-view')
const dashboardView = ref<'list' | 'grid'>(savedDashboardView === 'list' ? 'list' : 'grid')
const mobileFiltersOpen = ref(false)
const mobileViewportQuery = window.matchMedia('(max-width: 600px)')
const mobileViewport = ref(mobileViewportQuery.matches)
const showCreate = ref(false)
const selectedGallery = ref<Gallery | null>(null)
const shareGallery = ref<Gallery | null>(null)
const coverGallery = ref<Gallery | null>(null)
const immersiveWorkspace = ref(false)
const galleryEditor = ref<{ flushSave: () => Promise<boolean>; currentRoute: () => string } | null>(null)
const galleryRequests = requestLifetime()
let routeRequest = 0
let pendingRoute: string | null = null
let searchTimer: ReturnType<typeof setTimeout> | undefined

const visibleGalleries = computed(() => galleries.value)
// The attention view is an inbox grouped by task; every other view is one list.
const listGroups = computed(() => !archived.value && statusFilter.value === 'attention'
	? attentionGroups(visibleGalleries.value)
	: [{ task: 'all', label: '', items: visibleGalleries.value }])
const activeFilterCount = computed(() => Number(kindFilter.value !== 'all')
	+ Number(sourceFilter.value !== 'all')
	+ Number(!archived.value && statusFilter.value !== 'all'))
useGalleryMediaCounts(galleries, computed(() => !selectedGallery.value && !helpOpen.value && !loading.value))

watch(dashboardView, value => localStorage.setItem('proofing-gallery-dashboard-view', value))

function resetFilters() {
	kindFilter.value = 'all'
	sourceFilter.value = 'all'
	statusFilter.value = 'all'
	mobileFiltersOpen.value = false
}

function showArchive(value: boolean) {
	if (!value && statusFilter.value === 'attention') statusFilter.value = 'all'
	window.location.hash = value ? 'archive' : ''
	void syncRouteFromHash()
	if (mobileViewport.value) emit('toggle-navigation', { open: false })
}

async function copyLink(url: string) {
	try {
		await navigator.clipboard.writeText(url)
		notify('success', t('proofing_gallery', 'Client link copied')).catch(() => {})
	} catch {
		notify('error', t('proofing_gallery', 'The link could not be copied.')).catch(() => {})
	}
}

async function notify(kind: 'error' | 'success', message: string) {
	const dialogs = await import('@nextcloud/dialogs')
	if (kind === 'error') dialogs.showError(message)
	else dialogs.showSuccess(message)
}

async function load(reset = true) {
	const request = galleryRequests.begin()
	loadingMore.value = false
	if (reset) loading.value = true
	else loadingMore.value = true
	try {
		const page = await fetchGalleryPage({
			archived: archived.value,
			search: search.value,
			cursor: reset ? null : nextCursor.value,
			purpose: kindFilter.value === 'all' ? undefined : kindFilter.value,
			sourceType: sourceFilter.value === 'all' ? undefined : sourceFilter.value,
			status: archived.value || statusFilter.value === 'all' ? undefined : statusFilter.value,
			sort: gallerySort.value,
		}, request.signal)
		if (!request.current()) return
		loadFailed.value = false
		galleries.value = reset ? page.items : [...galleries.value, ...page.items]
		galleryTotal.value = page.total
		nextCursor.value = page.nextCursor
		if (reset) afterFirstPage()
		await syncRouteFromHash()
	} catch {
		if (!request.current()) return
		if (reset) {
			galleries.value = []
			galleryTotal.value = 0
			nextCursor.value = null
			loadFailed.value = true
		} else {
			notify('error', t('proofing_gallery', 'Galleries could not be loaded.')).catch(() => {})
		}
	} finally {
		if (request.current()) {
			if (reset) loading.value = false
			else loadingMore.value = false
		}
	}
}

// The navigation badge counts every project that waits for the owner, independent of the active filters.
function refreshAttentionTotal() {
	fetchGalleryPage({ archived: false, status: 'attention', limit: 1 })
		.then(page => { attentionTotal.value = page.total })
		.catch(() => {})
}

function showAttention() {
	window.location.hash = 'attention'
	statusFilter.value = 'attention'
	void syncRouteFromHash()
	if (mobileViewport.value) emit('toggle-navigation', { open: false })
}

function loadMore() {
	if (nextCursor.value !== null && !loadingMore.value) load(false)
}

function created(gallery: Gallery, message = t('proofing_gallery', 'Gallery created.')) {
	showCreate.value = false
	selectGallery(gallery, gallery.deliveryMode === 'event' ? 'share' : undefined)
	load().catch(() => {})
	notify('success', message).catch(() => {})
}

async function selectGallery(gallery: Gallery | GalleryListItem, workspace?: string) {
	window.location.hash = `gallery/${gallery.id}${workspace ? `/${workspace}` : ''}`
	await syncRouteFromHash()
}

function openGalleryTask(gallery: GalleryListItem, item: AttentionItem) {
	const area = item.key === 'uploads' ? 'inbox' : item.key === 'expiring' || item.key === 'source' ? 'round' : item.key
	window.location.hash = galleryWorkspacePath(gallery.id, item.workspace, area, item.linkId)
	void syncRouteFromHash()
}

async function saveBeforeNavigation(galleryId: number | null, request: number, previousRoute?: string): Promise<boolean> {
	if (!selectedGallery.value || selectedGallery.value.id === galleryId || !galleryEditor.value) return true
	const saved = await galleryEditor.value.flushSave()
	if (!saved && request === routeRequest && previousRoute) {
		history.replaceState(null, '', previousRoute)
		notify('error', t('proofing_gallery', 'Your last change could not be saved, so you stayed on this gallery. Check your connection and try again.')).catch(() => {})
	}
	return saved
}

function syncRouteFromHistory() {
	// Hash navigation emits popstate before the browser finishes updating history.
	queueMicrotask(() => { syncRouteFromHash().catch(() => {}) })
}

function requestedGalleryRoute(): { galleryId: number | null; route: string } {
	const match = window.location.hash.match(/^#gallery\/(\d+)(?:\/([^/]+))?/)
	if (!match) return { galleryId: null, route: window.location.hash }
	const galleryId = Number(match[1])
	const workspace = normalizeGalleryWorkspace(match[2])
	const { area, linkId } = galleryTaskFromHash(window.location.hash, workspace)
	return { galleryId, route: galleryWorkspacePath(galleryId, workspace, area, linkId) }
}

function showDashboard(route: string) {
	// Client results and edits change list rows and the attention count while a gallery is open.
	const refreshList = selectedGallery.value !== null && !helpRoutes.has(route) && archived.value === (route === '#archive')
	selectedGallery.value = null
	helpOpen.value = helpRoutes.has(route)
	if (helpOpen.value) helpDocument.value = helpDocumentFor(route) ?? 'user'
	archived.value = route === '#archive'
	if (route === '#attention') statusFilter.value = 'attention'
	immersiveWorkspace.value = false
	if (refreshList) void load()
}

// Returning to the tab refreshes a dashboard that may have changed meanwhile.
let hiddenAt = 0
function onVisibilityChange() {
	if (document.visibilityState === 'hidden') { hiddenAt = Date.now(); return }
	if (hiddenAt && Date.now() - hiddenAt > 30_000 && selectedGallery.value === null && !helpOpen.value) void load()
	hiddenAt = 0
}

async function syncRouteFromHash() {
	const { galleryId, route } = requestedGalleryRoute()
	if (galleryId !== null && window.location.hash !== route) history.replaceState(null, '', route)
	if (pendingRoute === route) return
	const request = ++routeRequest
	pendingRoute = route
	const previousRoute = galleryEditor.value?.currentRoute()
	try {
		if (!await saveBeforeNavigation(galleryId, request, previousRoute)) return
		if (request !== routeRequest) return
		if (galleryId === null) {
			showDashboard(route)
			return
		}
		helpOpen.value = false
		if (selectedGallery.value?.id === galleryId) return
		const gallery = await fetchGallery(galleryId)
		if (request === routeRequest && window.location.hash === route) selectedGallery.value = gallery
	} catch {
		if (request !== routeRequest) return
		history.replaceState(null, '', previousRoute ?? `${window.location.pathname}${window.location.search}`)
		notify('error', t('proofing_gallery', 'Gallery details could not be loaded.')).catch(() => {})
	} finally {
		if (request === routeRequest) pendingRoute = null
	}
}

async function openShare(gallery: GalleryListItem, cover = false) {
	try {
		const target = cover ? coverGallery : shareGallery
		target.value = await fetchGallery(gallery.id)
	} catch {
		notify('error', t('proofing_gallery', 'Gallery details could not be loaded.')).catch(() => {})
	}
}

// Notifications, emails and defaults live in the personal settings Nextcloud lists under its additional section.

const { highlightRelease, checkReleaseHighlights, closeReleaseHighlights } = useReleaseHighlights({
	openNews: () => { window.location.hash = 'whats-new'; void syncRouteFromHash() },
	notifyError: message => { notify('error', message).catch(() => {}) },
})

function afterFirstPage() {
	refreshAttentionTotal()
	const filtered = archived.value || search.value !== '' || kindFilter.value !== 'all' || sourceFilter.value !== 'all' || statusFilter.value !== 'all'
	void checkReleaseHighlights(filtered || galleryTotal.value > 0)
}

function showHelp() {
	window.location.hash = 'help'
	void syncRouteFromHash()
	if (mobileViewport.value) emit('toggle-navigation', { open: false })
}

function updateSelected(gallery: Gallery) {
	if (selectedGallery.value?.id === gallery.id) selectedGallery.value = gallery
	if (shareGallery.value?.id === gallery.id) {
		shareGallery.value = gallery
	}
	const index = galleries.value.findIndex(item => item.id === gallery.id)
	if (index !== -1) {
		galleries.value[index] = toGalleryListItem(gallery)
	}
}

// Back follows the open gallery: an archived one returns to the archive, any other to the list it belongs in.
const backTarget = computed(() => selectedGallery.value?.status === 'archived' ? 'archive' : statusFilter.value === 'attention' ? 'attention' : '')
function closeSettings() {
	window.location.hash = backTarget.value
	void syncRouteFromHash()
}

function updateRestoredGallery(gallery: Gallery) {
	updateSelected(gallery)
	if (archived.value) archived.value = false
	else void load()
}

async function notifyUndo(message: string, onUndo: () => void) {
	const dialogs = await import('@nextcloud/dialogs')
	dialogs.showUndo(message, onUndo)
}

/**
 * Archiving is reversible, so it acts at once and offers undo instead of asking first.
 *
 * @param ids Galleries that were just archived
 */
async function undoArchive(ids: number[]) {
	const results = await Promise.allSettled(ids.map(id => restoreGallery(id)))
	const failed = results.filter(result => result.status === 'rejected').length
	if (failed > 0) notify('error', n('proofing_gallery', '%n gallery could not be restored.', '%n galleries could not be restored.', failed)).catch(() => {})
	else notify('success', t('proofing_gallery', 'Archiving undone.')).catch(() => {})
	if (!archived.value) void load()
}

async function archive(gallery: GalleryListItem) {
	try {
		await archiveGallery(gallery.id)
		galleries.value = galleries.value.filter(item => item.id !== gallery.id)
		notifyUndo(t('proofing_gallery', '“{title}” archived. Its client links are paused until you restore it.', { title: gallery.title }), () => { void undoArchive([gallery.id]) }).catch(() => {})
	} catch {
		notify('error', t('proofing_gallery', 'The gallery could not be archived.')).catch(() => {})
	}
}

async function archiveOpenGallery() {
	const gallery = selectedGallery.value
	if (!gallery) return
	await archive(toGalleryListItem(gallery))
	closeSettings()
}

const selectedIds = ref<number[]>([])
const bulkBusy = ref(false)

function toggleSelected(gallery: GalleryListItem, selected: boolean) {
	selectedIds.value = selected
		? [...new Set([...selectedIds.value, gallery.id])]
		: selectedIds.value.filter(id => id !== gallery.id)
}

function selectAllShown() {
	selectedIds.value = visibleGalleries.value.filter(gallery => gallery.permissions.canArchive).map(gallery => gallery.id)
}

async function bulkArchiveOrRestore() {
	const ids = [...selectedIds.value]
	if (ids.length === 0) return
	const restoring = archived.value
	bulkBusy.value = true
	const results = await Promise.allSettled(ids.map(id => restoring ? restoreGallery(id) : archiveGallery(id)))
	bulkBusy.value = false
	const done = ids.filter((_, index) => results[index].status === 'fulfilled')
	galleries.value = galleries.value.filter(item => !done.includes(item.id))
	selectedIds.value = ids.filter(id => !done.includes(id))
	const failed = ids.length - done.length
	if (failed > 0) notify('error', n('proofing_gallery', '%n gallery could not be changed.', '%n galleries could not be changed.', failed)).catch(() => {})
	else if (restoring) notify('success', n('proofing_gallery', '%n gallery restored.', '%n galleries restored.', done.length)).catch(() => {})
	else {
		notifyUndo(n('proofing_gallery', '%n gallery archived. Its client links are paused until you restore it.', '%n galleries archived. Their client links are paused until you restore them.', done.length), () => { void undoArchive(done) }).catch(() => {})
	}
}

const { deleting, ownedSelection, onDeletionClosed, cancelDeletion } = useArchiveDeletion(galleries, selectedIds, notify)

function onOpenGalleryDeleted() {
	closeSettings()
	void load()
}

async function restore(gallery: GalleryListItem) {
	try {
		await restoreGallery(gallery.id)
		galleries.value = galleries.value.filter(item => item.id !== gallery.id)
		notify('success', t('proofing_gallery', 'Gallery restored.')).catch(() => {})
	} catch {
		notify('error', t('proofing_gallery', 'The gallery could not be restored.')).catch(() => {})
	}
}

watch(archived, () => { selectedIds.value = []; load() })
// A bulk action only ever touches galleries the list shows: filters, search and the
// attention view drop selected galleries they hide.
watch(galleries, list => {
	const shown = new Set(list.map(gallery => gallery.id))
	if (selectedIds.value.some(id => !shown.has(id))) selectedIds.value = selectedIds.value.filter(id => shown.has(id))
})
watch(search, () => {
	clearTimeout(searchTimer)
	searchTimer = setTimeout(load, 250)
})
watch([kindFilter, sourceFilter, statusFilter, gallerySort], () => load())
watch(statusFilter, status => { if (status !== 'attention' && window.location.hash === '#attention') history.replaceState(null, '', window.location.pathname + window.location.search) })
onMounted(() => {
	load()
	window.addEventListener('hashchange', syncRouteFromHistory)
	window.addEventListener('popstate', syncRouteFromHistory)
	document.addEventListener('visibilitychange', onVisibilityChange)
	mobileViewportQuery.addEventListener('change', onMobileViewportChange)
})
onBeforeUnmount(() => {
	clearTimeout(searchTimer)
	galleryRequests.dispose()
	routeRequest++
	window.removeEventListener('hashchange', syncRouteFromHistory)
	window.removeEventListener('popstate', syncRouteFromHistory)
	document.removeEventListener('visibilitychange', onVisibilityChange)
	mobileViewportQuery.removeEventListener('change', onMobileViewportChange)
})

function onMobileViewportChange(event: MediaQueryListEvent) {
	mobileViewport.value = event.matches
	if (!event.matches) mobileFiltersOpen.value = false
}
</script>

<template>
	<NcContent app-name="proofing_gallery" :class="{ 'app-content--immersive': immersiveWorkspace }">
		<NcAppNavigation v-if="!immersiveWorkspace" :aria-label="t('proofing_gallery', 'Gallery navigation')">
			<template #list>
				<li class="studio-brand">
					<div><strong>{{ t('proofing_gallery', 'Proofing Gallery') }}</strong></div>
				</li>
				<li class="gallery-nav__entry">
					<button
						class="gallery-nav__item"
						:class="{ 'gallery-nav__item--active': !archived && !helpOpen && statusFilter !== 'attention' }"
						type="button"
						@click="showArchive(false)">
						<ImageMultipleOutlineIcon aria-hidden="true" :size="20" /><span>{{ t('proofing_gallery', 'Galleries') }}</span>
					</button>
				</li>
				<li class="gallery-nav__entry">
					<button
						class="gallery-nav__item"
						:class="{ 'gallery-nav__item--active': !archived && !helpOpen && statusFilter === 'attention' }"
						type="button"
						@click="showAttention">
						<AlertCircleOutlineIcon aria-hidden="true" :size="20" /><span>{{ t('proofing_gallery', 'Needs attention') }}</span>
						<span v-if="attentionTotal" class="gallery-nav__count" :aria-label="n('proofing_gallery', '%n gallery needs attention', '%n galleries need attention', attentionTotal)">{{ attentionTotal }}</span>
					</button>
				</li>
				<li class="gallery-nav__entry">
					<button
						class="gallery-nav__item"
						:class="{ 'gallery-nav__item--active': archived && !helpOpen }"
						type="button"
						@click="showArchive(true)">
						<ArchiveOutlineIcon aria-hidden="true" :size="20" /><span>{{ t('proofing_gallery', 'Gallery archive') }}</span>
					</button>
				</li>
				<li class="gallery-nav__entry gallery-nav__entry--help">
					<button
						class="gallery-nav__item"
						:class="{ 'gallery-nav__item--active': helpOpen }"
						type="button"
						@click="showHelp">
						<HelpCircleOutlineIcon aria-hidden="true" :size="20" /><span>{{ t('proofing_gallery', 'Help') }}</span>
					</button>
				</li>
			</template>
			<template #footer>
				<ul class="gallery-nav__footer">
					<li class="gallery-nav__entry">
						<StudioSettingsLink />
					</li>
				</ul>
			</template>
		</NcAppNavigation>

		<NcAppContent>
			<HelpView v-if="helpOpen" :document="helpDocument" />
			<GallerySettings
				v-else-if="selectedGallery"
				:key="selectedGallery.id"
				ref="galleryEditor"
				:gallery="selectedGallery"
				:back-label="{ archive: t('proofing_gallery', 'Gallery archive'), attention: t('proofing_gallery', 'Needs attention'), '': t('proofing_gallery', 'All galleries') }[backTarget]"
				@back="closeSettings"
				@workspace-mode="immersiveWorkspace = $event"
				@updated="updateSelected"
				@restored="updateRestoredGallery"
				@archive="archiveOpenGallery"
				@deleted="onOpenGalleryDeleted" />
			<section v-else class="gallery-page" aria-labelledby="gallery-page-title">
				<header class="gallery-page__header">
					<div class="gallery-page__title">
						<h1 id="gallery-page-title">
							{{ archived ? t('proofing_gallery', 'Gallery archive') : statusFilter === 'attention' ? t('proofing_gallery', 'Needs attention') : t('proofing_gallery', 'Galleries') }}
						</h1><p>{{ archived ? t('proofing_gallery', 'Completed work kept safely out of the active studio.') : statusFilter === 'attention' ? t('proofing_gallery', 'Client results to review, missed deadlines and links that expire this week.') : t('proofing_gallery', 'Prepare, review and deliver every client gallery from one workspace.') }}</p>
					</div>
					<div class="gallery-page__actions">
						<div class="view-switch" :aria-label="t('proofing_gallery', 'Gallery view')">
							<button type="button"
								:aria-pressed="dashboardView === 'grid'"
								:aria-label="t('proofing_gallery', 'Grid')"
								@click="dashboardView = 'grid'">
								<span class="view-switch__grid" aria-hidden="true"><i /><i /><i /><i /></span>
							</button>
							<button type="button"
								:aria-pressed="dashboardView === 'list'"
								:aria-label="t('proofing_gallery', 'List')"
								@click="dashboardView = 'list'">
								<span class="view-switch__list" aria-hidden="true"><i /><i /><i /></span>
							</button>
						</div>
						<NcButton v-if="!archived" variant="primary" @click="showCreate = true">
							{{ t('proofing_gallery', 'New gallery') }}
						</NcButton>
					</div>
				</header>

				<div class="gallery-toolbar">
					<NcTextField
						v-model="search"
						type="search"
						:label="t('proofing_gallery', 'Search galleries')" />
					<OwnerSortControl v-model="gallerySort"
						:label="t('proofing_gallery', 'Sort galleries')"
						:options="[{ value: 'updated', label: t('proofing_gallery', 'Last changed') }, { value: 'created', label: t('proofing_gallery', 'Newest') }, { value: 'title', label: t('proofing_gallery', 'Title') }]" />
					<button class="gallery-toolbar__filter-button"
						type="button"
						:aria-expanded="mobileFiltersOpen"
						@click="mobileFiltersOpen = !mobileFiltersOpen">
						{{ t('proofing_gallery', 'Filter') }}<span v-if="activeFilterCount">{{ activeFilterCount }}</span>
					</button>
					<button v-if="mobileFiltersOpen"
						class="gallery-toolbar__backdrop"
						type="button"
						:aria-label="t('proofing_gallery', 'Close')"
						@click="mobileFiltersOpen = false" />
					<div class="gallery-toolbar__filters"
						:class="{ 'gallery-toolbar__filters--open': mobileFiltersOpen }"
						:aria-hidden="mobileViewport && !mobileFiltersOpen ? 'true' : undefined"
						:inert="mobileViewport && !mobileFiltersOpen">
						<label>
							<span>{{ t('proofing_gallery', 'Purpose') }}</span>
							<select v-model="kindFilter">
								<option value="all">{{ t('proofing_gallery', 'All') }}</option>
								<option v-for="(label, kind) in galleryKindLabels" :key="kind" :value="kind">
									{{ label }}
								</option>
							</select>
						</label>
						<label>
							<span>{{ t('proofing_gallery', 'Photos from') }}</span>
							<select v-model="sourceFilter">
								<option value="all">{{ t('proofing_gallery', 'All') }}</option>
								<option value="folder">{{ t('proofing_gallery', 'A folder') }}</option>
								<option value="collection">{{ t('proofing_gallery', 'A collection') }}</option>
							</select>
						</label>
						<label v-if="!archived">
							<span>{{ t('proofing_gallery', 'Status') }}</span>
							<select v-model="statusFilter">
								<option value="all">{{ t('proofing_gallery', 'All') }}</option>
								<!-- The same words as the status chips on the cards. -->
								<option v-for="phase in listPhases" :key="phase" :value="phase">{{ galleryPhaseLabel(phase) }}</option>
								<option value="attention">{{ t('proofing_gallery', 'Needs attention') }}</option>
							</select>
						</label>

						<!-- The count waits for the answer; a spinner next to "0 galleries" reads as an empty studio. -->
						<p>{{ loading ? t('proofing_gallery', 'Loading…') : n('proofing_gallery', '%n gallery', '%n galleries', galleryTotal) }}</p>
						<button v-if="activeFilterCount"
							class="gallery-toolbar__reset"
							type="button"
							@click="resetFilters">
							{{ t('proofing_gallery', 'Reset') }}
						</button>
					</div>
				</div>

				<div v-if="loading" class="gallery-loading">
					<NcLoadingIcon :size="32" />
					<span>{{ t('proofing_gallery', 'Loading galleries…') }}</span>
				</div>

				<NcEmptyContent
					v-else-if="loadFailed"
					class="gallery-page__load-error"
					:name="t('proofing_gallery', 'Galleries could not be loaded')"
					:description="t('proofing_gallery', 'Your galleries are safe. The server did not answer as expected; try again in a moment or ask your administrator to check the Nextcloud log.')">
					<template #action>
						<NcButton variant="primary" @click="load()">
							{{ t('proofing_gallery', 'Try again') }}
						</NcButton>
					</template>
				</NcEmptyContent>

				<template v-else-if="visibleGalleries.length > 0">
					<section v-for="group in listGroups"
						:key="group.task"
						class="gallery-group"
						:aria-labelledby="group.label ? `gallery-group-${group.task}` : undefined">
						<div v-if="group.label" class="gallery-group__head">
							<h2 :id="`gallery-group-${group.task}`" class="gallery-group__title">
								{{ group.label }} <span>{{ group.items.length }}</span>
							</h2>
							<!-- The same task across several galleries is handled at once through the bulk bar. -->
							<NcButton v-if="group.items.length > 1" variant="tertiary" @click="selectedIds = [...new Set([...selectedIds, ...group.items.map(item => item.id)])]">
								{{ t('proofing_gallery', 'Select all {count}', { count: group.items.length }) }}
							</NcButton>
						</div>
						<GalleryList
							:galleries="group.items"
							:archived="archived"
							:view="group.task === 'source' && group.items.length > 2 ? 'list' : dashboardView"
							:selected="selectedIds"
							:sort="gallerySort"
							@select="selectGallery"
							@task="openGalleryTask"
							@share="openShare"
							@cover="openShare($event, true)"
							@duplicated="created($event, t('proofing_gallery', 'Gallery duplicated. The copy is a draft.'))"
							@archive="archive"
							@restore="restore"
							@delete="deleting = [$event]"
							@cancel-deletion="cancelDeletion"
							@open="(gallery, workspace) => selectGallery(gallery, workspace)"
							@toggle-select="toggleSelected"
							@copy-link="copyLink" />
					</section>

					<GalleryBulkBar v-if="selectedIds.length"
						:count="selectedIds.length"
						:archived="archived"
						:can-delete="ownedSelection.length > 0"
						:busy="bulkBusy"
						@select-all="selectAllShown"
						@clear="selectedIds = []"
						@delete="deleting = ownedSelection"
						@archive-or-restore="bulkArchiveOrRestore" />

					<div class="gallery-page__pagination" aria-live="polite">
						<span>{{ t('proofing_gallery', '{shown} of {total} galleries', { shown: visibleGalleries.length, total: galleryTotal }) }}</span>
						<NcButton v-if="nextCursor" :disabled="loadingMore" @click="loadMore">
							<NcLoadingIcon v-if="loadingMore" :size="18" />
							{{ loadingMore ? t('proofing_gallery', 'Loading…') : t('proofing_gallery', 'Load more galleries') }}
						</NcButton>
					</div>
				</template>

				<NcEmptyContent
					v-else-if="statusFilter === 'attention' && !search && activeFilterCount === 1"
					:name="t('proofing_gallery', 'All caught up')"
					:description="t('proofing_gallery', 'No client results, missed deadlines or expiring links are waiting for you.')" />

				<NcEmptyContent
					v-else-if="search || activeFilterCount"
					:name="t('proofing_gallery', 'No matching galleries')"
					:description="search ? t('proofing_gallery', 'Try another title.') : t('proofing_gallery', 'No gallery matches the selected filters.')">
					<template #action>
						<NcButton @click="search = ''; resetFilters()">
							{{ activeFilterCount && search ? t('proofing_gallery', 'Clear search and filters') : search ? t('proofing_gallery', 'Clear search') : t('proofing_gallery', 'Reset filters') }}
						</NcButton>
					</template>
				</NcEmptyContent>

				<NcEmptyContent
					v-else
					:name="archived ? t('proofing_gallery', 'The archive is empty') : t('proofing_gallery', 'No galleries yet')"
					:description="archived ? t('proofing_gallery', 'Archived galleries appear here.') : t('proofing_gallery', 'Turn an existing Nextcloud folder into a polished client gallery.')">
					<template v-if="!archived" #action>
						<NcButton variant="primary" @click="showCreate = true">
							{{ t('proofing_gallery', 'Create your first gallery') }}
						</NcButton>
					</template>
				</NcEmptyContent>
			</section>
		</NcAppContent>

		<CreateGalleryModal
			:show="showCreate"
			@close="showCreate = false"
			@created="created" />
		<GalleryCoverDialog v-if="coverGallery"
			:gallery="coverGallery"
			@close="coverGallery = null"
			@updated="updateSelected" />

		<SharingModal
			v-if="shareGallery"
			:show="true"
			:gallery="shareGallery"
			@close="shareGallery = null"
			@updated="updateSelected" />

		<ReleaseHighlightsDialog
			v-if="highlightRelease && !showCreate && !shareGallery && !coverGallery"
			:release="highlightRelease.release"
			@close="closeReleaseHighlights" />

		<GalleryArchiveDeletion
			v-if="deleting.length"
			:galleries="deleting"
			@close="onDeletionClosed" />
	</NcContent>
</template>

<style scoped src="./styles/ownerDashboard.css"></style>
