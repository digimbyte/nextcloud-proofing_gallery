import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { annotationNumbersByComment } from '../domain/lightboxReview.ts'
import type { CollaborationState } from '../publicTypes.ts'
import PublicLightboxPinThreads from './PublicLightboxPinThreads.vue'
import PublicLightboxAnnotations from './PublicLightboxAnnotations.vue'
import PublicLightboxComments from './PublicLightboxComments.vue'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app: string, text: string, values?: Record<string, number>) => text.replace('{number}', String(values?.number)),
	n: (_app: string, one: string, many: string, count: number) => (count === 1 ? one : many).replace('%n', String(count)),
	getLocale: () => 'en',
}))

function comment(id: number, resolvedAt: number | null = null, threadId = id): CollaborationState['comments'][number] {
	return {
		id, threadId, fileId: 1, body: `Message ${id}`, author: 'Reviewer', mine: true,
		createdAt: id, deletedAt: null, resolvedAt, canResolve: true,
		annotations: [{ x: 5000, y: 5000, width: 800, height: 800 }],
	}
}

describe('resolved pins', () => {
	it('keeps resolved messages read-only when policy hides their annotation coordinates', async () => {
		const wrapper = mount(PublicLightboxComments, { props: {
			comments: [{ ...comment(1, 99), annotations: [] }], annotationNumbers: new Map(),
			selectedCommentId: null, editingCommentId: null, editingCommentBody: 'Draft',
		} })
		expect(wrapper.text()).toContain('Message 1')
		expect(wrapper.find('.comment-actions').exists()).toBe(false)
		await wrapper.setProps({ editingCommentId: 1 })
		expect(wrapper.find('.comment-edit').exists()).toBe(false)
		wrapper.unmount()
	})

	it('preserves editing for unresolved comments from older responses without resolution fields', () => {
		const legacy = comment(1)
		delete legacy.resolvedAt
		delete legacy.canResolve
		const wrapper = mount(PublicLightboxComments, { props: {
			comments: [legacy], annotationNumbers: new Map(), selectedCommentId: null,
			editingCommentId: null, editingCommentBody: '',
		} })
		expect(wrapper.find('.comment-actions').exists()).toBe(true)
		wrapper.unmount()
	})

	it('keeps resolved history below active pins and read-only, then restores its original number', async () => {
		const comments = [comment(1, 99), comment(2), comment(3, 99, 1)]
		const wrapper = mount(PublicLightboxPinThreads, { props: { comments, annotationNumbers: annotationNumbersByComment(comments), editingCommentId: null, editingCommentBody: '' } })
		expect(wrapper.get('.pin-thread-active .pin-thread__number').text()).toBe('2')
		const section = wrapper.get('details')
		expect(section.attributes('open')).toBeUndefined()
		expect(section.get('summary').text()).toContain('Resolved (1)')
		await section.get('.pin-thread__toggle').trigger('click')
		expect(section.findAll('.comment-list > li')).toHaveLength(2)
		expect(section.find('.comment-actions').exists()).toBe(false)
		await section.get('.pin-thread__open').trigger('click')
		expect(wrapper.emitted('open')).toEqual([[1]])
		const restored = comments.map(value => ({ ...value, resolvedAt: null }))
		await wrapper.setProps({ comments: restored })
		expect(wrapper.find('details').exists()).toBe(false)
		expect(wrapper.findAll('.pin-thread__number').map(value => value.text())).toEqual(['1', '2'])
		wrapper.unmount()
	})

	it('hides resolved markers without renumbering active or newly drafted pins', async () => {
		const host = document.createElement('div')
		document.body.append(host)
		const wrapper = mount(PublicLightboxAnnotations, { attachTo: document.body, props: {
			host, comments: [comment(1, 99), comment(2)], draft: null, body: '', anchor: null,
			composerOpen: false, keyboardPositioning: false, submitting: false, error: '',
			selectedCommentId: null, viewportWidth: 1200, viewportHeight: 900,
		} })
		expect(host.querySelectorAll('.annotation-marker')).toHaveLength(1)
		expect(host.querySelector('.annotation-marker')?.textContent).toBe('2')
		await wrapper.setProps({ draft: { x: 3000, y: 3000, width: 800, height: 800 }, composerOpen: true, anchor: { x: 300, y: 300 } })
		expect(host.querySelector('.annotation-marker--draft')?.textContent).toBe('3')
		expect(wrapper.get('.annotation-composer__header b').text()).toBe('3')
		expect(document.body.textContent).toContain('Note 3')
		await wrapper.setProps({ comments: [comment(1), comment(2)], draft: null, composerOpen: false })
		expect([...host.querySelectorAll('.annotation-marker')].map(value => value.textContent)).toEqual(['1', '2'])
		wrapper.unmount(); host.remove()
	})
})
