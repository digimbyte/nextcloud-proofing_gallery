<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Tests\Unit\Service;

use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\MediaCull;
use OCA\ProofingGallery\Db\OwnerCullReader;
use OCA\ProofingGallery\Db\PublicLink;
use OCA\ProofingGallery\Domain\PublicLinkPolicy;
use OCA\ProofingGallery\Dto\GallerySettings;
use OCA\ProofingGallery\Dto\PublicShareContext;
use OCA\ProofingGallery\Service\FolderPublicPageReader;
use OCA\ProofingGallery\Service\MediaTypePolicy;
use OCA\ProofingGallery\Service\PublicMediaVisibility;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\ICache;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;

/** A public folder tile appears only when it leads to at least one photo the client may see. */
final class PublicFolderVisibilityTest extends TestCase {
	private int $nextFolderId = 100;

	public function testFolderWithOnlyHiddenPhotosIsLeftOut(): void {
		$reader = $this->reader([10 => 1, 20 => 4]);
		$context = $this->context(3);
		$entries = [
			['id' => 1, 'name' => 'Unrated', 'folder' => true, 'group' => 'folder'],
			['id' => 2, 'name' => 'Favourites', 'folder' => true, 'group' => 'folder'],
		];
		$nodes = [1 => $this->folder([$this->photo(10)]), 2 => $this->folder([$this->folder([$this->photo(20)])])];

		$visible = $this->visible($reader, $context, $entries, $nodes);

		self::assertSame(['Favourites'], array_column($visible, 'name'));
	}

	public function testFolderWithoutMediaIsLeftOutEvenWithoutRatingRules(): void {
		$reader = $this->reader([]);
		$entries = [
			['id' => 1, 'name' => 'Empty', 'folder' => true, 'group' => 'folder'],
			['id' => 2, 'name' => 'Photos', 'folder' => true, 'group' => 'folder'],
			['id' => 3, 'name' => 'loose.jpg', 'folder' => false, 'group' => 'image'],
		];
		$nodes = [1 => $this->folder([$this->folder([])]), 2 => $this->folder([$this->photo(30)])];

		$visible = $this->visible($reader, $this->context(0), $entries, $nodes);

		self::assertSame(['Photos', 'loose.jpg'], array_column($visible, 'name'));
	}

	public function testUnchangedFolderIsNotListedAgainOnTheNextRequest(): void {
		$store = [];
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(static function (string $key) use (&$store): mixed { return $store[$key] ?? null; });
		$cache->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$store): bool { $store[$key] = $value; return true; });
		$photos = $this->createMock(Folder::class);
		$photos->expects(self::once())->method('getDirectoryListing')->willReturn([$this->photo(40)]);
		$photos->method('isReadable')->willReturn(true);
		$photos->method('getId')->willReturn(7);
		$photos->method('getEtag')->willReturn('etag-7');
		$entries = [['id' => 7, 'name' => 'Photos', 'folder' => true, 'group' => 'folder']];

		foreach ([1, 2] as $request) {
			$visible = $this->visible($this->reader([], $cache), $this->context(0), $entries, [7 => $photos]);
			self::assertSame(['Photos'], array_column($visible, 'name'), "request $request");
		}
	}

	/**
	 * @param list<array{id: int, name: string, folder: bool, group: string}> $entries
	 * @param array<int, Folder> $nodes
	 * @return list<array{id: int, name: string, folder: bool, group: string}>
	 */
	private function visible(FolderPublicPageReader $reader, PublicShareContext $context, array $entries, array $nodes): array {
		$method = new \ReflectionMethod(FolderPublicPageReader::class, 'visible');
		/** @var list<array{id: int, name: string, folder: bool, group: string}> */
		return $method->invoke($reader, $context, $entries, static fn (array $entry): ?Folder => $nodes[$entry['id']] ?? null);
	}

	/** @param array<int, int> $ratings owner rating by file id */
	private function reader(array $ratings, ?ICache $cache = null): FolderPublicPageReader {
		$culls = $this->createMock(OwnerCullReader::class);
		$culls->method('findMany')->willReturnCallback(static function (string $owner, array $fileIds) use ($ratings): array {
			$rows = [];
			foreach ($fileIds as $id) {
				if (!isset($ratings[$id])) continue;
				$row = new MediaCull();
				$row->setFileId($id);
				$row->setRating($ratings[$id]);
				$row->setPickState('none');
				$rows[] = $row;
			}
			return $rows;
		});
		$class = new \ReflectionClass(FolderPublicPageReader::class);
		$reader = $class->newInstanceWithoutConstructor();
		$class->getProperty('mediaTypes')->setValue($reader, new MediaTypePolicy());
		$class->getProperty('visibility')->setValue($reader, new PublicMediaVisibility($culls));
		$class->getProperty('folderMedia')->setValue($reader, $cache);
		return $reader;
	}

	private function context(int $minimumRating): PublicShareContext {
		$gallery = new Gallery();
		$gallery->setSourceType('folder');
		$gallery->setOwnerUid('owner');
		$link = new PublicLink();
		$link->setMinOwnerRating($minimumRating);
		$settings = GallerySettings::fromArray(['security' => ['hideRejectedInPresentation' => false]]);
		return new PublicShareContext($this->createMock(IShare::class), $gallery, $settings, $link, PublicLinkPolicy::fromArray([]), $this->createMock(Folder::class));
	}

	/** @param list<File|Folder> $children */
	private function folder(array $children): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn($children);
		$folder->method('isReadable')->willReturn(true);
		$folder->method('getName')->willReturn('folder');
		$id = $this->nextFolderId++;
		$folder->method('getId')->willReturn($id);
		$folder->method('getEtag')->willReturn('etag-' . $id);
		return $folder;
	}

	private function photo(int $id): File {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getMimeType')->willReturn('image/jpeg');
		$file->method('isReadable')->willReturn(true);
		$file->method('getName')->willReturn("photo-$id.jpg");
		return $file;
	}
}
