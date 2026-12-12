import type { Locator } from '@playwright/test'

interface DecodeFailure {
	src: string
	error: string
	status?: number
	contentType?: string | null
	bytes?: number
	signature?: string
	derivativeCache?: string | null
}

/**
 * Decodes every matched image. When one cannot be decoded, the image is fetched again and the
 * failure names its HTTP status, content type, size and leading bytes, so a stale or partially
 * written preview on a long-lived stack (pg-a5hy) is distinguishable from a rendering problem.
 *
 * decode() also rejects with EncodingError when the element switches to another source while it
 * decodes (pg-rya2): grid tiles receive their versioned URL after the first render, and the
 * virtual grid reuses elements when the viewport changes. Such an image is decoded again for its
 * new source; only a source that itself cannot be decoded fails.
 */
export async function decodeImages(images: Locator): Promise<void> {
	const failures = await images.evaluateAll(async (elements) => {
		const result: DecodeFailure[] = []
		const source = (element: HTMLImageElement) => element.currentSrc || element.src
		const decodeCurrent = async (element: HTMLImageElement) => {
			for (let attempt = 1; ; attempt++) {
				const before = source(element)
				try {
					await element.decode()
					return
				} catch (error) {
					if (source(element) === before || attempt >= 5) throw error
				}
			}
		}
		for (const element of elements as HTMLImageElement[]) {
			try {
				await decodeCurrent(element)
			} catch (error) {
				const failure: DecodeFailure = { src: source(element), error: String(error) }
				try {
					const response = await fetch(failure.src, { credentials: 'same-origin', cache: 'no-store' })
					const body = new Uint8Array(await response.arrayBuffer())
					failure.status = response.status
					failure.contentType = response.headers.get('content-type')
					failure.derivativeCache = response.headers.get('x-proofing-derivative-cache')
					failure.bytes = body.byteLength
					failure.signature = Array.from(body.slice(0, 12), byte => byte.toString(16).padStart(2, '0')).join(' ')
				} catch (fetchError) {
					failure.error += `; refetch failed: ${String(fetchError)}`
				}
				result.push(failure)
			}
		}
		return result
	})
	if (failures.length > 0) {
		throw new Error(`${failures.length} image(s) could not be decoded:\n${failures.map(failure => JSON.stringify(failure)).join('\n')}`)
	}
}
