import { t } from '../l10n.ts'

export type ReleaseHighlightIcon = 'workspace' | 'design' | 'gallery' | 'feedback' | 'theme'

export interface ReleaseHighlight {
	icon: ReleaseHighlightIcon
	title: string
	text: string
}

export interface ReleaseHighlights {
	/** The major.minor release these highlights introduce. */
	version: string
	highlights: () => ReleaseHighlight[]
}

/**
 * Highlights ship inside the app bundle, so the Studio never fetches anything to show them.
 * Every new major.minor release line needs an entry; patch releases need none. `npm run check:docs`
 * fails for a line without one unless scripts/lib/release-highlights.mjs exempts it with a reason.
 * Newest first.
 */
export const releaseHighlights: ReleaseHighlights[] = [
	{
		version: '0.14',
		highlights: () => [
			{
				icon: 'workspace',
				title: t('proofing_gallery', 'A calmer gallery workspace'),
				text: t('proofing_gallery', 'Every gallery has at most six tabs: Overview, Photos, Design, Share, Review and Settings. Culling opens from Photos.'),
			},
			{
				icon: 'design',
				title: t('proofing_gallery', 'Design with a live preview'),
				text: t('proofing_gallery', 'The Design tab shows the real client gallery beside its controls, including a phone frame at true size.'),
			},
			{
				icon: 'gallery',
				title: t('proofing_gallery', 'An editorial client gallery'),
				text: t('proofing_gallery', 'Clients open onto a full-screen cover and get one clear gesture per gallery: choose photos, or like them.'),
			},
			{
				icon: 'feedback',
				title: t('proofing_gallery', 'Client feedback while culling'),
				text: t('proofing_gallery', 'Likes, choices and comments mark the filmstrip, and a Client filter narrows the gallery to what clients reacted to.'),
			},
			{
				icon: 'theme',
				title: t('proofing_gallery', 'Follows your Nextcloud theme'),
				text: t('proofing_gallery', 'The Studio uses your Nextcloud colour, dark mode and high contrast.'),
			},
		],
	},
]

/**
 * Reduces an app version such as 0.14.2 to its release line, 0.14; anything unexpected yields null.
 *
 * @param version The installed app version.
 */
export function releaseLine(version: string | null | undefined): string | null {
	const match = /^(\d+)\.(\d+)(?:\.\d+)?$/.exec(version ?? '')
	return match ? `${Number(match[1])}.${Number(match[2])}` : null
}

export function compareReleaseLines(left: string, right: string): number {
	const [leftMajor, leftMinor] = left.split('.').map(Number)
	const [rightMajor, rightMinor] = right.split('.').map(Number)
	return leftMajor - rightMajor || leftMinor - rightMinor
}

export type ReleaseHighlightDecision
	= | { action: 'none' }
	/** Remember the current release without showing anything, e.g. for someone who has never used the Studio. */
	| { action: 'record'; version: string }
	| { action: 'show'; version: string; release: ReleaseHighlights }

/**
 * Decides once per Studio visit whether to show release highlights.
 * People without a gallery are new, so they start from the current release instead of reading about changes they never saw.
 *
 * @param preference The stored release highlight preference.
 * @param preference.enabled Whether highlights appear after updates.
 * @param preference.seenVersion The last release line whose highlights were shown or skipped.
 * @param appVersion The installed app version.
 * @param hasGalleries Whether this person has galleries, i.e. used the Studio before.
 * @param catalogue The releases with highlights, newest first.
 */
export function decideReleaseHighlights(
	preference: { enabled: boolean; seenVersion: string | null },
	appVersion: string | null | undefined,
	hasGalleries: boolean,
	catalogue: ReleaseHighlights[] = releaseHighlights,
): ReleaseHighlightDecision {
	const current = releaseLine(appVersion)
	if (current === null) return { action: 'none' }
	const seen = preference.seenVersion
	if (seen !== null && compareReleaseLines(seen, current) >= 0) return { action: 'none' }
	if (!preference.enabled || (seen === null && !hasGalleries)) return { action: 'record', version: current }
	const release = catalogue
		.filter(entry => compareReleaseLines(entry.version, current) <= 0 && (seen === null || compareReleaseLines(entry.version, seen) > 0))
		.sort((left, right) => compareReleaseLines(right.version, left.version))[0]
	return release ? { action: 'show', version: current, release } : { action: 'record', version: current }
}
