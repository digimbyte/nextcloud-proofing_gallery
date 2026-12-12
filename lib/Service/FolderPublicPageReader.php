<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Service;

use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Dto\PublicShareContext;
use OCA\ProofingGallery\Dto\PublicGalleryQuery;
use OCA\ProofingGallery\Dto\PublicGalleryPage;
use OCA\ProofingGallery\Domain\MediaSort;
use OCA\ProofingGallery\Domain\PublicPagePagination;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\ICache;
use OCP\ICacheFactory;

final class FolderPublicPageReader {
	/** How many folder levels are searched for visible media before a folder is kept anyway. */
	private const FOLDER_PROBE_DEPTH = 4;

	private const ORDER_TTL = 300;
	private readonly CompressedListCache $orders;
	private readonly ?ICache $folderMedia;
	/** @var array<string, bool> */
	private array $probed = [];

	public function __construct(private MediaIndexService $mediaIndex, private MediaMetadataService $metadata, private MediaTypePolicy $mediaTypes, private PolicyService $policies, private PublicMediaVisibility $visibility, ICacheFactory $cacheFactory) {
		$this->orders = new CompressedListCache($cacheFactory->createDistributed('proofing_gallery_order'));
		$this->folderMedia = $cacheFactory->isAvailable() ? $cacheFactory->createDistributed('proofing_gallery_folder_media') : null;
	}

	public function read(PublicShareContext $context, PublicGalleryQuery $query): PublicGalleryPage {
		$gallery = $context->gallery;
		$path = $query->path;
		$multiRoot = $context->scope->multiRoot;
		$scopedRoot = $context->root;
		$groupDepth = max(1, min(8, $context->link->getGroupDepth() ?: $context->settings->navigation->groupDepth));

		$eventAlbums = $gallery->getDeliveryMode() === 'event' && $path === '' && $multiRoot;
		$rootDetails = $gallery->getDeliveryMode() === 'event' && $multiRoot ? $context->scope->details : [];
		if ($eventAlbums) {
			$nodes = [];
			$eventRoots = [];
			foreach ($rootDetails as $detail) {
				try { $node = $scopedRoot->get($detail['path']); } catch (\Throwable) { continue; }
				if (!$node instanceof Folder || !$node->isReadable() || !$scopedRoot->isSubNode($node)) continue;
				$nodes[] = $node;
				$eventRoots[$node->getId()] = $detail;
			}
			$ordered = $this->orderNodes($context, $query, $nodes, true, $eventRoots);
			return $this->page($context, $query, self::matching(self::entries($ordered), $query->search), self::nodeMap($ordered), $eventRoots, true, $rootDetails, $groupDepth)
				?? throw new \LogicException('Gallery page unavailable');
		}

		// The sorted order is cached per folder etag, so scrolling through many batches
		// does not list and sort the whole folder again for every request.
		$currentFolder = $this->folderAt($scopedRoot, $path);
		$key = $this->orderKey($context, $query, $currentFolder, $groupDepth);
		$cached = $this->orders->get($key);
		if (is_array($cached)) {
			$nodeFor = $this->childResolver($currentFolder, count($cached));
			$page = $this->page($context, $query, $this->visible($context, self::matching($cached, $query->search), $nodeFor), $nodeFor, [], false, $rootDetails, $groupDepth);
			if ($page !== null) return $page;
		}

		$nodes = array_values(array_filter(
			$currentFolder->getDirectoryListing(),
			fn (Node $node): bool => $node->isReadable() && !str_starts_with($node->getName(), '.')
				&& ($node instanceof Folder || ($node instanceof File && $this->mediaTypes->supports($node)))
				&& (!$multiRoot || $context->scope->visiblePath(ltrim($path . '/' . $node->getName(), '/'))),
		));
		$ordered = $this->orderNodes($context, $query, $nodes, false, []);
		$entries = self::entries($ordered);
		$this->orders->set($key, $entries, self::ORDER_TTL);
		return $this->page($context, $query, $this->visible($context, self::matching($entries, $query->search), self::nodeMap($ordered)), self::nodeMap($ordered), [], false, $rootDetails, $groupDepth)
			?? throw new \LogicException('Gallery page unavailable');
	}

