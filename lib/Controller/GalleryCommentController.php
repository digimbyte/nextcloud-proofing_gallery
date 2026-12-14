<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Controller;

use OCA\ProofingGallery\AppInfo\Application;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCA\ProofingGallery\Dto\GallerySettings;
use OCA\ProofingGallery\Exception\AuthorizationException;
use OCA\ProofingGallery\Service\CollaborationService;
use OCA\ProofingGallery\Service\FeedbackPolicyService;
use OCA\ProofingGallery\Service\GalleryAccessService;
use OCA\ProofingGallery\Service\ScopedCursorCodec;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;

final class GalleryCommentController extends Controller {
	public function __construct(IRequest $request, private GalleryAccessService $access, private CollaborationService $collaboration, private FeedbackPolicyService $feedback, private IUserSession $users, private ScopedCursorCodec $cursors) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/galleries/{id}/media/{fileId}/comments')]
	public function comments(int $id, int $fileId, ?string $cursor = null): DataResponse {
		$user = $this->users->getUser();
		if ($user === null) return new DataResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		try {
			$gallery = $this->access->owner($user->getUID(), $id);
			$features = $this->feedback->effective(GallerySettings::fromArray(json_decode($gallery->getSettings(), true, flags: JSON_THROW_ON_ERROR)));
			if (!$features['comments']) return new DataResponse(['code' => 'policy_denied', 'message' => 'Comments are disabled'], Http::STATUS_FORBIDDEN);
			$this->collaboration->assertMediaAvailable($gallery, $fileId);
			$scope = 'owner-image-comments:' . $id . ':' . $fileId;
			$afterId = $this->cursors->decode($cursor, $scope) ?? 0;
			$state = $this->collaboration->ownerState($gallery, [$fileId], CollaborationActor::user($user), $afterId);
			$more = count($state['comments']) > 100;
			if ($more) array_pop($state['comments']);
			$state['nextCursor'] = $more ? $this->cursors->encode($scope, (int)$state['comments'][count($state['comments']) - 1]['id']) : null;
			$state['policy']['features'] = $features;
			$state['guest'] = null;
			if (!$features['annotations']) {
				foreach ($state['comments'] as &$comment) { $comment['annotations'] = []; $comment['canResolve'] = false; }
				unset($comment);
			}
			foreach (['likes', 'colors', 'colorStates', 'selections', 'ratings', 'events'] as $key) $state[$key] = [];
			$response = new DataResponse($state);
			$response->addHeader('Cache-Control', 'private, no-store');
			return $response;
		} catch (DoesNotExistException|AuthorizationException) {
			return new DataResponse(['message' => 'Gallery not found'], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $error) {
			return new DataResponse(['message' => $error->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}
}
