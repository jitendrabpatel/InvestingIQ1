<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

#[Signature('db:repair-auto-increment {--dry-run : Print the SQL without running it}')]
#[Description('Restore AUTO_INCREMENT (and the primary key) on id columns that lost it, e.g. after a partial SQL import')]
class RepairAutoIncrementCommand extends Command
{
    public function handle(): int
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $this->error('This command only supports MySQL and MariaDB.');

            return self::FAILURE;
        }

        $columns = DB::select(<<<'SQL'
            select c.TABLE_NAME as table_name, c.COLUMN_TYPE as column_type, c.COLUMN_KEY as column_key,
                exists(
                    select 1 from information_schema.STATISTICS s
                    where s.TABLE_SCHEMA = c.TABLE_SCHEMA and s.TABLE_NAME = c.TABLE_NAME and s.INDEX_NAME = 'PRIMARY'
                ) as has_primary_key
            from information_schema.COLUMNS c
            join information_schema.TABLES t on t.TABLE_SCHEMA = c.TABLE_SCHEMA and t.TABLE_NAME = c.TABLE_NAME
            where c.TABLE_SCHEMA = database()
                and t.TABLE_TYPE = 'BASE TABLE'
                and c.COLUMN_NAME = 'id'
                and c.DATA_TYPE in ('tinyint', 'smallint', 'mediumint', 'int', 'bigint')
                and c.EXTRA not like '%auto_increment%'
            order by c.TABLE_NAME
            SQL);

        if ($columns === []) {
            $this->info('Every id column already has AUTO_INCREMENT.');

            return self::SUCCESS;
        }

        $failed = false;

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($columns as $column) {
                $table = $column->table_name;

                if ($column->column_key !== 'PRI' && $column->has_primary_key) {
                    $this->warn("{$table}: skipped, its primary key is on other columns.");

                    continue;
                }

                if ($this->hasUnusableIds($table)) {
                    $this->error("{$table}: has duplicate or zero ids. Fix those rows, then run this again.");
                    $failed = true;

                    continue;
                }

                $sql = "ALTER TABLE `{$table}` MODIFY `id` {$column->column_type} NOT NULL AUTO_INCREMENT"
                    .($column->has_primary_key ? '' : ', ADD PRIMARY KEY (`id`)');

                if ($this->option('dry-run')) {
                    $this->line($sql.';');

                    continue;
                }

                DB::statement($sql);
                $this->info("{$table}: repaired.");
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function hasUnusableIds(string $table): bool
    {
        return DB::table($table)->where('id', '<=', 0)->exists()
            || DB::table($table)->select('id')->groupBy('id')->havingRaw('count(*) > 1')->exists();
    }
}
