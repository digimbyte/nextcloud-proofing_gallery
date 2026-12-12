import { ref } from 'vue'

import { fetchStoryMedia } from '../services/galleryApi.ts'

// File names for photos known only by id, loaded in batches the server accepts and kept for the view.
export function useMediaNames(galleryId: () => number) {
	const names = ref<Record<number, string>>({})

	async function load(fileIds: number[]): Promise<void> {
		const missing = [...new Set(fileIds)].filter(id => !(id in names.value))
		for (let start = 0; start < missing.length; start += 240) {
			try {
				const { items } = await fetchStoryMedia(galleryId(), missing.slice(start, start + 240))
				names.value = { ...names.value, ...Object.fromEntries(items.map(item => [item.id, item.name])) }
			} catch { /* names stay generic; the photos still open */ }
		}
	}

	return { names, load }
}
