import { computed, ref, watch } from 'vue'
import { t } from '../l10n.ts'
import type { CollaborationState, MediaItem } from '../publicTypes.ts'
import type { Ref } from 'vue'
import type { GallerySettings } from '../domain/gallerySettings.ts'

export function useLightboxPinThreadResolution(item: Ref<MediaItem | null>, thread: Ref<CollaborationState['comments'][number] | null>, transport: {
	setThreadResolved?(fileId: number, threadId: number, resolved: boolean): Promise<boolean>
	settings: GallerySettings
	collaboration: CollaborationState | null
	mutate(path: string, method: 'POST' | 'PUT' | 'DELETE', body?: unknown): Promise<boolean>
}) {
	return usePinThreadResolution({
		item, thread,
		enabled: () => transport.settings.mode === 'collaboration' && transport.collaboration?.policy.features?.annotations === true,
		setResolved: (fileId, threadId, resolved) => transport.setThreadResolved ? transport.setThreadResolved(fileId, threadId, resolved) : transport.mutate(`media/${fileId}/threads/${threadId}/resolution`, 'PUT', { resolved }),
	})
}

export function usePinThreadResolution(options: {
	item: Ref<MediaItem | null>
	thread: Ref<CollaborationState['comments'][number] | null>
	enabled(): boolean
	setResolved(fileId: number, threadId: number, resolved: boolean): Promise<boolean>
}) {
	const pending = ref(false)
	const error = ref('')
	const resolved = computed(() => typeof options.thread.value?.resolvedAt === 'number')
	const canResolve = computed(() => options.enabled() && options.thread.value?.canResolve === true)
	const target = () => `${options.item.value?.id}:${options.thread.value?.threadId ?? options.thread.value?.id}`
	watch(target, () => { error.value = '' })
	async function toggle() {
		const item = options.item.value, thread = options.thread.value
		if (!item || !thread || !canResolve.value || pending.value) return
		pending.value = true
		error.value = ''
		const requestTarget = target()
		const failed = () => { if (target() === requestTarget) error.value = t('proofing_gallery', 'The conversation could not be updated. Try again.') }
		try {
			if (!await options.setResolved(item.id, thread.threadId ?? thread.id, !resolved.value)) {
				failed()
			}
		} catch {
			failed()
		} finally {
			pending.value = false
		}
	}
	return { pending, error, resolved, canResolve, toggle }
}
