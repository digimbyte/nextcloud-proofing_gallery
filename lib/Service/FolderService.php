<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Service;

use OCA\ProofingGallery\Dto\MediaItem;
use OCA\ProofingGallery\Domain\MediaSort;
use OCA\ProofingGallery\Dto\MediaPage;
use OCA\ProofingGallery\Exception\FolderAccessException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;

final class FolderService {
	public function __construct(
		private IRootFolder $rootFolder,
		private MediaMetadataService $metadata,
		private MediaTypePolicy $mediaTypes,
		private UploadLockService $uploadLocks,
		private MediaCleanupService $cleanup,
		private MediaReplacementService $replacements,
	) {
	}

	public function resolveFolder(string $userId, int $folderId): Folder {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$nodes = $userFolder->getById($folderId);

		foreach ($nodes as $node) {
			if ($node instanceof Folder && $node->isReadable()) {
				return $node;
			}
		}

		throw new FolderAccessException('Folder was not found or is not readable');
	}

	/**
	 * The saved default parent folder, only while it still exists and is readable, so clients never
	 * offer a folder that was deleted or unshared since it was chosen.
	 *
	 * @return array{id: int, name: string}|null
	 */
	public function readableParentFolder(string $userId, mixed $preference): ?array {
		$folderId = is_array($preference) ? (int)($preference['id'] ?? 0) : 0;
		if ($folderId < 1) return null;
		try {
			$folder = $this->resolveFolder($userId, $folderId);
		} catch (FolderAccessException) {
			return null;
		}
		return ['id' => $folderId, 'name' => (string)($preference['name'] ?? '') !== '' ? (string)$preference['name'] : $folder->getName()];
	}

	public function createProjectFolder(string $userId, int $parentFolderId, string $name): Folder {
		$parent = $this->resolveFolder($userId, $parentFolderId);
		$name = $this->safeName($name);
		if (!$parent->isUpdateable() || $parent->nodeExists($name)) {
			throw new FolderAccessException('The project folder cannot be created or already exists');
		}
		return $parent->newFolder($name);
	}

	public function resolveMedia(string $userId, int $folderId, int $fileId): File {
		return $this->resolveMediaIn($this->resolveFolder($userId, $folderId), $fileId);
	}

	/** Resolves a file in an already validated gallery folder; collection listings reuse the folder per source. */
	public function resolveMediaIn(Folder $folder, int $fileId): File {
		foreach ($folder->getById($fileId) as $node) {
			if ($node instanceof File && $this->mediaTypes->visibleFile($folder, $node)) {
				return $node;
			}
		}

		throw new FolderAccessException('Media file was not found in the gallery');
	}

	public function uploadMedia(string $userId, int $folderId, string $path, string $filename, string $temporaryPath, string $conflict = 'fail', ?string $declaredMimeType = null, ?int $expectedFileId = null, ?string $expectedEtag = null): ?MediaItem {
		$stream = fopen($temporaryPath, 'rb');
		if ($stream === false) throw new FolderAccessException('The uploaded file could not be read');
		try {
			$staged = $this->stageMedia($userId, $folderId, $path, $filename, $stream, $declaredMimeType);
		} finally {
			if (is_resource($stream)) fclose($stream);
		}
		try {
			return $this->commitStagedMedia(
				$userId, $folderId, $path, $filename, (int)$staged->getId(), $staged->getName(),
				$conflict, $expectedFileId, $expectedEtag,
			);
		} catch (\Throwable $exception) {
			try { if (str_contains($staged->getName(), '.upload-')) $staged->delete(); } catch (\Throwable) {}
			throw $exception;
		}
	}

