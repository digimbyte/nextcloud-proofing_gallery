<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Tests\Unit\Service;

use OCA\ProofingGallery\Db\CommentReadRepository;
use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\Guest;
use OCA\ProofingGallery\Db\PublicLink;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCA\ProofingGallery\Domain\PublicLinkPolicy;
use OCA\ProofingGallery\Dto\GallerySettings;
use OCA\ProofingGallery\Dto\PublicShareContext;
use OCA\ProofingGallery\Service\CapabilityPolicyService;
use OCA\ProofingGallery\Service\CollectionService;
use OCA\ProofingGallery\Service\CommentBadgeService;
use OCA\ProofingGallery\Service\CoreSharingPolicyService;
use OCA\ProofingGallery\Service\FeedbackPolicyService;
use OCA\ProofingGallery\Service\FolderService;
use OCA\ProofingGallery\Service\MediaTypePolicy;
use OCA\ProofingGallery\Service\PolicyService;
use OCA\ProofingGallery\Service\PublicMediaResolver;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CommentBadgeServiceTest extends TestCase {
	private function actor(string $uid = 'alice'): CollaborationActor {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($uid);
		return CollaborationActor::user($user);
	}


	/** @return array{CommentBadgeService, PublicShareContext} */
	private function fixture(CommentReadRepository $reads, array $paths, string $visibility = 'collaborative', bool $enabled = true, ?callable $resolved = null): array {
		$nodes = [];
		foreach ($paths as $id => $path) {
			$node = $this->createMock(str_ends_with($path, '/') ? Folder::class : File::class);
			$node->method('getId')->willReturn($id);
			$node->method('getPath')->willReturn('/root/' . rtrim($path, '/'));
			$node->method('isReadable')->willReturn(true);
			if ($node instanceof File) $node->method('getMimeType')->willReturn(str_ends_with($path, '.mp4') ? 'video/mp4' : 'image/jpeg');
			$nodes[$id] = $node;
		}
		$root = $this->createMock(Folder::class);
		$root->method('getPath')->willReturn('/root');
		$root->method('isSubNode')->willReturn(true);
		$root->expects(self::never())->method('search');
		$root->method('getById')->willReturnCallback(static function (int $id) use ($nodes, $resolved): array {
			if ($resolved !== null) $resolved($id);
			return isset($nodes[$id]) ? [$nodes[$id]] : [];
		});
		$gallery = new Gallery(); $gallery->setId(7);
		$settings = GallerySettings::fromArray(['mode' => 'collaboration', 'review' => ['comments' => $enabled, 'visibility' => $visibility]]);
		$context = new PublicShareContext($this->createMock(IShare::class), $gallery, $settings, new PublicLink(), PublicLinkPolicy::fromArray(['comments' => $enabled]), $root);
		$config = $this->createMock(IConfig::class);
		$config->method('getAppValue')->willReturnCallback(static fn (string $app, string $key, string $default): string => $default);
		$feedback = new FeedbackPolicyService(new CapabilityPolicyService(new PolicyService($config), new CoreSharingPolicyService($config), $this->createMock(IGroupManager::class)));
		$collections = (new \ReflectionClass(CollectionService::class))->newInstanceWithoutConstructor();
		$folders = (new \ReflectionClass(FolderService::class))->newInstanceWithoutConstructor();
		return [new CommentBadgeService($reads, $folders, $collections, new PublicMediaResolver($collections, new MediaTypePolicy(), new \OCA\ProofingGallery\Service\PublicMediaVisibility($this->createMock(\OCA\ProofingGallery\Db\OwnerCullReader::class))), $feedback, new MediaTypePolicy()), $context];
	}

	public function testAggregatesOnceAndCountsDistinctVisibleDescendantImages(): void {
		$reads = $this->createMock(CommentReadRepository::class);
		$reads->expects(self::never())->method('comments');
		$reads->expects(self::once())->method('summaries')->with(7, null, false, null)->willReturn([
			['file_id' => 10, 'count' => 12, 'unread' => 0],
			['file_id' => 11, 'count' => 2, 'unread' => 0],
			['file_id' => 12, 'count' => 3, 'unread' => 0],
			['file_id' => 13, 'count' => 1, 'unread' => 0],
			['file_id' => 999, 'count' => 1, 'unread' => 0],
		]);
		$calls = [];
		[$service, $context] = $this->fixture($reads, [100 => 'album/', 101 => 'album/sub/', 10 => 'album/sub/a.jpg', 11 => 'album/b.jpg', 12 => 'album/.private.jpg', 13 => 'album/movie.mp4'], resolved: function ($ids) use (&$calls): void { $calls[] = $ids; });
		$result = $service->summaries($context->gallery, null, [100, 101, 10, 999], $context);
		self::assertSame(['count' => 2, 'hasUnread' => false], $result[100]);
		self::assertSame(['count' => 1, 'hasUnread' => false], $result[101]);
		self::assertSame(['count' => 12, 'hasUnread' => false], $result[10]);
		self::assertSame(['count' => 0, 'hasUnread' => false], $result[999]);
		self::assertSame([100, 101, 10, 999, 10, 11, 12, 13, 999], $calls);
	}

	public function testImageRequestsAreBoundedAndPrivateActorIsPassedToTheAggregate(): void {
		$actor = $this->actor();
		$reads = $this->createMock(CommentReadRepository::class);
		$reads->expects(self::once())->method('summaries')->with(7, $actor, true, [10])->willReturn([['file_id' => 10, 'count' => 2, 'unread' => 0]]);
		[$service, $context] = $this->fixture($reads, [10 => 'a.jpg'], 'private');
		self::assertSame([10 => ['count' => 2, 'hasUnread' => false]], $service->summaries($context->gallery, $actor, [10], $context));
	}

	public function testDisabledCommentsNeverReadCountsOrTheFilesystem(): void {
		$reads = $this->createMock(CommentReadRepository::class);
		$reads->expects(self::never())->method('summaries');
		[$service, $context] = $this->fixture($reads, [10 => 'a.jpg'], enabled: false, resolved: static function (): void { self::fail('Disabled feature resolved files'); });
		self::assertSame([10 => ['count' => 0, 'hasUnread' => false]], $service->summaries($context->gallery, null, [10], $context));
	}

	public function testAcknowledgesOnlyRequestedVisibleMessagesFromOtherAuthors(): void {
		$actor = $this->actor();
		$reads = $this->createMock(CommentReadRepository::class);
		$reads->expects(self::once())->method('comments')->with(7, $actor, false, 10, [2, 3, 999])->willReturn([
			['id' => 2, 'actor_uid' => 'bob', 'guest_id' => null, 'read_id' => null],
			['id' => 3, 'actor_uid' => 'alice', 'guest_id' => null, 'read_id' => null],
		]);
		$reads->expects(self::once())->method('acknowledge')->with(7, 10, $actor, [2]);
		[$service, $context] = $this->fixture($reads, [10 => 'a.jpg']);
		$service->acknowledge($context->gallery, $actor, 10, [2, 3, 999], $context);
	}

	public static function invalidIds(): array {
		return [[''], ['0'], ['-1'], ['1,'], ['1, 2'], ['1.5'], ['92233720368547758070'], [implode(',', range(1, 201))]];
	}

	#[DataProvider('invalidIds')]
	public function testRejectsInvalidOrOversizedIdLists(string $ids): void {
		$this->expectException(\InvalidArgumentException::class);
		CommentBadgeService::parseIds($ids);
	}

}
