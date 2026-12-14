import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, ref } from 'vue'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fetchOwnerCommentBadges, fetchOwnerImageComments, markOwnerCommentsRead, setOwnerPinResolution } from '../services/galleryApi.ts'
import type { OwnerImageComments } from '../services/galleryApi.ts'
import type { Gallery, MediaItem } from '../types.ts'
import { useOwnerCommentReview } from './useOwnerCommentReview.ts'

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({ t: (_app: string, text: string) => text }))
vi.mock('../services/galleryApi.ts', () => ({ fetchOwnerImageComments: vi.fn(), setOwnerPinResolution: vi.fn(), fetchOwnerCommentBadges: vi.fn(), markOwnerCommentsRead: vi.fn() }))

function comments(fileId = 10, resolvedAt: number | null = null): OwnerImageComments {
	return {
		policy: { enabled: true, visibility: 'private', colorLabels: [], requiresSession: false },
		guest: null, likes: {}, colors: {}, colorStates: {}, selections: [], ratings: [], cursor: 0,
		nextCursor: null,
		comments: [{ id: 1, threadId: 1, fileId, body: 'Detail', author: 'Reviewer', mine: false, createdAt: 1,
			deletedAt: null, canResolve: true, resolvedAt, annotations: [{ x: 5000, y: 5000, width: 800, height: 800 }] }],
	}
}

function fixture() {
	const gallery = ref({ id: 7, permissions: { role: 'owner' }, settings: { mode: 'collaboration', review: { comments: true } } } as Gallery)
	const image = { id: 10, mimeType: 'image/jpeg', folder: false } as MediaItem
	const second = { ...image, id: 11 }
	const items = ref([image, second])
	const changed = vi.fn()
	let review!: ReturnType<typeof useOwnerCommentReview>
	const wrapper = mount(defineComponent({ setup() { review = useOwnerCommentReview(gallery, items, changed); return () => null } }))
	return { gallery, image, second, items, changed, review, wrapper }
}

beforeEach(() => {
	vi.resetAllMocks()
	vi.mocked(fetchOwnerCommentBadges).mockResolvedValue({})
	vi.mocked(markOwnerCommentsRead).mockResolvedValue(true)
	vi.mocked(fetchOwnerImageComments).mockResolvedValue(comments())
	vi.mocked(setOwnerPinResolution).mockResolvedValue({ threadId: 1, resolvedAt: 123 })
})

describe('Studio comment lightbox lifetime', () => {
	it('loads the selected image, suppresses duplicate loads and preserves authoritative resolution', async () => {
		const { review, image, changed, wrapper } = fixture()
		await review.openImage(image)
		await review.openImage(image)
		expect(fetchOwnerImageComments).toHaveBeenCalledExactlyOnceWith(7, 10, undefined)
		vi.mocked(fetchOwnerImageComments).mockRejectedValueOnce(new Error('Subsequent read unavailable'))
		expect(await review.setThreadResolved(10, 1, true)).toBe(true)
		expect(setOwnerPinResolution).toHaveBeenCalledWith(7, 10, 1, true)
		expect(review.state.value?.comments[0]?.resolvedAt).toBe(123)
		expect(changed).toHaveBeenCalledExactlyOnceWith(10)
		expect(fetchOwnerImageComments).toHaveBeenCalledTimes(1)
		wrapper.unmount()
	})

	it('ignores an old image response after navigation and closing', async () => {
		const { review, image, second, wrapper } = fixture()
		let finish!: (value: OwnerImageComments) => void
		vi.mocked(fetchOwnerImageComments).mockReturnValueOnce(new Promise(resolve => { finish = resolve }))
		const first = review.openImage(image)
		vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce(comments(11))
		await review.openImage(second)
		finish(comments(10))
		await first
		expect(review.state.value?.comments[0]?.fileId).toBe(11)
		vi.mocked(fetchOwnerImageComments).mockReturnValueOnce(new Promise(resolve => { finish = resolve }))
		const opening = review.openImage(image)
		review.close()
		finish(comments())
		await opening
		expect(review.state.value).toBeNull()
		expect(review.activeIndex.value).toBeNull()
		wrapper.unmount()
	})

	it('closes when gallery identity, permission, or loaded images change', async () => {
		const { review, image, gallery, items, wrapper } = fixture()
		await review.openImage(image)
		gallery.value = { ...gallery.value, id: 8 }
		await flushPromises()
		expect(review.activeIndex.value).toBeNull()
		await review.openImage(image)
		items.value = []
		await flushPromises()
		expect(review.activeIndex.value).toBeNull()
		items.value = [image]
		await flushPromises()
		await review.openImage(image)
		gallery.value.permissions.role = 'viewer'
		await flushPromises()
		expect(review.activeIndex.value).toBeNull()
		wrapper.unmount()
	})

	it('keeps failures scoped to the open image and never writes outside that image', async () => {
		const { review, image, wrapper } = fixture()
		vi.mocked(fetchOwnerImageComments).mockRejectedValueOnce(new Error('unavailable'))
		await review.openImage(image)
		expect(review.error.value).toBe(true)
		expect(review.loading.value).toBe(false)
		expect(await review.setThreadResolved(11, 1, true)).toBe(false)
		expect(setOwnerPinResolution).not.toHaveBeenCalled()
		await review.retry()
		expect(review.error.value).toBe(false)
		vi.mocked(setOwnerPinResolution).mockRejectedValueOnce(new Error('denied'))
		expect(await review.setThreadResolved(10, 1, true)).toBe(false)
		expect(review.state.value?.comments[0]?.resolvedAt).toBeNull()
		wrapper.unmount()
	})

	it('rejects duplicate writes and ignores a resolution response after closing', async () => {
		const { review, image, wrapper } = fixture()
		await review.openImage(image)
		let finish!: (value: { threadId: number; resolvedAt: number | null }) => void
		vi.mocked(setOwnerPinResolution).mockReturnValueOnce(new Promise(resolve => { finish = resolve }))
		const resolving = review.setThreadResolved(10, 1, true)
		await flushPromises()
		expect(await review.setThreadResolved(10, 1, true)).toBe(false)
		review.close()
		finish({ threadId: 1, resolvedAt: 123 })
		await resolving
		expect(review.state.value).toBeNull()
		wrapper.unmount()
	})

	it.each(['viewer', 'editor'])('does not load owner comments for a %s', async role => {
		const { review, image, gallery, wrapper } = fixture()
		gallery.value.permissions.role = role as 'viewer' | 'editor'
		await review.openImage(image)
		expect(fetchOwnerImageComments).not.toHaveBeenCalled()
		wrapper.unmount()
	})

})

