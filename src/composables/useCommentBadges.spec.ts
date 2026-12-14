import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, ref } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useCommentBadges } from './useCommentBadges.ts'

afterEach(() => { vi.useRealTimers() })

describe('comment update delivery', () => {
	it('never polls badges and refreshes when the page becomes visible', async () => {
		vi.useFakeTimers()
		const fetch = vi.fn(async () => ({}))
		const wrapper = mount(defineComponent({ setup() {
			useCommentBadges({ items: ref([{ id: 10 }]), enabled: () => true, identity: () => 'alice', fetch, acknowledge: async () => true })
			return () => null
		} }))
		await flushPromises()
		await vi.advanceTimersByTimeAsync(600_000)
		expect(fetch).toHaveBeenCalledOnce()
		document.dispatchEvent(new Event('visibilitychange'))
		await flushPromises()
		expect(fetch).toHaveBeenCalledTimes(2)
		wrapper.unmount()
		document.dispatchEvent(new Event('visibilitychange'))
		await flushPromises()
		expect(fetch).toHaveBeenCalledTimes(2)
	})

	it('makes no badge requests when collaboration comments are disabled', async () => {
		const fetch = vi.fn(async () => ({}))
		const wrapper = mount(defineComponent({ setup() {
			useCommentBadges({ items: ref([{ id: 10 }]), enabled: () => false, identity: () => 'alice', fetch, acknowledge: async () => true })
			return () => null
		} }))
		await flushPromises()
		expect(fetch).not.toHaveBeenCalled()
		wrapper.unmount()
	})
})

describe('personal comment summaries', () => {
	it('stops fetching old thumbnail batches after navigation', async () => {
		const items = ref(Array.from({ length: 201 }, (_, i) => ({ id: i + 1 })))
		let finish!: (value: object) => void
		const fetch = vi.fn().mockImplementationOnce(() => new Promise(resolve => { finish = resolve })).mockResolvedValue({})
		const wrapper = mount(defineComponent({ setup() {
			useCommentBadges({ items, enabled: () => true, identity: () => 'alice', fetch, acknowledge: async () => true })
			return () => null
		} }))
		items.value = [{ id: 900 }]
		await flushPromises()
		finish({})
		await flushPromises()
		expect(fetch.mock.calls.map(([ids]) => ids)).toEqual([Array.from({ length: 200 }, (_, i) => i + 1), [900]])
		wrapper.unmount()
	})

	it('keeps known badges for overlapping thumbnails while the next window loads', async () => {
		const items = ref([{ id: 10 }, { id: 11 }])
		const known = { count: 3, hasUnread: true }
		let finish!: (value: object) => void
		const fetch = vi.fn().mockResolvedValueOnce({ 10: known, 11: known }).mockImplementationOnce(() => new Promise(resolve => { finish = resolve }))
		let review!: ReturnType<typeof useCommentBadges>
		const wrapper = mount(defineComponent({ setup() {
			review = useCommentBadges({ items, enabled: () => true, identity: () => 'alice', fetch, acknowledge: async () => true })
			return () => null
		} }))
		await flushPromises()
		items.value = [{ id: 11 }, { id: 12 }]
		await flushPromises()
		expect(review.badges.value).toEqual({ 11: known })
		finish({ 11: known, 12: { count: 0, hasUnread: false } })
		await flushPromises()
		wrapper.unmount()
	})

	it('batches thumbnails and acknowledges only the opening snapshot', async () => {
		const fetch = vi.fn(async (ids: number[]) => Object.fromEntries(ids.map(id => [id, { count: 2, hasUnread: true }])))
		const acknowledge = vi.fn(async () => true)
		let review!: ReturnType<typeof useCommentBadges>
		const wrapper = mount(defineComponent({ setup() {
			review = useCommentBadges({ items: ref(Array.from({ length: 201 }, (_, i) => ({ id: i + 1 }))), enabled: () => true, identity: () => 'alice', fetch, acknowledge })
			return () => null
		} }))
		await flushPromises()
		expect(fetch.mock.calls.map(([ids]) => ids.length)).toEqual([200, 1])
		await review.markCommentsRead(10, [41, 42])
		expect(acknowledge).toHaveBeenCalledExactlyOnceWith(10, [41, 42])
		// A later comment is still unread in the authoritative refresh.
		expect(review.badges.value[10]?.hasUnread).toBe(true)
		wrapper.unmount()
	})

	it('retains unread badges on acknowledgement failure and discards stale identity responses', async () => {
		const identity = ref('alice')
		let finish!: (value: Record<number, { count: number; hasUnread: boolean }>) => void
		const fetch = vi.fn().mockResolvedValueOnce({ 10: { count: 1, hasUnread: true } }).mockImplementationOnce(() => new Promise(resolve => { finish = resolve })).mockResolvedValue({ 10: { count: 1, hasUnread: false } })
		let review!: ReturnType<typeof useCommentBadges>
		const wrapper = mount(defineComponent({ setup() {
			review = useCommentBadges({ items: ref([{ id: 10 }]), enabled: () => true, identity: () => identity.value, fetch, acknowledge: async () => false })
			return () => null
		} }))
		await flushPromises()
		expect(await review.markCommentsRead(10, [1])).toBe(false)
		expect(review.badges.value[10]?.hasUnread).toBe(true)
		const pending = review.refreshBadges()
		identity.value = 'bob'
		await flushPromises()
		expect(review.badges.value).toEqual({})
		finish({ 10: { count: 99, hasUnread: true } })
		await pending
		await flushPromises()
		expect(review.badges.value[10]).toEqual({ count: 1, hasUnread: false })
		wrapper.unmount()
	})
})
