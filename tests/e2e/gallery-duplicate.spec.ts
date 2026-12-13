import { readFile } from 'node:fs/promises'
import type { APIRequestContext, APIResponse, Page } from '@playwright/test'
import { expect, test } from '@playwright/test'
import type { Gallery, GalleryPublicLink } from '../../src/types.ts'

const headers = { Authorization: `Basic ${Buffer.from('admin:admin').toString('base64')}`, 'OCS-APIRequest': 'true' }
const api = '/ocs/v2.php/apps/proofing_gallery/api/v1/galleries'
const viewOnly = { view: true, likes: false, colors: false, comments: false, annotations: false, selections: false, ratings: false, pick: false, upload: false, export: false, metadata: false, downloadScope: 'none' }

async function checked<T>(response: APIResponse, status = 200): Promise<T> {
	expect(response.status(), await response.text()).toBe(status)
	return response.json() as Promise<T>
}
async function get(request: APIRequestContext, id: number): Promise<Gallery> { return checked(await request.get(`${api}/${id}?format=json`, { headers })) }
async function links(request: APIRequestContext, id: number): Promise<GalleryPublicLink[]> {
	return (await checked<{ items: GalleryPublicLink[] }>(await request.get(`${api}/${id}/public-links?format=json`, { headers }))).items
}
async function createLink(request: APIRequestContext, id: number, data: Record<string, unknown>): Promise<GalleryPublicLink> {
	return checked(await request.post(`${api}/${id}/public-links?format=json`, { headers, data: { policy: viewOnly, ...data } }), 201)
}
async function publish(request: APIRequestContext, id: number) {
	await checked(await request.post(`${api}/${id}/publish?format=json`, { headers, data: { downloadScope: 'none' } }))
}
async function duplicate(request: APIRequestContext, id: number, title: string): Promise<Gallery> {
	return checked(await request.post(`${api}/${id}/duplicate?format=json`, { headers, data: { title } }), 201)
}
async function cleanup(request: APIRequestContext, ids: number[]) {
	for (const id of ids) {
		await request.delete(`${api}/${id}/publish?format=json`, { headers })
		await request.delete(`${api}/${id}?format=json`, { headers })
	}
}
async function source(request: APIRequestContext, title: string): Promise<Gallery> {
	const { folderId } = JSON.parse(await readFile('test-results-e2e-state.json', 'utf8')) as { folderId: number }
	const created = await checked<Gallery>(await request.post(`${api}?format=json`, { headers, data: { folderId, title, settings: {
		publicLocale: 'en', mode: 'collaboration', presentation: { accentColor: '#7a3e9d', layout: 'masonry' },
	} } }), 201)
	await publish(request, created.id)
	return get(request, created.id)
}
async function login(page: Page) {
	await page.goto('/apps/proofing_gallery/')
	await page.getByRole('textbox', { name: /Account name/ }).fill('admin')
	await page.getByRole('textbox', { name: 'Password' }).fill('admin')
	await page.getByRole('button', { name: 'Log in', exact: true }).click()
	await expect(page.getByRole('heading', { name: 'Galleries', level: 1 })).toBeVisible()
}

