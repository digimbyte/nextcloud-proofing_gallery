<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Service;

use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\MediaIndexMapper;
use OCA\ProofingGallery\Dto\GallerySettings;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

final class PreviewWarmService {
	/**
	 * The derivatives the public gallery requests for every photograph, by phase. The grid comes
	 * first, so the first screen guests see is ready before the lightbox sizes are rendered.
	 *
	 * @var array<string, list<array{int, int, string}>>
	 */
	public const MEDIA_SIZES = [
		'grid' => [[900, 900, 'fit']],
		'lightbox' => [[2400, 2400, 'fit'], [180, 140, 'cover']],
	];
	private const PAGE_SIZE = 50;

	public function __construct(
		private IRootFolder $rootFolder,
		private WatermarkPreviewService $watermarks,
		private GalleryArtworkService $artwork,
		private MediaIndexMapper $mediaIndex,
		private FolderService $folders,
		private CollectionService $collections,
		private LoggerInterface $logger,
	) {
	}

	public function warm(Gallery $gallery): void {
		$settings = GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR));
		$cover = $this->artwork->cover($gallery);
		if ($cover !== null && str_starts_with($cover->getMimeType(), 'image/')) {
			$this->watermarks->render($cover, 900, 900, $settings->presentation, $gallery->getOwnerUid(), 'fit');
		}
		$heroId = GalleryArtworkService::heroFileId($settings->presentation);
		if ($heroId !== null) {
			foreach ($this->rootFolder->getUserFolder($gallery->getOwnerUid())->getById($heroId) as $node) {
				if ($node instanceof File && str_starts_with($node->getMimeType(), 'image/') && $node->isReadable()) {
					$this->watermarks->render($node, 1800, 1000, GallerySettings::defaults()->presentation, $gallery->getOwnerUid(), 'cover');
					break;
				}
			}
		}
	}

	/**
	 * Renders the public derivatives of one phase in gallery order, starting at $offset, until
	 * every photograph is done or $deadline (a microtime) has passed.
	 *
	 * @return array{next: ?int, rendered: int} the offset to continue at (null when the phase is complete)
	 */
	public function warmMedia(Gallery $gallery, string $phase, int $offset, float $deadline): array {
		$sizes = self::MEDIA_SIZES[$phase] ?? throw new \InvalidArgumentException('Unknown preview warm phase');
		$presentation = GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR))->presentation;
		$owner = $gallery->getOwnerUid();
		$rendered = 0;
		$source = null;
		while (true) {
			$page = $this->mediaPage($gallery, $offset, $source);
			foreach ($page as $file) {
				$offset++;
				if ($file !== null && str_starts_with($file->getMimeType(), 'image/')) {
					foreach ($sizes as [$width, $height, $mode]) {
						try {
							if ($this->watermarks->ensure($file, $width, $height, $presentation, $owner, $mode)) $rendered++;
						} catch (\Throwable $exception) {
							// One unreadable or unsupported photograph must not stop the rest of the gallery.
							$this->logger->info('Gallery preview could not be warmed', ['galleryId' => $gallery->getId(), 'fileId' => $file->getId(), 'exception' => $exception]);
							break;
						}
					}
				}
				if (microtime(true) >= $deadline) return ['next' => $offset, 'rendered' => $rendered];
			}
			if (count($page) < self::PAGE_SIZE) return ['next' => null, 'rendered' => $rendered];
		}
	}

	/** How many entries the media phases walk, in the same order and counting as warmMedia. */
	public function mediaTotal(Gallery $gallery): int {
		if ($gallery->getSourceType() !== 'collection') return $this->mediaIndex->countGallery((int)$gallery->getId());
		$total = 0;
		foreach ($this->collections->availableFileStream($gallery) as $_) $total++;
		return $total;
	}

	/**
	 * One page of the gallery's media in display order; entries that no longer resolve are null,
	 * so offsets stay stable.
	 *
	 * @return list<?File>
	 */
	private function mediaPage(Gallery $gallery, int $offset, ?Folder &$source): array {
		if ($gallery->getSourceType() === 'collection') {
			$page = [];
			$position = 0;
			foreach ($this->collections->availableFileStream($gallery) as ['file' => $file]) {
				if ($position++ < $offset) continue;
				$page[] = $file;
				if (count($page) === self::PAGE_SIZE) break;
			}
			return $page;
		}
		$ids = $this->mediaIndex->fileIds((int)$gallery->getId(), self::PAGE_SIZE, $offset);
		if ($ids === []) return [];
		$source ??= $this->folders->resolveFolder($gallery->getOwnerUid(), $gallery->getFolderId());
		return array_map(function (int $id) use ($source): ?File {
			try {
				return $this->folders->resolveMediaIn($source, $id);
			} catch (\Throwable) {
				return null;
			}
		}, $ids);
	}
}
