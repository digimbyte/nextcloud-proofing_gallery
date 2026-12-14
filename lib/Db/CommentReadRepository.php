<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Db;

use OCA\ProofingGallery\Domain\CollaborationActor;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\AppFramework\Utility\ITimeFactory;

/** Receipts acknowledge exact visible comments, never a timestamp or a hidden thread. */
class CommentReadRepository {
	public function __construct(private IDBConnection $db, private ITimeFactory $clock) {
	}

	public static function viewerKey(CollaborationActor $actor): string {
		return hash('sha256', $actor->isGuest() ? 'guest:' . $actor->guestId() : 'user:' . $actor->userUid());
	}

	/** One row per image; no comment bodies or per-comment filesystem work.
	 * @param list<int>|null $fileIds
	 * @return list<array<string, mixed>> */
	public function summaries(int $galleryId, ?CollaborationActor $viewer, bool $private, ?array $fileIds): array {
		if (($private && $viewer === null) || $fileIds === []) return [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.file_id')->selectAlias($qb->createFunction('COUNT(c.id)'), 'count')
			->from('proofing_comments', 'c')
			->leftJoin('c', 'proofing_comments', 'root', $qb->expr()->eq('root.id', $qb->createFunction('COALESCE(c.parent_id, c.id)')))
			->where($qb->expr()->eq('c.gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('c.deleted_at'))
			->andWhere($qb->expr()->isNull('root.resolved_at'));
		if ($fileIds !== null) $qb->andWhere($qb->expr()->in('c.file_id', $qb->createNamedParameter($fileIds, IQueryBuilder::PARAM_INT_ARRAY)));
		if ($viewer === null) {
			$qb->selectAlias($qb->createFunction('0'), 'unread');
		} else {
			$qb->leftJoin('c', 'proofing_comment_reads', 'r', $qb->expr()->andX(
				$qb->expr()->eq('r.comment_id', 'c.id'),
				$qb->expr()->eq('r.viewer_key', $qb->createNamedParameter(self::viewerKey($viewer))),
			));
			$field = $viewer->isGuest() ? 'c.guest_id' : 'c.actor_uid';
			$author = $qb->createNamedParameter($viewer->guestId() ?? $viewer->userUid(), $viewer->isGuest() ? IQueryBuilder::PARAM_INT : IQueryBuilder::PARAM_STR);
			$qb->selectAlias($qb->createFunction("MAX(CASE WHEN r.id IS NULL AND ($field IS NULL OR $field <> $author) THEN 1 ELSE 0 END)"), 'unread');
			if ($private) $qb->andWhere($qb->expr()->eq($field, $author));
		}
		$qb->groupBy('c.file_id');
		return QueryResult::rows($qb->executeQuery());
	}

	/** @param list<int> $commentIds
	 * @return list<array<string, mixed>> */
	public function comments(int $galleryId, ?CollaborationActor $viewer, bool $private, int $fileId, array $commentIds): array {
		if (($private && $viewer === null) || $commentIds === []) return [];
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.id', 'c.file_id', 'c.actor_uid', 'c.guest_id')->selectAlias('r.id', 'read_id')->selectAlias('root.resolved_at', 'resolved_at')
			->from('proofing_comments', 'c')
			->leftJoin('c', 'proofing_comments', 'root', $qb->expr()->eq('root.id', $qb->createFunction('COALESCE(c.parent_id, c.id)')))
			->leftJoin('c', 'proofing_comment_reads', 'r', $qb->expr()->andX(
				$qb->expr()->eq('r.comment_id', 'c.id'),
				$qb->expr()->eq('r.viewer_key', $qb->createNamedParameter($viewer === null ? '' : self::viewerKey($viewer))),
			))
			->where($qb->expr()->eq('c.gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('c.deleted_at'));
		$qb->andWhere($qb->expr()->eq('c.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('c.id', $qb->createNamedParameter($commentIds, IQueryBuilder::PARAM_INT_ARRAY)));
		if ($private && $viewer !== null) {
			$qb->andWhere($viewer->isGuest()
				? $qb->expr()->eq('c.guest_id', $qb->createNamedParameter($viewer->guestId(), IQueryBuilder::PARAM_INT))
				: $qb->expr()->eq('c.actor_uid', $qb->createNamedParameter($viewer->userUid())));
		}
		return QueryResult::rows($qb->executeQuery());
	}

	/** @param list<int> $commentIds */
	public function acknowledge(int $galleryId, int $fileId, CollaborationActor $viewer, array $commentIds): void {
		if ($commentIds === []) return;
		sort($commentIds, SORT_NUMERIC);
		$this->db->beginTransaction();
		try {
			if ($viewer->isGuest()) {
				$guest = $this->db->getQueryBuilder();
				$guest->update('proofing_guests')->set('id', $guest->createFunction('id'))
					->where($guest->expr()->eq('id', $guest->createNamedParameter($viewer->guestId(), IQueryBuilder::PARAM_INT)))->executeStatement();
				$guest = $this->db->getQueryBuilder();
				$exists = QueryResult::value($guest->select('id')->from('proofing_guests')
					->where($guest->expr()->eq('id', $guest->createNamedParameter($viewer->guestId(), IQueryBuilder::PARAM_INT)))
					->andWhere($guest->expr()->eq('gallery_id', $guest->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
					->andWhere($guest->expr()->gt('expires_at', $guest->createNamedParameter($this->clock->getTime(), IQueryBuilder::PARAM_INT)))->executeQuery());
				if ($exists === false) { $this->db->commit(); return; }
			}
			// Serialize two tabs on the comment, also avoiding duplicate errors aborting PostgreSQL transactions.
			foreach (array_unique($commentIds) as $commentId) {
				$lock = $this->db->getQueryBuilder();
				$lock->update('proofing_comments')->set('id', $lock->createFunction('id'))
					->where($lock->expr()->eq('id', $lock->createNamedParameter($commentId, IQueryBuilder::PARAM_INT)))
					->andWhere($lock->expr()->eq('gallery_id', $lock->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
					->andWhere($lock->expr()->eq('file_id', $lock->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
					->executeStatement();
			}
			foreach ($this->comments($galleryId, $viewer, false, $fileId, $commentIds) as $row) {
				if ($row['read_id'] !== null || $viewer->owns($row)) continue;
				$qb = $this->db->getQueryBuilder();
				$qb->insert('proofing_comment_reads')->values([
					'gallery_id' => $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT),
					'file_id' => $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT),
					'comment_id' => $qb->createNamedParameter((int)$row['id'], IQueryBuilder::PARAM_INT),
					'viewer_key' => $qb->createNamedParameter(self::viewerKey($viewer)),
					'actor_uid' => $qb->createNamedParameter($viewer->userUid()),
					'guest_id' => $qb->createNamedParameter($viewer->guestId(), IQueryBuilder::PARAM_INT),
				])->executeStatement();
			}
			$this->db->commit();
		} catch (\Throwable $exception) {
			$this->db->rollBack();
			throw $exception;
		}
	}
}