test('a duplicate is a draft with the same settings and inactive copies of the client links', async ({ request }) => {
	const original = await source(request, `Duplicate source ${Date.now()}`)
	const ids = [original.id]
	try {
		const family = await createLink(request, original.id, { name: 'Family', password: 'Family-Secret-2026', publicLocale: 'de', policy: { ...viewOnly, likes: true, comments: true } }) // gitleaks:allow -- E2E test password
		await createLink(request, original.id, { name: 'Press' })
		const before = await links(request, original.id)

		const copy = await duplicate(request, original.id, `${original.title} (copy)`)
		ids.push(copy.id)
		expect(copy.status).toBe('draft')
		expect(copy.title).toBe(`${original.title} (copy)`)
		expect(copy.folderId).toBe(original.folderId)
		expect(copy.purpose).toBe(original.purpose)
		expect(copy.settings.presentation.accentColor).toBe(original.settings.presentation.accentColor)
		expect(copy.settings.presentation.layout).toBe(original.settings.presentation.layout)
		expect(copy.settings.mode).toBe('collaboration')

		// The original keeps its links untouched.
		expect(await links(request, original.id)).toEqual(before)

		const copied = await links(request, copy.id)
		expect(copied.map(link => [link.name, link.status, link.url, link.passwordProtected])).toEqual([
			['Family', 'inactive', null, false],
			['Press', 'inactive', null, false],
		])
		const copiedFamily = copied.find(link => link.name === 'Family')!
		expect(copiedFamily.policy).toEqual(family.policy)
		expect(copiedFamily.publicLocale).toBe('de')

		// Inactive links can be prepared before publishing, but not activated.
		const renamed = await checked<GalleryPublicLink>(await request.put(`${api}/${copy.id}/public-links/${copiedFamily.id}?format=json`, { headers, data: {
			name: 'Family and friends', policy: copiedFamily.policy, startPath: '', allowedRoots: [], viewMode: copiedFamily.viewMode, groupDepth: copiedFamily.groupDepth,
			minOwnerRating: 0, publicLocale: 'de', reviewEnabled: copiedFamily.reviewEnabled, feedbackPolicyMode: 'custom', permissionsPolicyMode: 'custom', navigationPolicyMode: 'custom',
		} }))
		expect([renamed.name, renamed.status, renamed.url]).toEqual(['Family and friends', 'inactive', null])
		expect((await request.post(`${api}/${copy.id}/public-links/${copiedFamily.id}/activate?format=json`, { headers, data: {} })).status()).toBe(422)

		await publish(request, copy.id)
		const activated = await checked<GalleryPublicLink>(await request.post(`${api}/${copy.id}/public-links/${copiedFamily.id}/activate?format=json`, { headers, data: { password: 'New-Secret-2026' } }))
		expect(activated.status).toBe('active')
		expect(activated.name).toBe('Family and friends')
		expect(activated.passwordProtected).toBe(true)
		expect(activated.url).toMatch(/\/s\/[A-Za-z0-9]+$/)
		expect(before.map(link => link.url)).not.toContain(activated.url)
		expect(activated.policy).toEqual(family.policy)

		// A copied link that is not wanted is removed without touching any share.
		const press = (await links(request, copy.id)).find(link => link.name === 'Press')!
		const removed = await checked<GalleryPublicLink>(await request.delete(`${api}/${copy.id}/public-links/${press.id}?format=json`, { headers }))
		expect(removed.status).toBe('revoked')
		expect((await links(request, copy.id)).filter(link => link.status === 'inactive')).toEqual([])
	} finally {
		await cleanup(request, ids)
	}
})

test('the gallery list duplicates a gallery and opens the copy', async ({ page, request }) => {
	test.setTimeout(120_000)
	const original = await source(request, `Duplicate list ${Date.now()}`)
	const ids = [original.id]
	try {
		await createLink(request, original.id, { name: 'Client' })
		await login(page)
		for (const width of [1440, 390]) {
			await page.setViewportSize({ width, height: 900 })
			await page.goto('/apps/proofing_gallery/')
			// The first copy's title contains the original title, so the menu is found by its exact name.
			await page.getByRole('button', { name: `Actions for ${original.title}`, exact: true }).click()
			await page.getByRole('menuitem', { name: 'Duplicate…', exact: true }).click()
			const dialog = page.getByRole('dialog', { name: 'Duplicate gallery' })
			await expect(dialog).toBeVisible()
			const title = dialog.getByRole('textbox', { name: 'Title of the copy' })
			await expect(title).toHaveValue(`${original.title} (copy)`)
			await title.fill(`${original.title} ${width}`)
			await dialog.getByRole('button', { name: 'Duplicate', exact: true }).click()
			await expect(page).toHaveURL(/#gallery\/\d+/)
			const copyId = Number(/#gallery\/(\d+)/.exec(page.url())![1])
			ids.push(copyId)
			expect(copyId).not.toBe(original.id)
			expect((await get(request, copyId)).title).toBe(`${original.title} ${width}`)
			expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)

			await publish(request, copyId)
			await page.goto(`/apps/proofing_gallery/#gallery/${copyId}/share`)
			await page.reload()
			const row = page.locator('[data-client-link-id]').filter({ hasText: 'Client' })
			await expect(row.locator('.link-card__status')).toHaveText('Not active yet')
			await row.getByRole('button', { name: 'Activate link', exact: true }).click()
			const editor = page.getByRole('dialog').filter({ hasText: 'Activate client link' })
			await expect(editor.locator('input[name="linkPassword"]')).toBeVisible()
			await editor.getByRole('button', { name: 'Activate link', exact: true }).click()
			const active = page.locator('[data-client-link-id]').filter({ hasText: 'Client' })
			await expect(active.locator('.link-card__status')).toHaveText('Active')
			expect(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth)).toBe(true)
		}
	} finally {
		await cleanup(request, ids)
	}
})
