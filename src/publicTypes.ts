import type { GallerySettings } from './domain/gallerySettings.ts'
import type { MediaMetadata, MediaItem as OwnerMediaItem } from './types.ts'

export type PublicMediaMetadata = Pick<MediaMetadata, 'state' | 'capturedAt' | 'camera' | 'lens' | 'focalLength' | 'aperture' | 'exposureTime' | 'iso' | 'width' | 'height' | 'title' | 'description' | 'creator' | 'copyright'>
export type MediaItem = Omit<OwnerMediaItem, 'metadata'> & { metadata?: PublicMediaMetadata }

export interface PublicGalleryPage {
	view?: { sortBy: GallerySettings['navigation']['sortBy']; sortDirection: 'asc' | 'desc'; groupBy: 'none' | 'type' | 'folder'; search: string }
	gallery: { id: number; title: string; deliveryMode: 'standard' | 'event'; liveUpdates?: boolean; delivered?: boolean; eventDelivery?: { state: 'waiting' | 'scheduled' | 'released'; releaseAt: number | null; sentAt?: number; emailed?: boolean; linkRequest?: boolean } | null; settings: GallerySettings }
	items: MediaItem[]
	s: MediaItem[]
	total: number
	mediaTotal?: number
	mediaOffset?: number
	limit: number
	offset: number
	page: number
	pageSize: number
	pageCount: number
	focusIndex: number | null
	previousCursor: string | null
	nextCursor: string | null
	path: string
	groups: Record<string, number>
	indexState: { sortRevision?: string; indexed: number; limit: number; limitReached: boolean; complete: boolean; state?: 'unindexed' | 'limit_reached' | 'ready'; lastIndexedAt?: number | null }
	scope: { startPath: string; allowedRoots?: string[]; roots?: PublicGalleryRoot[]; viewMode: 'folder' | 'recursive' | 'collection'; groupDepth: number }
}

export interface PublicGalleryRoot {
	path: string
	name: string
	role: 'shared' | 'group' | 'private'
}

export interface PublicGallery {
	id: number
	title: string
	token: string
	deliveryMode: 'standard' | 'event'
	settings: GallerySettings
	initialPage?: PublicGalleryPage
	review?: PublicReviewState
	viewer?: { displayName: string; email: string | null } | null
	/** The studio's public contact link (mailto: or web address), when the administrator set one. */
	studioContact?: string | null
}

export type ReviewStatus = 'awaiting_feedback' | 'submitted' | 'changes_requested' | 'approved'

export interface ReviewRound {
	round: number
	status: ReviewStatus
	dueDate: string | null
	submittedAt: number | null
	decidedAt: number | null
	updatedAt: number
	submittedBy?: string | null
}

export interface PublicReviewState {
	enabled: boolean
	dueDate: string | null
	rules: { minimum: number; maximum: number }
	progress: { count: number; status: 'open' | 'submitted' | 'completed' } | null
	current: ReviewRound | null
}

export interface GuestIdentity {
	id: string
	kind?: 'guest' | 'user'
	displayName: string
	createdAt: number
}

export interface CollaborationState {
	delta?: boolean
	policy: {
		enabled: boolean
		visibility: 'private' | 'collaborative'
		colorLabels: string[]
		requiresSession: boolean
		features?: {
			likes: boolean
			colors: boolean
			comments: boolean
			annotations: boolean
			selections: boolean
			ratings: boolean
			pick: boolean
		}
	}
	reset?: boolean
	guest: GuestIdentity | null
	likes: Record<number, { count: number; mine: boolean }>
	colors: Record<number, string>
	colorStates: Record<number, Record<string, number>>
	comments: Array<{
		id: number
		threadId?: number
		fileId: number
		body: string
		author: string
		mine: boolean
		createdAt: number
		resolvedAt?: number | null
		canResolve?: boolean
		deletedAt: number | null
		annotations: Array<{ x: number; y: number; width: number; height: number }>
	}>
	selections: Array<{ id: string; name: string; message: string; status: 'open' | 'completed'; fileIds: number[]; author: string; mine: boolean; updatedAt: number }>
	ratings: Array<{ fileId: number; rating: number; pick: 'none' | 'pick' | 'reject'; updatedAt: number }>
	events?: Array<{ id: number; type: string; payload: { fileId?: number; commentId?: number; selectionId?: string; deleted?: boolean; reason?: string }; createdAt: number }>
	cursor: number
}
