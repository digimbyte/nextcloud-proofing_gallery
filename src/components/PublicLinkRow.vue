<script setup lang="ts">
import { t } from '../l10n.ts'
import NcButton from '@nextcloud/vue/components/NcButton'
import { computed } from 'vue'
import ArrowRightIcon from 'vue-material-design-icons/ArrowRight.vue'
import CalendarClockIcon from 'vue-material-design-icons/CalendarClock.vue'
import ContentCopyIcon from 'vue-material-design-icons/ContentCopy.vue'
import ClientLinkAddress from './ClientLinkAddress.vue'
import DownloadIcon from 'vue-material-design-icons/Download.vue'
import LockOutlineIcon from 'vue-material-design-icons/LockOutline.vue'
import PencilIcon from 'vue-material-design-icons/Pencil.vue'
import PinIcon from 'vue-material-design-icons/Pin.vue'
import UploadIcon from 'vue-material-design-icons/Upload.vue'

import { formatDate, isOverdue } from '../domain/dateFormat.ts'
import { downloadScopeLabels as scopeLabels } from '../domain/downloadScopeLabels.ts'
import type { GalleryReviewArea, GalleryWorkspace } from '../domain/gallerySettingsOptions.ts'
import type { Gallery, GalleryPublicLink } from '../types.ts'
import GalleryActionsMenu from './GalleryActionsMenu.vue'

const props = defineProps<{ link: GalleryPublicLink; gallery: Gallery; collaboration: boolean }>()
const emit = defineEmits<{
	copy: []; edit: []; activate: []; qr: []; 'add-domain': []; 'remove-domain': []; 'copy-domain': []; 'make-primary': []; revoke: []
	navigate: [workspace: GalleryWorkspace, linkId?: number, area?: GalleryReviewArea]
}>()

const downloadScopeLabels = scopeLabels()
const reviewStatusLabels: Record<string, string> = {
	awaiting_feedback: t('proofing_gallery', 'Review open'),
	submitted: t('proofing_gallery', 'Submitted for decision'),
	changes_requested: t('proofing_gallery', 'Changes requested'),
	approved: t('proofing_gallery', 'Approved'),
}

const state = computed<'active' | 'expired' | 'missing' | 'suspended' | 'revoked' | 'inactive'>(() => {
	const link = props.link
	if (link.status === 'active' && link.shareMissing) return 'missing'
	if (link.status === 'active') return link.expired ? 'expired' : 'active'
	return link.status
})

const stateLabel = computed(() => ({
	active: t('proofing_gallery', 'Active'),
	expired: t('proofing_gallery', 'Expired'),
	missing: t('proofing_gallery', 'Not reachable'),
	suspended: t('proofing_gallery', 'Suspended'),
	revoked: t('proofing_gallery', 'Revoked'),
	inactive: t('proofing_gallery', 'Not active yet'),
})[state.value])

// A link already named "Primary link" keeps only the pin; the word stays for screen readers.
const primaryNamed = computed(() => props.link.name.toLocaleLowerCase().includes(t('proofing_gallery', 'Primary').toLocaleLowerCase()))
const reachable = computed(() => props.link.status === 'active' && !props.link.expired && !props.link.shareMissing)

const scope = computed(() => {
	const link = props.link
	const folders = link.scopeMode === 'empty'
		? t('proofing_gallery', 'No folders shared')
		: link.allowedRoots?.length ? link.allowedRoots.map(root => root || t('proofing_gallery', 'Main folder')).join(' + ') : (link.startPath || t('proofing_gallery', 'Main folder'))
	const areas = [
		link.feedbackPolicyMode === 'custom' ? t('proofing_gallery', 'feedback') : null,
		link.permissionsPolicyMode === 'custom' ? t('proofing_gallery', 'permissions') : null,
		link.navigationPolicyMode === 'custom' ? t('proofing_gallery', 'navigation') : null,
	].filter((area): area is string => area !== null)
	const policy = areas.length === 0 ? t('proofing_gallery', 'Follows the gallery settings') : t('proofing_gallery', 'Own settings for {areas}', { areas: areas.join(', ') })
	return [folders, link.viewMode === 'recursive' ? t('proofing_gallery', 'Includes subfolders') : t('proofing_gallery', 'Folder view'), policy].join(' · ')
})

const expiryLabel = computed(() => props.link.expiresAt
	? (props.link.expired ? t('proofing_gallery', 'Expired {date}', { date: formatDate(props.link.expiresAt) }) : t('proofing_gallery', 'Expires {date}', { date: formatDate(props.link.expiresAt) }))
	: '')
