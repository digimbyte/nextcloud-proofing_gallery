<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Service;

use InvalidArgumentException;
use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\GalleryMapper;
use OCA\ProofingGallery\Dto\GallerySettings;

/**
 * Uses an existing gallery as a template: a new draft with the same source,
 * settings and design, and its client links as inactive links. Client data
 * (selections, comments, guests, event recipients) is never copied.
 */
final class GalleryDuplicationService {
	private const ARTWORK_KEYS = ['coverFileId', 'heroFileId', 'logoFileId'];

	public function __construct(
		private GalleryAccessService $access,
		private GalleryCreationService $creation,
		private CollectionService $collections,
		private PublicLinkManagerService $publicLinks,
		private GalleryMapper $galleries,
		private GalleryInputValidator $input,
	) {
	}

	public function duplicate(string $ownerUid, int $sourceId, string $title): Gallery {
		$source = $this->access->owner($ownerUid, $sourceId);
		$settings = json_decode($source->getSettings(), true, flags: JSON_THROW_ON_ERROR);
		if (!is_array($settings)) throw new InvalidArgumentException('The gallery settings cannot be copied');
		$collection = $source->getSourceType() === 'collection';
		$artwork = [];
		if ($collection) {
			// An empty collection cannot reference artwork; it returns once the files are copied.
			foreach (self::ARTWORK_KEYS as $key) {
				$artwork[$key] = $settings['presentation'][$key] ?? null;
				$settings['presentation'][$key] = null;
			}
		}
		$copy = $this->creation->create(
			$ownerUid,
			$title,
			$collection ? null : $source->getFolderId(),
			$settings,
			$source->getSourceType(),
			$source->getPurpose(),
			$source->getDeliveryMode(),
		);
		if ($collection) $copy = $this->copyCollection($source, $copy, $artwork);
		$this->publicLinks->copyInactive($source, $copy);
		return $copy;
	}

	/** @param array<string, mixed> $artwork */
	private function copyCollection(Gallery $source, Gallery $copy, array $artwork): Gallery {
		$items = [];
		foreach ($this->collections->document($source)['items'] as $item) {
			if ($item['state'] !== 'available') continue;
			$items[] = ['sourceGalleryId' => (int)$item['sourceGalleryId'], 'fileId' => (int)$item['fileId']];
		}
		if ($items === []) return $copy;
		$this->collections->replace($copy, (int)$this->collections->document($copy)['revision'], $items);
		$copy = $this->galleries->find((int)$copy->getId());
		$values = json_decode($copy->getSettings(), true, flags: JSON_THROW_ON_ERROR);
		foreach (self::ARTWORK_KEYS as $key) {
			if ($artwork[$key] !== null) $values['presentation'][$key] = $artwork[$key];
		}
		$settings = GallerySettings::fromArray($values);
		try {
			$this->input->assertPresentationAssets($copy, $settings);
		} catch (InvalidArgumentException) {
			// Artwork outside the copied files falls back to the automatic choice.
			return $copy;
		}
		$copy->setSettings(json_encode($settings, JSON_THROW_ON_ERROR));
		return $this->galleries->update($copy);
	}
}
