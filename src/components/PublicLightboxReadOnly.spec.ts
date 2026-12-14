import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import { createDefaultGallerySettings } from '../domain/gallerySettings.ts'
import type { CollaborationState, MediaItem } from '../publicTypes.ts'
import PublicLightboxFeedbackTabs from './PublicLightboxFeedbackTabs.vue'
import PublicLightboxGeneralFeedback from './PublicLightboxGeneralFeedback.vue'
import PublicLightboxFeedbackStatus from './PublicLightboxFeedbackStatus.vue'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app: string, text: string, values?: Record<string, number>) => text.replace('{number}', String(values?.number)),
	n: (_app: string, one: string, many: string, count: number) => (count === 1 ? one : many).replace('%n', String(count)),
	getLocale: () => 'en',
}))

const comments: CollaborationState['comments'] = [{
	id: 1, threadId: 1, fileId: 10, body: 'Owner-authored detail', author: 'Owner', mine: true, createdAt: 1,
	deletedAt: null, resolvedAt: null, canResolve: true, annotations: [{ x: 5000, y: 5000, width: 800, height: 800 }],
}]
const shared = { comments, annotationNumbers: new Map([[1, [1]]]), editingCommentId: null, editingCommentBody: '' }

describe('owner lightbox read-only comments', () => {
	it('shows existing pins without allowing a new pin or editing even the owner’s messages', async () => {
		const wrapper = mount(PublicLightboxFeedbackTabs, { props: { ...shared, readOnly: true, canAnnotate: false, modelValue: 'pins' } })
		expect(wrapper.get('[role="tablist"]').text()).toContain('Marked spots')
		expect(wrapper.find('.pin-feedback__add').exists()).toBe(false)
		await wrapper.get('.pin-thread__toggle').trigger('click')
		expect(wrapper.text()).toContain('Owner-authored detail')
		expect(wrapper.find('.comment-actions').exists()).toBe(false)
		await wrapper.get('.pin-thread__open').trigger('click')
		expect(wrapper.emitted('open-thread')).toEqual([[1]])
		wrapper.unmount()
	})

	it('keeps general feedback readable without a comment form or edit actions', async () => {
		const settings = createDefaultGallerySettings()
		settings.mode = 'collaboration'
		settings.review.comments = true
		const wrapper = mount(PublicLightboxGeneralFeedback, { props: {
			...shared, comments: [{ ...comments[0]!, annotations: [] }], readOnly: true, settings,
			item: { id: 10 } as MediaItem, collaboration: null, activeGuestRating: { rating: 0, pick: 'none' }, commentBody: '',
		} })
		expect(wrapper.text()).toContain('Owner-authored detail')
		expect(wrapper.find('.comment-form').exists()).toBe(false)
		expect(wrapper.find('.comment-actions').exists()).toBe(false)
		await wrapper.setProps({ readOnly: false })
		expect(wrapper.find('.comment-form').exists()).toBe(true)
		expect(wrapper.find('.comment-actions').exists()).toBe(true)
		wrapper.unmount()
	})
})

it('shows read progress, actionable errors and more history only when requested', async () => {
	const wrapper = mount(PublicLightboxFeedbackStatus, { global: { stubs: { IonButton: { template: '<button><slot /></button>' } } } })
	expect(wrapper.text()).toBe('')
	await wrapper.setProps({ loading: true, more: true })
	expect(wrapper.get('[role="status"]').text()).toBe('Loading comments')
	expect(wrapper.find('button').exists()).toBe(false)
	await wrapper.setProps({ loading: false, error: true })
	expect(wrapper.get('[role="alert"]').text()).toBe('Comments could not be loaded.')
	await wrapper.get('button').trigger('click')
	expect(wrapper.emitted('retry')).toHaveLength(1)
	await wrapper.setProps({ error: false })
	expect(wrapper.get('button').text()).toBe('Load more')
	await wrapper.get('button').trigger('click')
	expect(wrapper.emitted('more')).toHaveLength(1)
	wrapper.unmount()
})
