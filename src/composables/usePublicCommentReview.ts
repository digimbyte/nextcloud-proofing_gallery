import { provide } from 'vue'
import type { Ref } from 'vue'
import type { MediaItem } from '../publicTypes.ts'
import type { CommentBadges } from '../domain/commentBadges.ts'
import { useCommentBadges } from './useCommentBadges.ts'
import { commentReadHandler, commentReadIdentity } from './useVisibleCommentReads.ts'

export function usePublicCommentReview(options: {
	items: Ref<MediaItem[]>
	nonce: Ref<string>
	enabled(): boolean
	request(path: string, init?: RequestInit, mayRecover?: boolean): Promise<Response>
}) {
	const { badges, markCommentsRead, refreshBadges } = useCommentBadges({
		items: options.items, enabled: options.enabled, identity: () => options.nonce.value,
		fetch: async ids => {
			const response = await options.request(`collaboration/comment-badges?fileIds=${ids.join(',')}`)
			if (!response.ok) throw response
			return ((await response.json()) as { items: CommentBadges }).items
		},
		acknowledge: async (fileId, commentIds) => {
			if (!options.nonce.value) return false
			const response = await options.request(`collaboration/media/${fileId}/comments/read`, {
				method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ commentIds: commentIds.join(',') }),
			}, false)
			return response.ok
		},
	})
	provide(commentReadHandler, markCommentsRead)
	provide(commentReadIdentity, () => options.nonce.value)
	return { badges, refreshBadges }
}