describe('Studio comment review availability', () => {
	it('keeps presentation, disabled comments, videos and folders outside comment review', async () => {
		const { review, image, gallery, items, wrapper } = fixture()
		gallery.value.settings.mode = 'presentation'
		await review.openImage(image)
		gallery.value.settings.mode = 'collaboration'
		gallery.value.settings.review.comments = false
		await review.openImage(image)
		gallery.value.settings.review.comments = true
		items.value = [{ ...image, mimeType: 'video/mp4' }, { ...image, id: 12, folder: true }]
		await review.openImage(items.value[0]!)
		expect(review.images.value).toEqual([])
		expect(fetchOwnerImageComments).not.toHaveBeenCalled()
		wrapper.unmount()
	})
})

describe('Studio comment history recovery', () => {
	it('keeps the selected image and history when the grid appends or reorders items', async () => {
		const { review, image, second, items, wrapper } = fixture()
		await review.openImage(image)
		const original = review.state.value
		items.value = [image, second, { ...image, id: 12 }]
		await flushPromises()
		expect(review.activeIndex.value).toBe(0)
		expect(review.state.value).toBe(original)
		items.value = [second, image]
		await flushPromises()
		expect(review.activeIndex.value).toBe(1)
		expect(review.state.value).toBe(original)
		expect(fetchOwnerImageComments).toHaveBeenCalledTimes(1)
		wrapper.unmount()
	})

	it('exposes loading and permits retry of the same image without closing', async () => {
		const { review, image, wrapper } = fixture()
		let fail!: (error: Error) => void
		vi.mocked(fetchOwnerImageComments).mockReturnValueOnce(new Promise((_resolve, reject) => { fail = reject }))
		const opening = review.openImage(image)
		expect(review.loading.value).toBe(true)
		expect(await review.setThreadResolved(10, 1, true)).toBe(false)
		fail(new Error('Unavailable'))
		await opening
		expect(review.error.value).toBe(true)
		expect(review.state.value).toBeNull()
		await review.retry()
		expect(review.loading.value).toBe(false)
		expect(review.error.value).toBe(false)
		expect(review.state.value?.comments).toHaveLength(1)
		wrapper.unmount()
	})

	it('retries a failed next page, preserves loaded history, and applies resolution to all pages', async () => {
		const { review, image, wrapper } = fixture()
		vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce({ ...comments(), nextCursor: 'next' })
		await review.openImage(image)
		vi.mocked(fetchOwnerImageComments).mockRejectedValueOnce(new Error('Unavailable'))
		await review.loadMore()
		expect(review.error.value).toBe(true)
		expect(review.state.value?.comments).toHaveLength(1)
		const reply = { ...comments().comments[0]!, id: 2, annotations: [] }
		vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce({ ...comments(), comments: [reply] })
		await review.retry()
		expect(fetchOwnerImageComments).toHaveBeenLastCalledWith(7, 10, 'next')
		expect(review.state.value?.comments.map(comment => comment.id)).toEqual([1, 2])
		expect(review.hasMore.value).toBe(false)
		expect(await review.setThreadResolved(10, 1, true)).toBe(true)
		expect(review.state.value?.comments.map(comment => comment.resolvedAt)).toEqual([123, 123])
		wrapper.unmount()
	})
})

