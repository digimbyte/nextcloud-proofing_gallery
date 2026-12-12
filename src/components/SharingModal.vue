<script setup lang="ts">
import StudioTextField from './StudioTextField.vue'
import { downloadScopeLabels } from '../domain/downloadScopeLabels.ts'
import { showError, showSuccess } from '@nextcloud/dialogs'
import { t } from '../l10n.ts'
import { missingPublicShare, publicShareError, shareRecoveryMessage } from '../domain/publicShareRecovery.ts'
import type { ShareRecoveryChoices } from '../domain/publicShareRecovery.ts'
import PublicShareRecoveryForm from './PublicShareRecoveryForm.vue'
import { confirmAction } from '../services/confirmAction.ts'
import { generateUrl } from '@nextcloud/router'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { downloadClientLinkQr, generateClientLinkQr } from '../services/qrCode.ts'
import { computed, ref, watch } from 'vue'

import {
	createInvitationTemplate,
	deleteInvitationTemplate,
	fetchGalleryReadiness,
	fetchInvitationTemplates,
	publishGallery,
	renderInvitationTemplate,
	revokeGallery,
	sendInvitation,
	updateInvitationTemplate,
} from '../services/galleryApi.ts'
import type { Gallery, InvitationTemplate } from '../types.ts'
import { useGalleryMediaCounts } from '../composables/useGalleryMediaCounts.ts'

const recoveryNeeded = ref(false)
const recoveryNotice = ref('')
const props = defineProps<{ show: boolean; gallery: Gallery }>()
const emit = defineEmits<{
	close: []
	updated: [gallery: Gallery]
}>()

const password = ref('')
const expiresAt = ref('')
const publicUrl = ref(props.gallery.shareToken ? absoluteShareUrl(props.gallery.shareToken) : '')
const publishing = ref(false)
const recipient = ref('')
const invitationMessage = ref('')
const sending = ref(false)
const templates = ref<InvitationTemplate[]>([])
const templatesLoading = ref(false)
const templateSaving = ref(false)
const selectedTemplateId = ref<number | null>(null)
const templateName = ref('')
const qrDataUrl = ref('')
const qrSvg = ref('')
const published = computed(() => publicUrl.value !== '')
useGalleryMediaCounts(computed(() => [props.gallery]), computed(() => props.show))
const mediaAvailable = ref<boolean | null>(null)
let readinessRequest = 0
const publishDisabled = computed(() => publishing.value
	|| (!published.value && mediaAvailable.value !== true))

async function refreshReadiness() {
	if (!props.show) return
	const request = ++readinessRequest
	const id = props.gallery.id
	try {
		const report = await fetchGalleryReadiness(id)
		if (request !== readinessRequest || !props.show || props.gallery.id !== id) return
		mediaAvailable.value = report.checks.find(check => check.code === 'media_available')?.state === 'ready'
	} catch { if (request === readinessRequest && props.show && props.gallery.id === id) mediaAvailable.value = false }
}
watch(() => props.gallery.mediaSummary, () => { void refreshReadiness() })

watch(() => props.gallery, gallery => {
	publicUrl.value = gallery.shareToken ? absoluteShareUrl(gallery.shareToken) : ''
})

watch(publicUrl, async url => {
	qrDataUrl.value = ''
	qrSvg.value = ''
	if (!url) return
	try {
		const qr = await generateClientLinkQr(url)
		if (publicUrl.value === url) {
			qrDataUrl.value = qr.png
			qrSvg.value = qr.svg
		}
	} catch {
		showError(t('proofing_gallery', 'The QR code could not be generated.'))
	}
}, { immediate: true })

watch(() => props.show, async show => {
	if (!show) { readinessRequest++; return }
	mediaAvailable.value = null
	void refreshReadiness()
	recoveryNeeded.value = false
	recoveryNotice.value = ''
	templatesLoading.value = true
	try {
		templates.value = await fetchInvitationTemplates()
	} catch {
		templates.value = []
		showError(t('proofing_gallery', 'Invitation templates could not be loaded.'))
	} finally {
		templatesLoading.value = false
	}
}, { immediate: true })

async function selectTemplate() {
	if (selectedTemplateId.value === null) {
		templateName.value = ''
		return
	}
	const selected = templates.value.find(template => template.id === selectedTemplateId.value)
	if (!selected) return
	templateName.value = selected.name
	try {
		invitationMessage.value = await renderInvitationTemplate(selected.id, props.gallery.id)
	} catch {
		showError(t('proofing_gallery', 'The invitation template could not be applied.'))
	}
}

