<?php

declare(strict_types=1);

define('OC_CONSOLE', 1);
require '/var/www/html/lib/base.php';
set_exception_handler(static function (Throwable $error): void { fwrite(STDERR, $error->getMessage() . "\n"); exit(1); });

use OCA\ProofingGallery\Db\CollaborationRepository;
use OCA\ProofingGallery\Db\CommentReadRepository;
use OCA\ProofingGallery\Db\Guest;
use OCA\ProofingGallery\Db\GuestMapper;
use OCA\ProofingGallery\Db\PurgeRepository;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCP\DB\QueryBuilder\IQueryBuilder;

$db = \OCP\Server::get(\OCP\IDBConnection::class);
$comments = \OCP\Server::get(CollaborationRepository::class);
$reads = \OCP\Server::get(CommentReadRepository::class);
$users = \OCP\Server::get(\OCP\IUserManager::class);
$alice = CollaborationActor::user($users->get('admin') ?? throw new RuntimeException('Missing test account'));
$galleryId = 700001; $fileId = 700001;
$guests = \OCP\Server::get(GuestMapper::class);
$makeGuest = static function (int $expires) use ($guests, $galleryId): Guest {
	$guest = new Guest(); $guest->setGalleryId($galleryId);
	$guest->setPublicId(bin2hex(random_bytes(16))); $guest->setSessionHash(hash('sha256', random_bytes(16)));
	$guest->setNonceHash(hash('sha256', random_bytes(16))); $guest->setDisplayName('Receipt fixture');
	$guest->setCreatedAt(time()); $guest->setLastSeenAt(time()); $guest->setExpiresAt($expires);
	return $guests->insert($guest);
};
$guest = $makeGuest(time() + 3600);
$bob = CollaborationActor::guest($guest);