	/** @param resource $stream */
	public function stageMedia(string $userId, int $folderId, string $path, string $filename, mixed $stream, ?string $declaredMimeType = null, ?string $uploadId = null): File {
		if (!is_resource($stream)) throw new FolderAccessException('The uploaded file could not be read');
		$root = $this->resolveFolder($userId, $folderId);
		$target = $this->folderAt($root, trim($path, '/'));
		$filename = $this->safeName($filename);
		if (!$target->isUpdateable()) throw new FolderAccessException('The destination is not writable');
		$uploadId ??= bin2hex(random_bytes(8));
		$temporaryName = $this->stagingName($filename, $uploadId);
		if ($target->nodeExists($temporaryName)) $target->get($temporaryName)->delete();
		$file = $target->newFile($temporaryName, $stream);
		try {
			if (!$this->isSupported($file) || ($declaredMimeType !== null && !$this->mediaTypes->matches($declaredMimeType, $file))) {
				throw new \InvalidArgumentException($declaredMimeType === null
					? 'The uploaded media type is not supported'
					: 'Uploaded content does not match the declared media type');
			}
			return $file;
		} catch (\Throwable $exception) {
			try { $file->delete(); } catch (\Throwable) {}
			throw $exception;
		}
	}

	public function stagingName(string $filename, string $uploadId): string {
		$filename = $this->safeName($filename);
		if (preg_match('/^[A-Za-z0-9]{16,64}$/', $uploadId) !== 1) throw new \InvalidArgumentException('Invalid upload identifier');
		$extension = pathinfo($filename, PATHINFO_EXTENSION);
		$stem = pathinfo($filename, PATHINFO_FILENAME);
		return '.' . $stem . '.upload-' . $uploadId . ($extension === '' ? '' : '.' . $extension);
	}

	/** @param callable(?MediaItem):void|null $acknowledge */
	public function commitStagedMedia(
		string $userId,
		int $folderId,
		string $path,
		string $filename,
		int $stagingFileId,
		string $stagingName,
		string $conflict = 'fail',
		?int $expectedFileId = null,
		?string $expectedEtag = null,
		?callable $acknowledge = null,
	): ?MediaItem {
		$path = trim($path, '/');
		$lockScope = hash('sha256', $userId . "\0" . $folderId . "\0" . $path);
		return $this->uploadLocks->wait(
			'proofing-gallery/media-upload-destination/' . $lockScope,
			'Proofing Gallery media upload destination',
			fn (): ?MediaItem => $this->commitStagedMediaLocked(
				$userId, $folderId, $path, $filename, $stagingFileId, $stagingName,
				$conflict, $expectedFileId, $expectedEtag, $acknowledge,
			),
		);
	}