	/**
	 * @param list<Node> $nodes
	 * @param array<int, array<string, mixed>> $eventRoots
	 * @return list<Node>
	 */
	private function orderNodes(PublicShareContext $context, PublicGalleryQuery $query, array $nodes, bool $eventAlbums, array $eventRoots): array {
		$foldersVisible = $context->scope->multiRoot || $context->settings->navigation->folders;
		$sortBy = $query->sortBy;
		$sortDirection = $query->sortDirection;
		$groupBy = $query->groupBy;
		$nodes = array_values(array_filter(
			$nodes,
			static fn (Node $node): bool => $foldersVisible || !($node instanceof Folder),
		));
		$captureById = [];
		if ($sortBy === 'capturedAt') {
			foreach ($this->metadata->summaries(array_values(array_filter($nodes, static fn (Node $node): bool => $node instanceof File))) as $id => $summary) {
				$captureById[$id] = $summary['capturedAt'] ?? null;
			}
		}
		usort($nodes, static function (Node $left, Node $right) use ($sortBy, $sortDirection, $groupBy, $eventAlbums, $eventRoots, $captureById): int {
			if ($eventAlbums) {
				$order = ['shared' => 0, 'group' => 1, 'private' => 2];
				$roleOrder = ($order[$eventRoots[$left->getId()]['role'] ?? 'shared'] ?? 3) <=> ($order[$eventRoots[$right->getId()]['role'] ?? 'shared'] ?? 3);
				if ($roleOrder !== 0) return $roleOrder;
			}
			if ($groupBy === 'type') {
				$group = self::group($left) <=> self::group($right);
				if ($group !== 0) return $group;
			}
			$folderOrder = ($left instanceof Folder ? 0 : 1) <=> ($right instanceof Folder ? 0 : 1);
			if ($folderOrder !== 0) return $folderOrder;
			$value = static fn (Node $node): array => [
				'id' => $node->getId(), 'name' => $node->getName(), 'size' => $node->getSize(), 'modifiedAt' => $node->getMTime(),
				'capturedAt' => $captureById[$node->getId()] ?? null,
			];
			return MediaSort::compare($value($left), $value($right), $sortBy, $sortDirection);
		});
		return $nodes;
	}

