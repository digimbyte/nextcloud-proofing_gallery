import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { Ref } from 'vue'
import type { CommentBadges } from '../domain/commentBadges.ts'
import { serialTask } from '../domain/serialTask.ts'

export function useCommentBadges(options: {
	items: Ref<Array<{ id: number }>>
	enabled(): boolean
	identity(): string
	fetch(ids: number[]): Promise<CommentBadges>
	acknowledge(fileId: number, commentIds: number[]): Promise<boolean>
}) {
	const badges = ref<CommentBadges>({})
	let disposed = false, revision = 0
	let identityKey = ''
	async function refresh() {
		if (disposed || !options.enabled() || document.hidden) return
		const current = revision
		const ids = [...new Set(options.items.value.map(item => item.id))]
		try {
			const next: CommentBadges = {}
			for (let start = 0; start < ids.length; start += 200) {
				if (disposed || current !== revision || !options.enabled()) return
				Object.assign(next, await options.fetch(ids.slice(start, start + 200)))
			}
			if (!disposed && current === revision && options.enabled()) badges.value = next
		} catch {
			// A failed summary is not a zero or an acknowledgement.
		}
	}
	const refreshBadges = serialTask(refresh)
	async function markCommentsRead(fileId: number, commentIds: number[]): Promise<boolean> {
		const current = revision
		try {
			for (let start = 0; start < commentIds.length; start += 200) {
				if (disposed || current !== revision || !options.enabled()) return false
				if (!await options.acknowledge(fileId, commentIds.slice(start, start + 200))) return false
			}
			if (current !== revision || disposed) return false
			await refreshBadges()
			return true
		} catch { return false }
	}
	watch(() => `${options.enabled()}:${options.identity()}:${options.items.value.map(item => item.id).join(',')}`, () => {
		revision++
		const nextIdentity = JSON.stringify([options.enabled(), options.identity()])
		const ids = new Set(options.items.value.map(item => String(item.id)))
		badges.value = options.enabled() && identityKey === nextIdentity
			? Object.fromEntries(Object.entries(badges.value).filter(([id]) => ids.has(id)))
			: {}
		identityKey = nextIdentity
		void refreshBadges()
	}, { immediate: true })
	onMounted(() => { document.addEventListener('visibilitychange', refreshBadges) })
	onBeforeUnmount(() => { disposed = true; revision++; document.removeEventListener('visibilitychange', refreshBadges) })
	return { badges, refreshBadges, markCommentsRead }
}