async function saveTemplate() {
	if (!templateName.value.trim() || !invitationMessage.value.trim()) return
	templateSaving.value = true
	try {
		if (selectedTemplateId.value === null) {
			const template = await createInvitationTemplate(templateName.value, invitationMessage.value)
			templates.value = [...templates.value, template].sort((left, right) => left.name.localeCompare(right.name))
			selectedTemplateId.value = template.id
		} else {
			const template = await updateInvitationTemplate(selectedTemplateId.value, templateName.value, invitationMessage.value)
			templates.value = templates.value.map(item => item.id === template.id ? template : item)
		}
		showSuccess(t('proofing_gallery', 'Invitation template saved.'))
	} catch {
		showError(t('proofing_gallery', 'The invitation template could not be saved. Check its name and placeholders.'))
	} finally {
		templateSaving.value = false
	}
}

async function removeTemplate() {
	if (selectedTemplateId.value === null) return
	const name = templates.value.find(template => template.id === selectedTemplateId.value)?.name ?? ''
	if (!await confirmAction({
		name: t('proofing_gallery', 'Delete template “{name}”?', { name }),
		message: t('proofing_gallery', 'Invitations that were already sent are not affected.'),
		confirmLabel: t('proofing_gallery', 'Delete template'),
		destructive: true,
	})) return
	try {
		await deleteInvitationTemplate(selectedTemplateId.value)
		templates.value = templates.value.filter(template => template.id !== selectedTemplateId.value)
		selectedTemplateId.value = null
		templateName.value = ''
		showSuccess(t('proofing_gallery', 'Invitation template deleted.'))
	} catch {
		showError(t('proofing_gallery', 'The invitation template could not be deleted.'))
	}
}

async function publish(choices?: ShareRecoveryChoices) {
	if (recoveryNeeded.value && !choices) return
	const firstPublication = props.gallery.status !== 'published'
	publishing.value = true
	try {
		const result = await publishGallery(props.gallery.id, {
			password: password.value || null,
			expiresAt: expiresAt.value,
			expectedRevision: props.gallery.revision,
			...choices,
		})
		publicUrl.value = result.url
		password.value = ''
		emit('updated', result.gallery)
		recoveryNeeded.value = false
		recoveryNotice.value = shareRecoveryMessage(result.recovery) ?? ''
		showSuccess(recoveryNotice.value || (firstPublication ? t('proofing_gallery', 'Gallery published. The client link is ready to share.') : t('proofing_gallery', 'Public gallery link updated.')))
	} catch (error) {
		if (missingPublicShare(error)) recoveryNeeded.value = true
		else showError(publicShareError(error, t('proofing_gallery', 'The public link could not be updated.')))
	} finally {
		publishing.value = false
	}
}

async function revoke() {
	const confirmed = await confirmAction({
		name: t('proofing_gallery', 'Stop sharing “{title}”?', { title: props.gallery.title }),
		message: t('proofing_gallery', 'Every client link of this gallery stops working at once and the gallery returns to draft. Publishing again creates new links; the old ones cannot be restored.'),
		confirmLabel: t('proofing_gallery', 'Stop sharing'),
		destructive: true,
	})
	if (!confirmed) return
	try {
		const gallery = await revokeGallery(props.gallery.id)
		publicUrl.value = ''
		recoveryNeeded.value = false
		recoveryNotice.value = ''
		emit('updated', gallery)
		showSuccess(t('proofing_gallery', 'Public link revoked.'))
	} catch {
		showError(t('proofing_gallery', 'The public link could not be revoked.'))
	}
}

async function copyLink() {
	await navigator.clipboard.writeText(publicUrl.value)
	showSuccess(t('proofing_gallery', 'Gallery link copied.'))
}

function downloadQr(kind: 'png' | 'svg') {
	if (qrDataUrl.value) downloadClientLinkQr({ png: qrDataUrl.value, svg: qrSvg.value }, kind, props.gallery.slug)
}

async function sendInvite() {
	sending.value = true
	try {
		await sendInvitation(props.gallery.id, {
			recipient: recipient.value,
			message: invitationMessage.value,
		})
		recipient.value = ''
		invitationMessage.value = ''
		showSuccess(t('proofing_gallery', 'Invitation sent.'))
	} catch {
		showError(t('proofing_gallery', 'The invitation could not be sent.'))
	} finally {
		sending.value = false
	}
}

function absoluteShareUrl(token: string): string {
	return new URL(generateUrl(`/s/${token}`), window.location.origin).toString()
}

function updateOpen(open: boolean) {
	if (!open) emit('close')
}
</script>

