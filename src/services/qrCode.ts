import QRCode from 'qrcode'

export interface ClientLinkQr { png: string; svg: string }

// QR codes are generated in the browser: the client link never goes to a third party.
export async function generateClientLinkQr(url: string): Promise<ClientLinkQr> {
	const options = { errorCorrectionLevel: 'M' as const, margin: 2, color: { dark: '#111111', light: '#ffffff' } }
	const [png, svg] = await Promise.all([
		QRCode.toDataURL(url, { ...options, width: 480 }),
		QRCode.toString(url, { ...options, type: 'svg' }),
	])
	return { png, svg }
}

export function downloadClientLinkQr(qr: ClientLinkQr, kind: 'png' | 'svg', basename: string): void {
	const href = kind === 'png' ? qr.png : URL.createObjectURL(new Blob([qr.svg], { type: 'image/svg+xml' }))
	const link = document.createElement('a')
	link.href = href
	link.download = `${basename || 'gallery'}-qr.${kind}`
	link.click()
	if (kind === 'svg') URL.revokeObjectURL(href)
}
