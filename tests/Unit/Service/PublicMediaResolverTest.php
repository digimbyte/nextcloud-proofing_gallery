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
use OCA\ProofingGallery\Service\CollectionService;
use OCA\ProofingGallery\Service\MediaTypePolicy;
use OCA\ProofingGallery\Service\PublicLinkScopeService;
use OCA\ProofingGallery\Service\PublicMediaResolver;
use OCA\ProofingGallery\Service\PublicMediaVisibility;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PublicMediaResolverTest extends TestCase {
	public static function mediaCases(): array {
		return [
			'visible' => ['photo.jpg', true, true, true],
			'explicit nested story media without folder navigation' => ['album/photo.jpg', true, true, true],
			'unreadable' => ['photo.jpg', false, true, false],
			'inbox' => ['.proofing-gallery-inbox/unapproved.jpg', true, true, false],
			'hidden file' => ['album/.backup.jpg', true, true, false],
			'foreign' => ['photo.jpg', true, false, false],
		];
	}

	#[DataProvider('mediaCases')]
	public function testUsesTheSameVisibilityBoundaryForDirectMedia(string $path, bool $readable, bool $contained, bool $allowed): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(91);
		$file->method('getPath')->willReturn('/root/' . $path);
		$file->method('getMimeType')->willReturn('image/jpeg');
		$file->method('isReadable')->willReturn($readable);
		$root = $this->createMock(Folder::class);
		$root->method('getPath')->willReturn('/root');
		$root->method('getById')->with(91)->willReturn([$file]);
		$root->method('search')->willReturn([$file]);
		$root->method('isSubNode')->willReturn($contained);
		$gallery = new Gallery();
		$gallery->setSourceType('folder');
		$context = new PublicShareContext($this->createMock(IShare::class), $gallery, GallerySettings::fromArray(['navigation' => ['folders' => false]]), new PublicLink(), PublicLinkPolicy::fromArray([]), $root);
		$collections = (new \ReflectionClass(CollectionService::class))->newInstanceWithoutConstructor();
		$resolver = new PublicMediaResolver($collections, new MediaTypePolicy(), new \OCA\ProofingGallery\Service\PublicMediaVisibility($this->createMock(\OCA\ProofingGallery\Db\OwnerCullReader::class)));
		self::assertSame($allowed, $resolver->allows($context, 91));
		self::assertSame($allowed ? [91 => $file] : [], $resolver->resolveMany($context, [91]));
	}

	#[DataProvider('mediaCases')]
	public function testBatchResolutionRetainsTheDirectMediaBoundary(string $path, bool $readable, bool $contained, bool $allowed): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(91);
		$file->method('getPath')->willReturn('/root/' . $path);
		$file->method('getMimeType')->willReturn('image/jpeg');
		$file->method('isReadable')->willReturn($readable);
		$root = $this->createMock(Folder::class);
		$root->method('getPath')->willReturn('/root');
		$root->expects(self::once())->method('getById')->with(91)->willReturn([$file]);
		$root->expects(self::never())->method('search');
		$root->method('isSubNode')->willReturn($contained);
		$gallery = new Gallery(); $gallery->setSourceType('folder');
		$context = new PublicShareContext($this->createMock(IShare::class), $gallery, GallerySettings::fromArray(['navigation' => ['folders' => false]]), new PublicLink(), PublicLinkPolicy::fromArray([]), $root);
		$collections = (new \ReflectionClass(CollectionService::class))->newInstanceWithoutConstructor();
		$resolver = new PublicMediaResolver($collections, new MediaTypePolicy(), new PublicMediaVisibility($this->createMock(OwnerCullReader::class)));
		self::assertSame($allowed ? [91 => $file] : [], $resolver->resolveMany($context, [91]));
	}


	public function testIdLookupsDeduplicateRequestsAndCheckEveryMountPermission(): void {
		$blocked = $this->createMock(File::class);
		$blocked->method('getId')->willReturn(91);
		$blocked->method('getPath')->willReturn('/root/photo.jpg');
		$blocked->method('getMimeType')->willReturn('image/jpeg');
		$blocked->method('isReadable')->willReturn(false);
		$allowed = $this->createMock(File::class);
		$allowed->method('getId')->willReturn(91);
		$allowed->method('getPath')->willReturn('/root/photo.jpg');
		$allowed->method('getMimeType')->willReturn('image/jpeg');
		$allowed->method('isReadable')->willReturn(true);
		$root = $this->createMock(Folder::class);
		$root->method('getPath')->willReturn('/root');
		$root->method('isSubNode')->willReturn(true);
		$root->expects(self::once())->method('getById')->with(91)->willReturn([$blocked, $allowed]);
		$root->expects(self::never())->method('search');
		$gallery = new Gallery(); $gallery->setSourceType('folder');
		$context = new PublicShareContext($this->createMock(IShare::class), $gallery, GallerySettings::fromArray([]), new PublicLink(), PublicLinkPolicy::fromArray([]), $root);
		$collections = (new \ReflectionClass(CollectionService::class))->newInstanceWithoutConstructor();
		$resolver = new PublicMediaResolver($collections, new MediaTypePolicy(), new PublicMediaVisibility($this->createMock(OwnerCullReader::class)));
		self::assertSame([91 => $allowed], $resolver->resolveMany($context, [91, 91]));
	}

	public static function cullingCases(): array {
		return [
			'unrated without a minimum' => [0, true, null, true],
			'unrated below the link minimum' => [3, true, null, false],
			'rated below the link minimum' => [3, true, ['rating' => 2, 'pick' => 'none'], false],
			'rated at the link minimum' => [3, true, ['rating' => 3, 'pick' => 'none'], true],
			'rejected and hidden' => [0, true, ['rating' => 0, 'pick' => 'reject'], false],
			'rejected but shown' => [0, false, ['rating' => 0, 'pick' => 'reject'], true],
			'picked' => [0, true, ['rating' => 0, 'pick' => 'pick'], true],
			'highly rated reject stays hidden' => [3, true, ['rating' => 5, 'pick' => 'reject'], false],
		];
	}

	/** @param ?array{rating: int, pick: string} $cull */
	#[DataProvider('cullingCases')]
	public function testOwnerCullingIsAVisibilityBoundaryForDirectMedia(int $minimum, bool $hideRejected, ?array $cull, bool $allowed): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(91);
		$file->method('getPath')->willReturn('/root/photo.jpg');
		$file->method('getMimeType')->willReturn('image/jpeg');
		$file->method('isReadable')->willReturn(true);
		$root = $this->createMock(Folder::class);
		$root->method('getPath')->willReturn('/root');
		$root->method('getById')->with(91)->willReturn([$file]);
		$root->method('search')->willReturn([$file]);
		$root->method('isSubNode')->willReturn(true);
		$gallery = new Gallery();
		$gallery->setSourceType('folder');
		$gallery->setOwnerUid('owner');
		$link = new PublicLink();
		$link->setMinOwnerRating($minimum);
		$settings = GallerySettings::fromArray(['security' => ['hideRejectedInPresentation' => $hideRejected]]);
		$context = new PublicShareContext($this->createMock(IShare::class), $gallery, $settings, $link, PublicLinkPolicy::fromArray([]), $root);
		$culls = $this->createMock(OwnerCullReader::class);
		$rows = [];
		if ($cull !== null) {
			$row = new MediaCull();
			$row->setFileId(91);
			$row->setRating($cull['rating']);
			$row->setPickState($cull['pick']);
			$rows[] = $row;
		}
		$culls->method('findMany')->with('owner', [91])->willReturn($rows);
		$collections = (new \ReflectionClass(CollectionService::class))->newInstanceWithoutConstructor();
		$resolver = new PublicMediaResolver($collections, new MediaTypePolicy(), new PublicMediaVisibility($culls));
		self::assertSame($allowed, $resolver->allows($context, 91));
		self::assertSame($allowed ? [91 => $file] : [], $resolver->resolveMany($context, [91]));
	}

	public function testPrimingLoadsCullingStateOnceForAPage(): void {
		$gallery = new Gallery();
		$gallery->setOwnerUid('owner');
		$link = new PublicLink();
		$link->setMinOwnerRating(1);
		$context = new PublicShareContext($this->createMock(IShare::class), $gallery, GallerySettings::fromArray([]), $link, PublicLinkPolicy::fromArray([]), $this->createMock(Folder::class));
		$rated = new MediaCull();
		$rated->setFileId(2);
		$rated->setRating(4);
		$culls = $this->createMock(OwnerCullReader::class);
		$culls->expects(self::once())->method('findMany')->with('owner', [1, 2, 3])->willReturn([$rated]);
		$visibility = new PublicMediaVisibility($culls);
		$visibility->prime($context, [1, 2, 3]);
		self::assertSame([2], $visibility->filter($context, [1, 2, 3]));
		self::assertFalse($visibility->allows($context, 3));
	}
}
