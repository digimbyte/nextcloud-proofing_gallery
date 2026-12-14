import axios from '@nextcloud/axios'
import { beforeEach, expect, it, vi } from 'vitest'
import { useOwnerMediaFeedback } from './useOwnerMediaFeedback.ts'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (path: string) => path }))
beforeEach(() => vi.resetAllMocks())

it('keeps cached grid counts until a forced refresh succeeds', async () => {
	const { feedback, loadFeedback } = useOwnerMediaFeedback(() => 7)
	const original = { likes: 0, selections: 0, comments: 3 }
	vi.mocked(axios.get).mockResolvedValueOnce({ data: { items: { 10: original } } })
	await loadFeedback([10])
	await loadFeedback([10])
	expect(axios.get).toHaveBeenCalledTimes(1)
	vi.mocked(axios.get).mockRejectedValueOnce(new Error('Unavailable'))
	await loadFeedback([10], false, true)
	expect(feedback.value[10]).toEqual(original)
	vi.mocked(axios.get).mockResolvedValueOnce({ data: { items: { 10: { ...original, comments: 1 } } } })
	await loadFeedback([10], false, true)
	expect(feedback.value[10]?.comments).toBe(1)
})
