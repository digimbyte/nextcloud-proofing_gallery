import { ref } from 'vue'
import { describe, expect, it, vi } from 'vitest'
import type { CollaborationState, MediaItem } from '../publicTypes.ts'
import { useLightboxPinThreadResolution, usePinThreadResolution } from './usePinThreadResolution.ts'
import { createDefaultGallerySettings } from '../domain/gallerySettings.ts'

vi.mock('@nextcloud/l10n', () => ({ t: (_app: string, text: string) => text }))

describe('pin conversation lifecycle', () => {
	it('uses the owner transport without invoking a public collaboration mutation', async () => {
		const settings = createDefaultGallerySettings()
		settings.mode = 'collaboration'
		const setThreadResolved = vi.fn(async () => true), mutate = vi.fn(async () => false)
		const thread = ref({ id: 12, threadId: 10, canResolve: true, resolvedAt: null } as CollaborationState['comments'][number])
		const transport = { settings, collaboration: { policy: { features: { annotations: true } } } as CollaborationState, setThreadResolved, mutate }
		const resolution = useLightboxPinThreadResolution(ref({ id: 7 } as MediaItem), thread, transport)
		await resolution.toggle()
		expect(setThreadResolved).toHaveBeenCalledExactlyOnceWith(7, 10, true)
		expect(mutate).not.toHaveBeenCalled()
	})
	function fixture() {
		const thread = ref({ id: 12, threadId: 10, canResolve: true, resolvedAt: null } as CollaborationState['comments'][number])
		const setResolved = vi.fn(async () => true)
		const enabled = ref(true)
		const resolution = usePinThreadResolution({ item: ref({ id: 7 } as MediaItem), thread, enabled: () => enabled.value, setResolved })
		return { thread, setResolved, enabled, resolution }
	}

	it('uses the original thread ID and requires authoritative refresh before changing status', async () => {
		const { thread, setResolved, resolution } = fixture()
		await resolution.toggle()
		expect(setResolved).toHaveBeenCalledWith(7, 10, true)
		expect(resolution.resolved.value).toBe(false)
		thread.value.resolvedAt = 123
		await resolution.toggle()
		expect(setResolved).toHaveBeenLastCalledWith(7, 10, false)
	})

	it('does not send mutations without permission or outside Proofing', async () => {
		const { thread, setResolved, enabled, resolution } = fixture()
		thread.value.canResolve = false
		await resolution.toggle()
		thread.value.canResolve = true
		enabled.value = false
		await resolution.toggle()
		expect(setResolved).not.toHaveBeenCalled()
	})

	it('prevents duplicate requests and preserves state on failure', async () => {
		const { setResolved, resolution } = fixture()
		let finish!: (success: boolean) => void
		setResolved.mockImplementation(() => new Promise(resolve => { finish = resolve }))
		const saving = resolution.toggle()
		await resolution.toggle()
		expect(setResolved).toHaveBeenCalledOnce()
		finish(false)
		await saving
		expect(resolution.pending.value).toBe(false)
		expect(resolution.resolved.value).toBe(false)
		expect(resolution.error.value).toContain('could not be updated')
	})

	it('does not show a late save error in a different conversation', async () => {
		const { thread, setResolved, resolution } = fixture()
		let finish!: (success: boolean) => void
		setResolved.mockImplementation(() => new Promise(resolve => { finish = resolve }))
		const saving = resolution.toggle()
		thread.value = { ...thread.value, id: 20, threadId: 20 }
		finish(false)
		await saving
		expect(resolution.error.value).toBe('')
	})
})
