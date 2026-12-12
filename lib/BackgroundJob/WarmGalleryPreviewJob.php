<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\BackgroundJob;

use OCA\ProofingGallery\Db\GalleryMapper;
use OCA\ProofingGallery\Domain\GalleryStatus;
use OCA\ProofingGallery\Service\PreviewWarmProgress;
use OCA\ProofingGallery\Service\PreviewWarmService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;

/**
 * Renders the public derivatives of a published gallery ahead of its guests: the cover and hero
 * first, then the grid size of every photograph, then the lightbox sizes. Each run works for a
 * bounded time and queues its continuation, so a large gallery never blocks other cron jobs.
 */
final class WarmGalleryPreviewJob extends QueuedJob {
	public const RUN_SECONDS = 40;

	public function __construct(
		ITimeFactory $time,
		private GalleryMapper $galleries,
		private PreviewWarmService $previews,
		private IJobList $jobs,
		private LoggerInterface $logger,
		private PreviewWarmProgress $progress,
	) {
		parent::__construct($time);
	}

	/** @param mixed $argument */
	protected function run($argument): void {
		$galleryId = (int)($argument['galleryId'] ?? 0);
		if ($galleryId < 1) return;
		$phase = (string)($argument['phase'] ?? 'grid');
		$offset = max(0, (int)($argument['offset'] ?? 0));
		if (!isset(PreviewWarmService::MEDIA_SIZES[$phase])) return;
		try {
			$gallery = $this->galleries->find($galleryId);
		} catch (DoesNotExistException) {
			return;
		}
		// A gallery taken offline needs no derivatives; publishing it again queues a new run.
		if ($gallery->getStatus() !== GalleryStatus::Published->value || $gallery->getArchivedAt() !== null) {
			$this->progress->finish($galleryId);
			return;
		}
		$total = $phase === 'grid' && $offset === 0 ? null : $this->progress->total($galleryId);
		try {
			$total ??= $this->previews->mediaTotal($gallery);
			$this->progress->record($galleryId, $phase, $offset, $total);
		} catch (\Throwable) {
			$total = 0;
		}
		if ($phase === 'grid' && $offset === 0) {
			try {
				$this->previews->warm($gallery);
			} catch (\Throwable $exception) {
				$this->logger->warning('Gallery cover could not be warmed', ['galleryId' => $galleryId, 'exception' => $exception]);
			}
		}
		try {
			$result = $this->previews->warmMedia($gallery, $phase, $offset, microtime(true) + self::RUN_SECONDS);
		} catch (\Throwable $exception) {
			$this->logger->warning('Gallery previews could not be warmed', [
				'galleryId' => $galleryId,
				'exception' => $exception,
			]);
			$this->progress->finish($galleryId);
			return;
		}
		$next = self::continuation($galleryId, $phase, $result['next']);
		if ($next === null) {
			$this->progress->finish($galleryId);
			return;
		}
		if ($total > 0) $this->progress->record($galleryId, $next['phase'], $next['offset'], $total);
		$this->jobs->add(self::class, $next);
	}

	/** @return ?array{galleryId: int, phase: string, offset: int} */
	public static function continuation(int $galleryId, string $phase, ?int $next): ?array {
		if ($next !== null) return ['galleryId' => $galleryId, 'phase' => $phase, 'offset' => $next];
		if ($phase === 'grid') return ['galleryId' => $galleryId, 'phase' => 'lightbox', 'offset' => 0];
		return null;
	}
}
