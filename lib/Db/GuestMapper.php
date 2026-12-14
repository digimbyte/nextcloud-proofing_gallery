<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/** @extends QBMapper<Guest> */
final class GuestMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'proofing_guests', Guest::class);
	}

	/** @throws DoesNotExistException|MultipleObjectsReturnedException */
	public function findBySession(int $galleryId, string $sessionHash, int $now): Guest {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->tableName)
			->where($qb->expr()->eq('gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('session_hash', $qb->createNamedParameter($sessionHash)))
			->andWhere($qb->expr()->gt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)));

		return $this->findEntity($qb);
	}

	public function deleteExpired(int $now, int $limit = 1000): int {
		$qb = $this->db->getQueryBuilder();
		$ids = array_map('intval', QueryResult::column($qb->select('id')->from($this->tableName)
			->where($qb->expr()->lte('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)))
			->orderBy('expires_at', 'ASC')->addOrderBy('id', 'ASC')
			->setMaxResults(max(1, min(5000, $limit)))->executeQuery()));
		if ($ids === []) return 0;
		$this->db->beginTransaction();
		try {
			$delete = $this->db->getQueryBuilder();
			$deleted = $delete->delete($this->tableName)
				->where($delete->expr()->in('id', $delete->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))->executeStatement();
			$reads = $this->db->getQueryBuilder();
			$reads->delete('proofing_comment_reads')->where($reads->expr()->in('guest_id', $reads->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)))->executeStatement();
			$this->db->commit();
			return $deleted;
		} catch (\Throwable $exception) {
			$this->db->rollBack();
			throw $exception;
		}
	}

	public function countActiveForGallery(int $galleryId, int $now): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count())->from($this->tableName)
			->where($qb->expr()->eq('gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->gt('expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_INT)));
		return (int)QueryResult::value($qb->executeQuery());
	}

	public function deleteWithCommentReads(Guest $guest): void {
		$this->db->beginTransaction();
		try {
			$this->delete($guest);
			$qb = $this->db->getQueryBuilder();
			$qb->delete('proofing_comment_reads')->where($qb->expr()->eq('guest_id', $qb->createNamedParameter((int)$guest->getId(), IQueryBuilder::PARAM_INT)))->executeStatement();
			$this->db->commit();
		} catch (\Throwable $exception) {
			$this->db->rollBack();
			throw $exception;
		}
	}
}
