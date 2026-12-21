<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The seed migrations insert their rows with fixed ids (skills 1, 2, 3 …). MySQL and SQLite always
 * number the next row after the highest id, but Postgres counts with a separate sequence that fixed ids don't move,
 * so the next skill, role or item added without an id would clash with id 1 and fail. On Postgres this
 * moves every id sequence past the rows already there. Elsewhere (MySQL on Forge, SQLite locally) it does nothing.
 *
 * A seed migration added after this one that also uses fixed ids needs the same step at its end.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $sequences = DB::select(<<<'SQL'
            select columns.table_name, pg_get_serial_sequence(quote_ident(columns.table_name), columns.column_name) as sequence
            from information_schema.columns
            where columns.table_schema = current_schema()
              and columns.column_name = 'id'
              and pg_get_serial_sequence(quote_ident(columns.table_name), columns.column_name) is not null
            SQL);

        foreach ($sequences as $row) {
            DB::statement(
                "select setval(?, coalesce((select max(id) from \"{$row->table_name}\"), 0) + 1, false)",
                [$row->sequence],
            );
        }
    }

    public function down(): void
    {
        // Nothing to undo: the sequences only moved past ids already in use.
    }
};