	/** @param callable(?MediaItem):void|null $acknowledge */
	private function commitStagedMediaLocked(
		string $userId,
		int $folderId,
		string $path,
		string $filename,
		int $stagingFileId,
		string $stagingName,
		string $conflict,
		?int $expectedFileId,
		?string $expectedEtag,
		?callable $acknowledge,
	): ?MediaItem {
		$root = $this->resolveFolder($userId, $folderId);
		$target = $this->folderAt($root, $path);
		$filename = $this->safeName($filename);
		if (!$target->isUpdateable()) throw new FolderAccessException('The destination is not writable');
		if (!in_array($conflict, ['fail', 'rename', 'overwrite', 'skip'], true)) throw new \InvalidArgumentException('Unknown conflict strategy');
		if (!$target->nodeExists($stagingName)) {
			foreach ($target->getById($stagingFileId) as $committed) {
				if (!$committed instanceof File || $committed->getParent()->getId() !== $target->getId() || str_starts_with($committed->getName(), '.')) continue;
				$item = $this->mediaItem($committed);
				if ($acknowledge !== null) $acknowledge($item);
				$backupName = '.' . $filename . '.replaced-' . $stagingFileId;
				$sidecarName = '.' . pathinfo($filename, PATHINFO_FILENAME) . '.xmp.replaced-' . $stagingFileId;
				$backup = $target->nodeExists($backupName) ? $target->get($backupName) : null;
				$sidecar = $target->nodeExists($sidecarName) ? $target->get($sidecarName) : null;
				$this->replacements->cleanupAcknowledged($userId, $stagingFileId, $backup instanceof File ? $backup : null, $sidecar instanceof File ? $sidecar : null);
				return $item;
			}
		}
		if (!str_starts_with($stagingName, '.') || !str_contains($stagingName, '.upload-') || !$target->nodeExists($stagingName)) {
			throw new FolderAccessException('The staged upload is unavailable');
		}
		$file = $target->get($stagingName);
		if (!$file instanceof File || (int)$file->getId() !== $stagingFileId) throw new FolderAccessException('The staged upload changed');
		$committedName = $filename;
		$existing = null;
		if (!$target->nodeExists($committedName) && $conflict === 'overwrite') {
			$existing = $this->replacements->recoverOriginal($target, $filename, $stagingFileId, $expectedFileId, $expectedEtag);
			if ($existing === null && $expectedFileId !== null) throw new \OCA\ProofingGallery\Exception\UploadConflictException('The existing file changed after conflict resolution');
		}
		if ($target->nodeExists($committedName)) {
			if ($conflict === 'skip') {
				if ($acknowledge !== null) $acknowledge(null);
				$file->delete();
				return null;
			}
			if ($conflict === 'overwrite') {
				$existing = $target->get($committedName);
				if (!$existing instanceof File) throw new FolderAccessException('A folder with this name cannot be replaced');
				if (($expectedFileId !== null && (int)$existing->getId() !== $expectedFileId)
					|| ($expectedEtag !== null && $existing->getEtag() !== $expectedEtag)) {
					throw new \OCA\ProofingGallery\Exception\UploadConflictException('The existing file changed after conflict resolution');
				}
			}
			elseif ($conflict === 'rename') $committedName = $this->conflictFreeName($target, $committedName);
			else throw new FolderAccessException('The filename already exists');
		}
		$sidecar = $existing instanceof File
			? (str_starts_with($existing->getName(), '.') ? $this->replacements->recoverSidecar($target, $filename, $stagingFileId) : $this->sidecarFor($existing)) : null;
		$this->replacements->replace($userId, $file, $existing, $sidecar, $target, $committedName, $stagingName, function (File $committed) use ($acknowledge): void {
			if ($acknowledge !== null) $acknowledge($this->mediaItem($committed));
		});
		return $this->mediaItem($file);
	}

	public function discardStagedMedia(string $userId, int $folderId, string $path, string $stagingName, ?int $stagingFileId = null): void {
		if (!str_starts_with($stagingName, '.') || !str_contains($stagingName, '.upload-')) return;
		try {
			$target = $this->folderAt($this->resolveFolder($userId, $folderId), trim($path, '/'));
			if (!$target->nodeExists($stagingName)) return;
			$node = $target->get($stagingName);
			if ($node instanceof File && ($stagingFileId === null || (int)$node->getId() === $stagingFileId)) $node->delete();
		} catch (\Throwable) {
		}
	}

	/** @param list<string> $filenames
	 * @return array<string, MediaItem>
	 */
	public function uploadConflicts(string $userId, int $folderId, string $path, array $filenames): array {
		$root = $this->resolveFolder($userId, $folderId);
		$target = $this->folderAt($root, trim($path, '/'));
		$result = [];
		foreach (array_slice(array_values(array_unique($filenames)), 0, 1000) as $filename) {
			if (!is_string($filename)) throw new \InvalidArgumentException('Invalid upload filename');
			$name = $this->safeName($filename);
			if ($target->nodeExists($name)) $result[$name] = $this->mediaItem($target->get($name));
		}
		return $result;
	}

	private function conflictFreeName(Folder $folder, string $filename): string {
		$extension = pathinfo($filename, PATHINFO_EXTENSION);
		$stem = pathinfo($filename, PATHINFO_FILENAME);
		for ($copy = 2; $copy < 10000; $copy++) {
			$candidate = $stem . ' (' . $copy . ')' . ($extension === '' ? '' : '.' . $extension);
			if (!$folder->nodeExists($candidate)) return $candidate;
		}
		throw new FolderAccessException('A conflict-free filename could not be created');
	}

	public function createFolder(string $userId, int $folderId, string $path, string $name): MediaItem {
		$root = $this->resolveFolder($userId, $folderId);
		$target = $this->folderAt($root, trim($path, '/'));
		$name = $this->safeName($name);
		if (!$target->isUpdateable() || $target->nodeExists($name)) {
			throw new FolderAccessException('The destination is not writable or the name already exists');
		}
		return $this->mediaItem($target->newFolder($name));
	}

