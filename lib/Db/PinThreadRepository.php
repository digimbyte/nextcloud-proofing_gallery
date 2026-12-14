<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class PinThreadRepository {
	public function __construct(private IDBConnection $db) {
	}

	/** @param list<int> $ids
	 * @return array<int, array<string, mixed>> */
	public function roots(int $galleryId, array $ids, bool $forUpdate = false): array {
		$result = [];
		foreach (array_chunk(array_values(array_unique($ids)), 500) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('c.id', 'c.file_id', 'c.guest_id', 'c.actor_uid', 'c.resolved_at')->from('proofing_comments', 'c')
				->innerJoin('c', 'proofing_annotations', 'a', $qb->expr()->eq('a.comment_id', 'c.id'))
				->where($qb->expr()->eq('c.gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->in('c.id', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_INT_ARRAY)))
				->andWhere($qb->expr()->isNull('c.parent_id'));
			if ($forUpdate && $this->db->getDatabaseProvider() !== IDBConnection::PLATFORM_SQLITE) $qb->forUpdate();
			foreach (QueryResult::rows($qb->executeQuery()) as $row) $result[(int)$row['id']] = $row;
		}
		return $result;
	}

	/** Acquire the same row lock for resolution, replies and edits on every supported database. */
	public function lock(int $galleryId, int $rootId): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('proofing_comments')->set('resolved_at', $qb->createFunction('resolved_at'))
			->where($qb->expr()->eq('gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($rootId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}

	public function rootId(int $galleryId, int $commentId): ?int {
		$qb = $this->db->getQueryBuilder();
		$row = QueryResult::firstRow($qb->select('id', 'parent_id')->from('proofing_comments')
			->where($qb->expr()->eq('gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($commentId, IQueryBuilder::PARAM_INT)))
			->executeQuery());
		return $row === false ? null : (int)($row['parent_id'] ?? $row['id']);
	}

	public function setResolvedAt(int $galleryId, int $rootId, ?int $resolvedAt): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update('proofing_comments')->set('resolved_at', $qb->createNamedParameter($resolvedAt, IQueryBuilder::PARAM_INT))
			->where($qb->expr()->eq('gallery_id', $qb->createNamedParameter($galleryId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('id', $qb->createNamedParameter($rootId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}
}
