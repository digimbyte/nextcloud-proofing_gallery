<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Controller;

use InvalidArgumentException;
use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\PublicLink;
use OCA\ProofingGallery\Db\Guest;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCA\ProofingGallery\Service\AuthenticatedCollaborationSession;
use OCA\ProofingGallery\Service\CollaborationService;
use OCA\ProofingGallery\Service\GuestService;
use OCA\ProofingGallery\Service\PublicShareContextResolver;
use OCA\ProofingGallery\Exception\PolicyViolationException;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\ISession;

final class CollaborationController extends ResolvedPublicShareController {
	/** @var array<int, bool> */
	private array $allowedFiles = [];

	public function __construct(
		IRequest $request,
		ISession $session,
		PublicShareContextResolver $contextResolver,
		private \OCA\ProofingGallery\Service\PublicMediaResolver $publicMedia,
		private GuestService $guests,
		private CollaborationService $collaboration,
		private \OCA\ProofingGallery\Service\PublicCollaborationProjection $publicState,
		private \OCA\ProofingGallery\Service\GuestRatingService $guestRatings,
		private \OCA\ProofingGallery\Service\FeedbackPolicyService $feedback,
		private \OCA\ProofingGallery\Service\ShareAuditService $shareAudit,
		private AuthenticatedCollaborationSession $authenticated,
		private \OCA\ProofingGallery\Service\CommentBadgeService $commentBadges,
		private \OCA\ProofingGallery\Service\PinThreadService $threads,
	) {
		parent::__construct($request, $session, $contextResolver);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/public/{token}/collaboration')]
	public function state(int $cursor = 0, string $fileIds = ''): JSONResponse {
		try {
			$visibleFileIds = $this->parseVisibleFileIds($cursor, $fileIds);
			$state = $this->publicState->state($this->publicContext(), $this->optionalActor(), $cursor, $visibleFileIds);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse($state);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 3600)]
	#[FrontpageRoute(verb: 'GET', url: '/public/{token}/collaboration/comment-badges')]
	public function commentBadges(string $fileIds = ''): JSONResponse {
		try {
			$context = $this->publicContext();
			$response = new JSONResponse(['items' => $this->commentBadges->summaries($context->gallery, $this->optionalActor(), \OCA\ProofingGallery\Service\CommentBadgeService::parseIds($fileIds), $context)]);
			$response->addHeader('Cache-Control', 'private, no-store');
			return $response;
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 3600)]
	#[FrontpageRoute(verb: 'POST', url: '/public/{token}/collaboration/media/{fileId}/comments/read')]
	public function readComments(int $fileId, string $commentIds = ''): JSONResponse {
		if (!$this->allowsFile($fileId)) return new JSONResponse(['message' => 'Media not found'], Http::STATUS_NOT_FOUND);
		return $this->mutation('comments', function (CollaborationActor $actor) use ($fileId, $commentIds): array {
			$this->commentBadges->acknowledge($this->resolvedGallery(), $actor, $fileId, \OCA\ProofingGallery\Service\CommentBadgeService::parseIds($commentIds), $this->publicContext());
			return [];
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 3600)]
	#[FrontpageRoute(verb: 'PUT', url: '/public/{token}/collaboration/media/{fileId}/rating')]
	public function setRating(int $fileId, int $rating = 0, string $pick = 'none'): JSONResponse {
		if (!$this->ratingEnabled()) return new JSONResponse(['code' => 'policy_denied', 'message' => 'Guest ratings are disabled for this link'], Http::STATUS_FORBIDDEN);
		if (!$this->allowsFile($fileId)) return new JSONResponse(['message' => 'Media not found'], Http::STATUS_NOT_FOUND);
		try {
			$actor = $this->authenticateActor();
			$permissions = $this->ratingPermissions();
			$current = null;
			foreach ($this->guestRatings->forActor($this->resolvedGallery()->getId(), $actor) as $saved) if ($saved->getFileId() === $fileId) { $current = $saved; break; }
			$rating = $permissions['ratings'] ? $rating : ($current?->getRating() ?? 0);
			$pick = $permissions['pick'] ? $pick : ($current?->getPickState() ?? 'none');
			$value = $this->collaboration->saveRating($this->resolvedPublicLink(), $this->resolvedGallery(), $actor, $fileId, $rating, $pick);
			$this->shareAudit->record(
				$this->resolvedPublicLink(),
				'feedback',
				guestId: $actor->guestId(),
				actorUid: $actor->userUid(),
				fileId: $fileId,
			);
			return new JSONResponse($value);
		} catch (DoesNotExistException) {
			return new JSONResponse(['code' => 'guest_session_required', 'message' => 'Collaboration identity required'], Http::STATUS_UNAUTHORIZED);
		} catch (PolicyViolationException $exception) {
			return new JSONResponse(['code' => $exception->policyCode, 'message' => $exception->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (InvalidArgumentException $exception) {
			if ($exception->getMessage() === 'Invalid request nonce') {
				return new JSONResponse(['code' => 'invalid_nonce', 'message' => $exception->getMessage()], Http::STATUS_FORBIDDEN);
			}
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 3600)]
	#[FrontpageRoute(verb: 'POST', url: '/public/{token}/collaboration/media/{fileId}/like')]
	public function toggleLike(int $fileId): JSONResponse {
		if (!$this->allowsFile($fileId)) return new JSONResponse(['message' => 'Media not found'], Http::STATUS_NOT_FOUND);
		return $this->mutation('likes', fn (CollaborationActor $actor): array => [
			'liked' => $this->collaboration->toggleLike($this->resolvedGallery(), $actor, $fileId),
		]);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 600, period: 3600)]
	#[FrontpageRoute(verb: 'PUT', url: '/public/{token}/collaboration/media/{fileId}/color')]
	public function setColor(int $fileId, ?string $value = null): JSONResponse {
		if (!$this->allowsFile($fileId)) return new JSONResponse(['message' => 'Media not found'], Http::STATUS_NOT_FOUND);
		return $this->mutation('colors', function (CollaborationActor $actor) use ($fileId, $value): array {
			$this->collaboration->setColor($this->resolvedGallery(), $actor, $fileId, $value);
			return [];
		});
	}

	/** @param array<string, int>|null $annotation */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 3600)]
	#[FrontpageRoute(verb: 'POST', url: '/public/{token}/collaboration/media/{fileId}/comments')]
	public function addComment(int $fileId, string $body, ?array $annotation = null, ?int $parentId = null): JSONResponse {
		if (!$this->allowsFile($fileId)) return new JSONResponse(['message' => 'Media not found'], Http::STATUS_NOT_FOUND);
		if (($annotation !== null || $parentId !== null) && !$this->feedback->effective($this->publicContext()->settings, $this->publicContext()->policy)['annotations']) {
			return new JSONResponse(['code' => 'policy_denied', 'message' => 'Image annotations are disabled for this link'], Http::STATUS_FORBIDDEN);
		}
		return $this->mutation('comments', fn (CollaborationActor $actor): array => [
			'id' => $this->collaboration->addComment($this->resolvedGallery(), $actor, $fileId, $body, $annotation, $parentId),
		], Http::STATUS_CREATED);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 3600)]
	#[FrontpageRoute(verb: 'DELETE', url: '/public/{token}/collaboration/comments/{commentId}')]
	public function deleteComment(int $commentId): JSONResponse {
		return $this->mutation('comments', function (CollaborationActor $actor) use ($commentId): array {
			if (!$this->allowsFile($this->collaboration->ownedCommentFileId($this->resolvedGallery(), $actor, $commentId))) {
				throw new InvalidArgumentException('Comment not found');
			}
			$this->collaboration->deleteComment($this->resolvedGallery(), $actor, $commentId);
			return [];
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 3600)]
	#[FrontpageRoute(verb: 'PUT', url: '/public/{token}/collaboration/comments/{commentId}')]
	public function updateComment(int $commentId, string $body): JSONResponse {
		return $this->mutation('comments', function (CollaborationActor $actor) use ($commentId, $body): array {
			if (!$this->allowsFile($this->collaboration->ownedCommentFileId($this->resolvedGallery(), $actor, $commentId))) {
				throw new InvalidArgumentException('Comment not found');
			}
			$this->collaboration->updateComment($this->resolvedGallery(), $actor, $commentId, $body);
			return [];
		});
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 240, period: 3600)]
	#[FrontpageRoute(verb: 'PUT', url: '/public/{token}/collaboration/media/{fileId}/threads/{threadId}/resolution')]
	public function resolution(int $fileId, int $threadId, bool $resolved): JSONResponse {
		if (!$this->allowsFile($fileId)) return new JSONResponse(['message' => 'Media not found'], Http::STATUS_NOT_FOUND);
		return $this->mutation('annotations', fn (CollaborationActor $actor): array => $this->threads->setResolution($this->resolvedGallery(), $actor, $fileId, $threadId, $resolved, $this->publicContext()));
	}

	/** @param list<int> $fileIds */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 3600)]
	#[FrontpageRoute(verb: 'POST', url: '/public/{token}/collaboration/selections')]
	public function saveSelection(string $name, string $message = '', array $fileIds = []): JSONResponse {
		foreach ($fileIds as $fileId) if (!$this->allowsFile((int)$fileId)) return new JSONResponse(['message' => 'Media not found'], Http::STATUS_NOT_FOUND);
		return $this->mutation('selections', fn (CollaborationActor $actor): array => [
			'id' => $this->collaboration->saveSelection(
				$this->resolvedGallery(),
				$this->resolvedPublicLink(),
				$actor,
				$name,
				$message,
				$fileIds,
			),
		], Http::STATUS_CREATED);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/public/{token}/collaboration/selections/{selectionId}/export')]
	public function exportSelection(string $selectionId, string $format = 'csv', string $fields = ''): Response {
		if (!$this->policy()['export']) return new JSONResponse(['code' => 'policy_denied', 'message' => 'Export is disabled for this link'], Http::STATUS_FORBIDDEN);
		$actor = $this->optionalActor();
		if ($actor === null) return new JSONResponse(['message' => 'Collaboration identity required'], Http::STATUS_UNAUTHORIZED);
		try {
			foreach ($this->collaboration->actorSelectionFileIds($this->resolvedGallery(), $actor, $selectionId) as $fileId) {
				if (!$this->allowsFile($fileId)) throw new InvalidArgumentException('Selection not found');
			}
			$exportFields = \OCA\ProofingGallery\Domain\SelectionExportFields::reviewer(
				array_values(array_filter(explode(',', $fields))),
				$this->feedback->effective($this->publicContext()->settings, $this->publicContext()->policy),
			);
			$guest = $actor->isGuest() ? $this->optionalGuest() : null;
			$export = $guest !== null
				? $this->collaboration->exportSelection($this->resolvedGallery(), $guest, $selectionId, $format, $exportFields)
				: $this->collaboration->exportActorSelection($this->resolvedGallery(), $actor, $selectionId, $format, $exportFields);
			return new DataDownloadResponse(
				$export['content'],
				$export['filename'],
				$export['mimeType'],
				headers: ['Cache-Control' => 'private, no-store'],
			);
		} catch (DoesNotExistException) {
			return new JSONResponse(['message' => 'Guest session required'], Http::STATUS_UNAUTHORIZED);
		} catch (PolicyViolationException $exception) {
			return new JSONResponse(['code' => $exception->policyCode, 'message' => $exception->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}

	private function resolvedGallery(): Gallery {
		return $this->publicContext()->gallery;
	}

	private function optionalGuest(): ?Guest {
		try {
			return $this->guests->authenticate(
				$this->resolvedGallery(),
				$this->guestSecret($this->resolvedGallery()),
			);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	private function optionalActor(): ?CollaborationActor {
		$authenticated = $this->authenticated->actor();
		if ($authenticated !== null) return $authenticated;
		$guest = $this->optionalGuest();
		return $guest === null ? null : CollaborationActor::guest($guest);
	}

	private function authenticateActor(): CollaborationActor {
		$authenticated = $this->authenticated->authenticate(
			$this->resolvedGallery(),
			$this->request->getHeader('X-Proofing-Nonce'),
		);
		if ($authenticated !== null) return $authenticated;
		return CollaborationActor::guest($this->guests->authenticate(
			$this->resolvedGallery(),
			$this->guestSecret($this->resolvedGallery()),
			$this->request->getHeader('X-Proofing-Nonce'),
		));
	}

	/** @param Http::STATUS_OK|Http::STATUS_CREATED $status */
	private function mutation(string $feature, callable $callback, int $status = Http::STATUS_OK): JSONResponse {
		if (!$this->feedback->effective($this->publicContext()->settings, $this->publicContext()->policy)[$feature]) return new JSONResponse(['code' => 'policy_denied', 'message' => 'This action is disabled for this link'], Http::STATUS_FORBIDDEN);
		try {
			$actor = $this->authenticateActor();
		} catch (DoesNotExistException) {
			return new JSONResponse(['code' => 'guest_session_required', 'message' => 'Guest session required'], Http::STATUS_UNAUTHORIZED);
		} catch (InvalidArgumentException) {
			return new JSONResponse(['code' => 'invalid_nonce', 'message' => 'Invalid request nonce'], Http::STATUS_FORBIDDEN);
		}
		try {
			return new JSONResponse($callback($actor), $status);
		} catch (PolicyViolationException $exception) {
			return new JSONResponse(['code' => $exception->policyCode, 'message' => $exception->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (InvalidArgumentException $exception) {
			return new JSONResponse(['message' => $exception->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}

	/** @return array<string, bool|string> */
	private function policy(): array {
		return $this->publicContext()->policy->jsonSerialize();
	}

	private function ratingEnabled(): bool {
		$permissions = $this->ratingPermissions();
		return $permissions['ratings'] || $permissions['pick'];
	}

	/** @return array{ratings: bool, pick: bool} */
	private function ratingPermissions(): array {
		$features = $this->feedback->effective($this->publicContext()->settings, $this->publicContext()->policy);
		return [
			'ratings' => $features['ratings'],
			'pick' => $features['pick'],
		];
	}

	private function allowsFile(int $fileId): bool {
		return $this->allowedFiles[$fileId] ??= $this->publicMedia->allows($this->publicContext(), $fileId);
	}

	private function resolvedPublicLink(): PublicLink {
		return $this->publicContext()->link;
	}

	/** @return list<int> */
	private function parseVisibleFileIds(int $cursor, string $fileIds): array {
		if ($cursor < 0) throw new InvalidArgumentException('Collaboration cursor must not be negative');
		if ($fileIds === '') return [];
		$values = explode(',', $fileIds);
		if (count($values) > 200) throw new InvalidArgumentException('Too many visible media IDs');
		$result = [];
		foreach ($values as $value) {
			if (!preg_match('/^[1-9][0-9]*$/', $value)) throw new InvalidArgumentException('Visible media IDs must be positive integers');
			$result[] = (int)$value;
		}
		$result = array_values(array_unique($result));
		if (count($result) > 200) throw new InvalidArgumentException('Too many visible media IDs');
		return $result;
	}
}
