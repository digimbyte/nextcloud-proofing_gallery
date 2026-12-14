<script setup lang="ts">
import { n, t } from '../l10n.ts'
import { computed, defineAsyncComponent, reactive } from 'vue'
import CheckIcon from 'vue-material-design-icons/Check.vue'
import PlayIcon from 'vue-material-design-icons/Play.vue'

import { groupLabel } from '../domain/publicGalleryMedia.ts'
import type { CollaborationState, MediaItem } from '../publicTypes.ts'
import ProgressiveImage from './ProgressiveImage.vue'
import VirtualMediaGrid from './VirtualMediaGrid.vue'
import CommentBadge from './CommentBadge.vue'
import { commentBadgeActionLabel, commentBadgeLabel, commentBadgeText } from '../domain/commentBadges.ts'
import type { CommentBadges } from '../domain/commentBadges.ts'

const PublicMediaListDetails = defineAsyncComponent(() => import('./PublicMediaListDetails.vue'))

const props = defineProps<{
	items: MediaItem[]
	layout: 'grid' | 'masonry' | 'list'
	minItemWidth: number
	targetRowHeight: number
	gap: number
	dimensions: Record<number, { width: number; height: number }>
	scrollElement: HTMLElement | null
	trackVisible: boolean
	continuous: boolean
	leadPhotoId?: number
	showFilenames: boolean
	grouped: boolean
	likes?: CollaborationState['likes']
	commentBadges?: CommentBadges
	selectedIds: number[]
	selecting: boolean
	previewUrl: (item: MediaItem) => string
}>()

// Videos show a poster when Nextcloud can render one (Movie preview provider); otherwise the play badge stands alone.
const missingPosters = reactive(new Set<number>())
const emit = defineEmits<{
	open: [item: MediaItem, event: MouseEvent]
	select: [item: MediaItem]
	dimensions: [item: MediaItem, event: Event]
	'visible-items': [items: MediaItem[]]
}>()

// With file names hidden, screen readers hear the photo's position instead of its camera file name.
const photoPositions = computed(() => new Map(props.items.filter(item => !item.folder).map((item, index, photos) => [item.id, { n: index + 1, total: photos.length }])))
function photoName(item: MediaItem, verb: 'open' | 'choose'): string {
	const position = photoPositions.value.get(item.id)
	if (props.showFilenames || !position) return verb === 'open' ? t('proofing_gallery', 'Open {name}', { name: item.name }) : t('proofing_gallery', 'Choose {name}', { name: item.name })
	const values = { position: position.n, count: position.total }
	return verb === 'open' ? t('proofing_gallery', 'Open photo {position} of {count}', values) : t('proofing_gallery', 'Choose photo {position} of {count}', values)
}
function mediaAccessibleName(item: MediaItem): string {
	// In selection mode a tap toggles the photo, so the button says so.
	const action = item.folder ? t('proofing_gallery', 'Open folder {name}', { name: item.name }) : photoName(item, props.selecting ? 'choose' : 'open')
	const count = props.likes?.[item.id]?.count ?? 0
	const likes = count ? `${action}. ${n('proofing_gallery', '%n like', '%n likes', count)}` : action
	const comments = props.commentBadges?.[item.id]
	if (count && comments?.count) return `${action} ${count} ${commentBadgeText(comments.count)}. ${n('proofing_gallery', '%n like', '%n likes', count)}. ${commentBadgeLabel(comments, item.folder)}`
	return commentBadgeActionLabel(likes, comments, item.folder)
}

function startsGroup(item: MediaItem, index: number): boolean {
	return props.grouped && (index === 0 || props.items[index - 1]?.group !== item.group)
}
</script>

<template>
	<VirtualMediaGrid
		class="media-grid"
		:class="`media-grid--${layout}`"
		:items="items"
		:mode="layout"
		:min-item-width="minItemWidth"
		:target-row-height="targetRowHeight"
		photographic
		:gap="gap"
		:item-dimensions="dimensions"
		:scroll-element="scrollElement"
		:track-visible="trackVisible"
		:aria-label="t('proofing_gallery', 'Gallery files')"
		@visible-items="emit('visible-items', $event)">
		<template #default="{ item, index }">
			<article
				class="media-tile"
				:class="{ 'media-tile--folder': item.folder, 'media-tile--selected': selectedIds.includes(item.id), 'media-tile--lead': item.id === leadPhotoId, 'media-tile--comments': (commentBadges?.[item.id]?.count ?? 0) > 0 }">
				<span v-if="startsGroup(item, index)" class="media-tile__group">{{ groupLabel(item.group) }}</span>
				<button
					class="media-tile__open"
					type="button"
					:aria-label="mediaAccessibleName(item)"
					:data-media-name="item.folder ? undefined : item.name"
					:aria-pressed="selecting && !item.folder ? selectedIds.includes(item.id) : undefined"
					@click="emit('open', item, $event)">
					<ProgressiveImage
						v-if="item.mimeType.startsWith('image/')"
						:src="previewUrl(item)"
						class="media-tile__image"
						direct
						:instant="continuous"
						fetch-priority="low"
						:priority="item.id === leadPhotoId"
						@load="emit('dimensions', item, $event)" />
					<span v-else-if="item.folder" class="media-tile__folder" aria-hidden="true" />
					<template v-else>
						<ProgressiveImage v-if="item.mimeType.startsWith('video/') && !missingPosters.has(item.id)"
							:src="previewUrl(item)"
							class="media-tile__image"
							direct
							fetch-priority="low"
							@error="missingPosters.add(item.id)" />
						<!-- Without a poster the tile still reads as a video, not as an empty frame. -->
						<span v-if="missingPosters.has(item.id)" class="media-tile__video-fallback" aria-hidden="true">{{ t('proofing_gallery', 'Video') }}</span>
						<span class="media-tile__video" :class="{ 'media-tile__video--poster': !missingPosters.has(item.id) }" aria-hidden="true"><PlayIcon :size="22" /></span>
					</template>
					<span v-if="layout === 'list'" class="media-tile__details" aria-hidden="true">
						<strong v-if="item.folder || showFilenames">{{ item.name }}</strong>
						<span><PublicMediaListDetails :item="item" :dimensions="dimensions" /></span>
					</span>
					<span v-else-if="item.folder || showFilenames" class="media-tile__name" aria-hidden="true">
						{{ item.name }}
					</span>
					<span
						v-if="!item.folder && likes?.[item.id]?.count"
						class="media-tile__likes"
						aria-hidden="true">
						♥ {{ likes[item.id].count }}
					</span>
					<CommentBadge :summary="commentBadges?.[item.id]" :folder="item.folder" />
				</button>
				<button
					v-if="selecting && !item.folder"
					class="media-tile__select"
					:class="{ 'media-tile__select--active': selectedIds.includes(item.id) }"
					type="button"
					:aria-checked="selectedIds.includes(item.id)"
					role="checkbox"
					:aria-label="photoName(item, 'choose')"
					@click="emit('select', item)">
					<CheckIcon v-if="selectedIds.includes(item.id)" :size="18" aria-hidden="true" />
				</button>
			</article>
		</template>
	</VirtualMediaGrid>
</template>

<style scoped src="./styles/PublicPhotoGrid.css"></style>
