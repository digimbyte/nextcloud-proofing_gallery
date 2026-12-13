<script setup lang="ts">
import { t } from '../../l10n.ts'
import NcButton from '@nextcloud/vue/components/NcButton'
import ArchiveOutlineIcon from 'vue-material-design-icons/ArchiveOutline.vue'
import ArrowRightIcon from 'vue-material-design-icons/ArrowRight.vue'
import ContentCopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import { computed, defineAsyncComponent, ref } from 'vue'
import type { GallerySettings } from '../../domain/gallerySettings.ts'
import { availableGallerySettingsSections, normalizeGallerySettingsSection } from '../../domain/gallerySettingsOptions.ts'
import type { GallerySettingsSection } from '../../domain/gallerySettingsOptions.ts'
import type { Gallery } from '../../types.ts'
import LivePushPanel from '../LivePushPanel.vue'
import ReviewIntegrationSettings from '../ReviewIntegrationSettings.vue'
import GalleryFeedbackRules from '../settings/GalleryFeedbackRules.vue'
import GallerySettingsGeneral from '../settings/GallerySettingsGeneral.vue'
import GalleryAutomationWorkspace from './GalleryAutomationWorkspace.vue'
import GalleryPrivacyWorkspace from './GalleryPrivacyWorkspace.vue'
import GalleryTeamWorkspace from './GalleryTeamWorkspace.vue'

const DuplicateGalleryDialog = defineAsyncComponent(() => import('../DuplicateGalleryDialog.vue'))

const props = defineProps<{
	gallery: Gallery
	section: string
	presets: Array<{ id: number; name: string }>
	presetsLoading: boolean
	presetSaving: boolean
}>()
const emit = defineEmits<{
	select: [section: GallerySettingsSection]
	archive: []
	deleted: []
	'select-preset': []
	'apply-preset': []
	'save-preset': []
	'update-preset': []
	'remove-preset': []
}>()
const title = defineModel<string>('title', { required: true })
const settings = defineModel<GallerySettings>('settings', { required: true })
const selectedPresetId = defineModel<number | null>('selectedPresetId', { required: true })
const presetName = defineModel<string>('presetName', { required: true })
const sections = computed(() => availableGallerySettingsSections(props.gallery))
const active = computed(() => normalizeGallerySettingsSection(props.gallery, props.section))
const duplicating = ref(false)

function duplicated(copy: Gallery) {
	duplicating.value = false
	window.location.hash = `gallery/${copy.id}`
}
</script>

