import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { test } from 'node:test'
import { highlightedReleaseLines, releaseHighlightProblem, releaseLine } from './release-highlights.mjs'

const source = `export const releaseHighlights: ReleaseHighlights[] = [
	{
		version: '0.16',
		highlights: () => [],
	},
	{
		version: '0.14',
		highlights: () => [],
	},
]`

test('reduces app versions to release lines', () => {
	assert.equal(releaseLine('0.15.0'), '0.15')
	assert.equal(releaseLine('1.0.12'), '1.0')
	assert.equal(releaseLine('0.15.0-rc.1'), null)
	assert.equal(releaseLine('0.15'), null)
})

test('reads the release lines of the highlights source', () => {
	assert.deepEqual(highlightedReleaseLines(source), ['0.16', '0.14'])
	const real = readFileSync(resolve(import.meta.dirname, '../../src/domain/releaseHighlights.ts'), 'utf8')
	assert.ok(highlightedReleaseLines(real).includes('0.14'), 'the parser must still match the real highlights file')
})

test('accepts a release line with highlights, including its patch releases', () => {
	assert.equal(releaseHighlightProblem('0.16.0', source, new Map()), null)
	assert.equal(releaseHighlightProblem('0.14.3', source, new Map()), null)
})

test('rejects a new release line without highlights', () => {
	assert.match(releaseHighlightProblem('0.17.0', source, new Map()), /release line 0\.17 has no entry/)
})

test('accepts a reasoned exemption and rejects a stale one', () => {
	assert.equal(releaseHighlightProblem('0.15.1', source, new Map([['0.15', 'interim']])), null)
	assert.match(releaseHighlightProblem('0.16.0', source, new Map([['0.16', 'interim']])), /remove the exemption/)
})

test('rejects a malformed app version', () => {
	assert.match(releaseHighlightProblem('0.15', source, new Map()), /is not X\.Y\.Z/)
})
