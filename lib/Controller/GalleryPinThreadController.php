<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Controller;

use OCA\ProofingGallery\AppInfo\Application;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCA\ProofingGallery\Exception\AuthorizationException;
use OCA\ProofingGallery\Exception\FolderAccessException;
use OCA\ProofingGallery\Exception\PolicyViolationException;
use OCA\ProofingGallery\Service\CollaborationService;
use OCA\ProofingGallery\Service\GalleryAccessService;
use OCA\ProofingGallery\Service\PinThreadService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;

final class GalleryPinThreadController extends Controller {
	public function __construct(IRequest $request, private GalleryAccessService $access, private CollaborationService $collaboration, private PinThreadService $threads, private IUserSession $users) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoAdminRequired]
	#[ApiRoute(verb: 'PUT', url: '/api/v1/galleries/{id}/media/{fileId}/threads/{threadId}/resolution')]
	public function resolution(int $id, int $fileId, int $threadId, bool $resolved): DataResponse {
		$user = $this->users->getUser();
		if ($user === null) return new DataResponse(['message' => 'Authentication required'], Http::STATUS_UNAUTHORIZED);
		try {
			$gallery = $this->access->edit($user->getUID(), $id);
			$this->collaboration->assertMediaAvailable($gallery, $fileId);
			$response = new DataResponse($this->threads->setResolution($gallery, CollaborationActor::user($user), $fileId, $threadId, $resolved));
			$response->addHeader('Cache-Control', 'private, no-store');
			return $response;
		} catch (DoesNotExistException|AuthorizationException|FolderAccessException|\OCP\Files\NotFoundException) {
			return new DataResponse(['message' => 'Gallery or media not found'], Http::STATUS_NOT_FOUND);
		} catch (PolicyViolationException $error) {
			return new DataResponse(['code' => $error->policyCode, 'message' => $error->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (\InvalidArgumentException $error) {
			return new DataResponse(['message' => $error->getMessage()], Http::STATUS_UNPROCESSABLE_ENTITY);
		}
	}
}
