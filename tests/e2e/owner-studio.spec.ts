import AxeBuilder from '@axe-core/playwright'
import { expect, test, type Locator, type Page } from '@playwright/test'
import { readFile } from 'node:fs/promises'

async function login(page: Page) {
	await page.goto('/apps/proofing_gallery/')
	await page.getByRole('textbox', { name: /Account name/ }).fill('admin')
	await page.getByRole('textbox', { name: 'Password' }).fill('admin')
	await page.getByRole('button', { name: 'Log in', exact: true }).click()
	await expect(page.getByRole('heading', { name: 'Galleries', level: 1 })).toBeVisible()
}

async function expectReachable(element: Locator) {
	await expect(element).toBeVisible()
	expect(await element.evaluate(node => {
		const rect = node.getBoundingClientRect()
		const hit = document.elementFromPoint(rect.x + rect.width / 2, rect.y + rect.height / 2)
		return rect.left >= 0 && rect.right <= innerWidth && rect.top >= 0 && rect.bottom <= innerHeight
			&& (hit === node || node.contains(hit))
	})).toBe(true)
}

async function expectNoOverflow(page: Page) {
	await expect.poll(() => page.locator('.gallery-page, .settings-page').evaluate(node => node.scrollWidth - node.clientWidth)).toBeLessThanOrEqual(1)
}

async function expectSortReadable(select: Locator) {
	expect(await select.evaluate(async node => {
		await document.fonts.ready
		const field = node as HTMLSelectElement
		const style = getComputedStyle(field)
		const context = document.createElement('canvas').getContext('2d')!
		context.font = style.font
		const textWidth = context.measureText(field.selectedOptions[0].textContent ?? '').width
		return textWidth <= field.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight)
	})).toBe(true)
}

test('culling exposes sorting while tools are closed and keeps media inside the viewport', async ({ page }) => {
	await login(page)
	const { galleryId } = JSON.parse(await readFile('test-results-e2e-state.json', 'utf8')) as { galleryId: number }
	await page.goto(`/apps/proofing_gallery/#gallery/${galleryId}/cull`)
	for (const width of [1440, 390]) {
		await page.setViewportSize({ width, height: 844 })
		const sort = page.getByRole('combobox', { name: 'Sort files' })
		await expectReachable(sort)
		await expectSortReadable(sort)
		await expect(page.getByRole('button', { name: 'Tools', exact: true })).toHaveAttribute('aria-expanded', 'false')
		expect(await sort.evaluate(node => node.getBoundingClientRect().width)).toBeGreaterThanOrEqual(100)
		const filmstrip = page.getByRole('navigation', { name: 'Photo filmstrip' })
		await expect(filmstrip).toBeVisible()
		expect(await filmstrip.evaluate(node => {
			const rect = node.getBoundingClientRect()
			return rect.left >= 0 && rect.right <= innerWidth && rect.top >= 0 && rect.bottom <= innerHeight
		})).toBe(true)
		await expectReachable(filmstrip.getByRole('button', { name: 'Focus proof.png' }))
		expect(await page.locator('.culling-workspace').evaluate(node => node.scrollWidth - node.clientWidth)).toBeLessThanOrEqual(1)
	}
	const response = page.waitForResponse(result => result.url().includes('/indexed-media?') && new URL(result.url()).searchParams.get('sortBy') === 'capturedAt')
	await page.getByRole('combobox', { name: 'Sort files' }).selectOption('capturedAt')
	expect((await response).status()).toBe(200)
	// Shortcuts keep working after a click leaves a filmstrip button focused.
	await page.setViewportSize({ width: 1440, height: 844 })
	await page.getByRole('navigation', { name: 'Photo filmstrip' }).getByRole('button', { name: 'Focus proof.png' }).click()
	await page.keyboard.press('?')
	await expect(page.getByRole('heading', { name: 'Keyboard shortcuts' })).toBeVisible()
	await page.keyboard.press('Escape')
	await expect(page.getByRole('heading', { name: 'Keyboard shortcuts' })).toBeHidden()
	// Controls show their keys: P and X on the decisions, 6 to 9 on the color swatches.
	const controls = page.getByRole('complementary', { name: 'Photo controls' })
	await expect(controls.getByRole('button', { name: 'No stars' })).toHaveAttribute('aria-keyshortcuts', '0')
	await expect(controls.getByRole('button', { name: 'Pick P', exact: true })).toContainText('P')
	await expect(controls.getByRole('button', { name: 'Red 6', exact: true })).toHaveText('6')
	await expect(controls.getByRole('button', { name: 'Purple' })).toHaveText('')
	const accessibility = await new AxeBuilder({ page }).include('.culling-workspace').analyze()
	expect(accessibility.violations).toEqual([])
})