	/** @param list<string> $paths
	 * @return list<string>
	 */
	public function ensureFolders(string $userId, int $folderId, array $paths): array {
		if (count($paths) > 1000) throw new \InvalidArgumentException('Select no more than 1000 folders');
		$root = $this->resolveFolder($userId, $folderId);
		$normalized = [];
		foreach ($paths as $path) {
			if (!is_string($path)) throw new \InvalidArgumentException('Folder paths must be strings');
			$segments = array_values(array_filter(explode('/', trim(str_replace('\\', '/', $path), '/')), static fn (string $part): bool => $part !== ''));
			if ($segments === [] || count($segments) > 32) continue;
			foreach ($segments as $segment) $this->safeName($segment);
			$normalized[] = implode('/', $segments);
		}
		$normalized = array_values(array_unique($normalized));
		usort($normalized, static fn (string $left, string $right): int => substr_count($left, '/') <=> substr_count($right, '/') ?: strnatcasecmp($left, $right));
		foreach ($normalized as $path) {
			$current = $root;
			foreach (explode('/', $path) as $segment) {
				if ($current->nodeExists($segment)) {
					$node = $current->get($segment);
					if (!$node instanceof Folder || !$node->isReadable()) throw new FolderAccessException('A folder upload path is unavailable');
					$current = $node;
					continue;
				}
				if (!$current->isUpdateable()) throw new FolderAccessException('A folder upload destination is not writable');
				$current = $current->newFolder($segment);
			}
		}
		return $normalized;
	}

	public function renameNode(string $userId, int $folderId, int $nodeId, string $name): MediaItem {
		$root = $this->resolveFolder($userId, $folderId);
		$node = $this->nodeInGallery($root, $nodeId);
		$name = $this->safeName($name);
		$parent = $node->getParent();
		$sidecar = $this->sidecarFor($node);
		$newSidecarName = $node instanceof File ? pathinfo($name, PATHINFO_FILENAME) . '.xmp' : null;
		if (!$node->isUpdateable() || $parent->nodeExists($name)
			|| ($sidecar !== null && (!$sidecar->isUpdateable() || ($newSidecarName !== $sidecar->getName() && $parent->nodeExists((string)$newSidecarName))))) {
			throw new FolderAccessException('The item cannot be renamed or the name already exists');
		}
		$this->replacements->movePair($node, $sidecar, $parent->getPath() . '/' . $name, $newSidecarName === null ? null : $parent->getPath() . '/' . $newSidecarName);
		return $this->mediaItem($node);
	}

	public function deleteNode(string $userId, int $folderId, int $nodeId): void {
		$root = $this->resolveFolder($userId, $folderId);
		$node = $this->nodeInGallery($root, $nodeId);
		$sidecar = $this->sidecarFor($node);
		if (!$node->isDeletable() || ($sidecar !== null && !$sidecar->isDeletable())) {
			throw new FolderAccessException('The item cannot be deleted');
		}
		$fileIds = $this->fileIdsForCleanup($node);
		$node->delete();
		$sidecar?->delete();
		$this->cleanup->purgeMany($fileIds);
	}

	/** @param list<int> $nodeIds */
	public function deleteNodes(string $userId, int $folderId, array $nodeIds): int {
		$root = $this->resolveFolder($userId, $folderId);
		$nodes = $this->bulkNodes($root, $nodeIds);
		foreach ($nodes as $node) {
			$sidecar = $this->sidecarFor($node);
			if (!$node->isDeletable() || ($sidecar !== null && !$sidecar->isDeletable())) {
				throw new FolderAccessException('At least one selected item cannot be deleted');
			}
		}
		$deletedIds = [];
		try {
			foreach ($nodes as $node) {
				$sidecar = $this->sidecarFor($node);
				$fileIds = $this->fileIdsForCleanup($node);
				$node->delete();
				array_push($deletedIds, ...$fileIds);
				$sidecar?->delete();
			}
		} finally { $this->cleanup->purgeMany($deletedIds); }
		return count($nodes);
	}

