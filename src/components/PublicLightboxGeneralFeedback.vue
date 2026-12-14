<script setup lang="ts">
import { n, t } from '../l10n.ts'
import { computed } from 'vue'
import CloseIcon from 'vue-material-design-icons/Close.vue'
import SendIcon from 'vue-material-design-icons/Send.vue'
import StarIcon from 'vue-material-design-icons/Star.vue'
import StarOutlineIcon from 'vue-material-design-icons/StarOutline.vue'

import type { GallerySettings } from '../domain/gallerySettings.ts'
import type { CollaborationState, MediaItem } from '../publicTypes.ts'
import PublicLightboxComments from './PublicLightboxComments.vue'

type Comment = CollaborationState['comments'][number]

const props = defineProps<{
	readOnly?: boolean
	item: MediaItem
	settings: GallerySettings
	collaboration: CollaborationState | null
	activeGuestRating: Pick<CollaborationState['ratings'][number], 'rating' | 'pick'>
	comments: CollaborationState['comments']
	annotationNumbers: Map<number, number[]>
	editingCommentId: number | null
	editingCommentBody: string
}>()
const commentBody = defineModel<string>('commentBody', { required: true })
const emit = defineEmits<{
	'set-rating': [rating: number, pick?: 'none' | 'pick' | 'reject']
	'submit-comment': []
	'update:editing-comment-body': [value: string]
	edit: [comment: Comment]
	save: [commentId: number]
	'cancel-edit': []
	delete: [commentId: number]
}>()
// Guests see only their own sent selections that contain this photo; exports and other guests' lists stay in the Studio.
const ownSelections = computed(() => (props.collaboration?.selections ?? []).filter(selection => selection.mine && selection.fileIds.includes(props.item.id)))
const orderedComments = computed(() => [...props.comments].sort((left, right) => right.createdAt - left.createdAt || right.id - left.id))
</script>

<template>
	<div v-if="collaboration?.guest && (settings.review.ratings || settings.review.pick)" class="guest-rating" :aria-label="t('proofing_gallery', 'Your private rating')">
		<div v-if="settings.review.ratings" class="guest-rating__stars">
			<span>{{ t('proofing_gallery', 'Your private rating') }}</span>
			<button v-for="rating in 6"
				:key="rating - 1"
				type="button"
				:aria-pressed="activeGuestRating.rating === rating - 1"
				:aria-label="n('proofing_gallery', '%n star', '%n stars', rating - 1)"
				@click="emit('set-rating', rating - 1)">
				<CloseIcon v-if="rating === 1" :size="16" />
				<StarIcon v-else-if="activeGuestRating.rating >= rating - 1" class="guest-star--filled" :size="18" />
				<StarOutlineIcon v-else :size="18" />
			</button>
		</div>
		<div v-if="settings.review.pick" class="guest-rating__decision">
			<button type="button" :aria-pressed="activeGuestRating.pick === 'pick'" @click="emit('set-rating', activeGuestRating.rating, activeGuestRating.pick === 'pick' ? 'none' : 'pick')">
				{{ t('proofing_gallery', 'Keep') }}
			</button>
			<button type="button" :aria-pressed="activeGuestRating.pick === 'reject'" @click="emit('set-rating', activeGuestRating.rating, activeGuestRating.pick === 'reject' ? 'none' : 'reject')">
				{{ t('proofing_gallery', 'Set aside') }}
			</button>
		</div>
		<small>{{ t('proofing_gallery', 'Only you and the gallery owner can see this rating.') }}</small>
	</div>
	<form v-if="settings.review.comments && !readOnly" class="comment-form" @submit.prevent="emit('submit-comment')">
		<textarea v-model="commentBody"
			name="comment"
			required
			maxlength="5000"
			:placeholder="t('proofing_gallery', 'Write a comment…')"
			:aria-label="t('proofing_gallery', 'Comment')" />
		<button type="submit" :aria-label="t('proofing_gallery', 'Comment')" :title="t('proofing_gallery', 'Comment')">
			<SendIcon :size="18" aria-hidden="true" />
		</button>
	</form>
	<p v-if="settings.review.comments && comments.length === 0" class="feedback-comments-empty">
		{{ t('proofing_gallery', 'No comments yet.') }}
	</p>
	<PublicLightboxComments v-if="settings.review.comments"
		:editing-comment-body="editingCommentBody"
		:comments="orderedComments"
		:read-only="readOnly"
		:annotation-numbers="annotationNumbers"
		:selected-comment-id="null"
		:editing-comment-id="editingCommentId"
		@edit="emit('edit', $event)"
		@save="emit('save', $event)"
		@update:editing-comment-body="emit('update:editing-comment-body', $event)"
		@cancel-edit="emit('cancel-edit')"
		@delete="emit('delete', $event)" />
	<section v-if="ownSelections.length" class="saved-selections">
		<h2>{{ t('proofing_gallery', 'In your sent selections') }}</h2>
		<article v-for="selection in ownSelections" :key="selection.id">
			<strong>{{ selection.name }}</strong>
			<small>{{ n('proofing_gallery', '%n photo', '%n photos', selection.fileIds.length) }}</small>
			<p v-if="selection.message">
				{{ selection.message }}
			</p>
		</article>
	</section>
</template>

<style scoped src="./styles/PublicLightboxGeneralFeedback.css"></style>