const routeApi = '/ocs/v2.php/apps/proofing_gallery/api/v1/galleries'
const routeHeaders = { Authorization: `Basic ${Buffer.from('admin:admin').toString('base64')}`, 'OCS-APIRequest': 'true' }

for (const width of [1440, 390]) {
	test(`cross-gallery deep links save edits and preserve browser history at ${width}px`, async ({ page, request }) => {
		const { folderId } = JSON.parse(await readFile('test-results-e2e-state.json', 'utf8')) as { folderId: number }
		const galleries = []
		for (const suffix of ['A', 'B']) {
			const response = await request.post(`${routeApi}?format=json`, { headers: routeHeaders, data: { folderId, title: `Route ${suffix} ${Date.now()}`, settings: { mode: 'collaboration' } } })
			expect(response.status()).toBe(201)
			galleries.push(await response.json() as { id: number; title: string })
		}
		const [a, b] = galleries
		try {
			await page.setViewportSize({ width, height: 1000 })
			await login(page)
			await page.goto(`/apps/proofing_gallery/#gallery/${a.id}/settings`)
			await page.getByRole('textbox', { name: 'Gallery title', exact: true }).fill(`${a.title} edited`)
			await page.evaluate(id => { location.hash = `gallery/${id}/access` }, b.id)
			await expect(page.locator('.settings-header h1')).toHaveText(b.title)
			await expect(page).toHaveURL(new RegExp(`#gallery/${b.id}/share$`))
			const saved = await request.get(`${routeApi}/${a.id}?format=json`, { headers: routeHeaders })
			expect((await saved.json()).title).toBe(`${a.title} edited`)
			await page.goBack()
			await expect(page.locator('.settings-header h1')).toHaveText(`${a.title} edited`)
			await expect(page).toHaveURL(new RegExp(`#gallery/${a.id}/settings$`))
			await page.goForward()
			await expect(page.locator('.settings-header h1')).toHaveText(b.title)
			await expect(page).toHaveURL(new RegExp(`#gallery/${b.id}/share$`))
			await expectNoOverflow(page)
		} finally {
			for (const gallery of galleries) await request.delete(`${routeApi}/${gallery.id}?format=json`, { headers: routeHeaders })
		}
	})
}

