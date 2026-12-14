<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000156Date20261212 extends SimpleMigrationStep {
	/** @param array<string, mixed> $options */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper {
		$schema = $schemaClosure();
		if (!$schema->hasTable('proofing_comment_reads')) {
			$table = $schema->createTable('proofing_comment_reads');
			$table->addColumn('id', Types::BIGINT, ['autoincrement' => true, 'unsigned' => true, 'notnull' => true]);
			foreach (['gallery_id', 'file_id', 'comment_id'] as $column) $table->addColumn($column, Types::BIGINT, ['unsigned' => true, 'notnull' => true]);
			$table->addColumn('viewer_key', Types::STRING, ['length' => 64, 'notnull' => true]);
			$table->addColumn('actor_uid', Types::STRING, ['length' => 64, 'notnull' => false]);
			$table->addColumn('guest_id', Types::BIGINT, ['unsigned' => true, 'notnull' => false]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['comment_id', 'viewer_key'], 'proof_comment_read_viewer');
			$table->addIndex(['gallery_id', 'viewer_key'], 'proof_comment_read_gallery');
			$table->addIndex(['file_id'], 'proof_comment_read_file');
			$table->addIndex(['actor_uid'], 'proof_comment_read_actor');
			$table->addIndex(['guest_id'], 'proof_comment_read_guest');
		}
		return $schema;
	}
}
