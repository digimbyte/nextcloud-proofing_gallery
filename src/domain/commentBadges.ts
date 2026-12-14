import { n, t } from '../l10n.ts'

export interface CommentBadgeSummary { count: number; hasUnread: boolean }
export type CommentBadges = Record<number, CommentBadgeSummary>

export function commentBadgeText(count: number): string {
	return count > 9 ? '9+' : String(count)
}

export function commentBadgeLabel(summary: CommentBadgeSummary, folder = false): string {
	const count = folder
		? n('proofing_gallery', '%n image with comments', '%n images with comments', summary.count)
		: n('proofing_gallery', '%n comment', '%n comments', summary.count)
	return summary.hasUnread ? `${count}. ${t('proofing_gallery', 'New comments')}` : count
}

export function commentBadgeActionLabel(action: string, summary?: CommentBadgeSummary, folder = false): string {
	if (!summary?.count) return action
	const cap = summary.count > 9 ? `${commentBadgeText(summary.count)} ` : ''
	return `${action} ${cap}${commentBadgeLabel(summary, folder)}`
}