test('cross-gallery navigation ignores delayed loads and retains unsaved changes on failure', async ({ page, request }) => {
	const { folderId } = JSON.parse(await readFile('test-results-e2e-state.json', 'utf8')) as { folderId: number }
	const galleries = []
	for (const suffix of ['A', 'B']) {
		const response = await request.post(`${routeApi}?format=json`, { headers: routeHeaders, data: { folderId, title: `Delayed route ${suffix} ${Date.now()}`, settings: { mode: 'collaboration' } } })
		expect(response.status()).toBe(201)
		galleries.push(await response.json() as { id: number; title: string })
	}
	const [a, b] = galleries
	let releaseLoad = () => {}
	const loadGate = new Promise<void>(resolve => { releaseLoad = resolve })
	let loadStarted = () => {}
	const started = new Promise<void>(resolve => { loadStarted = resolve })
	const bUrl = `**/api/v1/galleries/${b.id}`
	try {
		await login(page)
		await page.goto(`/apps/proofing_gallery/#gallery/${a.id}/overview`)
		await expect(page.locator('.settings-header h1')).toHaveText(a.title)
		await page.route(bUrl, async route => {
			const response = await route.fetch()
			loadStarted()
			await loadGate
			await route.fulfill({ response })
		})
		await page.evaluate(id => { location.hash = `gallery/${id}/review` }, b.id)
		await started
		await page.evaluate(id => { location.hash = `gallery/${id}/design` }, a.id)
		await expect(page).toHaveURL(new RegExp(`#gallery/${a.id}/design$`))
		const delayed = page.waitForResponse(response => response.url().endsWith(`/api/v1/galleries/${b.id}`))
		releaseLoad()
		await delayed
		await page.unroute(bUrl)
		await expect(page.locator('.settings-header h1')).toHaveText(a.title)
		await expect(page.getByRole('heading', { name: 'Appearance', exact: true })).toBeVisible()
		await page.evaluate(id => { location.hash = `gallery/${id}/settings` }, a.id)
		await page.route(`**/api/v1/galleries/${a.id}`, route => route.request().method() === 'PUT'
			? route.fulfill({ status: 503, contentType: 'application/json', body: '{"message":"Save unavailable"}' }) : route.continue())
		await page.getByRole('textbox', { name: 'Gallery title', exact: true }).fill(`${a.title} unsaved`)
		await page.evaluate(id => { location.hash = `gallery/${id}/review` }, b.id)
		await expect(page).toHaveURL(new RegExp(`#gallery/${a.id}/settings$`))
		await expect(page.getByRole('textbox', { name: 'Gallery title', exact: true })).toHaveValue(`${a.title} unsaved`)
		await expect(page.getByText(/^Your last change could not be saved, so you stayed on this gallery/)).toBeVisible()
		await page.unrouteAll({ behavior: 'wait' })
		await page.getByRole('textbox', { name: 'Gallery title', exact: true }).fill(a.title)
		await page.evaluate(id => { location.hash = `gallery/${id}/overview` }, b.id)
		await expect(page.locator('.settings-header h1')).toHaveText(b.title)
		const missing = Number.MAX_SAFE_INTEGER
		await page.evaluate(id => { location.hash = `gallery/${id}/overview` }, missing)
		await expect(page).toHaveURL(new RegExp(`#gallery/${b.id}/overview$`))
		await expect(page.locator('.settings-header h1')).toHaveText(b.title)
		await page.route(`**/api/v1/galleries/${a.id}`, route => route.fulfill({ status: 403, contentType: 'application/json', body: '{\"message\":\"Access denied\"}' }))
		await page.evaluate(id => { location.hash = `gallery/${id}/review` }, a.id)
		await expect(page).toHaveURL(new RegExp(`#gallery/${b.id}/overview$`))
		await expect(page.locator('.settings-header h1')).toHaveText(b.title)
	} finally {
		releaseLoad()
		await page.unrouteAll({ behavior: 'wait' })
		for (const gallery of galleries) await request.delete(`${routeApi}/${gallery.id}?format=json`, { headers: routeHeaders })
	}
})

for (const destination of ['#archive']) {
	test(`leaving a pending draft for ${destination} saves it and retains failures`, async ({ page, request }) => {
		const { folderId } = JSON.parse(await readFile('test-results-e2e-state.json', 'utf8')) as { folderId: number }
		const response = await request.post(`${routeApi}?format=json`, { headers: routeHeaders, data: { folderId, title: `Exit draft ${Date.now()}` } })
		expect(response.status()).toBe(201)
		const gallery = await response.json() as { id: number; title: string }
		try {
			await login(page)
			await page.goto(`/apps/proofing_gallery/#gallery/${gallery.id}/settings`)
			await page.getByRole('textbox', { name: 'Gallery title', exact: true }).fill(`${gallery.title} saved`)
			await page.evaluate(hash => { location.hash = hash }, destination)
			await expect(page.locator('.settings-page')).toHaveCount(0)
			expect((await request.get(`${routeApi}/${gallery.id}?format=json`, { headers: routeHeaders }).then(result => result.json())).title).toBe(`${gallery.title} saved`)
			await page.evaluate(id => { location.hash = `gallery/${id}/settings` }, gallery.id)
			await page.getByRole('textbox', { name: 'Gallery title', exact: true }).fill(`${gallery.title} unsaved`)
			await page.route(`**/api/v1/galleries/${gallery.id}`, async route => {
				if (route.request().method() === 'PUT') await route.fulfill({ status: 503, json: { message: 'Injected save failure' } })
				else await route.continue()
			})
			await page.evaluate(hash => { location.hash = hash }, destination)
			await expect(page).toHaveURL(new RegExp(`#gallery/${gallery.id}/settings$`))
			await expect(page.getByRole('textbox', { name: 'Gallery title', exact: true })).toHaveValue(`${gallery.title} unsaved`)
			await page.unroute(`**/api/v1/galleries/${gallery.id}`)
		} finally { await request.delete(`${routeApi}/${gallery.id}?format=json`, { headers: routeHeaders }) }
	})
}