	/**
	 * @param list<array{id: int, name: string, folder: bool, group: string}> $entries
	 * @param callable(array{id: int, name: string, folder: bool, group: string}): ?Node $nodeFor
	 * @param array<int, array<string, mixed>> $eventRoots
	 * @param list<array<string, mixed>> $rootDetails
	 */
	private function page(PublicShareContext $context, PublicGalleryQuery $query, array $entries, callable $nodeFor, array $eventRoots, bool $eventAlbums, array $rootDetails, int $groupDepth): ?PublicGalleryPage {
		$gallery = $context->gallery;
		$settings = $context->settings;
		$focusIndex = null;
		if ($query->focusId !== null) {
			$position = array_search($query->focusId, array_column($entries, 'id'), true);
			if ($position === false) throw new \OCP\Files\NotFoundException('Gallery media not found');
			$focusIndex = $position;
		}
		$offset = PublicPagePagination::offset(count($entries), $query->limit, $query->offset, $focusIndex);

		$nodes = [];
		foreach (array_slice($entries, $offset, $query->limit) as $entry) {
			$node = $nodeFor($entry);
			if ($node === null) return null;
			$nodes[] = $node;
		}
		// One metadata read for the whole page serves both the metadata and the geometry.
		$publicById = $this->metadata->publicItems(array_values(array_filter($nodes, static fn (Node $node): bool => $node instanceof File)), $settings->metadata->publicFields);
		$items = array_map(function (Node $node) use ($context, $eventAlbums, $eventRoots, $publicById): array {
			$eventRoot = $eventRoots[$node->getId()] ?? null;
			$public = $node instanceof File ? $publicById[$node->getId()] : null;
			$item = [
				'id' => $node->getId(),
				'name' => $node->getName(),
				'mimeType' => $node->getMimeType(),
				'size' => (int)$node->getSize(),
				'modifiedAt' => $node->getMTime(),
				'etag' => $node->getEtag(),
				'folder' => $node instanceof Folder,
				'group' => self::group($node),
				'metadata' => $public['metadata'] ?? ['state' => 'unavailable'],
			];
			if ($eventRoot !== null) $item['relativePath'] = $eventRoot['path'];
			if ($eventAlbums && $node instanceof Folder) {
				$item['album'] = $this->eventAlbumSummary($context, $node, (string)$eventRoot['path'], (string)$eventRoot['role']);
			}
			return $public === null ? $item : [...$item, ...$public['geometry']];
		}, $nodes);

		$groups = [];
		$mediaTotal = $mediaOffset = 0;
		foreach ($entries as $index => $entry) {
			if (!$entry['folder']) {
				$mediaTotal++;
				if ($index < $offset) $mediaOffset++;
			}
			$key = $query->groupBy === 'none' ? 'all' : $entry['group'];
			$groups[$key] = ($groups[$key] ?? 0) + 1;
		}
		return new PublicGalleryPage($items, count($entries), $query, $offset,
			nextCursor: null, previousCursor: null, groups: $groups,
			indexState: ['indexed' => count($entries), 'limit' => $this->policies->get('maxIndexedMedia'), 'limitReached' => false, 'complete' => true], scope: ['startPath' => $context->scope->startPath, 'allowedRoots' => $context->scope->roots, 'roots' => $rootDetails, 'viewMode' => 'folder', 'groupDepth' => $groupDepth], focusIndex: $focusIndex, mediaTotal: $mediaTotal, mediaOffset: $mediaOffset,
		);
	}

	/** Cache key: any change to the folder listing, scope, sort or gallery revision starts a new order. */
	private function orderKey(PublicShareContext $context, PublicGalleryQuery $query, Folder $folder, int $groupDepth): string {
		return hash('sha256', json_encode([
			$context->gallery->getId(), $context->gallery->getRevision(), $context->link->getId(), $context->root->getId(),
			$context->scope->multiRoot, $context->scope->roots, $query->path, $query->sortBy, $query->sortDirection, $query->groupBy,
			$groupDepth, $context->settings->navigation->folders, $folder->getId(), $folder->getEtag(),
		], JSON_THROW_ON_ERROR));
	}

	/**
	 * Culling changes do not touch the folder etag, so the owner-rating and rejection
	 * boundary filters the cached order on every request instead of being cached with it.
	 *
	 * Folders without any media the client may see are left out, so a folder tile never opens onto
	 * an empty page and never counts towards the gallery.
	 *
	 * @param list<array{id: int, name: string, folder: bool, group: string}> $entries
	 * @param callable(array{id: int, name: string, folder: bool, group: string}): ?Node $nodeFor
	 * @return list<array{id: int, name: string, folder: bool, group: string}>
	 */
	private function visible(PublicShareContext $context, array $entries, callable $nodeFor): array {
		$active = PublicMediaVisibility::active($context);
		$allowed = [];
		if ($active) {
			$files = array_values(array_map(static fn (array $entry): int => $entry['id'], array_filter($entries, static fn (array $entry): bool => !$entry['folder'])));
			$allowed = array_flip($this->visibility->filter($context, $files));
		}
		return array_values(array_filter($entries, function (array $entry) use ($context, $active, $allowed, $nodeFor): bool {
			if (!$entry['folder']) return !$active || isset($allowed[$entry['id']]);
			$node = $nodeFor($entry);
			return !$node instanceof Folder || $this->folderHasVisibleMedia($context, $node);
		}));
	}

