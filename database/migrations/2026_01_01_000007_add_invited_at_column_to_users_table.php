<?php

use Datalogix\Guardian\Exceptions\UnsupportedAuthGuardException;
use Datalogix\Guardian\FortressRegistry;
use Datalogix\GuardianInvitations\InvitationsPlugin;
use Datalogix\GuardianPluginKit\Support\GuardianColumns;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $column = $this->column();

        $tables = $this->tables();

        // Fail on a missing table, or the migration would be marked as run without the column.
        // Not when pretending: no query runs, so every table looks missing.
        foreach ($tables as [$connection, $tableName, $source]) {
            $schema = Schema::connection($connection);

            if (! $schema->getConnection()->pretending() && ! $schema->hasTable($tableName)) {
                throw new RuntimeException(
                    "The [{$tableName}] table of {$source} does not exist. ".
                    'Create it before running this migration, or set guardian.tables.users. '.
                    'When a migration of the application creates it after this one runs, publish '.
                    "Guardian's migrations with the guardian-migrations tag so they run after it."
                );
            }
        }

        foreach ($tables as [$connection, $tableName]) {
            $schema = Schema::connection($connection);

            if ($schema->hasColumn($tableName, $column)) {
                continue;
            }

            $schema->table($tableName, fn (Blueprint $table) => GuardianColumns::mark($table->timestamp($column)->nullable()));
        }
    }

    public function down(): void
    {
        $column = $this->column();

        foreach ($this->tables() as [$connection, $tableName]) {
            $schema = Schema::connection($connection);

            if ($schema->hasTable($tableName) && GuardianColumns::wereAddedByGuardian($schema, $tableName, [$column]) !== []) {
                $schema->table($tableName, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    protected function column(): string
    {
        return config('guardian.columns.invited_at') ?? 'invited_at';
    }

    /**
     * @return array<int, array{0: string|null, 1: string, 2: string}>
     */
    protected function tables(): array
    {
        $tables = [];

        foreach ($this->entries() as [$entry, $source]) {
            if (is_a($entry, Model::class, true)) {
                $model = new $entry;
                $table = [$model->getConnectionName(), $model->getTable(), $source];
            } else {
                $table = [null, $entry, $source];
            }

            $tables[($table[0] ?? '').'|'.$table[1]] ??= $table;
        }

        return array_values($tables);
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    protected function entries(): array
    {
        $configured = config('guardian.tables.users');

        if ($configured !== null) {
            return array_map(fn (string $entry): array => [$entry, 'guardian.tables.users'], (array) $configured);
        }

        $entries = [];

        foreach (app(FortressRegistry::class)->all() as $fortress) {
            if (! InvitationsPlugin::enabledFor($fortress)) {
                continue;
            }

            try {
                $model = $fortress->authModelClass();
            } catch (UnsupportedAuthGuardException) {
                // A guard without an Eloquent provider has no model to read the table from.
                continue;
            }

            if (is_a($model, Model::class, true)) {
                $entries[] = [$model, "the model [{$model}] of the [{$fortress->getId()}] fortress"];
            }
        }

        return $entries !== [] ? $entries : [['users', 'the default users table']];
    }
};
