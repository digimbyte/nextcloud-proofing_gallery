<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Controller;

use OCA\ProofingGallery\AppInfo\Application;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCA\ProofingGallery\Exception\AuthorizationException;
use OCA\ProofingGallery\Exception\FolderAccessException;
use OCA\ProofingGallery\Service\CommentBadgeService;
use OCA\ProofingGallery\Service\GalleryAccessService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;

final class GalleryCommentBadgeController extends Controller {
	public function __construct(IRequest $request, private GalleryAccessService $access, private CommentBadgeService $badges, private IUserSession $users) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/v1/galleries/{id}/comment-badges')]
	public function index(int $id, string $fileIds = ''): DataResponse {
		return $this->respond($id, function ($gallery, $actor) use ($fileIds): array {
			return ['items' => $this->badges->summaries($gallery, $actor, CommentBadgeService::parseIds($fileIds))];
		});
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/v1/galleries/{id}/media/{fileId}/comments/read')]
	public function read(int $id, int $fileId, string $commentIds = ''): DataResponse {
		return $this->respond($id, function ($gallery, $actor) use ($fileId, $commentIds): array {
			$this->badges->acknowledge($gallery, $actor, $fileId, CommentBadgeService::parseIds($commentIds));
			return [];
		});
	}

	private function respond(int $id, callable $action): DataResponse {
		$user = $this->users->getUser();
		if ($user === null) return new DataResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		try {
			$gallery = $this->access->owner($user->getUID(), $id);
			$response = new DataResponse($action($gallery, CollaborationActor::user($user)));
			$response->addHeader('Cache-Control', 'private, no-store');
			return $response;
		} catch (DoesNotExistException|AuthorizationException|FolderAccessException|\OCP\Files\NotFoundException) {
			return new DataResponse(['message' => 'Gallery or media not found'], Http::STATUS_NOT_FOUND);
		} catch (\InvalidArgumentException $exception) {
			return new DataResponse(['message' => $exception->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}
}
