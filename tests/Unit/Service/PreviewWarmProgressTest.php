<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Tests\Unit\Service;

use OCA\ProofingGallery\Service\PreviewWarmProgress;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\TestCase;

final class PreviewWarmProgressTest extends TestCase {
	public function testCountsBothPhasesAndForgetsAFinishedGallery(): void {
		$progress = $this->progress();
		self::assertSame(['state' => 'idle'], $progress->present(7));

		$progress->record(7, 'grid', 120, 300);
		self::assertSame(['state' => 'running', 'phase' => 'grid', 'done' => 120, 'total' => 600], $progress->present(7));
		self::assertSame(300, $progress->total(7));

		$progress->record(7, 'lightbox', 50, 300);
		self::assertSame(['state' => 'running', 'phase' => 'lightbox', 'done' => 350, 'total' => 600], $progress->present(7));

		$progress->finish(7);
		self::assertSame(['state' => 'idle'], $progress->present(7));
		self::assertNull($progress->total(7));
	}

	public function testAnEmptyGalleryShowsNoProgress(): void {
		$progress = $this->progress();
		$progress->record(8, 'grid', 0, 0);
		self::assertSame(['state' => 'idle'], $progress->present(8));
	}

	private function progress(): PreviewWarmProgress {
		$store = [];
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$store): mixed { return $store[$key] ?? null; });
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$store): bool { $store[$key] = $value; return true; });
		$cache->method('remove')->willReturnCallback(static function (string $key) use (&$store): bool { unset($store[$key]); return true; });
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		return new PreviewWarmProgress($factory);
	}
}