<template>
	<NcDialog
		:open="show"
		:name="t('proofing_gallery', 'Share gallery')"
		size="normal"
		@update:open="updateOpen">
		<div class="sharing-dialog">
			<div class="sharing-dialog__title">
				<h2>{{ gallery.title }}</h2>
			</div>

			<section>
				<h3>{{ t('proofing_gallery', 'Public link') }}</h3>
				<p v-if="recoveryNotice" role="status">
					{{ recoveryNotice }}
				</p>
				<PublicShareRecoveryForm v-if="recoveryNeeded"
					:busy="publishing"
					@confirm="publish"
					@cancel="recoveryNeeded = false" />
				<div v-if="published" class="link-field">
					<input :value="publicUrl" readonly :aria-label="t('proofing_gallery', 'Public gallery link')">
					<NcButton @click="copyLink">
						{{ t('proofing_gallery', 'Copy') }}
					</NcButton>
				</div>
				<p v-else class="sharing-dialog__hint">
					{{ gallery.sourceType === 'collection'
						? t('proofing_gallery', 'Publishing creates a standard Nextcloud link protected by an empty collection anchor.')
						: t('proofing_gallery', 'Publishing creates a standard Nextcloud link share for the source folder.') }}
				</p>
				<div v-if="published && qrDataUrl" class="qr-share">
					<img :src="qrDataUrl"
						:alt="t('proofing_gallery', 'QR code for the public gallery link')">
					<div>
						<strong>{{ t('proofing_gallery', 'QR code') }}</strong>
						<p>{{ t('proofing_gallery', 'Generated locally in your browser. The gallery link is not sent to a third party.') }}</p>
						<span>
							<NcButton variant="tertiary" @click="downloadQr('png')">
								{{ t('proofing_gallery', 'Download PNG') }}
							</NcButton>
							<NcButton variant="tertiary" @click="downloadQr('svg')">
								{{ t('proofing_gallery', 'Download SVG') }}
							</NcButton>
						</span>
					</div>
				</div>
			</section>

			<section v-if="!published">
				<h3>{{ t('proofing_gallery', 'Protection and delivery') }}</h3>
				<div class="sharing-fields">
					<label class="sharing-field">
						<span>{{ t('proofing_gallery', 'Password (optional)') }}</span>
						<input id="proofing-gallery-share-password"
							v-model="password"
							name="password"
							type="password"
							autocomplete="new-password">
					</label>
					<label class="sharing-field">
						<span>{{ t('proofing_gallery', 'Expires on (optional)') }}</span>
						<input id="proofing-gallery-share-expiry"
							v-model="expiresAt"
							name="expiresAt"
							type="date">
					</label>
				</div>
				<div class="delivery-summary">
					<strong>{{ t('proofing_gallery', 'Downloads') }}</strong>
					<span>{{ downloadScopeLabels()[gallery.settings.delivery.downloadScope] }}</span>
					<small>{{ t('proofing_gallery', 'Change downloads in the Share workspace.') }}</small>
				</div>
				<p v-if="mediaAvailable !== true" class="sharing-dialog__hint">
					{{ mediaAvailable === null || gallery.mediaSummary.countState !== 'ready'
						? t('proofing_gallery', 'Checking media availability…')
						: t('proofing_gallery', 'Add at least one available image or video before publishing.') }}
				</p>
				<NcButton variant="primary" :disabled="publishDisabled" @click="publish()">
					{{ publishing ? t('proofing_gallery', 'Publishing…') : t('proofing_gallery', 'Publish gallery') }}
				</NcButton>
			</section>
			<section v-else>
				<h3>{{ t('proofing_gallery', 'Protection and delivery') }}</h3>
				<p class="sharing-dialog__hint">
					{{ t('proofing_gallery', 'Password, expiry date and downloads are set for each link in the Share workspace.') }}
				</p>
				<div class="sharing-dialog__actions">
					<NcButton variant="secondary" :href="`#gallery/${gallery.id}/share`" @click="updateOpen(false)">
						{{ t('proofing_gallery', 'Manage links') }}
					</NcButton>
				</div>
			</section>
			<section v-if="published">
				<h3>{{ t('proofing_gallery', 'Email invitation') }}</h3>
				<div class="template-fields">
					<label>
						<span>{{ t('proofing_gallery', 'Message template') }}</span>
						<select v-model="selectedTemplateId" :disabled="templatesLoading" @change="selectTemplate">
							<option :value="null">{{ templatesLoading ? t('proofing_gallery', 'Loading…') : t('proofing_gallery', 'New template') }}</option>
							<option v-for="template in templates" :key="template.id" :value="template.id">{{ template.name }}</option>
						</select>
					</label>
					<StudioTextField id="proofing-gallery-template-name"
						v-model="templateName"
						:label="t('proofing_gallery', 'Template name')" />
				</div>
				<StudioTextField id="proofing-gallery-recipient"
					v-model="recipient"
					name="recipient"
					type="email"
					autocomplete="email"
					:label="t('proofing_gallery', 'Recipient email')" />
				<StudioTextField id="proofing-gallery-invitation-message"
					v-model="invitationMessage"
					multiline
					name="message"
					:label="t('proofing_gallery', 'Personal message (optional)')" />
				<p class="sharing-dialog__hint">
					{{ t('proofing_gallery', 'Available placeholders: {gallery}, {owner}, {url}. The applied message remains editable.') }}
				</p>
				<p v-if="recipient.trim()" class="sharing-dialog__hint">
					{{ t('proofing_gallery', 'The email will send this gallery link to {recipient}. The link keeps its current permissions and expiry.', { recipient }) }}
				</p>
				<div class="template-actions">
					<NcButton :disabled="!templateName.trim() || !invitationMessage.trim() || templateSaving" @click="saveTemplate">
						{{ templateSaving ? t('proofing_gallery', 'Saving…') : selectedTemplateId === null ? t('proofing_gallery', 'Save as template') : t('proofing_gallery', 'Update template') }}
					</NcButton>
					<NcButton v-if="selectedTemplateId !== null"
						class="studio-button--danger"
						variant="tertiary"
						@click="removeTemplate">
						{{ t('proofing_gallery', 'Delete template') }}
					</NcButton>
				</div>
				<NcButton :disabled="!recipient || sending" @click="sendInvite">
					{{ sending ? t('proofing_gallery', 'Sending…') : t('proofing_gallery', 'Send invitation') }}
				</NcButton>
			</section>
			<section v-if="published" class="sharing-dialog__stop">
				<p class="sharing-dialog__hint">
					{{ t('proofing_gallery', 'Stopping sharing turns off every client link and returns the gallery to draft.') }}
				</p>
				<NcButton class="studio-button--danger" variant="tertiary" @click="revoke">
					{{ t('proofing_gallery', 'Stop sharing…') }}
				</NcButton>
			</section>
		</div>
	</NcDialog>
