import { defineComponent, nextTick, ref } from 'vue'
import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createDefaultGallerySettings } from '../domain/gallerySettings.ts'
import type { CollaborationState, MediaItem } from '../publicTypes.ts'
import { collaborationHydrationQuery, usePublicCollaborationState } from './usePublicCollaborationState.ts'

function state(overrides: Partial<CollaborationState> = {}): CollaborationState {
	return { policy: { enabled: true, visibility: 'collaborative', colorLabels: [], requiresSession: false }, guest: null, likes: {}, colors: {}, colorStates: {}, comments: [], selections: [], ratings: [], cursor: 1, ...overrides }
}
function harness(enabled = true) {
	const settings = ref(createDefaultGallerySettings())
	settings.value.mode = 'collaboration'
	const nonce = ref('old-identity')
	const mediaItems = ref<MediaItem[]>([])
	const current = ref<CollaborationState | null>(null)
	const error = ref(''), changed = vi.fn()
	const hydrated = new Set<number>()
	let runtime!: ReturnType<typeof usePublicCollaborationState>
	const wrapper = mount(defineComponent({ setup() { runtime = usePublicCollaborationState({ enabled, settings, mediaItems, nonce, state: current, hydrated, error, onCommentsChanged: changed, endpoint: path => `/${path}` }); return () => null } }))
	return { runtime, nonce, current, hydrated, error, changed, wrapper }
}
afterEach(() => { vi.unstubAllGlobals(); vi.restoreAllMocks() })

describe('collaboration hydration', () => {
	it('hydrates missing page IDs without using a global delta cursor', () => {
		const result = collaborationHydrationQuery([1, 2, 3], new Set([1]), 42)
		expect(result.requested).toEqual([2, 3])
		expect(result.replace).toEqual([2, 3])
		expect(result.query.get('cursor')).toBe('0')
		expect(collaborationHydrationQuery([1], new Set([1]), 42).query.get('cursor')).toBe('42')
	})
	it('bounds repeated reset responses instead of recursing indefinitely', async () => {
		const fetch = vi.fn(async () => new Response(JSON.stringify(state({ reset: true, events: [{ id: 2, type: 'collaboration.reset', payload: {}, createdAt: 1 }] }))))
		vi.stubGlobal('fetch', fetch)
		const { runtime, error, changed, wrapper } = harness()
		await runtime.loadCollaboration()
		expect(fetch).toHaveBeenCalledTimes(2)
		expect(error.value).not.toBe('')
		expect(changed).toHaveBeenCalledOnce()
		wrapper.unmount()
	})
	it('discards an old identity response and then hydrates the new identity', async () => {
		let resolve!: (response: Response) => void
		const fetch = vi.fn().mockImplementationOnce(() => new Promise(complete => { resolve = complete })).mockResolvedValue(new Response(JSON.stringify(state({ cursor: 2 }))))
		vi.stubGlobal('fetch', fetch)
		const { runtime, nonce, current, hydrated, wrapper } = harness()
		current.value = state({ cursor: 45 })
		hydrated.add(7)
		const loading = runtime.loadCollaboration()
		nonce.value = 'new-identity'
		await nextTick()
		expect(current.value).toBeNull()
		expect(hydrated.size).toBe(0)
		resolve(new Response(JSON.stringify(state({ cursor: 99 }))))
		await loading
		expect(current.value?.cursor).toBe(2)
		expect(String(fetch.mock.calls[1][0])).toContain('cursor=0')
		wrapper.unmount()
	})
	it('starts no network requests for a preview', async () => {
		const fetch = vi.fn()
		vi.stubGlobal('fetch', fetch)
		const { runtime, wrapper } = harness(false)
		await runtime.loadCollaboration()
		runtime.startCollaborationPolling()
		expect(fetch).not.toHaveBeenCalled()
		wrapper.unmount()
	})
})

it('invalidates badges once per new comment or reset event, never on replayed history or unrelated cycles', async () => {
	const fetch = vi.fn()
	vi.stubGlobal('fetch', fetch)
	const { runtime, changed, wrapper } = harness()
	const event = (id: number, type: string) => ({ id, type, payload: {}, createdAt: id })
	for (const [payload, calls] of [
		[state({ events: [event(1, 'comment.created')] }), 1],
		[{ unchanged: true, cursor: 1 }, 1],
		[state({ events: [event(2, 'like.changed')] }), 1],
		[state({ events: [event(3, 'comment.deleted')] }), 2],
		[state({ events: [event(1, 'comment.created')] }), 2],
		[state({ events: [event(4, 'collaboration.reset')] }), 3],
		[state({ events: [event(4, 'collaboration.reset')] }), 3],
	] as const) {
		fetch.mockResolvedValueOnce(new Response(JSON.stringify(payload)))
		await runtime.loadCollaboration()
		expect(changed).toHaveBeenCalledTimes(calls)
	}
	wrapper.unmount()
})