try {
	$first = $comments->insertComment($galleryId, $bob->guestId(), null, $fileId, 'First', null, time());
	$second = $comments->insertComment($galleryId, null, $alice->userUid(), $fileId, 'Reply', null, time());
	$db->beginTransaction();
	$reads->acknowledge($galleryId, $fileId, $alice, [$first]);
	$reads->acknowledge($galleryId, $fileId, $alice, [$first]);
	$db->commit();
	$summary = $reads->summaries($galleryId, $alice, false, [$fileId]);
	if (count($summary) !== 1 || (int)$summary[0]['count'] !== 2 || (int)$summary[0]['unread'] !== 0) throw new RuntimeException('Aggregated count or own-author exclusion failed');
	$anonymous = $reads->summaries($galleryId, null, false, [$fileId]);
	if ((int)$anonymous[0]['count'] !== 2 || (int)$anonymous[0]['unread'] !== 0) throw new RuntimeException('Anonymous aggregate failed');
	$byId = static fn (array $rows): array => array_column($rows, null, 'id');
	$forAlice = $byId($reads->comments($galleryId, $alice, false, $fileId, [$first, $second, $later ?? $first]));
	$forBob = $byId($reads->comments($galleryId, $bob, false, $fileId, [$first, $second]));
	if ($forAlice[$first]['read_id'] === null || $forBob[$first]['read_id'] !== null) throw new RuntimeException('Read state was not individual or idempotent');
	if (count($reads->comments($galleryId, $bob, true, $fileId, [$first, $second])) !== 1 || $reads->comments($galleryId, null, true, $fileId, [$first, $second]) !== []) throw new RuntimeException('Private feedback leaked');
	$reads->acknowledge($galleryId, $fileId, $bob, [$second]);
	$export = \OCP\Server::get(PurgeRepository::class)->guestData((int)$bob->guestId());
	if (count($export['proofing_comment_reads'] ?? []) !== 1 || (int)$export['proofing_comment_reads'][0]['comment_id'] !== $second) throw new RuntimeException('Guest export omitted read state or included another viewer');
	$later = $comments->insertComment($galleryId, $bob->guestId(), null, $fileId, 'Later', null, time());
	if ($byId($reads->comments($galleryId, $alice, false, $fileId, [$first, $second, $later ?? $first]))[$later]['read_id'] !== null) throw new RuntimeException('Later comment was marked read');
	$comments->updateComment($galleryId, $bob->guestId(), null, $first, 'Edited', time());
	if ($byId($reads->comments($galleryId, $alice, false, $fileId, [$first, $second, $later ?? $first]))[$first]['read_id'] === null) throw new RuntimeException('Edit reset read state');
	$comments->deleteComment($galleryId, $bob->guestId(), null, $first, time());
	if (isset($byId($reads->comments($galleryId, $alice, false, $fileId, [$first, $second, $later ?? $first]))[$first])) throw new RuntimeException('Deleted comment counted');
	$purge = \OCP\Server::get(PurgeRepository::class);
	if (count($purge->exportRows('proofing_comment_reads', $galleryId, 0, 100)) !== 2) throw new RuntimeException('Gallery export omitted receipts');
	$purge->deleteGuestData((int)$bob->guestId(), $galleryId);
	if ($purge->guestData((int)$bob->guestId())['proofing_comment_reads'] !== [] || $purge->exportRows('proofing_comment_reads', $galleryId, 0, 100) !== []) throw new RuntimeException('Guest erasure left identity or erased-comment receipts');
	$expired = $makeGuest(time() + 3600);
	$expiredActor = CollaborationActor::guest($expired);
	$reads->acknowledge($galleryId, $fileId, $expiredActor, [$second]);
	if ($purge->guestData((int)$expired->getId())['proofing_comment_reads'] === []) throw new RuntimeException('Missing expiry fixture');
	$expired->setExpiresAt(time() - 1); $guests->update($expired);
	$guests->deleteExpired(time());
	$reads->acknowledge($galleryId, $fileId, $expiredActor, [$second]);
	if ($purge->guestData((int)$expired->getId())['proofing_comment_reads'] !== []) throw new RuntimeException('Guest retention left receipts');
	$insert = $db->getQueryBuilder();
	$insert->insert('proofing_comment_reads')->values([
		'gallery_id' => $insert->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT),
		'file_id' => $insert->createNamedParameter($fileId, IQueryBuilder::PARAM_INT),
		'comment_id' => $insert->createNamedParameter($second, IQueryBuilder::PARAM_INT),
		'viewer_key' => $insert->createNamedParameter(hash('sha256', 'user:receipt-erasure-fixture')),
		'actor_uid' => $insert->createNamedParameter('receipt-erasure-fixture'),
	])->executeStatement();
	$purge->deletePrincipal('user', 'receipt-erasure-fixture');
	if ($purge->exportRows('proofing_comment_reads', $galleryId, 0, 100) !== []) throw new RuntimeException('Account erasure left receipts');
	$survivor = $makeGuest(time() + 3600);
	$reads->acknowledge($galleryId, $fileId, CollaborationActor::guest($survivor), [$second]);
	if ($purge->deleteBatch('proofing_comment_reads', $galleryId, 100) !== 1 || $purge->exportRows('proofing_comment_reads', $galleryId, 0, 100) !== []) throw new RuntimeException('Gallery retention left receipts');
	$reads->acknowledge($galleryId, $fileId, CollaborationActor::guest($survivor), [$second]);
	\OCP\Server::get(\OCA\ProofingGallery\Service\MediaCleanupService::class)->purge($fileId);
	if ($purge->exportRows('proofing_comment_reads', $galleryId, 0, 100) !== []) throw new RuntimeException('Media erasure left receipts');

	$insert->setValue('viewer_key', $insert->createNamedParameter(hash('sha256', 'orphan-receipt-fixture')))->executeStatement();
	\OCP\Server::get(\OCA\ProofingGallery\Db\LifecycleRepository::class)->cleanupOrphans();
	if ($purge->exportRows('proofing_comment_reads', $galleryId, 0, 100) !== []) throw new RuntimeException('Orphan retention left receipts');

	echo "Aggregated counts, individual receipts, private visibility, transactional idempotence, guest/gallery export, later arrivals, erasure and retention passed.\n";
} finally {
	foreach (['proofing_comment_reads', 'proofing_comments', 'proofing_guests', 'proofing_events'] as $table) {
		$qb = $db->getQueryBuilder();
		$qb->delete($table)->where($qb->expr()->eq('gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))->executeStatement();
	}
}
