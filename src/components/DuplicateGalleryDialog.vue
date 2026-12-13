<script setup lang="ts">
import { showError } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { computed, ref } from 'vue'

import { t } from '../l10n.ts'
import { duplicateGallery } from '../services/galleryApi.ts'
import type { Gallery } from '../types.ts'
import StudioTextField from './StudioTextField.vue'

// One dialog for "Duplicate" from the gallery list and from the gallery's settings.
const props = defineProps<{ gallery: { id: number; title: string; deliveryMode?: string } }>()
const emit = defineEmits<{ close: []; duplicated: [gallery: Gallery] }>()
const title = ref(t('proofing_gallery', '{title} (copy)', { title: props.gallery.title }))
const busy = ref(false)
const error = ref('')
const valid = computed(() => title.value.trim() !== '')

async function confirm() {
	if (busy.value || !valid.value) return
	busy.value = true
	error.value = ''
	try {
		emit('duplicated', await duplicateGallery(props.gallery.id, title.value.trim()))
	} catch (exception) {
		const status = (exception as { response?: { status?: number } }).response?.status
		error.value = status === 422
			? t('proofing_gallery', 'The gallery could not be duplicated. Check that its source folder is still available.')
			: t('proofing_gallery', 'The gallery could not be duplicated. Try again in a moment.')
		showError(error.value)
	} finally { busy.value = false }
}
</script>

<template>
	<NcDialog
		:open="true"
		:name="t('proofing_gallery', 'Duplicate gallery')"
		:no-close="busy"
		@update:open="open => { if (!open) emit('close') }">
		<form class="duplicate-gallery" @submit.prevent="confirm">
			<StudioTextField v-model="title"
				:label="t('proofing_gallery', 'Title of the copy')"
				:error="!valid"
				:helper-text="valid ? '' : t('proofing_gallery', 'Enter a title.')"
				maxlength="255" />
			<p>{{ t('proofing_gallery', 'The copy starts as a draft with the same photos, settings and design.') }}</p>
			<ul>
				<li v-if="gallery.deliveryMode === 'event'">
					{{ t('proofing_gallery', 'Event recipients and their personal links are not copied.') }}
				</li>
				<li v-else>
					{{ t('proofing_gallery', 'Client links are copied with their settings, but inactive, with new addresses and without passwords. Activate them after publishing.') }}
				</li>
				<li>{{ t('proofing_gallery', 'Selections, comments, ratings and guests stay with the original.') }}</li>
			</ul>
			<p v-if="error" role="alert" class="duplicate-gallery__error">
				{{ error }}
			</p>
		</form>
		<template #actions>
			<NcButton :disabled="busy" @click="emit('close')">
				{{ t('proofing_gallery', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="busy || !valid" @click="confirm">
				{{ busy ? t('proofing_gallery', 'Duplicating…') : t('proofing_gallery', 'Duplicate') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<style scoped>
.duplicate-gallery { display: grid; gap: 12px; }

.duplicate-gallery p, .duplicate-gallery ul { margin: 0; }

.duplicate-gallery ul { display: grid; gap: 6px; padding-inline-start: 20px; color: var(--color-text-maxcontrast); }

.duplicate-gallery__error { color: var(--color-error-text); }
</style>
