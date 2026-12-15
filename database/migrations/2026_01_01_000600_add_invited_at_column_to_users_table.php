<?php

use Datalogix\Guardian\Support\Database\GuardianColumns;
use Datalogix\Guardian\Support\Database\UserTables;
use Datalogix\GuardianInvitations\Support\Auth\Invitations;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $column = Invitations::column();

        $tables = UserTables::of(__FILE__);

        // Fail on a missing table, or the migration would be marked as run without the column.
        UserTables::ensureExist($tables);

        foreach ($tables as [$connection, $tableName]) {
            $schema = Schema::connection($connection);

            if ($schema->hasColumn($tableName, $column)) {
                continue;
            }

            $schema->table($tableName, fn (Blueprint $table): ColumnDefinition => GuardianColumns::mark($table->timestamp($column)->nullable()));
        }
    }

    public function down(): void
    {
        $column = Invitations::column();

        foreach (UserTables::of(__FILE__) as [$connection, $tableName]) {
            $schema = Schema::connection($connection);

            if ($schema->hasTable($tableName) && GuardianColumns::marked($schema, $tableName, [$column]) !== []) {
                $schema->table($tableName, fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
