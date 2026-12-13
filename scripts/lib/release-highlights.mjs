/**
 * Release lines that intentionally ship without an entry in src/domain/releaseHighlights.ts.
 * Each one needs a reason: users who update to such a line see no "What's new" dialog, and a
 * later patch release of the same line cannot show one either, because the Studio records the
 * line as seen.
 */
export const releaseLinesWithoutHighlights = new Map([
	['0.15', 'Decided on 2026-12-13: 0.15 is an interim release; its changes are shown with the 1.0 highlights.'],
])

/**
 * Reduces an app version such as 0.15.2 to its release line, 0.15.
 *
 * @param {string} version The app version from appinfo/info.xml.
 * @return {string|null} The release line, or null for an unexpected version.
 */
export function releaseLine(version) {
	const match = /^(\d+)\.(\d+)\.\d+$/.exec(version ?? '')
	return match ? `${Number(match[1])}.${Number(match[2])}` : null
}

/**
 * Lists the release lines that have highlights in the source of src/domain/releaseHighlights.ts.
 *
 * @param {string} source The TypeScript source.
 * @return {string[]} The release lines.
 */
export function highlightedReleaseLines(source) {
	return [...source.matchAll(/^\t\tversion: '(\d+\.\d+)',$/gm)].map(match => match[1])
}

/**
 * Explains why the release line of the app version lacks highlights, or returns null when it is covered.
 *
 * @param {string} version The app version from appinfo/info.xml.
 * @param {string} source The source of src/domain/releaseHighlights.ts.
 * @param {Map<string, string>} exemptions Release lines without highlights and their reasons.
 * @return {string|null} The problem, or null.
 */
export function releaseHighlightProblem(version, source, exemptions = releaseLinesWithoutHighlights) {
	const line = releaseLine(version)
	if (line === null) return `appinfo/info.xml version ${version} is not X.Y.Z`
	const highlighted = highlightedReleaseLines(source)
	if (highlighted.includes(line)) {
		return exemptions.has(line) ? `release line ${line} has highlights and an exemption in scripts/lib/release-highlights.mjs; remove the exemption` : null
	}
	if (exemptions.has(line)) return null
	return `release line ${line} has no entry in src/domain/releaseHighlights.ts, so users see no "What's new" dialog after updating. Add highlights, or a reasoned exemption in scripts/lib/release-highlights.mjs`
}
