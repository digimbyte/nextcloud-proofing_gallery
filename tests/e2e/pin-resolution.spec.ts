import { randomUUID } from 'node:crypto'
import { readFile } from 'node:fs/promises'
import { expect, request as requests, test } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'

const headers = { Authorization: `Basic ${Buffer.from('admin:admin').toString('base64')}`, 'OCS-APIRequest': 'true' }
const api = '/ocs/v2.php/apps/proofing_gallery/api/v1/galleries'

for (const viewport of [{ width: 1280, height: 900 }, { width: 390, height: 844 }]) {
	test(`pin conversations resolve and restore at ${viewport.width}px`, async ({ browser, baseURL }, testInfo) => {
		test.setTimeout(120_000)
		const owner = await requests.newContext({ baseURL, extraHTTPHeaders: headers })
		const author = await browser.newContext({ baseURL, viewport })
		const reader = await requests.newContext({ baseURL })
		const dav = `/remote.php/dav/files/admin/PinResolution-${randomUUID()}`
		let galleryId: number | undefined
		try {
			expect((await owner.fetch(dav, { method: 'MKCOL' })).status()).toBe(201)
			expect((await owner.put(`${dav}/detail.jpg`, { data: await readFile('tests/e2e/fixtures/kiosk.jpg') })).status()).toBe(201)
			const xml = await owner.fetch(dav, { method: 'PROPFIND', headers: { Depth: '0' }, data: '<d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:fileid/></d:prop></d:propfind>' }).then(r => r.text())
			const folderId = Number(xml.match(/<(?:oc:)?fileid>(\d+)<\/(?:oc:)?fileid>/)?.[1])
			const created = await owner.post(`${api}?format=json`, { data: { folderId, title: 'Pin lifecycle acceptance', settings: { mode: 'collaboration', publicLocale: 'en', review: { comments: true, annotations: true, visibility: 'collaborative' }, presentation: { motionPreset: 'off' } } } })
			expect(created.status(), await created.text()).toBe(201)
			galleryId = (await created.json()).id as number
			const published = await owner.post(`${api}/${galleryId}/publish?format=json`, { data: { allowDownloads: true } })
			expect(published.ok(), await published.text()).toBe(true)
			const token = (await published.json()).gallery.shareToken as string
			const endpoint = `/index.php/apps/proofing_gallery/public/${token}`
			const writer = await author.request.post(`${endpoint}/session`, { data: { displayName: 'Pin creator' } }).then(r => r.json())
			const other = await reader.post(`${endpoint}/session`, { data: { displayName: 'Other reviewer' } }).then(r => r.json())
			const fileId = (await author.request.get(`${endpoint}/gallery`).then(r => r.json())).items.find((item: { name: string }) => item.name === 'detail.jpg').id as number
			const add = async (body: string, parentId?: number) => {
				const response = await author.request.post(`${endpoint}/collaboration/media/${fileId}/comments`, { headers: { 'X-Proofing-Nonce': writer.nonce }, data: { body, ...(parentId ? { parentId } : { annotation: { x: 5000, y: 5000, width: 800, height: 800 } }) } })
				expect(response.status(), await response.text()).toBe(201)
				return (await response.json()).id as number
			}
			const rootId = await add('Keep this conversation history')
			await add('The reply stays available', rootId)
			await add('Second pin stays number two')
			const resolutionUrl = `${endpoint}/collaboration/media/${fileId}/threads/${rootId}/resolution`
			expect((await reader.put(resolutionUrl, { headers: { 'X-Proofing-Nonce': other.nonce }, data: { resolved: true } })).status()).toBe(403)
			expect((await author.request.put(resolutionUrl, { headers: { 'X-Proofing-Nonce': 'invalid' }, data: { resolved: true } })).status()).toBe(403)
			const page = await author.newPage()
			const openFirstThread = async () => {
				await page.getByRole('button', { name: /^Feedback/ }).click()
				await page.getByRole('tab', { name: 'Marked spots', exact: true }).click()
				await page.locator('.pin-thread-active').getByRole('button', { name: 'Open note 1', exact: true }).click()
			}
			await page.goto(`/s/${token}?photo=${fileId}`)
			await expect(page.locator('.annotation-marker')).toHaveCount(2)
			await openFirstThread()
			await expect(page.getByRole('button', { name: 'Resolve', exact: true })).toBeVisible()
			await page.getByRole('button', { name: 'Resolve', exact: true }).click()
			await expect(page.getByRole('button', { name: 'Restore', exact: true })).toBeVisible()
			await expect(page.locator('.annotation-marker')).toHaveCount(1)
			await expect(page.locator('.annotation-marker')).toHaveText('2')
			await expect(page.locator('.annotation-reply-form')).toHaveCount(0)
			await expect(page.locator('.comment-actions')).toHaveCount(0)
			await expect(page.getByRole('status').filter({ hasText: 'Resolved' })).toBeVisible()
			await expect(page.locator('.comment-list')).toContainText('Keep this conversation history')
			await expect(page.locator('.comment-list')).toContainText('The reply stays available')
			await page.screenshot({ path: testInfo.outputPath(`resolved-conversation-${viewport.width}.png`) })
			const blocked = await author.request.post(`${endpoint}/collaboration/media/${fileId}/comments`, { headers: { 'X-Proofing-Nonce': writer.nonce }, data: { body: 'Late reply', parentId: rootId } })
			expect(blocked.status()).toBe(403)
			expect((await blocked.json()).code).toBe('thread_resolved')
			const preserved = await reader.get(`${endpoint}/collaboration?fileIds=${fileId}`).then(r => r.json())
			expect(preserved.comments).toHaveLength(3)
			await page.getByRole('button', { name: 'Close feedback', exact: true }).click()
			await page.getByRole('button', { name: /^Feedback/ }).click()
			await page.getByRole('tab', { name: 'Marked spots', exact: true }).click()
			await expect(page.locator('.pin-thread-active .pin-thread__number')).toHaveText('2')
			const resolved = page.locator('.pin-thread-resolved')
			await expect(resolved).not.toHaveAttribute('open', '')
			await resolved.locator('summary').click()
			await expect(resolved).toContainText('Note 1')
			await page.screenshot({ path: testInfo.outputPath(`resolved-pins-${viewport.width}.png`) })
			await expect(page.locator('.lightbox-feedback')).toBeVisible()
			const accessibility = await new AxeBuilder({ page }).include('.lightbox-feedback-sheet').analyze()
			expect(accessibility.violations.filter(value => ['critical', 'serious'].includes(value.impact ?? ''))).toEqual([])
			await resolved.getByRole('button', { name: 'Open note 1', exact: true }).click()
			await expect(page.getByRole('button', { name: 'Restore', exact: true })).toBeVisible()
			await page.reload()
			await expect(page.locator('.annotation-marker')).toHaveCount(1)
			const persisted = await reader.get(`${endpoint}/collaboration?fileIds=${fileId}`).then(r => r.json())
			expect(persisted.comments.find((value: { id: number }) => value.id === rootId).resolvedAt).toBeGreaterThan(0)
			// Restore through the current Studio Review interface without adding an owner viewer.
			const ownerPage = await author.newPage()
			await ownerPage.goto('/login')
			await ownerPage.getByRole('textbox', { name: /Account name/ }).fill('admin')
			await ownerPage.getByRole('textbox', { name: /^Password$/ }).fill('admin')
			await ownerPage.getByRole('button', { name: 'Log in', exact: true }).click()
			await ownerPage.waitForURL(url => !url.pathname.includes('/login'))
			await ownerPage.goto(`/apps/proofing_gallery/#gallery/${galleryId}/review`)
			const ownerThread = ownerPage.locator('.client-comments__thread > ol > li').filter({ has: ownerPage.getByText('Keep this conversation history', { exact: true }) })
			await ownerThread.getByRole('button', { name: 'Restore', exact: true }).click()
			await expect(ownerThread.getByRole('button', { name: 'Resolve', exact: true })).toBeVisible()
			await expect(ownerThread).toContainText('Keep this conversation history')
			await ownerPage.screenshot({ path: testInfo.outputPath(`restored-owner-${viewport.width}.png`) })
			await page.reload()
			await expect(page.locator('.annotation-marker')).toHaveCount(2)
			await openFirstThread()
			await expect(page.locator('.annotation-reply-form')).toBeVisible()
			await page.getByRole('textbox', { name: 'Comment', exact: true }).fill('Continuing after restore')
			await page.getByRole('button', { name: 'Comment', exact: true }).click()
			await expect(page.locator('.comment-list')).toContainText('Continuing after restore')
			// Separate sessions race a reply against resolution; a saved reply must precede resolution.
			const beforeRace = await reader.get(`${endpoint}/collaboration?fileIds=${fileId}`).then(r => r.json())
			const managementUrl = `${api}/${galleryId}/media/${fileId}/threads/${rootId}/resolution?format=json`
			const [closing, racingReply] = await Promise.all([
				owner.put(managementUrl, { data: { resolved: true } }),
				reader.post(`${endpoint}/collaboration/media/${fileId}/comments`, { headers: { 'X-Proofing-Nonce': other.nonce }, data: { body: 'Concurrent reviewer reply', parentId: rootId } }),
			])
			expect(closing.status(), await closing.text()).toBe(200)
			const afterRace = await reader.get(`${endpoint}/collaboration?fileIds=${fileId}&cursor=${beforeRace.cursor}`).then(r => r.json())
			const events = afterRace.events as Array<{ id: number; type: string; payload: { commentId?: number } }>
			const closed = events.find(value => value.type === 'comment.resolved' && value.payload.commentId === rootId)
			expect(closed).toBeTruthy()
			if (racingReply.status() === 201) {
				const replyId = (await racingReply.json()).id as number
				const saved = events.find(value => value.type === 'comment.created' && value.payload.commentId === replyId)
				expect(saved).toBeTruthy()
				expect(saved!.id).toBeLessThan(closed!.id)
			} else {
				expect(racingReply.status(), await racingReply.text()).toBe(403)
				expect((await racingReply.json()).code).toBe('thread_resolved')
			}
			expect(afterRace.comments.find((value: { id: number }) => value.id === rootId).resolvedAt).toBeGreaterThan(0)
			expect((await owner.put(managementUrl, { data: { resolved: false } })).status()).toBe(200)
		} finally {
			if (galleryId) await owner.delete(`${api}/${galleryId}?format=json`)
			await owner.delete(dav)
			await author.close(); await reader.dispose(); await owner.dispose()
		}
	})
}
