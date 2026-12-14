<?php

declare(strict_types=1);

// The compatibility harness creates this marker only inside disposable tenants.
if (!is_file('/tmp/proofing-gallery-upgrade-healthcheck-ready')) throw new RuntimeException('A disposable compatibility tenant is required');
define('OC_CONSOLE', 1);
require '/var/www/html/lib/base.php';
set_exception_handler(static function (Throwable $error): void { fwrite(STDERR, $error . "\n"); exit(1); });

use OCA\ProofingGallery\Db\CollaborationRepository;
use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\GalleryMapper;
use OCA\ProofingGallery\Db\Guest;
use OCA\ProofingGallery\Db\Manager;
use OCA\ProofingGallery\Db\ManagerMapper;
use OCA\ProofingGallery\Db\MediaFeedbackRepository;
use OCA\ProofingGallery\Db\PinThreadRepository;
use OCA\ProofingGallery\Db\PublicLink;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCA\ProofingGallery\Domain\CollaborationReadScope;
use OCA\ProofingGallery\Domain\PublicLinkPolicy;
use OCA\ProofingGallery\Dto\GallerySettings;
use OCA\ProofingGallery\Dto\PublicShareContext;
use OCA\ProofingGallery\Exception\AuthorizationException;
use OCA\ProofingGallery\Exception\PolicyViolationException;
use OCA\ProofingGallery\Service\CollaborationService;
use OCA\ProofingGallery\Service\PinThreadService;
use OCP\DB\QueryBuilder\IQueryBuilder;

