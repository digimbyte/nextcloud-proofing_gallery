<script lang="ts">
import type { App } from 'vue'
const ownerViewerApps = new WeakSet<App>()
</script>

<script setup lang="ts">
import { computed, getCurrentInstance, ref } from 'vue'
import { IonicVue } from '@ionic/vue'
import '@ionic/vue/css/core.css'
import '@ionic/vue/css/structure.css'
import '@ionic/vue/css/padding.css'
import type { Gallery, MediaItem } from '../types.ts'
import type { CollaborationState } from '../publicTypes.ts'
import { ownerMediaDownloadUrl, ownerPreviewUrl } from '../services/galleryApi.ts'
import { publicGalleryThemeStyle } from '../domain/publicGalleryThemeStyle.ts'
import PublicLightbox from './PublicLightbox.vue'

const props = defineProps<{
	gallery: Gallery
	items: MediaItem[]
	initialIndex: number
	state: CollaborationState | null
	loading: boolean
	error: boolean
	hasMore: boolean
	setThreadResolved(fileId: number, threadId: number, resolved: boolean): Promise<boolean>
}>()
const app = getCurrentInstance()?.appContext.app
if (app && !ownerViewerApps.has(app)) { app.use(IonicVue); ownerViewerApps.add(app) }
defineEmits<{ close: []; 'active-change': [item: MediaItem]; retry: []; 'load-more': [] }>()
const settings = computed(() => ({
	...props.gallery.settings,
	review: { ...props.gallery.settings.review, likes: false, colors: false, annotations: false, ratings: false, pick: false, selections: false },
	delivery: { ...props.gallery.settings.delivery, downloadScope: 'none' as const },
}))
const dimensions = ref({})
const unavailable = async () => false
const preview = (item: MediaItem, width = 1600, height = 1200, mode: 'cover' | 'fit' = 'fit') => ownerPreviewUrl(props.gallery.id, item.id, width, height, mode, item.etag)
</script>

<template>
	<Teleport to="body">
		<div class="owner-comment-viewer" :style="publicGalleryThemeStyle(settings)">
			<PublicLightbox :media-items="items"
				:initial-index="initialIndex"
				:settings="settings"
				:collaboration="state"
				:feedback-loading="loading"
				:feedback-error="error"
				:feedback-more="hasMore"
				:dimensions="dimensions"
				:mutate="unavailable"
				:set-thread-resolved="setThreadResolved"
				:preview-url="preview"
				:stream-url="item => ownerMediaDownloadUrl(gallery.id, [item.id])"
				:download-url="item => ownerMediaDownloadUrl(gallery.id, [item.id])"
				read-only
				@retry-feedback="$emit('retry')"
				@load-feedback="$emit('load-more')"
				@active-change="$emit('active-change', $event)"
				@close="$emit('close')" />
		</div>
	</Teleport>
</template>

<style scoped>
.owner-comment-viewer { position: fixed; z-index: 4000; inset: 0; pointer-events: none; }

:global(.owner-comment-viewer ion-button), :global(.owner-comment-overlay ion-button) { box-sizing: border-box; margin: 0; padding: 0; border: 0; background: transparent !important; color: var(--color, var(--ion-color-primary)) !important; text-transform: none; }

:global(.owner-comment-overlay) { --ion-background-color: var(--color-main-background); --ion-text-color: var(--color-main-text); --ion-toolbar-background: var(--color-main-background); --ion-border-color: var(--color-border); --gallery-surface: var(--color-main-background); --gallery-surface-raised: var(--color-background-hover); --gallery-text: var(--color-main-text); --gallery-muted: var(--color-text-maxcontrast); --gallery-border: var(--color-border); }

:global(ion-modal.owner-comment-overlay.lightbox-sheet.lightbox-feedback-sheet--dock) { --height: 100%; }

:global(ion-modal.owner-comment-overlay.lightbox-sheet.lightbox-feedback-sheet--dock::part(content)) { box-sizing: border-box; height: 100%; max-height: none; }
</style>
