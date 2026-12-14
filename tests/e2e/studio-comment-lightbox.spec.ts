import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import AxeBuilder from '@axe-core/playwright'
import { expect, request as requests, test } from '@playwright/test'
import type { Page } from '@playwright/test'

const headers = { Authorization: `Basic ${Buffer.from('admin:admin').toString('base64')}`, 'OCS-APIRequest': 'true' }
const api = '/ocs/v2.php/apps/proofing_gallery/api/v1/galleries'

async function expectSentenceCase(page: Page, name: 'Resolve' | 'Restore') {
	const button = page.getByRole('button', { name, exact: true })
	await expect(button).toBeVisible()
	await expect.soft.poll(() => button.evaluate(element => getComputedStyle(element.shadowRoot?.querySelector('button') ?? element).textTransform)).toBe('none')
}

for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }]) {
	test(`Studio image comments and pin history at ${viewport.width}px`, async ({ browser, baseURL }, testInfo) => {
		test.setTimeout(180_000)
		const owner = await requests.newContext({ baseURL, extraHTTPHeaders: headers })
		const author = await requests.newContext({ baseURL })
		const context = await browser.newContext({ baseURL, viewport })
		const dav = `/remote.php/dav/files/admin/StudioComments-${randomUUID()}`
		const userId = `studio-review-${randomUUID().slice(0, 8)}`
		const password = 'Integration-test-71!long'
		const galleryIds: number[] = []
		let userCreated = false
		try {
			expect((await owner.fetch(dav, { method: 'MKCOL' })).status()).toBe(201)
			const image = await readFile('tests/e2e/fixtures/kiosk.jpg')
			for (const name of ['detail.jpg', 'next.jpg']) expect((await owner.put(`${dav}/${name}`, { data: image })).status()).toBe(201)
			const xml = await owner.fetch(dav, { method: 'PROPFIND', headers: { Depth: '0' }, data: '<d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>' }).then(r => r.text())
			const folderId = Number(xml.match(/<(?:oc:)?fileid>(\d+)<\/(?:oc:)?fileid>/)?.[1])
			const settings = { mode: 'collaboration', publicLocale: 'en', review: { comments: true, annotations: true, visibility: 'private' }, presentation: { motionPreset: 'off' }, navigation: { sortBy: 'name', sortDirection: 'asc' } }
			const created = await owner.post(`${api}?format=json`, { data: { folderId, title: 'Studio comment review', settings } })
			expect(created.status(), await created.text()).toBe(201)
			const galleryId = (await created.json()).id as number
			galleryIds.push(galleryId)
			const published = await owner.post(`${api}/${galleryId}/publish?format=json`, { data: { allowDownloads: true } })
			expect(published.ok(), await published.text()).toBe(true)
			const token = (await published.json()).gallery.shareToken as string
			const endpoint = `/index.php/apps/proofing_gallery/public/${token}`
			const identity = await author.post(`${endpoint}/session`, { data: { displayName: 'Detail reviewer' } }).then(r => r.json())
			const media = await owner.get(`${api}/${galleryId}/media?format=json`).then(r => r.json())
			const fileId = media.items.find((item: { name: string }) => item.name === 'detail.jpg').id as number
			const nextId = media.items.find((item: { name: string }) => item.name === 'next.jpg').id as number
			const add = async (body: string, extra: object = {}) => {
				const response = await author.post(`${endpoint}/collaboration/media/${fileId}/comments`, { headers: { 'X-Proofing-Nonce': identity.nonce }, data: { body, ...extra } })
				expect(response.status(), await response.text()).toBe(201)
				return (await response.json()).id as number
			}
			const rootId = await add('Inspect this marked detail', { annotation: { x: 5000, y: 5000, width: 800, height: 800 } })
			await add('Preserve this reply', { parentId: rootId })
			await add('Whole image feedback')
			const commentsUrl = `${api}/${galleryId}/media/${fileId}/comments?format=json`
			expect((await author.get(commentsUrl)).status()).toBe(401)
			const loaded = await owner.get(commentsUrl)
			expect(loaded.headers()['cache-control']).toContain('no-store')
			const state = await loaded.json()
			expect(state.comments).toHaveLength(3)
			expect(state.comments.find((comment: { id: number }) => comment.id === rootId).canResolve).toBe(true)
			for (const key of ['likes', 'colors', 'colorStates', 'selections', 'ratings', 'events']) expect(state[key]).toEqual([])
			const account = await owner.post('/ocs/v2.php/cloud/users?format=json', { form: { userid: userId, password } })
			expect((await account.json()).ocs.meta.statuscode).toBe(200)
			userCreated = true
			expect((await owner.put(`${api}/${galleryId}/managers?format=json`, { data: { type: 'user', principalId: userId, role: 'editor' } })).status()).toBe(201)
			const other = await requests.newContext({ baseURL, extraHTTPHeaders: { ...headers, Authorization: `Basic ${Buffer.from(`${userId}:${password}`).toString('base64')}` } })
			try {
				expect((await other.get(commentsUrl)).status()).toBe(404)
				const privateView = await other.get(`${endpoint}/collaboration?fileIds=${fileId}`).then(r => r.json())
				expect(privateView.comments).toEqual([])
			} finally { await other.dispose() }
			for (let index = 0; index < 98; index++) await add(`Paged reply ${index}`, { parentId: rootId })
			const firstPage = await owner.get(commentsUrl).then(r => r.json())
			expect(firstPage.comments).toHaveLength(100)
			expect(firstPage.nextCursor).toEqual(expect.any(String))
			const lastPage = await owner.get(`${commentsUrl}&cursor=${encodeURIComponent(firstPage.nextCursor)}`).then(r => r.json())
			expect(lastPage.comments).toHaveLength(1)
			expect(lastPage.comments[0].body).toBe('Paged reply 97')
			expect(lastPage.nextCursor).toBeNull()
			const page = await context.newPage()
			let failRead = true
			await page.route(`**/galleries/${galleryId}/media/${fileId}/comments*`, async route => {
				if (failRead) { failRead = false; await route.fulfill({ status: 503, json: { message: 'Unavailable' } }) }
				else await route.continue()
			})
			await page.goto('/login')
			await page.getByRole('textbox', { name: /Account name/ }).fill('admin')
			await page.getByRole('textbox', { name: /^Password$/ }).fill('admin')
			await page.getByRole('button', { name: 'Log in', exact: true }).click()
			await page.waitForURL(url => !url.pathname.includes('/login'))
			await page.goto(`/apps/proofing_gallery/#gallery/${galleryId}/photos`)
			const thumbnail = page.getByRole('button', { name: 'Open detail.jpg', exact: true })
			await thumbnail.scrollIntoViewIfNeeded()
			await thumbnail.evaluate(async element => {
				await document.fonts.ready
				for (const animation of element.closest('.virtual-media__cell')?.getAnimations({ subtree: true }) ?? []) await animation.finished.catch(() => {})
			})
			const thumbnailBounds = await thumbnail.boundingBox()
			await thumbnail.click()
			await expect(page.locator('.owner-comment-viewer .lightbox-shell')).toBeVisible()
			await page.getByRole('button', { name: /^Feedback/ }).click()
			await expect(page.getByRole('alert')).toContainText('Comments could not be loaded.')
			await expect(page.locator('.feedback-comments-empty')).toHaveCount(0)
			await page.screenshot({ path: testInfo.outputPath(`studio-read-error-${viewport.width}.png`) })
			await page.getByRole('button', { name: 'Try again', exact: true }).click()
			await expect(page.locator('.annotation-marker')).toHaveCount(1)
			await page.getByRole('button', { name: 'Load more', exact: true }).click()
			await expect(page.getByRole('button', { name: 'Load more', exact: true })).toHaveCount(0)
			await expect(page.locator('.comment-list')).toContainText('Whole image feedback')
			await expect(page.locator('.comment-form, .comment-actions')).toHaveCount(0)
			await page.getByRole('tab', { name: 'Marked spots', exact: true }).click()
			await expect(page.locator('.pin-feedback__add')).toHaveCount(0)
			await page.locator('.pin-thread-active').getByRole('button', { name: 'Open note 1', exact: true }).click()
			await expect(page.locator('.comment-list')).toContainText('Inspect this marked detail')
			await expect(page.locator('.comment-list')).toContainText('Preserve this reply')
			await expect(page.locator('.comment-list')).toContainText('Paged reply 97')
			await expect(page.locator('.annotation-reply-form, .comment-actions')).toHaveCount(0)
			const panel = page.locator('ion-modal.owner-comment-overlay')
			await expect.soft.poll(() => panel.evaluate((element, desktop) => {
				const content = element.shadowRoot?.querySelector('[part~="content"]')
				if (!content) return Infinity
				const bounds = content.getBoundingClientRect()
				return desktop
					? Math.max(Math.abs(bounds.top), Math.abs(bounds.bottom - innerHeight))
					: Math.max(0, bounds.height - innerHeight * 0.56, bounds.bottom - innerHeight)
			}, viewport.width > 520)).toBeLessThanOrEqual(2)
			await expectSentenceCase(page, 'Resolve')
			await page.getByRole('button', { name: 'Resolve', exact: true }).click()
			await expectSentenceCase(page, 'Restore')
			await expect(page.locator('.annotation-marker')).toHaveCount(0)
			expect((await owner.get(commentsUrl).then(r => r.json())).comments).toHaveLength(100)
			await expect(page.locator('.comment-list')).toContainText('Paged reply 97')
			await page.screenshot({ path: testInfo.outputPath(`studio-resolved-${viewport.width}.png`) })
			const accessibility = await new AxeBuilder({ page }).include('.lightbox-feedback-sheet').analyze()
			expect(accessibility.violations.filter(value => ['critical', 'serious'].includes(value.impact ?? ''))).toEqual([])
			await page.locator('.lightbox-feedback__body').focus()
			await expect(page.locator('.lightbox-feedback__body')).toBeFocused()
			await page.keyboard.press('PageDown')
			await expect.poll(() => page.locator('ion-content.lightbox-feedback').evaluate(element => element.shadowRoot?.querySelector('[part="scroll"]')?.scrollTop ?? 0)).toBeGreaterThan(0)
			expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth)).toBeLessThanOrEqual(1)
			await page.getByRole('button', { name: 'Restore', exact: true }).click()
			await expect(page.locator('.annotation-marker')).toHaveCount(1)
			await page.getByRole('button', { name: 'Close feedback', exact: true }).click()
			if (viewport.width <= 520) await page.locator('.public-filmstrip__item[data-media-name="next.jpg"]').click()
			else await page.getByRole('button', { name: 'Next photo', exact: true }).click()
			await expect(page.locator('.lightbox-shell')).toHaveAttribute('aria-label', 'next.jpg')
			await expect(page.locator('.annotation-marker')).toHaveCount(0)
			await page.locator('.lightbox-shell').getByRole('button', { name: 'Close', exact: true }).click()
			await expect(thumbnail).toBeVisible()
			await expect.poll(() => thumbnail.boundingBox()).toEqual(thumbnailBounds)
			await page.screenshot({ path: testInfo.outputPath(`studio-grid-${viewport.width}.png`) })
			const collection = await owner.post(`${api}?format=json`, { data: { title: 'Saved image comments', sourceType: 'collection', settings } }).then(r => r.json())
			galleryIds.push(collection.id)
			expect((await owner.put(`${api}/${collection.id}/collection?format=json`, { data: { revision: 1, items: [{ sourceGalleryId: galleryId, fileId }] } })).status()).toBe(200)
			expect((await owner.get(`${api}/${collection.id}/media/${nextId}/comments?format=json`)).status()).toBe(422)
			await page.goto(`/apps/proofing_gallery/#gallery/${collection.id}/photos`)
			await page.locator('.collection-thumbnail').click()
			await expect(page.locator('.owner-comment-viewer .lightbox-shell')).toBeVisible()
			await page.getByRole('button', { name: /^Feedback/ }).click()
			await expect(page.locator('.lightbox-feedback')).toContainText('No comments yet.')
			await expect(page.locator('.comment-form')).toHaveCount(0)
			await page.getByRole('button', { name: 'Close feedback', exact: true }).click()
			await page.locator('.lightbox-shell').getByRole('button', { name: 'Close', exact: true }).click()
			const update = async (settings: object) => {
				const gallery = await owner.get(`${api}/${galleryId}?format=json`).then(r => r.json())
				const response = await owner.put(`${api}/${galleryId}?format=json`, { data: { expectedRevision: gallery.revision, settings } })
				expect(response.ok(), await response.text()).toBe(true)
			}
			await update({ review: { annotations: false } })
			const withoutPins = await owner.get(commentsUrl).then(r => r.json())
			expect(withoutPins.comments.every((comment: { annotations: unknown[]; canResolve: boolean }) => comment.annotations.length === 0 && !comment.canResolve)).toBe(true)
			await update({ review: { comments: false } })
			expect((await owner.get(commentsUrl)).status()).toBe(403)
			await update({ mode: 'presentation' })
			await page.goto(`/apps/proofing_gallery/#gallery/${galleryId}/photos`)
			await expect(page.getByRole('heading', { name: 'Studio comment review', exact: true })).toBeVisible()
			await page.locator('.folder-workspace').getByRole('button', { name: 'Open detail.jpg', exact: true }).click()
			await expect(page.locator('.owner-photo-viewer')).toBeVisible()
			await expect(page.locator('.owner-comment-viewer')).toHaveCount(0)
		} finally {
			for (const id of galleryIds.reverse()) await owner.delete(`${api}/${id}?format=json`)
			if (userCreated) await owner.delete(`/ocs/v2.php/cloud/users/${userId}?format=json`)
			await owner.delete(dav)
			await context.close(); await author.dispose(); await owner.dispose()
		}
	})
}
