<?php

declare(strict_types=1);

if (!is_file('/tmp/proofing-gallery-upgrade-healthcheck-ready')) throw new RuntimeException('A disposable compatibility tenant is required');
define('OC_CONSOLE', 1);
require '/var/www/html/lib/base.php';
set_exception_handler(static function (Throwable $error): void { fwrite(STDERR, $error . "\n"); exit(1); });

use OCA\ProofingGallery\Controller\GalleryCommentController;
use OCA\ProofingGallery\Db\CollaborationRepository;
use OCA\ProofingGallery\Db\Gallery;
use OCA\ProofingGallery\Db\GalleryMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;

$db = \OCP\Server::get(\OCP\IDBConnection::class);
$comments = \OCP\Server::get(CollaborationRepository::class);
$galleries = \OCP\Server::get(GalleryMapper::class);
$users = \OCP\Server::get(\OCP\IUserSession::class);
$previous = $users->getUser();
$users->setUser(\OCP\Server::get(\OCP\IUserManager::class)->get('admin'));
$folder = \OCP\Server::get(\OCP\Files\IRootFolder::class)->getUserFolder('admin')->newFolder('StudioComments-' . bin2hex(random_bytes(5)));
$file = $folder->newFile('detail.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aN0kAAAAASUVORK5CYII=', true));
$otherFile = $folder->newFile('other.png', $file->getContent());
$gallery = new Gallery(); $gallery->setOwnerUid('admin'); $gallery->setFolderId($folder->getId()); $gallery->setTitle('Studio comments'); $gallery->setSlug('studio-' . bin2hex(random_bytes(5)));
$gallery->setCreatedAt(time()); $gallery->setUpdatedAt(time());
$gallery->setSettings(json_encode(['mode' => 'collaboration', 'review' => ['comments' => true, 'annotations' => true, 'visibility' => 'private']], JSON_THROW_ON_ERROR));
$gallery = $galleries->insert($gallery);
$galleryId = $gallery->getId(); $fileId = $file->getId();
$check = static function (bool $value, string $message): void { if (!$value) throw new RuntimeException($message); };
try {
	$db->beginTransaction();
	try {
		$root = $comments->insertComment($galleryId, 700001, null, $fileId, 'Deleted pin root', ['x' => 5000, 'y' => 5000, 'width' => 800, 'height' => 800], time());
		for ($index = 0; $index < 1000; $index++) $comments->insertComment($galleryId, $index < 500 ? 700001 : 700002, null, $fileId, 'Reply ' . $index, ['x' => 5000, 'y' => 5000, 'width' => 800, 'height' => 800], time(), $root);
		$comments->deleteComment($galleryId, 700001, null, $root, time());
		$comments->insertComment($galleryId, 700002, null, $otherFile->getId(), 'Other image', null, time());
		$db->commit();
	} catch (Throwable $error) { $db->rollBack(); throw $error; }
	$controller = \OCP\Server::get(GalleryCommentController::class);
	$cursor = null; $ids = []; $pages = 0; $firstCursor = null;
	do {
		$response = $controller->comments($galleryId, $fileId, $cursor);
		$check($response->getStatus() === 200, 'Owner image comments were denied');
		$data = $response->getData();
		$check(count($data['comments']) <= 100, 'Owner image comment page is unbounded');
		foreach ($data['comments'] as $comment) {
			$check($comment['fileId'] === $fileId && $comment['threadId'] === $root && $comment['canResolve'], 'Image/thread identity or owner permission was lost');
			if ($comment['id'] === $root) $check($comment['deletedAt'] !== null && $comment['annotations'] !== [], 'Deleted pin root was lost');
			$ids[] = $comment['id'];
		}
		$cursor = $data['nextCursor'] ?? null;
		$firstCursor ??= $cursor;
		$check(++$pages <= 11, 'Comment pagination did not advance');
	} while ($cursor !== null);
	$check(count($ids) === 1001 && count(array_unique($ids)) === 1001, 'Owner image history was silently truncated or duplicated');
	$sorted = $ids; sort($sorted); $check($sorted === $ids, 'Comment order changed between pages');
	$check($controller->comments($galleryId, $otherFile->getId(), $firstCursor)->getStatus() === 422, 'Cursor escaped its image scope');
	$users->setUser(null);
	$check($controller->comments($galleryId, $fileId)->getStatus() === 401, 'Anonymous owner image comments were allowed');
	echo "Studio image comments preserve all 1001 messages, bounded pages, deleted roots, private owner access and cursor scope.\n";
} finally {
	$users->setUser($previous);
	foreach (['proofing_events', 'proofing_annotations', 'proofing_comments'] as $table) {
		$qb = $db->getQueryBuilder(); $qb->delete($table)->where($qb->expr()->eq('gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))->executeStatement();
	}
	$galleries->delete($gallery); $folder->delete();
}
