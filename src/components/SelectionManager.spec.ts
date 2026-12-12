import { flushPromises, mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'
import SelectionManager from './SelectionManager.vue'

const api = vi.hoisted(() => ({
	fetchOwnerSelections: vi.fn(),
	deleteOwnerSelection: vi.fn(), exportOwnerSelectionXmp: vi.fn(), fetchOwnerSelectionExportPreview: vi.fn(),
	ownerPreviewUrl: vi.fn(() => ''), ownerSelectionExportUrl: vi.fn(() => ''), updateOwnerSelection: vi.fn(),
	fetchStoryMedia: vi.fn(async () => ({ items: [], missingIds: [] })),
}))
vi.mock('../services/galleryApi.ts', () => api)
vi.mock('./OwnerPhotoViewer.vue', () => ({ default: { template: '<span />' } }))
vi.mock('../services/confirmAction.ts', () => ({ confirmAction: vi.fn() }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({
	t: (_app: string, text: string, values: Record<string, string> = {}) => text.replace(/\{(\w+)\}/g, (_match, key) => String(values[key] ?? '')),
	n: (_app: string, _one: string, other: string, count: number) => other.replace('%n', String(count)),
	getCanonicalLocale: () => 'en-US',
}))
const { stub } = vi.hoisted(() => ({ stub: (tag: string) => ({ default: { template: `<${tag}><slot /></${tag}>` } }) }))
vi.mock('@nextcloud/vue/components/NcButton', () => stub('button'))
vi.mock('@nextcloud/vue/components/NcEmptyContent', () => stub('div'))
vi.mock('@nextcloud/vue/components/NcLoadingIcon', () => stub('span'))
vi.mock('@nextcloud/vue/components/NcTextField', () => stub('label'))
vi.mock('./GalleryActionsMenu.vue', () => stub('div'))

const selection = (id: string, status: 'open' | 'submitted' | 'completed') => ({ id, name: `Selection ${id}`, message: '', status, fileIds: [1], updatedAt: 1797152400, author: 'Client' })

describe('selection manager', () => {
	it('lists everything a client sent and the photographer has not completed under Open, review submissions first', async () => {
		api.fetchOwnerSelections.mockResolvedValue({ items: [selection('a', 'open'), selection('b', 'submitted'), selection('c', 'completed')], total: 3, nextCursor: null })
		const wrapper = mount(SelectionManager, { props: { galleryId: 1, editable: true } })
		await flushPromises()
		const filters = wrapper.findAll('.selection-manager__filters button').map(button => button.text().replace(/\s+/g, ' '))
		expect(filters).toEqual(['Open 2', 'Completed 1', 'All 3'])
		expect(wrapper.findAll('h3').map(heading => heading.text())).toEqual(['Selection b', 'Selection a'])
		expect(wrapper.findAll('.selection-card__status').map(status => status.text())).toEqual(['Submitted for decision', 'Open'])
	})
})