const reviewOverdue = computed(() => (props.link.review.current?.status ?? 'awaiting_feedback') === 'awaiting_feedback' && isOverdue(props.link.reviewDueDate))
</script>

<template>
	<article :class="{ 'is-revoked': link.status === 'revoked' }"
		:data-client-link-id="link.id"
		:data-status="state"
		:aria-label="link.name"
		tabindex="-1">
		<div class="link-row__name">
			<h3>{{ link.name }}</h3>
			<span v-if="link.primary" class="link-card__primary" :title="t('proofing_gallery', 'Primary link: the gallery address clients already know')"><PinIcon :size="14" aria-hidden="true" /><span :class="{ 'hidden-visually': primaryNamed }">{{ t('proofing_gallery', 'Primary') }}</span></span>
			<p class="link-row__scope">
				{{ scope }}
			</p>
		</div>
		<ClientLinkAddress v-if="link.url && link.status !== 'revoked'" class="link-row__token" :url="link.url" />
		<span v-else class="link-row__token link-row__token--gone" />
		<ul class="link-row__guards" :aria-label="t('proofing_gallery', 'Access for this link')">
			<li v-if="link.passwordProtected" :title="t('proofing_gallery', 'Password protected')">
				<LockOutlineIcon :size="16" aria-hidden="true" /><span class="hidden-visually">{{ t('proofing_gallery', 'Password protected') }}</span>
			</li>
			<li v-if="link.expiresAt && !link.shareMissing" :data-tone="link.expired ? 'warning' : undefined" :title="expiryLabel">
				<CalendarClockIcon :size="16" aria-hidden="true" /><span class="hidden-visually">{{ expiryLabel }}</span>
			</li>
			<li v-if="link.policy.downloadScope !== 'none'" :title="downloadScopeLabels[link.policy.downloadScope]">
				<DownloadIcon :size="16" aria-hidden="true" /><span class="hidden-visually">{{ downloadScopeLabels[link.policy.downloadScope] }}</span>
			</li>
			<li v-if="link.policy.upload" :title="t('proofing_gallery', 'Guest uploads')">
				<UploadIcon :size="16" aria-hidden="true" /><span class="hidden-visually">{{ t('proofing_gallery', 'Guest uploads') }}</span>
			</li>
		</ul>
		<span class="link-card__status" :data-status="state">{{ stateLabel }}</span>
		<div class="link-row__actions">
			<NcButton v-if="reachable"
				variant="tertiary"
				:aria-label="t('proofing_gallery', 'Copy link')"
				:title="t('proofing_gallery', 'Copy link')"
				@click="emit('copy')">
				<template #icon>
					<ContentCopyIcon :size="18" />
				</template>
			</NcButton>
			<NcButton v-if="link.status === 'active' || link.status === 'inactive'"
				variant="tertiary"
				:aria-label="t('proofing_gallery', 'Edit')"
				:title="t('proofing_gallery', 'Edit')"
				@click="emit('edit')">
				<template #icon>
					<PencilIcon :size="18" />
				</template>
			</NcButton>
			<GalleryActionsMenu v-if="link.status === 'inactive'" :label="t('proofing_gallery', 'More actions for {name}', { name: link.name })">
				<button role="menuitem"
					type="button"
					data-tone="danger"
					@click="emit('revoke')">
					{{ t('proofing_gallery', 'Remove link') }}
				</button>
			</GalleryActionsMenu>
			<GalleryActionsMenu v-if="link.status === 'active'" :label="t('proofing_gallery', 'More actions for {name}', { name: link.name })">
				<button v-if="reachable"
					role="menuitem"
					type="button"
					@click="emit('qr')">
					{{ t('proofing_gallery', 'Show QR code') }}
				</button>
				<a v-if="reachable" role="menuitem" :href="`mailto:?subject=${encodeURIComponent(gallery.title)}&body=${encodeURIComponent(link.url ?? '')}`">{{ t('proofing_gallery', 'Send by email') }}</a>
				<button v-if="!link.customDomain"
					role="menuitem"
					type="button"
					@click="emit('add-domain')">
					{{ t('proofing_gallery', 'Use a custom domain') }}
				</button>
				<button v-if="!link.primary"
					role="menuitem"
					type="button"
					@click="emit('make-primary')">
					{{ t('proofing_gallery', 'Make primary link') }}
				</button>
				<button v-if="!link.primary"
					role="menuitem"
					type="button"
					data-tone="danger"
					@click="emit('revoke')">
					{{ t('proofing_gallery', 'Revoke link') }}
				</button>
			</GalleryActionsMenu>
		</div>
		<div v-if="link.reviewEnabled || (collaboration && (link.policy.selections || link.policy.upload))" class="link-row__extra">
			<p v-if="link.reviewEnabled" class="link-card__review">
				{{ t('proofing_gallery', 'Review round {round}: {status}', { round: link.review.current?.round ?? 1, status: reviewStatusLabels[link.review.current?.status ?? 'awaiting_feedback'] ?? link.review.current?.status ?? '' }) }}<template v-if="link.reviewDueDate">
					· {{ t('proofing_gallery', 'Due {date}', { date: formatDate(link.reviewDueDate) }) }}<strong v-if="reviewOverdue" class="link-card__overdue"> · {{ t('proofing_gallery', 'Overdue') }}</strong>
				</template>
			</p>
			<nav v-if="collaboration && (link.reviewEnabled || link.policy.selections || link.policy.upload)" class="link-card__jumps" :aria-label="t('proofing_gallery', 'Results from this link')">
				<button v-if="link.reviewEnabled" type="button" @click="emit('navigate', 'review', link.id)">
					{{ t('proofing_gallery', 'Review round') }}<ArrowRightIcon :size="16" aria-hidden="true" />
				</button>
				<button v-if="link.policy.selections && gallery.permissions.role === 'owner'" type="button" @click="emit('navigate', 'review', link.id, 'selections')">
					{{ t('proofing_gallery', 'Selections') }}<ArrowRightIcon :size="16" aria-hidden="true" />
				</button>
				<button v-if="link.policy.upload" type="button" @click="emit('navigate', 'review', link.id, 'inbox')">
					{{ t('proofing_gallery', 'Uploads') }}<ArrowRightIcon :size="16" aria-hidden="true" />
				</button>
			</nav>
		</div>
		<div v-if="link.customDomain" class="link-domain" :data-status="link.customDomain.status">
			<div><strong>{{ link.customDomain.domain }}</strong><span>{{ link.customDomain.status === 'verified' ? t('proofing_gallery', 'Verified HTTPS domain') : t('proofing_gallery', 'Waiting for DNS and administrator verification') }}</span></div>
			<code v-if="link.customDomain.status === 'pending'">{{ link.customDomain.verificationName }} TXT {{ link.customDomain.verificationValue }}</code>
			<NcButton v-if="link.customDomain.status === 'pending'" variant="tertiary" @click="emit('copy-domain')">
				{{ t('proofing_gallery', 'Copy DNS record') }}
			</NcButton>
			<NcButton variant="tertiary" class="studio-button--danger" @click="emit('remove-domain')">
				{{ t('proofing_gallery', 'Remove domain') }}
			</NcButton>
		</div>
		<p v-if="link.status === 'inactive'" class="link-card__repair">
			{{ gallery.status === 'published'
				? t('proofing_gallery', 'Copied with its settings from another gallery. It gets a new address when you activate it.')
				: t('proofing_gallery', 'Copied with its settings from another gallery. Publish this gallery, then activate the link to give it a new address.') }}
			<NcButton v-if="gallery.status === 'published'" variant="secondary" @click="emit('activate')">
				{{ t('proofing_gallery', 'Activate link') }}
			</NcButton>
		</p>
		<p v-if="link.shareMissing" class="link-card__repair">
			{{ t('proofing_gallery', 'Nextcloud removed this link’s share, for example after it expired. Clients see “not found” until you set it up again.') }}
			<NcButton v-if="gallery.status !== 'archived'" variant="secondary" @click="emit('edit')">
				{{ t('proofing_gallery', 'Set up link again') }}
			</NcButton>
		</p>
		<p v-if="link.status === 'suspended' && link.scopeMode === 'empty'" class="link-card__repair">
			{{ t('proofing_gallery', 'Folder access is disabled. Choose valid folders to reactivate this link.') }}
			<NcButton v-if="gallery.status !== 'archived'" variant="secondary" @click="emit('edit')">
				{{ t('proofing_gallery', 'Repair folder access') }}
			</NcButton>
			<NcButton v-if="!link.primary && gallery.status !== 'archived'" variant="error" @click="emit('revoke')">
				{{ t('proofing_gallery', 'Revoke') }}
			</NcButton>
		</p>
	</article>
</template>

<style src="./styles/PublicLinkRow.css"></style>