test('the gallery inbox opens the task and skips the cover request for a known empty collection', async ({ page, request }) => {
	const created = await request.post(`${routeApi}?format=json`, {
		headers: routeHeaders,
		data: { title: 'Inbox navigation fixture', sourceType: 'collection', settings: { mode: 'collaboration' } },
	})
	expect(created.status()).toBe(201)
	const { id } = await created.json() as { id: number }
	try {
		const coverRequests: string[] = []
		page.on('request', entry => {
			if (entry.url().includes(`/media/${id}/cover-preview`)) coverRequests.push(entry.url())
		})
		await page.route('**/api/v2/galleries?**', async route => {
			const response = await route.fetch()
			const data = await response.json()
			const row = data.items.find((item: { id: number }) => item.id === id)
			if (row) {
				row.mediaSummary = { ...row.mediaSummary, countState: 'ready', total: 0 }
				row.attention = { ...row.attention, needsAttention: true, openSelections: 1 }
			}
			await route.fulfill({ response, json: data })
		})
		await page.setViewportSize({ width: 390, height: 844 })
		await login(page)
		const card = page.locator('.gallery-row').filter({ hasText: 'Inbox navigation fixture' })
		await expect(card.locator('.gallery-row__fallback')).toBeVisible()
		expect(coverRequests).toEqual([])
		await card.getByRole('button', { name: /open selection/i }).click()
		await expect(page).toHaveURL(new RegExp(`#gallery/${id}/review/selections$`))
		await expect(page.getByRole('heading', { name: 'Client selections' })).toBeFocused()
		await page.reload()
		await expect(page.getByRole('heading', { name: 'Client selections' })).toBeFocused()
	} finally {
		await request.delete(`${routeApi}/${id}?format=json`, { headers: routeHeaders })
	}
})

test('the Studio shows what clients wrote in Review and in the culling loupe', async ({ page, request, baseURL }) => {
	const { galleryId, token } = JSON.parse(await readFile('test-results-e2e-state.json', 'utf8')) as { galleryId: number; token: string }
	const endpoint = `${baseURL}/index.php/apps/proofing_gallery/public/${token}`
	const body = `Please brighten the left side ${Date.now()}`
	const session = await request.post(`${endpoint}/session`, { data: { displayName: 'Comment client' } }).then(response => response.json())
	const files = await request.get(`${endpoint}/gallery`).then(response => response.json())
	const fileId = files.items.find((file: { name: string }) => file.name === 'proof.png').id as number
	const created = await request.post(`${endpoint}/collaboration/media/${fileId}/comments`, { headers: { 'X-Proofing-Nonce': session.nonce as string }, data: { body } })
	expect(created.status()).toBe(201)
	const commentId = (await created.json()).id as number
	try {
		const headers = { Authorization: `Basic ${Buffer.from('admin:admin').toString('base64')}`, 'OCS-APIRequest': 'true' }
		const page1 = await request.get(`${baseURL}/ocs/v2.php/apps/proofing_gallery/api/v1/galleries/${galleryId}/comments?format=json&fileId=${fileId}`, { headers }).then(response => response.json())
		expect(page1.items[0]).toMatchObject({ id: commentId, fileId, fileName: 'proof.png', body, author: 'Comment client', reply: false })

		await page.setViewportSize({ width: 1440, height: 900 })
		await login(page)
		await page.goto(`/apps/proofing_gallery/#gallery/${galleryId}/review`)
		const comments = page.locator('.client-comments')
		await expect(comments.getByRole('heading', { name: 'Client comments' })).toBeVisible()
		await expect(comments.getByText(body, { exact: true })).toBeVisible()
		await expect(comments.getByRole('heading', { name: 'proof.png', level: 3 })).toBeVisible()

		await page.setViewportSize({ width: 390, height: 844 })
		await page.goto(`/apps/proofing_gallery/#gallery/${galleryId}/cull`)
		await page.locator('.filmstrip-item__focus').filter({ has: page.locator('img[alt="proof.png"]') }).click()
		await expectReachable(page.getByRole('button', { name: 'Next photo' }))
		expect(await page.getByRole('button', { name: 'Next photo' }).locator('svg').evaluate(icon => getComputedStyle(icon).visibility)).toBe('visible')
		const toggle = page.locator('.culling-client__comments')
		await toggle.click()
		await expect(toggle).toHaveAttribute('aria-expanded', 'true')
		await expect(page.locator('.culling-comments').getByText(body, { exact: true })).toBeVisible()
	} finally {
		await request.delete(`${endpoint}/collaboration/comments/${commentId}`, { headers: { 'X-Proofing-Nonce': session.nonce as string } })
	}
})

