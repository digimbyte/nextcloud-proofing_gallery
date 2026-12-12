<script setup lang="ts">
/* eslint-disable vue/no-deprecated-slot-attribute -- Ionic Vue maps Web Component slots through the slot attribute. */
import { n, t } from '../l10n.ts'
import { formatFileSize } from '../domain/publicGalleryMedia.ts'
import {
	IonButton,
	IonButtons,
	IonIcon,
	IonItem,
	IonLabel,
	IonList,
	IonModal,
	IonSegment,
	IonSegmentButton,
	IonToolbar,
} from '@ionic/vue'
import {
	checkmarkCircleOutline,
	closeOutline,
	downloadOutline,
	eyeOutline,
	gitCompareOutline,
	gridOutline,
	imagesOutline,
	moonOutline,
	optionsOutline,
	printOutline,
	sendOutline,
	shareOutline,
	sunnyOutline,
	swapVerticalOutline,
} from 'ionicons/icons'
import { computed, ref, useTemplateRef, watch } from 'vue'

import { mediaSortOptions, sortDirectionLabel } from '../domain/mediaSorting.ts'
import PublicActionMenu from './PublicActionMenu.vue'
import PublicField from './PublicField.vue'
import type { MediaSortBy } from '../domain/mediaSorting.ts'

type Panel = 'menu' | 'view' | 'pages' | 'download' | 'selection' | null
type Layout = 'grid' | 'masonry' | 'list' | 'story'

const props = withDefaults(defineProps<{
	total: number
	page: number
	pageCount: number
	mobile: boolean
	panel: Panel
	canFolderGroup: boolean
	collection?: boolean
	sortOverride?: boolean
	hasStory: boolean
	downloadScope: 'none' | 'individual' | 'selection' | 'all'
	gallerySummary?: { fileCount: number, totalBytes: number } | null
	selectedCount: number
	/** Small previews of the first chosen photos, so the client sees what goes out before sending. */
	selectionPreviews?: string[]
	contactSheet: boolean
	canSelect: boolean
	canCompare: boolean
	canSaveSelection: boolean
	savingSelection: boolean
	albumRoot: boolean
	theme: 'auto' | 'light' | 'dark'
	canShare?: boolean
	menuEvent?: Event | null
	hideChrome?: boolean
	/** No guest identity yet: the send form asks for the sender's name itself, so sending stays one step. */
	askIdentity?: boolean
	viewer?: { displayName: string; email: string | null } | null
}>(), { hideChrome: false, menuEvent: null, selectionPreviews: () => [], viewer: null, gallerySummary: null })

const sortBy = defineModel<MediaSortBy>('sortBy', { required: true })
const sortDirection = defineModel<'asc' | 'desc'>('sortDirection', { required: true })
const groupBy = defineModel<'none' | 'type' | 'folder'>('groupBy', { required: true })
const layout = defineModel<Layout>('layout', { required: true })
const selectionMessage = defineModel<string>('selectionMessage', { required: true })
const downloadPreset = defineModel<'original' | 'web-2048' | 'web-1600'>('downloadPreset', { required: true })
const downloadWatermark = defineModel<boolean>('downloadWatermark', { required: true })

const emit = defineEmits<{
	apply: []
	'sort-change': []
	'reset-sort': []
	navigate: [page: number]
	'update:panel': [panel: Panel]
	'select-downloads': []
	'download-gallery': []
	'download-selection': []
	'contact-sheet': []
	'start-selection': []
	'compare-selection': []
	'save-selection': [identity: { displayName: string; email: string } | null]
	share: []
	appearance: []
}>()

const canDownloadSelection = computed(() => ['selection', 'all'].includes(props.downloadScope))
const actionSheetClass = computed(() => ['proofing-public-overlay', 'gallery-action-sheet', `proofing-action-sheet--${props.theme}`])
const groupOptions = computed(() => [
	{ value: 'none', label: t('proofing_gallery', 'None') },
	{ value: 'type', label: t('proofing_gallery', 'File type') },
	...(props.canFolderGroup ? [{ value: 'folder', label: t('proofing_gallery', 'Folder') }] : []),
])
// Screen sizes first: they are what most visitors want on a phone; the original is the full-quality file.
const downloadPresetOptions = [
	{ value: 'web-2048', label: t('proofing_gallery', 'For screens · large (2048 px)') },
	{ value: 'web-1600', label: t('proofing_gallery', 'For screens · smaller (1600 px)') },
	{ value: 'original', label: t('proofing_gallery', 'Original file · full quality') },
]
const gallerySummaryText = computed(() => props.gallerySummary
	? t('proofing_gallery', '{photos} · {size} · original files', { photos: n('proofing_gallery', '%n file', '%n files', props.gallerySummary.fileCount), size: formatFileSize(props.gallerySummary.totalBytes) })
	: t('proofing_gallery', 'Original files, saved as one file'))
