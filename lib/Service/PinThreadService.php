<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Service;

use InvalidArgumentException;
use OCA\ProofingGallery\Db\CollaborationRepository;
use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\PinThreadRepository;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCA\ProofingGallery\Domain\CollaborationReadScope;
use OCA\ProofingGallery\Dto\GallerySettings;
use OCA\ProofingGallery\Dto\PublicShareContext;
use OCA\ProofingGallery\Exception\PolicyViolationException;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IDBConnection;

final class PinThreadService {
	public function __construct(
		private PinThreadRepository $threads,
		private CollaborationRepository $repository,
		private GalleryAccessService $access,
		private FeedbackPolicyService $feedback,
		private IDBConnection $db,
		private ITimeFactory $clock,
		private NotificationService $notifications,
	) {
	}

	/** @param list<array<string, mixed>> $comments
	 * @return list<array<string, mixed>> */
	public function decorate(Gallery $gallery, array $comments, ?CollaborationActor $actor, bool $management = false): array {
		$ids = array_map(static fn (array $comment): int => (int)($comment['threadId'] ?? $comment['id']), array_filter($comments, static fn (array $comment): bool => ($comment['annotations'] ?? []) !== [] || ($comment['annotated'] ?? false)));
		$roots = $this->threads->roots($gallery->getId(), $ids);
		$settings = $this->settings($gallery);
		$enabled = $this->feedback->effective($settings)['annotations'];
		$editor = $this->isEditor($gallery, $actor);
		foreach ($comments as &$comment) {
			$root = $roots[(int)($comment['threadId'] ?? $comment['id'])] ?? null;
			$comment['resolvedAt'] = $root === null || $root['resolved_at'] === null ? null : (int)$root['resolved_at'];
			$visible = $root !== null && ($management || $settings->review->visibility->value === 'collaborative' || $actor?->owns($root));
			$comment['canResolve'] = $enabled && $visible && ($editor || ($root !== null && $actor?->owns($root)));
		}
		unset($comment);
		return $comments;
	}

	/** Called inside the existing comment transaction, before creating, editing or deleting a message. */
	public function assertWritable(int $galleryId, int $commentId): void {
		$rootId = $this->threads->rootId($galleryId, $commentId);
		if ($rootId === null) return;
		$this->threads->lock($galleryId, $rootId);
		$this->assertRootOpen($galleryId, $rootId);
	}

	/** Lock before reading for SQLite, then authorize before observing resolution.
	 * @return array<string, int> */
	public function replyAnnotation(int $galleryId, int $fileId, int $rootId, CollaborationReadScope $scope): array {
		$this->threads->lock($galleryId, $rootId);
		$annotation = $this->repository->threadAnnotation($galleryId, $fileId, $rootId, $scope);
		$this->assertRootOpen($galleryId, $rootId);
		return $annotation;
	}

	private function assertRootOpen(int $galleryId, int $rootId): void {
		$root = $this->threads->roots($galleryId, [$rootId], true)[$rootId] ?? null;
		if ($root !== null && $root['resolved_at'] !== null) {
			throw new PolicyViolationException('thread_resolved', 'Restore this conversation before changing its messages.');
		}
	}

	/** Media containment is checked by the public or authenticated controller before entering this operation.
	 * @return array{threadId: int, resolvedAt: ?int} */
	public function setResolution(Gallery $gallery, CollaborationActor $actor, int $fileId, int $threadId, bool $resolved, ?PublicShareContext $context = null): array {
		$settings = $context === null ? $this->settings($gallery) : $context->settings;
		if (!$this->feedback->effective($settings, $context?->policy)['annotations']) {
			throw new PolicyViolationException('policy_denied', 'Image annotations are disabled.');
		}
		if ($context === null) $this->access->edit($actor->userUid() ?? '', $gallery->getId());
		$ownsTransaction = !$this->db->inTransaction();
		if ($ownsTransaction) $this->db->beginTransaction();
		$changed = false;
		try {
			$this->threads->lock($gallery->getId(), $threadId);
			$root = $this->threads->roots($gallery->getId(), [$threadId], true)[$threadId] ?? null;
			if ($root === null || (int)$root['file_id'] !== $fileId
				|| ($context !== null && $settings->review->visibility->value === 'private' && !$actor->owns($root))) {
				throw new InvalidArgumentException('Point conversation not found');
			}
			if (!$actor->owns($root) && !$this->isEditor($gallery, $actor)) {
				throw new PolicyViolationException('permission_denied', 'You cannot resolve this conversation.');
			}
			$resolvedAt = $root['resolved_at'] === null ? null : (int)$root['resolved_at'];
			if ($resolved !== ($resolvedAt !== null)) {
				$changed = true;
				$now = $this->clock->getTime();
				$resolvedAt = $resolved ? $now : null;
				$this->threads->setResolvedAt($gallery->getId(), $threadId, $resolvedAt);
				$type = $resolved ? 'comment.resolved' : 'comment.restored';
				$payload = ['fileId' => $fileId, 'commentId' => $threadId];
				if ($actor->userUid() !== null) {
					$this->repository->insertOwnerEvent($gallery->getId(), $root['guest_id'] === null ? null : (int)$root['guest_id'], $actor->userUid(), $type, $payload, $now, $root['actor_uid']);
				} else {
					$this->repository->insertEvent($gallery->getId(), $actor->guestId(), null, $type, $payload, $now);
				}
			}
			if ($ownsTransaction) $this->db->commit();
		} catch (\Throwable $error) {
			if ($ownsTransaction) $this->db->rollBack();
			throw $error;
		}
		if ($changed && $ownsTransaction) $this->notifications->publishActivity($gallery, $resolved ? 'comment.resolved' : 'comment.restored', $this->clock->getTime(), []);
		return ['threadId' => $threadId, 'resolvedAt' => $resolvedAt];
	}

	private function isEditor(Gallery $gallery, ?CollaborationActor $actor): bool {
		return $actor?->userUid() !== null && $this->access->permissions($actor->userUid(), $gallery)['canEdit'];
	}

	private function settings(Gallery $gallery): GallerySettings {
		return GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR));
	}
}