it('loads a newly selected image while a previous image resolution is pending', async () => {
	const { review, image, second, wrapper } = fixture()
	await review.openImage(image)
	let finish!: (value: { threadId: number; resolvedAt: number | null }) => void
	vi.mocked(setOwnerPinResolution).mockReturnValueOnce(new Promise(resolve => { finish = resolve }))
	const writing = review.setThreadResolved(10, 1, true)
	vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce(comments(11))
	await review.openImage(second)
	expect(review.state.value?.comments[0]?.fileId).toBe(11)
	finish({ threadId: 1, resolvedAt: 123 })
	await writing
	expect(review.state.value?.comments[0]?.resolvedAt).toBeNull()
	wrapper.unmount()
})

it('waits for a pending write before reloading that image, without blocking other image pages', async () => {
	const { review, image, second, wrapper } = fixture()
	await review.openImage(image)
	let finish!: (value: { threadId: number; resolvedAt: number | null }) => void
	vi.mocked(setOwnerPinResolution).mockReturnValueOnce(new Promise(resolve => { finish = resolve }))
	const writing = review.setThreadResolved(10, 1, true)
	vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce({ ...comments(11), nextCursor: 'second-page' })
	await review.openImage(second)
	vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce({ ...comments(11), comments: [{ ...comments(11).comments[0]!, id: 2 }] })
	await review.loadMore()
	expect(review.state.value?.comments).toHaveLength(2)
	vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce(comments(10, 123))
	const reopening = review.openImage(image)
	await flushPromises()
	expect(review.loading.value).toBe(true)
	expect(fetchOwnerImageComments).toHaveBeenCalledTimes(3)
	finish({ threadId: 1, resolvedAt: 123 })
	await writing
	await reopening
	expect(review.state.value?.comments[0]?.resolvedAt).toBe(123)
	expect(review.loading.value).toBe(false)
	wrapper.unmount()
})

it('keeps a committed root state when the next page contains only another thread', async () => {
	const { review, image, wrapper } = fixture()
	vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce({ ...comments(), nextCursor: 'next' })
	await review.openImage(image)
	let finish!: (value: { threadId: number; resolvedAt: number | null }) => void
	vi.mocked(setOwnerPinResolution).mockReturnValueOnce(new Promise(resolve => { finish = resolve }))
	const writing = review.setThreadResolved(10, 1, true)
	vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce({ ...comments(), comments: [{ ...comments().comments[0]!, id: 2, threadId: 2 }] })
	const paging = review.loadMore()
	finish({ threadId: 1, resolvedAt: 123 })
	await writing
	await paging
	expect(review.state.value?.comments.map(comment => comment.resolvedAt)).toEqual([123, null])
	wrapper.unmount()
})

it('refreshes badge state without acknowledging fetched comments or replacing loaded history', async () => {
	vi.mocked(fetchOwnerCommentBadges).mockResolvedValue({ 10: { count: 2, hasUnread: true } })
	const { review, image, wrapper } = fixture()
	vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce({ ...comments(), nextCursor: 'next' })
	await review.openImage(image)
	vi.mocked(fetchOwnerImageComments).mockResolvedValueOnce({ ...comments(), comments: [{ ...comments().comments[0]!, id: 2 }] })
	await review.loadMore()
	await flushPromises()
	expect(review.badges.value[10]?.hasUnread).toBe(true)
	expect(markOwnerCommentsRead).not.toHaveBeenCalled()
	vi.mocked(fetchOwnerCommentBadges).mockResolvedValue({ 10: { count: 2, hasUnread: false } })
	document.dispatchEvent(new Event('visibilitychange'))
	await flushPromises()
	expect(review.badges.value[10]?.hasUnread).toBe(false)
	expect(review.state.value?.comments.map(comment => comment.id)).toEqual([1, 2])
	expect(fetchOwnerImageComments).toHaveBeenCalledTimes(2)
	wrapper.unmount()
})