	/** @param list<int> $nodeIds */
	public function moveNodes(string $userId, int $folderId, array $nodeIds, string $destinationPath): int {
		$root = $this->resolveFolder($userId, $folderId);
		$destination = $this->folderAt($root, trim($destinationPath, '/'));
		$nodes = $this->bulkNodes($root, $nodeIds);
		if (!$destination->isUpdateable()) {
			throw new FolderAccessException('The destination is not writable');
		}
		foreach ($nodes as $node) {
			$sidecar = $this->sidecarFor($node);
			if (!$node->isUpdateable() || $destination->nodeExists($node->getName())
				|| ($sidecar !== null && (!$sidecar->isUpdateable() || $destination->nodeExists($sidecar->getName())))) {
				throw new FolderAccessException('At least one selected item cannot be moved or already exists at the destination');
			}
			if ($node instanceof Folder && ($node->getPath() === $destination->getPath() || $node->isSubNode($destination))) {
				throw new FolderAccessException('A folder cannot be moved into itself');
			}
		}
		foreach ($nodes as $node) {
			$sidecar = $this->sidecarFor($node);
			$this->replacements->movePair($node, $sidecar, $destination->getPath() . '/' . $node->getName(), $sidecar === null ? null : $destination->getPath() . '/' . $sidecar->getName());
		}
		return count($nodes);
	}

	public function resolveOwnerImage(string $userId, int $fileId): File {
		foreach ($this->rootFolder->getUserFolder($userId)->getById($fileId) as $node) {
			if ($node instanceof File && $node->isReadable() && str_starts_with($node->getMimeType(), 'image/')) {
				return $node;
			}
		}

		throw new FolderAccessException('Image file was not found or is not readable');
	}

	/** @return list<int> */
	private function fileIdsForCleanup(Node $node): array {
		if ($node instanceof File) return $this->isSupported($node) ? [(int)$node->getId()] : [];
		if (!$node instanceof Folder) return [];
		$ids = [];
		foreach ($node->getDirectoryListing() as $child) array_push($ids, ...$this->fileIdsForCleanup($child));
		return $ids;
	}

	public function listMedia(
		string $userId,
		int $folderId,
		int $limit = 60,
		int $offset = 0,
		string $path = '',
		string $search = '',
		string $sortBy = 'name',
		string $sortDirection = 'asc',
		string $capturedFrom = '',
		string $capturedTo = '',
		string $camera = '',
		string $lens = '',
		string $keyword = '',
		int $ratingMin = 0,
		bool $imagesOnly = false,
	): MediaPage {
		$limit = max(1, min(200, $limit));
		$offset = max(0, $offset);
		$search = mb_substr(trim($search), 0, 120);
		MediaSort::assertValid($sortBy, $sortDirection);
		if ($ratingMin < 0 || $ratingMin > 5) throw new \InvalidArgumentException('Invalid minimum rating');
		$capturedFromTime = $this->filterTimestamp($capturedFrom);
		$capturedToTime = $this->filterTimestamp($capturedTo, true);
		$root = $this->resolveFolder($userId, $folderId);
		$current = $this->folderAt($root, trim($path, '/'));
		$nodes = array_values(array_filter(
			$current->getDirectoryListing(),
			fn (Node $node): bool => !str_starts_with($node->getName(), '.')
				&& ($node instanceof Folder || ($node instanceof File && $this->isSupported($node)))
				&& (!$imagesOnly || $node->isReadable())
				&& (!$imagesOnly || $node instanceof Folder || str_starts_with($node->getMimeType(), 'image/'))
				&& (($imagesOnly && $node instanceof Folder) || $search === '' || mb_stripos($node->getName(), $search) !== false),
		));
		$metadataById = [];
		if ($capturedFrom !== '' || $capturedTo !== '' || $camera !== '' || $lens !== '' || $keyword !== '' || $ratingMin > 0 || $sortBy === 'capturedAt') {
			$nodes = array_values(array_filter($nodes, function (Node $node) use (&$metadataById, $capturedFromTime, $capturedToTime, $camera, $lens, $keyword, $ratingMin): bool {
				if ($node instanceof Folder) return true;
				if (!$node instanceof File) return $capturedFromTime === null && $capturedToTime === null && $camera === '' && $lens === '' && $keyword === '' && $ratingMin === 0;
				$summary = $this->metadata->summary($node);
				$metadataById[$node->getId()] = $summary;
				return ($capturedFromTime === null && $capturedToTime === null && $camera === '' && $lens === '' && $keyword === '' && $ratingMin === 0)
					|| $this->matchesMetadata($summary, $capturedFromTime, $capturedToTime, $camera, $lens, $keyword, $ratingMin);
			}));
		}
		usort($nodes, static function (Node $left, Node $right) use ($sortBy, $sortDirection, $metadataById, $imagesOnly): int {
			if ($sortBy !== 'name' || $imagesOnly) {
				$folderOrder = ($left instanceof Folder ? 0 : 1) <=> ($right instanceof Folder ? 0 : 1);
				if ($folderOrder !== 0) return $folderOrder;
			}
			$value = static fn (Node $node): array => [
				'id' => $node->getId(), 'name' => $node->getName(), 'size' => $node->getSize(), 'modifiedAt' => $node->getMTime(),
				'capturedAt' => $metadataById[$node->getId()]['capturedAt'] ?? null,
			];
			return MediaSort::compare($value($left), $value($right), $sortBy, $sortDirection);
		});

		$items = array_map(
			fn (Node $node): MediaItem => $this->mediaItem($node),
			array_slice($nodes, $offset, $limit),
		);

		return new MediaPage($items, count($nodes), $limit, $offset);
	}

