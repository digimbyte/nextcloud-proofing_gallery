<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Service;

use OCP\ICache;
use OCP\ICacheFactory;

/**
 * How far the background job has prepared a published gallery's previews, so the Studio can say
 * when guests will see sharp photos without waiting. Kept in the distributed cache: losing it only
 * hides the hint, never the previews.
 */
final class PreviewWarmProgress {
	private const TTL = 3600;
	private readonly ICache $cache;

	public function __construct(ICacheFactory $caches) {
		$this->cache = $caches->createDistributed('proofing_gallery_warm');
	}

	public function record(int $galleryId, string $phase, int $offset, int $total): void {
		$this->cache->set((string)$galleryId, json_encode(['phase' => $phase, 'offset' => $offset, 'total' => $total], JSON_THROW_ON_ERROR), self::TTL);
	}

	public function total(int $galleryId): ?int {
		return $this->read($galleryId)['total'] ?? null;
	}

	public function finish(int $galleryId): void {
		$this->cache->remove((string)$galleryId);
	}

	/** @return array{state: 'idle'}|array{state: 'running', phase: string, done: int, total: int} */
	public function present(int $galleryId): array {
		$row = $this->read($galleryId);
		if ($row === null || $row['total'] < 1) return ['state' => 'idle'];
		// Both phases walk the whole gallery once: grid sizes first, then lightbox sizes.
		$done = min($row['total'], $row['offset']) + ($row['phase'] === 'lightbox' ? $row['total'] : 0);
		return ['state' => 'running', 'phase' => $row['phase'], 'done' => $done, 'total' => $row['total'] * 2];
	}

	/** @return array{phase: string, offset: int, total: int}|null */
	private function read(int $galleryId): ?array {
		$stored = $this->cache->get((string)$galleryId);
		if (!is_string($stored)) return null;
		$row = json_decode($stored, true);
		if (!is_array($row) || !in_array($row['phase'] ?? null, ['grid', 'lightbox'], true)) return null;
		return ['phase' => (string)$row['phase'], 'offset' => max(0, (int)($row['offset'] ?? 0)), 'total' => max(0, (int)($row['total'] ?? 0))];
	}
}
