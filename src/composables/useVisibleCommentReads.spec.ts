import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, h, provide, ref } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { commentReadHandler, commentReadIdentity, useVisibleCommentReads } from './useVisibleCommentReads.ts'

let intersect: (entries: Partial<IntersectionObserverEntry>[]) => void
const observe = vi.fn(), disconnect = vi.fn()
beforeEach(() => {
	vi.useFakeTimers(); observe.mockClear(); disconnect.mockClear()
	vi.stubGlobal('IntersectionObserver', class {
		constructor(callback: typeof intersect) {
			intersect = entries => callback(entries.map(entry => ({
				intersectionRect: { width: 20, height: 20 } as DOMRectReadOnly,
				...entry,
			})))
		}

		observe = observe
		unobserve = vi.fn()
		disconnect = disconnect
	})
})

describe('failed visible read recovery', () => {
	it('never starts an automatic retry loop after a failed receipt', async () => {
		const { row, active, acknowledge, wrapper } = setup()
		acknowledge.mockResolvedValueOnce(false)
		active.value = true; await flushPromises()
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(1000)
		expect(acknowledge).toHaveBeenCalledOnce()
		await vi.advanceTimersByTimeAsync(600_000)
		expect(acknowledge).toHaveBeenCalledOnce()
		expect(acknowledge).toHaveBeenCalledOnce()
		intersect([{ target: row, isIntersecting: false }])
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(1000)
		expect(acknowledge).toHaveBeenCalledTimes(2)
		wrapper.unmount()
	})

	it('cancels an error retry offscreen and retries after the message is shown again', async () => {
		const { row, active, acknowledge, wrapper } = setup()
		acknowledge.mockRejectedValueOnce(new Error('Temporary outage'))
		active.value = true; await flushPromises()
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(1000)
		intersect([{ target: row, isIntersecting: false }])
		await vi.advanceTimersByTimeAsync(10_000)
		expect(acknowledge).toHaveBeenCalledOnce()
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(1000)
		expect(acknowledge).toHaveBeenCalledTimes(2)
		wrapper.unmount()
	})
})
afterEach(() => { vi.useRealTimers(); vi.unstubAllGlobals(); document.body.innerHTML = '' })

function setup() {
	const root = document.createElement('div')
	root.innerHTML = '<div data-comment-file-id="10" data-comment-read-id="1"></div>'
	document.body.append(root)
	const active = ref(false), identity = ref('first-viewer'), acknowledge = vi.fn(async () => true)
	const Child = defineComponent({ setup() { useVisibleCommentReads(ref(root), () => active.value); return () => null } })
	const wrapper = mount(defineComponent({ setup() { provide(commentReadHandler, acknowledge); provide(commentReadIdentity, () => identity.value); return () => h(Child) } }))
	return { root, row: root.firstElementChild!, active, identity, acknowledge, wrapper }
}

describe('visible conversation read receipts', () => {
	it('batches visible messages after one second, including a new arrival in an open conversation', async () => {
		const { root, row, active, acknowledge, wrapper } = setup()
		active.value = true; await flushPromises()
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(999)
		expect(acknowledge).not.toHaveBeenCalled()
		await vi.advanceTimersByTimeAsync(1)
		expect(acknowledge).toHaveBeenCalledExactlyOnceWith(10, [1])
		const next = document.createElement('div')
		next.dataset.commentFileId = '10'; next.dataset.commentReadId = '2'; root.append(next)
		await flushPromises()
		expect(observe).toHaveBeenCalledWith(next)
		intersect([{ target: next, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(1000)
		expect(acknowledge).toHaveBeenLastCalledWith(10, [2])
		wrapper.unmount()
	})

	it('cancels a read when the message scrolls away or the conversation closes', async () => {
		const { row, active, acknowledge, wrapper } = setup()
		active.value = true; await flushPromises()
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(500)
		intersect([{ target: row, isIntersecting: false }])
		await vi.advanceTimersByTimeAsync(1000)
		expect(acknowledge).not.toHaveBeenCalled()
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(500)
		active.value = false; await flushPromises()
		await vi.advanceTimersByTimeAsync(1000)
		expect(acknowledge).not.toHaveBeenCalled()
		expect(disconnect).toHaveBeenCalled()
		wrapper.unmount()
	})

	it('requires a fresh second after returning from a hidden tab', async () => {
		const { row, active, acknowledge, wrapper } = setup()
		const hidden = vi.spyOn(document, 'hidden', 'get').mockReturnValue(false)
		active.value = true; await flushPromises()
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(500)
		hidden.mockReturnValue(true); document.dispatchEvent(new Event('visibilitychange'))
		await vi.advanceTimersByTimeAsync(2000)
		expect(acknowledge).not.toHaveBeenCalled()
		hidden.mockReturnValue(false); document.dispatchEvent(new Event('visibilitychange'))
		intersect([{ target: row, isIntersecting: true }])
		await vi.advanceTimersByTimeAsync(1000)
		expect(acknowledge).toHaveBeenCalledExactlyOnceWith(10, [1])
		wrapper.unmount(); hidden.mockRestore()
	})
})

it('starts a new visible dwell when the viewer identity changes in an open conversation', async () => {
	const { row, active, identity, acknowledge, wrapper } = setup()
	active.value = true; await flushPromises()
	intersect([{ target: row, isIntersecting: true }])
	await vi.advanceTimersByTimeAsync(1000)
	expect(acknowledge).toHaveBeenCalledOnce()
	identity.value = 'second-viewer'; await flushPromises()
	intersect([{ target: row, isIntersecting: true }])
	await vi.advanceTimersByTimeAsync(999)
	expect(acknowledge).toHaveBeenCalledOnce()
	await vi.advanceTimersByTimeAsync(1)
	expect(acknowledge).toHaveBeenCalledTimes(2)
	wrapper.unmount()
})

it('does not acknowledge a clipped message with zero visible area', async () => {
	const { row, active, acknowledge, wrapper } = setup()
	active.value = true; await flushPromises()
	for (const area of [{ width: 0, height: 20 }, { width: 20, height: 0 }]) {
		intersect([{ target: row, isIntersecting: true, intersectionRect: area as DOMRectReadOnly }])
		await vi.advanceTimersByTimeAsync(1000)
		expect(acknowledge).not.toHaveBeenCalled()
	}
	intersect([{ target: row, isIntersecting: true }])
	await vi.advanceTimersByTimeAsync(999)
	expect(acknowledge).not.toHaveBeenCalled()
	await vi.advanceTimersByTimeAsync(1)
	expect(acknowledge).toHaveBeenCalledExactlyOnceWith(10, [1])
	wrapper.unmount()
})