</template>

<style scoped>
.sharing-dialog {
	padding: 30px;
}

.sharing-dialog__title {
	margin-bottom: 24px;
}

.sharing-dialog h2 {
	margin: 0;
	font-size: 20px;
	font-weight: 600;
}

.sharing-dialog section {
	display: grid;
	gap: 12px;
	padding: 20px 0;
	border-top: 1px solid var(--color-border);
}

.sharing-dialog h3 {
	margin: 0;
	font-size: 14px;
}

.sharing-dialog__actions { display: flex; flex-wrap: wrap; gap: 8px; }

.sharing-dialog__stop {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 8px 16px;
	padding-block-start: 16px;
	border-block-start: 1px solid var(--color-border);
}

.sharing-dialog__hint {
	margin: 0;
	color: var(--color-text-maxcontrast);
	line-height: 1.5;
}

.link-field {
	display: flex;
	gap: 8px;
}

.link-field input {
	min-width: 0;
	flex: 1;
	padding: 9px 11px;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: 8px;
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.qr-share {
	display: grid;
	grid-template-columns: 116px 1fr;
	gap: 16px;
	align-items: center;
	padding: 12px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
}

.qr-share img {
	display: block;
	width: 116px;
	height: 116px;
}

.qr-share p {
	margin: 4px 0 10px;
	color: var(--color-text-maxcontrast);
}

.qr-share span {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
}

.sharing-fields {
	display: grid;
	grid-template-columns: 1fr 1fr;
	align-items: end;
	gap: 8px;
}

.template-fields {
	display: grid;
	grid-template-columns: 1fr 1fr;
	gap: 8px;
}

.template-fields label {
	display: flex;
	flex-direction: column;
	gap: 4px;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.template-fields select {
	min-height: 44px;
	padding: 8px 10px;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: 8px;
	background: var(--color-main-background);
	color: var(--color-main-text);
}

.template-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.sharing-field {
	display: flex;
	flex-direction: column;
	gap: 4px;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.sharing-field input {
	box-sizing: border-box;
	width: 100%;
	min-width: 0;
	min-height: 44px;
	padding: 8px 10px;
	border: 1px solid var(--color-border-maxcontrast);
	border-radius: 8px;
	background: var(--color-main-background);
	color: var(--color-main-text);
}

.delivery-summary {
	display: grid;
	grid-template-columns: minmax(120px, auto) 1fr;
	gap: 3px 16px;
	padding: 12px 0;
	border-block: 1px solid var(--color-border);
}

.delivery-summary small {
	grid-column: 2;
	color: var(--color-text-maxcontrast);
}

@media (max-width: 600px) {
	.sharing-dialog {
		padding: 20px;
	}

	.sharing-fields {
		grid-template-columns: 1fr;
	}

	.template-fields {
		grid-template-columns: 1fr;
	}

	.qr-share {
		grid-template-columns: 84px 1fr;
	}

	.qr-share img {
		width: 84px;
		height: 84px;
	}
}
</style>