<template>
	<div class="settings-workspace">
		<nav class="settings-workspace__nav" :aria-label="t('proofing_gallery', 'Settings sections')">
			<button v-for="item in sections"
				:key="item.id"
				type="button"
				:class="{ 'settings-workspace__danger': item.id === 'danger' }"
				:aria-current="active === item.id ? 'page' : undefined"
				@click="emit('select', item.id)">
				{{ item.label }}
			</button>
			<!-- Download sizes and the watermark belong to client access, so they live under Share; this keeps them findable from here. -->
			<a v-if="!gallery.photoBooth" class="settings-workspace__elsewhere" :href="`#gallery/${gallery.id}/share`">
				{{ t('proofing_gallery', 'Downloads and watermark') }}<ArrowRightIcon :size="16" aria-hidden="true" />
			</a>
		</nav>
		<div class="settings-workspace__content">
			<template v-if="active === 'general'">
				<GallerySettingsGeneral
					v-model:title="title"
					v-model:settings="settings"
					v-model:selected-preset-id="selectedPresetId"
					v-model:preset-name="presetName"
					:gallery="gallery"
					:presets="presets"
					:presets-loading="presetsLoading"
					:preset-saving="presetSaving"
					@select-preset="emit('select-preset')"
					@apply-preset="emit('apply-preset')"
					@save-preset="emit('save-preset')"
					@update-preset="emit('update-preset')"
					@remove-preset="emit('remove-preset')" />
				<section v-if="gallery.permissions.role === 'owner'" class="settings-section">
					<div class="section-heading">
						<h2>{{ t('proofing_gallery', 'Use as template') }}</h2><p>{{ t('proofing_gallery', 'Start a new draft with the same photos, settings, design and client links. Client feedback stays here.') }}</p>
					</div>
					<p>
						<NcButton @click="duplicating = true">
							<template #icon>
								<ContentCopyIcon :size="20" />
							</template>
							{{ t('proofing_gallery', 'Duplicate gallery…') }}
						</NcButton>
					</p>
					<DuplicateGalleryDialog v-if="duplicating"
						:gallery="gallery"
						@close="duplicating = false"
						@duplicated="duplicated" />
				</section>
			</template>
			<GalleryFeedbackRules v-else-if="active === 'feedback'" v-model:settings="settings" :gallery="gallery" />
			<GalleryTeamWorkspace v-else-if="active === 'team'" :gallery="gallery" />
			<GalleryAutomationWorkspace v-else-if="active === 'automation'" v-model:settings="settings" :gallery="gallery" />
			<template v-else-if="active === 'integrations'">
				<ReviewIntegrationSettings v-if="gallery.settings.mode === 'collaboration'" :gallery-id="gallery.id" />
				<LivePushPanel v-if="gallery.sourceType === 'folder'" :gallery-id="gallery.id" />
			</template>
			<GalleryPrivacyWorkspace v-else-if="active === 'privacy'"
				:gallery="gallery"
				@archive="emit('archive')"
				@deleted="emit('deleted')" />
			<section v-else class="settings-section danger-zone">
				<div class="section-heading">
					<h2>{{ t('proofing_gallery', 'Danger zone') }}</h2><p>{{ t('proofing_gallery', 'Changes here affect every client link of this gallery.') }}</p>
				</div>
				<p v-if="gallery.status === 'archived'">
					{{ t('proofing_gallery', 'This gallery is archived. Restore it from the gallery header.') }}
				</p>
				<p v-else class="gallery-archive-action">
					<NcButton variant="error" @click="emit('archive')">
						<template #icon>
							<ArchiveOutlineIcon :size="20" />
						</template>
						{{ t('proofing_gallery', 'Archive gallery') }}
					</NcButton>
					<span>{{ t('proofing_gallery', 'Pauses its client links. You can restore it from the archive.') }}</span>
				</p>
			</section>
		</div>
	</div>
</template>

<style scoped>
.settings-workspace { display: grid; grid-template-columns: minmax(180px, 220px) minmax(0, 1fr); align-items: start; gap: 24px; }

.settings-workspace__nav { position: sticky; top: 64px; display: grid; gap: 2px; }

.settings-workspace__nav button { min-height: 44px; padding: 0 12px; border: 0; border-radius: 8px; background: transparent; color: var(--studio-muted); font: inherit; font-weight: 600; text-align: start; cursor: pointer; }

.settings-workspace__nav button:hover { background: var(--studio-surface-raised); color: var(--studio-ink); }

.settings-workspace__nav button[aria-current='page'] { background: var(--studio-accent-soft); color: var(--studio-accent); }

.settings-workspace__nav .settings-workspace__danger { color: var(--color-error-text); }

.settings-workspace__elsewhere { display: flex; min-height: 44px; align-items: center; gap: 6px; margin-block-start: 10px; padding: 10px 12px 0; border-block-start: 1px solid var(--studio-line); color: var(--studio-accent); font-weight: 600; text-decoration: none; }

.settings-workspace__elsewhere:hover { text-decoration: underline; }

.settings-workspace__content { display: grid; min-width: 0; gap: 16px; }

@media (max-width: 900px) {
	.settings-workspace { grid-template-columns: minmax(0, 1fr); gap: 12px; }
	/* The sections wrap into rows instead of scrolling sideways, so none hides past the edge. */
	.settings-workspace__nav { position: static; display: flex; flex-wrap: wrap; gap: 6px; }
	.settings-workspace__nav button { flex: none; min-height: 40px; border: 1px solid var(--studio-line); border-radius: 999px; }
	.settings-workspace__elsewhere { min-height: 40px; margin: 0; padding: 0 4px; border: 0; }
}
</style>
