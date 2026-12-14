<script setup lang="ts">
import CommentOutlineIcon from 'vue-material-design-icons/CommentOutline.vue'
import { commentBadgeLabel, commentBadgeText } from '../domain/commentBadges.ts'
import type { CommentBadgeSummary } from '../domain/commentBadges.ts'

defineProps<{ summary?: CommentBadgeSummary; folder?: boolean }>()
</script>

<template>
	<span v-if="summary && summary.count > 0"
		class="comment-badge"
		:class="{ 'comment-badge--unread': summary.hasUnread }"
		:title="commentBadgeLabel(summary, folder)"
		:aria-label="commentBadgeLabel(summary, folder)"
		role="img">
		<CommentOutlineIcon :size="30" aria-hidden="true" />
		<span class="comment-badge__count" aria-hidden="true">{{ ' ' + commentBadgeText(summary.count) }}</span>
	</span>
</template>

<style scoped>
.comment-badge { position: absolute; z-index: 1; inset-inline-end: 8px; bottom: 8px; display: grid; width: 36px; height: 34px; place-items: center; border: 1px solid var(--gallery-border, var(--color-border)); border-radius: 6px; background: var(--gallery-surface-raised, var(--color-background-dark)); color: var(--gallery-text, var(--color-main-text)); font-size: 11px; font-weight: 650; line-height: 1; pointer-events: auto; }

.comment-badge--unread { background: var(--gallery-accent, var(--color-primary-element)); color: var(--ion-color-primary-contrast, var(--color-primary-element-text)); }

.comment-badge__count { position: absolute; top: 9px; inset-inline: 5px; text-align: center; font-variant-numeric: tabular-nums; }
</style>