	/**
	 * @param list<string> $paths
	 */
	public function listScopedMedia(
		string $userId,
		int $folderId,
		array $paths,
		int $limit = 60,
		int $offset = 0,
		string $search = '',
		bool $imagesOnly = false,
	): MediaPage {
		$limit = max(1, min(100, $limit));
		$offset = max(0, $offset);
		$search = mb_substr(trim($search), 0, 120);
		$root = $this->resolveFolder($userId, $folderId);
		$files = [];
		$seen = [];
		foreach (array_values(array_unique($paths)) as $path) {
			$current = $this->folderAt($root, trim($path, '/'));
			$this->appendScopedMedia($current, $search, $files, $seen, $imagesOnly);
		}
		usort($files, static function (File $left, File $right): int {
			$result = strnatcasecmp($left->getName(), $right->getName());
			return $result === 0 ? $left->getId() <=> $right->getId() : $result;
		});
		return new MediaPage(array_map(
			fn (File $file): MediaItem => $this->mediaItem($file),
			array_slice($files, $offset, $limit),
		), count($files), $limit, $offset);
	}

	/** @param list<File> $files
	 * @param array<int, true> $seen
	 */
	private function appendScopedMedia(Folder $folder, string $search, array &$files, array &$seen, bool $imagesOnly): void {
		foreach ($folder->getDirectoryListing() as $node) {
			if (str_starts_with($node->getName(), '.')) continue;
			if ($node instanceof Folder) {
				$this->appendScopedMedia($node, $search, $files, $seen, $imagesOnly);
				continue;
			}
			if (!$node instanceof File || !$node->isReadable() || !$this->isSupported($node)) continue;
			if ($imagesOnly && !str_starts_with($node->getMimeType(), 'image/')) continue;
			$id = (int)$node->getId();
			if (isset($seen[$id]) || ($search !== '' && mb_stripos($node->getName(), $search) === false)) continue;
			$seen[$id] = true;
			$files[] = $node;
		}
	}

	private function folderAt(Folder $root, string $path): Folder {
		if ($path === '') {
			return $root;
		}
		if (in_array('..', explode('/', $path), true)) {
			throw new FolderAccessException('Invalid gallery path');
		}
		try {
			$node = $root->get($path);
		} catch (\OCP\Files\NotFoundException) {
			throw new FolderAccessException('Gallery folder was not found');
		}
		if (!$node instanceof Folder || !$root->isSubNode($node) || !$node->isReadable()) {
			throw new FolderAccessException('Gallery folder was not found');
		}
		return $node;
	}

