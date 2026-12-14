<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Tests\Unit\Db;

use OCA\ProofingGallery\Db\CommentReadRepository;
use OCA\ProofingGallery\Db\Guest;
use OCA\ProofingGallery\Domain\CollaborationActor;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

final class CommentReadRepositoryTest extends TestCase {
	public function testGuestExpiryUsesInjectedClockAndRejectsAnExpiredIdentity(): void {
		$db = $this->createMock(IDBConnection::class);
		$query = $this->createMock(IQueryBuilder::class);
		$db->method('getQueryBuilder')->willReturn($query);
		$db->expects(self::once())->method('beginTransaction');
		$db->expects(self::once())->method('commit');
		foreach (['update', 'set', 'select', 'from', 'where', 'andWhere'] as $method) $query->method($method)->willReturnSelf();
		$query->method('createNamedParameter')->willReturnCallback(static fn (mixed $value): string => json_encode($value, JSON_THROW_ON_ERROR));
		$expressions = $this->createMock(IExpressionBuilder::class);
		$expressions->method('eq')->willReturn('match');
		$expressions->expects(self::once())->method('gt')->with('expires_at', '1700000000')->willReturn('active');
		$query->method('expr')->willReturn($expressions);
		$result = $this->createMock(IResult::class);
		$result->method('fetchOne')->willReturn(false);
		$query->method('executeQuery')->willReturn($result);
		$query->expects(self::never())->method('insert');
		$clock = $this->createMock(ITimeFactory::class);
		$clock->expects(self::once())->method('getTime')->willReturn(1700000000);
		$guest = new Guest();
		$guest->setId(42); $guest->setPublicId('reviewer'); $guest->setDisplayName('Reviewer'); $guest->setCreatedAt(1699990000);
		(new CommentReadRepository($db, $clock))->acknowledge(7, 10, CollaborationActor::guest($guest), [123]);
	}
}