// Desktop opens a centred dialog: the breakpoint props stay unset, because Vue would pass null and Ionic sorts them.
// Ionic reads breakpoints only when the modal is created; dropping them from a live sheet leaves it with
// null breakpoints. The modal is therefore recreated when the viewport switches between sheet and dialog.
const sheetBreakpoints = computed(() => props.mobile ? { initialBreakpoint: sheetPanel.value === 'selection' ? 1 : 0.72, breakpoints: [0, 0.42, 0.72, 1] } : {})
const jumpPage = ref(props.page)
const pageNumbers = computed(() => {
	if (props.pageCount <= 7) return Array.from({ length: props.pageCount }, (_, index) => index + 1)
	const values = new Set([1, props.pageCount, props.page - 1, props.page, props.page + 1])
	return [...values].filter(value => value >= 1 && value <= props.pageCount).sort((left, right) => left - right)
})
const menuButtons = computed(() => props.selectedCount > 0
	? [
			...(canDownloadSelection.value ? [{ text: t('proofing_gallery', 'Download selected'), icon: downloadOutline, handler: () => emit('download-selection') }] : []),
			...(props.contactSheet ? [{ text: t('proofing_gallery', 'Print contact sheet'), icon: printOutline, handler: () => emit('contact-sheet') }] : []),
			...(props.canCompare ? [{ text: t('proofing_gallery', 'Compare'), icon: gitCompareOutline, handler: () => emit('compare-selection') }] : []),
			...(props.canSaveSelection ? [{ text: t('proofing_gallery', 'Send selection'), icon: sendOutline, handler: () => emit('update:panel', 'selection') }] : []),
			{ text: t('proofing_gallery', 'Cancel'), role: 'cancel' },
		]
	: [
			...(props.canSelect ? [{ text: t('proofing_gallery', 'Choose photos'), icon: checkmarkCircleOutline, handler: () => emit('start-selection') }] : []),
			...(!props.albumRoot ? [{ text: t('proofing_gallery', 'View and order'), icon: eyeOutline, handler: () => emit('update:panel', 'view') }] : []),
			// One download entry: its sheet offers the whole gallery first, then sizes and the watermark.
			...(props.downloadScope !== 'none' ? [{ text: t('proofing_gallery', 'Download'), icon: downloadOutline, handler: () => emit('update:panel', 'download') }] : []),
			...(props.canShare ? [{ text: t('proofing_gallery', 'Share gallery'), icon: shareOutline, handler: () => emit('share') }] : []),
			{ text: t('proofing_gallery', 'Appearance'), icon: props.theme === 'dark' ? moonOutline : sunnyOutline, handler: () => emit('appearance') },
			{ text: t('proofing_gallery', 'Cancel'), role: 'cancel' },
		])

watch(() => props.page, page => { jumpPage.value = page })

function navigateToInputPage() {
	emit('navigate', Math.max(1, Math.min(props.pageCount, Math.round(Number(jumpPage.value)))))
}

// Ionic copies aria-label (not aria-labelledby) into the dialog inside its shadow root, and only when the
// modal is created; the sheet is therefore keyed by its last panel, which also keeps the title during dismissal.
const sheetPanel = ref(props.panel)
watch(() => props.panel, panel => { if (panel && panel !== 'menu') sheetPanel.value = panel })
const sheetTitle = computed(() => ({
	view: t('proofing_gallery', 'View and order'),
	pages: t('proofing_gallery', 'Choose page'),
	selection: t('proofing_gallery', 'Send selection'),
})[sheetPanel.value as 'view' | 'pages' | 'selection'] ?? t('proofing_gallery', 'Download'))

const senderName = ref(props.viewer?.displayName ?? ''), senderEmail = ref(props.viewer?.email ?? '')
const senderNameError = ref(''), senderEmailError = ref('')
const senderNameInput = useTemplateRef<{ focus(): void }>('senderNameInput')
const senderEmailInput = useTemplateRef<{ focus(): void }>('senderEmailInput')
watch(senderName, () => { senderNameError.value = '' })
watch(senderEmail, () => { senderEmailError.value = '' })
// Who sends is asked in the same form as the message; the form says what is missing under the field.
function submitSelection() {
	if (!props.askIdentity) return emit('save-selection', null)
	const email = senderEmail.value.trim()
	senderNameError.value = senderName.value.trim() ? '' : t('proofing_gallery', 'Please enter your name.')
	senderEmailError.value = !email || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) ? '' : t('proofing_gallery', 'Please enter a valid email address, or leave it empty.')
	if (senderNameError.value) return senderNameInput.value?.focus()
	if (senderEmailError.value) return senderEmailInput.value?.focus()
	emit('save-selection', { displayName: senderName.value.trim(), email })
}

