import { flushPromises, shallowMount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

const presentation = { view: true, likes: false, colors: false, comments: false, annotations: false, selections: false, ratings: false, pick: false, upload: false, export: false, metadata: false, downloadScope: 'none' as const }
const proofing = { ...presentation, likes: true, comments: true, selections: true }

const api = vi.hoisted(() => ({
	fetchPublicLinks: vi.fn(),
	fetchShareAudit: vi.fn().mockResolvedValue({ items: [], total: 0, nextCursor: null }),
	savePublicLink: vi.fn(),
}))

vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/vue/components/NcButton', () => ({ default: { template: '<button><slot /></button>' } }))
vi.mock('@nextcloud/vue/components/NcModal', () => ({ default: { template: '<div><slot /></div>' } }))
vi.mock('./FeedbackPermissionFields.vue', () => ({ default: { template: '<span />' } }))
vi.mock('./PublicLinkAccessFields.vue', () => ({ default: { template: '<span />' } }))
vi.mock('./PublicShareRecoveryForm.vue', () => ({ default: { template: '<span />' } }))
vi.mock('./GalleryHelpTopic.vue', () => ({ default: { template: '<span />' } }))
vi.mock('./ClientLinkQrDialog.vue', () => ({ default: { template: '<span />' } }))
vi.mock('../services/galleryApi.ts', () => ({
	fetchGallery: vi.fn(),
	fetchPublicLinks: api.fetchPublicLinks,
	fetchShareAudit: api.fetchShareAudit,
	makePublicLinkPrimary: vi.fn(),
	requestCustomDomain: vi.fn(),
	revokeCustomDomain: vi.fn(),
	revokePublicLink: vi.fn(),
	savePublicLink: api.savePublicLink,
}))

import { createDefaultGallerySettings } from '../domain/gallerySettings.ts'
import type { Gallery, GalleryPublicLink } from '../types.ts'
import PublicLinkManager from './PublicLinkManager.vue'

function link(overrides: Partial<GalleryPublicLink>): GalleryPublicLink {
	return {
		id: 7, galleryId: 3, name: 'Client', status: 'active', expiresAt: '2027-01-31', expired: false, primary: false,
		policy: { ...presentation }, feedbackPolicyMode: 'custom', permissionsPolicyMode: 'custom', navigationPolicyMode: 'custom',
		startPath: '', viewMode: 'folder', groupDepth: 1, minOwnerRating: 0, publicLocale: null, reviewEnabled: false,
		reviewDueDate: null, reviewSelectionMinimum: null, reviewSelectionMaximum: null,
		review: {} as GalleryPublicLink['review'], createdAt: 0, updatedAt: 0, revokedAt: null, url: 'https://example.test/s/x', customDomain: null,
		...overrides,
	}
}

async function editLink(item: GalleryPublicLink) {
	api.fetchPublicLinks.mockResolvedValue({ items: [item], presets: { presentation, proofing } })
	api.savePublicLink.mockResolvedValue(item)
	const wrapper = shallowMount(PublicLinkManager, {
		props: { gallery: { id: 3, status: 'published', purpose: 'proofing', source: { type: 'folder', folderId: 1, displayPath: '/Photos/Client', state: 'readable' }, availableCapabilities: {} } as unknown as Gallery, settings: createDefaultGallerySettings() },
		global: { renderStubDefaultSlot: true },
	})
	await flushPromises()
	;(wrapper.vm as unknown as { edit: (value: GalleryPublicLink) => void }).edit(item)
	await flushPromises()
	return wrapper
}

describe('PublicLinkManager editing', () => {
	it('keeps the expiration date when an existing link is saved', async () => {
		const wrapper = await editLink(link({}))
		expect((wrapper.find('input[name="linkExpiry"]').element as HTMLInputElement).value).toBe('2027-01-31')
		await wrapper.find('form.link-editor').trigger('submit')
		await flushPromises()
		expect(api.savePublicLink).toHaveBeenCalledWith(3, 7, expect.objectContaining({ expiresAt: '2027-01-31' }))
	})

	it('shows the preset that matches the stored permissions', async () => {
		const wrapper = await editLink(link({ policy: { ...proofing } }))
		expect((wrapper.find('select[name="linkPreset"]').element as HTMLSelectElement).value).toBe('proofing')
	})

	it('marks permissions that match no preset as custom', async () => {
		const wrapper = await editLink(link({ policy: { ...presentation, ratings: true } }))
		expect((wrapper.find('select[name="linkPreset"]').element as HTMLSelectElement).value).toBe('custom')
	})
})
