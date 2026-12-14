import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import type { MediaItem } from '../publicTypes.ts'
import { usePublicCommentReview } from './usePublicCommentReview.ts'

function harness() {
	const request = vi.fn(async (path: string) => { expect(path).toContain('collaboration/'); return new Response(JSON.stringify({ items: { 10: { count: 1, hasUnread: true } } })) })
	const items = ref<MediaItem[]>([{ id: 10 } as MediaItem])
	const wrapper = mount(defineComponent({ setup() {
		usePublicCommentReview({ items, nonce: ref('viewer'), enabled: () => true, request })
		return () => null
	} }))
	return { request, wrapper }
}

describe('public comment receipt transport', () => {
	it('does not acknowledge comments just because collaboration data was fetched', async () => {
		const { request, wrapper } = harness()
		await flushPromises()
		expect(request.mock.calls.every(([url]) => String(url).includes('comment-badges'))).toBe(true)
		wrapper.unmount()
	})
})