function dismissMenu() {
	if (props.panel === 'menu') emit('update:panel', null)
}
</script>

<template>
	<PublicActionMenu v-if="!hideChrome"
		:open="panel === 'menu'"
		:event="menuEvent"
		:sheet="mobile"
		:css-class="actionSheetClass"
		:header="t('proofing_gallery', 'Gallery options')"
		:buttons="menuButtons"
		@dismiss="dismissMenu" />
	<IonModal v-if="!hideChrome && panel !== 'menu'"
		:key="`${sheetPanel ?? 'none'}-${mobile ? 'sheet' : 'dialog'}`"
		:is-open="panel !== null"
		class="gallery-sheet proofing-public-overlay"
		:aria-label="sheetTitle"
		v-bind="sheetBreakpoints"
		:handle="mobile"
		:expand-to-scroll="false"
		handle-behavior="cycle"
		@did-dismiss="emit('update:panel', null)">
		<div class="gallery-sheet__content">
			<IonToolbar>
				<strong id="gallery-sheet-title">{{ sheetTitle }}</strong>
				<IonButtons slot="end">
					<IonButton :aria-label="t('proofing_gallery', 'Close')" @click="emit('update:panel', null)">
						<IonIcon slot="icon-only" aria-hidden="true" :icon="closeOutline" />
					</IonButton>
				</IonButtons>
			</IonToolbar>

			<div v-if="panel === 'view'" class="gallery-sheet__section gallery-sheet__display">
				<IonLabel>{{ t('proofing_gallery', 'Layout') }}</IonLabel>
				<IonSegment v-model="layout">
					<IonSegmentButton value="grid">
						<IonIcon :icon="gridOutline" /><IonLabel>{{ t('proofing_gallery', 'Grid') }}</IonLabel>
					</IonSegmentButton>
					<IonSegmentButton value="masonry">
						<IonIcon :icon="imagesOutline" /><IonLabel>{{ t('proofing_gallery', 'Mosaic') }}</IonLabel>
					</IonSegmentButton>
					<IonSegmentButton value="list">
						<IonIcon :icon="optionsOutline" /><IonLabel>{{ t('proofing_gallery', 'List') }}</IonLabel>
					</IonSegmentButton>
					<IonSegmentButton v-if="hasStory" value="story">
						<IonLabel>{{ t('proofing_gallery', 'Story') }}</IonLabel>
					</IonSegmentButton>
				</IonSegment>
				<div class="gallery-sheet__fields">
					<PublicField v-model="sortBy"
						:label="t('proofing_gallery', 'Sort')"
						:options="mediaSortOptions(collection)"
						@change="emit('sort-change')" />
					<PublicField v-model="groupBy"
						:label="t('proofing_gallery', 'Group')"
						:options="groupOptions"
						@change="emit('apply')" />
				</div>
				<IonList inset>
					<IonItem v-if="sortBy !== 'collection'" button @click="sortDirection = sortDirection === 'asc' ? 'desc' : 'asc'; emit('sort-change')">
						<IonIcon slot="start" aria-hidden="true" :icon="swapVerticalOutline" /><IonLabel>{{ sortDirectionLabel(sortBy, sortDirection) }}</IonLabel>
					</IonItem>
					<IonItem v-if="sortOverride" button @click="emit('reset-sort')">
						<IonLabel>{{ t('proofing_gallery', 'Use gallery default') }}</IonLabel>
					</IonItem>
				</IonList>
				<p v-if="sortBy === 'capturedAt'">
					{{ t('proofing_gallery', 'Photos without a capture date appear last in either direction.') }}
				</p>
			</div>

			<div v-else-if="panel === 'pages'" class="gallery-sheet__section gallery-sheet__pages">
				<p>{{ n('proofing_gallery', '%n photo', '%n photos', total) }}</p>
				<div>
					<IonButton v-for="value in pageNumbers"
						:key="value"
						:fill="value === page ? 'solid' : 'outline'"
						@click="emit('navigate', value)">
						{{ value }}
					</IonButton>
				</div>
				<form @submit.prevent="navigateToInputPage">
					<PublicField v-model="jumpPage"
						type="number"
						inputmode="numeric"
						:label="t('proofing_gallery', 'Go to page')"
						:min="1"
						:max="pageCount" /><IonButton type="submit">
							{{ t('proofing_gallery', 'Go') }}
						</IonButton>
				</form>
			</div>

			<form v-else-if="panel === 'selection'"
				class="gallery-sheet__section gallery-sheet__selection"
				novalidate
				@submit.prevent="submitSelection">
				<ul v-if="selectionPreviews?.length" class="gallery-sheet__previews" :aria-label="t('proofing_gallery', 'Chosen photos')">
					<li v-for="url in selectionPreviews" :key="url">
						<img :src="url" alt="" loading="lazy">
					</li>
					<li v-if="selectedCount > selectionPreviews.length" class="gallery-sheet__previews-more">
						+{{ selectedCount - selectionPreviews.length }}
					</li>
				</ul>
				<p>{{ n('proofing_gallery', 'Your photographer receives %n photo and your message.', 'Your photographer receives %n photos and your message.', selectedCount) }}</p>
				<template v-if="askIdentity">
					<PublicField ref="senderNameInput"
						v-model="senderName"
						:error="senderNameError"
						:label="t('proofing_gallery', 'Your name')"
						name="displayName"
						autocomplete="name"
						required
						:maxlength="120" />
					<PublicField ref="senderEmailInput"
						v-model="senderEmail"
						:error="senderEmailError"
						:label="t('proofing_gallery', 'Email (optional)')"
						name="email"
						type="email"
						autocomplete="email"
						inputmode="email" />
				</template>
				<PublicField v-model="selectionMessage"
					:label="t('proofing_gallery', 'Message (optional)')"
					multiline
					:maxlength="2000" />
				<IonButton expand="block"
					type="submit"
					class="gallery-sheet__submit"
					:disabled="savingSelection">
					{{ savingSelection ? t('proofing_gallery', 'Sending…') : n('proofing_gallery', 'Send %n photo', 'Send %n photos', selectedCount) }}
				</IonButton>
			</form>

			<IonList v-else inset class="gallery-sheet__downloads">
				<!-- The whole gallery always comes as original files, so it stands above the size choice. -->
				<IonItem v-if="downloadScope === 'all'" button @click="emit('download-gallery')">
					<IonIcon slot="start" aria-hidden="true" :icon="downloadOutline" /><IonLabel><strong>{{ t('proofing_gallery', 'Download entire gallery') }}</strong><p>{{ gallerySummaryText }}</p></IonLabel>
				</IonItem>
				<!-- The size belongs to single and chosen photos only, so it opens their own group. -->
				<h3 v-if="downloadScope === 'all'" class="gallery-sheet__group">
					{{ t('proofing_gallery', 'Single photos') }}
				</h3>
				<div class="gallery-sheet__fields">
					<PublicField v-model="downloadPreset" :label="t('proofing_gallery', 'File size')" :options="downloadPresetOptions" />
				</div>
				<IonItem v-if="downloadPreset !== 'original'" lines="full">
					<label class="gallery-sheet__check"><input v-model="downloadWatermark" type="checkbox"> {{ t('proofing_gallery', 'Add the gallery watermark') }}</label>
				</IonItem>
				<IonItem v-if="downloadScope === 'individual'" lines="none">
					<IonIcon slot="start" aria-hidden="true" :icon="imagesOutline" /><IonLabel><strong>{{ t('proofing_gallery', 'Open a photo to download it') }}</strong></IonLabel>
				</IonItem>
				<IonItem v-if="canDownloadSelection && selectedCount === 0" button @click="emit('select-downloads')">
					<IonIcon slot="start" aria-hidden="true" :icon="imagesOutline" /><IonLabel><strong>{{ t('proofing_gallery', 'Choose photos') }}</strong><p>{{ t('proofing_gallery', 'Choose the photos you want and download them together.') }}</p></IonLabel>
				</IonItem>
				<IonItem v-if="canDownloadSelection && selectedCount > 0" button @click="emit('download-selection')">
					<IonIcon slot="start" aria-hidden="true" :icon="downloadOutline" /><IonLabel><strong>{{ n('proofing_gallery', 'Download %n selected photo', 'Download %n selected photos', selectedCount) }}</strong><p>{{ t('proofing_gallery', 'Saved together as one file') }}</p></IonLabel>
				</IonItem>
				<IonItem v-if="contactSheet && selectedCount > 0" button @click="emit('contact-sheet')">
					<IonIcon slot="start" aria-hidden="true" :icon="imagesOutline" /><IonLabel><strong>{{ t('proofing_gallery', 'Create contact sheet') }}</strong><p>{{ t('proofing_gallery', 'Printable PDF') }}</p></IonLabel>
				</IonItem>
			</IonList>
		</div>
	</IonModal>
</template>

<style scoped src="./styles/PublicGalleryControls.css"></style>
