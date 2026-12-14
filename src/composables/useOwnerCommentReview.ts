import { computed, onBeforeUnmount, provide, ref, watch } from 'vue'
import type { Ref } from 'vue'
import type { CollaborationState } from '../publicTypes.ts'
import { fetchOwnerImageComments, setOwnerPinResolution } from '../services/galleryApi.ts'
import type { Gallery, MediaItem } from '../types.ts'

import { useCommentBadges } from './useCommentBadges.ts'
import { commentReadHandler, commentReadIdentity } from './useVisibleCommentReads.ts'
import { fetchOwnerCommentBadges, markOwnerCommentsRead } from '../services/galleryApi.ts'

export function useOwnerCommentReview(gallery: Ref<Gallery>, items: Ref<MediaItem[]>, resolved?: (fileId: number) => void) {
	const enabled = computed(() => gallery.value.permissions.role === 'owner' && gallery.value.settings.mode === 'collaboration'
		&& gallery.value.settings.review.comments && gallery.value.availableCapabilities?.comments?.allowed !== false)
	const { badges, refreshBadges, markCommentsRead } = useCommentBadges({
		items, enabled: () => enabled.value, identity: () => String(gallery.value.id),
		fetch: ids => fetchOwnerCommentBadges(gallery.value.id, ids),
		acknowledge: (fileId, commentIds) => markOwnerCommentsRead(gallery.value.id, fileId, commentIds),
	})
	provide(commentReadHandler, markCommentsRead)
	provide(commentReadIdentity, () => String(gallery.value.id))
	const images = computed(() => items.value.filter(item => !item.folder && item.mimeType.startsWith('image/')))
	const activeIndex = ref<number | null>(null)
	const state = ref<CollaborationState | null>(null)
	const loading = ref(false), error = ref(false), nextCursor = ref<string | null>(null)
	const hasMore = computed(() => nextCursor.value !== null)
	let revision = 0, activeFileId: number | null = null
	let resolution: { fileId: number; settled: Promise<void> } | null = null
	function close() { void refreshBadges(); revision++; activeFileId = null; activeIndex.value = null; state.value = null; loading.value = false; error.value = false; nextCursor.value = null }
	async function load(cursor?: string) {
		if (!enabled.value || activeFileId === null || loading.value) return
		const fileId = activeFileId, galleryId = gallery.value.id, request = ++revision, pendingWrite = resolution
		loading.value = true
		error.value = false
		try {
			// Revisiting the image must read after its pending write, including failed writes.
			if (pendingWrite?.fileId === fileId) await pendingWrite.settled
			if (request !== revision) return
			const next = await fetchOwnerImageComments(galleryId, fileId, cursor)
			if (request !== revision) return
			// Later pages can carry a newer resolution for a previously loaded root.
			const threads = new Map(next.comments.map(comment => [comment.threadId ?? comment.id, comment]))
			const previous = cursor
				? state.value?.comments.map(comment => {
					const thread = threads.get(comment.threadId ?? comment.id)
					return thread ? { ...comment, resolvedAt: thread.resolvedAt, canResolve: thread.canResolve } : comment
				}) ?? []
				: []
			state.value = { ...next, comments: [...new Map([...previous, ...next.comments].map(comment => [comment.id, comment])).values()] }
			nextCursor.value = next.nextCursor
		} catch {
			if (request === revision) error.value = true
		} finally { if (request === revision) loading.value = false }
	}
	async function openImage(item: MediaItem) {
		if (!enabled.value || (activeFileId === item.id && activeIndex.value !== null)) return
		const index = images.value.findIndex(image => image.id === item.id)
		if (index < 0) return
		close()
		activeIndex.value = index
		activeFileId = item.id
		await load()
	}
	async function loadMore() { if (nextCursor.value !== null) await load(nextCursor.value) }
	async function retry() { if (error.value) await load(nextCursor.value ?? undefined) }
	async function setThreadResolved(fileId: number, threadId: number, value: boolean): Promise<boolean> {
		if (!enabled.value || resolution !== null || loading.value || error.value || activeFileId !== fileId || state.value === null) return false
		let settled!: () => void
		resolution = { fileId, settled: new Promise<void>(resolve => { settled = resolve }) }
		const galleryId = gallery.value.id
		try {
			const result = await setOwnerPinResolution(galleryId, fileId, threadId, value)
			if (galleryId === gallery.value.id && fileId === activeFileId && state.value) { state.value = { ...state.value, comments: state.value.comments.map(comment => (comment.threadId ?? comment.id) === result.threadId ? { ...comment, resolvedAt: result.resolvedAt } : comment) } }
			if (galleryId === gallery.value.id) { resolved?.(fileId); void refreshBadges() }
			return true
		} catch { return false } finally { resolution = null; settled() }
	}
	watch(() => `${gallery.value.id}:${enabled.value}`, close)
	watch(images, () => {
		if (activeFileId === null) return
		const index = images.value.findIndex(item => item.id === activeFileId)
		if (index < 0) close()
		else activeIndex.value = index
	})
	onBeforeUnmount(close)
	return { enabled, badges, images, activeIndex, state, loading, error, hasMore, openImage, close, retry, loadMore, setThreadResolved }
}