$db = \OCP\Server::get(\OCP\IDBConnection::class);
$comments = \OCP\Server::get(CollaborationRepository::class);
$threads = \OCP\Server::get(PinThreadRepository::class);
$feedback = \OCP\Server::get(MediaFeedbackRepository::class);
$service = \OCP\Server::get(PinThreadService::class);
$collaboration = \OCP\Server::get(CollaborationService::class);
$users = \OCP\Server::get(\OCP\IUserManager::class);
$owner = CollaborationActor::user($users->get('admin') ?? throw new RuntimeException('Missing disposable admin'));
$suffix = bin2hex(random_bytes(5));
$editorUser = $users->createUser('pin-editor-' . $suffix, bin2hex(random_bytes(20)));
$viewerUser = $users->createUser('pin-viewer-' . $suffix, bin2hex(random_bytes(20)));
$editor = CollaborationActor::user($editorUser); $viewer = CollaborationActor::user($viewerUser);
$guest = new Guest(); $guest->setId(random_int(700000, 800000)); $guest->setPublicId('pin-starter'); $guest->setDisplayName('Starter'); $guest->setCreatedAt(time());
$starter = CollaborationActor::guest($guest);
$folder = \OCP\Server::get(\OCP\Files\IRootFolder::class)->getUserFolder('admin')->newFolder('PinResolution-' . $suffix);
$file = $folder->newFile('detail.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN0kAAAAASUVORK5CYII=', true));
$fileId = $file->getId();
$gallery = new Gallery(); $gallery->setOwnerUid('admin'); $gallery->setFolderId($folder->getId()); $gallery->setTitle('Pin resolution'); $gallery->setSlug('pin-resolution-' . $suffix);
$gallery->setCreatedAt(time()); $gallery->setUpdatedAt(time());
$settings = ['mode' => 'collaboration', 'review' => ['comments' => true, 'annotations' => true, 'visibility' => 'collaborative']];
$gallery->setSettings(json_encode($settings, JSON_THROW_ON_ERROR));
$galleries = \OCP\Server::get(GalleryMapper::class); $gallery = $galleries->insert($gallery);
$galleryId = $gallery->getId();
$share = \OCP\Server::get(\OCP\Share\IManager::class)->newShare();
$context = static fn (array $values, array $policy = []): PublicShareContext => new PublicShareContext($share, $gallery, GallerySettings::fromArray($values), new PublicLink(), PublicLinkPolicy::fromArray(array_replace(['comments' => true, 'annotations' => true], $policy)), $folder);
$check = static function (bool $value, string $message): void { if (!$value) throw new RuntimeException($message); };
$denied = static function (callable $action, string $code = 'permission_denied'): void {
	try { $action(); } catch (PolicyViolationException $error) { if ($error->policyCode === $code) return; throw $error; }
	throw new RuntimeException('Expected denial: ' . $code);
};
try {
	foreach ([[$editorUser, 'editor'], [$viewerUser, 'viewer']] as [$user, $role]) {
		$manager = new Manager(); $manager->setGalleryId($galleryId); $manager->setUserUid($user->getUID()); $manager->setRole($role); $manager->setCreatedAt(time());
		\OCP\Server::get(ManagerMapper::class)->insert($manager);
	}
	$pin = ['x' => 5000, 'y' => 5000, 'width' => 800, 'height' => 800];
	$root = $comments->insertComment($galleryId, $starter->guestId(), null, $fileId, 'Original detail', $pin, time());
	$reply = $comments->insertComment($galleryId, $starter->guestId(), null, $fileId, 'Existing reply', $pin, time(), $root);
	$cursor = $comments->insertEvent($galleryId, $starter->guestId(), null, 'comment.created', ['fileId' => $fileId, 'commentId' => $root], time());
	$ctx = $context($settings);
	$check($feedback->counts($galleryId, [$fileId])[$fileId]['comments'] === 2, 'Open pin messages were not counted');
	$denied(fn () => $service->setResolution($gallery, $viewer, $fileId, $root, true, $ctx));
	try { $service->setResolution($gallery, $viewer, $fileId, $root, true); throw new RuntimeException('Viewer management write succeeded'); } catch (AuthorizationException) {}
	$value = $service->setResolution($gallery, $editor, $fileId, $root, true, $ctx);
	$check($value['resolvedAt'] !== null, 'Editor failed to resolve');
	$check($feedback->counts($galleryId, [$fileId])[$fileId]['comments'] === 0, 'Resolved pin root or replies still counted');
	$check($service->setResolution($gallery, $starter, $fileId, $root, true, $ctx) === $value, 'Repeated resolution changed timestamp');
	$delta = $comments->state($galleryId, CollaborationReadScope::guest($starter->guestId()), $cursor);
	$check(count($delta['events']) === 1 && $delta['events'][0]['event_type'] === 'comment.resolved', 'Private starter missed editor event or duplicate event was emitted');
	$check($comments->state($galleryId, CollaborationReadScope::guest($starter->guestId() + 1), $cursor)['events'] === [], 'Resolution event leaked to another private guest');
	$denied(fn () => $collaboration->addComment($gallery, $starter, $fileId, 'Late reply', null, $root), 'thread_resolved');
	$denied(fn () => $collaboration->updateComment($gallery, $starter, $reply, 'Changed reply'), 'thread_resolved');
	$denied(fn () => $collaboration->deleteComment($gallery, $starter, $root), 'thread_resolved');
	try { $collaboration->addComment($gallery, $starter, $fileId + 1, 'Probe mismatched file', null, $root); throw new RuntimeException('Mismatched reply target was accepted'); } catch (InvalidArgumentException $error) { $check($error->getMessage() === 'Point conversation not found', 'Mismatched target disclosed conversation state'); }
	$projected = $collaboration->publicState($gallery, $starter, 0, [$fileId])['comments'];
	$check(count($projected) === 2 && $projected[0]['resolvedAt'] === $projected[1]['resolvedAt'] && $projected[0]['canResolve'], 'Root state was not projected onto replies');
	$ownerPage = $collaboration->ownerCommentPage($gallery, 50, null, \OCP\Server::get(\OCA\ProofingGallery\Service\ScopedCursorCodec::class), $fileId, $owner);
	$check(count($ownerPage['items']) === 2 && $ownerPage['items'][0]['resolvedAt'] === $value['resolvedAt'] && $ownerPage['items'][0]['canResolve'], 'Studio comments lost root resolution or owner permission');
	$general = $comments->insertComment($galleryId, $starter->guestId(), null, $fileId, 'Unrelated general feedback', null, time());
	$check($feedback->counts($galleryId, [$fileId])[$fileId]['comments'] === 1, 'Resolution hid unrelated general feedback');
	$check($service->setResolution($gallery, $owner, $fileId, $root, false)['resolvedAt'] === null, 'Owner could not restore');
	$check($feedback->counts($galleryId, [$fileId])[$fileId]['comments'] === 3, 'Restored pin messages did not return to counts');
	$collaboration->addComment($gallery, $starter, $fileId, 'Restored reply', null, $root);
	$comments->deleteComment($galleryId, $starter->guestId(), null, $root, time());
	$service->setResolution($gallery, $starter, $fileId, $root, true, $ctx);
	$check($threads->roots($galleryId, [$root])[$root]['resolved_at'] !== null, 'Deleted root lost its conversation state');
	$check($feedback->counts($galleryId, [$fileId])[$fileId]['comments'] === 1, 'Resolved replies to a deleted root still counted');
	$private = $settings; $private['review']['visibility'] = 'private'; $gallery->setSettings(json_encode($private, JSON_THROW_ON_ERROR));
	$visibleReply = [['id' => $reply, 'threadId' => $root, 'annotations' => [$pin]]];
	$check(!$service->decorate($gallery, $visibleReply, $editor)[0]['canResolve'], 'Private root ownership was inferred from a visible reply');
	try { $collaboration->addComment($gallery, $viewer, $fileId, 'Probe private thread', null, $root); throw new RuntimeException('Private reply target was accepted'); } catch (InvalidArgumentException $error) { $check($error->getMessage() === 'Point conversation not found', 'Private target disclosed conversation state'); }
	try { $service->setResolution($gallery, $editor, $fileId, $root, false, $context($private)); throw new RuntimeException('Private root escaped visibility'); } catch (InvalidArgumentException) {}
	$service->setResolution($gallery, $editor, $fileId, $root, false);
	$accountRoot = $comments->insertComment($galleryId, null, $editorUser->getUID(), $fileId, 'Account detail', $pin, time());
	$accountCursor = $comments->insertEvent($galleryId, null, $editorUser->getUID(), 'comment.created', ['fileId' => $fileId, 'commentId' => $accountRoot], time());
	$service->setResolution($gallery, $owner, $fileId, $accountRoot, true);
	$accountDelta = $comments->state($galleryId, CollaborationReadScope::user($editorUser->getUID()), $accountCursor);
	$check(count($accountDelta['events']) === 1 && $accountDelta['events'][0]['recipient_uid'] === $editorUser->getUID() && $accountDelta['events'][0]['actor_uid'] === 'admin', 'Account starter missed owner event or lost actor attribution');
	$check($comments->state($galleryId, CollaborationReadScope::user($viewerUser->getUID()), $accountCursor)['events'] === [], 'Private account event leaked');
	$disabled = $settings; $disabled['mode'] = 'presentation';
	$denied(fn () => $service->setResolution($gallery, $starter, $fileId, $root, true, $context($disabled)), 'policy_denied');
	$denied(fn () => $service->setResolution($gallery, $starter, $fileId, $root, true, $context($settings, ['annotations' => false])), 'policy_denied');
	foreach ([[$fileId + 1, $root], [$fileId, $reply], [$fileId, $general]] as [$targetFile, $targetThread]) {
		try { $service->setResolution($gallery, $starter, $targetFile, $targetThread, true, $ctx); throw new RuntimeException('Mismatched file or non-root accepted'); } catch (InvalidArgumentException) {}
	}
	echo "Pin resolution preserves history, root identity, permissions, private refresh, idempotence and restore-before-write.\n";
} finally {
	foreach (['proofing_events', 'proofing_annotations', 'proofing_comments', 'proofing_managers'] as $table) {
		$qb = $db->getQueryBuilder(); $qb->delete($table)->where($qb->expr()->eq('gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))->executeStatement();
	}
	$galleries->delete($gallery); $folder->delete(); $editorUser->delete(); $viewerUser->delete();
}
