import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import CommentBadge from './CommentBadge.vue'
import { commentBadgeActionLabel } from '../domain/commentBadges.ts'

vi.mock('@nextcloud/l10n', () => ({
	t: (_app: string, text: string) => text,
	n: (_app: string, singular: string, plural: string, count: number) => (count === 1 ? singular : plural).replace('%n', String(count)),
}))

describe('comment badges', () => {
	it('hides zero and caps the displayed count while retaining exact accessible counts', () => {
		expect(mount(CommentBadge, { props: { summary: { count: 0, hasUnread: false } } }).find('.comment-badge').exists()).toBe(false)
		for (const [count, visible] of [[1, '1'], [9, '9'], [10, '9+'], [26, '9+']] as const) {
			const badge = mount(CommentBadge, { props: { summary: { count, hasUnread: true } } })
			expect(badge.get('.comment-badge__count').text()).toBe(visible)
			expect(badge.attributes('aria-label')).toContain(`${count} comment`)
			expect(commentBadgeActionLabel('Open image', { count, hasUnread: true })).toContain(`Open image ${visible}`)
			expect(badge.classes()).toContain('comment-badge--unread')
		}
	})
	it('distinguishes folder image totals and neutral read badges', () => {
		const badge = mount(CommentBadge, { props: { summary: { count: 12, hasUnread: false }, folder: true } })
		expect(badge.attributes('title')).toBe('12 images with comments')
		expect(badge.classes()).not.toContain('comment-badge--unread')
	})
})
