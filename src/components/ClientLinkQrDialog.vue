<script setup lang="ts">
import { showError, showSuccess } from '@nextcloud/dialogs'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcDialog from '@nextcloud/vue/components/NcDialog'
import { ref, watch } from 'vue'

import { t } from '../l10n.ts'
import { downloadClientLinkQr, generateClientLinkQr } from '../services/qrCode.ts'
import type {ClientLinkQr} from '../services/qrCode.ts'
import ClientLinkAddress from './ClientLinkAddress.vue'

// The one QR dialog for a client link: from the gallery list, the gallery overview and Share.
const props = defineProps<{ url: string | null; title: string; basename?: string }>()
const emit = defineEmits<{ close: [] }>()
const qr = ref<ClientLinkQr | null>(null)

watch(() => props.url, async url => {
	qr.value = null
	if (!url) return
	try {
		const generated = await generateClientLinkQr(url)
		if (props.url === url) qr.value = generated
	} catch {
		showError(t('proofing_gallery', 'The QR code could not be generated.'))
		emit('close')
	}
}, { immediate: true })

async function copy() {
	if (!props.url) return
	try {
		await navigator.clipboard.writeText(props.url)
		showSuccess(t('proofing_gallery', 'Client link copied'))
	} catch {
		showError(t('proofing_gallery', 'The link could not be copied.'))
	}
}
</script>

<template>
	<NcDialog v-if="url"
		:open="true"
		size="small"
		:name="t('proofing_gallery', 'QR code for {title}', { title })"
		@update:open="open => { if (!open) emit('close') }">
		<div class="client-link-qr">
			<img v-if="qr" :src="qr.png" :alt="t('proofing_gallery', 'QR code for the public gallery link')">
			<span v-else class="client-link-qr__placeholder" aria-hidden="true" />
			<ClientLinkAddress :url="url" />
			<p>{{ t('proofing_gallery', 'Generated locally in your browser. The gallery link is not sent to a third party.') }}</p>
			<div class="client-link-qr__actions">
				<NcButton variant="secondary" @click="copy">
					{{ t('proofing_gallery', 'Copy link') }}
				</NcButton>
				<NcButton variant="secondary" :disabled="!qr" @click="qr && downloadClientLinkQr(qr, 'png', basename ?? '')">
					{{ t('proofing_gallery', 'Download PNG') }}
				</NcButton>
				<NcButton variant="secondary" :disabled="!qr" @click="qr && downloadClientLinkQr(qr, 'svg', basename ?? '')">
					{{ t('proofing_gallery', 'Download SVG') }}
				</NcButton>
			</div>
		</div>
	</NcDialog>
</template>

<style scoped>
.client-link-qr { display: grid; justify-items: center; gap: 12px; padding-block: 4px 8px; text-align: center; }

.client-link-qr img, .client-link-qr__placeholder { width: min(240px, 70vw); aspect-ratio: 1; border-radius: 8px; background: #fff; }

.client-link-qr__placeholder { background: var(--studio-surface-raised, var(--color-background-dark)); }

.client-link-qr > a { max-width: 100%; }

.client-link-qr p { max-width: 36ch; margin: 0; color: var(--studio-muted, var(--color-text-maxcontrast)); font-size: 13px; }

.client-link-qr__actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; }
</style>
