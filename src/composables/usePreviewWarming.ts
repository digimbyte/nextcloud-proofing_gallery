import { computed, onBeforeUnmount, ref, watch } from 'vue'

import { fetchPreviewWarming } from '../services/galleryOverviewApi.ts'
import type {PreviewWarming} from '../services/galleryOverviewApi.ts'

// Follows the background preview preparation of a published gallery until it is done.
export function usePreviewWarming(galleryId: () => number, published: () => boolean) {
	const warming = ref<PreviewWarming>({ state: 'idle' })
	let timer: ReturnType<typeof setTimeout> | undefined
	let disposed = false

	async function poll() {
		clearTimeout(timer)
		if (disposed || !published()) { warming.value = { state: 'idle' }; return }
		try {
			warming.value = await fetchPreviewWarming(galleryId())
		} catch {
			warming.value = { state: 'idle' }
		}
		if (!disposed && warming.value.state === 'running') timer = setTimeout(() => { void poll() }, 8000)
	}

	watch([galleryId, published], () => { void poll() }, { immediate: true })
	onBeforeUnmount(() => { disposed = true; clearTimeout(timer) })

	const percent = computed(() => warming.value.state === 'running' && warming.value.total > 0
		? Math.min(99, Math.floor(warming.value.done / warming.value.total * 100))
		: null)
	return { warming, percent, poll }
}
