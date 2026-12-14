<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Service;

use OCA\ProofingGallery\Db\CommentReadRepository;
use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCA\ProofingGallery\Domain\FeedbackVisibility;
use OCA\ProofingGallery\Dto\GallerySettings;
use OCA\ProofingGallery\Dto\PublicShareContext;
use OCA\ProofingGallery\Exception\FolderAccessException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;

/** The same visibility checks govern bodies, aggregate badges and receipts. */
class CommentBadgeService {
	public function __construct(
		private CommentReadRepository $reads,
		private FolderService $folders,
		private CollectionService $collections,
		private PublicMediaResolver $publicMedia,
		private FeedbackPolicyService $feedback,
		private MediaTypePolicy $mediaTypes,
	) {
	}

	/** @param list<int> $ids
	 * @return array<int, array{count:int, hasUnread:bool}> */
	public function summaries(Gallery $gallery, ?CollaborationActor $viewer, array $ids, ?PublicShareContext $context = null): array {
		$settings = $context !== null ? $context->settings : GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR));
		$result = array_fill_keys($ids, ['count' => 0, 'hasUnread' => false]);
		if (!$this->feedback->effective($settings, $context?->policy)['comments']) return $result;
		$root = $gallery->getSourceType() === 'collection' ? null : ($context !== null ? $context->root : $this->folders->resolveFolder($gallery->getOwnerUid(), $gallery->getFolderId()));
		$targets = [];
		if ($root === null) {
			$targets = $this->collections->resolveMediaMany($gallery, $ids);
		} else {
			foreach (array_unique($ids) as $id) {
				$nodes = (int)$root->getId() === $id ? [$root] : $root->getById($id);
				foreach ($nodes as $node) {
					if (!$node->isReadable() || (!$root->isSubNode($node) && $node->getId() !== $root->getId())) continue;
					$relative = ltrim(substr($node->getPath(), strlen(rtrim($root->getPath(), '/'))), '/');
					if (!MediaTypePolicy::visiblePath($relative) || ($context !== null && $context->scope->multiRoot && !$context->scope->visiblePath($relative))) continue;
					$targets[(int)$node->getId()] = $node;
				}
			}
		}
		if ($targets === []) return $result;
		$hasFolders = array_filter($targets, static fn ($node): bool => $node instanceof Folder) !== [];
		$private = $context !== null && $settings->review->visibility === FeedbackVisibility::Private;
		$byFile = [];
		foreach ($this->reads->summaries($gallery->getId(), $viewer, $private, $hasFolders ? null : array_keys($targets)) as $row) {
			$byFile[(int)$row['file_id']] = ['count' => (int)$row['count'], 'hasUnread' => (bool)$row['unread']];
		}
		$fileIds = array_keys($byFile);
		if ($context !== null) $files = $this->publicMedia->resolveMany($context, $fileIds);
		elseif ($root === null) $files = array_intersect_key($targets, $byFile);
		else {
			$files = [];
			foreach ($fileIds as $fileId) {
				foreach ($root->getById($fileId) as $node) {
					if ($node instanceof File && $this->mediaTypes->visibleFile($root, $node)) $files[(int)$node->getId()] = $node;
				}
			}
		}
		foreach ($files as $fileId => $file) {
			if (!str_starts_with($file->getMimeType(), 'image/')) continue;
			$summary = $byFile[$fileId];
			foreach ($targets as $id => $target) {
				if ($target instanceof File && $id === $fileId) $result[$id] = $summary;
				elseif ($target instanceof Folder && str_starts_with($file->getPath(), rtrim($target->getPath(), '/') . '/')) {
					$result[$id]['count']++;
					$result[$id]['hasUnread'] = $result[$id]['hasUnread'] || $summary['hasUnread'];
				}
			}
		}
		return $result;
	}

	/** @param list<int> $commentIds */
	public function acknowledge(Gallery $gallery, CollaborationActor $viewer, int $fileId, array $commentIds, ?PublicShareContext $context = null): void {
		$settings = $context !== null ? $context->settings : GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR));
		if (!$this->feedback->effective($settings, $context?->policy)['comments']) throw new \InvalidArgumentException('Comments are disabled');
		$this->resolve($gallery, $fileId, null, $context);
		$private = $context !== null && $settings->review->visibility === FeedbackVisibility::Private;
		$visible = array_map(static fn (array $row): int => (int)$row['id'], array_filter(
			$this->reads->comments($gallery->getId(), $viewer, $private, $fileId, $commentIds),
			static fn (array $row): bool => $row['read_id'] === null && !$viewer->owns($row),
		));
		$accepted = array_values(array_intersect($visible, $commentIds));
		$this->reads->acknowledge($gallery->getId(), $fileId, $viewer, $accepted);
	}

	private function resolve(Gallery $gallery, int $fileId, ?Folder $root, ?PublicShareContext $context): File {
		if ($context !== null) return $this->publicMedia->resolve($context, $fileId);
		if ($gallery->getSourceType() === 'collection') return $this->collections->resolveMedia($gallery, $fileId);
		return $this->folders->resolveMediaIn($root ?? $this->folders->resolveFolder($gallery->getOwnerUid(), $gallery->getFolderId()), $fileId);
	}

	/** @return list<int> */
	public static function parseIds(string $value): array {
		if (strlen($value) > 4400 || preg_match('/^[1-9][0-9]*(,[1-9][0-9]*)*$/D', $value) !== 1) throw new \InvalidArgumentException('Specify up to 200 positive IDs');
		$ids = explode(',', $value);
		if (count($ids) > 200) throw new \InvalidArgumentException('Specify up to 200 positive IDs');
		foreach ($ids as $id) if (filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) throw new \InvalidArgumentException('Invalid ID');
		return array_values(array_unique(array_map('intval', $ids)));
	}
}
