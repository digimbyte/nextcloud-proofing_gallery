<?php

declare(strict_types=1);

namespace OCA\ProofingGallery\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

final class Version000155Date20261212 extends SimpleMigrationStep {
	/** @param array<string, mixed> $options */
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper {
		$schema = $schemaClosure();
		$table = $schema->getTable('proofing_comments');
		if (!$table->hasColumn('resolved_at')) {
			$table->addColumn('resolved_at', Types::BIGINT, ['unsigned' => true, 'notnull' => false, 'default' => null]);
		}
		return $schema;
	}
}
