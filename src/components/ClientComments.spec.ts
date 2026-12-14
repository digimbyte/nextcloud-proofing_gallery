import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fetchOwnerComments, setOwnerPinResolution } from '../services/galleryApi.ts'
import type { OwnerComment } from '../services/galleryApi.ts'
import ClientComments from './ClientComments.vue'

vi.mock('@nextcloud/l10n', () => ({ t: (_app: string, text: string) => text, n: (_app: string, one: string) => one }))
vi.mock('../domain/dateFormat.ts', () => ({ formatDateTime: () => 'time' }))
vi.mock('../services/galleryApi.ts', () => ({ fetchOwnerComments: vi.fn(), setOwnerPinResolution: vi.fn(), ownerPreviewUrl: () => '/preview' }))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: { template: '<button><slot /></button>' } }))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => ({ default: { template: '<span />' } }))

function comment(id: number, threadId = id): OwnerComment {
	return {
		id, threadId, fileId: 7, fileName: 'detail.jpg', reply: id !== threadId,
		body: `Message ${id}`, author: 'Reviewer', createdAt: id, annotated: true,
		canResolve: true, resolvedAt: null,
	}
}
const options = { props: { galleryId: 1 } }

describe('Studio pin resolution', () => {
	beforeEach(() => vi.resetAllMocks())

	it('updates a conversation together while preserving its messages, photo and pagination', async () => {
		vi.mocked(fetchOwnerComments).mockResolvedValue({ items: [comment(2, 1), comment(1)], total: 2, nextCursor: 'older' })
		vi.mocked(setOwnerPinResolution).mockResolvedValue({ threadId: 1, resolvedAt: 123 })
		const wrapper = mount(ClientComments, options)
		await flushPromises()
		const action = wrapper.findAll('button').find(button => button.text() === 'Resolve')!
		expect(wrapper.findAll('button').filter(button => button.text() === 'Resolve')).toHaveLength(1)
		await action.trigger('click')
		await flushPromises()
		expect(setOwnerPinResolution).toHaveBeenCalledWith(1, 7, 1, true)
		expect(wrapper.text()).toContain('Restore')
		expect(wrapper.text()).toContain('Message 1')
		expect(wrapper.text()).toContain('Message 2')
		expect(wrapper.text()).toContain('detail.jpg')
		expect(wrapper.text()).toContain('Show older comments')
		wrapper.unmount()
	})

	it('restores the original root when only a reply remains visible', async () => {
		vi.mocked(fetchOwnerComments).mockResolvedValue({ items: [{ ...comment(2, 1), resolvedAt: 123 }], total: 1, nextCursor: null })
		vi.mocked(setOwnerPinResolution).mockResolvedValue({ threadId: 1, resolvedAt: null })
		const wrapper = mount(ClientComments, options)
		await flushPromises()
		await wrapper.get('button').trigger('click')
		await flushPromises()
		expect(setOwnerPinResolution).toHaveBeenCalledWith(1, 7, 1, false)
		expect(wrapper.get('button').text()).toBe('Resolve')
		expect(wrapper.text()).toContain('Message 2')
		wrapper.unmount()
	})

	it('keeps failed changes readable and hides actions when the server denies permission', async () => {
		vi.mocked(fetchOwnerComments).mockResolvedValue({ items: [comment(1)], total: 1, nextCursor: null })
		vi.mocked(setOwnerPinResolution).mockRejectedValue(new Error('denied'))
		const wrapper = mount(ClientComments, options)
		await flushPromises()
		await wrapper.get('button').trigger('click')
		await flushPromises()
		expect(wrapper.get('[role="alert"]').text()).toContain('could not be updated')
		expect(wrapper.get('button').text()).toBe('Resolve')
		expect(wrapper.text()).toContain('Message 1')
		wrapper.unmount()
		vi.mocked(fetchOwnerComments).mockResolvedValue({ items: [{ ...comment(1), canResolve: false }], total: 1, nextCursor: null })
		const reader = mount(ClientComments, options)
		await flushPromises()
		expect(reader.find('button').exists()).toBe(false)
		reader.unmount()
	})

	it.each(['pagination', 'resolution'])('prevents overlapping requests when %s starts first', async first => {
		let finishPage!: (page: Awaited<ReturnType<typeof fetchOwnerComments>>) => void
		let finishResolution!: (value: Awaited<ReturnType<typeof setOwnerPinResolution>>) => void
		vi.mocked(fetchOwnerComments)
			.mockResolvedValueOnce({ items: [comment(2, 1)], total: 2, nextCursor: 'older' })
			.mockReturnValueOnce(new Promise(resolve => { finishPage = resolve }))
		vi.mocked(setOwnerPinResolution).mockReturnValue(new Promise(resolve => { finishResolution = resolve }))
		const wrapper = mount(ClientComments, options)
		await flushPromises()
		const button = (label: string) => wrapper.findAll('button').find(value => value.text() === label)!
		const starting = button(first === 'pagination' ? 'Show older comments' : 'Resolve').trigger('click')
		const overlapping = button(first === 'pagination' ? 'Resolve' : 'Show older comments').trigger('click')
		await Promise.all([starting, overlapping])
		expect(button('Resolve').attributes('disabled')).toBeDefined()
		expect(button('Show older comments').attributes('disabled')).toBeDefined()
		if (first === 'pagination') {
			expect(setOwnerPinResolution).not.toHaveBeenCalled()
			finishPage({ items: [comment(1)], total: 2, nextCursor: null })
			await flushPromises()
			await button('Resolve').trigger('click')
			finishResolution({ threadId: 1, resolvedAt: 123 })
		} else {
			expect(fetchOwnerComments).toHaveBeenCalledTimes(1)
			finishResolution({ threadId: 1, resolvedAt: 123 })
			await flushPromises()
			await button('Show older comments').trigger('click')
			finishPage({ items: [{ ...comment(1), resolvedAt: 123 }], total: 2, nextCursor: null })
		}
		await flushPromises()
		expect(button('Restore').attributes('disabled')).toBeUndefined()
		expect(wrapper.findAll('.client-comments__meta').every(value => value.text().includes('Resolved'))).toBe(true)
		expect(wrapper.text()).toContain('Message 1')
		expect(wrapper.text()).toContain('Message 2')
		wrapper.unmount()
	})
})
