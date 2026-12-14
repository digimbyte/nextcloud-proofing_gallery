<script setup lang="ts">
import { IonButton } from '@ionic/vue'
import { t } from '../l10n.ts'

defineProps<{ loading?: boolean; error?: boolean; more?: boolean }>()
defineEmits<{ retry: []; more: [] }>()
</script>

<template>
	<div v-if="loading || error || more" class="feedback-load-status">
		<p v-if="loading" role="status">
			{{ t('proofing_gallery', 'Loading comments') }}
		</p>
		<template v-else-if="error">
			<p role="alert">
				{{ t('proofing_gallery', 'Comments could not be loaded.') }}
			</p>
			<IonButton fill="outline" @click="$emit('retry')">
				{{ t('proofing_gallery', 'Try again') }}
			</IonButton>
		</template>
		<IonButton v-else fill="outline" @click="$emit('more')">
			{{ t('proofing_gallery', 'Load more') }}
		</IonButton>
	</div>
</template>

<style scoped>
.feedback-load-status { margin-block: 12px; color: var(--gallery-muted); }
</style>