	private function nodeInGallery(Folder $root, int $nodeId): Node {
		foreach ($root->getById($nodeId) as $node) {
			if (($node instanceof File || $node instanceof Folder) && $root->isSubNode($node)) {
				return $node;
			}
		}
		throw new FolderAccessException('Gallery item was not found');
	}

	/** @param list<int> $nodeIds
	 * @return list<Node>
	 */
	private function bulkNodes(Folder $root, array $nodeIds): array {
		$nodeIds = array_values(array_unique(array_map('intval', $nodeIds)));
		if ($nodeIds === [] || count($nodeIds) > 200 || in_array(0, $nodeIds, true)) {
			throw new \InvalidArgumentException('Select between 1 and 200 gallery items');
		}
		return array_map(fn (int $nodeId): Node => $this->nodeInGallery($root, $nodeId), $nodeIds);
	}

	private function safeName(string $name): string {
		$name = trim($name);
		if ($name === '' || mb_strlen($name) > 255 || $name !== basename($name) || str_contains($name, "\0")) {
			throw new \InvalidArgumentException('Invalid filename');
		}
		return $name;
	}

	private function sidecarFor(Node $node): ?File {
		if (!$node instanceof File || !str_starts_with($node->getMimeType(), 'image/')) return null;
		$parent = $node->getParent();
		if (!$parent instanceof Folder) return null;
		$name = pathinfo($node->getName(), PATHINFO_FILENAME) . '.xmp';
		if (!$parent->nodeExists($name)) return null;
		$sidecar = $parent->get($name);
		return $sidecar instanceof File ? $sidecar : null;
	}

	private function mediaItem(Node $node): MediaItem {
		return new MediaItem(
			$node->getId(),
			$node->getName(),
			$node->getMimeType(),
			(int)$node->getSize(),
			$node->getMTime(),
			$node->getEtag(),
			$node instanceof Folder,
			$node instanceof File ? $this->metadata->summary($node) : ['state' => 'unavailable'],
		);
	}

	private function filterTimestamp(string $value, bool $endOfDay = false): ?int {
		if ($value === '') return null;
		$date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
		if ($date === false || $date->format('Y-m-d') !== $value) throw new \InvalidArgumentException('Invalid capture date');
		return $endOfDay ? $date->setTime(23, 59, 59)->getTimestamp() : $date->getTimestamp();
	}

	/** @param array<string, mixed> $summary */
	private function matchesMetadata(array $summary, ?int $from, ?int $to, string $camera, string $lens, string $keyword, int $ratingMin): bool {
		if (($summary['state'] ?? '') !== 'ready') return false;
		$captured = isset($summary['capturedAt']) ? (int)$summary['capturedAt'] : null;
		if ($from !== null && ($captured === null || $captured < $from)) return false;
		if ($to !== null && ($captured === null || $captured > $to)) return false;
		if ($camera !== '' && mb_stripos((string)($summary['camera'] ?? ''), $camera) === false) return false;
		if ($lens !== '' && mb_stripos((string)($summary['lens'] ?? ''), $lens) === false) return false;
		if ($keyword !== '') {
			$keywords = is_array($summary['keywords'] ?? null) ? implode("\n", $summary['keywords']) : '';
			if (mb_stripos($keywords, $keyword) === false) return false;
		}
		return (int)($summary['rating'] ?? 0) >= $ratingMin;
	}

	/** @return array{folderId: int, displayPath: ?string, state: 'readable'} */
	public function describeSource(string $userId, int $folderId, Folder $folder, bool $includePath): array {
		$path = null;
		if ($includePath) {
			$prefix = '/' . $userId . '/files';
			$path = str_starts_with($folder->getPath(), $prefix)
				? substr($folder->getPath(), strlen($prefix)) ?: '/'
				: '/' . $folder->getName();
		}

		return [
			'folderId' => $folderId,
			'displayPath' => $path,
			'state' => 'readable',
		];
	}

	private function isSupported(File $file): bool {
		return $this->mediaTypes->supports($file);
	}
}