	/**
	 * Whether a folder tile leads to media, remembered for the request and, without a culling boundary,
	 * across requests: a folder etag changes whenever anything below it changes, so the answer stays
	 * valid as long as the etag does. With a rating or rejection boundary culling decides as well,
	 * which does not touch the etag, so that answer is only reused within the request.
	 */
	private function folderHasVisibleMedia(PublicShareContext $context, Folder $folder): bool {
		$active = PublicMediaVisibility::active($context);
		$key = implode(':', [$folder->getId(), $folder->getEtag(), self::FOLDER_PROBE_DEPTH, $active ? 'culled-' . PublicMediaVisibility::minimumRating($context) . '-' . (int)PublicMediaVisibility::excludesRejected($context) : 'all']);
		if (isset($this->probed[$key])) return $this->probed[$key];
		$shared = $active ? null : $this->folderMedia?->get($key);
		if ($shared === '1' || $shared === '0') return $this->probed[$key] = $shared === '1';
		$visible = $this->hasVisibleMedia($context, $folder, self::FOLDER_PROBE_DEPTH);
		if (!$active) $this->folderMedia?->set($key, $visible ? '1' : '0', self::ORDER_TTL);
		return $this->probed[$key] = $visible;
	}

	/** Stops at the first visible file; below the depth limit a folder is assumed to have media rather than hidden. */
	private function hasVisibleMedia(PublicShareContext $context, Folder $folder, int $depth): bool {
		$files = [];
		$folders = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if (!$node->isReadable() || str_starts_with($node->getName(), '.')) continue;
			if ($node instanceof File && $this->mediaTypes->supports($node)) $files[] = $node->getId();
			elseif ($node instanceof Folder) $folders[] = $node;
		}
		if ($files !== [] && (!PublicMediaVisibility::active($context) || $this->visibility->filter($context, $files) !== [])) return true;
		if ($folders === []) return false;
		if ($depth <= 1) return true;
		foreach ($folders as $child) if ($this->hasVisibleMedia($context, $child, $depth - 1)) return true;
		return false;
	}

	/**
	 * Search filters the ordered entries, so one cached folder order serves every search term.
	 *
	 * @param list<array{id: int, name: string, folder: bool, group: string}> $entries
	 * @return list<array{id: int, name: string, folder: bool, group: string}>
	 */
	private static function matching(array $entries, string $search): array {
		if ($search === '') return $entries;
		return array_values(array_filter($entries, static fn (array $entry): bool => mb_stripos($entry['name'], $search) !== false));
	}

	/**
	 * @param list<Node> $nodes
	 * @return list<array{id: int, name: string, folder: bool, group: string}>
	 */
	private static function entries(array $nodes): array {
		$entries = [];
		foreach ($nodes as $node) {
			$entries[] = ['id' => $node->getId(), 'name' => $node->getName(), 'folder' => $node instanceof Folder, 'group' => self::group($node)];
		}
		return $entries;
	}

	/** @param list<Node> $nodes @return callable(array{id: int, name: string, folder: bool, group: string}): ?Node */
	private static function nodeMap(array $nodes): callable {
		$byId = [];
		foreach ($nodes as $node) $byId[$node->getId()] = $node;
		return static fn (array $entry): ?Node => $byId[$entry['id']] ?? null;
	}

	/**
	 * Resolves entries of the cached order from one listing of the folder, read on first use,
	 * instead of a filesystem lookup per entry (two queries each). Folders too large to hold in
	 * memory keep the lookup per entry.
	 *
	 * @return callable(array{id: int, name: string, folder: bool, group: string}): ?Node
	 */
	private function childResolver(Folder $folder, int $entryCount): callable {
		$listing = null;
		return function (array $entry) use ($folder, $entryCount, &$listing): ?Node {
			if ($entryCount <= FolderMediaReader::LISTING_LIMIT) {
				if ($listing === null) {
					$listing = [];
					try {
						foreach ($folder->getDirectoryListing() as $child) $listing[$child->getName()] = $child;
					} catch (\Throwable) {
					}
				}
				$node = $listing[$entry['name']] ?? null;
				if ($node !== null) return $node->getId() === $entry['id'] && $node->isReadable() ? $node : null;
			}
			// A name missing from the listing was added after it was taken; resolve it directly.
			return $this->childNode($folder, $entry);
		};
	}

	/** @param array{id: int, name: string, folder: bool, group: string} $entry */
	private function childNode(Folder $folder, array $entry): ?Node {
		try {
			$node = $folder->get($entry['name']);
		} catch (\Throwable) {
			return null;
		}
		return $node->getId() === $entry['id'] && $node->isReadable() ? $node : null;
	}

	/** @return array{role: string, mediaCount: int, folderCount: int, covers: list<array{id: int, name: string, mimeType: string, etag: string}>} */
	private function eventAlbumSummary(PublicShareContext $context, Folder $folder, string $path, string $role): array {
		$page = $this->mediaIndex->page($context->gallery, 3, null, $path, '', 'name', 'asc', PublicMediaVisibility::minimumRating($context), excludeRejected: PublicMediaVisibility::excludesRejected($context));
		$covers = [];
		foreach ($page['items'] as $item) {
			if (count($covers) >= 3) break;
			$covers[] = [
				'id' => (int)$item['id'], 'name' => (string)$item['name'],
				'mimeType' => (string)$item['mimeType'], 'etag' => (string)$item['etag'],
			];
		}
		$mediaCount = (int)$page['total'];
		if ($mediaCount === 0) {
			$fallback = $this->unindexedAlbumMedia($context, $folder, $this->policies->get('maxIndexedMedia'));
			$mediaCount = $fallback['count'];
			$covers = $fallback['covers'];
		}
		$folderCount = count(array_filter(
			$folder->getDirectoryListing(),
			static fn (Node $node): bool => $node instanceof Folder && $node->isReadable() && !str_starts_with($node->getName(), '.'),
		));
		return ['role' => $role, 'mediaCount' => $mediaCount, 'folderCount' => $folderCount, 'covers' => $covers];
	}

	/** @return array{count: int, covers: list<array{id: int, name: string, mimeType: string, etag: string}>} */
	private function unindexedAlbumMedia(PublicShareContext $context, Folder $folder, int $remaining): array {
		$count = 0;
		$covers = [];
		foreach ($folder->getDirectoryListing() as $node) {
			if ($count >= $remaining) break;
			if (!$node->isReadable() || str_starts_with($node->getName(), '.')) continue;
			if ($node instanceof File && $this->mediaTypes->supports($node) && $this->visibility->allows($context, $node->getId())) {
				$count++;
				if (count($covers) < 3) $covers[] = [
					'id' => $node->getId(), 'name' => $node->getName(),
					'mimeType' => $node->getMimeType(), 'etag' => $node->getEtag(),
				];
			} elseif ($node instanceof Folder) {
				$nested = $this->unindexedAlbumMedia($context, $node, $remaining - $count);
				$count += $nested['count'];
				foreach ($nested['covers'] as $cover) {
					if (count($covers) >= 3) break;
					$covers[] = $cover;
				}
			}
		}
		return ['count' => $count, 'covers' => $covers];
	}

	private function folderAt(Folder $root, string $path): Folder {
		if ($path === '') {
			return $root;
		}
		if (in_array('..', explode('/', $path), true)) {
			throw new \OCP\Files\NotFoundException('Invalid gallery path');
		}
		$node = $root->get($path);
		if (!$node instanceof Folder || !$node->isReadable() || !$root->isSubNode($node)) {
			throw new \OCP\Files\NotFoundException('Gallery folder not found');
		}
		return $node;
	}
	private static function group(Node $node): string {
		if ($node instanceof Folder) return 'folder';
		return str_starts_with($node->getMimeType(), 'video/') ? 'video' : 'image';
	}

}