test('a bulk selection never keeps galleries that the search hides, and cards open like links', async ({ page, request }) => {
	const { folderId } = JSON.parse(await readFile('test-results-e2e-state.json', 'utf8')) as { folderId: number }
	const stamp = Date.now()
	const galleries: { id: number; title: string }[] = []
	for (const name of ['keep', 'hide']) {
		const response = await request.post(`${routeApi}?format=json`, { headers: routeHeaders, data: { folderId, title: `Bulk ${name} ${stamp}` } })
		expect(response.status()).toBe(201)
		galleries.push(await response.json() as { id: number; title: string })
	}
	try {
		await login(page)
		await page.goto('/apps/proofing_gallery/')
		const search = page.getByRole('searchbox', { name: 'Search galleries' })
		await search.fill(String(stamp))
		await page.getByRole('checkbox', { name: `Select Bulk hide ${stamp}` }).check()
		await expect(page.getByText('1 gallery selected')).toBeVisible()
		await search.fill(`Bulk keep ${stamp}`)
		await expect(page.getByRole('checkbox', { name: `Select Bulk hide ${stamp}` })).toHaveCount(0)
		await expect(page.getByText('1 gallery selected')).toBeHidden()

		// A card is a link to its gallery: a plain click opens it here, Ctrl or middle click opens a new tab.
		const card = page.getByRole('link', { name: new RegExp(`Bulk keep ${stamp}`) })
		await expect(card).toHaveAttribute('href', `#gallery/${galleries[0].id}`)
		const opened = page.context().waitForEvent('page')
		await card.click({ modifiers: ['ControlOrMeta'] })
		const tab = await opened
		await expect(tab).toHaveURL(new RegExp(`#gallery/${galleries[0].id}$`))
		await tab.close()
		await expect(page).toHaveURL(/\/apps\/proofing_gallery\/(#.*)?$/)
		await expect(page.getByRole('heading', { name: `Bulk keep ${stamp}`, level: 1 })).toHaveCount(0)
		await card.click()
		await expect(page.getByRole('heading', { name: `Bulk keep ${stamp}`, level: 1 })).toBeVisible()
	} finally {
		for (const gallery of galleries) await request.delete(`${routeApi}/${gallery.id}?format=json`, { headers: routeHeaders })
	}
})

test('help offers the photo booth guide and fits a phone, glossary table included', async ({ page }) => {
	await login(page)
	await page.goto('/apps/proofing_gallery/#photo-booth-guide')
	await expect(page.getByRole('heading', { name: 'Running a photo booth event', level: 1 })).toBeVisible()
	const topics = page.getByRole('navigation', { name: 'Help topics' })
	await expect(topics.getByRole('button', { name: 'Before the event' })).toBeVisible()
	// Links between guides point to the published documentation inside the app.
	await expect(page.locator('.proofing-help__content a[href$="/en/kiosk-integration/"]').first()).toHaveAttribute('target', '_blank')
	await page.getByRole('navigation', { name: 'Help pages' }).getByRole('link', { name: 'User guide' }).click()
	await expect(page.getByRole('heading', { name: 'Proofing Gallery help', level: 1 })).toBeVisible()
	await page.setViewportSize({ width: 390, height: 844 })
	expect(await page.locator('#app-content-vue').evaluate(node => node.scrollWidth - node.clientWidth)).toBeLessThanOrEqual(1)
	const glossary = page.locator('.proofing-help__content table').first()
	await expect(glossary).toBeAttached()
	expect(await glossary.evaluate(node => node.getBoundingClientRect().right)).toBeLessThanOrEqual(390)
})
